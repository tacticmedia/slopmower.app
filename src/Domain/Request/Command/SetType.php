<?php

declare(strict_types=1);

namespace App\Domain\Request\Command;

use App\Domain\Identity\RequestId;
use App\Domain\Request\RequestType;

final readonly class SetType implements EventOnlyCommand
{
    public function __construct(
        public RequestId $requestId,
        public RequestType $type,
    ) {
    }

    public function requestIds(): array
    {
        return [$this->requestId];
    }
}
