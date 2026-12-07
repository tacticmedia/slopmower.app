<?php

declare(strict_types=1);

namespace App\Tests\Functional\Mcp;

use App\Domain\Issue\ApprovalMode;
use App\Entity\User;
use App\Tests\Support\Api\ApiFixtures;
use App\Tests\Support\Database\ResetDatabase;
use App\Tests\Support\Fixtures\TenantFixtures;
use App\Tests\Support\Mcp\McpAssertions;
use App\Tests\Support\Mcp\McpTestClient;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * The field_changed entries of `update_issue` (D149). The agent of a token for all repositories works on the issues of
 * the project SM.
 */
final class IssueFieldChangesTest extends WebTestCase
{
    use ApiFixtures;
    use ClockSensitiveTrait;
    use McpAssertions;
    use ResetDatabase;

    private const string PROBLEM = 'Invoice totals round each line. Done when a test with three lines of 0.335 gives 1.01.';
    private const string SESSION = 'billing-3f9a';

    private KernelBrowser $client;

    private User $user;

    private McpTestClient $mcp;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->user = TenantFixtures::of(self::getContainer())->create();
        $this->mcp = new McpTestClient($this->client, self::storeToken($this->user)[1]);
    }

    #[TestDox('update_issue changes the category with a field_changed entry and a new lastActivityAt but without a new updatedAt, and an agent cannot change it on an ended issue')]
    public function testCategoryChange(): void
    {
        self::storeProject($this->user->getTenantId(), 'SM');
        self::mockTime('2026-11-25 09:00:00');
        $created = $this->call('create_issue', ['project' => 'SM', 'title' => 'Round invoice totals once', 'category' => 'change', 'problem' => self::PROBLEM]);
        self::mockTime('2026-11-25 10:00:00');

        $changed = $this->call('update_issue', ['issue' => 'SM-1', 'category' => 'bug']);
        $summary = $this->call('list_issues', ['project' => 'SM'])['items'][0];
        $thread = $this->call('get_issue', ['issue' => 'SM-1', 'history' => true] + self::WHOLE_ISSUE)['thread'];
        $this->call('set_issue_status', ['issue' => 'SM-1', 'status' => 'wont_do', 'note' => 'SM-9 covers it.', 'reviewer' => 'bug-reviewer']);
        $ended = $this->refusal('update_issue', ['issue' => 'SM-1', 'category' => 'change']);

        self::assertSame(['bug', $created['updatedAt'], '2026-11-25T10:00:00Z'], [$summary['category'], $changed['updatedAt'], $summary['lastActivityAt']]);
        self::assertSame([['section_changed', 'problem', null], ['field_changed', null, 'category']], array_map(static fn (array $entry): array => [$entry['kind'], $entry['section'], $entry['field']], $thread));
        self::assertSame(['issue', 'bug'], [$ended['field'], $this->call('get_issue', ['issue' => 'SM-1'] + self::WHOLE_ISSUE)['issue']['category']]);
    }

    #[TestDox('update_issue writes one field_changed entry per changed field, with the values before and after, and none for an equal value')]
    public function testFieldChangedEntries(): void
    {
        self::storeProject($this->user->getTenantId(), 'SM', ApprovalMode::ByIssue);
        $this->call('create_issue', ['project' => 'SM', 'title' => 'Round invoice totals', 'category' => 'change', 'material' => 'no', 'materialReason' => 'A typo.']);
        $issue = ['issue' => 'SM-1'];

        $this->call('update_issue', $issue + ['title' => 'Round invoice totals once', 'category' => 'bug', 'requester' => 'agent', 'assignee' => 'user']);
        $this->call('update_issue', $issue + ['approval' => 'user', 'requester' => 'user']);
        $this->call('update_issue', $issue + ['title' => 'Round invoice totals once', 'category' => 'bug', 'approval' => 'user', 'requester' => 'user', 'assignee' => 'user']);

        self::assertSame([
            ['agent', 'requester', 'user', 'agent'],
            ['agent', 'assignee', 'agent', 'user'],
            ['agent', 'category', 'change', 'bug'],
            ['agent', 'title', 'Round invoice totals', 'Round invoice totals once'],
            ['agent', 'approval', 'agent_review', 'user'],
            ['agent', 'requester', 'agent', 'user'],
        ], array_map(static fn (array $entry): array => [$entry['actor']['kind'], $entry['field'], $entry['oldValue'], $entry['newValue']], $this->call('get_issue', $issue + ['history' => true, 'kind' => ['field_changed']] + self::WHOLE_ISSUE)['thread']));
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed> The structuredContent, checked against the output schema of the tool
     */
    private function call(string $tool, array $arguments): array
    {
        return self::assertToolResult($this->mcp, $this->mcp->callTool($tool, self::withSession($tool, $arguments)), $tool);
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array{field: string, message: string} The violation of an invalid_input result
     */
    private function refusal(string $tool, array $arguments): array
    {
        $violations = self::assertToolError($this->mcp->callTool($tool, self::withSession($tool, $arguments)), 'invalid_input')['details']['violations'] ?? null;
        self::assertIsArray($violations);
        self::assertCount(1, $violations);

        return $violations[0];
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed>
     */
    private static function withSession(string $tool, array $arguments): array
    {
        return \in_array($tool, ['update_issue', 'set_issue_status'], true) ? $arguments + ['session' => self::SESSION] : $arguments;
    }
}
