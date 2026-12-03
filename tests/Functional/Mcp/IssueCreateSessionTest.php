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
 * The session of the first entries of an issue, and of the items of `list_comments` (D157).
 */
final class IssueCreateSessionTest extends WebTestCase
{
    use ApiFixtures;
    use JsonApiAssertions;
    use McpAssertions;
    use ResetDatabase;

    private const array ISSUE = ['project' => 'SM', 'title' => 'Round invoice totals once', 'category' => 'change', 'problem' => 'Invoice totals round each line.'];
    private const string SESSION = 'billing-3f9a';
    private const string OTHER_SESSION = 'billing-77c2';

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
        self::storeProject($this->user->getTenantId(), 'SM');
    }

    #[TestDox('create_issue with session stores it on the first entries and takes no claim, and without session the entries have none')]
    public function testFirstEntriesStoreTheSession(): void
    {
        $created = $this->call('create_issue', self::ISSUE + ['acceptanceCriteria' => 'Three lines of 0.335 give 1.01.', 'session' => self::SESSION]);
        $this->call('create_issue', self::ISSUE);

        self::assertSame(['SM-1', null], [$created['key'], $created['claim']]);
        self::assertSame([['problem', self::SESSION], ['acceptanceCriteria', self::SESSION]], $this->firstEntries('SM-1'));
        self::assertSame([['problem', null]], $this->firstEntries('SM-2'));
    }

    #[TestDox('get_issue_updates gives the first entries of an issue to another session of the token, and not to the session that created it')]
    public function testAnotherSessionGetsTheFirstEntries(): void
    {
        $start = $this->call('get_issue_updates', ['project' => 'SM'])['cursor'];
        $this->call('create_issue', self::ISSUE + ['session' => self::SESSION]);
        $entries = fn (string $session): array => array_map(
            static fn (array $item): array => [$item['entry']['kind'], $item['entry']['session']],
            $this->call('get_issue_updates', ['project' => 'SM', 'cursor' => $start, 'session' => $session])['entries'],
        );

        self::assertSame([['section_changed', self::SESSION]], $entries(self::OTHER_SESSION));
        self::assertSame([], $entries(self::SESSION));
    }

    #[TestDox('I6 stores the session of a token on the first entries, and ignores the session of a user')]
    public function testRestCreate(): void
    {
        $body = ['title' => 'Round invoice totals once', 'category' => 'change', 'problem' => 'Invoice totals round each line.', 'session' => self::SESSION];

        self::assertApiResponse(self::bearerRequest($this->client, $this->secret, 'POST', '/api/v1/projects/SM/issues', $body), 201, 'issue.schema.json#/$defs/IssueWriteResult');
        $this->client->loginUser($this->user, 'web');
        self::assertApiResponse(self::apiRequest($this->client, 'POST', '/api/v1/projects/SM/issues', $body), 201, 'issue.schema.json#/$defs/IssueWriteResult');

        self::assertSame([[['problem', self::SESSION]], [['problem', null]]], [$this->firstEntries('SM-1'), $this->firstEntries('SM-2')]);
    }

    #[TestDox('An item of list_comments has the session of the agent that wrote the comment, and null for a comment of a user')]
    public function testCommentItemsHaveTheSession(): void
    {
        $this->call('create_issue', self::ISSUE);
        $this->call('comment_on_issue', ['issue' => 'SM-1', 'body' => 'The test is next.', 'session' => self::SESSION]);
        $this->client->loginUser($this->user, 'web');
        self::apiRequest($this->client, 'POST', '/api/v1/issues/SM-1/comments', ['body' => 'Use Money for the amounts.']);

        $items = $this->call('list_comments', ['project' => 'SM'])['items'];

        self::assertSame([['user', null], ['agent', self::SESSION]], array_map(static fn (array $item): array => [$item['actor']['kind'], $item['session']], $items));
    }

    /**
     * @return array<array{mixed, mixed}> The section and the session of each entry of the issue, oldest first
     */
    private function firstEntries(string $issue): array
    {
        return array_map(
            static fn (array $entry): array => [$entry['section'], $entry['session']],
            $this->call('get_issue', ['issue' => $issue, 'fields' => ['thread'], 'history' => true])['thread'],
        );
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
