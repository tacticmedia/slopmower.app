<?php

declare(strict_types=1);

namespace App\Mcp\Result;

use App\Application\Query\EventView;
use App\Application\Query\RequestCommandResult;
use App\Domain\Identity\EventId;
use App\Domain\Identity\RequestId;
use App\Domain\Request\Action;
use App\Domain\Request\Awaiting;
use App\Domain\Request\ProposalState;
use App\Domain\Request\RequestStatus;
use App\Domain\Request\RequestType;

/**
 * `request-write-result.schema.json`: a request write tool returns no text that the call sent (D160).
 */
final readonly class RequestWriteResult
{
    /**
     * @param array{eventId: EventId, state: ProposalState}|null $proposal
     * @param list<Action>                                       $allowedActions
     * @param list<EventId>                                      $eventIds
     */
    public function __construct(
        public RequestId $id,
        public RequestStatus $status,
        public Awaiting $awaiting,
        public RequestType $type,
        public ?string $group,
        public bool $requireApproval,
        public ?array $proposal,
        public array $allowedActions,
        public array $eventIds,
    ) {
    }

    public static function of(RequestCommandResult $result): self
    {
        $state = $result->request->state;

        return new self(
            $state->id,
            $state->status,
            $result->request->request->getAwaiting(),
            $state->type,
            $state->group,
            $state->requireApproval,
            null === $state->proposal ? null : ['eventId' => $state->proposal->eventId, 'state' => $state->proposal->state],
            $result->allowedActions,
            self::eventIdsOf($result->events),
        );
    }

    /**
     * @param list<EventView> $events
     *
     * @return list<EventId>
     */
    public static function eventIdsOf(array $events): array
    {
        return array_map(static fn (EventView $view): EventId => $view->event->id, $events);
    }
}
