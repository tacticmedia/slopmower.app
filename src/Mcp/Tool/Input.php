<?php

declare(strict_types=1);

namespace App\Mcp\Tool;

/**
 * Input schema parts that several tools share. Each pattern is the one of its definition in
 * docs/specs/schemas/common.schema.json.
 */
final class Input
{
    public const string NO_NUL = '^[^\x00]*$';
    public const string ULID = '^[0-7][0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{25}$';
    public const string ISSUE_KEY = '^[A-Z]{2,10}-[1-9][0-9]{0,8}$';
    public const string PROJECT_KEY = '^[A-Z]{2,10}$';
    public const string COMMIT_SHA = '^([0-9a-f]{40}|[0-9a-f]{64})$';
    public const string COMMIT_SHA_PREFIX = '^[0-9a-f]{7,64}$';
    public const string PULL_REQUEST_URL = '^https://[^\s\x00]+$';

    public const string PROBLEM = 'Markdown, for the user. bug: what is wrong, and how to see it. change: what is wanted. Name no solution, and no Done when: that goes into acceptanceCriteria. The current understanding: write a new version when an answer, a review, or a finding changes it. At most 1,500 characters';

    public const string ACCEPTANCE_CRITERIA = 'Markdown, for the user: how to tell that the issue is done, as outcomes that the user can see, not a mechanism. bug: what is expected. At most 1,500 characters. An agent cannot change it in in_progress, in_review, or approved. A change keeps the plan approval';

    public const string SESSION = 'Your session name, the same in each write: the directory name of your working tree, a hyphen, and 4 hex digits, in Claude Code the first 4 characters of CLAUDE_CODE_SESSION_ID, else random digits kept in the file slopmower-session of your git directory. A subagent sends the name of the agent that started it.';

    /** The values of {@see \App\Application\Query\IssuePart}. */
    public const array ISSUE_PARTS = ['problem', 'acceptanceCriteria', 'plan', 'result', 'followUps', 'notes', 'notesOutline', 'planApproval', 'links', 'thread'];

    /** The values of {@see \App\Domain\Issue\CommentLabel}. */
    public const array COMMENT_LABELS = ['comment', 'decision', 'question', 'answer', 'dismissal', 'finding', 'deviation', 'scope_creep', 'review'];

    /** The values of {@see \App\Domain\Issue\IssueEntryKind}. */
    public const array ENTRY_KINDS = ['comment', 'status_changed', 'section_changed', 'plan_approved', 'field_changed'];

    /** The items of `questions`. */
    public const array QUESTION = [
        'type' => 'object',
        'properties' => [
            'question' => ['type' => 'string', 'description' => 'The question, in one line', 'minLength' => 1, 'maxLength' => 200, 'pattern' => self::NO_NUL],
            'detail' => ['type' => ['null', 'string'], 'description' => 'Optional Markdown context of the question', 'default' => null, 'maxLength' => 4000, 'pattern' => self::NO_NUL],
        ],
        'required' => ['question'],
        'additionalProperties' => false,
    ];
}
