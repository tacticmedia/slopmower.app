<?php

declare(strict_types=1);

namespace App\Mcp\Resource;

use App\Docs\DocsCatalog;
use Mcp\Capability\Attribute\McpResource;

/**
 * The current text of each skill. The file that a repository installs only names these resources, so a change of a
 * skill needs no new install (D158).
 */
final readonly class SkillResource
{
    public function __construct(private DocsCatalog $catalog)
    {
    }

    #[McpResource(
        uri: 'slopmower://skills/slopmower',
        name: 'skill_slopmower',
        title: 'Skill slopmower',
        description: 'The current text of the skill slopmower: how to work through the change requests of a review, and how to review code and suggest changes. Read it before you use the skill.',
        mimeType: 'text/markdown',
    )]
    public function slopmower(): string
    {
        return $this->catalog->skillMarkdown('skill') ?? throw new \LogicException('The skill slopmower has no file.');
    }

    #[McpResource(
        uri: 'slopmower://skills/slopmower-issues',
        name: 'skill_slopmower_issues',
        title: 'Skill slopmower-issues',
        description: 'The current text of the skill slopmower-issues: how to track the work on a repository as issues of its project. Read it before you use the skill.',
        mimeType: 'text/markdown',
    )]
    public function slopmowerIssues(): string
    {
        return $this->catalog->skillMarkdown('skill-issues') ?? throw new \LogicException('The skill slopmower-issues has no file.');
    }
}
