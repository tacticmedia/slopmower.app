<?php

declare(strict_types=1);

namespace App\Mcp\Tool;

use App\Application\RequestCommands;
use App\Domain\Git\CommitSha;
use App\Domain\Identity\RequestId;
use App\Domain\Request\Command\LinkCommits;
use App\Mcp\BundledSchemas;
use App\Mcp\Result\LinkCommitsWriteResult;
use App\Mcp\ToolCall;
use App\Security\CurrentActor;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Attribute\Schema;
use Mcp\Schema\Result\CallToolResult;
use Mcp\Schema\ToolAnnotations;

/**
 * docs/specs/mcp.md section 4.9: REST Q7.
 */
#[McpTool(
    name: 'link_commits',
    title: 'Link commits',
    description: 'Record that a commit implements requests that you hold. The link stays pending until the clone of the server has the commit, and does not finish a request. Refused with invalid_transition while a proposal is pending or rejected, or while requireApproval is true and no proposal is approved.',
    annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: true, openWorldHint: false),
    outputSchema: BundledSchemas::LINK_COMMITS_WRITE_RESULT,
)]
final readonly class LinkCommitsTool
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
        #[Schema(description: 'Full commit SHA, from git rev-parse HEAD, pushed or not', pattern: Input::COMMIT_SHA)]
        string $commitSha,
        #[Schema(description: 'Every request that this commit covers, all from one review and held by you', items: ['type' => 'string', 'pattern' => Input::ULID], minItems: 1, maxItems: 50, uniqueItems: true)]
        array $requestIds,
        #[Schema(description: 'Optional note shown with the link', maxLength: 65536, pattern: Input::NO_NUL)]
        ?string $note = null,
    ): CallToolResult {
        return $this->toolCall->run('link_commits', fn (): LinkCommitsWriteResult => LinkCommitsWriteResult::of($this->commands->linkCommits(
            new LinkCommits(
                CommitSha::fromString($commitSha),
                array_map(static fn (string $id): RequestId => RequestId::fromString($id, 'requestIds'), $requestIds),
                $note,
            ),
            $this->currentActor->get(),
        )));
    }
}
