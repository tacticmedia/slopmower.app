<?php

declare(strict_types=1);

namespace App\Domain\Issue;

enum IssueSection: string
{
    case Problem = 'problem';
    case AcceptanceCriteria = 'acceptanceCriteria';
    case Plan = 'plan';
    case Result = 'result';
    case FollowUps = 'followUps';
    case Notes = 'notes';

    /**
     * The limit of a new text of an agent (D144, D169). A stored longer text can be sent again unchanged.
     */
    public function agentMaxCharacters(): int
    {
        return match ($this) {
            self::Problem, self::AcceptanceCriteria, self::Plan, self::Result => 1500,
            self::FollowUps => 4000,
            self::Notes => 15000,
        };
    }

    public function agentLimitAdvice(): string
    {
        return match ($this) {
            self::Problem, self::AcceptanceCriteria, self::Plan, self::Result => 'Put research and steps into notes.',
            self::FollowUps, self::Notes => 'Shorten the text, or split it into parts.',
        };
    }
}
