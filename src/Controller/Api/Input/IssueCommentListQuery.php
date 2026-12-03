<?php

declare(strict_types=1);

namespace App\Controller\Api\Input;

use App\Http\QueryInput;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The query of I5. `label` is a comma-separated list, docs/specs/README.md section 2.1.
 */
final readonly class IssueCommentListQuery implements QueryInput
{
    public function __construct(
        #[Assert\Charset('UTF-8')]
        public ?string $issue = null,
        #[Assert\Charset('UTF-8')]
        public ?string $label = null,
        #[Assert\Range(min: 1, max: 200)]
        public int $limit = 50,
        #[Assert\Charset('UTF-8')]
        public ?string $cursor = null,
        #[Assert\Charset('UTF-8')]
        public ?string $since = null,
        public bool $bodies = true,
    ) {
    }
}
