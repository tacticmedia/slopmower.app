<?php

declare(strict_types=1);

namespace App\Mcp\Tool;

use App\Application\IssueCommands;
use App\Application\Query\IssueQuery;
use App\Application\Query\IssueWriteResult;
use App\Domain\Identity\IssueEntryId;
use App\Domain\Issue\CommentLabel;
use App\Domain\Issue\IssueKey;
use App\Domain\Issue\WaitingFor;
use App\Domain\Request\CommentQuestion;
use App\Mcp\BundledSchemas;
use App\Mcp\ToolCall;
use App\Security\CurrentActor;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Attribute\Schema;
use Mcp\Schema\Result\CallToolResult;
use Mcp\Schema\ToolAnnotations;

/**
 * docs/specs/mcp.md section 4.25: REST I3.
 */
#[McpTool(
    name: 'comment_on_issue',
    title: 'Comment on issue',
    description: 'Add a Markdown comment to the thread of an issue, in any status. Each question to the user is a question comment: a question in another text does not reach the user. The answers of the user to questions replace the comment, with the label answer. When the user does not answer, a comment with the label dismissal replaces it. A replaced comment stays in the history, and get_issue and list_comments leave it out. A comment without waitingFor is never refused on session.',
    annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: false, openWorldHint: false),
    outputSchema: BundledSchemas::ISSUE_WRITE_RESULT,
)]
final readonly class CommentOnIssueTool
{
    public function __construct(
        private ToolCall $toolCall,
        private IssueCommands $issueCommands,
        private IssueQuery $issues,
        private CurrentActor $currentActor,
    ) {
    }

    /**
     * @param list<array{question: string, detail?: ?string}> $questions
     */
    public function __invoke(
        #[Schema(description: 'Issue key, for example SM-12', pattern: Input::ISSUE_KEY)]
        string $issue,
        #[Schema(description: Input::SESSION, minLength: 1, maxLength: 64, pattern: Input::NO_NUL)]
        string $session,
        #[Schema(description: 'Markdown comment, one thing per comment, not started with its label as a word, at most 4,000 characters', minLength: 1, maxLength: 65536, pattern: Input::NO_NUL)]
        string $body,
        #[Schema(description: 'comment: a remark. decision: a choice about the product or the design, with its reason. question, answer, and dismissal: the server sets them, and refuses them on a comment without questions. finding: a fact that the user needs, with its source; research goes into notes. deviation: the work differs from the plan. scope_creep: work that came up and was left out, or was added. review: the findings of a reviewing agent. coordination: an agreement between agents, for example the order of merges; the web UI hides it until the user shows it.')]
        CommentLabel $label = CommentLabel::Comment,
        #[Schema(description: 'id of a comment of an agent on this issue that no longer holds, in place of a second comment. Replace a question comment to withdraw it', pattern: Input::ULID)]
        ?string $replaces = null,
        #[Schema(description: 'With replaces: one line on why the comment changes. Required to replace a decision, a deviation, a finding, or a question comment', minLength: 1, maxLength: 200, pattern: Input::NO_NUL)]
        ?string $reason = null,
        #[Schema(description: 'Questions for the user, each answered with Yes, No, or text: one decision per question, your recommendation in detail. Send waitingFor requester with them', items: Input::QUESTION, maxItems: 10)]
        array $questions = [],
        #[Schema(description: 'requester or assignee: hand the issue to this party in the status that it has')]
        ?WaitingFor $waitingFor = null,
    ): CallToolResult {
        $asked = array_map(static fn (array $item): CommentQuestion => new CommentQuestion($item['question'], $item['detail'] ?? null), $questions);

        return $this->toolCall->run('comment_on_issue', function () use ($issue, $session, $body, $label, $replaces, $reason, $asked, $waitingFor): IssueWriteResult {
            $actor = $this->currentActor->get();

            $comment = $this->issueCommands->comment(IssueKey::fromString($issue, 'issue'), $body, $label, $actor, $session, null === $replaces ? null : IssueEntryId::fromString($replaces, 'replaces'), $asked, waitingFor: $waitingFor, reason: $reason);

            return $this->issues->writeResult($comment->getIssue(), $actor, $comment->getId());
        });
    }
}
