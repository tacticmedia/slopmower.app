<?php

declare(strict_types=1);

namespace App\Application\Query;

use App\Domain\Issue\IssueSection;

/**
 * A part of an issue that `fields` of I2 and get_issue names. The first six equal the values of {@see IssueSection}.
 */
enum IssuePart: string
{
    case Problem = 'problem';
    case AcceptanceCriteria = 'acceptanceCriteria';
    case Plan = 'plan';
    case Result = 'result';
    case FollowUps = 'followUps';
    case Notes = 'notes';
    case NotesOutline = 'notesOutline';
    case PlanApproval = 'planApproval';
    case Links = 'links';
    case Thread = 'thread';
}
