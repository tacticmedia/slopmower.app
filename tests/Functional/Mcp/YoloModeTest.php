<?php

declare(strict_types=1);

namespace App\Tests\Functional\Mcp;

use App\Domain\Issue\ApprovalMode;
use App\Tests\Support\Api\ApiFixtures;
use App\Tests\Support\Contract\JsonApiAssertions;
use App\Tests\Support\Database\ResetDatabase;
use App\Tests\Support\Mcp\McpAssertions;
use App\Tests\Support\Mcp\McpTestClient;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * "YOLO mode" of docs/specs/mcp.md (D148). The agent created SM-1 with the approval user in the by_issue project SM, and
 * the session HOLDER holds it. The signed-in user turns YOLO mode on with P3.
 */
final class YoloModeTest extends WebTestCase
{
    use ApiFixtures;
    use JsonApiAssertions;
    use McpAssertions;
    use ResetDatabase;

    private const string HOLDER = 'billing-3f9a';
    private const string OTHER = 'billing-77c0';
    private const string ISSUE = 'issue.schema.json#/$defs/IssueWriteResult';
    private const string YOLO_MODE_OFF = 'YOLO mode must be enabled by the user. Please ask the user to go to Project Settings and tick the YOLO mode checkbox';

    private KernelBrowser $client;

    private McpTestClient $mcp;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $user = self::signIn($this->client);
        $this->mcp = new McpTestClient($this->client, self::storeToken($user)[1]);
        self::storeProject($user->getTenantId(), 'SM', ApprovalMode::ByIssue);
        self::storeProject($user->getTenantId(), 'OPS');
        $this->call('create_issue', ['project' => 'SM', 'title' => 'Round invoice totals once', 'category' => 'change', 'problem' => 'Invoice totals round each line.', 'status' => 'todo', 'approval' => 'user']);
        $this->call('update_issue', ['issue' => 'SM-1', 'session' => self::HOLDER, 'notes' => 'Rounding is in `Invoice::total()`.']);
    }

    #[TestDox('With YOLO mode off, each YOLO tool fails with forbidden and the message, also before a claim of another session, and changes nothing')]
    public function testYoloModeOff(): void
    {
        $errors = [
            self::assertToolError($this->mcp->callTool('yolo_set_approval', ['issue' => 'SM-1', 'session' => self::OTHER, 'approval' => 'self']), 'forbidden'),
            self::assertToolError($this->mcp->callTool('yolo_release_claim', ['issue' => 'SM-1']), 'forbidden'),
        ];
        $issue = $this->call('get_issue', ['issue' => 'SM-1'] + self::WHOLE_ISSUE)['issue'];

        self::assertSame([self::YOLO_MODE_OFF, self::YOLO_MODE_OFF], array_column($errors, 'message'));
        self::assertSame(['user', self::HOLDER], [$issue['approval'], $issue['claim']['session']]);
    }

    #[TestDox('In YOLO mode, yolo_set_approval raises self to agent_review, which update_issue refuses, writes a field_changed entry, and takes the claim')]
    public function testRaiseApproval(): void
    {
        $this->turnOnYoloMode();
        self::assertApiResponse(self::apiRequest($this->client, 'PATCH', '/api/v1/issues/SM-1', ['approval' => 'self']), 200, self::ISSUE);

        $refused = self::assertToolError($this->mcp->callTool('update_issue', ['issue' => 'SM-1', 'session' => self::HOLDER, 'approval' => 'agent_review']), 'invalid_input');
        $raised = $this->call('yolo_set_approval', ['issue' => 'SM-1', 'session' => self::HOLDER, 'approval' => 'agent_review']);
        $byOther = self::assertToolError($this->mcp->callTool('yolo_set_approval', ['issue' => 'SM-1', 'session' => self::OTHER, 'approval' => 'user']), 'invalid_input');
        $entry = array_last($this->call('get_issue', ['issue' => 'SM-1', 'history' => true] + self::WHOLE_ISSUE)['thread']);

        self::assertSame(['approval'], array_column($refused['details']['violations'] ?? [], 'field'));
        self::assertSame(['agent_review', self::HOLDER], [$raised['approval'], $raised['claim']['session']]);
        self::assertSame(['session'], array_column($byOther['details']['violations'] ?? [], 'field'));
        self::assertSame(['field_changed', 'agent', 'approval', 'self', 'agent_review'], [$entry['kind'] ?? null, $entry['actor']['kind'] ?? null, $entry['field'] ?? null, $entry['oldValue'] ?? null, $entry['newValue'] ?? null]);
    }

    #[TestDox('In YOLO mode, yolo_set_approval refuses a lower approval with the way to the user, and a user still lowers it')]
    public function testLowerApprovalRefused(): void
    {
        $this->turnOnYoloMode();

        $refusals = [
            self::assertToolError($this->mcp->callTool('yolo_set_approval', ['issue' => 'SM-1', 'session' => self::HOLDER, 'approval' => 'self']), 'invalid_input'),
            self::assertToolError($this->mcp->callTool('yolo_set_approval', ['issue' => 'SM-1', 'session' => self::HOLDER, 'approval' => 'agent_review']), 'invalid_input'),
        ];
        $unchanged = $this->call('get_issue', ['issue' => 'SM-1']);
        $byUser = self::assertApiResponse(self::apiRequest($this->client, 'PATCH', '/api/v1/issues/SM-1', ['approval' => 'self']), 200, self::ISSUE);

        foreach ($refusals as $refusal) {
            self::assertSame(['approval'], array_column($refusal['details']['violations'] ?? [], 'field'));
            self::assertStringContainsString('ask the user to click Approve plan, or to answer a question comment', $refusal['message']);
        }

        self::assertSame('user', $unchanged['issue']['approval']);
        self::assertSame('self', $byUser['approval']);
    }

    #[TestDox('In YOLO mode, yolo_release_claim removes the claim of another session, which the next write takes')]
    public function testReleaseClaim(): void
    {
        $this->turnOnYoloMode();

        $released = $this->call('yolo_release_claim', ['issue' => 'SM-1']);
        $taken = $this->call('update_issue', ['issue' => 'SM-1', 'session' => self::OTHER, 'notes' => 'The test is next.']);

        self::assertNull($released['claim']);
        self::assertSame(self::OTHER, $taken['claim']['session']);
    }

    #[TestDox('resources/list names yolo_mode and the two skills, resources/read returns each project of the token with its YOLO mode, and each skill resource returns the text of its skill')]
    public function testResource(): void
    {
        $this->turnOnYoloMode();

        $listed = $this->mcp->request('resources/list')['result']['resources'] ?? null;
        $read = $this->mcp->request('resources/read', ['uri' => 'slopmower://yolo_mode'])['result']['contents'] ?? null;

        self::assertIsArray($listed);
        self::assertIsArray($read);
        $resources = array_map(static fn (array $resource): array => [$resource['uri'], $resource['name'], $resource['mimeType']], $listed);
        sort($resources);

        self::assertSame([['slopmower://skills/slopmower', 'skill_slopmower', 'text/markdown'], ['slopmower://skills/slopmower-issues', 'skill_slopmower_issues', 'text/markdown'], ['slopmower://yolo_mode', 'yolo_mode', 'application/json']], $resources);

        foreach (['slopmower' => 'skill', 'slopmower-issues' => 'skill-issues'] as $name => $directory) {
            $skill = $this->mcp->request('resources/read', ['uri' => "slopmower://skills/{$name}"])['result']['contents'][0] ?? null;
            self::assertSame(['text/markdown', (string) file_get_contents(\dirname(__DIR__, 3)."/docs/user/{$directory}/SKILL.md")], [$skill['mimeType'] ?? null, $skill['text'] ?? null], $name);
        }

        self::assertSame('application/json', $read[0]['mimeType']);
        self::assertSame(['projects' => [['key' => 'OPS', 'yoloMode' => false], ['key' => 'SM', 'yoloMode' => true]]], json_decode($read[0]['text'], true, flags: \JSON_THROW_ON_ERROR));
    }

    private function turnOnYoloMode(): void
    {
        self::assertApiResponse(self::apiRequest($this->client, 'PATCH', '/api/v1/projects/SM', ['yoloMode' => true]), 200, 'project.schema.json');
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
}
