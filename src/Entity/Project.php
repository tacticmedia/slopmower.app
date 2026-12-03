<?php

declare(strict_types=1);

namespace App\Entity;

use App\Domain\Identity\ProjectId;
use App\Domain\Identity\TenantId;
use App\Domain\Issue\ApprovalMode;
use App\Domain\Issue\IssueKey;
use App\Domain\Issue\Material;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A project of the issue tracker (D116). Its key never changes, because the issue keys hold it.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_project_key', columns: ['tenant_id', 'key'])]
class Project implements TenantOwned
{
    #[ORM\Id]
    #[ORM\Column(type: ProjectId::class)]
    private ProjectId $id;

    #[ORM\Column(type: TenantId::class)]
    private TenantId $tenantId;

    #[ORM\Column(length: 10)]
    private string $key;

    #[ORM\Column]
    private string $name;

    #[ORM\Column(enumType: ApprovalMode::class)]
    private ApprovalMode $approvalMode;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $approvalGuidelines = null;

    /** D158: the approval of a new issue that an agent states as not material. Never by_issue. */
    #[ORM\Column(enumType: ApprovalMode::class, options: ['default' => 'agent_review'])]
    private ApprovalMode $notMaterialApproval = ApprovalMode::AgentReview;

    /** D158: the approval of a new issue when the agent is not sure. Never by_issue. */
    #[ORM\Column(enumType: ApprovalMode::class, options: ['default' => 'agent_review'])]
    private ApprovalMode $unsureApproval = ApprovalMode::AgentReview;

    /** D148: the agents of the project use the YOLO features. */
    #[ORM\Column(options: ['default' => false])]
    private bool $yoloMode = false;

    #[ORM\Column]
    private int $nextIssueNumber = 1;

    /** The number of the newest entry of the threads of its issues (D128). */
    #[ORM\Column(options: ['default' => 0])]
    private int $entrySeq = 0;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(TenantId $tenantId, string $key, string $name, ApprovalMode $approvalMode, \DateTimeImmutable $createdAt)
    {
        if (1 !== preg_match(IssueKey::PROJECT_KEY_PATTERN, $key)) {
            throw new \InvalidArgumentException("The project key {$key} does not have 2 to 10 upper-case letters.");
        }

        $this->id = ProjectId::generate();
        $this->tenantId = $tenantId;
        $this->key = $key;
        $this->name = $name;
        $this->approvalMode = $approvalMode;
        $this->createdAt = $createdAt;
    }

    public function getId(): ProjectId
    {
        return $this->id;
    }

    public function getTenantId(): TenantId
    {
        return $this->tenantId;
    }

    public function getKey(): string
    {
        return $this->key;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getApprovalMode(): ApprovalMode
    {
        return $this->approvalMode;
    }

    public function getApprovalGuidelines(): ?string
    {
        return $this->approvalGuidelines;
    }

    public function getNotMaterialApproval(): ApprovalMode
    {
        return $this->notMaterialApproval;
    }

    public function setNotMaterialApproval(ApprovalMode $approval): void
    {
        $this->notMaterialApproval = $approval;
    }

    public function getUnsureApproval(): ApprovalMode
    {
        return $this->unsureApproval;
    }

    public function setUnsureApproval(ApprovalMode $approval): void
    {
        $this->unsureApproval = $approval;
    }

    /**
     * The approval of a new issue of an agent in `by_issue` (D158). A material issue needs the user.
     */
    public function approvalFor(Material $material): ApprovalMode
    {
        return match ($material) {
            Material::Yes => ApprovalMode::User,
            Material::No => $this->notMaterialApproval,
            Material::Unsure => $this->unsureApproval,
        };
    }

    public function isYoloMode(): bool
    {
        return $this->yoloMode;
    }

    public function setYoloMode(bool $yoloMode): void
    {
        $this->yoloMode = $yoloMode;
    }

    public function rename(string $name): void
    {
        $this->name = $name;
    }

    public function setApprovalMode(ApprovalMode $approvalMode): void
    {
        $this->approvalMode = $approvalMode;
    }

    /**
     * Whitespace only removes them.
     */
    public function setApprovalGuidelines(?string $approvalGuidelines): void
    {
        $this->approvalGuidelines = '' === trim($approvalGuidelines ?? '') ? null : $approvalGuidelines;
    }

    /**
     * Call it under the row lock of the project, so two issues never get one number.
     */
    public function takeIssueNumber(): int
    {
        return $this->nextIssueNumber++;
    }

    /**
     * {@see IssueEntry} takes it. Call it under the row lock of the project, so the numbers follow the commit order.
     */
    public function takeEntrySeq(): int
    {
        return ++$this->entrySeq;
    }

    public function getEntrySeq(): int
    {
        return $this->entrySeq;
    }
}
