<?php

declare(strict_types=1);

namespace App\Tests\Functional\Mcp;

use App\Application\Query\IssuePart;
use App\Domain\Issue\ApprovalMode;
use App\Domain\Issue\CommentLabel;
use App\Domain\Issue\IssueEntryKind;
use App\Mcp\Tool\Input;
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
 * What the issue tools return (D156): a write returns the state of the issue, and `get_issue` returns the state and
 * the parts that `fields` names. I2 with `fields` is the twin of `get_issue`.
 */
final class IssueFieldsToolTest extends WebTestCase
{
    use ApiFixtures;
    use JsonApiAssertions;
    use McpAssertions;
    use ResetDatabase;

    private const array WRITE_MEMBERS = ['key', 'status', 'waitingFor', 'approval', 'claim', 'planRevision', 'planApproved', 'allowedStatuses', 'updatedAt', 'entryId'];
    private const array STATE_MEMBERS = ['key', 'title', 'category', 'status', 'waitingFor', 'approval', 'claim', 'requester', 'assignee', 'planRevision', 'planApproved', 'allowedStatuses', 'updatedAt', 'sectionChars'];
    private const string PROBLEM = 'Invoice totals round each line. Done when a test with three lines of 0.335 gives 1.01.';
    private const string PLAN = '1. Add `TaxRounding::perInvoice()`. 2. Test three lines of 0.335.';
    private const string REVIEW_NOTE = 'The plan covers the rounding and its test.';
    private const string INTRODUCTION = "Rounding für each line.\n\n";
    private const string RESEARCH = "## Research\n\nFact one.\n\n### Sources\n\n```sh\n# not a heading\n```\n\n";
    private const string STEPS = "## Steps\n\n1. First.";
    private const string NOTES = self::INTRODUCTION.self::RESEARCH.self::STEPS;
    private const string SESSION = 'billing-3f9a';

    private KernelBrowser $client;

    private string $secret;

    private McpTestClient $mcp;

    /** @var array<string, array<string, mixed>> The result of each write tool, by tool name */
    private array $writes;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $user = TenantFixtures::of(self::getContainer())->create();
        $this->secret = self::storeToken($user)[1];
        $this->mcp = new McpTestClient($this->client, $this->secret);
        self::storeProject($user->getTenantId(), 'SM', ApprovalMode::AgentReview);
        $this->writes['create_issue'] = $this->call('create_issue', ['project' => 'SM', 'title' => 'Round invoice totals once', 'category' => 'change', 'problem' => self::PROBLEM, 'status' => 'todo']);
        $this->call('create_issue', ['project' => 'SM', 'title' => 'Show the rounding mode', 'category' => 'change']);
        $this->writes['update_issue'] = $this->call('update_issue', ['issue' => 'SM-1', 'plan' => self::PLAN, 'notes' => self::NOTES]);
        $this->writes['approve_plan'] = $this->call('approve_plan', ['issue' => 'SM-1', 'planRevision' => $this->writes['update_issue']['planRevision'], 'reviewer' => 'plan-reviewer', 'reviewNote' => self::REVIEW_NOTE]);
        $this->writes['set_issue_status'] = $this->call('set_issue_status', ['issue' => 'SM-1', 'status' => 'in_progress']);
        $this->writes['comment_on_issue'] = $this->call('comment_on_issue', ['issue' => 'SM-1', 'body' => 'The test is next.']);
        $this->writes['link_issues'] = $this->call('link_issues', ['issue' => 'SM-2', 'target' => 'SM-1', 'note' => 'SM-1 rounds the totals.']);
    }

    #[TestDox('Each issue write returns the state of the issue and no text, and comment_on_issue returns the ID of its comment')]
    public function testWriteReturnsTheState(): void
    {
        $thread = $this->call('get_issue', ['issue' => 'SM-1', 'fields' => ['thread']])['thread'];

        foreach ($this->writes as $tool => $result) {
            self::assertSame([], array_diff(array_keys($result), self::WRITE_MEMBERS), $tool);
        }

        self::assertSame(['SM-1', 'SM-1', 'SM-1', 'SM-1', 'SM-1', 'SM-2'], array_column($this->writes, 'key'));
        self::assertSame([false, false, true, true, true, false], array_column($this->writes, 'planApproved'));
        self::assertSame([null, null, null, null, array_last($thread)['id'], null], array_values(array_map(static fn (array $write): ?string => $write['entryId'] ?? null, $this->writes)));
        self::assertSame(['comment', 'The test is next.'], [array_last($thread)['kind'], array_last($thread)['body']]);
    }

    #[TestDox('get_issue without fields returns the state and the size of each section in characters, and no text, link, or thread')]
    public function testWithoutFields(): void
    {
        $read = $this->call('get_issue', ['issue' => 'SM-1']);

        self::assertSame(['issue'], array_keys($read));
        self::assertSame(self::STATE_MEMBERS, array_keys($read['issue']));
        self::assertSame(
            ['problem' => mb_strlen(self::PROBLEM), 'acceptanceCriteria' => 0, 'plan' => mb_strlen(self::PLAN), 'result' => 0, 'followUps' => 0, 'notes' => mb_strlen(self::NOTES)],
            $read['issue']['sectionChars'],
        );
        self::assertSame(['Round invoice totals once', 'in_progress', true], [$read['issue']['title'], $read['issue']['status'], $read['issue']['planApproved']]);
    }

    #[TestDox('get_issue with fields returns the named parts and no other')]
    public function testFields(): void
    {
        $read = $this->call('get_issue', ['issue' => 'SM-1', 'fields' => ['links', 'planApproval', 'plan', 'result']]);
        $thread = $this->call('get_issue', ['issue' => 'SM-1', 'fields' => ['thread']]);

        self::assertSame(['issue', 'links'], array_keys($read));
        self::assertSame([...self::STATE_MEMBERS, 'plan', 'planApproval'], array_keys($read['issue']), 'result is null, so the tool leaves it out.');
        self::assertSame([self::PLAN, 'plan-reviewer', self::REVIEW_NOTE], [$read['issue']['plan'], $read['issue']['planApproval']['reviewer'], $read['issue']['planApproval']['reviewNote']]);
        self::assertSame([['SM-2', 'relates']], array_map(static fn (array $link): array => [$link['issue']['key'], $link['kind']], $read['links']));
        self::assertSame([['issue', 'thread'], self::STATE_MEMBERS], [array_keys($thread), array_keys($thread['issue'])]);
    }

    #[TestDox('notesOutline lists the headings of the notes with the size of each part, and notesSections returns the parts under the named headings')]
    public function testNotesParts(): void
    {
        $read = $this->call('get_issue', ['issue' => 'SM-1', 'fields' => ['notesOutline'], 'notesSections' => ['Steps', '']])['issue'];
        $whole = $this->call('get_issue', ['issue' => 'SM-1', 'fields' => ['notes']])['issue'];

        self::assertSame([...self::STATE_MEMBERS, 'notes', 'notesOutline'], array_keys($read));
        self::assertSame(self::INTRODUCTION.self::STEPS, $read['notes']);
        self::assertSame(self::NOTES, $whole['notes']);
        self::assertSame([
            ['heading' => '', 'level' => 0, 'chars' => mb_strlen(self::INTRODUCTION)],
            ['heading' => 'Research', 'level' => 2, 'chars' => mb_strlen(self::RESEARCH)],
            ['heading' => 'Sources', 'level' => 3, 'chars' => mb_strlen("### Sources\n\n```sh\n# not a heading\n```\n\n")],
            ['heading' => 'Steps', 'level' => 2, 'chars' => mb_strlen(self::STEPS)],
        ], $read['notesOutline']);
    }

    #[TestDox('update_issue and I7 with notesSection write one part of the notes and keep the others, and the thread has each whole version')]
    public function testWriteOnePart(): void
    {
        $steps = "## Steps\n\n1. First.\n2. Second.";
        $this->call('update_issue', ['issue' => 'SM-1', 'notesSection' => 'Steps', 'notes' => $steps]);
        self::assertApiResponse(self::bearerRequest($this->client, $this->secret, 'PATCH', '/api/v1/issues/SM-1', ['session' => self::SESSION, 'notesSection' => 'Result', 'notes' => "## Result\n\nDone."]), 200, 'issue.schema.json#/$defs/IssueWriteResult');

        $read = $this->call('get_issue', ['issue' => 'SM-1', 'fields' => ['notes', 'thread'], 'kind' => ['section_changed'], 'history' => true]);
        $versions = array_column(array_filter($read['thread'], static fn (array $entry): bool => 'notes' === $entry['section']), 'body');
        $joined = self::INTRODUCTION.self::RESEARCH.$steps."\n\n## Result\n\nDone.";

        self::assertSame($joined, $read['issue']['notes']);
        self::assertSame([self::NOTES, self::INTRODUCTION.self::RESEARCH.$steps, $joined], $versions);
    }

    #[TestDox('notesSection without notes, and notes that would pass 65,536 characters, are invalid_input')]
    public function testWriteOnePartRefusals(): void
    {
        $field = fn (array $arguments): array => array_column(self::assertToolError($this->mcp->callTool('update_issue', ['issue' => 'SM-1', 'session' => self::SESSION] + $arguments), 'invalid_input')['details']['violations'] ?? [], 'field');

        self::assertSame(['notesSection'], $field(['notesSection' => 'Steps']));
        self::assertSame(['notes'], $field(['notesSection' => 'Big', 'notes' => "## Big\n\n".str_repeat('x', 65520)]));
    }

    #[TestDox('I2 with fields returns the body of get_issue with the same selection')]
    public function testRestTwin(): void
    {
        $selections = [
            [[], ''],
            [['fields' => ['notesOutline', 'links'], 'notesSections' => ['Steps', 'Sources']], 'notesOutline,links&notesSections[]=Steps&notesSections[]=Sources'],
            [['fields' => ['thread'], 'label' => ['comment'], 'bodies' => false], 'thread&label=comment&bodies=false'],
        ];

        foreach ($selections as [$arguments, $query]) {
            $rest = self::assertApiResponse(self::bearerRequest($this->client, $this->secret, 'GET', "/api/v1/issues/SM-1?fields={$query}"), 200, 'issue.schema.json#/$defs/IssueSelection');

            self::assertSame(self::withoutNulls($rest), $this->call('get_issue', ['issue' => 'SM-1'] + $arguments), $query);
        }
    }

    #[TestDox('I2 without fields returns the whole issue with its links and its thread')]
    public function testRestWithoutFields(): void
    {
        $detail = self::assertApiResponse(self::bearerRequest($this->client, $this->secret, 'GET', '/api/v1/issues/SM-1'), 200, 'issue.schema.json#/$defs/IssueDetail');

        self::assertSame(['issue', 'links', 'thread'], array_keys($detail));
        self::assertSame([self::PROBLEM, self::PLAN, self::NOTES], [$detail['issue']['problem'], $detail['issue']['plan'], $detail['issue']['notes']]);
        self::assertSame(['key' => 'SM', 'name' => 'Project SM', 'approvalMode' => 'agent_review'], $detail['issue']['project']);
        self::assertSame(['agent', 'claude-code laptop', 'plan-reviewer'], [$detail['issue']['createdBy']['kind'], $detail['issue']['createdBy']['agentName'], $detail['issue']['planApproval']['reviewer']]);
        self::assertSame(['SM-2'], array_map(static fn (array $link): string => $link['issue']['key'], $detail['links']));
        self::assertSame(['plan_approved', 'comment'], array_column($detail['thread'], 'kind'));
    }

    #[TestDox('An unknown part of fields is the protocol error -32602, and a heading that the notes do not have is invalid_input on notesSections')]
    public function testUnknownValues(): void
    {
        $unknownPart = $this->mcp->callToolResponse('get_issue', ['issue' => 'SM-1', 'fields' => ['title']]);
        $unknownHeading = self::assertToolError($this->mcp->callTool('get_issue', ['issue' => 'SM-1', 'notesSections' => ['Missing']]), 'invalid_input');

        self::assertJsonRpcError($unknownPart, -32602);
        self::assertSame(['notesSections'], array_column($unknownHeading['details']['violations'] ?? [], 'field'));
    }

    #[TestDox('The value lists of the tool inputs equal the enums')]
    public function testInputListsEqualTheEnums(): void
    {
        $values = static fn (array $cases): array => array_map(static fn (\BackedEnum $case): int|string => $case->value, $cases);

        self::assertSame($values(IssuePart::cases()), Input::ISSUE_PARTS);
        self::assertSame($values(CommentLabel::cases()), Input::COMMENT_LABELS);
        self::assertSame($values(IssueEntryKind::cases()), Input::ENTRY_KINDS);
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
