<?php

declare(strict_types=1);

namespace App\Controller\Api\Input;

use App\Domain\Request\RequestType;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * inputs.schema.json#/$defs/TypeInput.
 */
final readonly class TypeInput
{
    public function __construct(
        #[Assert\NotNull]
        public ?RequestType $type = null,
    ) {
    }
}
