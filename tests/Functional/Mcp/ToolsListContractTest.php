<?php

declare(strict_types=1);

namespace App\Tests\Functional\Mcp;

use App\Mcp\BundledSchemas;
use App\Tests\Support\Api\ApiFixtures;
use App\Tests\Support\Database\ResetDatabase;
use App\Tests\Support\Fixtures\TenantFixtures;
use App\Tests\Support\Mcp\McpTestClient;
use App\Tests\Support\Specs\SpecsFiles;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The tools of `App\Mcp\Tool` (D142).
 */
final class ToolsListContractTest extends WebTestCase
{
    use ApiFixtures;
    use ResetDatabase;
    use SpecsFiles;

    /** The definition of each tool input that has a pattern, by input name. */
    private const array PATTERN_DEFINITIONS = [
        'acceptanceCriteria' => 'common.schema.json#/$defs/NoNulText',
        'at' => 'common.schema.json#/$defs/CommitShaPrefix',
        'body' => 'common.schema.json#/$defs/NoNulText',
        'commitSha' => 'common.schema.json#/$defs/CommitSha',
        'cursor' => 'common.schema.json#/$defs/NoNulText',
        'diff' => 'common.schema.json#/$defs/NoNulText',
        'firstCommitAuthoredAt' => 'common.schema.json#/$defs/NoNulText',
        'followUps' => 'common.schema.json#/$defs/NoNulText',
        'group' => 'common.schema.json#/$defs/NoNulText',
        'id' => 'common.schema.json#/$defs/Ulid',
        'issue' => 'common.schema.json#/$defs/IssueKey',
        'materialReason' => 'common.schema.json#/$defs/NoNulText',
        'note' => 'common.schema.json#/$defs/NoNulText',
        'notes' => 'common.schema.json#/$defs/NoNulText',
        'notesSection' => 'common.schema.json#/$defs/NoNulText',
        'notesSections' => 'common.schema.json#/$defs/NoNulText',
        'path' => 'common.schema.json#/$defs/NoNulText',
        'plan' => 'common.schema.json#/$defs/NoNulText',
        'planRevision' => 'common.schema.json#/$defs/Ulid',
        'problem' => 'common.schema.json#/$defs/NoNulText',
        'project' => 'common.schema.json#/$defs/ProjectKey',
        'reason' => 'common.schema.json#/$defs/NoNulText',
        'ref' => 'common.schema.json#/$defs/NoNulText',
        'replaces' => 'common.schema.json#/$defs/Ulid',
        'repository' => 'common.schema.json#/$defs/NoNulText',
        'requestId' => 'common.schema.json#/$defs/Ulid',
        'requestIds' => 'common.schema.json#/$defs/Ulid',
        'result' => 'common.schema.json#/$defs/NoNulText',
        'review' => 'common.schema.json#/$defs/Ulid',
        'reviewNote' => 'common.schema.json#/$defs/NoNulText',
        'reviewer' => 'common.schema.json#/$defs/NoNulText',
        'session' => 'common.schema.json#/$defs/SessionName',
        'since' => 'common.schema.json#/$defs/Ulid',
        'symbol' => 'common.schema.json#/$defs/NoNulText',
        'target' => 'common.schema.json#/$defs/IssueKey',
        'title' => 'common.schema.json#/$defs/NoNulText',
        'url' => 'common.schema.json#/$defs/PullRequestUrl',
    ];

    #[TestDox('tools/list equals tests/Fixtures/mcp/tools-list.json in its order, where outputSchema names a BundledSchemas constant')]
    public function testToolsEqualFixture(): void
    {
        $fixture = json_decode((string) file_get_contents(\dirname(__DIR__, 2).'/Fixtures/mcp/tools-list.json'), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($fixture);
        $expected = [];

        foreach ($fixture as $tool) {
            self::assertIsArray($tool);
            self::assertIsString($tool['outputSchema']);
            $tool['outputSchema'] = \constant(BundledSchemas::class.'::'.$tool['outputSchema']);
            $expected[] = $tool;
        }

        self::assertSame(self::keySorted($expected), self::keySorted($this->listedTools()));
    }

    #[TestDox('Each tool input pattern equals the pattern of its common.schema.json definition')]
    public function testInputPatternsEqualCommonDefinitions(): void
    {
        $definitions = self::specsJson('schemas/common.schema.json')['$defs'];
        self::assertIsArray($definitions);
        $checked = 0;

        foreach ($this->listedTools() as $tool) {
            foreach ($tool['inputSchema']['properties'] as $input => $property) {
                $pattern = $property['pattern'] ?? $property['items']['pattern'] ?? null;

                if (null === $pattern) {
                    continue;
                }

                $reference = self::PATTERN_DEFINITIONS[$input] ?? self::fail("Give the input {$tool['name']}.{$input} its definition.");
                self::assertSame($definitions[substr($reference, \strlen('common.schema.json#/$defs/'))]['pattern'], $pattern, "{$tool['name']}.{$input}");
                ++$checked;
            }
        }

        self::assertGreaterThan(0, $checked);
    }

    #[TestDox('The label input of comment_on_issue has the CommentLabel text of common.schema.json for each label that a writer chooses')]
    public function testCommentLabelTextsEqualCommonDefinition(): void
    {
        $definition = self::specsJson('schemas/common.schema.json')['$defs']['CommentLabel'];
        self::assertIsArray($definition);
        self::assertIsString($definition['description']);
        $tools = array_column($this->listedTools(), null, 'name');
        $toolText = $tools['comment_on_issue']['inputSchema']['properties']['label']['description'];
        self::assertIsString($toolText);

        foreach (array_diff($definition['enum'], ['question', 'answer', 'dismissal']) as $label) {
            self::assertSame(self::labelText($definition['description'], $label), self::labelText($toolText, $label), $label);
        }
    }

    #[TestDox('No output schema of tools/list has a closed set: each enum is under if or not, or a member of an anyOf with any string')]
    public function testOutputSchemasHaveNoClosedSet(): void
    {
        $closed = [];
        $open = 0;

        foreach ($this->listedTools() as $tool) {
            self::collectSets($tool['outputSchema'] ?? null, $tool['name'], $closed, $open);
        }

        self::assertSame([], $closed);
        self::assertGreaterThan(0, $open);
    }

    #[TestDox('No output schema of tools/list has a value limit outside if and not')]
    public function testOutputSchemasHaveNoValueLimit(): void
    {
        $limits = [];

        foreach ($this->listedTools() as $tool) {
            self::collectLimits($tool['outputSchema'] ?? null, $tool['name'], $limits);
        }

        self::assertSame([], $limits);
    }

    /**
     * @param list<string> $limits The paths of the value limits
     */
    private static function collectLimits(mixed $node, string $path, array &$limits): void
    {
        if (!\is_array($node)) {
            return;
        }

        foreach ($node as $key => $value) {
            if (\in_array($key, ['maxLength', 'minLength', 'pattern', 'maximum', 'minimum', 'exclusiveMaximum', 'exclusiveMinimum', 'multipleOf', 'maxItems', 'minItems', 'maxContains', 'minContains', 'maxProperties', 'minProperties'], true) && \is_scalar($value)) {
                $limits[] = "{$path}/{$key}";
            } elseif ('if' !== $key && 'not' !== $key) {
                self::collectLimits($value, "{$path}/{$key}", $limits);
            }
        }
    }

    /**
     * @param list<string> $closed The paths of the closed sets
     */
    private static function collectSets(mixed $node, string $path, array &$closed, int &$open, bool $openSetMember = false): void
    {
        if (!\is_array($node)) {
            return;
        }

        if (isset($node['enum']) && $openSetMember) {
            ++$open;
        } elseif (isset($node['enum'])) {
            $closed[] = $path;
        }

        $isOpenSet = \is_array($node['anyOf'] ?? null) && \in_array(['type' => 'string'], $node['anyOf'], true);

        foreach ($node as $key => $value) {
            if ('if' === $key || 'not' === $key) {
                continue;
            }

            if ('anyOf' === $key && $isOpenSet && \is_array($value)) {
                foreach ($value as $index => $member) {
                    self::collectSets($member, "{$path}/anyOf/{$index}", $closed, $open, true);
                }

                continue;
            }

            self::collectSets($value, "{$path}/{$key}", $closed, $open);
        }
    }

    private static function labelText(string $description, string $label): string
    {
        self::assertSame(1, preg_match('/\b'.$label.': [^.]+\./', $description, $match), "No text for {$label}.");

        return $match[0];
    }

    /**
     * JSON object members in key order, so a comparison ignores the member order of the serializer.
     */
    private static function keySorted(mixed $value): mixed
    {
        if (!\is_array($value)) {
            return $value;
        }

        if (!array_is_list($value)) {
            ksort($value);
        }

        return array_map(self::keySorted(...), $value);
    }

    /**
     * @return list<array{name: string, inputSchema: array{properties: array<string, array<string, mixed>>, required?: list<string>}, ...}>
     */
    private function listedTools(): array
    {
        $client = static::createClient();
        [, $secret] = self::storeToken(TenantFixtures::of(self::getContainer())->create());

        return new McpTestClient($client, $secret)->tools();
    }
}
