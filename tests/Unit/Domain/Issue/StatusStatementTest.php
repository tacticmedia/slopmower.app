<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Issue;

use App\Domain\Actor\ActorKind;
use App\Domain\Error\InvalidInput;
use App\Domain\Issue\IssueStatus;
use App\Domain\Issue\StatusStatement;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class StatusStatementTest extends KernelTestCase
{
    #[TestDox('An agent move refuses a missing statement on its field, and a user move and a hand-over need none')]
    #[DataProvider('moves')]
    public function testCheck(IssueStatus $from, IssueStatus $to, ActorKind $actor, StatusStatement $statement, ?string $expectedField): void
    {
        try {
            $statement->check($from, $to, $actor);
            $field = null;
        } catch (InvalidInput $refusal) {
            $field = $refusal->details()['violations'][0]['field'];
        }

        self::assertSame($expectedField, $field);
    }

    /**
     * @return iterable<string, array{IssueStatus, IssueStatus, ActorKind, StatusStatement, string|null}>
     */
    public static function moves(): iterable
    {
        $agent = ActorKind::Agent;
        $complete = new StatusStatement('none', 0);

        yield 'in_review without a first commit' => [IssueStatus::InProgress, IssueStatus::InReview, $agent, new StatusStatement(), 'firstCommitAuthoredAt'];
        yield 'in_review with none' => [IssueStatus::InProgress, IssueStatus::InReview, $agent, new StatusStatement('none'), null];
        yield 'done without a first commit' => [IssueStatus::Approved, IssueStatus::Done, $agent, new StatusStatement(openQuestionsForUser: 0), 'firstCommitAuthoredAt'];
        yield 'done without open questions' => [IssueStatus::Approved, IssueStatus::Done, $agent, new StatusStatement('none'), 'openQuestionsForUser'];
        yield 'done with an open question' => [IssueStatus::Approved, IssueStatus::Done, $agent, new StatusStatement('none', 1), 'openQuestionsForUser'];
        yield 'done with both' => [IssueStatus::Approved, IssueStatus::Done, $agent, $complete, null];
        yield 'in_progress' => [IssueStatus::Todo, IssueStatus::InProgress, $agent, new StatusStatement(), null];
        yield 'a hand-over in in_review' => [IssueStatus::InReview, IssueStatus::InReview, $agent, new StatusStatement(), null];
        yield 'done of a user' => [IssueStatus::InReview, IssueStatus::Done, ActorKind::User, new StatusStatement(), null];
    }

    #[TestDox('firstCommitAuthoredAt reads an ISO 8601 time with its offset as UTC, none as null, and refuses another form')]
    public function testFirstCommitAuthoredAt(): void
    {
        $refused = array_map(static function (string $time): ?string {
            try {
                new StatusStatement($time)->firstCommitAuthoredAt();
            } catch (InvalidInput $refusal) {
                return $refusal->details()['violations'][0]['field'];
            }

            return null;
        }, ['yesterday', '2026-02-30T10:00:00Z', '2026-11-25 08:00:00', '2026-11-25T08:00:00']);

        self::assertSame('2026-11-25T08:59:59+00:00', new StatusStatement('2026-11-25T19:29:59+10:30')->firstCommitAuthoredAt()?->format(\DATE_ATOM));
        self::assertNull(new StatusStatement('none')->firstCommitAuthoredAt());
        self::assertSame(array_fill(0, 4, 'firstCommitAuthoredAt'), $refused);
    }
}
