<?php

declare(strict_types=1);

namespace App\Controller\Api\Input;

use App\Application\Query\IssueThreadFilter;
use App\Domain\Error\InvalidInput;
use App\Domain\Identity\IssueEntryId;
use App\Domain\Issue\CommentLabel;
use App\Domain\Issue\IssueEntryKind;
use App\Http\CommaList;
use App\Http\QueryInput;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The query of I2. `fields`, `label`, and `kind` are comma-separated lists, docs/specs/README.md section 2.1.
 */
final readonly class IssueDetailQuery implements QueryInput
{
    /**
     * @param string|null  $fields        Null: the whole issue. Else the parts of {@see \App\Application\Query\IssuePart}
     * @param list<string> $notesSections `notesSections[]`, because a heading can hold a comma
     */
    public function __construct(
        public bool $history = false,
        #[Assert\Charset('UTF-8')]
        public ?string $fields = null,
        #[Assert\Count(max: 50)]
        #[Assert\All([new Assert\Type('string'), new Assert\Charset('UTF-8'), new Assert\Length(max: 1000)])]
        public array $notesSections = [],
        #[Assert\Charset('UTF-8')]
        public ?string $label = null,
        #[Assert\Charset('UTF-8')]
        public ?string $kind = null,
        #[Assert\Charset('UTF-8')]
        public ?string $since = null,
        #[Assert\Range(min: 1, max: 200)]
        public ?int $limit = null,
        public bool $bodies = true,
    ) {
    }

    /**
     * @throws InvalidInput An unknown value in a list, or a malformed `since`
     */
    public function threadFilter(): IssueThreadFilter
    {
        return new IssueThreadFilter(
            $this->history,
            CommaList::enums($this->label, CommentLabel::class, 'label'),
            CommaList::enums($this->kind, IssueEntryKind::class, 'kind'),
            null === $this->since ? null : IssueEntryId::fromString($this->since, 'since'),
            $this->limit,
            $this->bodies,
        );
    }
}
