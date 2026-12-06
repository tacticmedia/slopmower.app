<?php

declare(strict_types=1);

namespace App\Application\Query;

use App\Domain\Identity\IssueEntryId;
use App\Domain\Issue\ApprovalMode;
use App\Domain\Issue\IssueClaim;
use App\Domain\Issue\IssueKey;
use App\Domain\Issue\IssueStatus;
use App\Domain\Issue\WaitingFor;

/**
 * issue.schema.json#/$defs/IssueWriteResult.
 */
final readonly class IssueWriteResult
{
    /**
     * @param string|null       $planRevision    The ID of the newest section_changed entry of the plan
     * @param list<IssueStatus> $allowedStatuses
     * @param IssueEntryId|null $entryId         The new comment of I3 and comment_on_issue
     */
    public function __construct(
        public IssueKey $key,
        public IssueStatus $status,
        public ?WaitingFor $waitingFor,
        public ?ApprovalMode $approval,
        public ?IssueClaim $claim,
        public ?string $planRevision,
        public bool $planApproved,
        public array $allowedStatuses,
        public \DateTimeImmutable $updatedAt,
        public ?IssueEntryId $entryId,
    ) {
    }
}
