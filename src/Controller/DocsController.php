<?php

declare(strict_types=1);

namespace App\Controller;

use App\Docs\DocsCatalog;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The public /docs routes of docs/specs/rest-api-requests.md section 7. Decision D28.
 */
#[Route('/docs')]
final class DocsController extends AbstractController
{
    private const int SKILL_MAX_AGE_SECONDS = 300;
    private const int QUERY_MAX_CHARACTERS = 100;

    public function __construct(
        private readonly DocsCatalog $catalog,
    ) {
    }

    #[Route('', name: 'docs_index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->page('index');
    }

    /** Declared before page(), which would take "search" as a slug. */
    #[Route('/search', name: 'docs_search', methods: ['GET'])]
    public function search(#[MapQueryParameter] string $q = ''): Response
    {
        $query = mb_substr(trim($q), 0, self::QUERY_MAX_CHARACTERS);

        return $this->render('docs/search.html.twig', [
            'title' => 'Search',
            'slug' => null,
            'query' => $query,
            'results' => $this->catalog->search($query),
        ]);
    }

    #[Route('/{slug}', name: 'docs_page', methods: ['GET'])]
    public function page(string $slug): Response
    {
        $markdown = $this->catalog->pageMarkdown($slug) ?? throw $this->createNotFoundException();

        return $this->render('docs/page.html.twig', [
            'markdown' => $markdown,
            'title' => DocsCatalog::title($markdown),
            'slug' => $slug,
        ]);
    }

    #[Route('/{skill}/SKILL.md', name: 'docs_skill', requirements: ['skill' => 'skill|skill-issues'], methods: ['GET'])]
    #[Cache(maxage: self::SKILL_MAX_AGE_SECONDS, public: true)]
    public function skill(Request $request, string $skill, #[MapQueryParameter] bool $download = false): Response
    {
        return self::skillFile($request, $this->catalog->skillMarkdown($skill) ?? throw $this->createNotFoundException(), $download);
    }

    #[Route('/{skill}/install/SKILL.md', name: 'docs_skill_install', requirements: ['skill' => 'skill|skill-issues'], methods: ['GET'])]
    #[Cache(maxage: self::SKILL_MAX_AGE_SECONDS, public: true)]
    public function skillInstall(Request $request, string $skill): Response
    {
        return self::skillFile($request, $this->catalog->skillInstallMarkdown($skill) ?? throw $this->createNotFoundException(), download: false);
    }

    #[Route('/schemas/v1/{name}.schema.json', name: 'docs_schema', methods: ['GET'])]
    public function schema(string $name): Response
    {
        $path = $this->catalog->schemaPath($name) ?? throw $this->createNotFoundException();

        return new BinaryFileResponse($path, headers: ['Content-Type' => 'application/schema+json']);
    }

    private static function skillFile(Request $request, string $markdown, bool $download): Response
    {
        $response = new Response($markdown, Response::HTTP_OK, [
            'Content-Type' => 'text/markdown; charset=utf-8',
            'Content-Disposition' => \sprintf('%s; filename="SKILL.md"', $download ? 'attachment' : 'inline'),
        ]);
        $response->setEtag(hash('sha256', $markdown));
        $response->isNotModified($request);

        return $response;
    }
}
