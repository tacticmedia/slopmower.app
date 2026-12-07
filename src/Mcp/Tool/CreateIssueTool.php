<?php

declare(strict_types=1);

namespace App\Mcp\Tool;

use App\Application\IssueCommands;
use App\Application\Query\IssueQuery;
use App\Application\Query\IssueWriteResult;
use App\Domain\Issue\ApprovalMode;
use App\Domain\Issue\IssueCategory;
use App\Domain\Issue\IssuePartyKind;
use App\Domain\Issue\IssuePriority;
use App\Domain\Issue\IssueStatus;
use App\Domain\Issue\Material;
use App\Mcp\BundledSchemas;
use App\Mcp\ToolCall;
use App\Security\CurrentActor;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Attribute\Schema;
use Mcp\Schema\Result\CallToolResult;
use Mcp\Schema\ToolAnnotations;

/**
 * docs/specs/mcp.md section 4.22: REST I6.
 */
#[McpTool(
    name: 'create_issue',
    title: 'Create issue',
    description: 'Create an issue of a project. Its key is the project key, a hyphen, and the next number of the project, for example SM-12.',
    annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: false, openWorldHint: false),
    outputSchema: BundledSchemas::ISSUE_WRITE_RESULT,
)]
final readonly class CreateIssueTool
{
    public function __construct(
        private ToolCall $toolCall,
        private IssueCommands $issueCommands,
        private IssueQuery $issues,
        private CurrentActor $currentActor,
    ) {
    }

    public function __invoke(
        #[Schema(description: 'Project key from list_projects, for example SM', pattern: Input::PROJECT_KEY)]
        string $project,
        #[Schema(description: 'One line that names the issue', minLength: 1, maxLength: 200, pattern: Input::NO_NUL)]
        string $title,
        #[Schema(description: Input::CATEGORY)]
        IssueCategory $category,
        #[Schema(description: Input::PROBLEM, minLength: 1, maxLength: 65536, pattern: Input::NO_NUL)]
        ?string $problem = null,
        #[Schema(description: Input::ACCEPTANCE_CRITERIA, minLength: 1, maxLength: 65536, pattern: Input::NO_NUL)]
        ?string $acceptanceCriteria = null,
        #[Schema(description: 'The first status. backlog and todo need problem', enum: ['draft', 'backlog', 'todo'])]
        IssueStatus $status = IssueStatus::Draft,
        #[Schema(description: 'Only in approvalMode by_issue. An agent sends only user, to raise the approval above what material gives. Null: the project sets the approval from material', enum: ['user', 'agent_review', 'self', null])]
        ?ApprovalMode $approval = null,
        #[Schema(description: 'Required in approvalMode by_issue without approval user: is the issue material by approvalGuidelines? yes: it needs the user. unsure: no guideline covers it', enum: ['yes', 'no', 'unsure', null])]
        ?Material $material = null,
        #[Schema(description: 'Required with material: the guideline that says it', minLength: 1, maxLength: 1000, pattern: Input::NO_NUL)]
        ?string $materialReason = null,
        #[Schema(description: 'user, the user of your token, or agent. Null: user. agent only for work that no user asked for, and not with approval user')]
        ?IssuePartyKind $requester = null,
        #[Schema(description: 'user, the user of your token, or agent. Null: agent')]
        ?IssuePartyKind $assignee = null,
        #[Schema(description: 'The place among the open issues of the category: top, then urgent, high, normal, low after the first 10, 25, 50, 75 percent. none or null: last, for a follow-up or an idea. Higher only when the user or approvalGuidelines say how urgent it is')]
        ?IssuePriority $priority = null,
        #[Schema(description: 'Your session name, as in each write: the first entries of the issue name it', minLength: 1, maxLength: 64, pattern: Input::NO_NUL)]
        ?string $session = null,
    ): CallToolResult {
        return $this->toolCall->run('create_issue', function () use ($project, $title, $category, $problem, $acceptanceCriteria, $status, $approval, $requester, $assignee, $priority, $session, $material, $materialReason): IssueWriteResult {
            $actor = $this->currentActor->get();

            return $this->issues->writeResult($this->issueCommands->create($project, $title, $category, $problem, $acceptanceCriteria, $status, $actor, $approval, $requester, $assignee, $priority, $session, $material, $materialReason), $actor);
        });
    }
}
