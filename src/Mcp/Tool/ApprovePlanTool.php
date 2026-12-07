<?php

declare(strict_types=1);

namespace App\Mcp\Tool;

use App\Application\IssueCommands;
use App\Application\Query\IssueQuery;
use App\Application\Query\IssueWriteResult;
use App\Domain\Identity\IssueEntryId;
use App\Domain\Issue\IssueKey;
use App\Mcp\BundledSchemas;
use App\Mcp\ToolCall;
use App\Security\CurrentActor;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Attribute\Schema;
use Mcp\Schema\Result\CallToolResult;
use Mcp\Schema\ToolAnnotations;

/**
 * docs/specs/mcp.md section 4.27.
 */
#[McpTool(
    name: 'approve_plan',
    title: 'Approve plan',
    description: 'Record the approval of the plan of an issue. The builder sends it, because it holds the claim. Refused in the approval user, for an issue without a plan, for a planRevision that is not the newest, and for a reviewer that is the session of the call or the session that wrote the plan.',
    annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: false, openWorldHint: false),
    outputSchema: BundledSchemas::ISSUE_WRITE_RESULT,
)]
final readonly class ApprovePlanTool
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
        #[Schema(description: 'planRevision of the issue, as the reviewer read it', pattern: Input::ULID)]
        string $planRevision,
        #[Schema(description: 'Markdown, at least 20 characters: the findings of the review. In the approval self: what you checked', minLength: 20, maxLength: 65536, pattern: Input::NO_NUL)]
        string $reviewNote,
        #[Schema(description: 'The session name of the reviewing agent. A reviewer subagent uses its own: the session of its parent, a hyphen, r, and 4 hex digits. Refused when it is the session of this call or the session that wrote the plan. Required in agent_review. None in self', minLength: 1, maxLength: 64, pattern: Input::NO_NUL)]
        ?string $reviewer = null,
    ): CallToolResult {
        return $this->toolCall->run('approve_plan', function () use ($issue, $session, $planRevision, $reviewer, $reviewNote): IssueWriteResult {
            $actor = $this->currentActor->get();

            return $this->issues->writeResult($this->issueCommands->approvePlan(IssueKey::fromString($issue, 'issue'), IssueEntryId::fromString($planRevision, 'planRevision'), $reviewer, $reviewNote, $actor, $session), $actor);
        });
    }
}
