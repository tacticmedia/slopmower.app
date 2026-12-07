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
 * D169: the limits of a new text of an agent. SM-1 of the project SM in self is in todo with a plan.
 */
final class IssueTextLimitTest extends WebTestCase
{
    use ApiFixtures;
    use JsonApiAssertions;
    use McpAssertions;
    use ResetDatabase;

    private const array ISSUE = ['issue' => 'SM-1', 'session' => 'billing-3f9a'];
    private const string ADVICE = 'Shorten the text, or split it into parts.';

    private KernelBrowser $client;

    private User $user;

    private McpTestClient $mcp;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->user = TenantFixtures::of(self::getContainer())->create();
        $this->mcp = new McpTestClient($this->client, self::storeToken($this->user)[1]);
        self::storeProject($this->user->getTenantId(), 'SM');
        $this->call('create_issue', ['project' => 'SM', 'title' => 'Round invoice totals once', 'category' => 'change', 'problem' => 'Invoice totals round each line.', 'status' => 'todo']);
        $this->call('update_issue', self::ISSUE + ['plan' => 'Round once per invoice.']);
    }

    #[TestDox('An agent text over its limit is refused on its field: notes 15,000, followUps and a comment 4,000, a review note and a status note 3,000')]
    public function testAgentLimits(): void
    {
        $planRevision = $this->call('get_issue', ['issue' => 'SM-1'])['issue']['planRevision'];

        $refusals = [
            $this->refusal('update_issue', self::ISSUE + ['notes' => str_repeat('a', 15001)]),
            $this->refusal('update_issue', self::ISSUE + ['followUps' => str_repeat('a', 4001)]),
            $this->refusal('comment_on_issue', self::ISSUE + ['body' => str_repeat('a', 4001)]),
            $this->refusal('approve_plan', self::ISSUE + ['planRevision' => $planRevision, 'reviewNote' => str_repeat('a', 3001)]),
            $this->refusal('set_issue_status', self::ISSUE + ['status' => 'backlog', 'note' => str_repeat('a', 3001)]),
        ];
        $this->call('update_issue', self::ISSUE + ['notes' => str_repeat('ä', 15000), 'followUps' => str_repeat('a', 4000)]);
        $this->call('comment_on_issue', self::ISSUE + ['body' => str_repeat('a', 4000)]);

        self::assertSame(['notes', 'followUps', 'body', 'reviewNote', 'note'], array_column($refusals, 'field'));
        self::assertSame('At most 15,000 characters. '.self::ADVICE, $refusals[0]['message']);
        self::assertSame(15000, mb_strlen($this->call('get_issue', ['issue' => 'SM-1', 'fields' => ['notes']])['issue']['notes']), 'The limit counts characters, not bytes.');
    }

    #[TestDox('A user writes longer notes and comments, and an agent resends the stored notes unchanged')]
    public function testUserText(): void
    {
        $long = str_repeat('a', 20000);
        $this->client->loginUser($this->user, 'web');

        self::assertApiResponse(self::apiRequest($this->client, 'PATCH', '/api/v1/issues/SM-1', ['notes' => $long]), 200, 'issue.schema.json#/$defs/IssueWriteResult');
        self::assertApiResponse(self::apiRequest($this->client, 'POST', '/api/v1/issues/SM-1/comments', ['body' => str_repeat('a', 5000)]), 201, 'issue.schema.json#/$defs/IssueWriteResult');
        $this->call('update_issue', self::ISSUE + ['notes' => $long, 'title' => 'Round invoice totals once per invoice']);

        self::assertSame(20000, $this->call('get_issue', ['issue' => 'SM-1', 'fields' => ['notes']])['issue']['sectionChars']['notes']);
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
