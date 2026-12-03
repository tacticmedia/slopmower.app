<?php

declare(strict_types=1);

namespace App\Controller\Api\Input;

use App\Domain\Issue\ApprovalMode;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * inputs.schema.json#/$defs/UpdateProjectInput.
 */
final readonly class UpdateProjectInput
{
    /**
     * @param list<string>|null $repositoryIds
     */
    public function __construct(
        #[Assert\NotBlank(allowNull: true, normalizer: 'trim')]
        #[Assert\Length(max: 255, normalizer: 'trim')]
        public ?string $name = null,
        public ?ApprovalMode $approvalMode = null,
        #[Assert\Length(max: 10000)]
        public ?string $approvalGuidelines = null,
        #[Assert\NotEqualTo(ApprovalMode::ByIssue, message: 'Must be user, agent_review, or self.')]
        public ?ApprovalMode $notMaterialApproval = null,
        #[Assert\NotEqualTo(ApprovalMode::ByIssue, message: 'Must be user, agent_review, or self.')]
        public ?ApprovalMode $unsureApproval = null,
        public ?bool $yoloMode = null,
        #[Assert\Count(max: 500)]
        #[Assert\All([new Assert\NotNull(), new Assert\Ulid()])]
        public ?array $repositoryIds = null,
    ) {
    }
}
