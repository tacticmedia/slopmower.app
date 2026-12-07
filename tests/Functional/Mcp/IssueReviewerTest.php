<?php

declare(strict_types=1);

namespace App\Tests\Functional\Mcp;

use App\Domain\Issue\ApprovalMode;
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
 * D166: the builder is no reviewer. The session AUTHOR writes the plan of SM-1 in the agent_review project SM, and the
 * user releases its claim, so the session BUILDER holds the issue from then on.
 */
final class IssueReviewerTest extends WebTestCase
{
    use ApiFixtures;
    use JsonApiAssertions;
    use McpAssertions;
    use ResetDatabase;

    private const string AUTHOR = 'billing-3f9a';
    private const string BUILDER = 'billing-77c0';
    private const string REVIEWER = 'billing-77c0-r1a2';
    private const string REVIEW_NOTE = 'The plan covers the rounding and its test.';
    private const string ISSUE = 'issue.schema.json#/$defs/IssueWriteResult';

    private KernelBrowser $client;

    private User $user;

    private McpTestClient $mcp;

    private string $planRevision;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->user = TenantFixtures::of(self::getContainer())->create();
        $this->mcp = new McpTestClient($this->client, self::storeToken($this->user)[1]);
        self::storeProject($this->user->getTenantId(), 'SM', ApprovalMode::AgentReview);
        $this->call('create_issue', ['project' => 'SM', 'title' => 'Round invoice totals once', 'category' => 'change', 'problem' => 'Invoice totals round each line.', 'status' => 'todo']);
        $this->planRevision = $this->call('update_issue', ['issue' => 'SM-1', 'session' => self::AUTHOR, 'plan' => 'Round once per invoice.'])['planRevision'];
        $this->client->loginUser($this->user, 'web');
        self::assertApiResponse(self::apiRequest($this->client, 'POST', '/api/v1/issues/SM-1/release'), 200, self::ISSUE);
    }

    #[TestDox('approve_plan refuses the session of the call and the plan author as reviewer, and the thread and the updates name the plan author beside the reviewer')]
    public function testPlanApproval(): void
    {
        $start = $this->call('get_issue_updates', ['project' => 'SM'])['cursor'];
        $approval = ['issue' => 'SM-1', 'session' => self::BUILDER, 'planRevision' => $this->planRevision, 'reviewNote' => self::REVIEW_NOTE];

        $refusals = [
            $this->refusal('approve_plan', $approval + ['reviewer' => self::BUILDER]),
            $this->refusal('approve_plan', $approval + ['reviewer' => self::AUTHOR]),
        ];
        $this->call('approve_plan', $approval + ['reviewer' => self::REVIEWER]);
        $entry = array_last($this->call('get_issue', ['issue' => 'SM-1', 'fields' => ['thread']])['thread']);
        $update = array_last($this->call('get_issue_updates', ['project' => 'SM', 'cursor' => $start, 'session' => 'billing-0000'])['entries']);
        $rest = self::assertApiResponse(self::apiRequest($this->client, 'GET', '/api/v1/issues/SM-1'), 200, 'issue.schema.json#/$defs/IssueDetail');

        self::assertSame(['reviewer', 'reviewer'], array_column($refusals, 'field'));
        self::assertSame(['plan_approved', self::BUILDER, self::REVIEWER, self::AUTHOR], [$entry['kind'], $entry['session'], $entry['reviewer'], $entry['planSession']]);
        self::assertSame(['plan_approved', self::AUTHOR], [$update['entry']['kind'], $update['entry']['planSession']]);
        self::assertSame(self::AUTHOR, array_last($rest['thread'])['planSession']);
    }

    #[TestDox('In agent_review an agent sets approved only from in_review, with a reviewer that is not its own session')]
    public function testEndFromInReview(): void
    {
        $this->call('approve_plan', ['issue' => 'SM-1', 'session' => self::BUILDER, 'planRevision' => $this->planRevision, 'reviewer' => self::REVIEWER, 'reviewNote' => self::REVIEW_NOTE]);
        $issue = ['issue' => 'SM-1', 'session' => self::BUILDER];
        $this->call('set_issue_status', $issue + ['status' => 'in_progress']);
        $this->call('update_issue', $issue + ['result' => 'Totals round once per invoice.']);
        $review = ['status' => 'approved', 'note' => 'The test passes.'];

        $fromInProgress = $this->refusal('set_issue_status', $issue + $review + ['reviewer' => self::REVIEWER]);
        $this->call('set_issue_status', $issue + ['status' => 'in_review', 'firstCommitAuthoredAt' => 'none']);
        $byBuilder = $this->refusal('set_issue_status', $issue + $review + ['reviewer' => self::BUILDER]);
        $approved = $this->call('set_issue_status', $issue + $review + ['reviewer' => self::REVIEWER]);

        self::assertSame(['status', 'reviewer'], [$fromInProgress['field'], $byBuilder['field']]);
        self::assertSame('approved', $approved['status']);
    }

    #[TestDox('wont_do of a bug from an agent needs a reviewer, also in self')]
    public function testWontDoOfABug(): void
    {
        self::storeProject($this->user->getTenantId(), 'OPS');
        $bug = ['issue' => $this->call('create_issue', ['project' => 'OPS', 'title' => 'Totals differ by a cent', 'category' => 'bug', 'problem' => 'A total differs by a cent.', 'status' => 'todo'])['key'], 'session' => self::BUILDER, 'status' => 'wont_do', 'note' => 'A duplicate of SM-1.'];

        $refused = $this->refusal('set_issue_status', $bug);
        $dismissed = $this->call('set_issue_status', $bug + ['reviewer' => self::REVIEWER]);

        self::assertSame('reviewer', $refused['field']);
        self::assertSame('wont_do', $dismissed['status']);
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

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed> The first violation
     */
    private function refusal(string $tool, array $arguments): array
    {
        $error = self::assertToolError($this->mcp->callTool($tool, $arguments), 'invalid_input');

        return $error['details']['violations'][0] ?? [];
    }
}
