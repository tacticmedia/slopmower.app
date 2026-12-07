<?php

declare(strict_types=1);

namespace App\Application;

use App\Application\Event\IssueChanged;
use App\Application\Query\IssueQuery;
use App\Application\Query\NotesOutline;
use App\Domain\Actor\Actor;
use App\Domain\Actor\ActorKind;
use App\Domain\Error\Forbidden;
use App\Domain\Error\InvalidInput;
use App\Domain\Error\NotFound;
use App\Domain\Identity\IssueEntryId;
use App\Domain\Identity\IssueId;
use App\Domain\Identity\ProjectId;
use App\Domain\Issue\ApprovalMode;
use App\Domain\Issue\CommentLabel;
use App\Domain\Issue\IssueCategory;
use App\Domain\Issue\IssueClaim;
use App\Domain\Issue\IssueEntryKind;
use App\Domain\Issue\IssueField;
use App\Domain\Issue\IssueKey;
use App\Domain\Issue\IssueLinkKind;
use App\Domain\Issue\IssueParty;
use App\Domain\Issue\IssuePartyKind;
use App\Domain\Issue\IssuePriority;
use App\Domain\Issue\IssueRules;
use App\Domain\Issue\IssueSection;
use App\Domain\Issue\IssueState;
use App\Domain\Issue\IssueStatus;
use App\Domain\Issue\Material;
use App\Domain\Issue\WaitingFor;
use App\Domain\Request\CommentQuestion;
use App\Domain\Request\RequestDecider;
use App\Entity\Issue;
use App\Entity\IssueEntry;
use App\Entity\IssueLink;
use App\Entity\Project;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * The writes of the issue tracker (D116, D117): docs/specs/mcp.md sections 4.22 to 4.27, and I3, I4, and I6 to I8 of
 * docs/specs/rest-api-issues.md. Each write runs in one transaction under the row lock of its issue, appends its entry,
 * and passes {@see IssueRules} before it commits. A write that appends an entry locks the project row first, because the
 * entry takes the next number of the project (D128). A write of an agent checks and takes the claim of
 * {@see IssueClaim} before the rules, and a write after which the issue waits for no agent ends the claim (D130). A
 * creation and a move lock the project row, so the ranks of a project change in one write at a time (D137).
 */
final class IssueCommands
{
    private const int REVIEW_NOTE_MIN_CHARACTERS = 20;
    private const int AGENT_SECTION_MAX_CHARACTERS = 1500;
    private const int NOTES_MAX_CHARACTERS = 65536;
    private const array AGENT_LIMITED_SECTIONS = [IssueSection::Problem, IssueSection::AcceptanceCriteria, IssueSection::Plan, IssueSection::Result];
    private const array HAND_OVER_ON_USER_APPROVAL = [IssueStatus::Draft, IssueStatus::Todo, IssueStatus::InProgress];
    private const string YOLO_MODE_OFF = 'YOLO mode must be enabled by the user. Please ask the user to go to Project Settings and tick the YOLO mode checkbox';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly IssueQuery $issues,
        private readonly ClockInterface $clock,
        private readonly EventDispatcherInterface $dispatcher,
    ) {
    }

    /**
     * The number and the place come from the project under its row lock. By default the user of $actor requests, and an
     * agent works (D134).
     *
     * @throws NotFound|InvalidInput
     */
    public function create(string $projectKey, string $title, IssueCategory $category, ?string $problem, ?string $acceptanceCriteria, IssueStatus $status, Actor $actor, ?ApprovalMode $approval = null, ?IssuePartyKind $requester = null, ?IssuePartyKind $assignee = null, ?IssuePriority $priority = null, ?string $session = null, ?Material $material = null, ?string $materialReason = null): Issue
    {
        $texts = array_filter(['problem' => $problem, 'acceptanceCriteria' => $acceptanceCriteria], static fn (?string $text): bool => null !== $text);

        return $this->transactional(function (\DateTimeImmutable $now) use ($projectKey, $title, $category, $texts, $status, $actor, $approval, $requester, $assignee, $priority, $session, $material, $materialReason): array {
            $project = $this->issues->project($projectKey, LockMode::PESSIMISTIC_WRITE);
            $issue = new Issue(
                $project,
                $project->takeIssueNumber(),
                $this->newRank($project, $category, $priority ?? IssuePriority::None),
                self::title($title),
                $category,
                $status,
                IssueParty::forCaller($requester ?? IssuePartyKind::User, $actor),
                IssueParty::forCaller($assignee ?? IssuePartyKind::Agent, $actor),
                $actor,
                $now,
            );
            $this->entityManager->persist($issue);

            // D158: an agent states whether the issue is material, and the project sets the approval. `user` needs no statement.
            if (ActorKind::Agent === $actor->kind && ApprovalMode::ByIssue === $project->getApprovalMode() && ApprovalMode::User !== $approval) {
                [$stated, $reason] = IssueRules::materialStatement($approval, $material, $materialReason);
                $approval = $project->approvalFor($stated);
                $this->entityManager->persist(IssueEntry::materialStatement($issue, $actor, $session, $stated, $reason, $now));
            }

            // D163: in a by_issue project each new issue stores its approval.
            if (null === $approval && ApprovalMode::ByIssue === $project->getApprovalMode()) {
                $approval = ApprovalMode::User;
            }

            self::changeApproval($issue, $approval, $actor, $now, anyApproval: true);

            foreach ($texts as $section => $text) {
                $this->changeSection($issue, IssueSection::from($section), $text, $actor, $session, $now);
            }

            $this->entityManager->flush();
            IssueRules::check(null, $this->issues->state($issue), $issue->getApprovalMode(), $actor->kind);

            return [$issue];
        });
    }

    /**
     * Null leaves a field as it is. A value that equals the stored one changes nothing. Each other value writes a
     * field_changed entry (D149).
     *
     * @throws NotFound|InvalidInput
     */
    public function update(IssueKey $key, ?string $title, ?string $problem, ?string $acceptanceCriteria, ?string $plan, ?string $result, ?string $followUps, ?string $notes, Actor $actor, ?string $session, ?ApprovalMode $approval = null, ?IssueCategory $category = null, ?IssuePartyKind $requester = null, ?IssuePartyKind $assignee = null, ?string $notesSection = null): Issue
    {
        $texts = array_filter(['problem' => $problem, 'acceptanceCriteria' => $acceptanceCriteria, 'plan' => $plan, 'result' => $result, 'followUps' => $followUps, 'notes' => $notes], static fn (?string $text): bool => null !== $text);

        return $this->write($key, $actor, $session, function (Issue $issue, \DateTimeImmutable $now) use ($title, $texts, $actor, $session, $approval, $category, $requester, $assignee, $notesSection): void {
            if (null !== $notesSection) {
                $part = $texts['notes'] ?? throw InvalidInput::field('notesSection', 'Give notes, the new text of the part under notesSection.');
                $texts['notes'] = NotesOutline::replace($issue->getSection(IssueSection::Notes) ?? '', $notesSection, $part);

                if (mb_strlen($texts['notes'], 'UTF-8') > self::NOTES_MAX_CHARACTERS) {
                    throw InvalidInput::field('notes', 'The notes would have more than 65,536 characters. Shorten another part.');
                }
            }

            if (null === $title && [] === $texts && null === $approval && null === $category && null === $requester && null === $assignee) {
                throw InvalidInput::field('', 'Give at least one field to change.');
            }

            $oldApproval = $issue->getApproval();

            if (self::changeApproval($issue, $approval, $actor, $now, anyApproval: false)) {
                $this->entityManager->persist(IssueEntry::fieldChanged($issue, $actor, $session, IssueField::Approval, $oldApproval?->value, $issue->getApprovalMode()->value, $now));
            }

            $oldRequester = $issue->getRequester();
            $newRequester = null === $requester ? null : IssueParty::forCaller($requester, $actor);
            $oldAssignee = $issue->getAssignee();
            $newAssignee = null === $assignee ? null : IssueParty::forCaller($assignee, $actor);

            if (null !== $newRequester && !$newRequester->equals($oldRequester)) {
                $issue->setRequester($newRequester, $now);
                $this->entityManager->persist(IssueEntry::fieldChanged($issue, $actor, $session, IssueField::Requester, $oldRequester->kind->value, $newRequester->kind->value, $now));
            }

            if (null !== $newAssignee && !$newAssignee->equals($oldAssignee)) {
                $issue->setAssignee($newAssignee, $now);
                $this->entityManager->persist(IssueEntry::fieldChanged($issue, $actor, $session, IssueField::Assignee, $oldAssignee->kind->value, $newAssignee->kind->value, $now));
            }

            $oldCategory = $issue->getCategory();

            if (null !== $category && $category !== $oldCategory) {
                $issue->setCategory($category);
                $this->entityManager->persist(IssueEntry::fieldChanged($issue, $actor, $session, IssueField::Category, $oldCategory->value, $category->value, $now));
            }

            $oldTitle = $issue->getTitle();
            $newTitle = null === $title ? null : self::title($title);

            if (null !== $newTitle && $newTitle !== $oldTitle) {
                $issue->rename($newTitle, $now);
                $this->entityManager->persist(IssueEntry::fieldChanged($issue, $actor, $session, IssueField::Title, $oldTitle, $newTitle, $now));
            }

            foreach ($texts as $section => $text) {
                $this->changeSection($issue, IssueSection::from($section), $text, $actor, $session, $now);
            }
        });
    }

    /**
     * `yolo_set_approval` (D148, D165): an agent raises the approval, also to agent_review.
     *
     * @throws NotFound|Forbidden|InvalidInput
     */
    public function setApprovalInYoloMode(IssueKey $key, ApprovalMode $approval, Actor $actor, string $session): Issue
    {
        return $this->write($key, $actor, $session, function (Issue $issue, \DateTimeImmutable $now) use ($approval, $actor, $session): void {
            if (ApprovalMode::ByIssue === $issue->getProject()->getApprovalMode() && ApprovalMode::ByIssue !== $approval && $approval->isLowerThan($issue->getApprovalMode())) {
                throw InvalidInput::field('approval', 'In YOLO mode an agent only raises the approval, in the order self, agent_review, user. For a decision of the user, ask the user to click Approve plan, or to answer a question comment.');
            }

            $oldApproval = $issue->getApproval();

            if (self::changeApproval($issue, $approval, $actor, $now, anyApproval: true)) {
                $this->entityManager->persist(IssueEntry::fieldChanged($issue, $actor, $session, IssueField::Approval, $oldApproval?->value, $approval->value, $now));
            }
        }, requiresYoloMode: true);
    }

    /**
     * Without $waitingFor, a new status takes its default party and the status that the issue has keeps its party. The
     * status that the issue has with another party is a hand-over (D134). A move to wont_do dismisses each open question
     * comment (D124). A move of an agent to in_review or done states the author time of the first commit, or none (D167).
     *
     * @param string|null $firstCommitAuthoredAt An ISO 8601 time with its offset, or `none`
     *
     * @throws NotFound|InvalidInput
     */
    public function setStatus(IssueKey $key, IssueStatus $status, ?string $note, ?string $reviewer, Actor $actor, ?string $session, ?WaitingFor $waitingFor = null, ?string $firstCommitAuthoredAt = null): Issue
    {
        return $this->write($key, $actor, $session, function (Issue $issue, \DateTimeImmutable $now, IssueState $before) use ($status, $waitingFor, $note, $reviewer, $actor, $session, $firstCommitAuthoredAt): void {
            $after = $before->withStatus($status, $waitingFor);
            $needsFirstCommit = ActorKind::Agent === $actor->kind && $after->status !== $before->status && \in_array($after->status, [IssueStatus::InReview, IssueStatus::Done], true);

            if (null === $firstCommitAuthoredAt && $needsFirstCommit) {
                throw InvalidInput::field('firstCommitAuthoredAt', "{$after->status->value} needs the author time of the first commit of the issue, as `git log --format=%aI` prints it, or none.");
            }

            if (null !== $firstCommitAuthoredAt && 'none' !== $firstCommitAuthoredAt) {
                $issue->recordFirstCommit(self::authoredAt($firstCommitAuthoredAt));
            }

            $this->move($issue, $actor, $session, $after->status, $after->waitingFor, $note, $reviewer, $now);

            if ($after->status !== $before->status && IssueStatus::WontDo === $after->status) {
                foreach ($this->openQuestionComments($issue) as $asked) {
                    $this->entityManager->persist(IssueEntry::comment($issue, $actor, $session, "Dismissed: the issue is won't do.", CommentLabel::Dismissal, $now, $asked, $asked->dismissedQuestions()));
                }
            }
        }, setsStatus: true, note: $note, reviewer: $reviewer);
    }

    /**
     * An agent records the review of the plan by another agent, which the server cannot prove. In the approval `self`,
     * the agent approves its own plan, without a reviewer (D158). A user approves without
     * a reviewer and a review note, and hands an issue in draft, todo, or in_progress that waits for its requester to the
     * assignee: from draft to todo, which needs a problem (D134). In another status, the issue keeps its waitingFor.
     *
     * @throws NotFound|InvalidInput
     */
    public function approvePlan(IssueKey $key, IssueEntryId $planRevision, ?string $reviewer, ?string $reviewNote, Actor $actor, ?string $session): Issue
    {
        return $this->write($key, $actor, $session, function (Issue $issue, \DateTimeImmutable $now) use ($planRevision, $reviewer, $reviewNote, $actor, $session): void {
            $byUser = ActorKind::User === $actor->kind;

            if (!$byUser) {
                // D158: only agent_review needs a reviewer. In self, the agent approves its own plan.
                if (null === $reviewer && ApprovalMode::AgentReview === $issue->getApprovalMode()) {
                    throw InvalidInput::field('reviewer', 'The approval of this issue is agent_review: let another agent review the plan, and send its name.');
                }

                if (null !== $reviewer) {
                    self::requireText('reviewer', $reviewer);
                }

                if (mb_strlen(trim($reviewNote ?? ''), 'UTF-8') < self::REVIEW_NOTE_MIN_CHARACTERS) {
                    throw InvalidInput::field('reviewNote', 'Must have at least 20 characters after trimming.');
                }
            }

            $approval = IssueEntry::planApproved($issue, $actor, $session, $reviewer, $reviewNote, $planRevision, $now);
            $this->entityManager->persist($approval);
            $issue->approvePlan($approval);

            if ($byUser && WaitingFor::Requester === $issue->getWaitingFor() && \in_array($issue->getStatus(), self::HAND_OVER_ON_USER_APPROVAL, true)) {
                $hasProblem = '' !== trim($issue->getSection(IssueSection::Problem) ?? '');
                $this->move($issue, $actor, $session, IssueStatus::Draft === $issue->getStatus() && $hasProblem ? IssueStatus::Todo : $issue->getStatus(), WaitingFor::Assignee, null, null, $now);
            }
        });
    }

    /**
     * Without $waitingFor, no rule of {@see IssueRules} and no claim refuses a comment, in any status. With questions
     * (D124), an agent asks, a user answers the open question comment of $replaces, and the label is `question` or
     * `answer`, whatever $label is. With $dismiss, a user dismisses that comment, and the label is `dismissal`. With
     * $waitingFor, the caller hands the issue over in its status after the comment, an agent under the claim of its
     * session (D130), and the content rules then check the issue (D136). The claim then ends when the issue waits for no
     * agent.
     *
     * @param IssueEntryId|null     $replaces     A comment of the issue that the new comment replaces (D123)
     * @param list<CommentQuestion> $questions
     * @param IssueEntryId|null     $planRevision The newest plan revision, which a `review` comment of a user rejects (D136)
     *
     * @throws NotFound|InvalidInput
     */
    public function comment(IssueKey $key, string $body, CommentLabel $label, Actor $actor, ?string $session, ?IssueEntryId $replaces = null, array $questions = [], bool $dismiss = false, ?WaitingFor $waitingFor = null, ?IssueEntryId $planRevision = null): IssueEntry
    {
        $comment = null;
        $this->transactional(function (\DateTimeImmutable $now) use ($key, $body, $label, $actor, $session, $replaces, $questions, $dismiss, $waitingFor, $planRevision, &$comment): array {
            $this->issues->project($key->projectKey, LockMode::PESSIMISTIC_WRITE);
            $issue = $this->issues->issue($key, LockMode::PESSIMISTIC_WRITE);

            if (ActorKind::Agent === $actor->kind) {
                $issue->claim(null === $waitingFor
                    ? IssueClaim::renew($issue->getClaim(), $actor, self::session($session), $now)
                    : IssueClaim::take($issue->getClaim(), $issue->getKey(), $actor, self::session($session), $now));
            }

            if ($dismiss && ActorKind::User !== $actor->kind) {
                throw InvalidInput::field('dismiss', 'Only a signed-in user dismisses questions.');
            }

            if ($dismiss && [] !== $questions) {
                throw InvalidInput::field('dismiss', 'A dismissal takes no questions.');
            }

            if (null !== $planRevision && ActorKind::User !== $actor->kind) {
                throw InvalidInput::field('planRevision', 'Only a signed-in user requests changes of a plan.');
            }

            if ([] === $questions && !$dismiss) {
                self::requireText('body', $body);

                if (\in_array($label, [CommentLabel::Question, CommentLabel::Answer, CommentLabel::Dismissal], true)) {
                    throw InvalidInput::field('label', 'The server sets this label on a comment with questions or a dismissal. Give questions, or another label.');
                }
            }

            $violations = RequestDecider::questionViolations($questions, $actor->kind);

            if ([] !== $violations) {
                throw new InvalidInput($violations);
            }

            $replaced = null === $replaces ? null : $this->replaceable($issue, $replaces, $actor);
            [$label, $questions] = match (true) {
                $dismiss => [CommentLabel::Dismissal, ($replaced ?? throw InvalidInput::field('replaces', 'A dismissal needs the ID of the question comment that it dismisses.'))->dismissedQuestions()],
                [] === $questions => [$label, []],
                ActorKind::User === $actor->kind => [CommentLabel::Answer, ($replaced ?? throw InvalidInput::field('replaces', 'Answers need the ID of the question comment that they answer.'))->answeredWith($questions)],
                default => [CommentLabel::Question, array_map(static fn (CommentQuestion $question): CommentQuestion => new CommentQuestion(trim($question->question), $question->detail), $questions)],
            };

            if (null !== $planRevision && CommentLabel::Review !== $label) {
                throw InvalidInput::field('planRevision', 'A request for changes of a plan has the label review.');
            }

            if (null !== $planRevision && $planRevision->toString() !== $this->issues->state($issue)->planRevision) {
                throw InvalidInput::field('planRevision', 'The plan changed after this revision. Read the plan again.');
            }

            $comment = IssueEntry::comment($issue, $actor, $session, $dismiss && '' === trim($body) ? 'Dismissed.' : $body, $label, $now, $replaced, $questions, $planRevision);
            $this->entityManager->persist($comment);
            $issue->touch($now);
            $issue->recordActivity($now);

            if (null !== $waitingFor) {
                $before = $this->issues->state($issue);
                $this->move($issue, $actor, $session, $issue->getStatus(), $waitingFor, null, null, $now);

                if (IssuePartyKind::Agent !== $issue->waitsFor()?->kind) {
                    $issue->claim(null);
                }

                $this->entityManager->flush();
                IssueRules::check($before, $this->issues->state($issue), $issue->getApprovalMode(), $actor->kind);
            }

            return [$issue];
        });
        \assert($comment instanceof IssueEntry);

        return $comment;
    }

    /**
     * I13 (D137): $key takes the place of $targetKey, or with $after the place after it. Writes no entry and sets no
     * updatedAt.
     *
     * @throws NotFound|InvalidInput
     */
    public function rank(IssueKey $key, IssueKey $targetKey, bool $after): Issue
    {
        return $this->transactional(function () use ($key, $targetKey, $after): array {
            $project = $this->issues->project($key->projectKey, LockMode::PESSIMISTIC_WRITE);
            $issue = $this->issues->issue($key);
            $target = $this->issues->issue($targetKey);
            $refusal = match (true) {
                $target === $issue => 'Is the issue itself.',
                $target->getProject() !== $project => 'Is an issue of another project.',
                $target->getCategory() !== $issue->getCategory() => "Is a {$target->getCategory()->value}. A move stays in the category of the issue.",
                default => null,
            };

            if (null !== $refusal) {
                throw InvalidInput::field($after ? 'after' : 'before', $refusal);
            }

            $rank = $target->getRank() + ($after ? 1 : 0);
            $this->makeRoom($project, $rank, $issue);
            $issue->moveTo($rank);

            return [$issue];
        });
    }

    /**
     * The release of a user, I11, and of an agent in YOLO mode, `yolo_release_claim` (D148): no entry, and no updatedAt.
     *
     * @throws NotFound|Forbidden
     */
    public function release(IssueKey $key, Actor $actor): Issue
    {
        return $this->transactional(function () use ($key, $actor): array {
            // The project row first, as in write(), so P3 waits for the commit after the YOLO check.
            $project = $this->issues->project($key->projectKey, LockMode::PESSIMISTIC_WRITE);
            $issue = $this->issues->issue($key, LockMode::PESSIMISTIC_WRITE);

            if (ActorKind::User !== $actor->kind) {
                self::requireYoloMode($project);
            }

            $issue->claim(null);

            return [$issue];
        });
    }

    /**
     * One link per pair: it replaces the link of the pair in either order (D126). Writes no entry.
     *
     * @param IssueLinkKind $kind BlockedBy: $key waits for $targetKey
     *
     * @throws NotFound|InvalidInput
     */
    public function link(IssueKey $key, IssueKey $targetKey, IssueLinkKind $kind, string $note, Actor $actor): Issue
    {
        return $this->transactional(function (\DateTimeImmutable $now) use ($key, $targetKey, $kind, $note, $actor): array {
            $keys = [$key->toString() => $key, $targetKey->toString() => $targetKey];
            // In key order, so two links of one pair lock the rows in the same order.
            ksort($keys);
            $locked = array_map(fn (IssueKey $each): Issue => $this->issues->issue($each, LockMode::PESSIMISTIC_WRITE), $keys);
            [$issue, $target] = [$locked[$key->toString()], $locked[$targetKey->toString()]];
            self::requireText('note', $note);

            if ($issue === $target) {
                throw InvalidInput::field('target', 'An issue has no link to itself.');
            }

            $stored = $this->entityManager->createQueryBuilder()
                ->select('link')
                ->from(IssueLink::class, 'link')
                ->where('(link.issue = :issue AND link.target = :target) OR (link.issue = :target AND link.target = :issue)')
                ->setParameter('issue', $issue->getId(), IssueId::class)
                ->setParameter('target', $target->getId(), IssueId::class)
                ->getQuery()
                ->getOneOrNullResult();

            if (null !== $stored) {
                $this->entityManager->remove($stored);
                // The new row can have the key of the removed one, and a flush inserts before it deletes.
                $this->entityManager->flush();
            }

            $this->entityManager->persist(new IssueLink($issue, $target, $kind, $note, $actor, $now));
            $issue->touch($now);
            $target->touch($now);

            return [$issue, $target];
        });
    }

    /**
     * Under the row lock of $issue, so no second comment replaces the same one.
     *
     * @throws NotFound     An entry that the caller cannot see
     * @throws InvalidInput
     */
    private function replaceable(Issue $issue, IssueEntryId $id, Actor $actor): IssueEntry
    {
        $entry = $this->entry('entry.id = :id', $id) ?? throw new NotFound();

        return match (true) {
            $entry->getIssue() !== $issue || IssueEntryKind::Comment !== $entry->getKind() => throw InvalidInput::field('replaces', 'Is no comment of this issue.'),
            null !== $this->entry('entry.replaces = :id', $id) => throw InvalidInput::field('replaces', 'This comment is replaced already. Replace the comment that replaced it.'),
            null !== $entry->get('material') => throw InvalidInput::field('replaces', 'No comment replaces the statement of create_issue about the approval.'),
            ActorKind::Agent === $actor->kind && ActorKind::User === $entry->getActor()->kind => throw InvalidInput::field('replaces', 'An agent cannot replace a comment of a user.'),
            default => $entry,
        };
    }

    /**
     * @return list<IssueEntry> The question comments of $issue with questions that no comment replaced, oldest first
     */
    private function openQuestionComments(Issue $issue): array
    {
        /** @var list<IssueEntry> $asked */
        $asked = $this->entityManager->createQueryBuilder()
            ->select('entry')
            ->from(IssueEntry::class, 'entry')
            ->where('entry.issue = :issue')
            ->andWhere('entry.label = :question')
            ->andWhere('NOT EXISTS (SELECT newer.id FROM '.IssueEntry::class.' newer WHERE newer.replaces = entry)')
            ->setParameter('issue', $issue->getId(), IssueId::class)
            ->setParameter('question', CommentLabel::Question)
            ->orderBy('entry.id')
            ->getQuery()
            ->getResult();

        return array_values(array_filter($asked, static fn (IssueEntry $entry): bool => [] !== $entry->getQuestions()));
    }

    private function entry(string $where, IssueEntryId $id): ?IssueEntry
    {
        return $this->entityManager->createQueryBuilder()
            ->select('entry')
            ->from(IssueEntry::class, 'entry')
            ->where($where)
            ->setParameter('id', $id, IssueEntryId::class)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * A write that {@see IssueRules} checks: the claim of an agent, the change, then the check of the state that it gave.
     * The claim ends when the issue then waits for a user or for nobody, also after a write of a user.
     *
     * @param \Closure(Issue, \DateTimeImmutable, IssueState): void $change Gets the state before the change
     */
    private function write(IssueKey $key, Actor $actor, ?string $session, \Closure $change, bool $setsStatus = false, ?string $note = null, ?string $reviewer = null, bool $requiresYoloMode = false): Issue
    {
        return $this->transactional(function (\DateTimeImmutable $now) use ($key, $actor, $session, $change, $setsStatus, $note, $reviewer, $requiresYoloMode): array {
            $project = $this->issues->project($key->projectKey, LockMode::PESSIMISTIC_WRITE);
            $issue = $this->issues->issue($key, LockMode::PESSIMISTIC_WRITE);

            if ($requiresYoloMode) {
                self::requireYoloMode($project);
            }

            if (ActorKind::Agent === $actor->kind) {
                $issue->claim(IssueClaim::take($issue->getClaim(), $issue->getKey(), $actor, self::session($session), $now));
            }

            $before = $this->issues->state($issue);
            $entrySeq = $project->getEntrySeq();
            $change($issue, $now, $before);

            if (IssuePartyKind::Agent !== $issue->waitsFor()?->kind) {
                $issue->claim(null);
            }

            // Each entry takes the next number of the project, so a new number means a new entry: activity (D137).
            if ($project->getEntrySeq() !== $entrySeq) {
                $issue->recordActivity($now);
            }

            // The state reads the plan revision from the stored entries.
            $this->entityManager->flush();
            IssueRules::check($before, $this->issues->state($issue), $issue->getApprovalMode(), $actor->kind, $setsStatus, $note, $reviewer, $session);

            return [$issue];
        });
    }

    /**
     * A status change or a hand-over, with its entry. A move that passes the issue on ends its claim, also a move of a
     * user (D130, D134). The same status and party change nothing.
     */
    private function move(Issue $issue, Actor $actor, ?string $session, IssueStatus $to, ?WaitingFor $waitingFor, ?string $note, ?string $reviewer, \DateTimeImmutable $now): void
    {
        $from = $issue->getStatus();

        if ($to === $from && $waitingFor === $issue->getWaitingFor()) {
            return;
        }

        $this->entityManager->persist(IssueEntry::statusChanged($issue, $actor, $session, $from, $to, $waitingFor, $note, $reviewer, $now));
        $issue->setStatus($to, $waitingFor, $now);

        // D163: a reopened issue of a by_issue project stores the approval that it reads as.
        if ($from->isEnded() && !$to->isEnded() && null === $issue->getApproval() && ApprovalMode::ByIssue === $issue->getProject()->getApprovalMode()) {
            $issue->setApproval(ApprovalMode::User, $now);
            $this->entityManager->persist(IssueEntry::fieldChanged($issue, $actor, $session, IssueField::Approval, null, ApprovalMode::User->value, $now));
        }

        if (IssueClaim::endsWith($from, $to, $issue->waitsFor()?->kind)) {
            $issue->claim(null);
        }
    }

    /**
     * D129: only in a by_issue project. With $anyApproval the caller sets any approval: the one that the project gives a
     * new issue (D158), or a higher one in YOLO mode (D165). Else an agent sets only user, so it never lowers the approval
     * of a plan that it wrote.
     *
     * @return bool Whether the stored approval changed
     *
     * @throws InvalidInput
     */
    private static function changeApproval(Issue $issue, ?ApprovalMode $approval, Actor $actor, \DateTimeImmutable $now, bool $anyApproval): bool
    {
        $mode = $issue->getProject()->getApprovalMode();
        $refusal = match (true) {
            null === $approval => null,
            ApprovalMode::ByIssue !== $mode => "The approval mode of the project is {$mode->value}. Only a project in by_issue takes an approval per issue.",
            ApprovalMode::ByIssue === $approval => 'Must be user, agent_review, or self.',
            !$anyApproval && ActorKind::Agent === $actor->kind && ApprovalMode::User !== $approval && $approval !== $issue->getApprovalMode() => 'An agent changes the approval of an issue only to user.',
            default => null,
        };

        if (null !== $refusal) {
            throw InvalidInput::field('approval', $refusal);
        }

        if (null === $approval || $approval === $issue->getApproval()) {
            return false;
        }

        $issue->setApproval($approval, $now);

        return true;
    }

    /**
     * @throws Forbidden
     */
    private static function requireYoloMode(Project $project): void
    {
        if (!$project->isYoloMode()) {
            throw new Forbidden(self::YOLO_MODE_OFF);
        }
    }

    /**
     * The rank of a new issue of $priority among the open issues of $category, with room made for it (D137).
     */
    private function newRank(Project $project, IssueCategory $category, IssuePriority $priority): int
    {
        /** @var list<int> $openRanks */
        $openRanks = $this->entityManager->createQueryBuilder()
            ->select('issue.rank')
            ->from(Issue::class, 'issue')
            ->where('issue.project = :project')
            ->andWhere('issue.category = :category')
            ->andWhere('issue.status NOT IN (:ended)')
            ->setParameter('project', $project->getId(), ProjectId::class)
            ->setParameter('category', $category)
            ->setParameter('ended', IssueStatus::ended())
            ->orderBy('issue.rank')
            ->getQuery()
            ->getSingleColumnResult();
        $rank = $openRanks[$priority->issuesBefore(\count($openRanks))] ?? null;

        if (null === $rank) {
            return 1 + (int) $this->entityManager->createQueryBuilder()
                ->select('MAX(issue.rank)')
                ->from(Issue::class, 'issue')
                ->where('issue.project = :project')
                ->setParameter('project', $project->getId(), ProjectId::class)
                ->getQuery()
                ->getSingleScalarResult();
        }

        $this->makeRoom($project, $rank);

        return $rank;
    }

    /**
     * Raises by 1 each rank of the project from $rank on, except that of $moved, so the order of the others stays.
     */
    private function makeRoom(Project $project, int $rank, ?Issue $moved = null): void
    {
        $query = $this->entityManager
            ->createQuery('UPDATE '.Issue::class.' issue SET issue.rank = issue.rank + 1 WHERE issue.project = :project AND issue.rank >= :rank'.(null === $moved ? '' : ' AND issue.id <> :moved'))
            ->setParameter('project', $project->getId(), ProjectId::class)
            ->setParameter('rank', $rank);

        if (null !== $moved) {
            $query->setParameter('moved', $moved->getId(), IssueId::class);
        }

        $query->execute();
    }

    /**
     * A section with new text gets its section_changed entry. The length limit of an agent (D144) checks new text only, so
     * an agent can resend a longer stored text.
     */
    private function changeSection(Issue $issue, IssueSection $section, string $text, Actor $actor, ?string $session, \DateTimeImmutable $now): void
    {
        if ($text !== $issue->getSection($section)) {
            if (ActorKind::Agent === $actor->kind && \in_array($section, self::AGENT_LIMITED_SECTIONS, true) && mb_strlen($text, 'UTF-8') > self::AGENT_SECTION_MAX_CHARACTERS) {
                throw InvalidInput::field($section->value, 'At most 1,500 characters. Put research and steps into notes.');
            }

            $issue->changeSection($section, $text, $now);
            $this->entityManager->persist(IssueEntry::sectionChanged($issue, $actor, $session, $section, $text, $now));
        }
    }

    /**
     * Refuses an open transaction, so {@see IssueChanged} always follows a real commit. On any exception it rolls back and
     * clears the entity manager, so a refused change stays in no entity.
     *
     * @param \Closure(\DateTimeImmutable): non-empty-list<Issue> $write Gets the time of the write, in the whole seconds of the
     *                                                                   columns. Returns the changed issues, the issue of the
     *                                                                   answer first.
     */
    private function transactional(\Closure $write): Issue
    {
        $connection = $this->entityManager->getConnection();

        if ($connection->isTransactionActive()) {
            throw new \LogicException('An issue write runs only outside a database transaction.');
        }

        $connection->beginTransaction();

        try {
            $changed = $write(new \DateTimeImmutable('@'.$this->clock->now()->getTimestamp()));
            $this->entityManager->flush();
            $connection->commit();
        } catch (\Throwable $error) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }

            $this->entityManager->clear();

            throw $error;
        }

        foreach ($changed as $issue) {
            $this->dispatcher->dispatch(new IssueChanged($issue->getTenantId(), $issue->getKey()));
        }

        return $changed[0];
    }

    /**
     * The title rules of docs/specs/README.md section 2.2, which a request title shares.
     *
     * @throws InvalidInput
     */
    private static function title(string $title): string
    {
        $violations = RequestDecider::titleViolations($title);

        return [] === $violations ? trim($title) : throw new InvalidInput($violations);
    }

    /**
     * @throws InvalidInput
     */
    private static function authoredAt(string $time): \DateTimeImmutable
    {
        $authoredAt = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP', $time);

        if (false === $authoredAt || false !== \DateTimeImmutable::getLastErrors()) {
            throw InvalidInput::field('firstCommitAuthoredAt', 'Must be an ISO 8601 time with its offset, for example 2026-10-02T09:12:40+10:30, or none.');
        }

        return $authoredAt->setTimezone(new \DateTimeZone('UTC'));
    }

    /**
     * @throws InvalidInput For a token without its session, which only REST can omit
     */
    private static function session(?string $session): string
    {
        return $session ?? throw InvalidInput::field('session', 'A token names its agent session in each write.');
    }

    /**
     * @throws InvalidInput
     */
    private static function requireText(string $field, string $text): void
    {
        if ('' === trim($text)) {
            throw InvalidInput::field($field, 'Must contain a non-whitespace character.');
        }
    }
}
