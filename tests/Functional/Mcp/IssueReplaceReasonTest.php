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
 * D171: the reason of a replaced comment. SM-1 of the project SM in self is in todo.
 */
final class IssueReplaceReasonTest extends WebTestCase
{
    use ApiFixtures;
    use JsonApiAssertions;
    use McpAssertions;
    use ResetDatabase;

    private const array ISSUE = ['issue' => 'SM-1', 'session' => 'billing-3f9a'];
    private const string REASON = 'The rounding of the shipping totals moved to SM-9.';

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
    }

    #[TestDox('A replacement of a decision, a deviation, a finding, or a question comment of an agent needs a reason, and the thread shows it')]
    public function testReasonRequired(): void
    {
        $refusals = [];
        $replacements = [];

        foreach (['decision' => [], 'deviation' => [], 'finding' => [], 'question' => [['question' => 'Round the shipping totals too?']]] as $label => $questions) {
            $replaced = $this->comment(['body' => "A {$label}.", 'label' => $label, 'questions' => $questions]);
            $refusals[] = $this->refusal(['body' => 'Round once per invoice.', 'replaces' => $replaced]);
            $replacements[] = $this->comment(['body' => 'Round once per invoice.', 'replaces' => $replaced, 'reason' => ' '.self::REASON.' ']);
        }

        $thread = $this->call('get_issue', ['issue' => 'SM-1', 'fields' => ['thread']])['thread'];

        self::assertSame(array_fill(0, 4, 'reason'), array_column($refusals, 'field'));
        self::assertSame(array_fill(0, 4, self::REASON), array_column(array_filter($thread, static fn (array $entry): bool => \in_array($entry['id'], $replacements, true)), 'reason'));
    }

    #[TestDox('Another comment is replaced without a reason, a user answers without one, and a reason needs replaces and one line of at most 200 characters')]
    public function testReasonOptional(): void
    {
        $remark = $this->comment(['body' => 'A remark.']);
        $this->comment(['body' => 'A better remark.', 'replaces' => $remark]);
        $asked = $this->comment(['body' => 'One choice.', 'questions' => [['question' => 'Round the shipping totals too?']]]);
        $refusals = [
            $this->refusal(['body' => 'A remark.', 'reason' => self::REASON]),
            $this->refusal(['body' => 'One choice.', 'replaces' => $asked, 'reason' => "Two\nlines."]),
        ];
        $this->client->loginUser($this->user, 'web');
        $long = self::assertApiError(self::apiRequest($this->client, 'POST', '/api/v1/issues/SM-1/comments', ['body' => 'A remark.', 'replaces' => $asked, 'reason' => str_repeat('a', 201)]), 422, 'invalid_input');

        self::assertApiResponse(self::apiRequest($this->client, 'POST', '/api/v1/issues/SM-1/comments', ['body' => '', 'replaces' => $asked, 'questions' => [['question' => 'Round the shipping totals too?', 'answer' => 'No']]]), 201, 'issue.schema.json#/$defs/IssueWriteResult');
        self::assertSame(['reason', 'reason', 'reason'], [...array_column($refusals, 'field'), $long['details']['violations'][0]['field'] ?? null]);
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
     * @return string The entry ID of the comment
     */
    private function comment(array $arguments): string
    {
        return $this->call('comment_on_issue', self::ISSUE + $arguments)['entryId'];
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed> The first violation
     */
    private function refusal(array $arguments): array
    {
        $error = self::assertToolError($this->mcp->callTool('comment_on_issue', self::ISSUE + $arguments), 'invalid_input');

        return $error['details']['violations'][0] ?? [];
    }
}
