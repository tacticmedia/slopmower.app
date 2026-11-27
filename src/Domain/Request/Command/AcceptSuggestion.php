<?php

declare(strict_types=1);

namespace App\Domain\Request\Command;

use App\Domain\Identity\RequestId;

final readonly class AcceptSuggestion implements EventOnlyCommand
{
    /**
     * @param bool|null   $requireApproval Null keeps the current value
     * @param string|null $body            Null keeps the text of the agent
     */
    public function __construct(
        public RequestId $requestId,
        public ?bool $requireApproval = null,
        public ?string $body = null,
    ) {
    }

    public function requestIds(): array
    {
        return [$this->requestId];
    }
}
