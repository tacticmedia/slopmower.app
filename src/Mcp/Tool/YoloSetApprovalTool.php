<?php

declare(strict_types=1);

namespace App\Mcp\Tool;

use App\Application\IssueCommands;
use App\Application\Query\IssueQuery;
use App\Application\Query\IssueWriteResult;
use App\Domain\Issue\ApprovalMode;
use App\Domain\Issue\IssueKey;
use App\Mcp\BundledSchemas;
use App\Mcp\ToolCall;
use App\Security\CurrentActor;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Attribute\Schema;
use Mcp\Schema\Result\CallToolResult;
use Mcp\Schema\ToolAnnotations;

/**
 * docs/specs/mcp.md section 4.30.
 */
#[McpTool(
    name: 'yolo_set_approval',
    title: 'Set approval in YOLO mode',
    description: 'Only in YOLO mode and in approvalMode by_issue: raise the approval of an issue, in the order self, agent_review, user. A lower approval is refused: for a decision of the user, ask the user to click Approve plan, or to answer a question comment. Refused with forbidden while YOLO mode is off. The rules of the issue tools check the issue with the new approval. The change writes a field_changed entry.',
    annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: true, openWorldHint: false),
    outputSchema: BundledSchemas::ISSUE_WRITE_RESULT,
)]
final readonly class YoloSetApprovalTool
{
    public function __construct(
        private ToolCall $toolCall,
        private IssueCommands $issueCommands,
        private IssueQuery $issues,
        private CurrentActor $currentActor,
    ) {
    }

    public function __invoke(
        #[Schema(description: 'Issue key, for example SM-12', pattern: Input::ISSUE_KEY)]
        string $issue,
        #[Schema(description: Input::SESSION, minLength: 1, maxLength: 64, pattern: Input::NO_NUL)]
        string $session,
        #[Schema(description: 'With the agent as the requester, user is refused: use update_issue with requester user', enum: ['user', 'agent_review', 'self'])]
        ApprovalMode $approval,
    ): CallToolResult {
        return $this->toolCall->run('yolo_set_approval', function () use ($issue, $session, $approval): IssueWriteResult {
            $actor = $this->currentActor->get();

            return $this->issues->writeResult($this->issueCommands->setApprovalInYoloMode(IssueKey::fromString($issue, 'issue'), $approval, $actor, $session), $actor);
        });
    }
}
