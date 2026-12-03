<?php

declare(strict_types=1);

namespace App\Docs;

use League\CommonMark\CommonMarkConverter;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\TableOfContents\Node\TableOfContents;
use League\CommonMark\Node\Block\AbstractBlock;
use League\CommonMark\Node\Inline\Newline;
use League\CommonMark\Node\Node;
use League\CommonMark\Node\RawMarkupContainerInterface;
use League\CommonMark\Node\StringContainerHelper;
use League\CommonMark\Node\StringContainerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;
use Symfony\Component\Finder\Finder;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * The files that /docs serves. A lookup takes the path from a listing of the directory, never from its input.
 */
final readonly class DocsCatalog
{
    private const array SKILL_PATHS = ['skill' => '/user/skill/SKILL.md', 'skill-issues' => '/user/skill-issues/SKILL.md'];
    private const int QUERY_MAX_WORDS = 10;
    private const int EXCERPT_LENGTH = 160;
    private const int EXCERPT_LEAD = 40;

    /**
     * @param \Closure(): CommonMarkConverter $converter a closure, because the converter's DocsLinkRewriter needs this class
     */
    public function __construct(
        #[Autowire('%kernel.project_dir%/docs')]
        private string $docsDirectory,
        #[Autowire(service: 'cache.system')]
        private CacheInterface $cache,
        #[AutowireServiceClosure('twig.markdown.league_common_mark_converter')]
        private \Closure $converter,
    ) {
    }

    /**
     * @return list<string>
     */
    public function pageSlugs(): array
    {
        return array_keys($this->pagePaths());
    }

    public function pageMarkdown(string $slug): ?string
    {
        $path = $this->pagePaths()[$slug] ?? null;

        return null === $path ? null : self::read($path);
    }

    /**
     * The text of the first level-1 heading.
     */
    public static function title(string $markdown): ?string
    {
        return 1 === preg_match('/^# (.+)$/m', $markdown, $heading) ? trim($heading[1]) : null;
    }

    /**
     * The sections that hold every word of the query in any case: heading matches first, then by page title and section order.
     *
     * @return list<array{slug: string, pageTitle: string, heading: string, fragment: string, excerpt: string}>
     */
    public function search(string $query): array
    {
        $words = \array_slice(preg_split('/\s+/u', mb_strtolower($query), -1, \PREG_SPLIT_NO_EMPTY) ?: [], 0, self::QUERY_MAX_WORDS);
        if ([] === $words) {
            return [];
        }

        $pages = [];
        foreach ($this->pagePaths() as $slug => $path) {
            $markdown = self::read($path);
            $pages[] = ['slug' => $slug, 'title' => self::title($markdown) ?? $slug, 'markdown' => $markdown];
        }
        usort($pages, static fn (array $a, array $b): int => strnatcasecmp($a['title'], $b['title']));

        $headingMatches = [];
        $textMatches = [];
        foreach ($pages as $page) {
            foreach ($this->sections($page['markdown']) as $section) {
                $heading = mb_strtolower($section['heading']);
                $text = mb_strtolower($section['text']);
                $headingHoldsAWord = false;
                foreach ($words as $word) {
                    if (str_contains($heading, $word)) {
                        $headingHoldsAWord = true;
                    } elseif (!str_contains($text, $word)) {
                        continue 2;
                    }
                }

                $result = [
                    'slug' => $page['slug'],
                    'pageTitle' => $page['title'],
                    'heading' => $section['heading'],
                    'fragment' => $section['fragment'],
                    'excerpt' => self::excerpt($section['text'], $words),
                ];
                if ($headingHoldsAWord) {
                    $headingMatches[] = $result;
                } else {
                    $textMatches[] = $result;
                }
            }
        }

        return [...$headingMatches, ...$textMatches];
    }

    public function skillMarkdown(string $skill): ?string
    {
        $path = self::SKILL_PATHS[$skill] ?? null;

        return null === $path ? null : self::read($this->docsDirectory.$path);
    }

    /**
     * The file that the install command of a skill writes: the frontmatter and the title of the skill, and where the
     * agent reads its text. So a change of the skill needs no new install (D158).
     */
    public function skillInstallMarkdown(string $skill): ?string
    {
        $markdown = $this->skillMarkdown($skill);
        if (null === $markdown) {
            return null;
        }

        if (1 !== preg_match('/\A---\n.*?\n---\n/s', $markdown, $frontmatter) || 1 !== preg_match('/^name: (\S+)$/m', $frontmatter[0], $name)) {
            throw new \RuntimeException("The skill {$skill} has no frontmatter with a name.");
        }

        $title = self::title($markdown) ?? $name[1];

        return <<<MARKDOWN
            {$frontmatter[0]}
            # {$title}

            The Slopmower server has the current text of this skill. This file only says where the text is, so it stays the same when the skill changes.

            Before you use this skill in a session, read the text and follow it:

            1. Read the resource `slopmower://skills/{$name[1]}` of the `slopmower` MCP server.
            2. If your client cannot read an MCP resource, get the text from the host of the `slopmower` MCP server. For the server `https://<host>/_mcp`, the text is at `https://<host>/docs/{$skill}/SKILL.md`.

            If you cannot get the text, tell the user and stop. Do not work from an older text.

            MARKDOWN;
    }

    public function schemaPath(string $name): ?string
    {
        return self::listing($this->docsDirectory.'/specs/schemas', '.schema.json')[$name] ?? null;
    }

    /**
     * cache.system, which each deploy empties. The key holds only the Markdown, so dev and test keep the sections until cache:clear.
     *
     * @return list<array{heading: string, fragment: string, text: string}>
     */
    private function sections(string $markdown): array
    {
        /** @var list<array{heading: string, fragment: string, text: string}> $sections */
        $sections = $this->cache->get('docs_sections_'.hash('xxh128', $markdown), fn (): array => $this->parseSections($markdown));

        return $sections;
    }

    /**
     * Splits the page at each level 1 and 2 heading. The table of contents only repeats the headings, so it is skipped.
     *
     * @return list<array{heading: string, fragment: string, text: string}>
     */
    private function parseSections(string $markdown): array
    {
        $sections = [];
        foreach (($this->converter)()->convert($markdown)->getDocument()->children() as $block) {
            if ($block instanceof Heading && $block->getLevel() <= 2) {
                $fragment = $block->data->get('attributes/id');
                \assert(\is_string($fragment));
                $sections[] = ['heading' => StringContainerHelper::getChildText($block, [RawMarkupContainerInterface::class]), 'fragment' => $fragment, 'text' => ''];
            } elseif ([] !== $sections && !$block instanceof TableOfContents) {
                $sections[\count($sections) - 1]['text'] .= self::plainText($block);
            }
        }

        return array_map(static fn (array $section): array => [
            'heading' => $section['heading'],
            'fragment' => $section['fragment'],
            'text' => trim(preg_replace('/\s+/u', ' ', $section['text']) ?? $section['text']),
        ], $sections);
    }

    private static function plainText(Node $block): string
    {
        $text = '';
        foreach ($block->iterator() as $node) {
            if ($node instanceof StringContainerInterface) {
                $text .= $node->getLiteral();
            } elseif ($node instanceof AbstractBlock || $node instanceof Newline) {
                $text .= ' ';
            }
        }

        return $text;
    }

    /**
     * About EXCERPT_LENGTH characters from shortly before the first match, cut at spaces.
     *
     * @param list<string> $words
     */
    private static function excerpt(string $text, array $words): string
    {
        $firstMatch = null;
        foreach ($words as $word) {
            $position = mb_stripos($text, $word);
            if (false !== $position && (null === $firstMatch || $position < $firstMatch)) {
                $firstMatch = $position;
            }
        }

        $start = max(0, ($firstMatch ?? 0) - self::EXCERPT_LEAD);
        $excerpt = mb_substr($text, $start, self::EXCERPT_LENGTH);
        if ($start > 0) {
            $firstSpace = mb_strpos($excerpt, ' ');
            $excerpt = '...'.(false === $firstSpace ? $excerpt : mb_substr($excerpt, $firstSpace + 1));
        }
        if ($start + self::EXCERPT_LENGTH < mb_strlen($text)) {
            $lastSpace = mb_strrpos($excerpt, ' ');
            $excerpt = (false === $lastSpace ? $excerpt : mb_substr($excerpt, 0, $lastSpace)).'...';
        }

        return $excerpt;
    }

    /**
     * @return array<string, string> path by slug
     */
    private function pagePaths(): array
    {
        return self::listing($this->docsDirectory.'/user', '.md');
    }

    /**
     * @return array<string, string> path by file name without the suffix
     */
    private static function listing(string $directory, string $suffix): array
    {
        $paths = [];
        foreach ((new Finder())->files()->in($directory)->depth(0)->name('*'.$suffix)->sortByName() as $file) {
            $paths[$file->getBasename($suffix)] = $file->getPathname();
        }

        return $paths;
    }

    private static function read(string $path): string
    {
        $content = file_get_contents($path);
        if (false === $content) {
            throw new \RuntimeException(\sprintf('Cannot read %s.', $path));
        }

        return $content;
    }
}
