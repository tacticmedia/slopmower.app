<?php

declare(strict_types=1);

namespace App\Mcp\Result;

use App\Application\Query\IssueSummaryView;
use App\Application\Query\IssueUpdatesPage;
use App\Domain\Issue\IssueKey;

/**
 * `issue.schema.json#/$defs/GetIssueUpdatesResult`: each issue summary once (D161).
 */
final readonly class GetIssueUpdatesResult
{
    /**
     * @param list<IssueSummaryView>                                    $issues
     * @param list<array{issue: IssueKey, entry: array<string, mixed>}> $entries
     */
    public function __construct(
        public int $cursor,
        public bool $hasMore,
        public array $issues,
        public array $entries,
    ) {
    }

    public static function of(IssueUpdatesPage $page): self
    {
        $entries = array_map(static fn (array $entry): array => ['issue' => $entry['issue']->key, 'entry' => $entry['entry']], $page->entries);

        // A page has issues without a cursor, and entries with one.
        return new self($page->cursor, $page->hasMore, ListCommentsResult::once([...$page->issues, ...array_column($page->entries, 'issue')]), $entries);
    }
}
