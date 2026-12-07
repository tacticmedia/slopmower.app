<?php

declare(strict_types=1);

namespace App\Tests\Functional\Mcp;

use App\Application\RequestCommands;
use App\Domain\Actor\Actor;
use App\Domain\Identity\RequestId;
use App\Domain\Request\Command\Claim;
use App\Domain\Request\Command\Reply;
use App\Entity\User;
use App\Tests\Support\Api\AgentApiFixtures;
use App\Tests\Support\Api\ApiFixtures;
use App\Tests\Support\Api\RequestApiFixtures;
use App\Tests\Support\Api\ReviewApiFixtures;
use App\Tests\Support\Contract\JsonApiAssertions;
use App\Tests\Support\Contract\SchemaValidator;
use App\Tests\Support\Database\ResetDatabase;
use App\Tests\Support\Environment\EnvironmentVariables;
use App\Tests\Support\Filesystem\TemporaryDirectories;
use App\Tests\Support\GitHub\GitHubPullRequests;
use App\Tests\Support\GitHub\GitHubRows;
use App\Tests\Support\Mcp\McpAssertions;
use App\Tests\Support\Mcp\McpTestClient;
use App\Tests\Support\Messenger\QueuedMessages;
use App\Tests\Support\Source\LocalSources;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * docs/specs/mcp.md section 6. The agent claimed a range request and asked a question, which the user answered; a
 * general request is open. REST and MCP use the same token.
 */
final class McpRestParityTest extends WebTestCase
{
    use AgentApiFixtures;
    use ApiFixtures;
    use ClockSensitiveTrait;
    use EnvironmentVariables;
    use GitHubPullRequests;
    use GitHubRows;
    use JsonApiAssertions;
    use LocalSources;
    use McpAssertions;
    use QueuedMessages;
    use RequestApiFixtures;
    use ResetDatabase;
    use ReviewApiFixtures;
    use TemporaryDirectories;

    /** The schema file of the REST twin of each tool, as rest-api.md and its parts give it. */
    private const array TOOL_SCHEMAS = [
        'list_repositories' => 'lists.schema.json#/$defs/RepositoryPage',
        'list_reviews' => 'lists.schema.json#/$defs/ReviewPage',
        'list_requests' => 'lists.schema.json#/$defs/RequestPage',
        'get_updates' => 'updates-page.schema.json',
        'get_request' => 'request.schema.json',
        'claim_request' => 'request-command-result.schema.json',
        'release_request' => 'request-command-result.schema.json',
        'reply_to_request' => 'request-command-result.schema.json',
        'link_commits' => 'link-commits-result.schema.json',
        'link_pull_request' => 'link-pull-request-result.schema.json',
        'unlink_pull_request' => 'request-command-result.schema.json',
        'unlink_commit' => 'request-command-result.schema.json',
        'mark_ready_for_review' => 'request-command-result.schema.json',
        'mark_wont_do' => 'request-command-result.schema.json',
        'propose_solution' => 'request-command-result.schema.json',
        'start_review' => 'review.schema.json',
        'suggest_request' => 'request-command-result.schema.json',
        'set_request_title' => 'request-command-result.schema.json',
        'list_projects' => 'lists.schema.json#/$defs/ProjectPage',
        'list_issues' => 'lists.schema.json#/$defs/IssuePage',
        'get_issue' => 'issue.schema.json#/$defs/IssueSelection',
        'create_issue' => 'issue.schema.json#/$defs/IssueWriteResult',
        'update_issue' => 'issue.schema.json#/$defs/IssueWriteResult',
        'set_issue_status' => 'issue.schema.json#/$defs/IssueWriteResult',
        'comment_on_issue' => 'issue.schema.json#/$defs/IssueWriteResult',
        'link_issues' => 'issue.schema.json#/$defs/IssueWriteResult',
        'approve_plan' => 'issue.schema.json#/$defs/IssueWriteResult',
        'list_comments' => 'lists.schema.json#/$defs/IssueCommentPage',
        'get_issue_updates' => 'issue.schema.json#/$defs/IssueUpdatesPage',
        'yolo_set_approval' => 'issue.schema.json#/$defs/IssueWriteResult',
        'yolo_release_claim' => 'issue.schema.json#/$defs/IssueWriteResult',
    ];

    /** The schema of the short result of each request write tool that does not return `RequestWriteResult` (D160). */
    private const array WRITE_RESULT_SCHEMAS = [
        'link_commits' => 'request-write-result.schema.json#/$defs/LinkCommitsWriteResult',
        'link_pull_request' => 'request-write-result.schema.json#/$defs/LinkPullRequestWriteResult',
    ];

    private const string PULL_REQUEST = 'https://github.com/acme/billing/pull/42';

    private KernelBrowser $client;

    private McpTestClient $mcp;

    private User $user;

    private string $secret;

    private string $reviewId;

    private string $claimedRequestId;

    private string $generalRequestId;

    protected function setUp(): void
    {
        $this->useTemporaryLocalSources();
        $this->newSource()->commit(self::codeFiles());
        $this->client = static::createClient();
        $this->user = self::signIn($this->client);
        $this->reviewId = self::startCodeReview($this->client);
        $this->claimedRequestId = (string) self::openRequest($this->client, $this->reviewId, ['kind' => 'range', 'path' => self::INVOICE_TOTALS, 'range' => ['startLine' => 3, 'endLine' => 5]])['id'];
        $this->generalRequestId = (string) self::openRequest($this->client, $this->reviewId, null)['id'];
        $claimed = RequestId::fromString($this->claimedRequestId);
        self::asAgent($this->user, static function (RequestCommands $commands, Actor $agent) use ($claimed): void {
            $commands->execute(new Claim($claimed), $agent);
            $commands->execute(new Reply($claimed, 'Should the tax lines use `Money` too?', true), $agent);
        });
        self::requestCommand($this->client, $this->claimedRequestId, 'comments', ['body' => 'Yes, the tax lines too.']);
        [, $this->secret] = self::storeToken($this->user);
        $this->mcp = new McpTestClient($this->client, $this->secret);
    }

    #[TestDox('list_repositories equals the REST body of R1')]
    public function testListRepositoriesEqualsR1(): void
    {
        $rest = self::assertApiResponse(self::bearerRequest($this->client, $this->secret, 'GET', '/api/v1/repositories'), 200, 'lists.schema.json#/$defs/RepositoryPage');

        $mcp = self::assertToolResult($this->mcp, $this->mcp->callTool('list_repositories'), 'list_repositories');

        self::assertSame(self::withoutNulls($rest), $mcp);
        self::assertIsArray($mcp['items']);
        self::assertCount(1, $mcp['items']);
    }

    #[TestDox('list_reviews equals the REST body of V2 with state=open, for the repository that R1 finds by name')]
    public function testListReviewsEqualsR1ThenV2(): void
    {
        $repositories = self::assertApiResponse(self::bearerRequest($this->client, $this->secret, 'GET', '/api/v1/repositories?name=billing'), 200, 'lists.schema.json#/$defs/RepositoryPage');
        self::assertIsArray($repositories['items']);
        $repositoryId = (string) $repositories['items'][0]['id'];
        $rest = self::assertApiResponse(self::bearerRequest($this->client, $this->secret, 'GET', "/api/v1/repositories/{$repositoryId}/reviews?state=open"), 200, 'lists.schema.json#/$defs/ReviewPage');

        $mcp = self::assertToolResult($this->mcp, $this->mcp->callTool('list_reviews', ['repository' => 'billing']), 'list_reviews');

        self::assertSame(self::withoutNulls($rest), $mcp);
        self::assertIsArray($mcp['items']);
        self::assertSame([$this->reviewId], array_column($mcp['items'], 'id'));
    }

    /**
     * Cursor mode from 0 leaves out the claim and the question of the agent, so it also checks includeOwn=false.
     */
    #[TestDox('get_updates equals the REST body of V10, without a cursor and from cursor 0')]
    public function testGetUpdatesEqualsV10(): void
    {
        foreach (['' => [], '?cursor=0' => ['cursor' => 0]] as $query => $cursor) {
            $rest = self::assertApiResponse(self::bearerRequest($this->client, $this->secret, 'GET', "/api/v1/reviews/{$this->reviewId}/updates{$query}"), 200, 'updates-page.schema.json');

            $mcp = self::assertToolResult($this->mcp, $this->mcp->callTool('get_updates', ['review' => $this->reviewId, ...$cursor]), 'get_updates');

            self::assertSame(self::withoutNulls($rest), $mcp, "updates{$query}");
            self::assertIsArray($mcp['requests']);
            self::assertCount(2, $mcp['requests'], "updates{$query}");
        }
    }

    #[TestDox('get_request equals the REST body of Q3, also for a general request')]
    public function testGetRequestEqualsQ3(): void
    {
        foreach ([$this->claimedRequestId, $this->generalRequestId] as $requestId) {
            $rest = self::assertApiResponse(self::bearerRequest($this->client, $this->secret, 'GET', "/api/v1/requests/{$requestId}"), 200, 'request.schema.json');

            $mcp = self::assertToolResult($this->mcp, $this->mcp->callTool('get_request', ['id' => $requestId]), 'get_request');

            self::assertSame(self::withoutNulls($rest), $mcp, $requestId);
        }

        self::assertNull($mcp['anchor']);
    }

    #[TestDox('list_requests equals the REST body of Q1')]
    public function testListRequestsEqualsQ1(): void
    {
        $rest = self::assertApiResponse(self::bearerRequest($this->client, $this->secret, 'GET', "/api/v1/reviews/{$this->reviewId}/requests"), 200, 'lists.schema.json#/$defs/RequestPage');

        $mcp = self::assertToolResult($this->mcp, $this->mcp->callTool('list_requests', ['review' => $this->reviewId]), 'list_requests');

        self::assertSame(self::withoutNulls($rest), $mcp);
        self::assertSame(2, $mcp['total']);
    }

    #[TestDox('list_requests with suggestion equals the REST body of Q1 with the same filter')]
    public function testListRequestsWithSuggestionEqualsQ1(): void
    {
        self::assertToolResult($this->mcp, $this->mcp->callTool('suggest_request', ['review' => $this->reviewId, 'title' => 'Round half cents up', 'body' => 'Round half cents up.']), 'suggest_request');
        $rest = self::assertApiResponse(self::bearerRequest($this->client, $this->secret, 'GET', "/api/v1/reviews/{$this->reviewId}/requests?suggestion=pending"), 200, 'lists.schema.json#/$defs/RequestPage');

        $mcp = self::assertToolResult($this->mcp, $this->mcp->callTool('list_requests', ['review' => $this->reviewId, 'suggestion' => 'pending']), 'list_requests');

        self::assertSame(self::withoutNulls($rest), $mcp);
        self::assertSame(1, $mcp['total']);
    }

    #[TestDox('list_requests with group equals the REST body of Q1 with the same filter, and lists only that group')]
    public function testListRequestsWithGroupEqualsQ1(): void
    {
        $grouped = array_map(fn (string $body): string => (string) self::assertApiResponse(self::apiRequest($this->client, 'POST', "/api/v1/reviews/{$this->reviewId}/requests", ['body' => $body, 'group' => 'Money']), 201, 'request.schema.json')['id'], ['Use Money in total().', 'Use Money in tax().']);
        self::assertApiResponse(self::apiRequest($this->client, 'POST', "/api/v1/reviews/{$this->reviewId}/requests", ['body' => 'Rename the class.', 'group' => 'Money later']), 201, 'request.schema.json');
        $rest = self::assertApiResponse(self::bearerRequest($this->client, $this->secret, 'GET', "/api/v1/reviews/{$this->reviewId}/requests?group=Money"), 200, 'lists.schema.json#/$defs/RequestPage');

        $mcp = self::assertToolResult($this->mcp, $this->mcp->callTool('list_requests', ['review' => $this->reviewId, 'group' => 'Money']), 'list_requests');

        self::assertSame(self::withoutNulls($rest), $mcp);
        self::assertIsArray($mcp['items']);
        self::assertSame($grouped, array_column($mcp['items'], 'id'));
        self::assertSame(2, $mcp['total']);
    }

    #[TestDox('start_review equals the REST body of V1, for the repository that R1 finds by name')]
    public function testStartReviewEqualsV1(): void
    {
        self::mockTime('2026-09-29 07:40:00');
        $repositoryId = (string) self::assertApiResponse(self::apiRequest($this->client, 'GET', "/api/v1/reviews/{$this->reviewId}"), 200, 'review.schema.json')['repositoryId'];

        $mcp = self::assertToolResult($this->mcp, $this->mcp->callTool('start_review', ['repository' => 'billing', 'ref' => 'main']), 'start_review');
        $rest = self::assertApiResponse(self::bearerRequest($this->client, $this->secret, 'POST', "/api/v1/repositories/{$repositoryId}/reviews", ['ref' => 'main']), 201, 'review.schema.json');

        self::assertSame(self::canonical($mcp, (string) $mcp['id'], 'reviewId'), self::canonical($rest, (string) $rest['id'], 'reviewId'));
        self::assertSame('agent', $mcp['startedBy']['kind']);
    }

    #[TestDox('suggest_request with a title, flat anchor parameters, and a diff equals the short copy of the REST body of Q20')]
    public function testSuggestRequestEqualsQ20(): void
    {
        self::mockTime('2026-09-29 07:40:00');
        $title = 'Round half cents up';
        $body = 'Round half cents up.';
        $diff = "diff --git a/src/Billing/InvoiceTotals.php b/src/Billing/InvoiceTotals.php\n--- a/src/Billing/InvoiceTotals.php\n+++ b/src/Billing/InvoiceTotals.php\n@@ -4 +4 @@\n-        return 1;\n+        return 2;\n";

        $mcp = self::assertToolResult($this->mcp, $this->mcp->callTool('suggest_request', ['review' => $this->reviewId, 'title' => $title, 'body' => $body, 'anchorKind' => 'range', 'path' => self::INVOICE_TOTALS, 'startLine' => 3, 'endLine' => 5, 'diff' => $diff]), 'suggest_request');
        $rest = self::assertApiResponse(
            self::bearerRequest($this->client, $this->secret, 'POST', "/api/v1/reviews/{$this->reviewId}/suggestions", ['anchor' => ['kind' => 'range', 'path' => self::INVOICE_TOTALS, 'range' => ['startLine' => 3, 'endLine' => 5]], 'title' => $title, 'body' => $body, 'diff' => $diff]),
            201,
            'request-command-result.schema.json',
        );

        [$request, $written] = self::requestAfterWrite($this->mcp, $mcp);

        $mcpRequestId = (string) $mcp['id'];
        self::assertSame(self::canonical($mcp, $mcpRequestId, $mcpRequestId), self::canonical(self::writeResult('suggest_request', $rest), (string) $rest['request']['id'], $mcpRequestId));
        self::assertSame(['range', 'pending', $title, $diff], [$request['anchor']['kind'], $request['suggestion'], $request['title'], $written[0]['diff']]);
    }

    /**
     * Each tool works on one request, and its REST endpoint on a twin in the same state, at a frozen time. The bodies
     * differ only in the request ID and in the numbers and IDs of the new events.
     */
    #[TestDox('Each request write tool returns the short copy of the body of its REST endpoint')]
    public function testWriteToolsEqualRestEndpoints(): void
    {
        self::mockTime('2026-09-29 07:40:00');
        $commit = (string) self::assertApiResponse(self::apiRequest($this->client, 'GET', "/api/v1/reviews/{$this->reviewId}"), 200, 'review.schema.json')['commitSha'];
        [$doneByMcp, $doneByRest] = [$this->openFileRequest(), $this->openFileRequest()];
        [$releasedByMcp, $releasedByRest] = [$this->openFileRequest(), $this->openFileRequest()];
        $note = 'Extracted TaxRounding.';
        $proposal = ['plan' => 'Extract `TaxRounding`.', 'diff' => "diff --git a/README.md b/README.md\n--- a/README.md\n+++ b/README.md\n@@ -1 +1 @@\n-Billing\n+Billing with `Money`\n"];
        $writes = [
            [$doneByMcp, $doneByRest, 'set_request_title', ['id' => $doneByMcp, 'title' => 'Use Money for totals'], 'POST', 'title', ['title' => 'Use Money for totals']],
            [$doneByMcp, $doneByRest, 'claim_request', ['id' => $doneByMcp], 'POST', 'claim', null],
            [$doneByMcp, $doneByRest, 'reply_to_request', ['id' => $doneByMcp, 'body' => 'Rounding too?', 'question' => true], 'POST', 'comments', ['body' => 'Rounding too?', 'question' => true]],
            [$doneByMcp, $doneByRest, 'link_commits', ['commitSha' => $commit, 'requestIds' => [$doneByMcp], 'note' => $note], 'POST', '/api/v1/commit-links', ['commitSha' => $commit, 'requestIds' => [$doneByRest], 'note' => $note]],
            [$doneByMcp, $doneByRest, 'unlink_commit', ['commitSha' => $commit, 'requestId' => $doneByMcp], 'DELETE', "commits/{$commit}", null],
            [$doneByMcp, $doneByRest, 'mark_ready_for_review', ['id' => $doneByMcp, 'note' => $note], 'POST', 'ready', ['note' => $note]],
            [$releasedByMcp, $releasedByRest, 'claim_request', ['id' => $releasedByMcp], 'POST', 'claim', null],
            [$releasedByMcp, $releasedByRest, 'propose_solution', ['id' => $releasedByMcp, ...$proposal], 'POST', 'propose', $proposal],
            [$releasedByMcp, $releasedByRest, 'release_request', ['id' => $releasedByMcp, 'note' => 'I stop here.'], 'POST', 'release', ['note' => 'I stop here.']],
            [$releasedByMcp, $releasedByRest, 'mark_wont_do', ['id' => $releasedByMcp, 'reason' => self::WONT_DO_REASON], 'POST', 'wont-do', ['reason' => self::WONT_DO_REASON]],
        ];

        foreach ($writes as [$mcpRequestId, $restRequestId, $tool, $arguments, $method, $path, $body]) {
            $mcp = self::assertToolResult($this->mcp, $this->mcp->callTool($tool, $arguments), $tool);
            $uri = str_starts_with($path, '/') ? $path : "/api/v1/requests/{$restRequestId}/{$path}";
            $rest = self::assertApiResponse(self::bearerRequest($this->client, $this->secret, $method, $uri, $body), 'comments' === $path ? 201 : 200, self::TOOL_SCHEMAS[$tool]);

            self::assertSame(self::canonical($mcp, $mcpRequestId, $mcpRequestId), self::canonical(self::writeResult($tool, $rest), $restRequestId, $mcpRequestId), $tool);
        }
    }

    #[TestDox('link_pull_request and unlink_pull_request return the short copies of the bodies of Q17 and Q19 on a GitHub repository')]
    public function testPullRequestToolsEqualQ17AndQ19(): void
    {
        self::mockTime('2026-09-29 07:40:00');
        [$reviewId, $byMcp] = self::claimedGitHubRequest($this->client, $this->user, $this->secret);
        $byRest = (string) self::openRequest($this->client, (string) $reviewId, null)['id'];
        self::agentRequest($this->client, $this->secret, 'POST', "/api/v1/requests/{$byRest}/claim");
        $note = 'Opened for both requests.';
        $writes = [
            ['link_pull_request', ['url' => self::PULL_REQUEST, 'requestIds' => [$byMcp], 'note' => $note], '/api/v1/pull-request-links', ['url' => self::PULL_REQUEST, 'requestIds' => [$byRest], 'note' => $note]],
            ['unlink_pull_request', ['url' => self::PULL_REQUEST, 'requestId' => $byMcp], "/api/v1/requests/{$byRest}/unlink-pull-request", ['url' => self::PULL_REQUEST]],
        ];

        foreach ($writes as [$tool, $arguments, $uri, $body]) {
            $mcp = self::assertToolResult($this->mcp, $this->mcp->callTool($tool, $arguments), $tool);
            $rest = self::assertApiResponse(self::bearerRequest($this->client, $this->secret, 'POST', $uri, $body), 200, self::TOOL_SCHEMAS[$tool]);

            self::assertSame(self::canonical($mcp, $byMcp, $byMcp), self::canonical(self::writeResult($tool, $rest), $byRest, $byMcp), $tool);
        }
    }

    /**
     * Each write tool works on SM-1, and its REST endpoint on the twin SM-2, at a frozen time. The bodies differ only in
     * the key.
     */
    #[TestDox('The issue tools with a REST endpoint return the same bodies as P1, I1 to I3, and I6 to I8, and the short copies of I5 and I10')]
    public function testIssueToolsEqualRestEndpoints(): void
    {
        self::mockTime('2026-09-29 07:40:00');
        self::storeProject($this->user->getTenantId(), 'SM');
        $this->assertIssueWriteParity('create_issue', ['project' => 'SM'], 'POST', '/api/v1/projects/SM/issues', ['title' => 'Round invoice totals once', 'category' => 'bug', 'problem' => 'Invoice totals round each line.'], 201);

        $reads = [
            ['list_projects', [], '/api/v1/projects'],
            ['list_issues', ['project' => 'SM', 'status' => 'draft'], '/api/v1/projects/SM/issues?status=draft'],
            ['list_issues', ['project' => 'SM', 'category' => 'change'], '/api/v1/projects/SM/issues?category=change'],
            ['get_issue', ['issue' => 'SM-1'], '/api/v1/issues/SM-1?fields='],
            ['get_issue', ['issue' => 'SM-1', 'fields' => ['problem', 'notesOutline', 'planApproval', 'links', 'thread'], 'history' => true, 'kind' => ['section_changed'], 'limit' => 1, 'bodies' => false], '/api/v1/issues/SM-1?fields=problem,notesOutline,planApproval,links,thread&history=true&kind=section_changed&limit=1&bodies=false'],
        ];

        foreach ($reads as [$tool, $arguments, $uri]) {
            $rest = self::assertApiResponse(self::bearerRequest($this->client, $this->secret, 'GET', $uri), 200, self::TOOL_SCHEMAS[$tool]);

            $mcp = self::assertToolResult($this->mcp, $this->mcp->callTool($tool, $arguments), $tool);

            self::assertSame(self::withoutNulls($rest), $mcp, $tool);
        }

        $this->assertIssueWriteParity('update_issue', ['issue' => 'SM-1'], 'PATCH', '/api/v1/issues/SM-2', ['session' => 'parity', 'title' => 'Round invoice totals per invoice', 'result' => '`TaxRounding::perInvoice()` is in.', 'notesSection' => 'Work', 'notes' => "## Work\n\nThe rounding is in."], 200);
        $moved = $this->assertIssueWriteParity('set_issue_status', ['issue' => 'SM-1'], 'POST', '/api/v1/issues/SM-2/status', ['session' => 'parity', 'status' => 'wont_do', 'note' => 'BILL-9 covers it.', 'reviewer' => 'bug-reviewer'], 200);
        $commented = $this->assertIssueWriteParity('comment_on_issue', ['issue' => 'SM-1'], 'POST', '/api/v1/issues/SM-2/comments', ['session' => 'parity', 'body' => '`TaxRounding::perInvoice()` is in.', 'label' => 'finding'], 201);

        self::assertSame(['wont_do', 'wont_do'], [$moved['status'], $commented['status']]);
        self::assertNotNull($commented['entryId']);

        $restComments = self::assertApiResponse(self::bearerRequest($this->client, $this->secret, 'GET', '/api/v1/projects/SM/comments?label=finding'), 200, self::TOOL_SCHEMAS['list_comments']);
        $mcpComments = self::assertToolResult($this->mcp, $this->mcp->callTool('list_comments', ['project' => 'SM', 'label' => ['finding']]), 'list_comments');

        self::assertSame(self::withoutNulls(self::commentsOnce($restComments, false)), $mcpComments);
        self::assertSame([['SM-2', 'finding'], ['SM-1', 'finding']], array_map(static fn (array $item): array => [$item['issue'], $item['label']], $mcpComments['items']), 'The label of I3 and of the tool.');
        self::assertSame(['SM-2', 'SM-1'], array_column($mcpComments['issues'], 'key'));

        $restIssueComments = self::assertApiResponse(self::bearerRequest($this->client, $this->secret, 'GET', '/api/v1/projects/SM/comments?issue=SM-2'), 200, self::TOOL_SCHEMAS['list_comments']);
        $mcpIssueComments = self::assertToolResult($this->mcp, $this->mcp->callTool('list_comments', ['project' => 'SM', 'issue' => 'SM-2']), 'list_comments');

        self::assertSame(self::withoutNulls(self::commentsOnce($restIssueComments, true)), $mcpIssueComments);
        self::assertSame(['SM-2'], array_values(array_unique(array_column($mcpIssueComments['items'], 'issue'))));
        self::assertSame([], $mcpIssueComments['issues'], 'The caller named the issue.');

        $this->client->loginUser($this->user, 'web');
        self::apiRequest($this->client, 'POST', '/api/v1/issues/SM-1/comments', ['body' => 'Keep `round()` as deprecated.']);

        foreach ([[[], ''], [['cursor' => 0], '?cursor=0']] as [$arguments, $query]) {
            $restUpdates = self::assertApiResponse(self::bearerRequest($this->client, $this->secret, 'GET', "/api/v1/projects/SM/updates{$query}"), 200, self::TOOL_SCHEMAS['get_issue_updates']);
            $mcpUpdates = self::assertToolResult($this->mcp, $this->mcp->callTool('get_issue_updates', ['project' => 'SM', ...$arguments]), 'get_issue_updates');

            self::assertSame(self::withoutNulls(self::updatesOnce($restUpdates)), $mcpUpdates, $query);
        }

        self::assertSame([['SM-1', 'user', \strlen('Keep `round()` as deprecated.')]], array_map(static fn (array $item): array => [$item['issue'], $item['entry']['actor']['kind'], $item['entry']['chars']], $mcpUpdates['entries']), 'Only the comment of the user, without its text.');
        self::assertSame(['SM-1'], array_column($mcpUpdates['issues'], 'key'));
    }

    #[TestDox('link_pull_request on a local repository gives invalid_input on url')]
    public function testLinkPullRequestOnALocalRepositoryGivesInvalidInput(): void
    {
        $error = self::assertToolError($this->mcp->callTool('link_pull_request', ['url' => self::PULL_REQUEST, 'requestIds' => [$this->claimedRequestId]]), 'invalid_input');

        self::assertSame([['field' => 'url', 'message' => 'This repository has no pull requests.']], $error['details']['violations'] ?? null);
    }

    private function openFileRequest(): string
    {
        return (string) self::openRequest($this->client, $this->reviewId)['id'];
    }

    /**
     * @param array<string, string> $target The tool argument that the REST path holds
     * @param array<string, string> $input  The other tool arguments, which are the REST body
     *
     * @return array<string, mixed> The body of the tool, which the body of the endpoint equals with SM-2 as SM-1
     */
    private function assertIssueWriteParity(string $tool, array $target, string $method, string $uri, array $input, int $status): array
    {
        $mcp = self::assertToolResult($this->mcp, $this->mcp->callTool($tool, [...$target, ...$input]), $tool);
        $rest = self::assertApiResponse(self::bearerRequest($this->client, $this->secret, $method, $uri, $input), $status, self::TOOL_SCHEMAS[$tool]);

        self::assertSame(self::canonical($mcp, 'SM-1', 'SM-1'), self::canonical($rest, 'SM-2', 'SM-1'), $tool);

        return $mcp;
    }

    /**
     * @param array<string, mixed> $rest The body of the REST twin of a request write tool
     *
     * @return array<string, mixed> The members of $rest that the tool returns (D160), checked against their schema file
     */
    private static function writeResult(string $tool, array $rest): array
    {
        $state = static fn (array $request): array => ['id' => $request['id'], 'status' => $request['status'], 'awaiting' => $request['awaiting']];
        $eventIds = array_column($rest['events'], 'eventId');
        $request = $rest['request'] ?? null;
        $short = match ($tool) {
            'link_commits' => ['commitSha' => $rest['commitSha'], 'state' => $rest['state'], 'requests' => array_map($state, $rest['requests']), 'eventIds' => $eventIds],
            'link_pull_request' => ['url' => $rest['url'], 'requests' => array_map($state, $rest['requests']), 'eventIds' => $eventIds],
            default => [...$state($request), 'type' => $request['type'], 'group' => $request['group'], 'requireApproval' => $request['requireApproval'], 'proposal' => $request['proposal'], 'allowedActions' => $rest['allowedActions'], 'eventIds' => $eventIds],
        };
        $schema = self::WRITE_RESULT_SCHEMAS[$tool] ?? 'request-write-result.schema.json';

        self::assertSame([], SchemaValidator::errors(json_encode($short, \JSON_THROW_ON_ERROR), $schema), "The short copy of the body of {$tool} does not match {$schema}.");

        return $short;
    }

    /**
     * @param array<string, mixed> $rest The page of I5
     *
     * @return array<string, mixed> The page as list_comments returns it (D161), checked against its schema file
     */
    private static function commentsOnce(array $rest, bool $ofOneIssue): array
    {
        $page = [
            'items' => array_map(static fn (array $item): array => [...$item, 'issue' => $item['issue']['key']], $rest['items']),
            'issues' => $ofOneIssue ? [] : self::eachIssueOnce(array_column($rest['items'], 'issue')),
            'nextCursor' => $rest['nextCursor'],
        ];
        self::assertSame([], SchemaValidator::errors(json_encode($page, \JSON_THROW_ON_ERROR), 'lists.schema.json#/$defs/ListCommentsResult'));

        return $page;
    }

    /**
     * @param array<string, mixed> $rest The page of I10
     *
     * @return array<string, mixed> The page as get_issue_updates returns it (D161), checked against its schema file
     */
    private static function updatesOnce(array $rest): array
    {
        $page = [
            'cursor' => $rest['cursor'],
            'hasMore' => $rest['hasMore'],
            'issues' => self::eachIssueOnce([...$rest['issues'], ...array_column($rest['entries'], 'issue')]),
            'entries' => array_map(static fn (array $entry): array => ['issue' => $entry['issue']['key'], 'entry' => $entry['entry']], $rest['entries']),
        ];
        self::assertSame([], SchemaValidator::errors(json_encode($page, \JSON_THROW_ON_ERROR), 'issue.schema.json#/$defs/GetIssueUpdatesResult'));

        return $page;
    }

    /**
     * @param array<array<string, mixed>> $summaries
     *
     * @return list<array<string, mixed>> Each issue once, in the order of its first summary
     */
    private static function eachIssueOnce(array $summaries): array
    {
        return array_values(array_column($summaries, null, 'key'));
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array<string, mixed> The body without its null members, with $id as $asId, and the event numbers, the event IDs, and the ID of a new issue comment masked
     */
    private static function canonical(array $body, string $id, string $asId): array
    {
        /** @var array<string, mixed> $canonical */
        $canonical = json_decode(str_replace($id, $asId, json_encode(self::withoutNulls($body), \JSON_THROW_ON_ERROR)), true, flags: \JSON_THROW_ON_ERROR);
        if (isset($canonical['eventIds'])) {
            $canonical['eventIds'] = array_fill(0, \count($canonical['eventIds']), '<eventId>');
        }
        array_walk_recursive($canonical, static function (mixed &$value, int|string $key): void {
            $value = \in_array($key, ['seq', 'eventId', 'commentId', 'lastEventSeq', 'entryId'], true) ? "<{$key}>" : $value;
        });

        return $canonical;
    }
}
