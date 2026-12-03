<?php

declare(strict_types=1);

namespace App\Http;

use App\Domain\Error\InvalidInput;

/**
 * A comma-separated list of a query, docs/specs/README.md section 2.1.
 */
final class CommaList
{
    /**
     * @template T of \BackedEnum
     *
     * @param class-string<T> $enum
     *
     * @return list<T> Empty for null and for ''
     *
     * @throws InvalidInput An unknown value, on $field
     */
    public static function enums(?string $list, string $enum, string $field): array
    {
        if (null === $list || '' === $list) {
            return [];
        }

        return array_map(
            static fn (string $value): \BackedEnum => $enum::tryFrom($value) ?? throw InvalidInput::field($field, "Holds the unknown value \"{$value}\"."),
            explode(',', $list),
        );
    }
}
