<?php

declare(strict_types=1);

namespace App\Application\Query;

use App\Domain\Issue\ApprovalMode;
use App\Domain\Issue\IssueCategory;
use App\Domain\Issue\IssueClaim;
use App\Domain\Issue\IssueKey;
use App\Domain\Issue\IssueParty;
use App\Domain\Issue\IssueStatus;
use App\Domain\Issue\WaitingFor;
use App\Entity\Issue;

/**
 * issue.schema.json#/$defs/IssueSummary.
 */
final readonly class IssueSummaryView
{
    public function __construct(
        public IssueKey $key,
        public string $title,
        public IssueCategory $category,
        public IssueStatus $status,
        public ?ApprovalMode $approval,
        public ?IssueClaim $claim,
        public IssueParty $requester,
        public IssueParty $assignee,
        public ?WaitingFor $waitingFor,
        public \DateTimeImmutable $updatedAt,
        public ?\DateTimeImmutable $lastActivityAt,
        /** True or null, so a tool result leaves out the usual case (D167). */
        public ?bool $commitsBeforeApproval,
        /** @var non-empty-list<IssueKey>|null The open issues that block it, null for none (D172) */
        public ?array $blockedBy,
    ) {
    }

    /**
     * @param array<string, non-empty-list<IssueKey>> $openBlockers {@see IssueQuery::openBlockers()}
     */
    public static function of(Issue $issue, \DateTimeImmutable $now, array $openBlockers): self
    {
        return new self($issue->getKey(), $issue->getTitle(), $issue->getCategory(), $issue->getStatus(), $issue->getShownApproval(), IssueClaim::held($issue->getClaim(), $now), $issue->getRequester(), $issue->getAssignee(), $issue->getWaitingFor(), $issue->getUpdatedAt(), $issue->getLastActivityAt(), $issue->hasCommitsBeforeApproval() ? true : null, $openBlockers[$issue->getId()->toString()] ?? null);
    }
}
