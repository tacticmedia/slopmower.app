<?php

declare(strict_types=1);

namespace App\Application\Query;

use App\Domain\Identity\IssueEntryId;
use App\Domain\Issue\CommentLabel;
use App\Domain\Issue\IssueEntryKind;

/**
 * Which entries of the thread of an issue I2 and get_issue return.
 */
final readonly class IssueThreadFilter
{
    /**
     * @param bool                 $history True: also the replaced entries, the entries without text, and the text of each section version (D123)
     * @param list<CommentLabel>   $labels  Not empty: only the comments with one of these labels
     * @param list<IssueEntryKind> $kinds   Not empty: only the entries of one of these kinds
     * @param IssueEntryId|null    $since   Only the entries after this one
     * @param int|null             $limit   Only the newest entries
     * @param bool                 $bodies  False: each entry without its text, with the size of that text
     */
    public function __construct(
        public bool $history = false,
        public array $labels = [],
        public array $kinds = [],
        public ?IssueEntryId $since = null,
        public ?int $limit = null,
        public bool $bodies = true,
    ) {
    }
}
