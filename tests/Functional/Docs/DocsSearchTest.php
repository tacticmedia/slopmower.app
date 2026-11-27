<?php

declare(strict_types=1);

namespace App\Tests\Functional\Docs;

use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

final class DocsSearchTest extends WebTestCase
{
    #[TestDox('Each help page has a search field that sends q to /docs/search')]
    public function testEveryPageHasTheSearchField(): void
    {
        $client = static::createClient();

        $form = $client->request('GET', '/docs/requests')->filter('header form[role="search"]');

        self::assertSame('/docs/search', $form->attr('action'));
        self::assertCount(1, $form->filter('input[type="search"][name="q"]'));
    }

    #[TestDox('A heading word links to its section, and the section ID exists on the page')]
    public function testHeadingWordLinksToItsSection(): void
    {
        $client = static::createClient();

        [$first] = self::results($client, 'carry over open requests');

        self::assertSame(['Requests', 'Carry over open requests', '/docs/requests#carry-over-open-requests'], $first);
        self::assertCount(1, $client->request('GET', '/docs/requests')->filter('#carry-over-open-requests'));
    }

    #[TestDox('A word of the index page links to /docs with the fragment')]
    public function testIndexPageLinksToDocs(): void
    {
        $client = static::createClient();

        self::assertSame('/docs#the-absolute-tldr-written-by-a-human-for-humans', self::results($client, 'wtfs')[0][2]);
    }

    #[TestDox('Upper case finds lower case text')]
    public function testUpperCaseFindsLowerCase(): void
    {
        $client = static::createClient();

        self::assertSame(self::results($client, 'wtfs'), self::results($client, 'WTFS'));
    }

    #[TestDox('Two words that never share a section give no result, though each alone does')]
    public function testEveryWordMustBeInTheSection(): void
    {
        $client = static::createClient();

        self::assertNotSame([], self::results($client, 'wtfs'));
        self::assertNotSame([], self::results($client, 'curl'));
        self::assertSame([], self::results($client, 'wtfs curl'));
    }

    #[TestDox('A word of a fenced code block is found')]
    public function testFencedCodeIsSearched(): void
    {
        $client = static::createClient();

        self::assertContains('/docs/connect-your-agent#4-install-the-skill', array_column(self::results($client, 'curl'), 2));
    }

    #[TestDox('Heading matches come first, then the text matches, each by page title and not by file name')]
    public function testHeadingMatchesComeFirst(): void
    {
        $client = static::createClient();

        $results = self::results($client, 'tour');
        $textMatches = \array_slice($results, 2);
        $textMatchTitles = array_column($textMatches, 0);
        $sortedTitles = $textMatchTitles;
        sort($sortedTitles, \SORT_NATURAL | \SORT_FLAG_CASE);

        self::assertSame(['/docs/reviewing#the-review-tour', '/docs/account#review-tour'], array_column(\array_slice($results, 0, 2), 2));
        self::assertSame([], array_filter($textMatches, static fn (array $result): bool => str_contains(mb_strtolower($result[1]), 'tour')));
        self::assertContains('Help center', $textMatchTitles);
        self::assertSame($sortedTitles, $textMatchTitles);
    }

    #[TestDox('The table of contents does not make the first section of its page match each heading')]
    public function testTableOfContentsIsNotSearched(): void
    {
        $client = static::createClient();

        self::assertNotContains('/docs/requests#requests', array_column(self::results($client, 'carry over open requests'), 2));
    }

    #[TestDox('A search without a match says "No help page matches"')]
    public function testNoMatchSaysSo(): void
    {
        $client = static::createClient();

        $crawler = $client->request('GET', '/docs/search?q=xylophone');

        self::assertSame('No help page matches.', $crawler->filter('main p')->text());
    }

    #[TestDox('An empty search shows the field and no result')]
    public function testEmptySearchShowsOnlyTheField(): void
    {
        $client = static::createClient();

        $crawler = $client->request('GET', '/docs/search?q=+');

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('input[name="q"]'));
        self::assertCount(0, $crawler->filter('main p, main ol'));
    }

    #[TestDox('HTML and regex characters in the query show as text, and the query is cut to 100 characters')]
    public function testQueryIsTextAndCut(): void
    {
        $client = static::createClient();

        $markup = $client->request('GET', '/docs/search?q='.rawurlencode('<b>(x'))->filter('input[name="q"]')->attr('value');
        $content = (string) $client->getResponse()->getContent();
        $long = $client->request('GET', '/docs/search?q='.str_repeat('a', 150))->filter('input[name="q"]')->attr('value');

        self::assertSame('<b>(x', $markup);
        self::assertStringNotContainsString('<b>(x', $content);
        self::assertSame(str_repeat('a', 100), $long);
    }

    /**
     * @return list<array{string, string, string}> page title, section heading, and link of each result
     */
    private static function results(KernelBrowser $client, string $query): array
    {
        $crawler = $client->request('GET', '/docs/search?q='.rawurlencode($query));
        self::assertResponseIsSuccessful();

        return $crawler->filter('ol.docs-results li')->each(static fn (Crawler $item): array => [
            $item->filter('.docs-result-page')->text(),
            $item->filter('a')->text(),
            (string) $item->filter('a')->attr('href'),
        ]);
    }
}
