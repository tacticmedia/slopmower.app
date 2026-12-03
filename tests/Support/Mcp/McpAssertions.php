<?php

declare(strict_types=1);

namespace App\Tests\Support\Mcp;

use App\Mcp\Tool\Input;
use App\Tests\Support\Contract\SchemaValidator;

/**
 * Checks tools/call results against docs/specs/mcp.md: the outputSchema of the tool, the schema file it bundles, and
 * the error mapping of section 5.
 */
trait McpAssertions
{
    /** The schema file behind the outputSchema of each tool, docs/specs/mcp.md section 4. */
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

    /** The arguments of get_issue that return every part of the issue. */
    private const array WHOLE_ISSUE = ['fields' => Input::ISSUE_PARTS];

    /**
     * Reads the outputSchema through tools/list, so call it right after the tools/call.
     *
     * @param array<string, mixed> $result The last tools/call result of $mcp
     *
     * @return array<string, mixed> The structuredContent
     */
    private static function assertToolResult(McpTestClient $mcp, array $result, string $tool): array
    {
        self::assertFalse($result['isError'] ?? false, (string) json_encode($result));
        self::assertIsArray($result['structuredContent'] ?? null);
        $structuredContent = $mcp->lastResultMemberJson('structuredContent');
        $outputSchema = json_encode($mcp->tool($tool)->outputSchema, \JSON_THROW_ON_ERROR);

        self::assertSame([], SchemaValidator::errorsAgainst($structuredContent, $outputSchema), "structuredContent does not match the outputSchema of {$tool}: {$structuredContent}");
        self::assertSame([], SchemaValidator::errors($structuredContent, self::TOOL_SCHEMAS[$tool]), 'structuredContent does not match '.self::TOOL_SCHEMAS[$tool].": {$structuredContent}");

        return $result['structuredContent'];
    }

    /**
     * The agent approves the plan of the issue as its own, which the approval `self` needs before the work (D158).
     *
     * @return array<string, mixed> The structuredContent of approve_plan
     */
    private static function approveOwnPlan(McpTestClient $mcp, string $key, string $session): array
    {
        $planRevision = self::assertToolResult($mcp, $mcp->callTool('get_issue', ['issue' => $key]), 'get_issue')['issue']['planRevision'];

        return self::assertToolResult($mcp, $mcp->callTool('approve_plan', ['issue' => $key, 'session' => $session, 'planRevision' => $planRevision, 'reviewNote' => 'The plan solves the problem and meets the criteria.']), 'approve_plan');
    }

    /**
     * @return array<string, mixed> `issue` of get_issue with every part
     */
    private static function wholeIssue(McpTestClient $mcp, string $key): array
    {
        return self::assertToolResult($mcp, $mcp->callTool('get_issue', ['issue' => $key] + self::WHOLE_ISSUE), 'get_issue')['issue'];
    }

    /**
     * @param array<string, mixed> $result A tools/call result
     *
     * @return array{code: string, message: string, details: array<string, mixed>|null}
     */
    private static function assertToolError(array $result, string $code): array
    {
        self::assertTrue($result['isError'] ?? false, (string) json_encode($result));
        self::assertArrayNotHasKey('structuredContent', $result);
        self::assertIsArray($result['content']);
        self::assertCount(1, $result['content']);
        self::assertSame('text', $result['content'][0]['type']);
        $text = $result['content'][0]['text'];
        self::assertIsString($text);
        self::assertSame([], SchemaValidator::errors($text, 'error.schema.json'), "The text is no Error JSON: {$text}");
        /** @var array{error: array{code: string, message: string, details: array<string, mixed>|null}} $body */
        $body = json_decode($text, true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame($code, $body['error']['code']);

        return $body['error'];
    }

    /**
     * @param array<string, mixed> $response A JSON-RPC response
     *
     * @return array<string, mixed> The JSON-RPC error
     */
    private static function assertJsonRpcError(array $response, int $code): array
    {
        self::assertArrayNotHasKey('result', $response);
        self::assertIsArray($response['error'] ?? null, (string) json_encode($response));
        self::assertSame($code, $response['error']['code']);

        return $response['error'];
    }
}
