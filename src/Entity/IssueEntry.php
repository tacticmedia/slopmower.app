<?php

declare(strict_types=1);

namespace App\Entity;

use App\Doctrine\Embeddable\ActorEmbeddable;
use App\Domain\Actor\Actor;
use App\Domain\Actor\ActorKind;
use App\Domain\Error\InvalidInput;
use App\Domain\Identity\IssueEntryId;
use App\Domain\Identity\TenantId;
use App\Domain\Issue\CommentLabel;
use App\Domain\Issue\IssueEntryKind;
use App\Domain\Issue\IssueField;
use App\Domain\Issue\IssueSection;
use App\Domain\Issue\IssueStatus;
use App\Domain\Issue\Material;
use App\Domain\Issue\WaitingFor;
use App\Domain\Request\CommentQuestion;
use App\Domain\Request\RequestDecider;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * One entry of the thread of an issue. Append-only: it has no setter. The section_changed entries are the versions of
 * a section, and the ID of the newest one of the plan is the plan revision (D116).
 */
#[ORM\Entity]
#[ORM\Index(name: 'idx_issue_entry_seq', columns: ['seq'])]
class IssueEntry implements TenantOwned
{
    #[ORM\Id]
    #[ORM\Column(type: IssueEntryId::class)]
    private IssueEntryId $id;

    #[ORM\Column(type: TenantId::class)]
    private TenantId $tenantId;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Issue $issue;

    #[ORM\Embedded]
    private ActorEmbeddable $actor;

    /** The agent session that wrote it (D130). Null for a user, for a create_issue without session, and for an entry from before the column. */
    #[ORM\Column(length: 64, nullable: true)]
    private ?string $session;

    #[ORM\Column(enumType: IssueEntryKind::class)]
    private IssueEntryKind $kind;

    #[ORM\Column(nullable: true, enumType: CommentLabel::class)]
    private ?CommentLabel $label;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $body;

    /** @var list<array{question: string, detail: ?string, answer: ?string}>|null Of a comment with questions (D124) */
    #[ORM\Column(type: Types::JSONB, nullable: true)]
    private ?array $questions;

    /** @var array<string, string|null> */
    #[ORM\Column(type: Types::JSONB)]
    private array $data;

    /** Of a comment: the comment that it replaces (D123). Owning side only, because an inverse one-to-one loads one query per entry. */
    #[ORM\OneToOne]
    private ?IssueEntry $replaces;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /** The number in the sequence of its project (D128). Null for an entry from before the sequence. */
    #[ORM\Column(nullable: true)]
    private ?int $seq;

    /**
     * @param array<string, string|null> $data
     * @param list<CommentQuestion>      $questions
     */
    private function __construct(Issue $issue, Actor $actor, ?string $session, IssueEntryKind $kind, ?string $body, array $data, \DateTimeImmutable $createdAt, ?CommentLabel $label = null, ?self $replaces = null, array $questions = [])
    {
        $this->id = IssueEntryId::generate();
        $this->tenantId = $issue->getTenantId();
        $this->issue = $issue;
        $this->actor = ActorEmbeddable::of($actor);
        $this->session = ActorKind::Agent === $actor->kind ? $session : null;
        $this->kind = $kind;
        $this->label = $label;
        $this->body = $body;
        $this->questions = [] === $questions ? null : array_map(static fn (CommentQuestion $question): array => $question->toPayload(), $questions);
        $this->data = $data;
        $this->replaces = $replaces;
        $this->createdAt = $createdAt;
        $this->seq = $issue->getProject()->takeEntrySeq();
    }

    /**
     * @param list<CommentQuestion> $questions
     * @param IssueEntryId|null     $planRevision The plan revision that a request for changes rejects (D136)
     * @param string|null           $reason       One line on why the comment replaces $replaces (D171)
     *
     * @throws InvalidInput
     */
    public static function comment(Issue $issue, Actor $actor, ?string $session, string $body, CommentLabel $label, \DateTimeImmutable $createdAt, ?self $replaces = null, array $questions = [], ?IssueEntryId $planRevision = null, ?string $reason = null): self
    {
        $violations = RequestDecider::titleViolations($reason, 'reason');

        if ([] !== $violations) {
            throw new InvalidInput($violations);
        }

        if (null !== $reason && null === $replaces) {
            throw InvalidInput::field('reason', 'A reason goes only with replaces.');
        }

        if (null === $reason && true === $replaces?->needsReasonToReplace($actor)) {
            throw InvalidInput::field('reason', 'A replacement of a decision, a deviation, a finding, or a question comment needs a reason: one line on why the comment changes.');
        }

        return new self($issue, $actor, $session, IssueEntryKind::Comment, $body, ['planRevision' => $planRevision?->toString(), 'reason' => null === $reason ? null : trim($reason)], $createdAt, $label, $replaces, $questions);
    }

    /**
     * D171: a replacement of a decision, a deviation, or a finding, and the replacement of a question comment by an
     * agent, which withdraws or rewords the question. The answers and the dismissal of a user need none.
     */
    public function needsReasonToReplace(Actor $by): bool
    {
        return \in_array($this->label, [CommentLabel::Decision, CommentLabel::Deviation, CommentLabel::Finding], true)
            || (ActorKind::Agent === $by->kind && CommentLabel::Question === $this->label);
    }

    /**
     * What an agent states in `create_issue` of a `by_issue` project (D158). No comment replaces it.
     */
    public static function materialStatement(Issue $issue, Actor $actor, ?string $session, Material $material, string $reason, \DateTimeImmutable $createdAt): self
    {
        return new self($issue, $actor, $session, IssueEntryKind::Comment, "Material: {$material->value}. {$reason}", ['material' => $material->value], $createdAt, CommentLabel::Comment);
    }

    /**
     * $from equal to $to is a hand-over (D134).
     */
    public static function statusChanged(Issue $issue, Actor $actor, ?string $session, IssueStatus $from, IssueStatus $to, ?WaitingFor $waitingFor, ?string $note, ?string $reviewer, \DateTimeImmutable $createdAt): self
    {
        return new self($issue, $actor, $session, IssueEntryKind::StatusChanged, null, ['from' => $from->value, 'to' => $to->value, 'waitingFor' => $waitingFor?->value, 'note' => $note, 'reviewer' => $reviewer], $createdAt);
    }

    /**
     * @param string $text The new text of the section
     */
    public static function sectionChanged(Issue $issue, Actor $actor, ?string $session, IssueSection $section, string $text, \DateTimeImmutable $createdAt): self
    {
        return new self($issue, $actor, $session, IssueEntryKind::SectionChanged, $text, ['section' => $section->value], $createdAt);
    }

    /**
     * A user approves without a reviewer and a review note.
     */
    public static function planApproved(Issue $issue, Actor $actor, ?string $session, ?string $reviewer, ?string $reviewNote, IssueEntryId $planRevision, \DateTimeImmutable $createdAt): self
    {
        return new self($issue, $actor, $session, IssueEntryKind::PlanApproved, null, ['reviewer' => $reviewer, 'reviewNote' => $reviewNote, 'planRevision' => $planRevision->toString()], $createdAt);
    }

    /**
     * A party is its kind, so a change between two users reads as user to user (D149).
     *
     * @param string|null $oldValue Null for an approval that the issue did not store (D163)
     */
    public static function fieldChanged(Issue $issue, Actor $actor, ?string $session, IssueField $field, ?string $oldValue, string $newValue, \DateTimeImmutable $createdAt): self
    {
        return new self($issue, $actor, $session, IssueEntryKind::FieldChanged, null, ['field' => $field->value, 'oldValue' => $oldValue, 'newValue' => $newValue], $createdAt);
    }

    public function getId(): IssueEntryId
    {
        return $this->id;
    }

    public function getTenantId(): TenantId
    {
        return $this->tenantId;
    }

    public function getActor(): Actor
    {
        return $this->actor->toActor() ?? throw new \UnexpectedValueException('An issue entry has an actor.');
    }

    public function getSession(): ?string
    {
        return $this->session;
    }

    public function getIssue(): Issue
    {
        return $this->issue;
    }

    public function getKind(): IssueEntryKind
    {
        return $this->kind;
    }

    /**
     * Null for an entry that is no comment. A comment with a null column reads as `comment`: a `make issues-dump` file
     * without the column restores to such rows.
     */
    public function getLabel(): ?CommentLabel
    {
        return IssueEntryKind::Comment === $this->kind ? $this->label ?? CommentLabel::Comment : null;
    }

    public function getBody(): ?string
    {
        return $this->body;
    }

    /**
     * In the key order of the schema, which jsonb does not keep.
     *
     * @return list<array{question: string, detail: ?string, answer: ?string}> Each a Question of common.schema.json
     */
    public function getQuestions(): array
    {
        return array_map(static fn (array $question): array => ['question' => $question['question'], 'detail' => $question['detail'], 'answer' => $question['answer']], $this->questions ?? []);
    }

    /**
     * `from`, `to`, `waitingFor`, `note`, `reviewer`, `section`, `reviewNote`, `planRevision`, `field`, `oldValue`,
     * `newValue`, or `material`. Null for a key of another kind.
     */
    public function get(string $key): ?string
    {
        return $this->data[$key] ?? null;
    }

    /**
     * The answers of a user as the questions of this open question comment, each with its detail (D124).
     *
     * @param list<CommentQuestion> $answers Each with an answer
     *
     * @return list<CommentQuestion>
     *
     * @throws InvalidInput
     */
    public function answeredWith(array $answers): array
    {
        $questions = $this->openQuestions();

        return array_column($questions, 'question') === array_map(static fn (CommentQuestion $answer): string => trim($answer->question), $answers)
            ? array_map(static fn (array $question, CommentQuestion $answer): CommentQuestion => new CommentQuestion($question['question'], $question['detail'], trim($answer->answer ?? '')), $questions, $answers)
            : throw InvalidInput::field('questions', 'Must repeat each question of the question comment, in its order, with its answer.');
    }

    /**
     * The questions of this open question comment, each with its detail and without an answer (D124).
     *
     * @return list<CommentQuestion>
     *
     * @throws InvalidInput
     */
    public function dismissedQuestions(): array
    {
        return array_map(static fn (array $question): CommentQuestion => new CommentQuestion($question['question'], $question['detail']), $this->openQuestions());
    }

    public function getReplaces(): ?self
    {
        return $this->replaces;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getSeq(): ?int
    {
        return $this->seq;
    }

    /**
     * @return list<array{question: string, detail: ?string, answer: ?string}>
     *
     * @throws InvalidInput
     */
    private function openQuestions(): array
    {
        $questions = $this->getQuestions();

        if (CommentLabel::Question !== $this->getLabel() || [] === $questions) {
            throw InvalidInput::field('replaces', 'Is no open question comment.');
        }

        return $questions;
    }
}
