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
    description: 'Return what changed in one project since cursor: the new entries of the threads of its issues, oldest first, each with the key of its issue, and the summary of each issue once in issues. An entry has no text, and chars is the size of its text. Your own entries and the replaced entries are left out. A link and a new issue without a problem write no entry. Without a cursor: the issues in todo, in_progress, in_review, and approved, and the newest cursor. hasMore true: call again at once with the returned cursor.',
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
        #[Schema(description: 'The cursor of the previous call. Null: the issues in work and the newest cursor', minimum: 0)]
        ?int $cursor = null,
        #[Schema(description: 'Maximum entries (with a cursor) or issues (without one)', minimum: 1, maximum: 200)]
        int $limit = 50,
        #[Schema(description: 'Your session name: the result then has the entries of your other sessions', minLength: 1, maxLength: 64, pattern: Input::NO_NUL)]
        ?string $session = null,
    ): CallToolResult {
        return $this->toolCall->run('get_issue_updates', fn (): GetIssueUpdatesResult => GetIssueUpdatesResult::of($this->issues->updates($project, $this->currentActor->get(), $session, $cursor, $limit)));
    }
}
