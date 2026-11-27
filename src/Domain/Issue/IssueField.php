<?php

declare(strict_types=1);

namespace App\Domain\Issue;

/**
 * A field that a field_changed entry names (D149).
 */
enum IssueField: string
{
    case Title = 'title';
    case Category = 'category';
    case Approval = 'approval';
    case Requester = 'requester';
    case Assignee = 'assignee';
}
