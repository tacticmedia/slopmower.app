<?php

declare(strict_types=1);

namespace App\Domain\Issue;

use App\Domain\Actor\ActorKind;
use App\Domain\Error\InvalidInput;

/**
 * What an agent states at a move: the author time of the first commit at in_review and done (D167), and the number
 * of questions to the user that its texts still hold at done (D168). The server cannot check either.
 */
final readonly class StatusStatement
{
    public function __construct(
        /** An ISO 8601 time with its offset, or `none` */
        public ?string $firstCommitAuthoredAt = null,
        public ?int $openQuestionsForUser = null,
    ) {
    }

    /**
     * @throws InvalidInput
     */
    public function check(IssueStatus $from, IssueStatus $to, ActorKind $actor): void
    {
        if (ActorKind::Agent !== $actor || $from === $to) {
            return;
        }

        if (null === $this->firstCommitAuthoredAt && \in_array($to, [IssueStatus::InReview, IssueStatus::Done], true)) {
            throw InvalidInput::field('firstCommitAuthoredAt', "{$to->value} needs the author time of the first commit of the issue, as `git log --format=%aI` prints it, or none.");
        }

        if (IssueStatus::Done === $to && null === $this->openQuestionsForUser) {
            throw InvalidInput::field('openQuestionsForUser', 'done needs the number of questions to the user that your texts of the issue still hold: result, notes, and comments.');
        }

        if (IssueStatus::Done === $to && $this->openQuestionsForUser > 0) {
            throw InvalidInput::field('openQuestionsForUser', 'Ask each question to the user as a question comment, and set done after the answers.');
        }
    }

    /**
     * Null for `none` and without a statement.
     *
     * @throws InvalidInput
     */
    public function firstCommitAuthoredAt(): ?\DateTimeImmutable
    {
        if (null === $this->firstCommitAuthoredAt || 'none' === $this->firstCommitAuthoredAt) {
            return null;
        }

        $authoredAt = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP', $this->firstCommitAuthoredAt);

        if (false === $authoredAt || false !== \DateTimeImmutable::getLastErrors()) {
            throw InvalidInput::field('firstCommitAuthoredAt', 'Must be an ISO 8601 time with its offset, for example 2026-10-02T09:12:40+10:30, or none.');
        }

        return $authoredAt->setTimezone(new \DateTimeZone('UTC'));
    }
}
