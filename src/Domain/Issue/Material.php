<?php

declare(strict_types=1);

namespace App\Domain\Issue;

/**
 * What an agent states about a new issue of a `by_issue` project. The project sets the approval from it (D158).
 */
enum Material: string
{
    case Yes = 'yes';
    case No = 'no';
    case Unsure = 'unsure';
}
