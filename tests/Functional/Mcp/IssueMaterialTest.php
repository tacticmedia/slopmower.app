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
 * D158: what an agent states about a new issue of a `by_issue` project, the approval that the project sets from it, and
 * `approve_plan` without a reviewer.
 */
final class IssueMaterialTest extends WebTestCase
{
    use ApiFixtures;
    use JsonApiAssertions;
    use McpAssertions;
    use ResetDatabase;

    private const array ISSUE = ['project' => 'SM', 'title' => 'Fix a typo in the README', 'category' => 'change'];
    private const string REASON = 'The guideline about typos.';
    private const string SESSION = 'billing-3f9a';

    private KernelBrowser $client;

    private User $user;

    private string $secret;

    private McpTestClient $mcp;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->user = TenantFixtures::of(self::getContainer())->create();
        $this->secret = self::storeToken($this->user)[1];
        $this->mcp = new McpTestClient($this->client, $this->secret);
        self::storeProject($this->user->getTenantId(), 'SM', ApprovalMode::ByIssue, notMaterialApproval: ApprovalMode::Self);
    }

    #[TestDox('The project sets the approval of a new issue of an agent: user for yes, and its two settings for no and unsure')]
    public function testProjectSetsTheApproval(): void
    {
        $approval = fn (string $material): string => $this->call('create_issue', self::ISSUE + ['material' => $material, 'materialReason' => self::REASON])['approval'];

        self::assertSame(['user', 'self', 'agent_review'], array_map($approval, ['yes', 'no', 'unsure']));
    }

    #[TestDox('The statement is the first entry of the issue, a comment of the agent with the session of the call, and no comment replaces it')]
    public function testStatementIsACommentThatStays(): void
    {
        $this->call('create_issue', self::ISSUE + ['problem' => 'The README says "recieve".', 'material' => 'no', 'materialReason' => ' '.self::REASON.' ', 'session' => self::SESSION]);

        $statement = $this->thread('SM-1')[0] ?? self::fail('The issue has the statement.');
        $replaced = self::assertToolError($this->mcp->callTool('comment_on_issue', ['issue' => 'SM-1', 'session' => self::SESSION, 'body' => 'Material: yes.', 'replaces' => $statement['id']]), 'invalid_input');

        self::assertSame(['comment', 'agent', 'Material: no. '.self::REASON, self::SESSION], [$statement['kind'], $statement['actor']['kind'], $statement['body'], $statement['session']]);
        self::assertSame([['field' => 'replaces', 'message' => 'No comment replaces the statement of create_issue about the approval.']], $replaced['details']['violations'] ?? null);
    }

    #[TestDox('An agent is refused without material, with an approval other than user, and without a reason, and stores no issue')]
    public function testRefusals(): void
    {
        $field = fn (array $arguments): array => array_column(self::assertToolError($this->mcp->callTool('create_issue', self::ISSUE + $arguments), 'invalid_input')['details']['violations'] ?? [], 'field');

        self::assertSame([['material'], ['approval'], ['materialReason'], ['materialReason']], array_map($field, [
            [],
            ['approval' => 'self', 'material' => 'no', 'materialReason' => self::REASON],
            ['material' => 'no'],
            ['material' => 'no', 'materialReason' => ' '],
        ]));
        self::assertSame([], $this->call('list_issues', ['project' => 'SM'])['items']);
    }

    #[TestDox('The approval user of an agent needs no material and writes no statement, and the server ignores material in a project of another mode')]
    public function testApprovalUserAndAnotherMode(): void
    {
        self::storeProject($this->user->getTenantId(), 'DOC', ApprovalMode::AgentReview);

        $raised = $this->call('create_issue', self::ISSUE + ['approval' => 'user', 'material' => 'no', 'materialReason' => self::REASON]);
        $otherMode = $this->call('create_issue', ['project' => 'DOC'] + self::ISSUE + ['material' => 'yes', 'materialReason' => self::REASON]);

        self::assertSame(['user', 'agent_review'], [$raised['approval'], $otherMode['approval']]);
        self::assertSame([[], []], [$this->thread('SM-1'), $this->thread('DOC-1')]);
    }

    #[TestDox('approve_plan without reviewer is refused on issue in user and on reviewer in agent_review, with the step, and approves the own plan in self')]
    public function testApprovePlanWithoutReviewer(): void
    {
        $approve = function (string $material): array {
            $key = $this->call('create_issue', self::ISSUE + ['material' => $material, 'materialReason' => self::REASON])['key'];
            $planRevision = $this->call('update_issue', ['issue' => $key, 'session' => self::SESSION, 'plan' => 'Correct the word.'])['planRevision'];

            return $this->mcp->callTool('approve_plan', ['issue' => $key, 'session' => self::SESSION, 'planRevision' => $planRevision, 'reviewNote' => 'The plan corrects the word of the problem.']);
        };

        $inUser = self::assertToolError($approve('yes'), 'invalid_input');
        $inAgentReview = self::assertToolError($approve('unsure'), 'invalid_input');
        $inSelf = self::assertToolResult($this->mcp, $approve('no'), 'approve_plan');

        self::assertSame(['issue'], array_column($inUser['details']['violations'] ?? [], 'field'));
        self::assertSame([['field' => 'reviewer', 'message' => 'The approval of this issue is agent_review: let another agent review the plan, and send its name.']], $inAgentReview['details']['violations'] ?? null);
        self::assertTrue($inSelf['planApproved']);
    }

    #[TestDox('I6 of a token sets the approval from material, and I6 of a user takes an approval and ignores material')]
    public function testRestCreate(): void
    {
        $issue = ['title' => 'Fix a typo in the README', 'category' => 'change'];

        $ofToken = self::assertApiResponse(self::bearerRequest($this->client, $this->secret, 'POST', '/api/v1/projects/SM/issues', $issue + ['material' => 'no', 'materialReason' => self::REASON]), 201, 'issue.schema.json#/$defs/IssueWriteResult');
        $withoutMaterial = self::assertApiError(self::bearerRequest($this->client, $this->secret, 'POST', '/api/v1/projects/SM/issues', $issue), 422, 'invalid_input');
        $this->client->loginUser($this->user, 'web');
        $ofUser = self::assertApiResponse(self::apiRequest($this->client, 'POST', '/api/v1/projects/SM/issues', $issue + ['approval' => 'agent_review', 'material' => 'yes']), 201, 'issue.schema.json#/$defs/IssueWriteResult');

        self::assertSame(['self', 'agent_review'], [$ofToken['approval'], $ofUser['approval']]);
        self::assertSame(['material'], array_column($withoutMaterial['details']['violations'] ?? [], 'field'));
        self::assertSame([1, 0], [\count($this->thread('SM-1')), \count($this->thread($ofUser['key']))]);
    }

    /**
     * @return list<array<string, mixed>> The entries of the issue, oldest first
     */
    private function thread(string $issue): array
    {
        return $this->call('get_issue', ['issue' => $issue, 'fields' => ['thread'], 'history' => true])['thread'];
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
