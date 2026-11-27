<?php

declare(strict_types=1);

namespace App\Domain\Event;

use App\Domain\Event\Codec\PayloadReader;

final readonly class RequestSuggestionAcceptedEvent implements DomainEvent
{
    /**
     * @param bool        $requireApproval The value after the accept
     * @param string|null $body            The text of the request that the user edited, null for the text of the agent
     */
    public function __construct(
        public bool $requireApproval,
        public ?string $body = null,
    ) {
    }

    public static function type(): EventType
    {
        return EventType::RequestSuggestionAccepted;
    }

    public function toPayload(): array
    {
        return ['requireApproval' => $this->requireApproval, 'body' => $this->body];
    }

    public static function fromPayload(array $payload): self
    {
        $reader = PayloadReader::of($payload);

        return new self($reader->bool('requireApproval'), $reader->nullableString('body'));
    }
}
