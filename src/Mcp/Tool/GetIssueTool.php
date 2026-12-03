<?php

declare(strict_types=1);

namespace App\Mcp\Tool;

use App\Application\Query\IssuePart;
use App\Application\Query\IssueQuery;
use App\Application\Query\IssueThreadFilter;
use App\Domain\Identity\IssueEntryId;
use App\Domain\Issue\CommentLabel;
use App\Domain\Issue\IssueEntryKind;
use App\Domain\Issue\IssueKey;
use App\Mcp\BundledSchemas;
use App\Mcp\ToolCall;
use App\Security\CurrentActor;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Attribute\Schema;
use Mcp\Schema\Result\CallToolResult;
use Mcp\Schema\ToolAnnotations;

/**
 * docs/specs/mcp.md section 4.21: REST I2 with `fields`.
 */
#[McpTool(
    name: 'get_issue',
    title: 'Get issue',
    description: 'Read one issue. Without fields: its state, and sectionChars with the size of each section, no text. fields adds the parts that you name, so ask only for what you need. Read long notes in two steps: notesOutline lists the headings, notesSections returns the parts under the headings that you name. thread is the current content, oldest first: no replaced entry, and only comments, status changes with a note, and plan approvals with a review note. history: true returns every entry, also each section version with its text in body. label, kind, since, limit, and bodies select entries of thread.',
    annotations: new ToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
    outputSchema: BundledSchemas::ISSUE_SELECTION,
)]
final readonly class GetIssueTool
{
    public function __construct(
        private ToolCall $toolCall,
        private IssueQuery $issues,
        private CurrentActor $currentActor,
    ) {
    }

    /**
     * @param list<string> $fields
     * @param list<string> $notesSections
     * @param list<string> $label
     * @param list<string> $kind
     */
    public function __invoke(
        #[Schema(description: 'Issue key, for example SM-12', pattern: Input::ISSUE_KEY)]
        string $issue,
        #[Schema(description: 'The parts to add to the state. planApproval has the review note of the approval.', items: ['type' => 'string', 'enum' => Input::ISSUE_PARTS], uniqueItems: true)]
        array $fields = [],
        #[Schema(description: 'Headings of notes, as notesOutline has them: notes is then only the parts under these headings, each to the next heading of the same or a higher level. The empty heading is the text before the first heading. Needs no notes in fields.', items: ['type' => 'string', 'maxLength' => 1000, 'pattern' => Input::NO_NUL], maxItems: 50, uniqueItems: true)]
        array $notesSections = [],
        #[Schema(description: 'thread: true: also the replaced entries, the entries without text, and the text of each section version')]
        bool $history = false,
        #[Schema(description: 'thread: only the comments with one of these labels', items: ['type' => 'string', 'enum' => Input::COMMENT_LABELS], uniqueItems: true)]
        array $label = [],
        #[Schema(description: 'thread: only the entries of one of these kinds', items: ['type' => 'string', 'enum' => Input::ENTRY_KINDS], uniqueItems: true)]
        array $kind = [],
        #[Schema(description: 'thread: only the entries after the entry with this id', pattern: Input::ULID)]
        ?string $since = null,
        #[Schema(description: 'thread: only this number of the newest entries', minimum: 1, maximum: 200)]
        ?int $limit = null,
        #[Schema(description: 'thread: false: each entry without body, questions, note, and reviewNote, and with chars, the size of its text')]
        bool $bodies = true,
    ): CallToolResult {
        return $this->toolCall->run('get_issue', fn (): array => $this->issues->select(
            IssueKey::fromString($issue, 'issue'),
            $this->currentActor->get(),
            array_map(IssuePart::from(...), $fields),
            $notesSections,
            new IssueThreadFilter($history, array_map(CommentLabel::from(...), $label), array_map(IssueEntryKind::from(...), $kind), null === $since ? null : IssueEntryId::fromString($since, 'since'), $limit, $bodies),
        ));
    }
}
