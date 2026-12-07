<?php

declare(strict_types=1);

namespace App\Application\Query;

use App\Domain\Identity\IssueEntryId;
use App\Domain\Issue\IssueEntryKind;
use App\Domain\Issue\IssueSection;
use App\Entity\IssueEntry;

/**
 * The thread of an issue as the IssueEntry of issue.schema.json.
 */
final class IssueThread
{
    /**
     * @param list<IssueEntry> $thread The whole thread of one issue, oldest first
     *
     * @return list<array<string, mixed>> Oldest first
     */
    public static function entries(array $thread, IssueThreadFilter $filter): array
    {
        [$replaces, $replacedBy] = self::replacements($thread);
        $planSessions = self::planSessions($thread);
        $entries = [];

        foreach ($thread as $entry) {
            $id = $entry->getId()->toString();

            if (!$filter->history && (isset($replacedBy[$id]) || !self::hasText($entry))) {
                continue;
            }

            if ([] !== $filter->labels && !\in_array($entry->getLabel(), $filter->labels, true)) {
                continue;
            }

            if ([] !== $filter->kinds && !\in_array($entry->getKind(), $filter->kinds, true)) {
                continue;
            }

            if (null !== $filter->since && strcmp($id, $filter->since->toString()) <= 0) {
                continue;
            }

            $entries[] = self::entry($entry, $filter->history, $replaces[$id] ?? null, $replacedBy[$id] ?? null, $filter->bodies, $planSessions[$id] ?? null);
        }

        return null === $filter->limit ? $entries : \array_slice($entries, -$filter->limit);
    }

    /**
     * Who replaced whom (D123): the next entry of a section replaces the one before it, a comment replaces the comment
     * that it names, and the plan version after an approved one replaces that approval.
     *
     * @param list<IssueEntry> $thread Oldest first
     *
     * @return array{array<string, IssueEntryId>, array<string, IssueEntryId>} By entry ID: the entry that it replaced, and the entry that replaced it
     */
    public static function replacements(array $thread): array
    {
        $replaces = $replacedBy = $newestOfSection = [];

        foreach ($thread as $entry) {
            $section = $entry->get('section');
            $replaced = null === $section ? $entry->getReplaces()?->getId() : $newestOfSection[$section] ?? null;

            if (null !== $section) {
                $newestOfSection[$section] = $entry->getId();
            }

            if (null !== $replaced) {
                $replaces[$entry->getId()->toString()] = $replaced;
                $replacedBy[$replaced->toString()] = $entry->getId();
            }
        }

        foreach ($thread as $entry) {
            $nextPlan = IssueEntryKind::PlanApproved === $entry->getKind() ? $replacedBy[$entry->get('planRevision') ?? ''] ?? null : null;

            if (null !== $nextPlan) {
                $replacedBy[$entry->getId()->toString()] = $nextPlan;
            }
        }

        return [$replaces, $replacedBy];
    }

    /**
     * The agent session that wrote the plan revision of each plan approval (D166).
     *
     * @param list<IssueEntry> $thread Oldest first
     *
     * @return array<string, string> By ID of a plan_approved entry
     */
    public static function planSessions(array $thread): array
    {
        $sessionOfRevision = $planSessions = [];

        foreach ($thread as $entry) {
            if (IssueSection::Plan->value === $entry->get('section')) {
                $sessionOfRevision[$entry->getId()->toString()] = $entry->getSession();
            }

            $session = IssueEntryKind::PlanApproved === $entry->getKind() ? $sessionOfRevision[$entry->get('planRevision') ?? ''] ?? null : null;

            if (null !== $session) {
                $planSessions[$entry->getId()->toString()] = $session;
            }
        }

        return $planSessions;
    }

    private static function hasText(IssueEntry $entry): bool
    {
        return match ($entry->getKind()) {
            IssueEntryKind::Comment => true,
            IssueEntryKind::StatusChanged => null !== $entry->get('note'),
            IssueEntryKind::PlanApproved => null !== $entry->get('reviewNote'),
            default => false,
        };
    }

    /**
     * The size in characters of the texts that `bodies: false` leaves out: $texts, and each question of the entry with
     * its detail and its answer.
     */
    public static function chars(IssueEntry $entry, ?string ...$texts): int
    {
        foreach ($entry->getQuestions() as $question) {
            array_push($texts, $question['question'], $question['detail'], $question['answer']);
        }

        return mb_strlen(implode('', $texts), 'UTF-8');
    }

    /**
     * @param bool        $bodies      False: without `body`, `questions`, `note`, and `reviewNote`, and `chars` is the size of these texts
     * @param string|null $planSession Of a plan approval: the session that wrote its plan revision, from {@see planSessions()}
     *
     * @return array<string, mixed> An IssueEntry of issue.schema.json
     */
    public static function entry(IssueEntry $entry, bool $history, ?IssueEntryId $replaces, ?IssueEntryId $replacedBy, bool $bodies = true, ?string $planSession = null): array
    {
        $body = $history || IssueEntryKind::Comment === $entry->getKind() ? $entry->getBody() : null;
        $note = $entry->get('note');
        $reviewNote = $entry->get('reviewNote');

        return [
            'id' => $entry->getId(),
            'kind' => $entry->getKind(),
            'label' => $entry->getLabel(),
            'actor' => $entry->getActor(),
            'session' => $entry->getSession(),
            'createdAt' => $entry->getCreatedAt(),
            'body' => $bodies ? $body : null,
            'chars' => $bodies ? null : self::chars($entry, $body, $note, $reviewNote),
            'questions' => $bodies ? $entry->getQuestions() : [],
            'section' => $entry->get('section'),
            'from' => $entry->get('from'),
            'to' => $entry->get('to'),
            'waitingFor' => $entry->get('waitingFor'),
            'note' => $bodies ? $note : null,
            'reviewer' => $entry->get('reviewer'),
            'reviewNote' => $bodies ? $reviewNote : null,
            'planRevision' => $entry->get('planRevision'),
            'planSession' => $planSession,
            'field' => $entry->get('field'),
            'oldValue' => $entry->get('oldValue'),
            'newValue' => $entry->get('newValue'),
            'replaces' => $replaces,
            'reason' => $entry->get('reason'),
            'replacedBy' => $replacedBy,
        ];
    }
}
