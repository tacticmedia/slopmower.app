<?php

declare(strict_types=1);

namespace App\Controller\Api\Input;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * inputs.schema.json#/$defs/AcceptSuggestionInput.
 */
final readonly class AcceptSuggestionInput
{
    /**
     * @param bool|null   $requireApproval Null keeps the current value
     * @param string|null $body            Null keeps the text of the agent
     */
    public function __construct(
        public ?bool $requireApproval = null,
        #[Assert\Length(max: 65536)]
        public ?string $body = null,
    ) {
    }
}
