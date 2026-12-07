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
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * D167: an agent states the author time of the first commit at a move to in_review or done. The plan of SM-1 is
 * approved at 09:00:00Z, and SM-1 is in in_progress.
 */
final class IssueFirstCommitTest extends WebTestCase
{
    use ApiFixtures;
    use ClockSensitiveTrait;
    use JsonApiAssertions;
    use McpAssertions;
    use ResetDatabase;

    private const string SESSION = 'billing-3f9a';
    private const array ISSUE = ['issue' => 'SM-1', 'session' => self::SESSION];

    private KernelBrowser $client;

    private User $user;

    private McpTestClient $mcp;

    private string $secret;

    protected function setUp(): void
    {
        self::mockTime('2026-11-25 09:00:00');
        $this->client = static::createClient();
        $this->user = TenantFixtures::of(self::getContainer())->create();
        $this->secret = self::storeToken($this->user)[1];
        $this->mcp = new McpTestClient($this->client, $this->secret);
        self::storeProject($this->user->getTenantId(), 'SM');
        $this->call('create_issue', ['project' => 'SM', 'title' => 'Round invoice totals once', 'category' => 'change', 'problem' => 'Invoice totals round each line.', 'status' => 'todo']);
        $this->call('update_issue', self::ISSUE + ['plan' => 'Round once per invoice.', 'result' => 'Branch sm-1.']);
        self::approveOwnPlan($this->mcp, 'SM-1', self::SESSION);
        $this->call('set_issue_status', self::ISSUE + ['status' => 'in_progress']);
    }

    #[TestDox('An agent move to in_review needs firstCommitAuthoredAt, an ISO 8601 time with its offset or none')]
    public function testStatementRequired(): void
    {
        $refusals = array_map(
            fn (array $statement): array => $this->refusal('set_issue_status', self::ISSUE + ['status' => 'in_review'] + $statement),
            [[], ['firstCommitAuthoredAt' => 'yesterday'], ['firstCommitAuthoredAt' => '2026-02-30T10:00:00Z'], ['firstCommitAuthoredAt' => '2026-11-25 08:00:00']],
        );

        self::assertSame(array_fill(0, 4, 'firstCommitAuthoredAt'), array_column($refusals, 'field'));
        self::assertSame('in_review', $this->call('set_issue_status', self::ISSUE + ['status' => 'in_review', 'firstCommitAuthoredAt' => 'none'])['status']);
    }

    #[TestDox('The issue keeps the earliest stated time, and list_issues and I1 mark it when it is before the plan approval')]
    public function testListMark(): void
    {
        $this->call('set_issue_status', self::ISSUE + ['status' => 'in_review', 'firstCommitAuthoredAt' => '2026-11-25T19:30:00+10:30']);
        $atApproval = $this->listedIssue();
        $this->call('set_issue_status', self::ISSUE + ['status' => 'in_progress']);
        self::assertApiResponse(self::bearerRequest($this->client, $this->secret, 'POST', '/api/v1/issues/SM-1/status', ['session' => self::SESSION, 'status' => 'in_review', 'firstCommitAuthoredAt' => '2026-11-25T18:29:59+10:30']), 200, 'issue.schema.json#/$defs/IssueWriteResult');
        $this->call('set_issue_status', self::ISSUE + ['status' => 'in_progress']);
        $this->call('set_issue_status', self::ISSUE + ['status' => 'in_review', 'firstCommitAuthoredAt' => '2026-11-25T09:30:00Z']);

        $rest = self::assertApiResponse(self::bearerRequest($this->client, $this->secret, 'GET', '/api/v1/projects/SM/issues'), 200, 'lists.schema.json#/$defs/IssuePage');

        self::assertArrayNotHasKey('commitsBeforeApproval', $atApproval, 'A time equal to the approval is not before it.');
        self::assertTrue($this->listedIssue()['commitsBeforeApproval'] ?? null);
        self::assertTrue($rest['items'][0]['commitsBeforeApproval']);
    }

    #[TestDox('A user moves an issue to in_review without a statement')]
    public function testUserMove(): void
    {
        $this->client->loginUser($this->user, 'web');

        $moved = self::assertApiResponse(self::apiRequest($this->client, 'POST', '/api/v1/issues/SM-1/status', ['status' => 'in_review']), 200, 'issue.schema.json#/$defs/IssueWriteResult');

        self::assertSame('in_review', $moved['status']);
    }

    /**
     * @return array<string, mixed>
     */
    private function listedIssue(): array
    {
        return $this->call('list_issues', ['project' => 'SM'])['items'][0];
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
