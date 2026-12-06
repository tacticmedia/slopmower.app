<?php

declare(strict_types=1);

namespace App\Mcp\Result;

use App\Application\Query\LinkPullRequestResult;
use App\Domain\Identity\EventId;
use App\Domain\Request\PullRequestUrl;

/**
 * `request-write-result.schema.json#/$defs/LinkPullRequestWriteResult` (D160).
 */
final readonly class LinkPullRequestWriteResult
{
    /**
     * @param list<RequestWriteState> $requests
     * @param list<EventId>           $eventIds
     */
    public function __construct(
        public PullRequestUrl $url,
        public array $requests,
        public array $eventIds,
    ) {
    }

    public static function of(LinkPullRequestResult $result): self
    {
        return new self($result->url, array_map(RequestWriteState::of(...), $result->requests), RequestWriteResult::eventIdsOf($result->events));
    }
}
