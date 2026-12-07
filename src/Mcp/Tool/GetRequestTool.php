<?php

declare(strict_types=1);

namespace App\Mcp\Tool;

use App\Application\Query\RequestQuery;
use App\Application\Query\RequestView;
use App\Domain\Git\CommitShaPrefix;
use App\Domain\Identity\RequestId;
use App\Mcp\BundledSchemas;
use App\Mcp\ToolCall;
use App\Security\CurrentActor;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Attribute\Schema;
use Mcp\Schema\Result\CallToolResult;
use Mcp\Schema\ToolAnnotations;

/**
 * docs/specs/mcp.md section 4.5: REST Q3.
 */
#[McpTool(
    name: 'get_request',
    title: 'Get request',
    description: 'Return one request in full: title, type, group, body, thread, anchor with a code snapshot at the review commit, linked commits, location, excerpt, proposal, delivery, and allowedActions. location is at the default-branch head, or at the commit of at. A general request has anchor, location, and excerpt null. body is the text of the request, and differs from the first thread entry when the user edited a suggestion before accepting it.',
    annotations: new ToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
    outputSchema: BundledSchemas::REQUEST,
)]
final readonly class GetRequestTool
{
    public function __construct(
        private ToolCall $toolCall,
        private RequestQuery $requests,
        private CurrentActor $currentActor,
    ) {
    }

    public function __invoke(
        #[Schema(description: 'Request ID', pattern: Input::ULID)]
        string $id,
        #[Schema(description: 'Commit SHA (7-64 hex digits) in the clone of the server to locate the anchor at', pattern: Input::COMMIT_SHA_PREFIX)]
        ?string $at = null,
        #[Schema(description: 'Lines of context around the located code, as excerpt', minimum: 0, maximum: 50)]
        ?int $context = null,
    ): CallToolResult {
        return $this->toolCall->run('get_request', fn (): RequestView => $this->requests->get(
            RequestId::fromString($id, 'id'),
            $this->currentActor->get(),
            null === $at ? null : CommitShaPrefix::fromString($at, 'at'),
            $context,
        ));
    }
}
