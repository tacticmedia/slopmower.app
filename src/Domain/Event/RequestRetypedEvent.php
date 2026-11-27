<?php

declare(strict_types=1);

namespace App\Domain\Event;

use App\Domain\Event\Codec\PayloadReader;
use App\Domain\Request\RequestType;

final readonly class RequestRetypedEvent implements DomainEvent
{
    public function __construct(public RequestType $type)
    {
    }

    public static function type(): EventType
    {
        return EventType::RequestRetyped;
    }

    public function toPayload(): array
    {
        return ['type' => $this->type->value];
    }

    public static function fromPayload(array $payload): self
    {
        return new self(PayloadReader::of($payload)->enum('type', RequestType::class));
    }
}
