<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Application\FetchRepository;
use App\Application\Query\FileQuery;
use App\Application\Query\SymbolList;
use App\Controller\Api\Input\FilePathQuery;
use App\Domain\Error\RepositoryUnavailable;
use App\Domain\Error\RepositoryUnavailableReason;
use App\Domain\Git\BlobSha;
use App\Domain\Git\RepoPath;
use App\Domain\Repository\CodeAccess;
use App\Entity\Review;
use App\Index\BlobSymbols;
use App\Index\FileLanguage;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;

/**
 * V9 of docs/specs/rest-api.md section 5. Parses a blob that the index job has not reached yet, so it never waits.
 */
final class SymbolController extends AbstractController
{
    /**
     * docs/specs/README.md section 6. Increase it when the SymbolList representation changes, also for a changed
     * grammar or query of the symbols service. The ETag holds the `language` of the file, so a change of
     * {@see FileLanguage} needs no increase.
     */
    private const string ETAG_VERSION = 'v6';

    #[Route('/api/v1/reviews/{reviewId}/symbols', name: 'api_review_symbols', methods: ['GET'])]
    public function __invoke(
        #[MapEntity(id: 'reviewId')] Review $review,
        Request $request,
        FetchRepository $fetchRepository,
        FileQuery $files,
        BlobSymbols $blobSymbols,
        #[MapQueryString(validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)]
        FilePathQuery $query,
    ): Response {
        $path = RepoPath::fromString((string) $query->path);
        $reader = $fetchRepository->readyReader($review->getRepository()->getId());
        $entry = $files->entry($reader, $review, $path);

        if (CodeAccess::Browser === $review->getRepository()->getCodeAccess()) {
            throw new RepositoryUnavailable($review->getRepository()->getId(), RepositoryUnavailableReason::CodeInBrowser);
        }

        $language = FileLanguage::of($path) ?? 'none';
        $headers = ['ETag' => 'W/"'.self::ETAG_VERSION."-{$language}-{$entry->objectId}\"", 'Cache-Control' => 'private, no-cache', 'Vary' => 'Authorization, Cookie'];
        $notModified = new Response(null, Response::HTTP_OK, $headers);

        if ($notModified->isNotModified($request)) {
            return $notModified;
        }

        $symbols = SymbolList::of($review->getId(), $path, BlobSha::fromString($entry->objectId), $blobSymbols->of($review->getRepository(), $reader, $entry));

        return $this->json($symbols, Response::HTTP_OK, $headers);
    }
}
