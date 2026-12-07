<?php

declare(strict_types=1);

namespace App\Domain\Issue;

/**
 * Who approves a plan and ends an issue of a project (D117). ByIssue: the approval of each issue, one of the other cases
 * (D129).
 */
enum ApprovalMode: string
{
    case User = 'user';
    case AgentReview = 'agent_review';
    case Self = 'self';
    case ByIssue = 'by_issue';

    /**
     * The order self, agent_review, user (D165). by_issue has no place in it.
     */
    public function isLowerThan(self $approval): bool
    {
        return $this->rank() < $approval->rank();
    }

    private function rank(): int
    {
        return match ($this) {
            self::Self => 0,
            self::AgentReview => 1,
            self::User => 2,
            self::ByIssue => throw new \LogicException('by_issue has no place in the order of approvals.'),
        };
    }
}
