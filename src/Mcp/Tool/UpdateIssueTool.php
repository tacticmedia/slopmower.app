<?php

declare(strict_types=1);

namespace App\Mcp\Tool;

use App\Application\IssueCommands;
use App\Application\Query\IssueQuery;
use App\Application\Query\IssueWriteResult;
use App\Domain\Issue\ApprovalMode;
use App\Domain\Issue\IssueCategory;
use App\Domain\Issue\IssueKey;
use App\Domain\Issue\IssuePartyKind;
use App\Mcp\BundledSchemas;
use App\Mcp\ToolCall;
use App\Security\CurrentActor;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Attribute\Schema;
use Mcp\Schema\Result\CallToolResult;
use Mcp\Schema\ToolAnnotations;

/**
 * docs/specs/mcp.md section 4.23: REST I7.
 */
#[McpTool(
    name: 'update_issue',
    title: 'Update issue',
    description: 'Change the title, the category, the sections, the approval, or a party of an issue. Null keeps a field. Give at least one field. Refused on an issue in done or wont_do.',
    annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: true, openWorldHint: false),
    outputSchema: BundledSchemas::ISSUE_WRITE_RESULT,
)]
final readonly class UpdateIssueTool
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
        #[Schema(description: 'One line that names the issue', minLength: 1, maxLength: 200, pattern: Input::NO_NUL)]
        ?string $title = null,
        #[Schema(description: Input::CATEGORY)]
        ?IssueCategory $category = null,
        #[Schema(description: Input::PROBLEM, minLength: 1, maxLength: 65536, pattern: Input::NO_NUL)]
        ?string $problem = null,
        #[Schema(description: Input::ACCEPTANCE_CRITERIA, minLength: 1, maxLength: 65536, pattern: Input::NO_NUL)]
        ?string $acceptanceCriteria = null,
        #[Schema(description: 'Markdown, for the user, at most 1,500 characters: what changes, one line each; out of scope; risk. No files, tests, sources, quotes, if branches, or priority, effort, or triage lines. New text clears the approval. An agent cannot change it in in_progress, in_review, or approved', minLength: 1, maxLength: 65536, pattern: Input::NO_NUL)]
        ?string $plan = null,
        #[Schema(description: 'Markdown, for the user, at most 1,500 characters: what changed, the branch or after the merge the commits, and each deviation from the plan. No file lists or test counts', minLength: 1, maxLength: 65536, pattern: Input::NO_NUL)]
        ?string $result = null,
        #[Schema(description: 'Markdown: what came up and was left out. At most 4,000 characters', minLength: 1, maxLength: 65536, pattern: Input::NO_NUL)]
        ?string $followUps = null,
        #[Schema(description: 'Markdown, for the agents: research with sources, steps with files, tests, what is not checked, and progress. A decision, a finding, or a deviation is a comment with that label, and notes name its entry ID. A question to the user is a question comment. One ## heading per topic. At most 15,000 characters. A change keeps the plan approval. Write it at milestones and before a hand-over', minLength: 1, maxLength: 65536, pattern: Input::NO_NUL)]
        ?string $notes = null,
        #[Schema(description: 'A heading of notes, as notesOutline lists it: notes is then only the new text of that part, from its heading to the next heading of the same or a higher level, with its nested headings. A new heading goes at the end. The empty heading is the text before the first heading', maxLength: 1000, pattern: Input::NO_NUL)]
        ?string $notesSection = null,
        #[Schema(description: 'Only in approvalMode by_issue. An agent changes it only to user, and with the agent as the requester also sends requester user', enum: ['user', 'agent_review', 'self', null])]
        ?ApprovalMode $approval = null,
        #[Schema(description: 'user or agent. Null keeps it. A change hands the issue to the new party of its waitingFor')]
        ?IssuePartyKind $requester = null,
        #[Schema(description: 'user or agent. Null keeps it. A change hands the issue to the new party of its waitingFor')]
        ?IssuePartyKind $assignee = null,
    ): CallToolResult {
        return $this->toolCall->run('update_issue', function () use ($issue, $session, $title, $category, $problem, $acceptanceCriteria, $plan, $result, $followUps, $notes, $notesSection, $approval, $requester, $assignee): IssueWriteResult {
            $actor = $this->currentActor->get();

            return $this->issues->writeResult($this->issueCommands->update(IssueKey::fromString($issue, 'issue'), $title, $problem, $acceptanceCriteria, $plan, $result, $followUps, $notes, $actor, $session, $approval, $category, $requester, $assignee, $notesSection), $actor);
        });
    }
}
