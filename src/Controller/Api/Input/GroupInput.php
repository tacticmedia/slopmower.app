<?php

declare(strict_types=1);

namespace App\Controller\Api\Input;

/**
 * inputs.schema.json#/$defs/GroupInput. `group` is required, and null removes the group.
 */
final readonly class GroupInput
{
    public function __construct(
        #[RequestGroup]
        public ?string $group,
    ) {
    }
}
