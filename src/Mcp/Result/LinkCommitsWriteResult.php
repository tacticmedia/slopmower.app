<?php

declare(strict_types=1);

namespace App\Mcp\Result;

use App\Application\Query\LinkCommitsResult;
use App\Domain\Git\CommitSha;
use App\Domain\Identity\EventId;
use App\Domain\Request\CommitLinkState;

/**
 * `request-write-result.schema.json#/$defs/LinkCommitsWriteResult` (D160).
 */
final readonly class LinkCommitsWriteResult
{
    /**
     * @param list<RequestWriteState> $requests
     * @param list<EventId>           $eventIds
     */
    public function __construct(
        public CommitSha $commitSha,
        public CommitLinkState $state,
        public array $requests,
        public array $eventIds,
    ) {
    }

    public static function of(LinkCommitsResult $result): self
    {
        return new self($result->commitSha, $result->state, array_map(RequestWriteState::of(...), $result->requests), RequestWriteResult::eventIdsOf($result->events));
    }
}
