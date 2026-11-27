<?php

declare(strict_types=1);

namespace App\Application\Query;

use App\Domain\Request\Action;

/**
 * An item of lists.schema.json#/$defs/RequestThreadPage.
 */
final readonly class RequestThreadView
{
    /**
     * @param list<ThreadEntry>     $thread         In seq order
     * @param list<PullRequestView> $pullRequests   One per URL of pullRequestUrls, in its order
     * @param list<Action>          $allowedActions For the caller
     */
    public function __construct(
        public RequestSummaryView $summary,
        public array $thread,
        public array $pullRequests,
        public array $allowedActions,
    ) {
    }
}
