<?php

declare(strict_types=1);

namespace App\Tests\Functional\Contract;

use App\Command\BundleSchemasCommand;
use App\Mcp\BundledSchemas;
use App\Mcp\ToolCall;
use App\Tests\Support\Contract\SchemaValidator;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ContractFixturesTest extends KernelTestCase
{
    private const string SPECS_DIRECTORY = __DIR__.'/../../../docs/specs';

    #[TestDox('Every docs/specs fixture validates against its schema')]
    public function testEveryFixtureMatchesItsSchema(): void
    {
        $schemaByFixture = self::fixtureTable();
        $fixtureFiles = array_map(basename(...), glob(self::SPECS_DIRECTORY.'/fixtures/*.json') ?: []);
        sort($fixtureFiles);
        $tableFiles = array_keys($schemaByFixture);
        sort($tableFiles);

        self::assertSame($fixtureFiles, $tableFiles, 'The fixture table of docs/specs/README.md section 11 lists every fixture file.');

        foreach ($schemaByFixture as $fixture => $schema) {
            $json = (string) file_get_contents(self::SPECS_DIRECTORY."/fixtures/{$fixture}");
            self::assertSame([], SchemaValidator::errors($json, $schema), "{$fixture} does not match {$schema}.");
        }
    }

    #[TestDox('Every docs/specs fixture of a tool result validates without its null members against the bundled outputSchema')]
    public function testEveryToolResultFixtureMatchesItsOutputSchema(): void
    {
        $constantBySchema = array_flip(BundleSchemasCommand::ROOTS);
        $checked = [];

        foreach (self::fixtureTable() as $fixture => $schema) {
            $constant = $constantBySchema[$schema] ?? null;

            if (null === $constant) {
                continue;
            }

            $fixtureJson = json_decode((string) file_get_contents(self::SPECS_DIRECTORY."/fixtures/{$fixture}"), true, flags: \JSON_THROW_ON_ERROR);
            self::assertIsArray($fixtureJson);
            $json = json_encode(ToolCall::withoutNulls($fixtureJson), \JSON_THROW_ON_ERROR);
            $outputSchema = json_encode(\constant(BundledSchemas::class.'::'.$constant), \JSON_THROW_ON_ERROR);

            self::assertSame([], SchemaValidator::errorsAgainst($json, $outputSchema), "{$fixture} without its null members does not match BundledSchemas::{$constant}.");
            $checked[$constant] = true;
        }

        self::assertSame(array_keys(BundleSchemasCommand::ROOTS), array_keys(array_intersect_key(BundleSchemasCommand::ROOTS, $checked)), 'Each bundled root has a fixture.');
    }

    /**
     * @return array<string, string> Fixture file to schema reference
     */
    private static function fixtureTable(): array
    {
        $readme = (string) file_get_contents(self::SPECS_DIRECTORY.'/README.md');
        preg_match_all('~^\| \[([^]]+)]\(fixtures/[^)]+\) \| `([^`]+)` \|~m', $readme, $rows, \PREG_SET_ORDER);

        return array_column($rows, 2, 1);
    }
}
