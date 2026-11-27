<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Event;

use App\Domain\Anchor\Anchor;
use App\Domain\Anchor\AnchorKind;
use App\Domain\Anchor\ContentSnapshot;
use App\Domain\Anchor\LineRange;
use App\Domain\Anchor\SymbolKind;
use App\Domain\Anchor\SymbolRef;
use App\Domain\Event\BatchSubmittedEvent;
use App\Domain\Event\Codec\PayloadJson;
use App\Domain\Event\CommitFoundEvent;
use App\Domain\Event\CommitLinkedEvent;
use App\Domain\Event\CommitUnlinkedEvent;
use App\Domain\Event\DomainEvent;
use App\Domain\Event\EventType;
use App\Domain\Event\PullRequestLinkedEvent;
use App\Domain\Event\PullRequestUnlinkedEvent;
use App\Domain\Event\RequestClaimedEvent;
use App\Domain\Event\RequestCommentedEvent;
use App\Domain\Event\RequestOpenedEvent;
use App\Domain\Event\RequestPlanRequiredEvent;
use App\Domain\Event\RequestPlanWaivedEvent;
use App\Domain\Event\RequestProposalApprovedEvent;
use App\Domain\Event\RequestProposalRejectedEvent;
use App\Domain\Event\RequestProposedEvent;
use App\Domain\Event\RequestReadyForReviewEvent;
use App\Domain\Event\RequestRegroupedEvent;
use App\Domain\Event\RequestReleasedEvent;
use App\Domain\Event\RequestReopenedEvent;
use App\Domain\Event\RequestRetitledEvent;
use App\Domain\Event\RequestRetypedEvent;
use App\Domain\Event\RequestSuggestionAcceptedEvent;
use App\Domain\Event\RequestSuggestionDismissedEvent;
use App\Domain\Event\RequestVerifiedEvent;
use App\Domain\Event\RequestWontDoEvent;
use App\Domain\Event\ReviewClosedEvent;
use App\Domain\Event\ReviewStartedEvent;
use App\Domain\Event\WontDoReason;
use App\Domain\Git\BlobSha;
use App\Domain\Git\CommitSha;
use App\Domain\Git\RefName;
use App\Domain\Git\RepoPath;
use App\Domain\Identity\BatchId;
use App\Domain\Identity\CommentId;
use App\Domain\Identity\EventId;
use App\Domain\Identity\RequestId;
use App\Domain\Identity\ReviewId;
use App\Domain\Request\CarriedFrom;
use App\Domain\Request\CommentQuestion;
use App\Domain\Request\ProposedDiff;
use App\Domain\Request\PullRequestUrl;
use App\Domain\Request\RequestType;
use App\Domain\Review\Delivery;
use App\Domain\Review\Workspace;
use App\Tests\Support\Domain\EventFixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class EventRoundTripTest extends KernelTestCase
{
    use EventFixtures;

    private const string REVIEW_COMMIT = '79f8595a4c1e2b3d5f6071829a3b4c5d6e7f8091';
    private const string LINKED_COMMIT = 'a1b2c3d4e5f60718293a4b5c6d7e8f9012345678';
    private const string PENDING_COMMIT = 'e5f6a7b8c9d0e1f2a3b4c5d6e7f8091a2b3c4d5e';
    private const string REQUEST_A = '01K6B3P2A9QRSTVWXYZ0123456';
    private const string REQUEST_B = '01K6B3P2A9QRSTVWXYZ0123457';
    private const string COMMENT = '01K6C3C0MMENT0000000000001';
    private const string BATCH = '01K6B3P1Z8Y7X6W5V4T3S2R1Q0';
    private const string SOURCE_REVIEW = '01K6B3A1B2C3D4E5F6G7H8J9KM';
    private const string PROPOSAL = '01K6C2EVT00000000000001862';
    private const string TITLED_BODY = "Add a full-screen focus mode.\n\nIt hides the file tree and the request list, so the code uses the whole window.";
    private const string SUGGESTED_DIFF = "diff --git a/src/Billing/InvoiceTotals.php b/src/Billing/InvoiceTotals.php\nindex 3b18e51..9d2c4f7 100644\n--- a/src/Billing/InvoiceTotals.php\n+++ b/src/Billing/InvoiceTotals.php\n@@ -55 +55 @@\n-        \$rounded = round(\$cents, 0, PHP_ROUND_HALF_EVEN);\n+        \$rounded = round(\$cents, 0, PHP_ROUND_HALF_UP);\n";

    #[TestDox('fromPayload(toPayload(event)) equals the event')]
    #[DataProvider('events')]
    public function testRoundTrips(string $fixture, DomainEvent $event): void
    {
        $type = EventType::from($event::type()->value);

        self::assertInstanceOf($type->eventClass(), $event);
        self::assertEquals($event, $type->decode($event->toPayload()));
    }

    #[TestDox('The encoded JSON equals the fixture string')]
    #[DataProvider('events')]
    public function testEncodesTheFixture(string $fixture, DomainEvent $event): void
    {
        $json = self::eventFixtureJson($fixture);

        self::assertSame($json, PayloadJson::encode($event->toPayload()));
    }

    #[TestDox('A request.opened payload without carriedFrom decodes with carriedFrom null')]
    public function testDecodesRequestOpenedWithoutCarriedFrom(): void
    {
        $payload = self::eventFixturePayload('request.opened');
        unset($payload['carriedFrom']);

        self::assertEquals(self::architectureExample(), EventType::RequestOpened->decode($payload));
    }

    #[TestDox('A request.opened payload without requireApproval decodes with requireApproval false')]
    public function testDecodesRequestOpenedWithoutRequireApproval(): void
    {
        $payload = self::eventFixturePayload('request.opened-general');
        unset($payload['requireApproval']);

        self::assertEquals(new RequestOpenedEvent(null, 'Add a full-screen focus mode.', null), EventType::RequestOpened->decode($payload));
    }

    #[TestDox('A request.opened payload without title decodes with title null')]
    public function testDecodesRequestOpenedWithoutTitle(): void
    {
        $payload = self::eventFixturePayload('request.opened-titled');
        unset($payload['title']);

        self::assertEquals(new RequestOpenedEvent(null, self::TITLED_BODY, null), EventType::RequestOpened->decode($payload));
    }

    #[TestDox('A request.opened payload without type decodes with type change')]
    public function testDecodesRequestOpenedWithoutType(): void
    {
        $payload = self::eventFixturePayload('request.opened-general');
        unset($payload['type']);

        $event = EventType::RequestOpened->decode($payload);

        self::assertInstanceOf(RequestOpenedEvent::class, $event);
        self::assertSame(RequestType::Change, $event->type);
    }

    #[TestDox('A request.opened payload without group decodes with group null')]
    public function testDecodesRequestOpenedWithoutGroup(): void
    {
        $payload = self::eventFixturePayload('request.opened-carried');
        unset($payload['group']);

        $event = EventType::RequestOpened->decode($payload);

        self::assertInstanceOf(RequestOpenedEvent::class, $event);
        self::assertNull($event->group);
    }

    #[TestDox('A request.opened payload without diff decodes with diff null')]
    public function testDecodesRequestOpenedWithoutDiff(): void
    {
        $payload = self::eventFixturePayload('request.opened-suggested');
        unset($payload['diff']);

        $event = EventType::RequestOpened->decode($payload);

        self::assertInstanceOf(RequestOpenedEvent::class, $event);
        self::assertNull($event->diff);
    }

    #[TestDox('A request.suggestion_accepted payload without body decodes with body null')]
    public function testDecodesSuggestionAcceptedWithoutBody(): void
    {
        $payload = self::eventFixturePayload('request.suggestion_accepted-edited');
        unset($payload['body']);

        self::assertEquals(new RequestSuggestionAcceptedEvent(true), EventType::RequestSuggestionAccepted->decode($payload));
    }

    #[TestDox('A request.commented payload without questions decodes with no questions')]
    public function testDecodesRequestCommentedWithoutQuestions(): void
    {
        $payload = self::eventFixturePayload('request.commented');
        unset($payload['questions']);

        $event = EventType::RequestCommented->decode($payload);

        self::assertInstanceOf(RequestCommentedEvent::class, $event);
        self::assertSame([], $event->questions);
    }

    #[TestDox('A batch.submitted payload without delivery decodes with delivery null')]
    public function testDecodesBatchSubmittedWithoutDelivery(): void
    {
        $payload = self::eventFixturePayload('batch.submitted');
        unset($payload['delivery']);

        $event = EventType::BatchSubmitted->decode($payload);

        self::assertInstanceOf(BatchSubmittedEvent::class, $event);
        self::assertNull($event->delivery);
    }

    #[TestDox('A stored request.proposal_approved payload with pullRequest decodes, and encodes without it (D108)')]
    public function testDecodesProposalApprovedWithPullRequest(): void
    {
        $payload = self::eventFixturePayload('request.proposal_approved');

        $event = EventType::RequestProposalApproved->decode([...$payload, 'pullRequest' => false]);

        self::assertSame($payload, $event->toPayload());
    }

    /**
     * @return iterable<string, array{string, DomainEvent}>
     */
    public static function events(): iterable
    {
        foreach (EventType::cases() as $type) {
            yield $type->value => [$type->value, self::example($type)];
        }

        yield 'request.opened with a file anchor' => ['request.opened-file', new RequestOpenedEvent(
            Anchor::of(AnchorKind::File, RepoPath::fromString('composer.lock'), CommitSha::fromString(self::REVIEW_COMMIT), BlobSha::fromString('8c3e2a1f0b9d8c7e6f5a4b3c2d1e0f9a8b7c6d5e'), null, null, null),
            'Do not commit the lock file changes.',
            null,
        )];

        yield 'request.opened without an anchor' => ['request.opened-general', new RequestOpenedEvent(null, 'Add a full-screen focus mode.', null, requireApproval: true)];

        yield 'request.opened with a title' => ['request.opened-titled', new RequestOpenedEvent(
            null,
            self::TITLED_BODY,
            null,
            title: 'Full-screen focus mode',
        )];

        yield 'request.opened with carriedFrom' => ['request.opened-carried', new RequestOpenedEvent(
            null,
            'Extract the tax rounding into `TaxRounding`.',
            null,
            new CarriedFrom(ReviewId::fromString(self::SOURCE_REVIEW), RequestId::fromString(self::REQUEST_B)),
            group: 'Tax rounding',
        )];

        yield 'request.regrouped without a group' => ['request.regrouped-removed', new RequestRegroupedEvent(null)];

        yield 'request.suggestion_accepted with an edited text' => ['request.suggestion_accepted-edited', new RequestSuggestionAcceptedEvent(true, 'Round half cents up, also in `TaxRounding`.')];

        yield 'request.opened of a suggestion with a diff' => ['request.opened-suggested', new RequestOpenedEvent(
            null,
            'Round half cents up: use `PHP_ROUND_HALF_UP`.',
            null,
            title: 'Round half cents up',
            diff: ProposedDiff::fromString(self::SUGGESTED_DIFF),
        )];
    }

    private static function example(EventType $type): DomainEvent
    {
        return match ($type) {
            EventType::ReviewStarted => new ReviewStartedEvent('Billing refactor', RefName::fromString('main'), CommitSha::fromString(self::REVIEW_COMMIT)),
            EventType::ReviewClosed => new ReviewClosedEvent('All requests are verified.'),
            EventType::RequestOpened => self::architectureExample(),
            EventType::RequestCommented => new RequestCommentedEvent(CommentId::fromString(self::COMMENT), 'Should the rounding use HALF_EVEN?', true, null, [new CommentQuestion('Use HALF_EVEN for the tax lines?', '`TaxRounding` rounds HALF_UP today.')]),
            EventType::RequestClaimed => new RequestClaimedEvent(),
            EventType::RequestReleased => new RequestReleasedEvent('Blocked by the open tax question.'),
            EventType::CommitLinked => new CommitLinkedEvent(
                CommitSha::fromString(self::LINKED_COMMIT),
                [RequestId::fromString(self::REQUEST_A), RequestId::fromString(self::REQUEST_B)],
                'One refactoring covers both.',
                true,
                'Use Money for invoice totals',
                new \DateTimeImmutable('2026-09-29T07:44:10Z'),
            ),
            EventType::CommitUnlinked => new CommitUnlinkedEvent(CommitSha::fromString(self::LINKED_COMMIT), RequestId::fromString(self::REQUEST_B)),
            EventType::CommitFound => new CommitFoundEvent(
                CommitSha::fromString(self::PENDING_COMMIT),
                [RequestId::fromString(self::REQUEST_A)],
                'Extract TaxRounding',
                new \DateTimeImmutable('2026-09-29T08:02:31Z'),
            ),
            EventType::PullRequestLinked => new PullRequestLinkedEvent(
                PullRequestUrl::fromString('https://github.com/acme/billing/pull/42'),
                [RequestId::fromString(self::REQUEST_A), RequestId::fromString(self::REQUEST_B)],
                'One pull request for both requests.',
            ),
            EventType::PullRequestUnlinked => new PullRequestUnlinkedEvent(PullRequestUrl::fromString('https://github.com/acme/billing/pull/42'), RequestId::fromString(self::REQUEST_B)),
            EventType::RequestReadyForReview => new RequestReadyForReviewEvent('Totals use Money. Tests cover the rounding.'),
            EventType::RequestWontDo => new RequestWontDoEvent(WontDoReason::fromString('The PDF library API requires float amounts.')),
            EventType::RequestVerified => new RequestVerifiedEvent(null),
            EventType::RequestReopened => new RequestReopenedEvent('The tax line still uses float: 0.1 + 0.2 ≠ 0.3.'),
            EventType::RequestProposed => new RequestProposedEvent(
                'Extract `TaxRounding` and call it from `total()` and `tax()`.',
                ProposedDiff::fromString("diff --git a/src/Billing/InvoiceTotals.php b/src/Billing/InvoiceTotals.php\n--- a/src/Billing/InvoiceTotals.php\n+++ b/src/Billing/InvoiceTotals.php\n@@ -40 +40 @@\n-        \$sum = 0.0;\n+        \$sum = Money::zero();\n"),
            ),
            EventType::RequestProposalApproved => new RequestProposalApprovedEvent(EventId::fromString(self::PROPOSAL), null),
            EventType::RequestProposalRejected => new RequestProposalRejectedEvent(EventId::fromString(self::PROPOSAL), 'Put the export into `InvoiceTotals` itself. One class is enough.'),
            EventType::RequestPlanRequired => new RequestPlanRequiredEvent(),
            EventType::RequestPlanWaived => new RequestPlanWaivedEvent(),
            EventType::RequestSuggestionAccepted => new RequestSuggestionAcceptedEvent(true),
            EventType::RequestSuggestionDismissed => new RequestSuggestionDismissedEvent('The totals round once, by law.'),
            EventType::RequestRetitled => new RequestRetitledEvent('Show the tax rate with four decimals'),
            EventType::RequestRetyped => new RequestRetypedEvent(RequestType::Question),
            EventType::RequestRegrouped => new RequestRegroupedEvent('Logging'),
            EventType::BatchSubmitted => new BatchSubmittedEvent(
                BatchId::fromString(self::BATCH),
                'First pass over billing.',
                [RequestId::fromString(self::REQUEST_A), RequestId::fromString(self::REQUEST_B)],
                [CommentId::fromString(self::COMMENT)],
                new Delivery(Workspace::NewBranch, true),
            ),
        };
    }

    private static function architectureExample(): RequestOpenedEvent
    {
        $snapshot = ContentSnapshot::of(
            [
                '    /**',
                '     * Sum of all invoice lines.',
                '     */',
                '    public function total(): float',
                '    {',
                '        $sum = 0.0;',
                '        foreach ($this->lines as $line) {',
                '            $sum += $line->amount;',
                '        }',
                '',
                '        return $sum;',
                '    }',
            ],
            false,
            12,
            ['    }', '', ''],
            ['', '    public function tax(): float', '    {'],
            'sha256:4cd0f94b186ef4903963fa0397ae6175cd9f82d31d4512d8e9b67a2b3a0142f9',
        );

        return new RequestOpenedEvent(
            Anchor::of(
                AnchorKind::Symbol,
                RepoPath::fromString('src/Billing/InvoiceTotals.php'),
                CommitSha::fromString(self::REVIEW_COMMIT),
                BlobSha::fromString('3b18e512dba79e4c8300dd08aeb37f8e728b8dad'),
                LineRange::of(38, 49),
                SymbolRef::of('php', SymbolKind::Method, 'App\Billing\InvoiceTotals::total()'),
                $snapshot,
            ),
            'Use `Money` instead of `float` for totals.',
            BatchId::fromString(self::BATCH),
        );
    }
}
