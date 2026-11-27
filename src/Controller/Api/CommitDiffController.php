<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Anchoring\Locator;
use App\Application\FetchRepository;
use App\Application\Query\CommitDiffFileView;
use App\Application\Query\CommitDiffView;
use App\Application\Query\LocationView;
use App\Domain\Error\CommitNotFound;
use App\Domain\Error\InvalidInput;
use App\Domain\Error\NotFound;
use App\Domain\Git\CommitSha;
use App\Domain\Git\RepoPath;
use App\Domain\Location\LocationTarget;
use App\Domain\Request\CommitLinkState;
use App\Domain\Request\CommitsNotAvailable;
use App\Entity\ChangeRequest;
use App\Git\ChangedFile;
use App\Git\CodeReader;
use App\Git\TreeEntry;
use App\Repository\CommitLinkRepository;
use App\Repository\ReviewEventRepository;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Q9 of docs/specs/rest-api-requests.md section 2.
 */
final class CommitDiffController extends AbstractController
{
    public const int MAX_FILES = 300;

    #[Route('/api/v1/requests/{requestId}/commits/{commitSha}', name: 'api_request_commit_diff', methods: ['GET'])]
    public function __invoke(
        #[MapEntity(id: 'requestId')] ChangeRequest $request,
        string $commitSha,
        CommitLinkRepository $links,
        FetchRepository $fetchRepository,
        ReviewEventRepository $events,
        Locator $locator,
    ): JsonResponse {
        $sha = CommitSha::fromString($commitSha);
        $link = $links->findOneBy(['request' => $request, 'commitSha' => $sha]) ?? throw new NotFound('The commit is not linked to this request.');

        if (CommitLinkState::Pending === $link->getState()) {
            throw new CommitsNotAvailable([$sha]);
        }

        $review = $request->getReview();
        $repository = $review->getRepository();
        $reader = $fetchRepository->readyReader($repository->getId());

        try {
            $commit = $reader->commitDetails($sha);
        } catch (CommitNotFound) {
            // An available link whose commit left the clone.
            throw new CommitsNotAvailable([$sha]);
        }

        $anchor = $request->getState()->anchor;
        $openedEventId = $events->findOpenedEventIds($review->getId())[$request->getId()->toString()] ?? null;
        $location = null === $openedEventId || null === $anchor ? null : $locator->locate($repository, $openedEventId, $anchor, $commit->sha);
        $locatedPath = $location?->path?->toString();
        $anchorPath = $anchor?->path->toString();
        $changeCount = 0;

        // Files that touch the anchor come first, so the cut at MAX_FILES keeps them. A path that a RepoPath rejects is
        // left out, because the schema cannot carry it.
        $changes = $reader->changedFiles($commit->parentSha, $commit->sha, static function (array $changes) use (&$changeCount, $locatedPath, $anchorPath): array {
            $changeCount = \count($changes);
            $listed = array_filter($changes, self::hasRepoPaths(...));
            usort($listed, static fn (ChangedFile $first, ChangedFile $second): int => self::touchesAnchor($second, $locatedPath, $anchorPath) <=> self::touchesAnchor($first, $locatedPath, $anchorPath));

            return \array_slice($listed, 0, self::MAX_FILES);
        });
        $files = self::files($reader, $changes, $locatedPath, $anchorPath);

        return $this->json(new CommitDiffView(
            $request->getId(),
            $commit,
            null === $location ? null : LocationView::of(LocationTarget::LinkedCommit, $location),
            $files,
            // Also true when a path that a RepoPath rejects is left out.
            $changeCount > \count($files),
        ));
    }

    /**
     * @param list<ChangedFile> $changes     With paths that a RepoPath accepts
     * @param string|null       $locatedPath Null for a null or orphaned location: then the anchor path decides
     * @param string|null       $anchorPath  Null for a general request, which touches no file
     *
     * @return list<CommitDiffFileView>
     */
    private static function files(CodeReader $reader, array $changes, ?string $locatedPath, ?string $anchorPath): array
    {
        $objectIds = array_merge(...array_map(static fn (ChangedFile $change): array => array_filter([$change->oldObjectId, $change->newObjectId]), $changes));
        $sizesBytes = $reader->objectSizes(array_values(array_unique($objectIds)));

        return array_map(static function (ChangedFile $change) use ($sizesBytes, $locatedPath, $anchorPath): CommitDiffFileView {
            $largestSideBytes = max($sizesBytes[$change->oldObjectId ?? ''] ?? 0, $sizesBytes[$change->newObjectId ?? ''] ?? 0);

            return new CommitDiffFileView(
                $change,
                RepoPath::fromString($change->path),
                null === $change->oldPath ? null : RepoPath::fromString($change->oldPath),
                $largestSideBytes > TreeEntry::MAX_RENDERABLE_BYTES,
                self::touchesAnchor($change, $locatedPath, $anchorPath),
            );
        }, $changes);
    }

    private static function hasRepoPaths(ChangedFile $change): bool
    {
        try {
            RepoPath::fromString($change->path);

            if (null !== $change->oldPath) {
                RepoPath::fromString($change->oldPath);
            }
        } catch (InvalidInput) {
            return false;
        }

        return true;
    }

    private static function touchesAnchor(ChangedFile $change, ?string $locatedPath, ?string $anchorPath): bool
    {
        // Without the null check, a null anchor path would match every change that has no oldPath.
        return null === $locatedPath ? null !== $anchorPath && \in_array($anchorPath, [$change->path, $change->oldPath], true) : $change->path === $locatedPath;
    }
}
