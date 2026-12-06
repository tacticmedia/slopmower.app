<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Application\GitHubRepositoriesLock;
use App\Application\Query\IssueQuery;
use App\Controller\Api\Input\CreateProjectInput;
use App\Controller\Api\Input\ProjectListQuery;
use App\Controller\Api\Input\UpdateProjectInput;
use App\Domain\Actor\Actor;
use App\Domain\Error\InvalidInput;
use App\Domain\Error\NotFound;
use App\Domain\Identity\RepositoryId;
use App\Domain\Issue\ApprovalMode;
use App\Domain\Issue\IssueField;
use App\Domain\Issue\IssueKey;
use App\Entity\IssueEntry;
use App\Entity\Project;
use App\Entity\User;
use App\Repository\RepositoryRepository;
use App\Security\CurrentActor;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Clock\ClockInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * P1 to P3 of docs/specs/rest-api-issues.md. Only a session creates and changes a project, so no agent sets the
 * approval mode that binds it.
 */
#[Route('/api/v1/projects', name: 'api_project_')]
final class ProjectController extends AbstractController
{
    public function __construct(private readonly IssueQuery $issues, private readonly EntityManagerInterface $entityManager)
    {
    }

    #[Route('', name: 'list', methods: ['GET'])]
    public function list(
        #[MapQueryString(validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)]
        ProjectListQuery $query = new ProjectListQuery(),
    ): JsonResponse {
        return $this->json($this->issues->projects($query->limit, $query->cursor));
    }

    /**
     * Of two concurrent creates with one key, the unique index lets one insert.
     */
    #[Route('', name: 'create', methods: ['POST'])]
    #[IsGranted(User::ROLE, message: CurrentActor::SESSION_ONLY)]
    public function create(
        #[MapRequestPayload(acceptFormat: 'json')] CreateProjectInput $input,
        CurrentActor $currentActor,
        ManagerRegistry $doctrine,
        ClockInterface $clock,
    ): JsonResponse {
        \assert(null !== $input->key && null !== $input->name && null !== $input->approvalMode);
        $taken = InvalidInput::field('key', "The project {$input->key} exists already.");

        if (null !== $this->entityManager->getRepository(Project::class)->findOneBy(['key' => $input->key])) {
            throw $taken;
        }

        $project = new Project($currentActor->sessionUser()->getTenantId(), $input->key, trim($input->name), $input->approvalMode, $clock->now());
        $project->setApprovalGuidelines($input->approvalGuidelines);
        $this->entityManager->persist($project);

        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException) {
            // The failed flush closed the entity manager.
            $doctrine->resetManager();

            throw $taken;
        }

        return $this->json($this->issues->projectView($project), Response::HTTP_CREATED, ['Location' => $this->generateUrl('api_project_update', ['projectKey' => $project->getKey()])]);
    }

    /**
     * Every check runs before the first change: the 404 of each ID, then the 422 of a repository of another project
     * (docs/specs/README.md section 4). Under the tenant lock, the later of two saves that add one repository sees the
     * earlier one.
     */
    #[Route('/{projectKey}', name: 'update', requirements: ['projectKey' => IssueKey::PROJECT_KEY_REQUIREMENT], methods: ['PATCH'])]
    #[IsGranted(User::ROLE, message: CurrentActor::SESSION_ONLY)]
    public function update(
        #[MapEntity(mapping: ['projectKey' => 'key'])] Project $project,
        #[MapRequestPayload(acceptFormat: 'json')] UpdateProjectInput $input,
        RepositoryRepository $repositories,
        GitHubRepositoriesLock $repositoriesLock,
        CurrentActor $currentActor,
        ClockInterface $clock,
    ): JsonResponse {
        $project = $repositoriesLock->run($project->getTenantId(), function () use ($project, $input, $repositories, $currentActor, $clock): Project {
            // The locked read refreshes the project, so it comes before any change of it. The lock also orders the
            // numbers of the entries of storeApprovals().
            $formerMode = $this->issues->project($project->getKey(), LockMode::PESSIMISTIC_WRITE)->getApprovalMode();

            if (null !== $input->repositoryIds) {
                $members = [];

                foreach ($input->repositoryIds as $id) {
                    $repository = $repositories->find(RepositoryId::fromString($id, 'repositoryIds')) ?? throw new NotFound('The repository does not exist.');
                    $members[$repository->getId()->toString()] = $repository;
                }

                foreach ($members as $repository) {
                    $owner = $repository->getProject();

                    if (null !== $owner && !$owner->getId()->equals($project->getId())) {
                        throw InvalidInput::field('repositoryIds', "The repository {$repository->getName()->toString()} belongs to the project {$owner->getName()}.");
                    }
                }

                foreach ($repositories->findBy(['project' => $project]) as $member) {
                    $member->assignProject(null);
                }

                foreach ($members as $repository) {
                    $repository->assignProject($project);
                }
            }

            if (null !== $input->name) {
                $project->rename(trim($input->name));
            }

            if (null !== $input->approvalMode) {
                if (ApprovalMode::ByIssue === $input->approvalMode && ApprovalMode::ByIssue !== $formerMode) {
                    $this->storeApprovals($project, $formerMode, $currentActor->get(), new \DateTimeImmutable('@'.$clock->now()->getTimestamp()));
                }

                $project->setApprovalMode($input->approvalMode);
            }

            if (null !== $input->approvalGuidelines) {
                $project->setApprovalGuidelines($input->approvalGuidelines);
            }

            if (null !== $input->notMaterialApproval) {
                $project->setNotMaterialApproval($input->notMaterialApproval);
            }

            if (null !== $input->unsureApproval) {
                $project->setUnsureApproval($input->unsureApproval);
            }

            if (null !== $input->yoloMode) {
                $project->setYoloMode($input->yoloMode);
            }

            return $project;
        }) ?? throw new NotFound();

        return $this->json($this->issues->projectView($project));
    }

    /**
     * D163: a project that takes by_issue stores on each open issue without an approval the one that its former mode
     * gave. The caller holds the row lock of the project.
     */
    private function storeApprovals(Project $project, ApprovalMode $former, Actor $actor, \DateTimeImmutable $now): void
    {
        foreach ($this->issues->openWithoutApproval($project) as $issue) {
            $issue->setApproval($former, $now);
            $this->entityManager->persist(IssueEntry::fieldChanged($issue, $actor, null, IssueField::Approval, null, $former->value, $now));
        }
    }
}
