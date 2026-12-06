<?php

declare(strict_types=1);

namespace App\Mcp\Tool;

use App\Application\Query\IssueQuery;
use App\Mcp\BundledSchemas;
use App\Mcp\Result\GetIssueUpdatesResult;
use App\Mcp\ToolCall;
use App\Security\CurrentActor;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Attribute\Schema;
use Mcp\Schema\Result\CallToolResult;
use Mcp\Schema\ToolAnnotations;

/**
 * docs/specs/mcp.md section 4.29: REST I10.
 */
#[McpTool(
    name: 'get_issue_updates',
    title: 'Get issue updates',
    description: 'Return what changed in one project since cursor: the new entries of the threads of its issues, oldest first, each with the key of its issue. issues has the summary of each issue once. An entry has no text, and chars is the size of its text: read it with get_issue, fields thread, with label, kind, since, or limit. Your own entries and replaced entries are left out. Send your session to get the entries of your other sessions; without it, the entries of every session of your token are left out. Without a cursor, return the issues in todo, in_progress, in_review, and approved, and the newest cursor. Always keep the returned cursor for the next call; if hasMore is true, call again at once. Poll it while an issue waits for the user: answers are a comment with the label answer, a dismissal is a comment with the label dismissal, an approval is a plan_approved entry, a change of the approval is a field_changed entry with field approval. A link and a new issue without a problem write no entry.',
    annotations: new ToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
    outputSchema: BundledSchemas::GET_ISSUE_UPDATES_RESULT,
)]
final readonly class GetIssueUpdatesTool
{
    public function __construct(
        private ToolCall $toolCall,
        private IssueQuery $issues,
        private CurrentActor $currentActor,
    ) {
    }

    public function __invoke(
        #[Schema(description: 'Project key from list_projects, for example SM', pattern: Input::PROJECT_KEY)]
        string $project,
        #[Schema(description: 'The cursor from the previous call. Null returns the issues in work and the newest cursor.', minimum: 0)]
        ?int $cursor = null,
        #[Schema(description: 'Maximum entries (with a cursor) or issues (without one)', minimum: 1, maximum: 200)]
        int $limit = 50,
        #[Schema(description: Input::SESSION, minLength: 1, maxLength: 64, pattern: Input::NO_NUL)]
        ?string $session = null,
    ): CallToolResult {
        return $this->toolCall->run('get_issue_updates', fn (): GetIssueUpdatesResult => GetIssueUpdatesResult::of($this->issues->updates($project, $this->currentActor->get(), $session, $cursor, $limit)));
    }
}
