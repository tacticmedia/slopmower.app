<?php

declare(strict_types=1);

namespace App\Tests\Support\Mcp;

use App\Mcp\Tool\Input;
use App\Mcp\ToolCall;
use App\Tests\Support\Contract\SchemaValidator;

/**
 * Checks tools/call results against docs/specs/mcp.md: the outputSchema of the tool, the schema file it bundles, and
 * the error mapping of section 5.
 */
trait McpAssertions
{
    /** The arguments of get_issue that return every part of the issue. */
    private const array WHOLE_ISSUE = ['fields' => Input::ISSUE_PARTS];

    /**
     * Reads the outputSchema through tools/list, so call it right after the tools/call. The REST twin checks the result
     * against its schema file, which requires the null members that the tool leaves out (D159).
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
        $text = $result['content'][0]['text'] ?? null;
        self::assertIsString($text);

        self::assertSame([], SchemaValidator::errorsAgainst($structuredContent, $outputSchema), "structuredContent does not match the outputSchema of {$tool}: {$structuredContent}");
        self::assertSame($result['structuredContent'], self::toolForm($result['structuredContent']), "structuredContent of {$tool} has a null member.");
        self::assertSame([['type' => 'text', 'text' => $text]], $result['content']);
        self::assertStringNotContainsString("\n", $text, 'The text copy is compact JSON.');
        self::assertSame($structuredContent, json_encode(json_decode($text, flags: \JSON_THROW_ON_ERROR), \JSON_THROW_ON_ERROR), 'The text copy is the JSON of structuredContent.');

        return $result['structuredContent'];
    }

    /**
     * @param array<mixed> $body A REST body, or a part of one
     *
     * @return array<mixed> The body as a tool returns it: each actor and issue party as its kind and name (D170), and
     *                      without its null members (D159)
     */
    private static function toolForm(array $body): array
    {
        /* @var array<mixed> */
        return json_decode(json_encode(ToolCall::withoutNulls(self::namesOnly($body)), \JSON_THROW_ON_ERROR), true, flags: \JSON_THROW_ON_ERROR);
    }

    /**
     * An actor and an issue party are the objects with the kind user, agent, or system and the member userId.
     *
     * @param array<mixed> $value
     *
     * @return array<mixed>
     */
    private static function namesOnly(array $value): array
    {
        if (\array_key_exists('userId', $value) && \in_array($value['kind'] ?? null, ['user', 'agent', 'system'], true)) {
            return ['kind' => $value['kind'], 'name' => $value['name'] ?? null];
        }

        return array_map(static fn (mixed $member): mixed => \is_array($member) ? self::namesOnly($member) : $member, $value);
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
     * @param array<string, mixed> $result The structuredContent of a request write tool (D160)
     *
     * @return array{array<string, mixed>, list<array<string, mixed>>} get_request of the request, and its thread entry of each of `eventIds`, in that order
     */
    private static function requestAfterWrite(McpTestClient $mcp, array $result): array
    {
        $request = self::assertToolResult($mcp, $mcp->callTool('get_request', ['id' => $result['id']]), 'get_request');
        $entriesById = array_column($request['thread'], null, 'eventId');
        $written = array_map(static fn (string $id): array => $entriesById[$id] ?? self::fail("The event {$id} is not in the thread."), $result['eventIds']);

        return [$request, array_values($written)];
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
