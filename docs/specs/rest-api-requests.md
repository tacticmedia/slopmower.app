# Slopmower REST API v1: requests, drafts, and tokens

This file continues [rest-api.md](rest-api.md). That file has the conventions, the [endpoint index](rest-api.md#2-endpoint-index), and the common errors, which this file does not repeat. Request bodies are defined in [inputs.schema.json](schemas/inputs.schema.json).

## 1. Commands and the state machine

| Command | REST | MCP | Actor | From | To | Events | Repeated call |
|---|---|---|---|---|---|---|---|
| open | [Q2](#q2-open-a-request) | none | user | none | `open` | `request.opened` | Creates another request |
| suggest | [Q20](#q20-suggest-a-request) | `suggest_request` | agent | none | `open` with a pending suggestion | `request.opened` with the agent as actor | Creates another suggestion |
| carry over | [V15](rest-api.md#v15-carry-over-open-requests) | none | user | none | `open` | `request.opened` per carried request, then `request.commented` for its first comment, if any | `already_carried`, no event |
| reply | [Q4](#q4-comment-on-a-request) | `reply_to_request` | user, agent | any status | unchanged | `request.commented` | Adds another comment |
| claim | [Q5](#q5-claim-a-request) | `claim_request` | agent | `open` without a pending suggestion, `reopened` | `in_progress` | `request.claimed` | The same agent on its own `in_progress` request: 200, no event, `events: []` |
| release | [Q6](#q6-release-a-request) | `release_request` | the claiming agent, or the user with "Unassign" | `in_progress` | the status before the claim | `request.released` | 409 `invalid_transition` |
| link | [Q7](#q7-link-a-commit-to-requests) | `link_commits` | the claiming agent, for **every** named request | `in_progress` | unchanged | one `commit.linked` that names the newly linked requests | Pairs that are already linked are skipped. No event when nothing is new. |
| unlink | [Q8](#q8-unlink-a-commit) | `unlink_commit` | the claiming agent | `in_progress` | unchanged | `commit.unlinked` | 422 `invalid_input` when not linked |
| link pull request | [Q17](#q17-link-a-pull-request-to-requests) | `link_pull_request` | an agent, for **every** named request: the claiming agent while `in_progress`, any agent while `ready_for_review` | `in_progress`, `ready_for_review` | unchanged | one `pull_request.linked` that names the newly linked requests | Pairs that are already linked are skipped. No event when nothing is new. |
| unlink pull request | [Q19](#q19-unlink-a-pull-request) | `unlink_pull_request` | an agent: the claiming agent while `in_progress`, any agent while `ready_for_review` | `in_progress`, `ready_for_review` | unchanged | `pull_request.unlinked` | 422 `invalid_input` when not linked |
| ready | [Q10](#q10-mark-ready-for-review) | `mark_ready_for_review` | the claiming agent | `in_progress` | `ready_for_review` | any `commit.found` first, then `request.ready_for_review` | 409 |
| won't do | [Q11](#q11-mark-wont-do) | `mark_wont_do` | agent, which must be the claiming agent when `in_progress`, or user | `open` without a pending suggestion, `reopened`, `in_progress` | `wont_do` | `request.wont_do` | 409 |
| verify | [Q12](#q12-verify-a-request) | none | user | `ready_for_review`; `wont_do` set by an agent | `verified` | `request.verified` | 409 |
| reopen | [Q13](#q13-reopen-a-request) | none | user | `ready_for_review`, `wont_do`, `verified` | `reopened` | `request.reopened` | 409 |
| propose | [Q14](#q14-propose-a-solution) | `propose_solution` | the claiming agent | `in_progress` | unchanged | `request.proposed` | A new proposal replaces the current one |
| approve proposal | [Q15](#q15-approve-a-proposal) | none | user | `in_progress` with a pending proposal | unchanged | `request.proposal_approved` | 409 |
| plan requirement | [Q18](#q18-change-the-plan-requirement) | none | user | `open` without a pending suggestion, `reopened`, `in_progress` | unchanged | `request.plan_required` or `request.plan_waived` | The current value: 200, no event, `events: []` |
| accept suggestion | [Q21](#q21-accept-a-suggestion) | none | user | `open` with a pending suggestion | unchanged | `request.suggestion_accepted` | 409 |
| dismiss suggestion | [Q22](#q22-dismiss-a-suggestion) | none | user | `open` with a pending suggestion | `wont_do` | `request.suggestion_dismissed` | 409 |
| set title | [Q23](#q23-set-the-title) | `set_request_title` | user, or an agent while `title` is null | any status | unchanged | `request.retitled` | User: the current title gives 200, no event, `events: []`. Agent: 409 `invalid_transition`. |
| set type | [Q24](#q24-change-the-type) | none | user | `open` without a pending suggestion, `reopened` | unchanged | `request.retyped`, then `request.plan_waived` when the type becomes `question` and `requireApproval` is true | The current type: 200, no event, `events: []` |
| set group | [Q25](#q25-change-the-group) | none | user | `open` without a pending suggestion, `reopened` | unchanged | `request.regrouped` | The current group: 200, no event, `events: []` |

Rules:

- `claimedBy` and `claimedAt` are set only while the status is `in_progress`. Leaving `in_progress` clears them.
- Two actors are the same when kind, `userId`, and `agentName` match. So tokens with the same name act as the same agent. This allows token rotation.
- A user comment with `question: true` gets 422. Only agents ask questions.
- Questions (D107): a comment holds 0 to 10 `questions`. An agent asks with `answer` null, and its comment is stored with `question: true`. A user comment with `questions` answers an agent's questions: each item repeats the question and has an `answer`, and the body can be empty. `question` is one line of 1 to 200 characters after trimming, stored trimmed, `detail` has at most 4,000 characters, and an `answer` has 1 to 4,000 characters after trimming.
- `awaiting` follows the rules 1 to 5 of [architecture.md](../architecture.md) section 6. The server evaluates them after each event.
- `closed` is true for `verified` and for `wont_do` set by the user.
- `resolution`:
  - `null` for `open`, `in_progress`, and `reopened`;
  - `fixed` for `ready_for_review`, and for `verified` reached from `ready_for_review`;
  - `wont_do` for `wont_do`, and for `verified` reached from `wont_do`.
- Every command takes the tenant row lock and writes its events and projections in one transaction. After the commit, a command that wrote events publishes one live update. See [webhooks-and-live-updates.md](webhooks-and-live-updates.md#3-live-updates).
- A command on a closed review gets 409 `review_closed`. See [V4](rest-api.md#v4-close-a-review).

General requests: a request with `anchor: null` belongs to the whole review and names no file, line, or symbol. It has no capture, so `location` and `excerpt` are null, `outdated` stays null, and `touchesAnchor` is false. No file view shows it. Its lifecycle and `allowedActions` are the same as for a request with an anchor, and a `new_request` draft can be general.

Request types: `type` says what the user asks for, decision D102 in [architecture.md](../architecture.md#11-decisions). `change` asks for a code change, `question` for an answer without a code change, and `rule` for a rule that the agent adds to `AGENTS.md` at the repository root and follows from then on. Q2 and D2 set it with the default `change`, D3 changes it on a draft, [Q24](#q24-change-the-type) changes it while the request is `open` or `reopened`, and V15 copies it. A suggestion is a `change` while it is pending. The status, `allowedActions`, and `awaiting` do not depend on it. `type` is an open set: show an unknown value as text.

Comment groups: `group` is a free-text label, decision D103 in [architecture.md](../architecture.md#11-decisions). Requests with the same `group` in a review are one unit of feedback: the agent makes one change for all of them, in one commit. Each request keeps its own anchor, thread, status, and verification. Q2 and D2 set it, D3 replaces it on a draft, [Q25](#q25-change-the-group) changes or removes it while the request is `open` or `reopened`, and V15 copies it. A suggestion has no group while it is pending. Q1 filters by it.

Proposals: the claiming agent proposes a solution in the thread, a Markdown plan with an optional unified diff, before it links commits.

- `proposal` is the current proposal of the claim: `{eventId, state}` with the state `pending`, `approved`, or `rejected`, else null. `rejected` comes only from a stored `request.proposal_rejected`, because no command writes one (D110). The user asks for changes with a reply ([Q4](#q4-comment-on-a-request)), which keeps the proposal pending. A new proposal replaces the current one, whatever its state. Release, won't do, and reopen set it to null, so after a reopen the agent proposes again. `ready_for_review` and `verified` keep it.
- `requireApproval` ("Ask for a plan first") is set when the request opens. The user changes it with [Q18](#q18-change-the-plan-requirement) while the request is `open`, `reopened`, or `in_progress`. A carried request keeps the value of its source.
- The proposal gate is open when `proposal` is null or approved, and approved when `requireApproval` is true. `link_commits` and `mark_ready_for_review` need it, and so does `link_pull_request` on an `in_progress` request. So a pending or rejected proposal always blocks them.
- A decision names the proposal in `proposalEventId`. While a proposal is pending, another ID gives 422 `invalid_input`, so the user never approves a proposal that a newer one replaced. Without a pending proposal, the decision gets 409 `invalid_transition`.
- A decision counts as a user message for `awaiting` rule 2, and a pending proposal waits for the user by rule 3.

Suggestions: a request that an agent opens with [Q20](#q20-suggest-a-request) or `suggest_request` is a suggestion: the agent found code that needs a change, and the user decides whether the change becomes work.

- `suggestion` is `pending`, `accepted`, or `dismissed` for a request of an agent, and null for a request of the user. `author` is the agent.
- A suggestion opens with status `open`, `requireApproval` false, `batchId` null, and `carriedFrom` null. A pending suggestion waits for the user by `awaiting` rule 3.
- A suggestion can carry a diff: the `diff` of its `request.opened` entry (D153). The diff is information for the user and the agent. It does not open the proposal gate, and V15 does not carry it.
- While a suggestion is pending, both actors may reply. A user reply gives the turn to the agent by rule 2, and the agent's reply gives it back. `claim`, `mark_wont_do`, `set_plan_requirement`, `set_type`, and `set_group` get 409 `invalid_transition`, because accept and dismiss do their work.
- [Q21](#q21-accept-a-suggestion) accepts it: `suggestion` becomes `accepted`, `requireApproval` takes the value of the input when the input has one, and `body` takes the edited text when the input has one. The accept counts as a user message for rule 2, so the request waits for the agent as any `open` request.
- [Q22](#q22-dismiss-a-suggestion) dismisses it: `suggestion` becomes `dismissed`, and the status becomes `wont_do` set by the user, so `closed` is true and `resolution` is `wont_do`.
- [Q13](#q13-reopen-a-request) on a dismissed suggestion sets `suggestion` to `accepted`.
- A review has at most 500 pending suggestions. One more gets 422 `invalid_input`.
- [V15](rest-api.md#v15-carry-over-open-requests) does not carry a pending suggestion.

Titles: a request has an optional one-line `title`, and its Markdown `body` is the description.

- `title` is null while the request has no title. `summary` is the title when set, else the plain text of the first non-blank line of the body, as the schema describes. For example, ``Fix `Foo::bar()` in **all** places`` gives `Fix Foo::bar() in all places`.
- The user gives a title with [Q2](#q2-open-a-request) or a `new_request` draft, and sets or changes it with [Q23](#q23-set-the-title) in every status while the review is open. A title cannot be removed.
- An agent gives every suggestion a title with [Q20](#q20-suggest-a-request). It sets the title of a request only while `title` is null.
- `request.retitled` is no user message for `awaiting` rule 2 and no agent event for rules 2 and 3, so a retitle never moves the turn.
- [V15](rest-api.md#v15-carry-over-open-requests) copies the title.

`allowedActions` for the caller. It is empty when the review is closed.

| Action | Agent caller | User caller |
|---|---|---|
| `reply` | always | always |
| `claim` | status `open` without a pending suggestion, or `reopened` | never |
| `release` | `in_progress` and claimed by the caller | `in_progress` |
| `link_commits` | `in_progress`, claimed by the caller, and the proposal gate is open | never |
| `unlink_commit` | `in_progress`, claimed by the caller, and at least one link exists | never |
| `link_pull_request` | `in_progress`, claimed by the caller, and the proposal gate is open, or `ready_for_review`. `request.ready_for_review` clears the claim, so any agent may link then. The repository source does not count: Q17 refuses the URL of a local repository as input. | never |
| `unlink_pull_request` | `in_progress` and claimed by the caller, or `ready_for_review`, and at least one pull request is linked | never |
| `mark_ready_for_review` | `in_progress`, claimed by the caller, and the proposal gate is open | never |
| `mark_wont_do` | `open` without a pending suggestion, `reopened`, or `in_progress` claimed by the caller | `open` without a pending suggestion, `reopened`, `in_progress` |
| `verify` | never | `ready_for_review`, or `wont_do` whose last `request.wont_do` actor is an agent |
| `reopen` | never | `ready_for_review`, `wont_do`, `verified` |
| `propose_solution` | `in_progress` and claimed by the caller | never |
| `approve_proposal` | never | `in_progress` with a pending proposal |
| `set_plan_requirement` | never | `open` without a pending suggestion, `reopened`, `in_progress` |
| `accept_suggestion` | never | `open` with a pending suggestion |
| `dismiss_suggestion` | never | `open` with a pending suggestion |
| `set_title` | `title` is null | always |
| `set_type` | never | `open` without a pending suggestion, `reopened` |
| `set_group` | never | `open` without a pending suggestion, `reopened` |

## 2. Queries

### Q1 List requests

- **Request:** `GET /api/v1/reviews/{reviewId}/requests`
- **Authentication:** S, B
- **Success:** 200 [`RequestPage`](schemas/lists.schema.json), or [`RequestThreadPage`](schemas/lists.schema.json) with `thread=true`. `total` counts all matches, independent of the cursor. Closed reviews can be listed.
- **Errors:** 422 `invalid_input` for a cursor sent with filters other than those of the page that returned it.

| Query | Type | Default | Notes |
|---|---|---|---|
| `status` | list of RequestStatus | all | |
| `awaiting` | list of Awaiting | all | "Waiting for you" is `awaiting=user` |
| `path` | string of at most 4096 characters, no NUL, no leading `/` | none | Prefix of `anchor.path` at the review commit. Never matches a general request. |
| `outdated` | boolean | none | Filters on `RequestSummary.outdated`. Null values never match. |
| `suggestion` | SuggestionState | none | Filters on `RequestSummary.suggestion`. A request of the user, with `suggestion` null, never matches. The "Suggestions" filter of the UI is `suggestion=pending`. |
| `group` | string of at most 80 characters | none | Exact match of `RequestSummary.group`. A request without a group never matches. |
| `thread` | boolean | false | Each item also has `thread`, `pullRequests`, and `allowedActions` as in [Q3](#q3-get-a-request), with one query each for the page. It has no `location`, `excerpt`, or `commits`, so the server reads no code. Not part of the cursor filters. Example: [fixtures/lists.request-thread-page.json](fixtures/lists.request-thread-page.json). |
| `sort` | `created`\|`updated`\|`path` | `created` | `created`: `id` ascending. `updated`: `updatedAt` descending, then `id`. `path`: general requests first, then `anchor.path`, then `anchor.range.startLine` with file anchors first, then `id`. |
| `limit` | integer 1-200 | 50 | |
| `cursor` | Cursor | none | |

Example response, [fixtures/lists.request-page.json](fixtures/lists.request-page.json):

```json
{
  "reviewId": "01K6B3A1B2C3D4E5F6G7H8J9KM",
  "reviewState": "open",
  "total": 2,
  "nextCursor": null,
  "items": [
    {"id":"01K6B3P2A9QRSTVWXYZ0123456","reviewId":"01K6B3A1B2C3D4E5F6G7H8J9KM","repositoryId":"01K6B2Z0R3P0S1T2V3W4X5Y6Z7","status":"open","awaiting":"agent","resolution":null,"closed":false,"anchor":{"kind":"symbol","path":"src/Billing/InvoiceTotals.php","range":{"startLine":38,"endLine":49},"symbol":{"language":"php","kind":"method","fqn":"App\\Billing\\InvoiceTotals::total()"}},"title":null,"summary":"Use Money instead of float for totals.","author":{"kind":"user","userId":"01K6AZZ9Y8X7W6V5T4S3R2Q1P0","agentName":null,"name":"janklan","avatarUrl":"https://avatars.githubusercontent.com/u/1?v=4"},"claimedBy":null,"claimedAt":null,"commentCount":0,"commitCount":0,"pendingCommitCount":0,"outdated":false,"createdAt":"2026-09-29T07:20:00Z","updatedAt":"2026-09-29T07:20:00Z","lastEventSeq":1830,"carriedFrom":null,"requireApproval":false,"type":"change","group":null,"suggestion":null,"proposal":null},
    {"id":"01K6B3P2A9QRSTVWXYZ0123457","reviewId":"01K6B3A1B2C3D4E5F6G7H8J9KM","repositoryId":"01K6B2Z0R3P0S1T2V3W4X5Y6Z7","status":"open","awaiting":"agent","resolution":null,"closed":false,"anchor":{"kind":"range","path":"src/Billing/InvoiceTotals.php","range":{"startLine":52,"endLine":58},"symbol":null},"title":null,"summary":"Extract the tax rounding into TaxRounding.","author":{"kind":"user","userId":"01K6AZZ9Y8X7W6V5T4S3R2Q1P0","agentName":null,"name":"janklan","avatarUrl":"https://avatars.githubusercontent.com/u/1?v=4"},"claimedBy":null,"claimedAt":null,"commentCount":1,"commitCount":0,"pendingCommitCount":0,"outdated":false,"createdAt":"2026-09-29T07:10:00Z","updatedAt":"2026-09-29T07:20:00Z","lastEventSeq":1831,"carriedFrom":null,"requireApproval":false,"type":"change","group":null,"suggestion":null,"proposal":null}
  ]
}
```

### Q3 Get a request

- **Request:** `GET /api/v1/requests/{requestId}`
- **Authentication:** S, B
- **Success:** 200 [`Request`](schemas/request.schema.json), with the `type` and the `group` that the request opened with.
- **Errors:**
  - 422 `invalid_input`: an ambiguous prefix, or `context` out of range. On `pass_through` an ambiguous prefix gets `commit_not_found`, because GitHub answers it as a missing commit;
  - 422 `commit_not_found`;
  - 409 `repository_unavailable`: a fetch was needed and failed, or the clone is gone and `at` was given;
  - 429 `rate_limited`: the fetch for `at` passes the `sync_fetch` limit of the repository.

| Query | Type | Default | Notes |
|---|---|---|---|
| `at` | `^[0-9a-f]{7,64}$` | none | Resolved with `git rev-parse --verify --end-of-options <at>^{commit}`. If the commit is missing, the server fetches once. With `at`, `location.target` is `requested`. |
| `context` | integer 0-50 | none | When set, `excerpt` holds the located region at the target commit, with `context` lines on each side and at most 400 lines. `excerpt` is null when the location is `orphaned`, or the file is not renderable, not valid UTF-8, or empty. |

- Without `at`, the server computes `location` at the default-branch head, with `target: default_branch`. `location` is null when the clone is gone.
- `anchor.snapshot` holds `lines`, `before`, and `after` rebuilt from `anchor.blobSha` and `anchor.range`, 3 lines on each side, because a new anchor stores no code text (D113). When the rebuild fails, for example for a blob that GitHub no longer serves, they are null.
- On a `browser` repository the server rebuilds no snapshot text, `excerpt` is null, and `context` is ignored. `location` follows the blob SHA rules of [README.md section 7](README.md#7-repository-sources-names-and-commit-availability).
- A general request has `location` and `excerpt` null. The server checks only the syntax of `at` and `context`, so it never resolves `at` and never sends `commit_not_found` or `repository_unavailable` for it. Example: [fixtures/request.general.json](fixtures/request.general.json).
- `thread` holds, in `seq` order:
  - the events of the request;
  - `commit.linked` and `pull_request.linked` events whose `requestIds` contain it;
  - `commit.found` events for commits linked to it.
- `commits` is sorted by `linkedAt`. `pullRequestUrls` is in link order.
- `delivery` is `Review.delivery` (D85). `capabilities` is `Review.capabilities`. The agent reads both before the claim.
- `pullRequests` has one entry `{url, state, title}` per URL of `pullRequestUrls`, in the same order. For a GitHub repository, `state` is `draft` for an open draft, `merged` for a closed pull request that was merged, else `open` or `closed`, and `title` is the title on GitHub. `state` is `unknown`, with `title` null, for a local repository, a state that the server has not read yet, a pull request that GitHub does not find, and an installation that has not accepted Pull requests: read. [webhooks-and-live-updates.md](webhooks-and-live-updates.md#pull-request-state) says when the server reads the state. Example: [fixtures/request.pull-request.json](fixtures/request.pull-request.json).
- `carriedFrom` names the source request of a request that [V15](rest-api.md#v15-carry-over-open-requests) carried over, else it is null. Example: [fixtures/request.carried.json](fixtures/request.carried.json).

Example response for `GET /api/v1/requests/01K6B3P2A9QRSTVWXYZ0123456?at=a1b2c3d4e5f60718293a4b5c6d7e8f9012345678`, [fixtures/request.in-progress.json](fixtures/request.in-progress.json):

```json
{
  "id": "01K6B3P2A9QRSTVWXYZ0123456",
  "reviewId": "01K6B3A1B2C3D4E5F6G7H8J9KM",
  "repositoryId": "01K6B2Z0R3P0S1T2V3W4X5Y6Z7",
  "status": "in_progress",
  "awaiting": "agent",
  "resolution": null,
  "closed": false,
  "anchor": {"kind":"symbol","path":"src/Billing/InvoiceTotals.php","commitSha":"79f8595a4c1e2b3d5f6071829a3b4c5d6e7f8091","blobSha":"3b18e512dba79e4c8300dd08aeb37f8e728b8dad","range":{"startLine":38,"endLine":49},"symbol":{"language":"php","kind":"method","fqn":"App\\Billing\\InvoiceTotals::total()"},"snapshot":{"lines":["    /**","     * Sum of all invoice lines.","     */","    public function total(): float","    {","        $sum = 0.0;","        foreach ($this->lines as $line) {","            $sum += $line->amount;","        }","","        return $sum;","    }"],"truncated":false,"lineCount":12,"before":["    }","",""],"after":["","    public function tax(): float","    {"],"normalizedHash":"sha256:4cd0f94b186ef4903963fa0397ae6175cd9f82d31d4512d8e9b67a2b3a0142f9"}},
  "title": null,
  "summary": "Use Money instead of float for totals.",
  "author": {"kind":"user","userId":"01K6AZZ9Y8X7W6V5T4S3R2Q1P0","agentName":null,"name":"janklan","avatarUrl":"https://avatars.githubusercontent.com/u/1?v=4"},
  "claimedBy": {"kind":"agent","userId":"01K6AZZ9Y8X7W6V5T4S3R2Q1P0","agentName":"claude-code laptop","name":"claude-code laptop","avatarUrl":null},
  "claimedAt": "2026-09-29T07:40:00Z",
  "commentCount": 0,
  "commitCount": 1,
  "pendingCommitCount": 0,
  "outdated": false,
  "createdAt": "2026-09-29T07:20:00Z",
  "updatedAt": "2026-09-29T07:45:00Z",
  "lastEventSeq": 1842,
  "carriedFrom": null,
  "requireApproval": false,
  "type": "change",
  "group": null,
  "suggestion": null,
  "proposal": null,
  "body": "Use `Money` instead of `float` for totals.",
  "reviewState": "open",
  "reviewCommitSha": "79f8595a4c1e2b3d5f6071829a3b4c5d6e7f8091",
  "location": {"target":"requested","targetSha":"a1b2c3d4e5f60718293a4b5c6d7e8f9012345678","status":"changed","path":"src/Billing/InvoiceTotals.php","range":{"startLine":38,"endLine":51},"confidence":1,"reason":null},
  "excerpt": null,
  "thread": [
    {"seq":1830,"eventId":"01K6C2EVT00000000000001830","type":"request.opened","actor":{"kind":"user","userId":"01K6AZZ9Y8X7W6V5T4S3R2Q1P0","agentName":null,"name":"janklan","avatarUrl":"https://avatars.githubusercontent.com/u/1?v=4"},"occurredAt":"2026-09-29T07:20:00Z","body":"Use `Money` instead of `float` for totals.","diff":null,"commentId":null,"question":false,"questions":[],"batchId":"01K6B3P1Z8Y7X6W5V4T3S2R1Q0","commitSha":null,"pullRequestUrl":null,"statusAfter":"open"},
    {"seq":1840,"eventId":"01K6C2EVT00000000000001840","type":"request.claimed","actor":{"kind":"agent","userId":"01K6AZZ9Y8X7W6V5T4S3R2Q1P0","agentName":"claude-code laptop","name":"claude-code laptop","avatarUrl":null},"occurredAt":"2026-09-29T07:40:00Z","body":null,"diff":null,"commentId":null,"question":false,"questions":[],"batchId":null,"commitSha":null,"pullRequestUrl":null,"statusAfter":"in_progress"},
    {"seq":1842,"eventId":"01K6C2EVT00000000000001842","type":"commit.linked","actor":{"kind":"agent","userId":"01K6AZZ9Y8X7W6V5T4S3R2Q1P0","agentName":"claude-code laptop","name":"claude-code laptop","avatarUrl":null},"occurredAt":"2026-09-29T07:45:00Z","body":"One refactoring covers both.","diff":null,"commentId":null,"question":false,"questions":[],"batchId":null,"commitSha":"a1b2c3d4e5f60718293a4b5c6d7e8f9012345678","pullRequestUrl":null,"statusAfter":"in_progress"}
  ],
  "commits": [
    {"commitSha":"a1b2c3d4e5f60718293a4b5c6d7e8f9012345678","state":"available","linkedBy":{"kind":"agent","userId":"01K6AZZ9Y8X7W6V5T4S3R2Q1P0","agentName":"claude-code laptop","name":"claude-code laptop","avatarUrl":null},"linkedAt":"2026-09-29T07:45:00Z","note":"One refactoring covers both.","foundAt":"2026-09-29T07:45:00Z","subject":"Use Money for invoice totals (01K6B3P2A9QRSTVWXYZ0123456)","committedAt":"2026-09-29T07:44:10Z","otherRequestIds":["01K6B3P2A9QRSTVWXYZ0123457"]}
  ],
  "pullRequestUrls": [],
  "pullRequests": [],
  "allowedActions": ["reply","release","link_commits","unlink_commit","link_pull_request","mark_ready_for_review","mark_wont_do","propose_solution","set_title"],
  "delivery": {"workspace":"new_branch","pullRequest":true},
  "capabilities": {"pullRequests":true}
}
```

Another request, read by the claiming agent with `context=2` and without `at`: [fixtures/request.with-excerpt.json](fixtures/request.with-excerpt.json).

### Q9 Get a commit diff

- **Request:** `GET /api/v1/requests/{requestId}/commits/{commitSha}`
- **Authentication:** S, B
- **Success:** 200 [`CommitDiff`](schemas/commit-diff.schema.json)
- **Errors:**
  - 404 `not_found`: the commit is not linked to this request;
  - 409 `commits_not_available`: the link is pending;
  - 409 `repository_unavailable`.

The endpoint returns the diff data of one linked commit for the verify view.

- It compares the commit with its first parent: `git diff-tree -r -M --numstat` plus the raw output. It lists at most 300 files. `truncated` is true when more files changed.
- For `pass_through`, the server reads the files of `GET repos/{owner}/{repo}/commits/{sha}`, at most 3,000. For the files that `files` lists, it reads the old blob, the modes, and the sizes from the trees of both commits. `binary` is true when `additions + deletions` is 0 and the old and the new blob differ, an absent side counting as the empty blob. A pure rename or mode change of a binary file then has counts 0 and shows as unchanged.
- For `browser`, the server compares the trees of both commits and descends only into the subtrees whose SHAs differ, as `git diff-tree -r` does. The status comes from the blob SHAs and the modes. A deleted and an added path with the same blob SHA give `renamed`, and nothing else does. `binary`, `additions`, and `deletions` are null, and the client reads both sides from GitHub.
- `files` lists the files that touch the anchor first, then the other files, each group in the order of `git diff-tree`. So the cut at 300 files keeps the files that touch the anchor.
- `location` is the request located at this commit, with `target: linked_commit`.
- `touchesAnchor` is true when `path` equals `location.path`. When `location` is null or orphaned, it is true when `path` or `oldPath` equals the anchor path.
- For a general request, `location` is null and `touchesAnchor` is false.
- The UI loads each side through [R7](rest-api.md#r7-get-a-blob) with `oldBlobSha` and `newBlobSha`, and renders `@pierre/diffs` `FileDiff`.

Example response, [fixtures/commit-diff.modified.json](fixtures/commit-diff.modified.json):

```json
{
  "requestId": "01K6B3P2A9QRSTVWXYZ0123456",
  "commitSha": "a1b2c3d4e5f60718293a4b5c6d7e8f9012345678",
  "parentSha": "79f8595a4c1e2b3d5f6071829a3b4c5d6e7f8091",
  "subject": "Use Money for invoice totals (01K6B3P2A9QRSTVWXYZ0123456)",
  "message": "Use Money for invoice totals (01K6B3P2A9QRSTVWXYZ0123456)\n",
  "authorName": "Jan Klan",
  "authorEmail": "jan@example.com",
  "committedAt": "2026-09-29T07:44:10Z",
  "location": {"target":"linked_commit","targetSha":"a1b2c3d4e5f60718293a4b5c6d7e8f9012345678","status":"changed","path":"src/Billing/InvoiceTotals.php","range":{"startLine":38,"endLine":51},"confidence":1,"reason":null},
  "files": [
    {"status":"modified","path":"src/Billing/InvoiceTotals.php","oldPath":null,"oldBlobSha":"3b18e512dba79e4c8300dd08aeb37f8e728b8dad","newBlobSha":"9c2e4a1f0b3d5e7f8091a2b3c4d5e6f708192a3b","oldMode":"100644","newMode":"100644","additions":6,"deletions":4,"binary":false,"tooLarge":false,"touchesAnchor":true},
    {"status":"added","path":"tests/Billing/InvoiceTotalsTest.php","oldPath":null,"oldBlobSha":null,"newBlobSha":"d4e5f60718293a4b5c6d7e8f9012345678a1b2c3","oldMode":null,"newMode":"100644","additions":41,"deletions":0,"binary":false,"tooLarge":false,"touchesAnchor":false}
  ],
  "truncated": false
}
```

## 3. Writes

All command responses except Q2, Q7, and Q17 are [`RequestCommandResult`](schemas/request-command-result.schema.json): `{request: RequestSummary, allowedActions, events}`. `events` holds the events that the command wrote.

### Q2 Open a request

- **Request:** `POST /api/v1/reviews/{reviewId}/requests`
- **Authentication:** S
- **Body:** [`OpenRequestInput`](schemas/inputs.schema.json), `{anchor?: AnchorInput|null, title?, body, requireApproval?, type?, group?}`. An absent or null `title` opens the request without a title. `requireApproval` defaults to false, and `type` to `change`. An absent or null `group` opens the request without a group. Example with "Ask for a plan first": [fixtures/inputs.open-request-approval.json](fixtures/inputs.open-request-approval.json).
- **Success:** 201 [`Request`](schemas/request.schema.json) in full, with `Location: /api/v1/requests/{id}`. Examples: [fixtures/request.opened-range.json](fixtures/request.opened-range.json), [fixtures/request.general.json](fixtures/request.general.json).
- **Errors:**
  - 422 `invalid_input`: unknown path, range outside the file, FQN not found or ambiguous, kind and fields do not agree, or the file is not renderable or not valid UTF-8 for a `line`, `range`, or `symbol` anchor, a `title` or `group` that breaks the limits of [README.md section 2.2](README.md#22-text-limits), or an unknown `type`;
  - 409 `review_closed`;
  - 409 `repository_unavailable`: the clone is gone, for a request with an anchor;
  - 409 `limit_exceeded` with `limit: requests_per_review`.

The endpoint opens a request at once. The web UI does not call it: a new request from the web UI is a D2 draft, see decision D84 in [architecture.md](../architecture.md#11-decisions). Anchor capture: the server reads the blob at the review commit and captures the snapshot, as [architecture.md](../architecture.md) section 5.1 describes. The snapshot stores `normalizedHash`, `lineCount`, and `truncated`, without the code text `lines`, `before`, and `after` (D113). An absent or null `anchor` opens a general request: there is no capture, so no anchor error and no `repository_unavailable`.

- A `symbol` anchor looks up `symbol.fqn` in the symbol table of the file. It must match exactly one symbol. The range of that symbol, including the doc comment, becomes `anchor.range`.
- `line` requires `startLine == endLine`.
- `range` requires `endLine > startLine`.
- `file` works for any file, including binary and too-large files.
- `line`, `range`, and `symbol` require a renderable file in valid UTF-8.
- On a `browser` repository the server reads no blob: a `symbol` anchor answers 422 `invalid_input` on `anchor.kind`, and a `line` or `range` anchor has `snapshot` null. It requires a file that is no symlink and at most 1 MiB, and its range is not checked against the length of the file.

Example body, [fixtures/inputs.open-request.json](fixtures/inputs.open-request.json):

```json
{"anchor":{"kind":"range","path":"src/Billing/InvoiceTotals.php","range":{"startLine":52,"endLine":58}},"body":"Extract the tax rounding into `TaxRounding`."}
```

Example body of a general request with a title, [fixtures/inputs.open-general-request.json](fixtures/inputs.open-general-request.json):

```json
{"anchor":null,"title":"Full-screen focus mode","body":"Add a full-screen focus mode.\n\nIt hides the file tree and the request list, so the code uses the whole window."}
```

### Q4 Comment on a request

- **Request:** `POST /api/v1/requests/{requestId}/comments`
- **Authentication:** S, B
- **Body:** [`CommentInput`](schemas/inputs.schema.json), `{body, question?, questions?}`. `question` defaults to false. Only agents may set it to true. `questions` defaults to `[]`; see the questions rule above. Example: [fixtures/inputs.comment.json](fixtures/inputs.comment.json).
- **Success:** 201 `RequestCommandResult`. Example: [fixtures/request-command-result.question.json](fixtures/request-command-result.question.json).
- **Errors:** 409 `review_closed`. 422 `invalid_input`, the field and the message:
  - `body`, "Must contain a non-whitespace character.", only without `questions`;
  - `questions`, "Must hold at most 10 questions.";
  - `questions.N.question`, the messages of a request `title` (Q23);
  - `questions.N.detail`, "Must have at most 4000 characters.";
  - `questions.N.answer`, "Only a user answers a question." from an agent, and from a user "Is required.", "Must contain a non-whitespace character.", or "Must have at most 4000 characters after trimming.".

### Q5 Claim a request

- **Request:** `POST /api/v1/requests/{requestId}/claim`
- **Authentication:** B
- **Body:** none.
- **Success:** 200 `RequestCommandResult`. Example: [fixtures/request-command-result.claim.json](fixtures/request-command-result.claim.json).
- **Errors:**
  - 409 `invalid_transition`: the status does not allow a claim, or another agent holds the request. `details.claimedBy` names that agent.
  - 409 `review_closed`.

Example error, [fixtures/error.invalid-transition.json](fixtures/error.invalid-transition.json):

```json
{"error":{"code":"invalid_transition","message":"Request 01K6B3P2A9QRSTVWXYZ0123456 is in progress by another agent.","details":{"requestId":"01K6B3P2A9QRSTVWXYZ0123456","action":"claim","status":"in_progress","claimedBy":{"kind":"agent","userId":"01K6AZZ9Y8X7W6V5T4S3R2Q1P0","agentName":"codex desktop","name":"codex desktop","avatarUrl":null},"allowedActions":["reply","set_title"]}}}
```

### Q6 Release a request

- **Request:** `POST /api/v1/requests/{requestId}/release`
- **Authentication:** S, B
- **Body:** [`OptionalNoteInput`](schemas/inputs.schema.json), `{note?}`. Example: [fixtures/inputs.release.json](fixtures/inputs.release.json).
- **Success:** 200 `RequestCommandResult`. Example: [fixtures/request-command-result.release.json](fixtures/request-command-result.release.json).
- **Errors:** 409 `invalid_transition`, 409 `review_closed`.

### Q7 Link a commit to requests

- **Request:** `POST /api/v1/commit-links`
- **Authentication:** B
- **Body:** [`LinkCommitsInput`](schemas/inputs.schema.json), `{commitSha, requestIds, note?}`.
  - `commitSha` is a full SHA.
  - `requestIds` holds 1 to 50 unique IDs, all from the same review.
- **Success:** 200 [`LinkCommitsResult`](schemas/link-commits-result.schema.json). `state` is the state of the commit, which is the same for all its links. Examples: [fixtures/link-commits-result.available.json](fixtures/link-commits-result.available.json), [fixtures/link-commits-result.pending.json](fixtures/link-commits-result.pending.json).
- **Errors:**
  - 404 `not_found`: any request ID;
  - 422 `invalid_input`: requests from more than one review, or a malformed SHA;
  - 409 `review_closed`;
  - 409 `invalid_transition`: the first request that is not `in_progress` and claimed by the caller. Nothing is written.

Availability check: the server checks the clone with `git cat-file -e`, without a fetch.

- If the commit is present, the link is `available`, `foundAt` equals the link time, and the server writes the pin ref `refs/slopmower/commits/<sha>`.
- Otherwise the link is `pending`, and the server queues an asynchronous fetch. It does this always for local sources, and for GitHub sources as a fallback to the push webhook.

Example body, [fixtures/inputs.link-commits.json](fixtures/inputs.link-commits.json):

```json
{"commitSha":"a1b2c3d4e5f60718293a4b5c6d7e8f9012345678","requestIds":["01K6B3P2A9QRSTVWXYZ0123456","01K6B3P2A9QRSTVWXYZ0123457"],"note":"One refactoring covers both."}
```

### Q8 Unlink a commit

- **Request:** `DELETE /api/v1/requests/{requestId}/commits/{commitSha}`
- **Authentication:** B
- **Success:** 200 `RequestCommandResult`.
- **Errors:** 422 `invalid_input`: not linked; 409 `invalid_transition`, 409 `review_closed`.

The endpoint writes `commit.unlinked`. It deletes the pin ref `refs/slopmower/commits/<sha>` when no other link in the repository uses the commit.

### Q10 Mark ready for review

- **Request:** `POST /api/v1/requests/{requestId}/ready`
- **Authentication:** B
- **Body:** [`RequiredNoteInput`](schemas/inputs.schema.json), `{note}`. Example: [fixtures/inputs.ready.json](fixtures/inputs.ready.json).
- **Success:** 200 `RequestCommandResult`. Example: [fixtures/request-command-result.ready.json](fixtures/request-command-result.ready.json).
- **Errors:**
  - 409 `commits_not_available`: at least one link is still pending;
  - 409 `repository_unavailable`: the fetch failed;
  - 409 `invalid_transition`, 409 `review_closed`;
  - 429 `rate_limited`: the fetch passes the `sync_fetch` limit of the repository.

Steps:

1. The server checks `review_closed` and `invalid_transition` first. If any link is `pending`, it then fetches the source synchronously, with a 60-second timeout.
2. The steps after the fetch, [webhooks-and-live-updates.md section 2.2](webhooks-and-live-updates.md#22-after-every-successful-fetch), write `commit.found` for each commit that is now present, and write its pin ref. They run in their own transaction, so the `events` of the result hold only `request.ready_for_review`.
3. Then it checks the links.

A request with zero links is allowed.

Example error, [fixtures/error.commits-not-available.json](fixtures/error.commits-not-available.json):

```json
{"error":{"code":"commits_not_available","message":"1 linked commit is not in the server clone after a fetch. Push it, then try again.","details":{"pendingCommits":["e5f6a7b8c9d0e1f2a3b4c5d6e7f8091a2b3c4d5e"]}}}
```

### Q11 Mark won't do

- **Request:** `POST /api/v1/requests/{requestId}/wont-do`
- **Authentication:** S, B
- **Body:** [`WontDoInput`](schemas/inputs.schema.json), `{reason}`: 20 characters or more after trimming. Example: [fixtures/inputs.wont-do.json](fixtures/inputs.wont-do.json).
- **Success:** 200 `RequestCommandResult`.
- **Errors:** 422 `invalid_input`, 409 `invalid_transition`, 409 `review_closed`.

Example error, [fixtures/error.invalid-input.json](fixtures/error.invalid-input.json):

```json
{"error":{"code":"invalid_input","message":"The reason must have at least 20 characters.","details":{"violations":[{"field":"reason","message":"This value is too short. It should have 20 characters or more."}]}}}
```

### Q12 Verify a request

- **Request:** `POST /api/v1/requests/{requestId}/verify`
- **Authentication:** S
- **Body:** [`OptionalNoteInput`](schemas/inputs.schema.json).
- **Success:** 200 `RequestCommandResult`.
- **Errors:** 409 `invalid_transition`, 409 `review_closed`.

### Q13 Reopen a request

- **Request:** `POST /api/v1/requests/{requestId}/reopen`
- **Authentication:** S
- **Body:** [`RequiredNoteInput`](schemas/inputs.schema.json).
- **Success:** 200 `RequestCommandResult`.
- **Errors:** 409 `invalid_transition`, 409 `review_closed`.

### Q14 Propose a solution

- **Request:** `POST /api/v1/requests/{requestId}/propose`
- **Authentication:** B
- **Body:** [`ProposeSolutionInput`](schemas/inputs.schema.json), `{plan, diff?}`. `diff` is the output of `git diff` for the change, 1 to 9 files. Example: [fixtures/inputs.propose-solution.json](fixtures/inputs.propose-solution.json).
- **Success:** 200 `RequestCommandResult` with one `request.proposed` event. Its `body` is the plan, and its `diff` the diff. Example: [fixtures/request-command-result.proposed.json](fixtures/request-command-result.proposed.json).
- **Errors:** 422 `invalid_input`: a plan of whitespace only or of more than 1,500 characters (D145), or a diff that is not in git format, has more than 9 files, or is too long; 409 `invalid_transition`, 409 `review_closed`.

The proposal replaces the current one, also an approved one. The request then waits for the user. Example of the request, read by the user: [fixtures/request.proposal-pending.json](fixtures/request.proposal-pending.json).

### Q15 Approve a proposal

- **Request:** `POST /api/v1/requests/{requestId}/approve-proposal`
- **Authentication:** S
- **Body:** [`ApproveProposalInput`](schemas/inputs.schema.json), `{proposalEventId, note?}`. Example: [fixtures/inputs.approve-proposal.json](fixtures/inputs.approve-proposal.json).
- **Success:** 200 `RequestCommandResult` with one `request.proposal_approved` event. `proposal.state` becomes `approved`, and the request waits for the agent.
- **Errors:** 422 `invalid_input`: `proposalEventId` is not the pending proposal; 409 `invalid_transition`: no proposal is pending; 409 `review_closed`.

An approval carries no pull request choice, and `Request.delivery` stays the choice of the review (D108).

### Q17 Link a pull request to requests

- **Request:** `POST /api/v1/pull-request-links`
- **Authentication:** B
- **Body:** [`LinkPullRequestInput`](schemas/inputs.schema.json), `{url, requestIds, note?}`.
  - `url` follows the rule of [README.md section 2.2](README.md#22-text-limits). A local repository has no pull requests, so it refuses every `url`. For a GitHub repository it names a pull request of the review's repository, and the server stores it with the repository name as connected. So `url` in the result, the event, and `pullRequestUrls` is that form, and a URL in another letter case names a pair that is already linked. The number identifies a GitHub pull request, so a request whose link has an earlier name of the repository already links it.
  - `requestIds` holds 1 to 50 unique IDs, all from the same review.
- **Success:** 200 [`LinkPullRequestResult`](schemas/link-pull-request-result.schema.json). Example: [fixtures/link-pull-request-result.linked.json](fixtures/link-pull-request-result.linked.json).
- **Errors:**
  - 404 `not_found`: any request ID;
  - 422 `invalid_input`: a URL that breaks the rule, a review of a local repository, or requests from more than one review. The violations of `url` and `requestIds` come together.
  - 409 `review_closed`;
  - 409 `invalid_transition`: the first request that is neither `in_progress`, claimed by the caller, with the proposal gate open, nor `ready_for_review`. Nothing is written.

The server stores the URL. For a GitHub repository, a job then reads the pull request from GitHub, and `Request.pullRequests` shows its state. The only write to GitHub is the [check run](webhooks-and-live-updates.md#check-run) of the pull request. A link never changes the status, and it does not hand the turn to the user, because `pull_request.linked` does not count as an agent event for the `awaiting` rules. A request lists its pull requests in `Request.pullRequestUrls`. [Q19](#q19-unlink-a-pull-request) removes a link.

Example body, [fixtures/inputs.link-pull-request.json](fixtures/inputs.link-pull-request.json):

```json
{"url":"https://github.com/acme/billing/pull/42","requestIds":["01K6B3P2A9QRSTVWXYZ0123456","01K6B3P2A9QRSTVWXYZ0123457"],"note":"One pull request for both requests."}
```

### Q18 Change the plan requirement

- **Request:** `POST /api/v1/requests/{requestId}/plan-requirement`
- **Authentication:** S
- **Body:** [`PlanRequirementInput`](schemas/inputs.schema.json), `{requireApproval}`. Example: [fixtures/inputs.plan-requirement.json](fixtures/inputs.plan-requirement.json).
- **Success:** 200 `RequestCommandResult` with one `request.plan_required` event when `requireApproval` becomes true, or one `request.plan_waived` event when it becomes false. Both have `body` null. The current value writes no event and gives `events: []`.
- **Errors:** 409 `invalid_transition`: the request is `ready_for_review`, `wont_do`, or `verified`; 409 `review_closed`.

The proposal gate uses the new value at once. On an `in_progress` request without an approved proposal, `true` refuses `link_commits`, `mark_ready_for_review`, and `link_pull_request` until the user approves a proposal. `false` opens the gate when `proposal` is null. A pending or rejected proposal still blocks. The two events are no user message for `awaiting` rule 2, so they never hand the turn to the agent. The agent reads `requireApproval` in `get_request`, and the message of a refused command says that the request asks for a plan first. No MCP tool changes the value.

### Q19 Unlink a pull request

- **Request:** `POST /api/v1/requests/{requestId}/unlink-pull-request`
- **Authentication:** B
- **Body:** [`UnlinkPullRequestInput`](schemas/inputs.schema.json), `{url}`. A URL does not fit a path segment, so the URL is in the body, unlike Q8. Example: [fixtures/inputs.unlink-pull-request.json](fixtures/inputs.unlink-pull-request.json).
- **Success:** 200 `RequestCommandResult` with one `pull_request.unlinked` event.
- **Errors:** 422 `invalid_input`: a URL that breaks the rule of Q17 and is not a linked URL, or a URL that is not linked to the request; 409 `invalid_transition`, 409 `review_closed`.

`url` follows the rule of [Q17](#q17-link-a-pull-request-to-requests). For a GitHub repository the server matches the linked pull request by its number, so a URL in another letter case unlinks the link. A linked URL with an earlier name of the repository, in any letter case, also unlinks it. A URL that is linked exactly unlinks that URL, also when another linked URL has the same number. The event names the URL as linked. A local repository removes a stored link, although Q17 refuses a new one. The callers and statuses are those of Q17 without the proposal gate. An unlink changes neither the status nor `awaiting`.

### Q20 Suggest a request

- **Request:** `POST /api/v1/reviews/{reviewId}/suggestions`
- **Authentication:** B
- **Body:** [`SuggestRequestInput`](schemas/inputs.schema.json), `{anchor?: AnchorInput|null, title, body, diff?: string|null}`. `title` is required. `diff` is the suggested change as `git diff` writes it against the review commit, 1 to 9 files, as in [Q14](#q14-propose-a-solution). Example: [fixtures/inputs.suggest-request.json](fixtures/inputs.suggest-request.json).
- **Success:** 201 `RequestCommandResult` with one `request.opened` event whose actor is the agent, with the diff in `diff`, and `Location: /api/v1/requests/{id}`. Example: [fixtures/request-command-result.suggested.json](fixtures/request-command-result.suggested.json).
- **Errors:**
  - 422 `invalid_input`: the anchor errors of [Q2](#q2-open-a-request), a missing `title` or one that breaks the limits of [README.md section 2.2](README.md#22-text-limits), a diff that is not in git format, has more than 9 files, or is too long, or the review already has 500 pending suggestions;
  - 409 `review_closed`;
  - 409 `repository_unavailable`: the clone is gone, for a suggestion with an anchor;
  - 409 `limit_exceeded` with `limit: requests_per_review`.

The agent opens a suggestion, which waits for the user. The anchor capture and the general form are as in Q2. The request opens with `suggestion: pending` and `requireApproval` false. The result is a `RequestCommandResult` and not the full `Request`, so the agent's context stays small. Example of the request, read by the user: [fixtures/request.suggestion-pending.json](fixtures/request.suggestion-pending.json).

Example body, [fixtures/inputs.suggest-request.json](fixtures/inputs.suggest-request.json):

```json
{"anchor":{"kind":"line","path":"src/Billing/InvoiceTotals.php","range":{"startLine":55,"endLine":55}},"title":"Round half cents up","body":"Round half cents up: use `PHP_ROUND_HALF_UP`.\n\n`PHP_ROUND_HALF_EVEN` rounds a tax of 12.5 cents to 12 cents. Invoices round a half cent up.","diff":"diff --git a/src/Billing/InvoiceTotals.php b/src/Billing/InvoiceTotals.php\nindex 3b18e51..9d2c4f7 100644\n--- a/src/Billing/InvoiceTotals.php\n+++ b/src/Billing/InvoiceTotals.php\n@@ -55 +55 @@\n-        $rounded = round($cents, 0, PHP_ROUND_HALF_EVEN);\n+        $rounded = round($cents, 0, PHP_ROUND_HALF_UP);\n"}
```

### Q21 Accept a suggestion

- **Request:** `POST /api/v1/requests/{requestId}/accept-suggestion`
- **Authentication:** S
- **Body:** [`AcceptSuggestionInput`](schemas/inputs.schema.json), `{requireApproval?, body?}`. An absent or null `requireApproval` keeps the value. `body` is the text of the request that the user edited; absent or null keeps the text of the agent. Example: [fixtures/inputs.accept-suggestion.json](fixtures/inputs.accept-suggestion.json).
- **Success:** 200 `RequestCommandResult` with one `request.suggestion_accepted` event, whose `body` is the edited text or null. `suggestion` becomes `accepted`, `body` of the request becomes the edited text, and the request waits for the agent.
- **Errors:** 422 `invalid_input`: a `body` of whitespace only; 409 `invalid_transition`: no suggestion is pending; 409 `review_closed`.

The event stores the resulting `requireApproval` and the edited text, so a replay gives the same state. The `request.opened` entry keeps the text of the agent (D154). The accepted suggestion is an ordinary `open` request: the agent claims it and works on it as the user's requests.

### Q22 Dismiss a suggestion

- **Request:** `POST /api/v1/requests/{requestId}/dismiss-suggestion`
- **Authentication:** S
- **Body:** [`DismissSuggestionInput`](schemas/inputs.schema.json), `{note?}`. Example: [fixtures/inputs.dismiss-suggestion.json](fixtures/inputs.dismiss-suggestion.json).
- **Success:** 200 `RequestCommandResult` with one `request.suggestion_dismissed` event, whose `body` is the note. `suggestion` becomes `dismissed`, and the status becomes `wont_do` set by the user, with `resolution` `wont_do` and `awaiting` `none`.
- **Errors:** 409 `invalid_transition`: no suggestion is pending; 409 `review_closed`.

[Q13](#q13-reopen-a-request) reopens a dismissed suggestion and sets `suggestion` to `accepted`.

### Q23 Set the title

- **Request:** `POST /api/v1/requests/{requestId}/title`
- **Authentication:** S, B
- **Body:** [`TitleInput`](schemas/inputs.schema.json), `{title}`, with the limits of [README.md section 2.2](README.md#22-text-limits). Example: [fixtures/inputs.title.json](fixtures/inputs.title.json).
- **Success:** 200 `RequestCommandResult` with one `request.retitled` event, whose `body` is the new title. The current title writes no event and gives `events: []`. Example: [fixtures/request-command-result.retitled.json](fixtures/request-command-result.retitled.json).
- **Errors:** 422 `invalid_input`: the title breaks the limits; 409 `review_closed`; 409 `invalid_transition`: an agent calls it on a request that has a title.

The user sets or changes the title in every status while the review is open. A title cannot be removed. An agent sets the title only while `title` is null. `summary` becomes the title. A retitle changes neither the status nor `awaiting`, and it updates the headline of the check runs of the linked pull requests.

### Q24 Change the type

- **Request:** `POST /api/v1/requests/{requestId}/type`
- **Authentication:** S
- **Body:** [`TypeInput`](schemas/inputs.schema.json), `{type}`. Example: [fixtures/inputs.type.json](fixtures/inputs.type.json).
- **Success:** 200 `RequestCommandResult` with one `request.retyped` event, whose `body` is the new type. A change to `question` on a request with `requireApproval` true also writes `request.plan_waived`, as the comment box does for a question. The current type writes no event and gives `events: []`.
- **Errors:** 422 `invalid_input`: an unknown type; 409 `invalid_transition`: the request is not `open` or `reopened`, or its suggestion is pending; 409 `review_closed`.

Only the user changes the type, decision D155 in [architecture.md](../architecture.md#11-decisions), and only while no agent holds the request. So the type that the agent reads in the `claim_request` result holds while it works. A change of the type changes neither the status nor `awaiting`. No MCP tool changes it.

### Q25 Change the group

- **Request:** `POST /api/v1/requests/{requestId}/group`
- **Authentication:** S
- **Body:** [`GroupInput`](schemas/inputs.schema.json), `{group}`, with the rules of `Group` in [common.schema.json](schemas/common.schema.json). `group` is required, and null removes the group. Example: [fixtures/inputs.group.json](fixtures/inputs.group.json).
- **Success:** 200 `RequestCommandResult` with one `request.regrouped` event, whose `body` is the new group, or null when the group is removed. The server trims the group. The current group writes no event and gives `events: []`.
- **Errors:** 422 `invalid_input`: `group` is missing or breaks the rules; 409 `invalid_transition`: the request is not `open` or `reopened`, or its suggestion is pending; 409 `review_closed`.

The callers, statuses, and effects are those of [Q24](#q24-change-the-type). Q1 and `list_requests` with `group` find the request under its new group.

## 4. Updates

- **Request:** `GET /api/v1/reviews/{reviewId}/updates`, endpoint [V10](rest-api.md#v10-get-updates)
- **Authentication:** S, B
- **Success:** 200 [`UpdatesPage`](schemas/updates-page.schema.json). Examples: [fixtures/updates-page.first-call.json](fixtures/updates-page.first-call.json) without a cursor, [fixtures/updates-page.cursor.json](fixtures/updates-page.cursor.json) with a cursor.
- **Errors:** 422 `invalid_input` when `cursor` is ahead of the server.

| Query | Type | Default | Notes |
|---|---|---|---|
| `cursor` | integer, 0 or more | none | The `cursor` of the previous response |
| `limit` | integer 1-500 | 100 | Events in cursor mode, requests in null mode |
| `includeOwn` | boolean | false | REST only. The UI sets it to true when it catches up: on the first live-update open of a review, after a reconnect, and when the tab becomes visible again. |

Algorithm. It runs in one read-only REPEATABLE READ transaction:

1. `S` = `tenant.event_seq` read in the snapshot. Every event with `seq <= S` is committed and visible, because numbers are assigned under the tenant row lock in commit order.
2. **Null mode**, without a cursor:
   - `requests` holds the requests of the review whose `awaiting` matches the caller: `agent` for tokens, `user` for sessions. For an agent, requests that another agent holds in `in_progress` are left out.
   - They are sorted by the oldest `lastEventSeq` first, with at most `limit` requests.
   - For each request, `newEvents` holds the events after the latest event of the caller on that request, or all events if the caller never acted. It holds at most the newest 10. `omittedEvents` counts the rest.
   - `reviewEvents` holds the `review.started`, `batch.submitted`, and `review.closed` events of the review, at most the newest 50.
   - `cursor = S` and `hasMore = false`.
3. **Cursor mode:**
   - If `cursor > S`, the call gets 422.
   - It selects the events of the review with `cursor < seq <= S`. It leaves out events whose actor is the caller, unless `includeOwn` is set. They are sorted by `seq`, with at most `limit` events.
   - Request events are grouped under each request in `requestIds`. The groups are sorted by their first `seq`, and each group carries the current `RequestSummary`. Review and batch events go to `reviewEvents`.
   - If more events remain, `hasMore = true` and `cursor` is the last included `seq`. Otherwise `cursor = S`. `omittedEvents` is 0.
4. `awaitingTotal` counts the requests whose `awaiting` matches the caller, with the same rule as null mode.

Example response for `cursor=1842`, [fixtures/updates-page.cursor.json](fixtures/updates-page.cursor.json):

```json
{
  "reviewId": "01K6B3A1B2C3D4E5F6G7H8J9KM",
  "reviewState": "open",
  "cursor": 1850,
  "hasMore": false,
  "awaitingTotal": 1,
  "requests": [
    {"request":{"id":"01K6B3P2A9QRSTVWXYZ0123456","reviewId":"01K6B3A1B2C3D4E5F6G7H8J9KM","repositoryId":"01K6B2Z0R3P0S1T2V3W4X5Y6Z7","status":"in_progress","awaiting":"agent","resolution":null,"closed":false,"anchor":{"kind":"symbol","path":"src/Billing/InvoiceTotals.php","range":{"startLine":38,"endLine":49},"symbol":{"language":"php","kind":"method","fqn":"App\\Billing\\InvoiceTotals::total()"}},"title":null,"summary":"Use Money instead of float for totals.","author":{"kind":"user","userId":"01K6AZZ9Y8X7W6V5T4S3R2Q1P0","agentName":null,"name":"janklan","avatarUrl":"https://avatars.githubusercontent.com/u/1?v=4"},"claimedBy":{"kind":"agent","userId":"01K6AZZ9Y8X7W6V5T4S3R2Q1P0","agentName":"claude-code laptop","name":"claude-code laptop","avatarUrl":null},"claimedAt":"2026-09-29T07:40:00Z","commentCount":1,"commitCount":1,"pendingCommitCount":0,"outdated":false,"createdAt":"2026-09-29T07:20:00Z","updatedAt":"2026-09-29T07:50:00Z","lastEventSeq":1850,"carriedFrom":null,"requireApproval":false,"type":"change","group":null,"suggestion":null,"proposal":null},"newEvents":[{"seq":1850,"eventId":"01K6C2EVT00000000000001850","type":"request.commented","reviewId":"01K6B3A1B2C3D4E5F6G7H8J9KM","requestId":"01K6B3P2A9QRSTVWXYZ0123456","requestIds":["01K6B3P2A9QRSTVWXYZ0123456"],"actor":{"kind":"user","userId":"01K6AZZ9Y8X7W6V5T4S3R2Q1P0","agentName":null,"name":"janklan","avatarUrl":"https://avatars.githubusercontent.com/u/1?v=4"},"occurredAt":"2026-09-29T07:50:00Z","body":"Keep the old method as deprecated for one release.","diff":null,"commentId":"01K6C3C0MMENT0000000000002","question":false,"questions":[],"batchId":null,"commitSha":null,"pullRequestUrl":null,"statusAfter":"in_progress"}],"omittedEvents":0}
  ],
  "reviewEvents": []
}
```

## 5. Drafts

Drafts are the pending batch. They are private to their user and are not events. A user has at most 500 drafts per review. More get 422.

### D1 List drafts

- **Request:** `GET /api/v1/reviews/{reviewId}/drafts`
- **Authentication:** S
- **Success:** 200 [`DraftList`](schemas/lists.schema.json), sorted by `createdAt`. A reply draft has `requestSummary`, the `summary` of its request. Example: [fixtures/lists.draft-list.json](fixtures/lists.draft-list.json).
- **Errors:** common errors only.

It also works on a closed review, so the user can delete drafts that are left.

### D2 Create a draft

- **Request:** `POST /api/v1/reviews/{reviewId}/drafts`
- **Authentication:** S
- **Body:** [`CreateDraftInput`](schemas/inputs.schema.json), one of `{"kind":"new_request","anchor":AnchorInput,"body":"..."}`, the general form `{"kind":"new_request","anchor":null,"body":"..."}`, or `{"kind":"reply","requestId":"...","body":"..."}`. A `new_request` takes `title?`, `requireApproval?` with the default false, `type?` with the default `change`, and `group?`. The submission passes all four to the opened request. Examples: [fixtures/inputs.create-draft-new-request.json](fixtures/inputs.create-draft-new-request.json), [fixtures/inputs.create-draft-general-request.json](fixtures/inputs.create-draft-general-request.json), [fixtures/inputs.create-draft-reply.json](fixtures/inputs.create-draft-reply.json).
- **Success:** 201 [`Draft`](schemas/draft.schema.json) with `Location: /api/v1/drafts/{id}`. Examples: [fixtures/draft.new-request.json](fixtures/draft.new-request.json), [fixtures/draft.new-general-request.json](fixtures/draft.new-general-request.json), [fixtures/draft.reply.json](fixtures/draft.reply.json).
- **Errors:**
  - 404 `not_found`: the request is unknown;
  - 422 `invalid_input`: anchor errors, a `title` or `group` that breaks the limits of [README.md section 2.2](README.md#22-text-limits), the request belongs to another review, an unknown `type`, or a reply with `title`, `requireApproval`, `type`, or `group`;
  - 409 `review_closed`;
  - 409 `repository_unavailable`: the clone is gone, for a `new_request` draft with an anchor.

The server captures and validates the anchor at creation, as in [Q2](#q2-open-a-request). The review commit never changes, so the anchor stays valid until the submission. A `new_request` draft with an absent or null `anchor` is general and has no capture.

### D3 Update a draft

- **Request:** `PATCH /api/v1/drafts/{draftId}`
- **Authentication:** S
- **Body:** [`UpdateDraftInput`](schemas/inputs.schema.json), `{title?, body, requireApproval?, type?, group?, anchor?}`. `title`, `body`, and `group` replace the stored values together, so an absent or null `title` or `group` removes it. An absent or null `requireApproval`, `type`, or `anchor` keeps the value. Example: [fixtures/inputs.update-draft.json](fixtures/inputs.update-draft.json).
- **Success:** 200 [`Draft`](schemas/draft.schema.json)
- **Errors:** 422 `invalid_input` for anchor errors, a `title` or `group` that breaks the limits, an unknown `type`, and `title`, `requireApproval`, `type`, `group`, or `anchor` on a reply draft; 409 `review_closed`; 409 `repository_unavailable`: the clone is gone, for an `anchor`.

`anchor` moves a `new_request` draft (D115). The server captures and validates it as in [D2](#d2-create-a-draft). The draft keeps its ID and its place in the submission order.

### D4 Delete a draft

- **Request:** `DELETE /api/v1/drafts/{draftId}`
- **Authentication:** S
- **Success:** 204, no body. It also works on closed reviews.
- **Errors:** common errors only.

### D5 Submit drafts

- **Request:** `POST /api/v1/reviews/{reviewId}/drafts/submit`
- **Authentication:** S
- **Body:** [`SubmitDraftsInput`](schemas/inputs.schema.json), `{summary?, delivery?, draftIds?}`. `draftIds` names 1 to 500 drafts of the caller in the review. With it, D5 submits only those drafts, and the other drafts stay (D101). Examples: [fixtures/inputs.submit-drafts.json](fixtures/inputs.submit-drafts.json), [fixtures/inputs.submit-one-draft.json](fixtures/inputs.submit-one-draft.json).
- **Success:** 201 [`BatchSubmission`](schemas/batch-submission.schema.json)
- **Errors:** 422 `invalid_input` when there are no drafts, when an ID of `draftIds` is not a draft of the caller in the review, or when `delivery.pullRequest` is true and the repository has no pull requests (D83); 409 `review_closed`; 409 `limit_exceeded` with `limit: requests_per_review` when the `new_request` drafts would pass the limit.

One transaction:

1. takes all drafts of the caller in the review, or the drafts of `draftIds`, sorted by `createdAt`, and creates a `batchId`;
2. for each draft, writes `request.opened` or `request.commented` with that `batchId`. A `new_request` draft opens its request with its title, and a general draft opens a general request;
3. writes `batch.submitted` with `summary`, `delivery`, `requestIds`, and `commentIds`;
4. deletes the drafts.

`delivery` replaces `Review.delivery` (D85). A missing key of it is null. An absent or null `delivery` keeps the stored choice, and so does a `batch.submitted` event without the field. The choice counts for every request of the review, also for one opened before.

Example response, [fixtures/batch-submission.submitted.json](fixtures/batch-submission.submitted.json):

```json
{
  "batchId": "01K6B3P1Z8Y7X6W5V4T3S2R1Q0",
  "reviewId": "01K6B3A1B2C3D4E5F6G7H8J9KM",
  "summary": "First pass over billing.",
  "submittedAt": "2026-09-29T07:20:00Z",
  "seq": 1832,
  "openedRequests": [
    {"id":"01K6B3P2A9QRSTVWXYZ0123456","reviewId":"01K6B3A1B2C3D4E5F6G7H8J9KM","repositoryId":"01K6B2Z0R3P0S1T2V3W4X5Y6Z7","status":"open","awaiting":"agent","resolution":null,"closed":false,"anchor":{"kind":"symbol","path":"src/Billing/InvoiceTotals.php","range":{"startLine":38,"endLine":49},"symbol":{"language":"php","kind":"method","fqn":"App\\Billing\\InvoiceTotals::total()"}},"title":null,"summary":"Use Money instead of float for totals.","author":{"kind":"user","userId":"01K6AZZ9Y8X7W6V5T4S3R2Q1P0","agentName":null,"name":"janklan","avatarUrl":"https://avatars.githubusercontent.com/u/1?v=4"},"claimedBy":null,"claimedAt":null,"commentCount":0,"commitCount":0,"pendingCommitCount":0,"outdated":null,"createdAt":"2026-09-29T07:20:00Z","updatedAt":"2026-09-29T07:20:00Z","lastEventSeq":1830,"carriedFrom":null,"requireApproval":false,"type":"change","group":null,"suggestion":null,"proposal":null}
  ],
  "replies": [
    {"requestId":"01K6B3P2A9QRSTVWXYZ0123457","commentId":"01K6C3C0MMENT0000000000001"}
  ]
}
```

## 6. API tokens

### T1 List API tokens

- **Request:** `GET /api/v1/tokens`
- **Authentication:** S
- **Success:** 200 [`TokenList`](schemas/lists.schema.json) with every token of the user: active, expired, and revoked. It is sorted by `createdAt` descending. Example: [fixtures/lists.token-list.json](fixtures/lists.token-list.json).
- **Errors:** common errors only.

### T2 Create an API token

- **Request:** `POST /api/v1/tokens`
- **Authentication:** S
- **Body:** [`CreateTokenInput`](schemas/inputs.schema.json), `{name, repositoryId?, expiresAt?}`. Example: [fixtures/inputs.create-token.json](fixtures/inputs.create-token.json).
  - `name` becomes the agent name on every event that the token makes.
  - `repositoryId: null` gives the scope `all_repositories`. A repository ID gives the scope `repository`.
  - `expiresAt` is null, which means no expiry, or a time from now plus 1 minute to now plus 366 days.
  - A user has at most 50 active tokens.
- **Success:** 201 [`ApiTokenWithSecret`](schemas/api-token.schema.json)
- **Errors:** 404 `not_found` for `repositoryId`; 422 `invalid_input`.

Secret: `"sm_" + base64url_no_padding(random_bytes(32))`, 46 characters in total. The server stores `hash('sha256', secret)` as lower-case hex, and a `prefix` of the first 9 characters. Only this response contains the secret. The UI shows it once.

Example response, [fixtures/api-token.with-secret.json](fixtures/api-token.with-secret.json):

```json
{
  "id": "01K6C0T0KEN0000000000000AC",
  "name": "codex desktop",
  "scope": "all_repositories",
  "repositoryId": null,
  "repositoryName": null,
  "prefix": "sm_Zm9vYm",
  "state": "active",
  "createdAt": "2026-09-29T08:00:00Z",
  "expiresAt": null,
  "lastUsedAt": null,
  "revokedAt": null,
  "secret": "sm_Zm9vYmFyYmF6cXV4cXV1eGNvcmdlZ3JhdWx0Z2Fyc3A"
}
```

### T3 Revoke an API token

- **Request:** `DELETE /api/v1/tokens/{tokenId}`
- **Authentication:** S
- **Success:** 204, no body. A second revoke also returns 204.
- **Errors:** common errors only.

The endpoint sets `revokedAt`. The row stays, so T1 lists the revoked token.

## 7. Routes outside /api/v1

| Method | Path | Authentication | Purpose |
|---|---|---|---|
| GET | `/`, `/repositories`, `/repositories/{id}`, `/reviews/{id}`, `/reviews/{id}/files/{path}`, `/reviews/{id}/tree/{path}`, `/reviews/{id}/blame/{path}`, `/reviews/{id}/requests`, `/requests/{id}`, `/projects`, `/projects/{key}`, `/projects/{key}/comments`, `/projects/{key}/graph`, `/projects/{key}/board`, `/projects/{key}/{comments,graph,board}/issues/{issueKey}`, `/projects/{key}/settings`, `/projects/{key}/issues/new`, `/issues/{key}`, `/settings` | Session, else a redirect to `/login` | Twig shell page for the React single-page application, with the Reprise entry tags. React Router 8.5.3 in Data Mode renders the screens. |
| GET | `/login` | public | "Sign in with GitHub" when `GITHUB_APP_CLIENT_ID` is not empty. The local sign-in button when the local sign-in is on. With neither: "No sign-in method is configured." |
| GET | `/connect/github` | public. It exists only when `GITHUB_APP_CLIENT_ID` is not empty. | HWIOAuthBundle redirect to GitHub, route `hwi_oauth_service_redirect` |
| GET | `/login/check-github` | public. It exists only when `GITHUB_APP_CLIENT_ID` is not empty. | OAuth callback, which is also the callback URL of the GitHub App. Lists installations and repositories. Creates the tenant and the user at the first sign-in. |
| POST | `/login/local` | public. It exists only when `APP_ENV=dev` and `APP_LOCAL_SIGN_IN` is not empty. | Local sign-in as the user named by `APP_LOCAL_SIGN_IN=<login>`. Creates its tenant and user at first use. A local run needs no GitHub App. |
| GET | `/_e2e/sign-in/{login}` | public. It exists only in the `e2e` environment. | Signs the browser of a full-stack E2E test in as `<login>` |
| POST | `/logout` | session, CSRF | Sign out |
| GET | `/github/installed` | session | Setup URL of the GitHub App. Redirects through `/connect/github?_target_path=/repositories` to list the installations again. |
| GET | `/docs` | public | Documentation index, rendered from `docs/user/index.md` |
| GET | `/docs/{page}` | public | One page of `docs/user/*.md`, rendered as HTML with `twig/markdown-extra` 3.29.0 and `league/commonmark` 2.10.3. Raw HTML is escaped and unsafe links are dropped. `page` must be in a whitelist of slugs built from the directory listing, for example `getting-started`, `local-run`, `connect-your-agent`, `reviewing`. Other values get 404. |
| GET | `/docs/search` | public | Search of the help pages: `?q=` holds the words, cut to 100 characters and split at white space, at most 10. A result is a section of a page, its heading of level 1 or 2 with the text up to the next one, that holds every word in any case. Heading matches come first, then the pages by title and the sections in their order. Each result links to `/docs/<slug>#<id>`, or `/docs#<id>` for the index. HTML, no JSON. |
| GET | `/docs/skill/SKILL.md` | public | Raw skill file from `docs/user/skill/SKILL.md`: `text/markdown; charset=utf-8`, `Content-Disposition: inline; filename="SKILL.md"`. With `?download=1`, `attachment`. ETag is the SHA-256 of the content; `Cache-Control: public, max-age=300`. |
| GET | `/docs/skill/install/SKILL.md` | public | The file that a repository installs for the skill `slopmower`: the frontmatter and the title of `docs/user/skill/SKILL.md`, and a text that tells the agent to read the skill from the MCP resource `slopmower://skills/slopmower`, or from `/docs/skill/SKILL.md` of the host (D158). The headers of `/docs/skill/SKILL.md`, always `inline`. Install: `curl -fsSL https://<host>/docs/skill/install/SKILL.md --create-dirs -o .claude/skills/slopmower/SKILL.md` |
| GET | `/docs/skill-issues/SKILL.md` | public | Raw issues skill file from `docs/user/skill-issues/SKILL.md`, with the headers and the `?download=1` of `/docs/skill/SKILL.md`. |
| GET | `/docs/skill-issues/install/SKILL.md` | public | The file that a repository installs for the skill `slopmower-issues`, as `/docs/skill/install/SKILL.md`, with the resource `slopmower://skills/slopmower-issues` and the page `/docs/skill-issues/SKILL.md`. Install: `curl -fsSL https://<host>/docs/skill-issues/install/SKILL.md --create-dirs -o .claude/skills/slopmower-issues/SKILL.md` |
| GET | `/docs/schemas/v1/{file}.schema.json` | public | The files of `docs/specs/schemas/`, `application/schema+json` |
| GET | `/healthz` | public | Health check of the container: 200 with a short HTML body |
| POST, GET, DELETE | `/_mcp` | bearer | MCP Streamable HTTP. See [mcp.md](mcp.md). |
| POST | `/webhook/github` | HMAC signature | GitHub App webhooks. See [webhooks-and-live-updates.md](webhooks-and-live-updates.md). |
| GET | `/.well-known/mercure` | Mercure cookie | Mercure hub built into FrankenPHP |
