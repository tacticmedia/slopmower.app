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

/**
 * The default thread of `get_issue` (D123). The agent of a token for all repositories works on the issues of the
 * project SM.
 */
final class IssueDefaultThreadTest extends WebTestCase
{
    use ApiFixtures;
    use McpAssertions;
    use ResetDatabase;

    private const string PROBLEM = 'Invoice totals round each line. Done when a test with three lines of 0.335 gives 1.01.';
    private const string PLAN = '1. Add `TaxRounding::perInvoice()`. 2. Test three lines of 0.335.';
    private const string REVIEWER = 'plan-reviewer';
    private const string REVIEW_NOTE = 'The plan covers the rounding and its test.';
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

    #[TestDox('get_issue without history keeps only a comment, a status change with a note, and a plan approval with a review note, and history keeps every entry')]
    public function testDefaultThreadKeepsEntriesWithText(): void
    {
        self::storeProject($this->user->getTenantId(), 'SM', ApprovalMode::AgentReview);
        $issue = ['issue' => $this->call('create_issue', ['project' => 'SM', 'title' => 'Round invoice totals once', 'category' => 'change', 'problem' => self::PROBLEM, 'status' => 'todo'])['key']];
        $this->call('update_issue', $issue + ['category' => 'bug']);
        $planRevision = $this->call('update_issue', $issue + ['plan' => self::PLAN])['planRevision'];
        $this->client->loginUser($this->user, 'web');
        self::assertSame(200, self::apiRequest($this->client, 'POST', '/api/v1/issues/SM-1/plan-approval', ['planRevision' => $planRevision])->getStatusCode());
        $this->call('approve_plan', $issue + ['planRevision' => $planRevision, 'reviewer' => self::REVIEWER, 'reviewNote' => self::REVIEW_NOTE]);
        $this->call('comment_on_issue', $issue + ['body' => 'The test is next.']);
        $this->call('set_issue_status', $issue + ['status' => 'in_progress']);
        $this->call('set_issue_status', $issue + ['status' => 'todo', 'note' => 'Waits for SM-9.']);
        $thread = fn (bool $history): array => $this->call('get_issue', $issue + ['history' => $history] + self::WHOLE_ISSUE)['thread'];

        self::assertSame(
            [['plan_approved', self::REVIEW_NOTE], ['comment', 'The test is next.'], ['status_changed', 'Waits for SM-9.']],
            array_map(static fn (array $entry): array => [$entry['kind'], $entry['reviewNote'] ?? $entry['body'] ?? $entry['note']], $thread(false)),
        );
        self::assertSame(
            ['section_changed', 'field_changed', 'section_changed', 'plan_approved', 'plan_approved', 'comment', 'status_changed', 'status_changed'],
            array_column($thread(true), 'kind'),
        );
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed> The structuredContent, checked against the output schema of the tool
     */
    private function call(string $tool, array $arguments): array
    {
        $arguments = \in_array($tool, ['update_issue', 'set_issue_status', 'approve_plan', 'comment_on_issue'], true) ? $arguments + ['session' => self::SESSION] : $arguments;

        return self::assertToolResult($this->mcp, $this->mcp->callTool($tool, $arguments), $tool);
    }
}
