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
 * docs/specs/mcp.md section 4.29 and I10 of docs/specs/rest-api-issues.md. The agent of a token works on the project SM,
 * and the user writes through the session.
 */
final class IssueUpdatesTest extends WebTestCase
{
    use ApiFixtures;
    use JsonApiAssertions;
    use McpAssertions;
    use ResetDatabase;

    private const string SESSION = 'billing-3f9a';
    private const string OTHER_SESSION = 'billing-7c21';
    private const string PROBLEM = 'Invoice totals round each line. Done when a test with three lines of 0.335 gives 1.01.';
    private const string PLAN = '1. Add `TaxRounding::perInvoice()`. 2. Test three lines of 0.335.';

    private KernelBrowser $client;

    private User $user;

    private string $secret;

    private McpTestClient $mcp;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->user = TenantFixtures::of(self::getContainer())->create();
        [, $this->secret] = self::storeToken($this->user);
        $this->mcp = new McpTestClient($this->client, $this->secret);
        $this->client->loginUser($this->user, 'web');
    }

    #[TestDox('With a cursor, the agent gets the comment, the answers, and the plan approval of the user, without its own entries and a replaced entry, and the user gets only the entries of the agent')]
    public function testAgentGetsTheWritesOfTheUser(): void
    {
        self::storeProject($this->user->getTenantId(), 'SM', ApprovalMode::User);
        $this->call('create_issue', ['project' => 'SM', 'title' => 'Round invoice totals once', 'category' => 'change', 'problem' => self::PROBLEM, 'status' => 'todo']);
        $planRevision = $this->call('update_issue', ['issue' => 'SM-1', 'plan' => self::PLAN])['planRevision'];
        $this->call('comment_on_issue', ['issue' => 'SM-1', 'body' => 'One choice before the work.', 'questions' => [['question' => 'Remove `round()` in 3.0?']]]);
        $this->call('set_issue_status', ['issue' => 'SM-1', 'status' => 'todo', 'waitingFor' => 'requester']);
        $start = $this->call('get_issue_updates', ['project' => 'SM']);
        $question = $this->call('list_comments', ['project' => 'SM', 'label' => ['question']])['items'][0]['id'];

        $this->userWrites('POST', 'comments', ['body' => 'Use Money for the amounts.']);
        $this->userWrites('POST', 'comments', ['body' => '', 'replaces' => $question, 'questions' => [['question' => 'Remove `round()` in 3.0?', 'answer' => 'Yes']]]);
        $this->call('comment_on_issue', ['issue' => 'SM-1', 'body' => 'I wait for the approval.']);
        $this->userWrites('PATCH', '', ['problem' => self::PROBLEM.' Also for credit notes.']);
        $this->userWrites('PATCH', '', ['problem' => self::PROBLEM.' Also for credit notes and refunds.']);
        $approved = $this->userWrites('POST', 'plan-approval', ['planRevision' => $planRevision]);
        $updates = $this->call('get_issue_updates', ['project' => 'SM', 'cursor' => $start['cursor']]);
        $ofUser = self::assertApiResponse(self::apiRequest($this->client, 'GET', "/api/v1/projects/SM/updates?cursor={$start['cursor']}"), 200, 'issue.schema.json#/$defs/IssueUpdatesPage');
        $answer = $this->call('get_issue', ['issue' => 'SM-1', 'fields' => ['thread'], 'label' => ['answer'], 'limit' => 1])['thread'][0];
        $row = static fn (array $item): array => [$item['entry']['kind'], $item['entry']['label'], $item['entry']['actor']['kind'], $item['entry']['body'], $item['entry']['chars'], $item['entry']['to']];

        $requester = ['kind' => 'user', 'userId' => $this->user->getId()->toString(), 'name' => $this->user->getLogin()];
        $assignee = ['kind' => 'agent', 'userId' => null, 'name' => null];
        self::assertSame(self::withoutNulls(['cursor' => 4, 'hasMore' => false, 'issues' => [['key' => 'SM-1', 'title' => 'Round invoice totals once', 'category' => 'change', 'status' => 'todo', 'approval' => 'user', 'claim' => null, 'requester' => $requester, 'assignee' => $assignee, 'waitingFor' => 'requester', 'updatedAt' => $start['issues'][0]['updatedAt'], 'lastActivityAt' => $start['issues'][0]['updatedAt']]], 'entries' => []]), $start);
        self::assertSame([
            ['comment', 'comment', 'user', null, \strlen('Use Money for the amounts.'), null],
            ['comment', 'answer', 'user', null, mb_strlen('Remove `round()` in 3.0?Yes'), null],
            ['section_changed', null, 'user', null, 0, null],
            ['plan_approved', null, 'user', null, 0, null],
            ['status_changed', null, 'user', null, 0, 'todo'],
        ], array_map($row, $updates['entries']));
        self::assertSame([[], $question], [$updates['entries'][1]['entry']['questions'], $updates['entries'][1]['entry']['replaces']], 'An entry of the updates has no text.');
        self::assertSame([$updates['entries'][1]['entry']['id'], [['question' => 'Remove `round()` in 3.0?', 'answer' => 'Yes']]], [$answer['id'], $answer['questions']], 'get_issue has the answers.');
        self::assertSame(['SM-1', ['SM-1'], 'todo', 'assignee', $approved['updatedAt']], [$updates['entries'][0]['issue'], array_column($updates['issues'], 'key'), $updates['issues'][0]['status'], $updates['issues'][0]['waitingFor'], $updates['issues'][0]['updatedAt']], 'The issue as it is now, once.');
        self::assertSame(['todo', 'assignee'], [$updates['entries'][4]['entry']['from'], $updates['entries'][4]['entry']['waitingFor']], 'The approval hands the issue to the assignee.');
        self::assertSame([11, false], [$updates['cursor'], $updates['hasMore']]);
        self::assertSame([['comment', 'comment', 'agent', null, \strlen('I wait for the approval.'), null]], array_map($row, $ofUser['entries']));
    }

    #[TestDox('Entries of two issues take rising numbers, hasMore pages them with the cursor of the last entry read, and a page has each issue once')]
    public function testPagesAcrossIssues(): void
    {
        self::storeProject($this->user->getTenantId(), 'SM');
        $this->call('create_issue', ['project' => 'SM', 'title' => 'Round invoice totals once', 'category' => 'change']);
        $this->call('create_issue', ['project' => 'SM', 'title' => 'Show the rounding mode', 'category' => 'change']);
        $start = $this->call('get_issue_updates', ['project' => 'SM'])['cursor'];

        foreach (['SM-1', 'SM-2', 'SM-1'] as $index => $issueKey) {
            self::apiRequest($this->client, 'POST', "/api/v1/issues/{$issueKey}/comments", ['body' => str_repeat('x', $index + 1)]);
        }

        $first = $this->call('get_issue_updates', ['project' => 'SM', 'cursor' => $start, 'limit' => 2]);
        $second = $this->call('get_issue_updates', ['project' => 'SM', 'cursor' => $first['cursor'], 'limit' => 2]);
        $row = static fn (array $item): array => [$item['issue'], $item['entry']['chars']];

        self::assertSame([0, true, [['SM-1', 1], ['SM-2', 2]], 2], [$start, $first['hasMore'], array_map($row, $first['entries']), $first['cursor']]);
        self::assertSame([false, [['SM-1', 3]], 3], [$second['hasMore'], array_map($row, $second['entries']), $second['cursor']]);
        $all = $this->call('get_issue_updates', ['project' => 'SM', 'cursor' => $start]);
        self::assertSame([['SM-1', 'SM-2', 'SM-1'], ['SM-1', 'SM-2']], [array_column($all['entries'], 'issue'), array_column($all['issues'], 'key')], 'Each issue of the page once.');
    }

    #[TestDox('A change of the approval by the user reaches the agent in get_issue_updates')]
    public function testApprovalChangeOfTheUserReachesTheAgent(): void
    {
        self::storeProject($this->user->getTenantId(), 'SM', ApprovalMode::ByIssue);
        $this->call('create_issue', ['project' => 'SM', 'title' => 'Round invoice totals once', 'category' => 'change', 'problem' => self::PROBLEM, 'status' => 'todo', 'approval' => 'user']);
        $start = $this->call('get_issue_updates', ['project' => 'SM'])['cursor'];

        $this->userWrites('PATCH', '', ['approval' => 'self']);
        $updates = $this->call('get_issue_updates', ['project' => 'SM', 'cursor' => $start]);

        self::assertSame(
            [['SM-1', 'field_changed', 'user', 'approval', 'user', 'self']],
            array_map(static fn (array $item): array => [$item['issue'], $item['entry']['kind'], $item['entry']['actor']['kind'], $item['entry']['field'], $item['entry']['oldValue'], $item['entry']['newValue']], $updates['entries']),
        );
    }

    #[TestDox('With its session, a session of a token gets the entries of its other sessions through get_issue_updates and I10, and leaves out its own and the entries of the token without a session; without a session, every entry of the token is left out')]
    public function testSessionsOfOneTokenGetTheEntriesOfEachOther(): void
    {
        self::storeProject($this->user->getTenantId(), 'SM');
        $start = $this->call('get_issue_updates', ['project' => 'SM'])['cursor'];

        $this->call('create_issue', ['project' => 'SM', 'title' => 'Round invoice totals once', 'category' => 'change', 'problem' => self::PROBLEM]);
        $this->call('comment_on_issue', ['issue' => 'SM-1', 'body' => 'From one session.']);
        $this->call('comment_on_issue', ['issue' => 'SM-1', 'body' => 'From the other session.', 'session' => self::OTHER_SESSION]);
        $this->userWrites('POST', 'comments', ['body' => 'From the user.', 'session' => self::SESSION]);
        $page = fn (?string $session): array => $this->call('get_issue_updates', ['project' => 'SM', 'cursor' => $start] + (null === $session ? [] : ['session' => $session]));
        $ofRest = self::assertApiResponse(self::bearerRequest($this->client, $this->secret, 'GET', "/api/v1/projects/SM/updates?cursor={$start}&session=".self::OTHER_SESSION), 200, 'issue.schema.json#/$defs/IssueUpdatesPage');
        $ofUser = self::assertApiResponse(self::apiRequest($this->client, 'GET', "/api/v1/projects/SM/updates?cursor={$start}"), 200, 'issue.schema.json#/$defs/IssueUpdatesPage');
        $rows = static fn (array $page): array => array_map(static fn (array $item): array => [$item['entry']['kind'], $item['entry']['actor']['kind'], $item['entry']['session']], $page['entries']);

        $ofUserComment = ['comment', 'user', null];
        self::assertSame([['comment', 'agent', self::OTHER_SESSION], $ofUserComment], $rows($page(self::SESSION)));
        self::assertSame([['comment', 'agent', self::SESSION], $ofUserComment], $rows($page(self::OTHER_SESSION)));
        self::assertSame($rows($page(self::OTHER_SESSION)), $rows($ofRest));
        self::assertSame([$ofUserComment], $rows($page(null)));
        self::assertSame([
            ['section_changed', 'agent', null],
            ['comment', 'agent', self::SESSION],
            ['comment', 'agent', self::OTHER_SESSION],
        ], $rows($ofUser));
    }

    #[TestDox('An entry of the updates has no text and has the size of its text, and get_issue has the text')]
    public function testEntryWithoutText(): void
    {
        self::storeProject($this->user->getTenantId(), 'SM');
        $this->call('create_issue', ['project' => 'SM', 'title' => 'Round invoice totals once', 'category' => 'change', 'problem' => self::PROBLEM, 'status' => 'todo']);
        $start = $this->call('get_issue_updates', ['project' => 'SM'])['cursor'];
        $this->userWrites('POST', 'status', ['status' => 'backlog', 'note' => 'After the release.']);

        $entry = $this->call('get_issue_updates', ['project' => 'SM', 'cursor' => $start])['entries'][0]['entry'];
        $read = $this->call('get_issue', ['issue' => 'SM-1', 'fields' => ['thread'], 'kind' => ['status_changed'], 'limit' => 1])['thread'][0];

        self::assertSame(['status_changed', null, \strlen('After the release.')], [$entry['kind'], $entry['note'], $entry['chars']]);
        self::assertSame([$entry['id'], 'After the release.'], [$read['id'], $read['note']]);
    }

    #[TestDox('Without a cursor, the issues in work come newest first with the newest cursor, also of a project without entries, and a cursor ahead of the server is refused')]
    public function testFirstCallAndACursorAhead(): void
    {
        self::storeProject($this->user->getTenantId(), 'SM');
        self::storeProject($this->user->getTenantId(), 'DOC');
        $this->call('create_issue', ['project' => 'SM', 'title' => 'A draft', 'category' => 'change']);
        $this->call('create_issue', ['project' => 'SM', 'title' => 'Round invoice totals once', 'category' => 'change', 'problem' => self::PROBLEM, 'status' => 'todo']);
        $this->call('create_issue', ['project' => 'SM', 'title' => 'A duplicate', 'category' => 'change']);
        $this->call('set_issue_status', ['issue' => 'SM-3', 'status' => 'wont_do', 'note' => 'SM-2 covers it.']);
        $this->call('create_issue', ['project' => 'SM', 'title' => 'Show the rounding mode', 'category' => 'change', 'problem' => self::PROBLEM, 'status' => 'todo']);
        $this->call('update_issue', ['issue' => 'SM-4', 'plan' => 'Show it in the footer.', 'result' => 'Shown in the footer.']);
        self::approveOwnPlan($this->mcp, 'SM-4', self::SESSION);
        $this->call('set_issue_status', ['issue' => 'SM-4', 'status' => 'approved']);

        $first = $this->call('get_issue_updates', ['project' => 'SM']);
        $empty = $this->call('get_issue_updates', ['project' => 'DOC']);
        $ahead = self::assertToolError($this->mcp->callTool('get_issue_updates', ['project' => 'SM', 'cursor' => 8]), 'invalid_input');

        self::assertSame([7, false, [['SM-4', 'approved'], ['SM-2', 'todo']], []], [$first['cursor'], $first['hasMore'], array_map(static fn (array $issue): array => [$issue['key'], $issue['status']], $first['issues']), $first['entries']]);
        self::assertSame(['cursor' => 0, 'hasMore' => false, 'issues' => [], 'entries' => []], $empty);
        self::assertSame([['field' => 'cursor', 'message' => 'Is ahead of the server, whose newest entry of the project is 7.']], $ahead['details']['violations'] ?? null);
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
     * The four writes that need session (D130) get the one session of this test.
     *
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed>
     */
    private static function withSession(string $tool, array $arguments): array
    {
        return \in_array($tool, ['update_issue', 'set_issue_status', 'approve_plan', 'comment_on_issue'], true) ? $arguments + ['session' => self::SESSION] : $arguments;
    }

    /**
     * A write of the user on SM-1 through the session.
     *
     * @param array<string, mixed> $body
     *
     * @return array<string, mixed> The issue
     */
    private function userWrites(string $method, string $path, array $body): array
    {
        $response = self::apiRequest($this->client, $method, '/api/v1/issues/SM-1'.('' === $path ? '' : "/{$path}"), $body);

        return self::assertApiResponse($response, 'comments' === $path ? 201 : 200, 'issue.schema.json#/$defs/IssueWriteResult');
    }
}
