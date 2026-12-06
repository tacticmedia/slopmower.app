<?php

declare(strict_types=1);

namespace App\Mcp\Result;

use App\Application\Query\IssueCommentPage;
use App\Application\Query\IssueSummaryView;

/**
 * `lists.schema.json#/$defs/ListCommentsResult`: each issue summary once (D161).
 */
final readonly class ListCommentsResult
{
    /**
     * @param list<array<string, mixed>> $items  Each a KeyedIssueComment of issue.schema.json
     * @param list<IssueSummaryView>     $issues
     */
    public function __construct(
        public array $items,
        public array $issues,
        public ?string $nextCursor,
    ) {
    }

    /**
     * @param bool $issueNamed The caller named the issue of the comments
     */
    public static function of(IssueCommentPage $page, bool $issueNamed): self
    {
        $items = [];
        $summaries = [];

        foreach ($page->items as $item) {
            $summary = $item['issue'];
            \assert($summary instanceof IssueSummaryView);
            $items[] = [...$item, 'issue' => $summary->key];
            $summaries[] = $summary;
        }

        return new self($items, $issueNamed ? [] : self::once($summaries), $page->nextCursor);
    }

    /**
     * @param list<IssueSummaryView> $summaries
     *
     * @return list<IssueSummaryView> Each issue once, at its first summary
     */
    public static function once(array $summaries): array
    {
        $byKey = [];

        foreach ($summaries as $summary) {
            $byKey[(string) $summary->key] ??= $summary;
        }

        return array_values($byKey);
    }
}
