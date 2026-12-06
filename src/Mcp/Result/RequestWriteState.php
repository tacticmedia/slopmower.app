<?php

declare(strict_types=1);

namespace App\Mcp\Result;

use App\Application\Query\RequestSummaryView;
use App\Domain\Identity\RequestId;
use App\Domain\Request\Awaiting;
use App\Domain\Request\RequestStatus;

/**
 * `request-write-result.schema.json#/$defs/RequestWriteState`.
 */
final readonly class RequestWriteState
{
    public function __construct(
        public RequestId $id,
        public RequestStatus $status,
        public Awaiting $awaiting,
    ) {
    }

    public static function of(RequestSummaryView $summary): self
    {
        return new self($summary->state->id, $summary->state->status, $summary->request->getAwaiting());
    }
}
