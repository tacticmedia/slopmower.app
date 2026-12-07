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
 * The thread filters of `get_issue` and I2, and the filters of `list_comments` and I5 (D156). The thread of SM-1 has a
 * decision that a second decision replaced, a finding, and a status change with a note.
 */
final class IssueThreadFiltersTest extends WebTestCase
{
    use ApiFixtures;
    use JsonApiAssertions;
    use McpAssertions;
    use ResetDatabase;

    private const string PROBLEM = 'Invoice totals round each line. Done when a test with three lines of 0.335 gives 1.01.';
    private const string FINDING = 'The rounding is in `InvoiceTotals::total()`.';
    private const string DECISION = 'Round once per invoice, half up, für each currency.';
    private const string NOTE = 'After the release.';
    private const string SESSION = 'billing-3f9a';

    private KernelBrowser $client;

    private User $user;

    private string $secret;

    private McpTestClient $mcp;

    private string $replaced;

    private string $finding;

    private string $decision;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->user = TenantFixtures::of(self::getContainer())->create();
        $this->secret = self::storeToken($this->user)[1];
        $this->mcp = new McpTestClient($this->client, $this->secret);
        self::storeProject($this->user->getTenantId(), 'SM');
        $this->call('create_issue', ['project' => 'SM', 'title' => 'Round invoice totals once', 'category' => 'change', 'problem' => self::PROBLEM, 'status' => 'todo']);
        $this->replaced = (string) $this->call('comment_on_issue', ['issue' => 'SM-1', 'body' => 'Round once per invoice.', 'label' => 'decision'])['entryId'];
        $this->finding = (string) $this->call('comment_on_issue', ['issue' => 'SM-1', 'body' => self::FINDING, 'label' => 'finding'])['entryId'];
        $this->decision = (string) $this->call('comment_on_issue', ['issue' => 'SM-1', 'body' => self::DECISION, 'label' => 'decision', 'replaces' => $this->replaced, 'reason' => 'The plan rounds once per invoice.'])['entryId'];
        $this->call('set_issue_status', ['issue' => 'SM-1', 'status' => 'backlog', 'note' => self::NOTE]);
    }

    #[TestDox('label, kind, since, and limit of get_issue each leave entries out of the thread')]
    public function testThreadFilters(): void
    {
        $ids = fn (array $filter): array => array_column($this->call('get_issue', ['issue' => 'SM-1', 'fields' => ['thread']] + $filter)['thread'], 'id');
        $kinds = fn (array $filter): array => array_column($this->call('get_issue', ['issue' => 'SM-1', 'fields' => ['thread']] + $filter)['thread'], 'kind');

        self::assertSame([$this->finding, $this->decision], \array_slice($ids([]), 0, 2), 'No replaced comment.');
        self::assertSame([$this->decision], $ids(['label' => ['decision']]));
        self::assertSame([$this->finding, $this->decision], $ids(['label' => ['decision', 'finding']]));
        self::assertSame([$this->replaced, $this->decision], $ids(['label' => ['decision'], 'history' => true]));
        self::assertSame(['status_changed'], $kinds(['kind' => ['status_changed']]));
        self::assertSame(['section_changed', 'status_changed'], $kinds(['kind' => ['section_changed', 'status_changed'], 'history' => true]));
        self::assertSame(['comment', 'status_changed'], $kinds(['since' => $this->finding]), 'The comment that replaced an older one, and the status change.');
        self::assertSame(['status_changed'], $kinds(['limit' => 1]), 'The newest entry.');
        self::assertSame([$this->finding, $this->decision], $ids(['kind' => ['comment'], 'limit' => 2]));
    }

    #[TestDox('bodies false of get_issue returns each entry without its text and with the size of that text in characters')]
    public function testThreadWithoutBodies(): void
    {
        $thread = $this->call('get_issue', ['issue' => 'SM-1', 'fields' => ['thread'], 'bodies' => false])['thread'];
        $withBodies = $this->call('get_issue', ['issue' => 'SM-1', 'fields' => ['thread']])['thread'];

        self::assertSame(
            [[null, null, mb_strlen(self::FINDING)], [null, null, mb_strlen(self::DECISION)], [null, null, mb_strlen(self::NOTE)]],
            array_map(static fn (array $entry): array => [$entry['body'], $entry['note'], $entry['chars']], $thread),
        );
        self::assertSame(
            [[self::FINDING, null, null], [self::DECISION, null, null], [null, self::NOTE, null]],
            array_map(static fn (array $entry): array => [$entry['body'], $entry['note'], $entry['chars']], $withBodies),
        );
    }

    #[TestDox('chars of an answer counts each question with its detail and its answer, in get_issue, list_comments, I2, and I5')]
    public function testCharsCountsQuestionsAndAnswers(): void
    {
        $question = ['question' => 'Round half up?', 'detail' => 'Banks round half even.'];
        $asked = (string) $this->call('comment_on_issue', ['issue' => 'SM-1', 'body' => 'One decision.', 'questions' => [$question]])['entryId'];
        $this->client->loginUser($this->user, 'web');
        self::assertApiResponse(self::apiRequest($this->client, 'POST', '/api/v1/issues/SM-1/comments', ['body' => '', 'replaces' => $asked, 'questions' => [['question' => $question['question'], 'answer' => 'Yes, half up.']]]), 201, 'issue.schema.json#/$defs/IssueWriteResult');
        $chars = static fn (array $entries): array => array_column(array_filter($entries, static fn (array $entry): bool => 'answer' === $entry['label']), 'chars');

        $size = mb_strlen('Round half up?Banks round half even.Yes, half up.');

        self::assertSame([$size, $size, $size, $size], [
            ...$chars($this->call('get_issue', ['issue' => 'SM-1', 'fields' => ['thread'], 'bodies' => false])['thread']),
            ...$chars($this->call('list_comments', ['project' => 'SM', 'label' => ['answer'], 'bodies' => false])['items']),
            ...$chars(self::assertApiResponse(self::apiRequest($this->client, 'GET', '/api/v1/issues/SM-1?fields=thread&bodies=false'), 200, 'issue.schema.json#/$defs/IssueSelection')['thread']),
            ...$chars(self::assertApiResponse(self::apiRequest($this->client, 'GET', '/api/v1/projects/SM/comments?label=answer&bodies=false'), 200, 'lists.schema.json#/$defs/IssueCommentPage')['items']),
        ]);
    }

    #[TestDox('list_comments takes several labels, since, and bodies false, and its cursor holds for these filters only')]
    public function testCommentFilters(): void
    {
        $ids = fn (array $filter): array => array_column($this->call('list_comments', ['project' => 'SM'] + $filter)['items'], 'id');

        $withoutBodies = $this->call('list_comments', ['project' => 'SM', 'label' => ['finding'], 'bodies' => false])['items'];
        $firstPage = $this->call('list_comments', ['project' => 'SM', 'label' => ['finding', 'decision'], 'limit' => 1]);
        $secondPage = $this->call('list_comments', ['project' => 'SM', 'label' => ['decision', 'finding'], 'limit' => 1, 'cursor' => $firstPage['nextCursor']]);
        $otherFilter = self::assertToolError($this->mcp->callTool('list_comments', ['project' => 'SM', 'label' => ['finding'], 'limit' => 1, 'cursor' => $firstPage['nextCursor']]), 'invalid_input');

        self::assertSame([$this->decision, $this->finding], $ids(['label' => ['decision', 'finding']]), 'Newest first, and no replaced comment.');
        self::assertSame([$this->decision], $ids(['since' => $this->finding]));
        self::assertSame([[null, mb_strlen(self::FINDING), []]], array_map(static fn (array $comment): array => [$comment['body'], $comment['chars'], $comment['questions']], $withoutBodies));
        self::assertSame([[$this->decision], [$this->finding]], [array_column($firstPage['items'], 'id'), array_column($secondPage['items'], 'id')], 'The order of the labels does not change the cursor.');
        self::assertSame(['cursor'], array_column($otherFilter['details']['violations'] ?? [], 'field'));
    }

    #[TestDox('I5 with the filters returns the comments of list_comments, and I2 and I5 answer an unknown label or kind with 422 where the tools answer -32602')]
    public function testRestTwinAndUnknownValues(): void
    {
        $rest = self::assertApiResponse(self::bearerRequest($this->client, $this->secret, 'GET', "/api/v1/projects/SM/comments?label=decision,finding&bodies=false&since={$this->replaced}"), 200, 'lists.schema.json#/$defs/IssueCommentPage');
        $unknown = fn (string $uri): array => array_column(self::assertApiError(self::bearerRequest($this->client, $this->secret, 'GET', $uri), 422, 'invalid_input')['details']['violations'] ?? [], 'field');

        $mcp = $this->call('list_comments', ['project' => 'SM', 'label' => ['decision', 'finding'], 'bodies' => false, 'since' => $this->replaced]);

        $keyed = array_map(static fn (array $item): array => [...$item, 'issue' => $item['issue']['key']], $rest['items']);

        self::assertSame(self::toolForm(['items' => $keyed, 'issues' => [$rest['items'][0]['issue']], 'nextCursor' => $rest['nextCursor']]), $mcp, 'Two comments of one issue give its summary once.');
        self::assertSame([['label'], ['label'], ['kind'], ['fields']], [$unknown('/api/v1/projects/SM/comments?label=decision,idea'), $unknown('/api/v1/issues/SM-1?label=idea'), $unknown('/api/v1/issues/SM-1?kind=moved'), $unknown('/api/v1/issues/SM-1?fields=title')]);
        self::assertJsonRpcError($this->mcp->callToolResponse('list_comments', ['project' => 'SM', 'label' => ['idea']]), -32602);
        self::assertJsonRpcError($this->mcp->callToolResponse('get_issue', ['issue' => 'SM-1', 'kind' => ['moved']]), -32602);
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
