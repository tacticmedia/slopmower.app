<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Issue;

use App\Domain\Actor\ActorKind;
use App\Domain\Error\InvalidInput;
use App\Domain\Issue\ApprovalMode;
use App\Domain\Issue\IssueCategory;
use App\Domain\Issue\IssuePartyKind;
use App\Domain\Issue\IssueRules;
use App\Domain\Issue\IssueState;
use App\Domain\Issue\IssueStatus;
use App\Domain\Issue\WaitingFor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The rules table of docs/specs/mcp.md "Issue tools" and the bullets under it. Each case names the field of the refusal,
 * or null when the write is allowed.
 */
final class IssueRulesTest extends KernelTestCase
{
    private const string REVISION = '01K7F3C5D6E7F8G9H0J1K2M3N4';

    #[TestDox('backlog, todo, in_progress, in_review, approved, and done need a problem')]
    #[DataProvider('statusesWithProblem')]
    public function testProblemIsNeededFromBacklogOn(IssueStatus $status): void
    {
        $before = self::complete(IssueStatus::Draft);

        self::assertSame('problem', self::refusal($before, self::complete($status, problem: ' '), ApprovalMode::Self, setsStatus: true));
        self::assertNull(self::refusal($before, self::complete($status), ApprovalMode::Self, setsStatus: true));
        self::assertNull(self::refusal(self::complete(IssueStatus::Todo), new IssueState(IssueStatus::Draft, waitingFor: WaitingFor::Requester), ApprovalMode::Self, setsStatus: true), 'draft needs none.');
    }

    /**
     * @return iterable<string, array{IssueStatus}>
     */
    public static function statusesWithProblem(): iterable
    {
        foreach ([IssueStatus::Backlog, IssueStatus::Todo, IssueStatus::InProgress, IssueStatus::InReview, IssueStatus::Approved, IssueStatus::Done] as $status) {
            yield $status->value => [$status];
        }
    }

    #[TestDox('in_progress, in_review, approved, and done need a plan that is approved as the approval mode says')]
    #[DataProvider('planApprovals')]
    public function testPlanIsNeededAndApprovedFromInProgressOn(ApprovalMode $mode, ?ActorKind $approvedBy, ?string $expectedField): void
    {
        $before = self::complete(IssueStatus::Todo, approvedBy: $approvedBy);

        foreach ([IssueStatus::InProgress, IssueStatus::InReview, IssueStatus::Approved, IssueStatus::Done] as $status) {
            // user refuses approved and done from an agent, and agent_review refuses them from todo, before the plan is read.
            $expected = in_array($status, [IssueStatus::Approved, IssueStatus::Done], true) && ApprovalMode::Self !== $mode ? 'status' : $expectedField;

            self::assertSame($expected, self::refusal($before, $before->withStatus($status), $mode, setsStatus: true, note: 'Reviewed.', reviewer: 'result-reviewer'), $status->value);
            self::assertSame('plan', self::refusal($before, self::complete($status, plan: null), $mode, ActorKind::User, setsStatus: true), "{$status->value} without a plan.");
        }
    }

    /**
     * @return iterable<string, array{ApprovalMode, ActorKind|null, string|null}>
     */
    public static function planApprovals(): iterable
    {
        yield 'user: no approval' => [ApprovalMode::User, null, 'plan'];
        yield 'user: approved by an agent' => [ApprovalMode::User, ActorKind::Agent, 'plan'];
        yield 'user: approved by a user' => [ApprovalMode::User, ActorKind::User, null];
        yield 'agent_review: no approval' => [ApprovalMode::AgentReview, null, 'plan'];
        yield 'agent_review: approved by an agent with a reviewer' => [ApprovalMode::AgentReview, ActorKind::Agent, null];
        yield 'agent_review: approved by a user' => [ApprovalMode::AgentReview, ActorKind::User, null];
        yield 'self: no approval' => [ApprovalMode::Self, null, 'plan'];
        yield 'self: approved by an agent' => [ApprovalMode::Self, ActorKind::Agent, null];
        yield 'self: approved by a user' => [ApprovalMode::Self, ActorKind::User, null];
    }

    #[TestDox('The approval of an agent of its own plan, without a reviewer, counts in self and not in agent_review')]
    public function testOwnApprovalCountsOnlyInSelf(): void
    {
        $before = new IssueState(IssueStatus::Todo, 'Problem.', 'Plan.', null, self::REVISION, ActorKind::Agent, null, self::REVISION, WaitingFor::defaultFor(IssueStatus::Todo));
        $inProgress = $before->withStatus(IssueStatus::InProgress);

        self::assertNull(self::refusal($before, $inProgress, ApprovalMode::Self, setsStatus: true));
        self::assertSame('plan', self::refusal($before, $inProgress, ApprovalMode::AgentReview, setsStatus: true));
    }

    #[TestDox('in_review, approved, and done need a result')]
    public function testResultIsNeededFromInReviewOn(): void
    {
        $before = self::complete(IssueStatus::InProgress);

        foreach ([IssueStatus::InReview, IssueStatus::Approved, IssueStatus::Done] as $status) {
            self::assertSame('result', self::refusal($before, self::complete($status, result: null), ApprovalMode::Self, setsStatus: true), $status->value);
            self::assertNull(self::refusal($before, self::complete($status), ApprovalMode::Self, setsStatus: true), $status->value);
        }

        self::assertNull(self::refusal(self::complete(IssueStatus::Todo), self::complete(IssueStatus::InProgress, result: null), ApprovalMode::Self, setsStatus: true), 'in_progress needs none.');
    }

    #[TestDox('done and wont_do from an agent: refused in user mode, with reviewer and note in agent_review, free in self')]
    #[DataProvider('ends')]
    public function testAnAgentEndsAnIssueAsTheModeSays(ApprovalMode $mode, ?string $note, ?string $reviewer, ?string $expectedField): void
    {
        $before = self::complete(IssueStatus::InReview, approvedBy: ActorKind::User);

        self::assertSame($expectedField, self::refusal($before, $before->withStatus(IssueStatus::Done), $mode, setsStatus: true, note: $note, reviewer: $reviewer));
    }

    /**
     * @return iterable<string, array{ApprovalMode, string|null, string|null, string|null}>
     */
    public static function ends(): iterable
    {
        yield 'user' => [ApprovalMode::User, 'Reviewed.', 'result-reviewer', 'status'];
        yield 'agent_review without a reviewer' => [ApprovalMode::AgentReview, 'Reviewed.', null, 'reviewer'];
        yield 'agent_review without a note' => [ApprovalMode::AgentReview, null, 'result-reviewer', 'note'];
        yield 'agent_review with both' => [ApprovalMode::AgentReview, 'Reviewed.', 'result-reviewer', null];
        yield 'self' => [ApprovalMode::Self, null, null, null];
    }

    #[TestDox('A refusal for a missing reviewer, a missing review note, or an unapproved plan names the approval of the issue')]
    #[DataProvider('approvalRefusals')]
    public function testRefusalNamesTheApprovalOfTheIssue(ApprovalMode $mode, IssueState $before, IssueState $after, ?string $note, ?string $reviewer, string $message): void
    {
        $this->expectException(InvalidInput::class);
        $this->expectExceptionMessageIsOrContains($message);

        IssueRules::check($before, $after, $mode, ActorKind::Agent, true, $note, $reviewer);
    }

    /**
     * @return iterable<string, array{ApprovalMode, IssueState, IssueState, string|null, string|null, string}>
     */
    public static function approvalRefusals(): iterable
    {
        $inReview = self::complete(IssueStatus::InReview, approvedBy: ActorKind::User);
        $unapproved = self::complete(IssueStatus::Todo, approvedBy: null);

        yield 'reviewer' => [ApprovalMode::AgentReview, $inReview, $inReview->withStatus(IssueStatus::Done), 'Reviewed.', null, 'done needs the name of the agent that reviewed it, because its approval is agent_review.'];
        yield 'note' => [ApprovalMode::AgentReview, $inReview, $inReview->withStatus(IssueStatus::Done), null, 'result-reviewer', 'done needs a note with the review, because its approval is agent_review.'];
        yield 'plan' => [ApprovalMode::User, $unapproved, $unapproved->withStatus(IssueStatus::InProgress), null, null, 'The plan needs the approval of the user before in_progress, because its approval is user.'];
        yield 'plan in self' => [ApprovalMode::Self, $unapproved, $unapproved->withStatus(IssueStatus::InProgress), null, null, 'Its approval is self: check the plan against problem and acceptanceCriteria, then call approve_plan without reviewer.'];
    }

    #[TestDox('wont_do needs a note from every actor')]
    public function testWontDoNeedsANote(): void
    {
        $before = new IssueState(IssueStatus::Draft);
        $wontDo = $before->withStatus(IssueStatus::WontDo);

        foreach ([ActorKind::Agent, ActorKind::User] as $actor) {
            self::assertSame('note', self::refusal($before, $wontDo, ApprovalMode::Self, $actor, setsStatus: true, note: ' '), $actor->value);
            self::assertNull(self::refusal($before, $wontDo, ApprovalMode::Self, $actor, setsStatus: true, note: 'A duplicate of SM-3.'), $actor->value);
        }
    }

    #[TestDox('In agent_review an agent sets approved and done only from in_review, and done from approved stays free')]
    public function testAgentReviewEndsFromInReview(): void
    {
        $review = ['setsStatus' => true, 'note' => 'Reviewed.', 'reviewer' => 'result-reviewer'];
        $inProgress = self::complete(IssueStatus::InProgress);
        $inReview = self::complete(IssueStatus::InReview);
        $approved = self::complete(IssueStatus::Approved);

        foreach ([IssueStatus::Approved, IssueStatus::Done] as $status) {
            self::assertSame('status', self::refusal($inProgress, $inProgress->withStatus($status), ApprovalMode::AgentReview, ...$review), $status->value);
            self::assertNull(self::refusal($inReview, $inReview->withStatus($status), ApprovalMode::AgentReview, ...$review), $status->value);
            self::assertNull(self::refusal($inProgress, $inProgress->withStatus($status), ApprovalMode::Self, ...$review), "{$status->value} in self");
        }

        self::assertNull(self::refusal($approved, $approved->withStatus(IssueStatus::Done), ApprovalMode::AgentReview, setsStatus: true));
        self::assertNull(self::refusal($inProgress, $inProgress->withStatus(IssueStatus::Approved), ApprovalMode::AgentReview, ActorKind::User, setsStatus: true), 'A user is free.');
    }

    #[TestDox('The reviewer of a plan approval or of an end is neither the session of the call nor the session that wrote the plan')]
    public function testTheBuilderIsNoReviewer(): void
    {
        $planned = self::complete(IssueStatus::Todo, approvedBy: null, planSession: 'billing-3f9a');
        $approval = static fn (string $reviewer): IssueState => new IssueState(IssueStatus::Todo, 'Problem.', 'Plan.', 'Result.', self::REVISION, ActorKind::Agent, $reviewer, self::REVISION, WaitingFor::defaultFor(IssueStatus::Todo), planSession: 'billing-3f9a');
        $inReview = self::complete(IssueStatus::InReview, planSession: 'billing-3f9a');
        $end = static fn (?string $reviewer, IssueStatus $status = IssueStatus::Approved): ?string => self::refusal($inReview, $inReview->withStatus($status), ApprovalMode::AgentReview, setsStatus: true, note: 'Reviewed.', reviewer: $reviewer, session: 'billing-77c0');

        self::assertSame('reviewer', self::refusal($planned, $approval('billing-77c0'), ApprovalMode::AgentReview, session: 'billing-77c0'), 'The session of the call.');
        self::assertSame('reviewer', self::refusal($planned, $approval(' billing-3f9a '), ApprovalMode::AgentReview, session: 'billing-77c0'), 'The session of the plan.');
        self::assertNull(self::refusal($planned, $approval('billing-77c0-r1a2b'), ApprovalMode::AgentReview, session: 'billing-77c0'));
        self::assertSame('reviewer', $end('billing-77c0'));
        self::assertSame('reviewer', $end('billing-3f9a'));
        self::assertSame('reviewer', $end('billing-3f9a', IssueStatus::WontDo));
        self::assertNull($end('billing-77c0-r1a2b'));
    }

    #[TestDox('wont_do of a bug from an agent needs a reviewer in every approval, wont_do of a change does not')]
    public function testWontDoOfABugNeedsAReviewer(): void
    {
        $bug = new IssueState(IssueStatus::Todo, 'Problem.', waitingFor: WaitingFor::Assignee, category: IssueCategory::Bug);
        $change = new IssueState(IssueStatus::Todo, 'Problem.', waitingFor: WaitingFor::Assignee);
        $wontDo = ['setsStatus' => true, 'note' => 'A duplicate of SM-3.'];

        self::assertSame('reviewer', self::refusal($bug, $bug->withStatus(IssueStatus::WontDo), ApprovalMode::Self, ...$wontDo));
        self::assertNull(self::refusal($bug, $bug->withStatus(IssueStatus::WontDo), ApprovalMode::Self, ...$wontDo, reviewer: 'billing-3f9a-r1a2b', session: 'billing-3f9a'));
        self::assertNull(self::refusal($change, $change->withStatus(IssueStatus::WontDo), ApprovalMode::Self, ...$wontDo));
        self::assertNull(self::refusal($bug, $bug->withStatus(IssueStatus::WontDo), ApprovalMode::Self, ActorKind::User, ...$wontDo), 'A user needs none.');
    }

    #[TestDox('The content rules bind a user, the approval rules do not')]
    public function testApprovalRulesBindAgentsOnly(): void
    {
        $unapproved = self::complete(IssueStatus::Todo, approvedBy: null);

        self::assertNull(self::refusal($unapproved, $unapproved->withStatus(IssueStatus::InProgress), ApprovalMode::User, ActorKind::User, setsStatus: true));
        self::assertNull(self::refusal($unapproved, $unapproved->withStatus(IssueStatus::Done), ApprovalMode::User, ActorKind::User, setsStatus: true));
        self::assertSame('result', self::refusal($unapproved, self::complete(IssueStatus::Done, result: null), ApprovalMode::User, ActorKind::User, setsStatus: true));
    }

    #[TestDox('An agent cannot set the status that the issue has')]
    public function testAnAgentCannotSetTheSameStatus(): void
    {
        $issue = self::complete(IssueStatus::InProgress);

        self::assertSame('status', self::refusal($issue, $issue, ApprovalMode::Self, setsStatus: true));
        self::assertNull(self::refusal($issue, $issue, ApprovalMode::User, ActorKind::User, setsStatus: true), 'A user sets it again.');
        self::assertNull(self::refusal(self::complete(IssueStatus::Todo), $issue, ApprovalMode::Self, setsStatus: true), 'An agent sets in_progress from todo.');
    }

    #[TestDox('waitingFor is null exactly in backlog, done, and wont_do')]
    public function testWaitingForIsSetExceptInBacklogDoneAndWontDo(): void
    {
        foreach (IssueStatus::cases() as $status) {
            $wrong = new IssueState($status, 'Problem.', 'Plan.', 'Result.', waitingFor: null === WaitingFor::defaultFor($status) ? WaitingFor::Requester : null);

            self::assertNull(self::refusal(self::complete(IssueStatus::Draft), self::complete($status), ApprovalMode::Self, ActorKind::User), $status->value);
            self::assertSame('waitingFor', self::refusal(self::complete(IssueStatus::Draft), $wrong, ApprovalMode::Self, ActorKind::User), $status->value);
        }
    }

    #[TestDox('An agent hands an issue over in its status, also from a user to the agent, and is refused for the party that it has')]
    public function testAnAgentHandsAnIssueOver(): void
    {
        $toAgent = self::complete(IssueStatus::Todo);
        $toUser = $toAgent->withStatus(IssueStatus::Todo, WaitingFor::Requester);

        self::assertNull(self::refusal($toAgent, $toUser, ApprovalMode::User, setsStatus: true), 'To the requester.');
        self::assertNull(self::refusal($toUser, $toAgent, ApprovalMode::User, setsStatus: true), 'From the requester to the assignee.');
        self::assertSame('status', self::refusal($toUser, $toUser->withStatus(IssueStatus::Todo, WaitingFor::Requester), ApprovalMode::User, setsStatus: true));
        self::assertNotContains(IssueStatus::Todo, IssueRules::allowedStatuses($toAgent, ApprovalMode::User, ActorKind::Agent), 'allowedStatuses lists no hand-over.');
    }

    #[TestDox('The requester of an issue with the approval user is a user')]
    public function testTheRequesterIsAUserWithTheApprovalUser(): void
    {
        $byAgent = new IssueState(IssueStatus::Draft, waitingFor: WaitingFor::Requester, requester: IssuePartyKind::Agent);

        self::assertSame('requester', self::refusal(null, $byAgent, ApprovalMode::User, ActorKind::User));
        self::assertNull(self::refusal(null, $byAgent, ApprovalMode::Self));
    }

    #[TestDox('approved from an agent follows the approval mode, and done from approved is free in every mode')]
    public function testAnAgentSetsApprovedAndThenDone(): void
    {
        $inReview = self::complete(IssueStatus::InReview, approvedBy: ActorKind::User);
        $approved = self::complete(IssueStatus::Approved, approvedBy: ActorKind::User);

        self::assertSame('status', self::refusal($inReview, $approved, ApprovalMode::User, setsStatus: true, note: 'Reviewed.', reviewer: 'result-reviewer'));
        self::assertSame('status', self::refusal($inReview, $inReview->withStatus(IssueStatus::Done), ApprovalMode::User, setsStatus: true));
        self::assertSame('reviewer', self::refusal($inReview, $approved, ApprovalMode::AgentReview, setsStatus: true, note: 'Reviewed.'));
        self::assertSame('note', self::refusal($inReview, $approved, ApprovalMode::AgentReview, setsStatus: true, reviewer: 'result-reviewer'));
        self::assertNull(self::refusal($inReview, $approved, ApprovalMode::AgentReview, setsStatus: true, note: 'Reviewed.', reviewer: 'result-reviewer'));

        foreach ([ApprovalMode::User, ApprovalMode::AgentReview, ApprovalMode::Self] as $mode) {
            self::assertNull(self::refusal($approved, $approved->withStatus(IssueStatus::Done), $mode, setsStatus: true), $mode->value);
        }
    }

    #[TestDox('An agent changes no field and no status of an issue in done or wont_do')]
    public function testAnAgentCannotChangeAnEndedIssue(): void
    {
        foreach ([IssueStatus::Done, IssueStatus::WontDo] as $ended) {
            $issue = self::complete($ended);

            self::assertSame('issue', self::refusal($issue, self::complete($ended, result: 'Another result.'), ApprovalMode::Self), "A field of {$ended->value}.");
            self::assertNull(self::refusal($issue, self::complete($ended, result: 'Another result.'), ApprovalMode::User, ActorKind::User), 'A user changes it.');
            self::assertSame('issue', self::refusal($issue, $issue->withStatus(IssueStatus::Todo), ApprovalMode::Self, setsStatus: true), "The status of {$ended->value}.");
            self::assertNull(self::refusal($issue, $issue->withStatus(IssueStatus::Todo), ApprovalMode::Self, ActorKind::User, setsStatus: true), 'A user reopens it.');
        }
    }

    #[TestDox('An agent cannot change the plan in in_progress, in_review, or approved')]
    public function testAnAgentCannotChangeThePlanOfWorkInProgress(): void
    {
        foreach ([IssueStatus::InProgress, IssueStatus::InReview, IssueStatus::Approved] as $status) {
            $issue = self::complete($status);

            self::assertSame('plan', self::refusal($issue, self::complete($status, plan: 'Another plan.', approvedBy: null), ApprovalMode::Self), $status->value);
            self::assertNull(self::refusal($issue, self::complete($status, plan: 'Another plan.', approvedBy: null), ApprovalMode::User, ActorKind::User), "A user changes it in {$status->value}.");
            self::assertNull(self::refusal($issue, self::complete($status, result: 'A deviation: no new class.'), ApprovalMode::Self), "The result in {$status->value}.");
        }

        $todo = self::complete(IssueStatus::Todo);
        self::assertNull(self::refusal($todo, self::complete(IssueStatus::Todo, plan: 'Another plan.', approvedBy: null), ApprovalMode::AgentReview), 'The plan in todo.');
    }

    #[TestDox('An approval of an agent is refused in user mode, for an empty plan, and for a plan revision that is not the newest')]
    public function testApprovalOfAnAgent(): void
    {
        $unapproved = self::complete(IssueStatus::Todo, approvedBy: null);
        $approved = self::complete(IssueStatus::Todo);
        $withoutPlan = new IssueState(IssueStatus::Draft);
        $stale = new IssueState(IssueStatus::Todo, 'Problem.', 'Plan.', null, self::REVISION, ActorKind::Agent, 'plan-reviewer', '01K7F3B4C5D6E7F8G9H0J1K2M3');

        self::assertSame('issue', self::refusal($unapproved, $approved, ApprovalMode::User));
        self::assertSame('plan', self::refusal($withoutPlan, new IssueState(IssueStatus::Draft, approvedBy: ActorKind::Agent, reviewer: 'plan-reviewer', approvedRevision: self::REVISION), ApprovalMode::AgentReview));
        self::assertSame('planRevision', self::refusal($unapproved, $stale, ApprovalMode::AgentReview));
        self::assertNull(self::refusal($unapproved, $approved, ApprovalMode::AgentReview));
    }

    #[TestDox('A new issue is draft, backlog, or todo')]
    public function testNewIssueStatuses(): void
    {
        foreach (IssueStatus::cases() as $status) {
            $expected = in_array($status, [IssueStatus::Draft, IssueStatus::Backlog, IssueStatus::Todo], true) ? null : 'status';

            self::assertSame($expected, self::refusal(null, self::complete($status), ApprovalMode::Self), $status->value);
        }
    }

    #[TestDox('allowedStatuses holds the statuses that a status change can give, with a note and a reviewer')]
    public function testAllowedStatuses(): void
    {
        $planned = self::complete(IssueStatus::Todo, result: null);

        self::assertSame(
            [IssueStatus::Draft, IssueStatus::Backlog, IssueStatus::InProgress, IssueStatus::WontDo],
            IssueRules::allowedStatuses($planned, ApprovalMode::AgentReview, ActorKind::Agent),
        );
        self::assertSame([], IssueRules::allowedStatuses(self::complete(IssueStatus::Done), ApprovalMode::Self, ActorKind::Agent));
    }

    /**
     * An issue with every section, a plan that an agent approved with a reviewer, and the default party of its status.
     */
    private static function complete(IssueStatus $status, ?string $problem = 'Problem.', ?string $plan = 'Plan.', ?string $result = 'Result.', ?ActorKind $approvedBy = ActorKind::Agent, ?string $planSession = null): IssueState
    {
        return new IssueState($status, $problem, $plan, $result, self::REVISION, $approvedBy, null === $approvedBy ? null : 'plan-reviewer', null === $approvedBy ? null : self::REVISION, WaitingFor::defaultFor($status), planSession: $planSession);
    }

    /**
     * @return string|null The field of the refusal
     */
    private static function refusal(?IssueState $before, IssueState $after, ApprovalMode $mode, ActorKind $actor = ActorKind::Agent, bool $setsStatus = false, ?string $note = null, ?string $reviewer = null, ?string $session = null): ?string
    {
        try {
            IssueRules::check($before, $after, $mode, $actor, $setsStatus, $note, $reviewer, $session);
        } catch (InvalidInput $refusal) {
            return $refusal->details()['violations'][0]['field'];
        }

        return null;
    }
}
