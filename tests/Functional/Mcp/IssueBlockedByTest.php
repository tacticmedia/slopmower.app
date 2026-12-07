<?php

declare(strict_types=1);

namespace App\Tests\Functional\Mcp;

use App\Entity\User;
use App\Tests\Support\Api\ApiFixtures;
use App\Tests\Support\Contract\JsonApiAssertions;
use App\Tests\Support\Database\ResetDatabase;
use App\Tests\Support\Fixtures\TenantFixtures;
use App\Tests\Support\Mcp\McpAssertions;
use App\Tests\Support\Mcp\McpTestClient;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * D172: an issue summary names the open issues that block the issue. SM-1 is blocked by SM-3 and DOC-1, and SM-2 by
 * SM-3; DOC-1 is in another project.
 */
final class IssueBlockedByTest extends WebTestCase
{
    use ApiFixtures;
    use JsonApiAssertions;
    use McpAssertions;
    use ResetDatabase;

    private KernelBrowser $client;

    private User $user;

    private McpTestClient $mcp;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->user = TenantFixtures::of(self::getContainer())->create();
        $this->mcp = new McpTestClient($this->client, self::storeToken($this->user)[1]);
        self::storeProject($this->user->getTenantId(), 'SM');
        self::storeProject($this->user->getTenantId(), 'DOC');

        foreach (['SM', 'SM', 'SM', 'DOC'] as $project) {
            $this->call('create_issue', ['project' => $project, 'title' => 'Round invoice totals once', 'category' => 'change', 'problem' => 'Invoice totals round each line.', 'status' => 'todo']);
        }

        foreach ([['SM-1', 'SM-3'], ['SM-1', 'DOC-1'], ['SM-2', 'SM-3']] as [$issue, $target]) {
            $this->call('link_issues', ['issue' => $issue, 'target' => $target, 'kind' => 'blocked_by', 'note' => 'Needs the rounding helper first.']);
        }
    }

    #[TestDox('list_issues and I1 give the open blockers in key order, and nothing for an issue without one')]
    public function testListShowsOpenBlockers(): void
    {
        $tool = $this->call('list_issues', ['project' => 'SM']);
        $this->client->loginUser($this->user, 'web');
        $rest = self::assertApiResponse(self::apiRequest($this->client, 'GET', '/api/v1/projects/SM/issues'), 200, 'lists.schema.json#/$defs/IssuePage');

        $blockers = static fn (array $page): array => array_column(array_map(static fn (array $item): array => [$item['key'], $item['blockedBy'] ?? null], $page['items']), 1, 0);
        $expected = ['SM-1' => ['DOC-1', 'SM-3'], 'SM-2' => ['SM-3'], 'SM-3' => null];
        self::assertSame($expected, $blockers($tool));
        self::assertSame($expected, $blockers($rest));
        self::assertArrayNotHasKey('blockedBy', $tool['items'][array_search('SM-3', array_column($tool['items'], 'key'), true)]);
    }

    #[TestDox('An ended blocker blocks no more')]
    public function testEndedBlocker(): void
    {
        $this->call('set_issue_status', ['issue' => 'SM-3', 'session' => 'billing-3f9a', 'status' => 'wont_do', 'note' => 'SM-9 covers it.']);

        $items = $this->call('list_issues', ['project' => 'SM'])['items'];

        self::assertSame(['SM-1' => ['DOC-1'], 'SM-2' => null], array_column(array_map(static fn (array $item): array => [$item['key'], $item['blockedBy'] ?? null], $items), 1, 0));
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed>
     */
    private function call(string $tool, array $arguments): array
    {
        return self::assertToolResult($this->mcp, $this->mcp->callTool($tool, $arguments), $tool);
    }
}
