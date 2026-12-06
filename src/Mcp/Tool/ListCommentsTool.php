<?php

declare(strict_types=1);

namespace App\Mcp\Tool;

use App\Application\Query\IssueQuery;
use App\Domain\Identity\IssueEntryId;
use App\Domain\Issue\CommentLabel;
use App\Domain\Issue\IssueKey;
use App\Mcp\BundledSchemas;
use App\Mcp\Result\ListCommentsResult;
use App\Mcp\ToolCall;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Attribute\Schema;
use Mcp\Schema\Result\CallToolResult;
use Mcp\Schema\ToolAnnotations;

/**
 * docs/specs/mcp.md section 4.28: REST I5.
 */
#[McpTool(
    name: 'list_comments',
    title: 'List comments',
    description: 'List the comments of every issue of one project, newest first, each with the key of its issue, its label, its body, and its questions. issues has the summary of each issue once. A replaced comment is left out. issue returns only the comments of that issue, and no summary. label returns only the comments with one of these labels: every decision of the project or of one issue is one call. question returns the questions that wait for the user, because the answers and a dismissal replace their question comment.',
    annotations: new ToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
    outputSchema: BundledSchemas::LIST_COMMENTS_RESULT,
)]
final readonly class ListCommentsTool
{
    public function __construct(
        private ToolCall $toolCall,
        private IssueQuery $issues,
    ) {
    }

    /**
     * @param list<string> $label
     */
    public function __invoke(
        #[Schema(description: 'Project key from list_projects, for example SM', pattern: Input::PROJECT_KEY)]
        string $project,
        #[Schema(description: 'Only the comments of this issue of the project, for example SM-12', pattern: Input::ISSUE_KEY)]
        ?string $issue = null,
        #[Schema(description: 'Only the comments with one of these labels', items: ['type' => 'string', 'enum' => Input::COMMENT_LABELS], uniqueItems: true)]
        array $label = [],
        #[Schema(description: 'nextCursor of the previous page', minLength: 1, pattern: Input::NO_NUL)]
        ?string $cursor = null,
        #[Schema(description: 'Page size', minimum: 1, maximum: 200)]
        int $limit = 50,
        #[Schema(description: 'Only the comments after the entry with this id', pattern: Input::ULID)]
        ?string $since = null,
        #[Schema(description: 'false: each comment without body and questions, and with chars, the size of its body and its questions with their answers')]
        bool $bodies = true,
    ): CallToolResult {
        return $this->toolCall->run('list_comments', fn (): ListCommentsResult => ListCommentsResult::of($this->issues->comments($project, null === $issue ? null : IssueKey::fromString($issue, 'issue'), array_map(CommentLabel::from(...), $label), $limit, $cursor, null === $since ? null : IssueEntryId::fromString($since, 'since'), $bodies), null !== $issue));
    }
}
