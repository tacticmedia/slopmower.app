<?php

declare(strict_types=1);

namespace App\Mcp\Tool;

use App\Application\Query\RequestQuery;
use App\Application\RequestCommands;
use App\Domain\Identity\RequestId;
use App\Domain\Request\Command\MarkReadyForReview;
use App\Mcp\BundledSchemas;
use App\Mcp\Result\RequestWriteResult;
use App\Mcp\ToolCall;
use App\Security\CurrentActor;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Attribute\Schema;
use Mcp\Schema\Result\CallToolResult;
use Mcp\Schema\ToolAnnotations;

/**
 * docs/specs/mcp.md section 4.11: REST Q10.
 */
#[McpTool(
    name: 'mark_ready_for_review',
    title: 'Mark ready for review',
    description: 'Tell the user that a request that you hold is done. Refused with invalid_transition while a proposal is pending or rejected, or while requireApproval is true and no proposal is approved. Refused with commits_not_available while a linked commit is not in the clone of the server after one fetch.',
    annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: false, openWorldHint: false),
    outputSchema: BundledSchemas::REQUEST_WRITE_RESULT,
)]
final readonly class MarkReadyForReviewTool
{
    public function __construct(
        private ToolCall $toolCall,
        private RequestCommands $commands,
        private RequestQuery $requests,
        private CurrentActor $currentActor,
    ) {
    }

    public function __invoke(
        #[Schema(description: 'Request ID', pattern: Input::ULID)]
        string $id,
        #[Schema(description: 'What you changed and how you tested it, at most 5 lines. Without commits: why', minLength: 1, maxLength: 65536, pattern: Input::NO_NUL)]
        string $note,
    ): CallToolResult {
        return $this->toolCall->run('mark_ready_for_review', function () use ($id, $note): RequestWriteResult {
            $requestId = RequestId::fromString($id, 'id');
            $actor = $this->currentActor->get();

            return RequestWriteResult::of($this->requests->commandResult($requestId, $actor, $this->commands->markReadyForReview(new MarkReadyForReview($requestId, $note), $actor)));
        });
    }
}
