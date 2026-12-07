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
 * D168: an agent sets done only without questions to the user. SM-1 of the project SM in self is in in_progress with
 * an approved plan and a result.
 */
final class IssueDoneTest extends WebTestCase
{
    use ApiFixtures;
    use JsonApiAssertions;
    use McpAssertions;
    use ResetDatabase;

    private const string SESSION = 'billing-3f9a';
    private const array DONE = ['issue' => 'SM-1', 'session' => self::SESSION, 'status' => 'done', 'firstCommitAuthoredAt' => 'none'];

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
        $this->call('update_issue', ['issue' => 'SM-1', 'session' => self::SESSION, 'plan' => 'Round once per invoice.', 'result' => 'Branch sm-1.']);
        self::approveOwnPlan($this->mcp, 'SM-1', self::SESSION);
        $this->call('set_issue_status', ['issue' => 'SM-1', 'session' => self::SESSION, 'status' => 'in_progress']);
    }

    #[TestDox('done of an agent needs openQuestionsForUser, and refuses a number above 0')]
    public function testOpenQuestionsForUser(): void
    {
        $refusals = [
            $this->refusal('set_issue_status', self::DONE),
            $this->refusal('set_issue_status', self::DONE + ['openQuestionsForUser' => 1]),
        ];

        self::assertSame(['openQuestionsForUser', 'openQuestionsForUser'], array_column($refusals, 'field'));
        self::assertSame('done', $this->call('set_issue_status', self::DONE + ['openQuestionsForUser' => 0])['status']);
    }

    #[TestDox('done of an agent waits for the answer to an open question comment, and a dismissal of the user ends the wait')]
    public function testOpenQuestionComment(): void
    {
        $asked = $this->call('comment_on_issue', ['issue' => 'SM-1', 'session' => self::SESSION, 'body' => 'One choice before the merge.', 'questions' => [['question' => 'Keep `round()` as a wrapper?']]])['entryId'];

        $refused = $this->refusal('set_issue_status', self::DONE + ['openQuestionsForUser' => 0]);
        $this->client->loginUser($this->user, 'web');
        self::assertApiResponse(self::apiRequest($this->client, 'POST', '/api/v1/issues/SM-1/comments', ['body' => '', 'replaces' => $asked, 'dismiss' => true]), 201, 'issue.schema.json#/$defs/IssueWriteResult');

        self::assertSame('status', $refused['field']);
        self::assertSame('done', $this->call('set_issue_status', self::DONE + ['openQuestionsForUser' => 0])['status']);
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
