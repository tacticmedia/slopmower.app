<?php

declare(strict_types=1);

namespace App\Domain\Event;

use App\Domain\Event\Codec\PayloadReader;

final readonly class RequestRegroupedEvent implements DomainEvent
{
    public function __construct(public ?string $group)
    {
    }

    public static function type(): EventType
    {
        return EventType::RequestRegrouped;
    }

    public function toPayload(): array
    {
        return ['group' => $this->group];
    }

    public static function fromPayload(array $payload): self
    {
        return new self(PayloadReader::of($payload)->nullableString('group'));
    }
}
