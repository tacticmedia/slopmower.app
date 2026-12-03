<?php

declare(strict_types=1);

namespace App\Tests\Functional\Docs;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class RawSkillTest extends WebTestCase
{
    #[TestDox('The response bytes equal the skill file')]
    #[DataProvider('skills')]
    public function testResponseBytesEqualTheSkillFile(string $directory): void
    {
        $client = static::createClient();

        $client->request('GET', "/docs/{$directory}/SKILL.md");

        self::assertResponseIsSuccessful();
        self::assertSame(self::skill($directory), $client->getResponse()->getContent());
        self::assertResponseHeaderSame('ETag', '"'.hash('sha256', self::skill($directory)).'"');
        self::assertResponseHeaderSame('Cache-Control', 'max-age=300, public');
    }

    #[TestDox('The content type is text/markdown and the disposition is inline, or attachment with download=1')]
    #[DataProvider('skills')]
    public function testContentTypeAndDisposition(string $directory): void
    {
        $client = static::createClient();

        $client->request('GET', "/docs/{$directory}/SKILL.md");

        self::assertResponseHeaderSame('Content-Type', 'text/markdown; charset=utf-8');
        self::assertResponseHeaderSame('Content-Disposition', 'inline; filename="SKILL.md"');

        $client->request('GET', "/docs/{$directory}/SKILL.md?download=1");

        self::assertResponseHeaderSame('Content-Disposition', 'attachment; filename="SKILL.md"');
    }

    #[TestDox('A matching If-None-Match gives 304')]
    #[DataProvider('skills')]
    public function testMatchingIfNoneMatchGivesNotModified(string $directory): void
    {
        $client = static::createClient();
        $etag = '"'.hash('sha256', self::skill($directory)).'"';

        $client->request('GET', "/docs/{$directory}/SKILL.md", server: ['HTTP_IF_NONE_MATCH' => $etag]);

        self::assertResponseStatusCodeSame(304);
        self::assertSame('', $client->getResponse()->getContent());
        self::assertResponseHeaderSame('ETag', $etag);
    }

    #[TestDox('The install file has the frontmatter and the title of the skill, and names the resource and the page of its text')]
    #[DataProvider('skills')]
    public function testInstallFile(string $directory): void
    {
        $client = static::createClient();
        self::assertSame(1, preg_match('/\A---\nname: (?<name>\S+)\n.*?\n---\n\n# [^\n]+\n/s', self::skill($directory), $head));

        $client->request('GET', "/docs/{$directory}/install/SKILL.md");
        $installFile = (string) $client->getResponse()->getContent();

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'text/markdown; charset=utf-8');
        self::assertResponseHeaderSame('ETag', '"'.hash('sha256', $installFile).'"');
        self::assertStringStartsWith($head[0], $installFile);
        self::assertStringContainsString("`slopmower://skills/{$head['name']}`", $installFile);
        self::assertStringContainsString("`https://<host>/docs/{$directory}/SKILL.md`", $installFile);
        self::assertLessThan(20, substr_count($installFile, "\n"), 'The install file does not hold the text of the skill.');
    }

    /**
     * @return iterable<string, array{string}> The directory of each skill in the URL and under docs/user
     */
    public static function skills(): iterable
    {
        yield 'slopmower' => ['skill'];
        yield 'slopmower-issues' => ['skill-issues'];
    }

    private static function skill(string $directory): string
    {
        return (string) file_get_contents(dirname(__DIR__, 3)."/docs/user/{$directory}/SKILL.md");
    }
}
