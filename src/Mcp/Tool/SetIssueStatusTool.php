<?php

declare(strict_types=1);

namespace App\Mcp\Tool;

use App\Application\IssueCommands;
use App\Application\Query\IssueQuery;
use App\Application\Query\IssueWriteResult;
use App\Domain\Issue\IssueKey;
use App\Domain\Issue\IssueStatus;
use App\Domain\Issue\StatusStatement;
use App\Domain\Issue\WaitingFor;
use App\Mcp\BundledSchemas;
use App\Mcp\ToolCall;
use App\Security\CurrentActor;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Attribute\Schema;
use Mcp\Schema\Result\CallToolResult;
use Mcp\Schema\ToolAnnotations;

/**
 * docs/specs/mcp.md section 4.24: REST I8.
 */
#[McpTool(
    name: 'set_issue_status',
    title: 'Set issue status',
    description: 'Move an issue to another status, or hand it to the other party in the status that it has. The server checks the state after the move: backlog, todo, in_progress, in_review, approved, and done need problem; in_progress, in_review, approved, and done need a plan that is approved as the approval of the issue says; in_review, approved, and done need result. approved, done, and wont_do from an agent are refused in the approval user. In agent_review an agent sets approved and done only from in_review. wont_do of a bug from an agent needs a reviewer in every approval. A reviewer is never the session of the call or the session that wrote the plan. done from approved is free in each approval. in_review and done from another status need firstCommitAuthoredAt, and done needs openQuestionsForUser 0 and no open question comment. A refusal is invalid_input on the field of the rule. allowedStatuses lists the other statuses that you can set now.',
    annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: false, openWorldHint: false),
    outputSchema: BundledSchemas::ISSUE_WRITE_RESULT,
)]
final readonly class SetIssueStatusTool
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
        #[Schema(description: 'The new status')]
        IssueStatus $status,
        #[Schema(description: 'requester or assignee after the move. Null: the default of the status: the requester in draft and in_review, the assignee in todo, in_progress, and approved, nobody in backlog, done, and wont_do. To hand the issue over for a decision, send the status that it has: allowedStatuses does not list it, and the hand-over is allowed')]
        ?WaitingFor $waitingFor = null,
        #[Schema(description: 'Markdown, at most 3,000 characters: why, for the thread; for approved in agent_review, the findings of the reviewer. Required for wont_do, and in agent_review for approved, wont_do, and done not from approved', minLength: 1, maxLength: 65536, pattern: Input::NO_NUL)]
        ?string $note = null,
        #[Schema(description: 'The session name of the agent that reviewed the result. A reviewer subagent uses its own: the session of its parent, a hyphen, r, and 4 hex digits. Refused when it is the session of this call or the session that wrote the plan. Required in agent_review for approved, wont_do, and done not from approved, and for wont_do of a bug', minLength: 1, maxLength: 64, pattern: Input::NO_NUL)]
        ?string $reviewer = null,
        #[Schema(description: 'The author time of the first commit of the issue, as `git log --format=%aI` prints it, or none. Required for in_review and done from another status. The issue keeps the earliest', minLength: 1, maxLength: 32, pattern: Input::NO_NUL)]
        ?string $firstCommitAuthoredAt = null,
        #[Schema(description: 'The number of questions to the user that your texts of this issue still hold: result, notes, and comments that are no question comment. Required for done. Above 0 is refused: ask each as a question comment first', minimum: 0)]
        ?int $openQuestionsForUser = null,
    ): CallToolResult {
        return $this->toolCall->run('set_issue_status', function () use ($issue, $session, $status, $waitingFor, $note, $reviewer, $firstCommitAuthoredAt, $openQuestionsForUser): IssueWriteResult {
            $actor = $this->currentActor->get();

            return $this->issues->writeResult($this->issueCommands->setStatus(IssueKey::fromString($issue, 'issue'), $status, $note, $reviewer, $actor, $session, $waitingFor, new StatusStatement($firstCommitAuthoredAt, $openQuestionsForUser)), $actor);
        });
    }
}
