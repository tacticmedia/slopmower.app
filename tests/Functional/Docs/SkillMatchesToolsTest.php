<?php

declare(strict_types=1);

namespace App\Tests\Functional\Docs;

use App\Docs\DocsCatalog;
use App\Tests\Support\Api\ApiFixtures;
use App\Tests\Support\Database\ResetDatabase;
use App\Tests\Support\Fixtures\TenantFixtures;
use App\Tests\Support\Mcp\McpTestClient;
use App\Tests\Support\Specs\SpecsFiles;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Reads the "Tools" and "Errors" tables of the two skills: `slopmower` for the requests, `slopmower-issues` for the
 * issue tracker. Each tool is in one of them.
 */
final class SkillMatchesToolsTest extends WebTestCase
{
    use ApiFixtures;
    use ResetDatabase;
    use SpecsFiles;

    /** The source of each skill by its name, which is its directory under .claude/skills. */
    private const array SKILLS = ['slopmower' => 'docs/user/skill/SKILL.md', 'slopmower-issues' => 'docs/user/skill-issues/SKILL.md'];

    #[TestDox('The tools named in the two skills together equal tools/list')]
    public function testToolsEqualToolsList(): void
    {
        $listedNames = array_column($this->listedTools(), 'name');
        sort($listedNames);
        $skillNames = array_merge(...array_values(array_map(static fn (string $path): array => self::tableNames($path, '## Tools'), self::SKILLS)));
        sort($skillNames);
        self::assertSame($listedNames, $skillNames);
    }

    #[TestDox('Every error code in each skill exists in docs/specs')]
    public function testErrorCodesExistInDocsSpecs(): void
    {
        $documented = self::specsJson('schemas/common.schema.json')['$defs']['ErrorCode']['anyOf'][0]['enum'];
        self::assertIsArray($documented);

        foreach (self::SKILLS as $path) {
            $skillCodes = self::tableNames($path, '## Errors');

            self::assertNotSame([], $skillCodes, $path);
            self::assertSame([], array_values(array_diff($skillCodes, $documented)), $path);
        }
    }

    #[TestDox('Each skill of this repository equals the install file of its source in docs/user')]
    public function testProjectSkillsEqualTheInstallFiles(): void
    {
        $catalog = self::getContainer()->get(DocsCatalog::class);

        foreach (self::SKILLS as $name => $path) {
            self::assertSame($catalog->skillInstallMarkdown(basename(\dirname($path))), (string) file_get_contents(dirname(__DIR__, 3)."/.claude/skills/{$name}/SKILL.md"), $name);
        }
    }

    /**
     * @return list<array{name: string, ...}>
     */
    private function listedTools(): array
    {
        $client = static::createClient();
        [, $secret] = self::storeToken(TenantFixtures::of(self::getContainer())->create());

        return new McpTestClient($client, $secret)->tools();
    }

    /**
     * @return list<string> The code span of the first cell of each row of the table under the heading
     */
    private static function tableNames(string $path, string $heading): array
    {
        self::assertSame(1, preg_match('/^'.preg_quote($heading, '/').'\n(?<section>.*?)(?=^## |\z)/ms', self::skill($path), $match));
        preg_match_all('/^\| `(?<name>[a-z_]+)` \|/m', $match['section'], $rows);

        return $rows['name'];
    }

    private static function skill(string $path): string
    {
        return (string) file_get_contents(dirname(__DIR__, 3)."/{$path}");
    }
}
