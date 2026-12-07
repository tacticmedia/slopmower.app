<?php

declare(strict_types=1);

namespace App\Mcp\Tool;

use App\Application\RequestCommands;
use App\Domain\Identity\RequestId;
use App\Mcp\BundledSchemas;
use App\Mcp\Result\LinkPullRequestWriteResult;
use App\Mcp\ToolCall;
use App\Security\CurrentActor;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Attribute\Schema;
use Mcp\Schema\Result\CallToolResult;
use Mcp\Schema\ToolAnnotations;

/**
 * docs/specs/mcp.md section 4.14: REST Q17.
 */
#[McpTool(
    name: 'link_pull_request',
    title: 'Link pull request',
    description: 'Record that a pull request implements requests: each in_progress and held by you, or ready_for_review. Linking does not change the status. Refused for a pull request of another repository, and on a local repository, which has no pull requests. The proposal rule of link_commits applies.',
    annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: true, openWorldHint: false),
    outputSchema: BundledSchemas::LINK_PULL_REQUEST_WRITE_RESULT,
)]
final readonly class LinkPullRequestTool
{
    public function __construct(
        private ToolCall $toolCall,
        private RequestCommands $commands,
        private CurrentActor $currentActor,
    ) {
    }

    /**
     * @param list<string> $requestIds
     */
    public function __invoke(
        #[Schema(description: 'https://github.com/{owner}/{name}/pull/{number} of the reviewed repository', maxLength: 2048, pattern: Input::PULL_REQUEST_URL)]
        string $url,
        #[Schema(description: 'Every request that this pull request covers, all from one review', items: ['type' => 'string', 'pattern' => Input::ULID], minItems: 1, maxItems: 50, uniqueItems: true)]
        array $requestIds,
        #[Schema(description: 'Optional note shown with the link', maxLength: 65536, pattern: Input::NO_NUL)]
        ?string $note = null,
    ): CallToolResult {
        return $this->toolCall->run('link_pull_request', fn (): LinkPullRequestWriteResult => LinkPullRequestWriteResult::of($this->commands->linkPullRequest(
            $url,
            array_map(static fn (string $id): RequestId => RequestId::fromString($id, 'requestIds'), $requestIds),
            $note,
            $this->currentActor->get(),
        )));
    }
}
