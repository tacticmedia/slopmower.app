<?php

declare(strict_types=1);

namespace App\Index;

use App\Domain\Anchor\SymbolKind;
use Twig\Environment;
use Twig\Error\SyntaxError;
use Twig\Loader\ArrayLoader;
use Twig\Source;
use Twig\Token;
use Twig\TokenStream;

/**
 * D60: tokenizes only, so a template needs none of its extensions. FQNs: block `name`, macro `name()`.
 */
final class TwigSymbolExtractor implements SymbolExtractor
{
    /** Tags whose blocks fill the blocks of another template */
    private const array SCOPES = ['embed', 'component'];

    /** The comments and the whitespace at the end of the text */
    private const string COMMENT_RUN = '/(?:\{#(?:(?!#\}).)*+#\}\s*+)++$/sD';

    private const string COMMENT = '/\{#(?:(?!#\}).)*+#\}/s';

    private readonly Environment $twig;

    public function __construct()
    {
        $this->twig = new Environment(new ArrayLoader());
    }

    public function languages(): array
    {
        return ['twig'];
    }

    public function extract(string $language, string $source): SymbolTable
    {
        try {
            return new SymbolTable($language, false, self::symbols($this->twig->tokenize(new Source($source, '')), $source, self::lineBreaks($source)));
        } catch (SyntaxError) {
            return new SymbolTable($language, true, []);
        }
    }

    /**
     * @return list<int> The offset of each `\r\n`, `\r`, and `\n`
     */
    private static function lineBreaks(string $source): array
    {
        $lineBreaks = [];
        $offset = strcspn($source, "\r\n");

        while ($offset < \strlen($source)) {
            $lineBreaks[] = $offset;
            $offset += "\r\n" === substr($source, $offset, 2) ? 2 : 1;
            $offset += strcspn($source, "\r\n", $offset);
        }

        return $lineBreaks;
    }

    /**
     * @param list<int> $lineBreaks The offset of each line break in the source
     *
     * @return list<ExtractedSymbol>
     *
     * @throws SyntaxError A tag without its pair, or a tag that the end of the file cuts off
     */
    private static function symbols(TokenStream $stream, string $source, array $lineBreaks): array
    {
        /** @var list<array{string, string, Token}> $open The tag, the name, and the `{%` of each open tag */
        $open = [];
        $symbols = [];

        while (!$stream->isEOF()) {
            $start = $stream->next();

            if (!$start->test(Token::BLOCK_START_TYPE)) {
                continue;
            }

            $tag = $stream->nextIf(Token::NAME_TYPE)?->getValue();
            $name = match ($tag) {
                'block', 'macro' => (string) $stream->expect(Token::NAME_TYPE)->getValue(),
                'endblock', 'endmacro' => $stream->test(Token::NAME_TYPE) ? (string) $stream->next()->getValue() : null,
                default => null,
            };
            $isShortBlock = 'block' === $tag && !$stream->test(Token::BLOCK_END_TYPE);
            $end = self::tagEnd($stream);

            if ($isShortBlock) {
                $symbols[] = self::symbol('block', (string) $name, $start, $end, $open, $source, $lineBreaks);
            } elseif (\in_array($tag, ['block', 'macro', 'embed', 'component'], true)) {
                $open[] = [$tag, (string) $name, $start];
            } elseif (\in_array($tag, ['endblock', 'endmacro', 'endembed', 'endcomponent'], true)) {
                [$openTag, $openName, $openStart] = array_pop($open) ?? throw new SyntaxError("No opening tag for {$tag}.");

                if ("end{$openTag}" !== $tag || ($name ?? $openName) !== $openName) {
                    throw new SyntaxError("The {$tag} does not close the {$openTag} {$openName}.");
                }

                $symbols[] = self::symbol($openTag, $openName, $openStart, $end, $open, $source, $lineBreaks);
            }
        }

        if ([] !== $open) {
            throw new SyntaxError('A tag has no end tag.');
        }

        return array_values(array_filter($symbols));
    }

    /**
     * @return Token The `%}` of the current tag
     *
     * @throws SyntaxError At the end of the file
     */
    private static function tagEnd(TokenStream $stream): Token
    {
        while (!$stream->test(Token::BLOCK_END_TYPE)) {
            $stream->next();
        }

        return $stream->getCurrent();
    }

    /**
     * Null for an embed or a component, a block inside one, and a row that {@see ExtractedSymbol::storable()} refuses.
     *
     * @param list<array{string, string, Token}> $enclosing
     * @param list<int>                          $lineBreaks
     */
    private static function symbol(string $tag, string $name, Token $start, Token $end, array $enclosing, string $source, array $lineBreaks): ?ExtractedSymbol
    {
        if (\in_array($tag, self::SCOPES, true) || ('block' === $tag && [] !== array_intersect(self::SCOPES, array_column($enclosing, 0)))) {
            return null;
        }

        [$kind, $fqn] = 'block' === $tag ? [SymbolKind::Block, $name] : [SymbolKind::Function, "{$name}()"];
        $declarationStartLine = self::line($lineBreaks, $start->getOffset() ?? 0);
        $docStartLine = self::docStartLine($start, $source, $lineBreaks);

        return ExtractedSymbol::storable($kind, $fqn, $name, null, $docStartLine ?? $declarationStartLine, self::line($lineBreaks, $end->getOffset() ?? 0), $declarationStartLine, $docStartLine);
    }

    /**
     * A binary search for the number of line breaks before the offset. {@see Token::getLine()} counts from the last
     * `{% line %}` tag.
     *
     * @param list<int> $lineBreaks
     */
    private static function line(array $lineBreaks, int $offset): int
    {
        $low = 0;
        $high = \count($lineBreaks);

        while ($low < $high) {
            $middle = intdiv($low + $high, 2);

            if ($lineBreaks[$middle] < $offset) {
                $low = $middle + 1;
            } else {
                $high = $middle;
            }
        }

        return $low + 1;
    }

    /**
     * The lexer gives `{%` the text of the `{## #}` comments since the token before. Plain comments and whitespace may
     * stand between them.
     *
     * @param list<int> $lineBreaks
     */
    private static function docStartLine(Token $start, string $source, array $lineBreaks): ?int
    {
        if (null === $start->getDocumentation()) {
            return null;
        }

        $before = substr($source, 0, $start->getOffset() ?? 0);

        if (1 !== preg_match(self::COMMENT_RUN, $before, $run, \PREG_OFFSET_CAPTURE)) {
            return null;
        }

        preg_match_all(self::COMMENT, $run[0][0], $comments, \PREG_OFFSET_CAPTURE);

        foreach ($comments[0] as [$comment, $offset]) {
            if (str_starts_with($comment, '{##') && !str_starts_with($comment, '{##}')) {
                return self::line($lineBreaks, $run[0][1] + $offset);
            }
        }

        return null;
    }
}
