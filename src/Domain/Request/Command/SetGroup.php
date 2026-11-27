<?php

declare(strict_types=1);

namespace App\Domain\Request\Command;

use App\Domain\Identity\RequestId;

final readonly class SetGroup implements EventOnlyCommand
{
    public function __construct(
        public RequestId $requestId,
        public ?string $group,
    ) {
    }

    public function requestIds(): array
    {
        return [$this->requestId];
    }
}
