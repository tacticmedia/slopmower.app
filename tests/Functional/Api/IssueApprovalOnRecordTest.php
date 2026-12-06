<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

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
 * D163: each approval that an issue shows has a source in its history.
 */
final class IssueApprovalOnRecordTest extends WebTestCase
{
    use ApiFixtures;
    use JsonApiAssertions;
    use McpAssertions;
    use ResetDatabase;

    private const array ISSUE = ['title' => 'Fix a typo in the README', 'category' => 'change', 'problem' => 'The README says "recieve".', 'status' => 'todo'];

    private KernelBrowser $client;

    private User $user;

    private McpTestClient $mcp;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->user = TenantFixtures::of(self::getContainer())->create();
        $this->mcp = new McpTestClient($this->client, self::storeToken($this->user)[1]);
        $this->client->loginUser($this->user, 'web');
    }

    #[TestDox('An issue that ended before its project took by_issue shows no approval in get_issue, list_issues, and I2')]
    public function testEndedIssueShowsNoApproval(): void
    {
        self::storeProject($this->user->getTenantId(), 'SM', ApprovalMode::AgentReview);
        $this->create();
        $this->moveIssue('SM-1', ['status' => 'wont_do', 'note' => 'Not needed.']);

        $this->setProjectMode('by_issue');

        $item = $this->call('list_issues', ['project' => 'SM', 'status' => 'wont_do'])['items'][0] ?? self::fail('The list has the issue.');
        $rest = self::assertApiResponse(self::apiRequest($this->client, 'GET', '/api/v1/issues/SM-1'), 200, 'issue.schema.json#/$defs/IssueDetail');
        self::assertArrayNotHasKey('approval', $this->call('get_issue', ['issue' => 'SM-1'])['issue']);
        self::assertArrayNotHasKey('approval', $item);
        self::assertNull($rest['issue']['approval']);
        self::assertSame([], $this->approvalEntries('SM-1'));
    }

    #[TestDox('A user that sets the approval of such an issue writes an entry without an old value')]
    public function testFirstApprovalOfEndedIssue(): void
    {
        self::storeProject($this->user->getTenantId(), 'SM', ApprovalMode::AgentReview);
        $this->create();
        $this->moveIssue('SM-1', ['status' => 'wont_do', 'note' => 'Not needed.']);
        $this->setProjectMode('by_issue');

        self::assertApiResponse(self::apiRequest($this->client, 'PATCH', '/api/v1/issues/SM-1', ['approval' => 'self']), 200, 'issue.schema.json#/$defs/IssueWriteResult');

        self::assertSame('self', $this->call('get_issue', ['issue' => 'SM-1'])['issue']['approval']);
        self::assertSame([['user', null, 'self']], $this->approvalEntries('SM-1'));
    }

    #[TestDox('An ended issue of a project in another mode shows the mode of the project')]
    public function testEndedIssueOfAnotherModeShowsTheProjectMode(): void
    {
        self::storeProject($this->user->getTenantId(), 'SM', ApprovalMode::AgentReview);
        $this->create();

        $this->moveIssue('SM-1', ['status' => 'wont_do', 'note' => 'Not needed.']);

        self::assertSame('agent_review', $this->call('get_issue', ['issue' => 'SM-1'])['issue']['approval']);
    }

    #[TestDox('A change of the project to by_issue stores the former mode on each open issue without one, with an entry of the user')]
    public function testProjectChangeStoresFormerMode(): void
    {
        self::storeProject($this->user->getTenantId(), 'SM', ApprovalMode::AgentReview);
        $this->create();

        $this->setProjectMode('by_issue');
        $this->setProjectMode('by_issue');

        self::assertSame('agent_review', $this->call('get_issue', ['issue' => 'SM-1'])['issue']['approval']);
        self::assertSame([['user', null, 'agent_review']], $this->approvalEntries('SM-1'));
    }

    #[TestDox('A new issue of a by_issue project keeps its approval user when the project leaves by_issue and takes it again')]
    public function testNewIssueStoresItsApproval(): void
    {
        self::storeProject($this->user->getTenantId(), 'SM', ApprovalMode::ByIssue);
        $this->create();

        $this->setProjectMode('agent_review');
        $this->setProjectMode('by_issue');

        self::assertSame('user', $this->call('get_issue', ['issue' => 'SM-1'])['issue']['approval']);
        self::assertSame([], $this->approvalEntries('SM-1'));
    }

    #[TestDox('An ended issue without an approval that a user takes back stores user, with an entry of the user')]
    public function testReopenedIssueStoresUser(): void
    {
        self::storeProject($this->user->getTenantId(), 'SM', ApprovalMode::Self);
        $this->create();
        $this->moveIssue('SM-1', ['status' => 'wont_do', 'note' => 'Not needed.']);
        $this->setProjectMode('by_issue');

        $this->moveIssue('SM-1', ['status' => 'todo']);

        self::assertSame('user', $this->call('get_issue', ['issue' => 'SM-1'])['issue']['approval']);
        self::assertSame([['user', null, 'user']], $this->approvalEntries('SM-1'));
    }

    private function create(): void
    {
        self::assertApiResponse(self::apiRequest($this->client, 'POST', '/api/v1/projects/SM/issues', self::ISSUE), 201, 'issue.schema.json#/$defs/IssueWriteResult');
    }

    /**
     * @param array<string, string> $body
     */
    private function moveIssue(string $issue, array $body): void
    {
        self::assertApiResponse(self::apiRequest($this->client, 'POST', "/api/v1/issues/{$issue}/status", $body), 200, 'issue.schema.json#/$defs/IssueWriteResult');
    }

    private function setProjectMode(string $mode): void
    {
        self::apiRequest($this->client, 'PATCH', '/api/v1/projects/SM', ['approvalMode' => $mode]);
        self::assertResponseIsSuccessful();
    }

    /**
     * @return list<array{string, string|null, string}> The actor kind, the old value, and the new value of each change of the approval, oldest first
     */
    private function approvalEntries(string $issue): array
    {
        $thread = $this->call('get_issue', ['issue' => $issue, 'fields' => ['thread'], 'history' => true, 'kind' => ['field_changed']])['thread'];

        return array_values(array_map(
            static fn (array $entry): array => [$entry['actor']['kind'], $entry['oldValue'] ?? null, $entry['newValue']],
            array_filter($thread, static fn (array $entry): bool => 'approval' === $entry['field']),
        ));
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed> The structuredContent, checked against the output schema of the tool
     */
    private function call(string $tool, array $arguments): array
    {
        return self::assertToolResult($this->mcp, $this->mcp->callTool($tool, $arguments), $tool);
    }
}
