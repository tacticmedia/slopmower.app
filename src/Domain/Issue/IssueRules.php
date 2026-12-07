<?php

declare(strict_types=1);

namespace App\Domain\Issue;

use App\Domain\Actor\ActorKind;
use App\Domain\Error\InvalidInput;

/**
 * The rules table of docs/specs/mcp.md "Issue tools" (D117). The content rules hold for every actor, the approval rules
 * bind agents.
 */
final class IssueRules
{
    private const array NEW_ISSUE_STATUSES = [IssueStatus::Draft, IssueStatus::Backlog, IssueStatus::Todo];
    private const array NEED_PROBLEM = [IssueStatus::Backlog, IssueStatus::Todo, IssueStatus::InProgress, IssueStatus::InReview, IssueStatus::Approved, IssueStatus::Done];
    private const array NEED_PLAN = [IssueStatus::InProgress, IssueStatus::InReview, IssueStatus::Approved, IssueStatus::Done];
    private const array NEED_RESULT = [IssueStatus::InReview, IssueStatus::Approved, IssueStatus::Done];
    private const array PLAN_IS_FIXED = [IssueStatus::InProgress, IssueStatus::InReview, IssueStatus::Approved];
    /** A move of an agent to one of these follows the approval mode, except done from approved. */
    private const array NEED_APPROVAL = [IssueStatus::Approved, IssueStatus::Done, IssueStatus::WontDo];
    private const string ASK_THE_USER = 'Hand the issue to the requester: set todo with waitingFor requester, and name in a comment what the user must decide.';
    private const string NOT_A_REVIEWER = 'The reviewer is another agent session: not the session of this call, which holds the claim, and not the session that wrote the plan. A reviewer subagent sends its own session name.';

    /**
     * Checks the state that a write gives.
     *
     * @param IssueState|null $before     Null for a new issue
     * @param bool            $setsStatus The write is a status change or a hand-over, with $note and $reviewer
     * @param string|null     $session    The agent session of the write, which holds the claim
     *
     * @throws InvalidInput On the field that breaks the first rule
     */
    public static function check(?IssueState $before, IssueState $after, ApprovalMode $mode, ActorKind $actor, bool $setsStatus = false, ?string $note = null, ?string $reviewer = null, ?string $session = null): void
    {
        $violation = self::violation($before, $after, $mode, $actor, $setsStatus, $note, $reviewer, $session);

        if (null !== $violation) {
            throw InvalidInput::field(...$violation);
        }
    }

    /**
     * What an agent states about a new issue of a `by_issue` project, in place of an approval (D158).
     *
     * @return array{Material, string} The statement and its reason
     *
     * @throws InvalidInput
     */
    public static function materialStatement(?ApprovalMode $approval, ?Material $material, ?string $reason): array
    {
        if (null !== $approval) {
            throw InvalidInput::field('approval', 'An agent sends only user. Send material and materialReason, and the project sets the approval.');
        }

        if (null === $material) {
            throw InvalidInput::field('material', 'Say whether the issue is material by approvalGuidelines of the project: yes, no, or unsure, with materialReason. The project sets the approval.');
        }

        if (null === $reason || '' === trim($reason)) {
            throw InvalidInput::field('materialReason', 'Say why, with the guideline of the project that says it.');
        }

        return [$material, trim($reason)];
    }

    /**
     * The statuses that a status change of $actor can give, with a note and a reviewer. A hand-over in the status that
     * the issue has is no status change.
     *
     * @return list<IssueStatus>
     */
    public static function allowedStatuses(IssueState $issue, ApprovalMode $mode, ActorKind $actor): array
    {
        return array_values(array_filter(
            IssueStatus::cases(),
            static fn (IssueStatus $to): bool => null === self::violation($issue, $issue->withStatus($to), $mode, $actor, true, 'note', 'reviewer', null),
        ));
    }

    /**
     * @return array{string, string}|null The field and the reason
     */
    private static function violation(?IssueState $before, IssueState $after, ApprovalMode $mode, ActorKind $actor, bool $setsStatus, ?string $note, ?string $reviewer, ?string $session): ?array
    {
        $isAgent = ActorKind::Agent === $actor;

        return self::writeViolation($before, $after, $isAgent, $setsStatus)
            ?? self::approvalViolation($before, $after, $mode, $isAgent, $session)
            ?? ($setsStatus ? self::endViolation($before?->status, $after, $mode, $isAgent, $note, $reviewer, $session) : null)
            ?? self::contentViolation($after, $mode, $isAgent);
    }

    /**
     * @return array{string, string}|null
     */
    private static function writeViolation(?IssueState $before, IssueState $after, bool $isAgent, bool $setsStatus): ?array
    {
        if (null === $before) {
            return in_array($after->status, self::NEW_ISSUE_STATUSES, true) ? null : ['status', 'A new issue is draft, backlog, or todo.'];
        }

        return match (true) {
            !$isAgent => null,
            $before->status->isEnded() => ['issue', "The issue is {$before->status->value}. An agent cannot change an ended issue. Comment on it, or link a new issue to it."],
            $setsStatus && $after->status === $before->status && $after->waitingFor === $before->waitingFor => ['status', null === $after->waitingFor
                ? "The issue is {$after->status->value} already."
                : "The issue is {$after->status->value} and waits for its {$after->waitingFor->value} already."],
            $after->plan !== $before->plan && in_array($before->status, self::PLAN_IS_FIXED, true) => ['plan', "An agent cannot change the plan of an issue in {$before->status->value}. Write the deviation into result."],
            $after->acceptanceCriteria !== $before->acceptanceCriteria && in_array($before->status, self::PLAN_IS_FIXED, true) => ['acceptanceCriteria', "An agent cannot change the acceptance criteria of an issue in {$before->status->value}. Write the deviation into result."],
            default => null,
        };
    }

    /**
     * A plan approval that the write adds.
     *
     * @return array{string, string}|null
     */
    private static function approvalViolation(?IssueState $before, IssueState $after, ApprovalMode $mode, bool $isAgent, ?string $session): ?array
    {
        $isNew = null !== $after->approvedBy
            && [$after->approvedBy, $after->reviewer, $after->approvedRevision] !== [$before?->approvedBy, $before?->reviewer, $before?->approvedRevision];

        return match (true) {
            !$isNew => null,
            $isAgent && ApprovalMode::User === $mode => ['issue', 'Only the user approves a plan of this project, because its approval mode is user. '.self::ASK_THE_USER],
            $isAgent && null !== $after->reviewer && self::isBuilder($after->reviewer, $session, $after->planSession) => ['reviewer', self::NOT_A_REVIEWER],
            self::isEmpty($after->plan) => ['plan', 'The issue has no plan.'],
            $after->approvedRevision !== $after->planRevision => ['planRevision', 'The plan changed after this revision. Read the plan again, and approve its newest revision.'],
            default => null,
        };
    }

    /**
     * A status change to approved, done, or wont_do.
     *
     * @return array{string, string}|null
     */
    private static function endViolation(?IssueStatus $from, IssueState $after, ApprovalMode $mode, bool $isAgent, ?string $note, ?string $reviewer, ?string $session): ?array
    {
        $to = $after->status;
        $isEnd = $isAgent && $to !== $from && in_array($to, self::NEED_APPROVAL, true);
        $needsApproval = $isEnd && !(IssueStatus::Done === $to && IssueStatus::Approved === $from);
        $needsReview = $needsApproval && ApprovalMode::AgentReview === $mode;
        $dismissesBug = $needsApproval && IssueStatus::WontDo === $to && IssueCategory::Bug === $after->category;

        return match (true) {
            $needsApproval && ApprovalMode::User === $mode => ['status', IssueStatus::Done === $to
                ? 'Only the user accepts the work in this project, because its approval mode is user. Set in_review. After the user sets approved, merge the work and set done.'
                : "Only the user sets {$to->value} in this project, because its approval mode is user."],
            $needsReview && IssueStatus::WontDo !== $to && IssueStatus::InReview !== $from => ['status', "An agent sets {$to->value} on an issue with the approval agent_review only from in_review. Set in_review, then let another agent review the work."],
            $needsReview && self::isEmpty($reviewer) => ['reviewer', "{$to->value} needs the name of the agent that reviewed it, because its approval is agent_review."],
            $dismissesBug && self::isEmpty($reviewer) => ['reviewer', 'wont_do of a bug needs the name of the agent that reviewed it, in every approval.'],
            $isEnd && null !== $reviewer && self::isBuilder($reviewer, $session, $after->planSession) => ['reviewer', self::NOT_A_REVIEWER],
            $needsReview && self::isEmpty($note) => ['note', "{$to->value} needs a note with the review, because its approval is agent_review."],
            IssueStatus::WontDo === $to && self::isEmpty($note) => ['note', 'wont_do needs a note that says why.'],
            default => null,
        };
    }

    /**
     * @return array{string, string}|null
     */
    private static function contentViolation(IssueState $issue, ApprovalMode $mode, bool $isAgent): ?array
    {
        $status = $issue->status;
        $needsPlan = in_array($status, self::NEED_PLAN, true);

        return match (true) {
            in_array($status, self::NEED_PROBLEM, true) && self::isEmpty($issue->problem) => ['problem', "An issue in {$status->value} needs a problem."],
            $needsPlan && self::isEmpty($issue->plan) => ['plan', "An issue in {$status->value} needs a plan."],
            $needsPlan && $isAgent && !self::isPlanApproved($issue, $mode) => ['plan', match ($mode) {
                ApprovalMode::User => "The plan needs the approval of the user before {$status->value}, because its approval is user. ".self::ASK_THE_USER,
                ApprovalMode::Self => "The plan needs an approval before {$status->value}, because each plan has one on record. Its approval is self: check the plan against problem and acceptanceCriteria, then call approve_plan without reviewer.",
                default => "The plan needs an approval before {$status->value}. Let another agent review it, then call approve_plan.",
            }],
            in_array($status, self::NEED_RESULT, true) && self::isEmpty($issue->result) => ['result', "An issue in {$status->value} needs a result."],
            null === WaitingFor::defaultFor($status) && null !== $issue->waitingFor => ['waitingFor', "An issue in {$status->value} waits for nobody. Send no waitingFor."],
            null !== WaitingFor::defaultFor($status) && null === $issue->waitingFor => ['waitingFor', "An issue in {$status->value} waits for its requester or its assignee."],
            ApprovalMode::User === $mode && IssuePartyKind::User !== $issue->requester => ['requester', 'The requester of an issue with the approval user is a user, because only a user approves its plan and accepts its work.'],
            default => null,
        };
    }

    private static function isPlanApproved(IssueState $issue, ApprovalMode $mode): bool
    {
        $byUser = ActorKind::User === $issue->approvedBy;

        return match ($mode) {
            ApprovalMode::Self => null !== $issue->approvedBy,
            ApprovalMode::User => $byUser,
            ApprovalMode::AgentReview => $byUser || (ActorKind::Agent === $issue->approvedBy && null !== $issue->reviewer),
            ApprovalMode::ByIssue => throw new \LogicException('The approval of the issue binds it, never by_issue.'),
        };
    }

    /**
     * D166: the session of the write holds the claim, so a reviewer is neither it nor the session of the plan author.
     */
    private static function isBuilder(string $reviewer, ?string $session, ?string $planSession): bool
    {
        return in_array(trim($reviewer), [$session, $planSession], true);
    }

    private static function isEmpty(?string $text): bool
    {
        return null === $text || '' === trim($text);
    }
}
