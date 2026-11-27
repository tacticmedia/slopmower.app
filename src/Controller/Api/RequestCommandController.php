<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Application\Query\RequestQuery;
use App\Application\RequestCommands;
use App\Controller\Api\Input\AcceptSuggestionInput;
use App\Controller\Api\Input\ApproveProposalInput;
use App\Controller\Api\Input\CommentInput;
use App\Controller\Api\Input\DismissSuggestionInput;
use App\Controller\Api\Input\GroupInput;
use App\Controller\Api\Input\OptionalNoteInput;
use App\Controller\Api\Input\PlanRequirementInput;
use App\Controller\Api\Input\RequiredNoteInput;
use App\Controller\Api\Input\TitleInput;
use App\Controller\Api\Input\TypeInput;
use App\Controller\Api\Input\WontDoInput;
use App\Domain\Event\RecordedEvent;
use App\Domain\Identity\EventId;
use App\Domain\Request\Command\AcceptSuggestion;
use App\Domain\Request\Command\ApproveProposal;
use App\Domain\Request\Command\DismissSuggestion;
use App\Domain\Request\Command\MarkWontDo;
use App\Domain\Request\Command\Release;
use App\Domain\Request\Command\Reopen;
use App\Domain\Request\Command\Reply;
use App\Domain\Request\Command\SetGroup;
use App\Domain\Request\Command\SetPlanRequirement;
use App\Domain\Request\Command\SetTitle;
use App\Domain\Request\Command\SetType;
use App\Domain\Request\Command\Verify;
use App\Entity\ChangeRequest;
use App\Entity\User;
use App\Security\CurrentActor;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;

/**
 * Q4, Q6, Q11 to Q13, Q15, Q18, and Q21 to Q25 of docs/specs/rest-api-requests.md section 3.
 */
#[Route('/api/v1/requests/{requestId}', name: 'api_request_')]
final class RequestCommandController extends AbstractController
{
    public function __construct(
        private readonly RequestCommands $commands,
        private readonly RequestQuery $requests,
        private readonly CurrentActor $currentActor,
    ) {
    }

    #[Route('/comments', name: 'comment', methods: ['POST'])]
    public function comment(
        #[MapEntity(id: 'requestId')] ChangeRequest $request,
        #[MapRequestPayload(acceptFormat: 'json')] CommentInput $input,
    ): JsonResponse {
        \assert(null !== $input->body);

        return $this->result($request, $this->commands->execute(new Reply($request->getId(), $input->body, $input->question ?? false, questions: $input->questions ?? []), $this->currentActor->get()), Response::HTTP_CREATED);
    }

    /**
     * "Unassign" for a user.
     */
    #[Route('/release', name: 'release', methods: ['POST'])]
    public function release(
        #[MapEntity(id: 'requestId')] ChangeRequest $request,
        #[MapRequestPayload(acceptFormat: 'json')] OptionalNoteInput $input = new OptionalNoteInput(),
    ): JsonResponse {
        return $this->result($request, $this->commands->execute(new Release($request->getId(), $input->note), $this->currentActor->get()));
    }

    #[Route('/wont-do', name: 'wont_do', methods: ['POST'])]
    public function wontDo(
        #[MapEntity(id: 'requestId')] ChangeRequest $request,
        #[MapRequestPayload(acceptFormat: 'json')] WontDoInput $input,
    ): JsonResponse {
        \assert(null !== $input->reason);

        return $this->result($request, $this->commands->execute(new MarkWontDo($request->getId(), $input->reason), $this->currentActor->get()));
    }

    #[Route('/verify', name: 'verify', methods: ['POST'])]
    #[IsGranted(User::ROLE, message: CurrentActor::SESSION_ONLY)]
    public function verify(
        #[MapEntity(id: 'requestId')] ChangeRequest $request,
        #[MapRequestPayload(acceptFormat: 'json')] OptionalNoteInput $input = new OptionalNoteInput(),
    ): JsonResponse {
        return $this->result($request, $this->commands->execute(new Verify($request->getId(), $input->note), $this->currentActor->get()));
    }

    #[Route('/reopen', name: 'reopen', methods: ['POST'])]
    #[IsGranted(User::ROLE, message: CurrentActor::SESSION_ONLY)]
    public function reopen(
        #[MapEntity(id: 'requestId')] ChangeRequest $request,
        #[MapRequestPayload(acceptFormat: 'json')] RequiredNoteInput $input,
    ): JsonResponse {
        \assert(null !== $input->note);

        return $this->result($request, $this->commands->execute(new Reopen($request->getId(), $input->note), $this->currentActor->get()));
    }

    #[Route('/approve-proposal', name: 'approve_proposal', methods: ['POST'])]
    #[IsGranted(User::ROLE, message: CurrentActor::SESSION_ONLY)]
    public function approveProposal(
        #[MapEntity(id: 'requestId')] ChangeRequest $request,
        #[MapRequestPayload(acceptFormat: 'json')] ApproveProposalInput $input,
    ): JsonResponse {
        \assert(null !== $input->proposalEventId);

        $command = new ApproveProposal($request->getId(), EventId::fromString($input->proposalEventId), $input->note);

        return $this->result($request, $this->commands->execute($command, $this->currentActor->get()));
    }

    #[Route('/plan-requirement', name: 'plan_requirement', methods: ['POST'])]
    #[IsGranted(User::ROLE, message: CurrentActor::SESSION_ONLY)]
    public function setPlanRequirement(
        #[MapEntity(id: 'requestId')] ChangeRequest $request,
        #[MapRequestPayload(acceptFormat: 'json')] PlanRequirementInput $input,
    ): JsonResponse {
        \assert(null !== $input->requireApproval);
        $command = new SetPlanRequirement($request->getId(), $input->requireApproval);

        return $this->result($request, $this->commands->execute($command, $this->currentActor->get()));
    }

    #[Route('/accept-suggestion', name: 'accept_suggestion', methods: ['POST'])]
    #[IsGranted(User::ROLE, message: CurrentActor::SESSION_ONLY)]
    public function acceptSuggestion(
        #[MapEntity(id: 'requestId')] ChangeRequest $request,
        #[MapRequestPayload(acceptFormat: 'json')] AcceptSuggestionInput $input = new AcceptSuggestionInput(),
    ): JsonResponse {
        $command = new AcceptSuggestion($request->getId(), $input->requireApproval, $input->body);

        return $this->result($request, $this->commands->execute($command, $this->currentActor->get()));
    }

    #[Route('/dismiss-suggestion', name: 'dismiss_suggestion', methods: ['POST'])]
    #[IsGranted(User::ROLE, message: CurrentActor::SESSION_ONLY)]
    public function dismissSuggestion(
        #[MapEntity(id: 'requestId')] ChangeRequest $request,
        #[MapRequestPayload(acceptFormat: 'json')] DismissSuggestionInput $input = new DismissSuggestionInput(),
    ): JsonResponse {
        $command = new DismissSuggestion($request->getId(), $input->note);

        return $this->result($request, $this->commands->execute($command, $this->currentActor->get()));
    }

    #[Route('/title', name: 'title', methods: ['POST'])]
    public function setTitle(
        #[MapEntity(id: 'requestId')] ChangeRequest $request,
        #[MapRequestPayload(acceptFormat: 'json')] TitleInput $input,
    ): JsonResponse {
        \assert(null !== $input->title);

        return $this->result($request, $this->commands->execute(new SetTitle($request->getId(), $input->title), $this->currentActor->get()));
    }

    #[Route('/type', name: 'type', methods: ['POST'])]
    #[IsGranted(User::ROLE, message: CurrentActor::SESSION_ONLY)]
    public function setType(
        #[MapEntity(id: 'requestId')] ChangeRequest $request,
        #[MapRequestPayload(acceptFormat: 'json')] TypeInput $input,
    ): JsonResponse {
        \assert(null !== $input->type);

        return $this->result($request, $this->commands->execute(new SetType($request->getId(), $input->type), $this->currentActor->get()));
    }

    #[Route('/group', name: 'group', methods: ['POST'])]
    #[IsGranted(User::ROLE, message: CurrentActor::SESSION_ONLY)]
    public function setGroup(
        #[MapEntity(id: 'requestId')] ChangeRequest $request,
        #[MapRequestPayload(acceptFormat: 'json', serializationContext: [AbstractNormalizer::REQUIRE_ALL_PROPERTIES => true])] GroupInput $input,
    ): JsonResponse {
        return $this->result($request, $this->commands->execute(new SetGroup($request->getId(), $input->group), $this->currentActor->get()));
    }

    /**
     * @param list<RecordedEvent> $events The events that the command wrote
     */
    private function result(ChangeRequest $request, array $events, int $status = Response::HTTP_OK): JsonResponse
    {
        return $this->json($this->requests->commandResult($request->getId(), $this->currentActor->get(), $events), $status);
    }
}
