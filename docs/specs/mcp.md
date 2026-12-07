# Slopmower MCP server v1

The MCP server gives coding agents the agent side of the request workflow. It calls the same application services as the REST API and returns the same JSON. Conventions, errors, and versioning are in [README.md](README.md).

## 1. Endpoint and authentication

| Item | Value |
|---|---|
| Endpoint | `https://<host>/_mcp`, Streamable HTTP, through the HTTP transport of `symfony/mcp-bundle` 0.15.0 with `mcp/sdk` 0.9.0. The transport needs `nyholm/psr7`. The local development environment serves `http://localhost:8000/_mcp`. |
| Server name, version | `slopmower`, `1.0.0` |
| Protocol | The handshake era up to 2025-11-25 with MCP sessions, and 2026-07-28 with `server/discover` |
| Sessions | The `file` session store of the bundle, in `var/mcp-sessions`. The default directory is under `%kernel.cache_dir%`, which `cache:clear` removes, so the configuration sets `directory`. One `php` container serves `/_mcp`, so a file store is enough. A shared store is the backlog item `docs/backlog/mcp-session-store.md`. |
| Authentication | Firewall `mcp` with pattern `^/_mcp`, `stateless: true`, and `access_token` with the same token handler as REST. A token scoped to one repository sees only that repository. |
| Actor | Always `agent`: `agentName` is the token name, `userId` is the token owner. A request that the agent opens is a suggestion. |
| Wrong token | HTTP 401 before JSON-RPC, with `WWW-Authenticate: Bearer realm="slopmower", error="invalid_token"` and an Error JSON body. There is no `resource_metadata` parameter. `/.well-known/oauth-protected-resource` answers 404. MCP OAuth comes later: decision D18 and the backlog item `docs/backlog/mcp-oauth.md`. |
| Rate limit | Each `tools/call` consumes the limiters `api_token` and `api_user`, and a refusal is an `isError` result with `rate_limited`. Each HTTP request consumes `mcp_http`, whose refusal is HTTP 429 before JSON-RPC, with `Retry-After`, `X-RateLimit-Limit`, `X-RateLimit-Remaining`, and an Error JSON body. See [README.md](README.md#rate-limits). |

Client configuration in the repository of the developer:

```json
{"mcpServers":{"slopmower":{"type":"http","url":"https://<host>/_mcp","headers":{"Authorization":"Bearer ${SLOPMOWER_TOKEN}"}}}}
```

Bundle configuration, `config/packages/mcp.yaml`:

```yaml
mcp:
  servers:
    slopmower:
      name: slopmower
      version: 1.0.0
      description: Change requests and issues from Slopmower, for the coding agent that works on them.
      instructions: '%app.mcp_instructions%'   # the string in section 2
      transports: { stdio: false, http: true }
      http: { path: /_mcp, allowed_hosts: ['%env(APP_PUBLIC_HOST)%'] }
      session: { store: file, directory: '%kernel.project_dir%/var/mcp-sessions' }
      registry: { tools: ['App\Mcp\Tool\'] }   # the tool classes of section 3
```

`http.allowed_hosts` defaults to localhost only, so a public server must list its host.

## 2. Server instructions

```text
Issues: call list_projects. If a project lists this repository, track each user request that changes code, documentation, or configuration as its issue, and follow the skill slopmower-issues. Otherwise use no issue tool.

Change requests of a Slopmower review of this repository, and a code review that suggests changes: follow the skill slopmower.

A skill is in .claude/skills when it is installed. Else read it as the MCP resource slopmower://skills/<name> before you follow it.
```

## 3. Conventions

- **Tool classes.** Each tool is an invokable class in `App\Mcp\Tool`, named after the tool, for example `ClaimRequestTool` for `claim_request`. `#[McpTool]` on the class holds `name`, `title`, `description`, `annotations`, and `outputSchema`. Autoconfiguration tags the class `mcp.tool`, and the bundle builds the input schema from the parameters of `__invoke()` at compile time: a parameter without a default is required, a backed enum gives its `enum`, and `#[Schema]` adds the description and the limits. `App\Mcp\Tool\Input` holds the patterns, the texts, and the item schema of `questions` that several tools share. `ToolsListContractTest` compares `tools/list` with `tests/Fixtures/mcp/tools-list.json`, in which `outputSchema` names its `BundledSchemas` constant (D142).
- **Adapter.** Each tool runs through `App\Mcp\ToolCall::run()`. The SDK casts each argument to its parameter type, so parameters are scalars, backed enums, lists of strings, and the `questions` lists of `reply_to_request` and `comment_on_issue`, whose objects the input schema checks. Before the input check, `App\Mcp\StringArgumentListener` casts a string argument of a `tools/call`: for an input of type `integer` or `["null", "integer"]` a string that matches `^-?[0-9]+$`, has no leading zero, and fits a 64-bit integer to that integer, and for an input of type `boolean` or `["null", "boolean"]` the string `true` or `false` to that boolean. A client sends an input that its older `tools/list` lacks as a string (D146). The input check then runs on the cast value, and any other string still gets -32602. Each tool calls the same application service as REST, and `ToolCall::run()` leaves out each member of an object whose value is null, at any depth (D159). A list keeps its items, an empty list stays, and an object whose members are all null stays `{}`. Each actor of a result is `{kind, name}`, [`actor.schema.json#/$defs/ToolActor`](schemas/actor.schema.json), and each requester and assignee is `{kind, name}`, [`issue.schema.json#/$defs/ToolIssueParty`](schemas/issue.schema.json): an agent needs neither the user ID nor the avatar URL, and an agent actor has its name once (D170). The `details` of an error keep the whole actor. So `structuredContent` equals the REST JSON with these short actors and without its null members, and `content[0].text` holds the same data as compact JSON. A client reads an absent member as null. One exception: the request write tools of sections 4.6 to 4.15, 4.17, and 4.18 return a short copy of the REST result, [`request-write-result.schema.json`](schemas/request-write-result.schema.json). It has the state of each request and the IDs of the new events, and no text that the call sent (D160). `get_request` returns the whole request. Also, `list_comments` and `get_issue_updates` name the issue of each item by its key, and list the summary of each issue once in `issues` (D161). The issue tools of sections 4.19 to 4.31 call `App\Application\IssueCommands` and `App\Application\Query\IssueQuery`, as the REST endpoints of [rest-api-issues.md](rest-api-issues.md) do. Nine of them have a REST endpoint: `list_projects`, `list_issues`, `get_issue`, `create_issue`, `update_issue`, `set_issue_status`, `comment_on_issue`, `list_comments`, and `get_issue_updates`.
- **Output schemas.** Each output schema is a bundled copy of a file in [schemas/](schemas/): the root with `type: "object"`, `properties`, and `required` at the top level, plus a `$defs` section with every referenced definition, with each `$ref` rewritten to `#/$defs/<Name>`. A reference to `actor.schema.json` takes `ToolActor`, and a reference to `IssueParty` takes `ToolIssueParty` (D170). The command `bin/console app:schema:bundle` generates `src/Mcp/BundledSchemas.php` with one `public const array` per root, which `outputSchema` of `#[McpTool]` names. A test fails when the generated file differs from the output of the command. In the bundled copy each closed set is open: a node with `enum` becomes `anyOf` of the `enum` and `{"type": "string"}`, except an `enum` under `if` or `not`, where an open set changes a condition or refuses every string. So a client that validates against an older `tools/list` accepts a new value (D135). The bundled copy also has no value limit: `maxLength`, `minLength`, `pattern`, `maximum`, `minimum`, `exclusiveMaximum`, `exclusiveMinimum`, `multipleOf`, `maxItems`, `minItems`, `maxContains`, `minContains`, `maxProperties`, and `minProperties` with a scalar value are removed, except under `if` or `not`, where a removed limit changes a condition or tightens the check. So such a client accepts a value within a raised limit (D146). The bundled copy has no `required` list either, except under `if` or `not`, because a result leaves out its null members (D159). The schema files keep the closed sets, the limits, and `required`. The tests validate each REST result against its schema file, each tool result against its `outputSchema`, and each fixture of a tool result, without its null members, against its bundled copy.
- **Annotations.** All tools set `destructiveHint: false` and `openWorldHint: false`. The read tools set `readOnlyHint: true` and `idempotentHint: true`. The table in section 4 lists them per tool.
- **Domain errors.** The adapter catches `DomainError` and throws `ToolCallException(json_encode(['error' => ['code' => ..., 'message' => ..., 'details' => ...]]))`. The SDK turns that into `{"isError": true, "content": [{"type": "text", "text": "<Error JSON>"}]}`, with **no `structuredContent`**. So clients that validate `structuredContent` against the `outputSchema` do not reject the error.
- **Rate limits.** The adapter consumes the limiters of [README.md](README.md#rate-limits) before each tool runs, so every tool can return `rate_limited`. The tool lists below do not repeat it.
- **Other exceptions.** The adapter catches every other `Throwable`, logs it, and throws `ToolCallException` with code `internal_error`. The agent therefore never gets a bare -32603.
- **Protocol-level errors.** The SDK answers these before the tool runs. An unknown tool gives JSON-RPC error -32602 without `data`. Arguments that violate `inputSchema` give -32602 with `data.validation_errors`. Any `inputSchema` keyword can fail, for example `pattern`, `minLength`, `maximum`, `enum`, `type`, or a missing required field. Semantic checks give `isError` with `invalid_input`, for example a body of whitespace only, or a reason shorter than 20 characters after trimming.
- **Patterns.** Each input `pattern` equals the pattern of its definition in [common.schema.json](schemas/common.schema.json): `Ulid`, `CommitSha`, `CommitShaPrefix`, `PullRequestUrl`, `ProjectKey`, `IssueKey`, or `NoNulText` for every other string. PostgreSQL cannot store a NUL byte. A test checks each pattern.

## 4. Tools

The title, the description, the input schema, and the annotations of each tool are in its class in [src/Mcp/Tool/](../../src/Mcp/Tool/), as section 3 says. The table and the sections below give the output, the behaviour, the errors, and an example.

| Tool | Title | `readOnlyHint` | `idempotentHint` | Output schema | REST |
|---|---|---|---|---|---|
| [`list_repositories`](#41-list_repositories) | List repositories | true | true | [`lists.schema.json#/$defs/RepositoryPage`](schemas/lists.schema.json) | [R1](rest-api.md#r1-list-repositories) |
| [`list_reviews`](#42-list_reviews) | List reviews | true | true | [`lists.schema.json#/$defs/ReviewPage`](schemas/lists.schema.json) | [V2](rest-api.md#v2-list-reviews) |
| [`list_requests`](#43-list_requests) | List requests | true | true | [`lists.schema.json#/$defs/RequestPage`](schemas/lists.schema.json) | [Q1](rest-api-requests.md#q1-list-requests) |
| [`get_updates`](#44-get_updates) | Get updates | true | true | [`updates-page.schema.json`](schemas/updates-page.schema.json) | [V10](rest-api-requests.md#4-updates) |
| [`get_request`](#45-get_request) | Get request | true | true | [`request.schema.json`](schemas/request.schema.json) | [Q3](rest-api-requests.md#q3-get-a-request) |
| [`claim_request`](#46-claim_request) | Claim request | false | true | [`request-write-result.schema.json`](schemas/request-write-result.schema.json) | [Q5](rest-api-requests.md#q5-claim-a-request) |
| [`release_request`](#47-release_request) | Release request | false | false | [`request-write-result.schema.json`](schemas/request-write-result.schema.json) | [Q6](rest-api-requests.md#q6-release-a-request) |
| [`reply_to_request`](#48-reply_to_request) | Reply to request | false | false | [`request-write-result.schema.json`](schemas/request-write-result.schema.json) | [Q4](rest-api-requests.md#q4-comment-on-a-request) |
| [`link_commits`](#49-link_commits) | Link commits | false | true | [`request-write-result.schema.json#/$defs/LinkCommitsWriteResult`](schemas/request-write-result.schema.json) | [Q7](rest-api-requests.md#q7-link-a-commit-to-requests) |
| [`unlink_commit`](#410-unlink_commit) | Unlink commit | false | false | [`request-write-result.schema.json`](schemas/request-write-result.schema.json) | [Q8](rest-api-requests.md#q8-unlink-a-commit) |
| [`mark_ready_for_review`](#411-mark_ready_for_review) | Mark ready for review | false | false | [`request-write-result.schema.json`](schemas/request-write-result.schema.json) | [Q10](rest-api-requests.md#q10-mark-ready-for-review) |
| [`mark_wont_do`](#412-mark_wont_do) | Mark won't do | false | false | [`request-write-result.schema.json`](schemas/request-write-result.schema.json) | [Q11](rest-api-requests.md#q11-mark-wont-do) |
| [`propose_solution`](#413-propose_solution) | Propose solution | false | false | [`request-write-result.schema.json`](schemas/request-write-result.schema.json) | [Q14](rest-api-requests.md#q14-propose-a-solution) |
| [`link_pull_request`](#414-link_pull_request) | Link pull request | false | true | [`request-write-result.schema.json#/$defs/LinkPullRequestWriteResult`](schemas/request-write-result.schema.json) | [Q17](rest-api-requests.md#q17-link-a-pull-request-to-requests) |
| [`unlink_pull_request`](#415-unlink_pull_request) | Unlink pull request | false | false | [`request-write-result.schema.json`](schemas/request-write-result.schema.json) | [Q19](rest-api-requests.md#q19-unlink-a-pull-request) |
| [`start_review`](#416-start_review) | Start review | false | false | [`review.schema.json`](schemas/review.schema.json) | [V1](rest-api.md#v1-start-a-review) |
| [`suggest_request`](#417-suggest_request) | Suggest request | false | false | [`request-write-result.schema.json`](schemas/request-write-result.schema.json) | [Q20](rest-api-requests.md#q20-suggest-a-request) |
| [`set_request_title`](#418-set_request_title) | Set request title | false | false | [`request-write-result.schema.json`](schemas/request-write-result.schema.json) | [Q23](rest-api-requests.md#q23-set-the-title) |
| [`list_projects`](#419-list_projects) | List projects | true | true | [`lists.schema.json#/$defs/ProjectPage`](schemas/lists.schema.json) | [P1](rest-api-issues.md#p1-list-projects) |
| [`list_issues`](#420-list_issues) | List issues | true | true | [`lists.schema.json#/$defs/IssuePage`](schemas/lists.schema.json) | [I1](rest-api-issues.md#i1-list-issues) |
| [`get_issue`](#421-get_issue) | Get issue | true | true | [`issue.schema.json#/$defs/IssueSelection`](schemas/issue.schema.json) | [I2](rest-api-issues.md#i2-get-an-issue) |
| [`create_issue`](#422-create_issue) | Create issue | false | false | [`issue.schema.json#/$defs/IssueWriteResult`](schemas/issue.schema.json) | [I6](rest-api-issues.md#i6-create-an-issue) |
| [`update_issue`](#423-update_issue) | Update issue | false | true | [`issue.schema.json#/$defs/IssueWriteResult`](schemas/issue.schema.json) | [I7](rest-api-issues.md#i7-change-an-issue) |
| [`set_issue_status`](#424-set_issue_status) | Set issue status | false | false | [`issue.schema.json#/$defs/IssueWriteResult`](schemas/issue.schema.json) | [I8](rest-api-issues.md#i8-set-the-status) |
| [`comment_on_issue`](#425-comment_on_issue) | Comment on issue | false | false | [`issue.schema.json#/$defs/IssueWriteResult`](schemas/issue.schema.json) | [I3](rest-api-issues.md#i3-comment-on-an-issue) |
| [`link_issues`](#426-link_issues) | Link issues | false | false | [`issue.schema.json#/$defs/IssueWriteResult`](schemas/issue.schema.json) | none yet |
| [`approve_plan`](#427-approve_plan) | Approve plan | false | false | [`issue.schema.json#/$defs/IssueWriteResult`](schemas/issue.schema.json) | none. [I4](rest-api-issues.md#i4-approve-the-plan) is the approval of a user. |
| [`list_comments`](#428-list_comments) | List comments | true | true | [`lists.schema.json#/$defs/ListCommentsResult`](schemas/lists.schema.json) | [I5](rest-api-issues.md#i5-list-the-comments-of-a-project) |
| [`get_issue_updates`](#429-get_issue_updates) | Get issue updates | true | true | [`issue.schema.json#/$defs/GetIssueUpdatesResult`](schemas/issue.schema.json) | [I10](rest-api-issues.md#i10-get-the-updates-of-a-project) |
| [`yolo_set_approval`](#430-yolo_set_approval) | Set approval in YOLO mode | false | true | [`issue.schema.json#/$defs/IssueWriteResult`](schemas/issue.schema.json) | none |
| [`yolo_release_claim`](#431-yolo_release_claim) | Release claim in YOLO mode | false | true | [`issue.schema.json#/$defs/IssueWriteResult`](schemas/issue.schema.json) | none. [I11](rest-api-issues.md#i11-release-the-claim) is the release of a user. |

Every tool sets `destructiveHint: false` and `openWorldHint: false`.

### 4.1 `list_repositories`

- **Output:** [`lists.schema.json#/$defs/RepositoryPage`](schemas/lists.schema.json).
- **Behaviour:** as REST R1 without the `name` and `source` filters.
- **Errors:** `invalid_input` for the cursor.
- **Example:** arguments `{}`. `structuredContent`: [fixtures/lists.repository-page.json](fixtures/lists.repository-page.json).

### 4.2 `list_reviews`

- **Output:** [`lists.schema.json#/$defs/ReviewPage`](schemas/lists.schema.json).
- **Behaviour:** `repository` is resolved as in [README.md section 7](README.md#7-repository-sources-names-and-commit-availability). Otherwise as REST V2 with `state=open`, or `state=all` when `includeClosed` is true.
- **Errors:** `not_found` for the repository, `invalid_input`.
- **Example:** arguments `{"repository":"acme/billing"}`. `structuredContent`: [fixtures/lists.review-page.json](fixtures/lists.review-page.json).

### 4.3 `list_requests`

- **Output:** [`lists.schema.json#/$defs/RequestPage`](schemas/lists.schema.json).
- **Behaviour:** REST Q1 with `sort=created`. `group` returns the requests of one group, which are one unit of feedback (D103): the skill `slopmower`, section 4.
- **Errors:** `not_found`, `invalid_input` for a cursor sent with other filters.
- **Example:** arguments `{"review":"01K6B3A1B2C3D4E5F6G7H8J9KM"}`. `structuredContent`: [fixtures/lists.request-page.json](fixtures/lists.request-page.json).

### 4.4 `get_updates`

- **Output:** [`updates-page.schema.json`](schemas/updates-page.schema.json).
- **Behaviour:** the algorithm of [rest-api-requests.md section 4](rest-api-requests.md#4-updates) with `includeOwn=false`.
- **Errors:** `not_found`, `invalid_input` for a cursor ahead of the server.
- **Example:** arguments `{"review":"01K6B3A1B2C3D4E5F6G7H8J9KM"}` give [fixtures/updates-page.first-call.json](fixtures/updates-page.first-call.json). Arguments `{"review":"01K6B3A1B2C3D4E5F6G7H8J9KM","cursor":1842}` give [fixtures/updates-page.cursor.json](fixtures/updates-page.cursor.json).

### 4.5 `get_request`

- **Output:** [`request.schema.json`](schemas/request.schema.json).
- **Behaviour:** REST Q3. `pullRequests` holds the state and the title of each linked pull request. `delivery` is the effective delivery choice of D85, `capabilities` says what the host offers, `type` says what the user asks for (D102): the skill `slopmower`, section 4, and `group` names the unit of feedback of the request (D103): the skill `slopmower`, section 4. `anchor.snapshot` holds the code text rebuilt from the blob, or null text fields when the rebuild fails (D113). On a `browser` repository `anchor.snapshot` and `excerpt` are null and `context` is ignored (D114): the agent reads the file at the commit of the anchor.
- **Errors:** `not_found`, `invalid_input` for an ambiguous prefix, `commit_not_found`, `repository_unavailable`. On `pass_through` an ambiguous prefix gives `commit_not_found`, because GitHub answers it as a missing commit.
- **Example:** arguments `{"id":"01K6B3P2A9QRSTVWXYZ0123456","at":"a1b2c3d4e5f60718293a4b5c6d7e8f9012345678"}` give [fixtures/request.in-progress.json](fixtures/request.in-progress.json). Arguments `{"id":"01K6B3P2A9QRSTVWXYZ0123457","context":2}` give [fixtures/request.with-excerpt.json](fixtures/request.with-excerpt.json).

### 4.6 `claim_request`

- **Output:** [`request-write-result.schema.json`](schemas/request-write-result.schema.json).
- **Behaviour:** REST Q5.
- **Errors:** `not_found`, `review_closed`, `invalid_transition`.
- **Example:** arguments `{"id":"01K6B3P2A9QRSTVWXYZ0123456"}` give the members of [fixtures/request-command-result.claim.json](fixtures/request-command-result.claim.json) that the short result has. The error when another agent holds the request: [fixtures/error.invalid-transition.json](fixtures/error.invalid-transition.json).

### 4.7 `release_request`

- **Output:** [`request-write-result.schema.json`](schemas/request-write-result.schema.json).
- **Behaviour:** REST Q6.
- **Errors:** `not_found`, `review_closed`, `invalid_transition`.
- **Example:** arguments `{"id":"01K6B3P2A9QRSTVWXYZ0123457","note":"The fix needs a schema change. I stop here."}` give the members of [fixtures/request-command-result.release.json](fixtures/request-command-result.release.json) that the short result has.

### 4.8 `reply_to_request`

- **Output:** [`request-write-result.schema.json`](schemas/request-write-result.schema.json).
- **Behaviour:** REST Q4.
- **Errors:** `not_found`, `review_closed`, `invalid_input` for a body of whitespace only without questions, or a question that breaks a rule of D107.
- **Questions:** D107. Each item of `questions` is a question in one line and an optional Markdown `detail`. The comment is a question, also without `question: true`. The web UI shows the questions above the reply box with "Yes", "No", and a text field. The user's answer is a `request.commented` entry whose `questions` repeat each question with its `answer`, and whose body can be empty.
- **Example:** arguments ``{"id":"01K6B3P2A9QRSTVWXYZ0123457","body":"Two questions before I change the shipping totals.","questions":[{"question":"Should `TaxRounding` also cover the shipping totals?","detail":"The shipping lines round per line today. `TaxRounding` rounds once per invoice."},{"question":"Keep the old `round()` helper as deprecated?"}]}`` give the members of [fixtures/request-command-result.question.json](fixtures/request-command-result.question.json) that the short result has.

### 4.9 `link_commits`

- **Output:** [`request-write-result.schema.json#/$defs/LinkCommitsWriteResult`](schemas/request-write-result.schema.json).
- **Behaviour:** REST Q7. One commit, 1 to 50 request IDs of one review, full SHA only. Linking an existing pair again is a no-op.
- **Errors:** `not_found`, `review_closed`, `invalid_transition`, `invalid_input` for requests from several reviews.
- **Example:** arguments `{"commitSha":"a1b2c3d4e5f60718293a4b5c6d7e8f9012345678","requestIds":["01K6B3P2A9QRSTVWXYZ0123456","01K6B3P2A9QRSTVWXYZ0123457"],"note":"One refactoring covers both."}` give the members of [fixtures/link-commits-result.available.json](fixtures/link-commits-result.available.json) that the short result has. An unpushed commit gives [fixtures/request-write-result.link-commits.json](fixtures/request-write-result.link-commits.json), with `state` `pending`.

### 4.10 `unlink_commit`

- **Output:** [`request-write-result.schema.json`](schemas/request-write-result.schema.json).
- **Behaviour:** REST Q8.
- **Errors:** `not_found`, `review_closed`, `invalid_transition`, `invalid_input` when the commit is not linked.
- **Example:** arguments `{"commitSha":"e5f6a7b8c9d0e1f2a3b4c5d6e7f8091a2b3c4d5e","requestId":"01K6B3P2A9QRSTVWXYZ0123457"}`. The result has the shape of [fixtures/request-write-result.proposed.json](fixtures/request-write-result.proposed.json) with the ID of one `commit.unlinked` event.

### 4.11 `mark_ready_for_review`

- **Output:** [`request-write-result.schema.json`](schemas/request-write-result.schema.json).
- **Behaviour:** REST Q10.
- **Errors:** `not_found`, `review_closed`, `invalid_transition`, `commits_not_available`, `repository_unavailable`, `invalid_input`.
- **Example:** arguments `{"id":"01K6B3P2A9QRSTVWXYZ0123456","note":"..."}` give the members of [fixtures/request-command-result.ready.json](fixtures/request-command-result.ready.json) that the short result has. A pending link gives [fixtures/error.commits-not-available.json](fixtures/error.commits-not-available.json).

### 4.12 `mark_wont_do`

- **Output:** [`request-write-result.schema.json`](schemas/request-write-result.schema.json).
- **Behaviour:** REST Q11.
- **Errors:** `not_found`, `review_closed`, `invalid_transition`, `invalid_input` for fewer than 20 characters after trimming.
- **Example:** arguments as in [fixtures/inputs.wont-do.json](fixtures/inputs.wont-do.json) plus `id`. The result has the shape of [fixtures/request-write-result.proposed.json](fixtures/request-write-result.proposed.json) with status `wont_do`, `awaiting: user`, no `proposal`, and the ID of one `request.wont_do` event.

### 4.13 `propose_solution`

- **Output:** [`request-write-result.schema.json`](schemas/request-write-result.schema.json).
- **Behaviour:** REST Q14. The user approves with Q15, or replies to ask for changes. The approval has no tool.
- **Errors:** `not_found`, `review_closed`, `invalid_transition`, `invalid_input` for a plan of whitespace only or of more than 1,500 characters (D145), or a diff that is not a git diff of 1 to 9 files.
- **Example:** arguments as in [fixtures/inputs.propose-solution.json](fixtures/inputs.propose-solution.json) plus `id` give [fixtures/request-write-result.proposed.json](fixtures/request-write-result.proposed.json).

### 4.14 `link_pull_request`

- **Output:** [`request-write-result.schema.json#/$defs/LinkPullRequestWriteResult`](schemas/request-write-result.schema.json).
- **Behaviour:** REST Q17. One URL, 1 to 50 request IDs of one review. Linking an existing pair again is a no-op; for a GitHub repository the number identifies the pull request. The link changes neither the status nor `awaiting`. For a GitHub repository, the server then reads the state of the pull request for `get_request`.
- **Errors:** `not_found`, `review_closed`, `invalid_transition`, `invalid_input` for requests from several reviews, a pull request of another GitHub repository, or a review of a local repository, which has no pull requests.
- **Example:** arguments as in [fixtures/inputs.link-pull-request.json](fixtures/inputs.link-pull-request.json) give [fixtures/request-write-result.link-pull-request.json](fixtures/request-write-result.link-pull-request.json).

### 4.15 `unlink_pull_request`

- **Output:** [`request-write-result.schema.json`](schemas/request-write-result.schema.json).
- **Behaviour:** REST Q19. For a GitHub repository the number identifies the pull request, and a linked URL with an earlier name of the repository is accepted too. The unlink changes neither the status nor `awaiting`.
- **Errors:** `not_found`, `review_closed`, `invalid_transition`, `invalid_input` when the URL breaks the rule of Q17 and is not a linked URL, or is not linked to the request.
- **Example:** arguments `{"url":"https://github.com/acme/billing/pull/42","requestId":"01K6B3P2A9QRSTVWXYZ0123457"}`. The result has the shape of [fixtures/request-write-result.proposed.json](fixtures/request-write-result.proposed.json) with the ID of one `pull_request.unlinked` event.

### 4.16 `start_review`

- **Output:** [`review.schema.json`](schemas/review.schema.json).
- **Behaviour:** `repository` is resolved as in [README.md section 7](README.md#7-repository-sources-names-and-commit-availability). Otherwise as REST V1 with the body `{ref, title}`. `startedBy` is the agent. Only the user closes the review.
- **Errors:** `not_found` for the repository, `invalid_input` for a malformed ref or an ambiguous SHA prefix, `commit_not_found`, `repository_unavailable`, `limit_exceeded` for `open_reviews`. On `pass_through` an ambiguous SHA prefix gives `commit_not_found`, because GitHub answers it as a missing commit.
- **Example:** arguments `{"repository":"acme/billing","ref":"main"}`. The result has the shape of [fixtures/review.open.json](fixtures/review.open.json) with the agent in `startedBy`.

### 4.17 `suggest_request`

- **Output:** [`request-write-result.schema.json`](schemas/request-write-result.schema.json).
- **Behaviour:** REST Q20 with `title`, `body`, and `diff`. The flat parameters form the `anchor` of `SuggestRequestInput`: `anchorKind` is `kind`, `path` is `path`, `startLine` and `endLine` form `range`, and `symbol` is `symbol.fqn`. They go to the same anchor capture as Q20, which checks that the kind and the parameters agree. With `anchorKind` null, the suggestion is general, and `path`, `startLine`, `endLine`, and `symbol` must be null.
- **Errors:** `not_found`, `review_closed`, `repository_unavailable`, and `invalid_input` for the anchor errors of Q2, for example parameters that do not agree with `anchorKind`, for a title or a body of whitespace only, for a title with a line break, for a diff that is not a git diff of 1 to 9 files, or for a 501st pending suggestion in the review, and `limit_exceeded` for `requests_per_review`.
- **Example:** arguments `{"review":"01K6B3A1B2C3D4E5F6G7H8J9KM","anchorKind":"line","path":"src/Billing/InvoiceTotals.php","startLine":55,"endLine":55}` plus the `title`, the `body`, and the `diff` of [fixtures/inputs.suggest-request.json](fixtures/inputs.suggest-request.json) give the members of [fixtures/request-command-result.suggested.json](fixtures/request-command-result.suggested.json) that the short result has.

### 4.18 `set_request_title`

- **Output:** [`request-write-result.schema.json`](schemas/request-write-result.schema.json).
- **Behaviour:** REST Q23 with the body `{title}`. An agent sets the title only while `title` is null, in any status. The title changes neither the status nor `awaiting`.
- **Errors:** `not_found`, `review_closed`, `invalid_transition` when the request has a title, `invalid_input` for a title of whitespace only or with a line break.
- **Example:** arguments `{"id":"01K6B3P2A9QRSTVWXYZ012345C"}` plus the `title` of [fixtures/inputs.title.json](fixtures/inputs.title.json) give the members of [fixtures/request-command-result.retitled.json](fixtures/request-command-result.retitled.json) that the short result has.

### Issue tools

Sections 4.19 to 4.31 are the issue tracker (D116 to D118, D121 to D124, D126, D128 to D130, D133, D134, D137, D148). A project has issues, and a repository belongs to at most one project. An issue is named by its key, `<project key>-<number>`, for example `SM-12`, and the number counts per project. The tools take the keys `project`, `issue`, and `target`, not ULIDs. The REST endpoints of [rest-api-issues.md](rest-api-issues.md) share the model and the rules of this section.

- **Visibility.** A token of one repository sees only the project of that repository, with its issues. A project without a repository is invisible to it. Any other key gets `not_found`.
- **Sections.** An issue has the Markdown sections `problem`, `acceptanceCriteria`, `plan`, `result`, `followUps`, and `notes`, each null or at most 65,536 characters. `problem`, `acceptanceCriteria`, `plan`, and `result` are for the user. `acceptanceCriteria` says how to tell that the issue is done, as outcomes that the user can see (D147). A new version keeps the plan approval, and `acceptanceCriteria` is no part of the plan revision. `notes` is the working memory of the agents: research with sources, steps with files, tests, and progress (D143). A `notes` version keeps the plan approval, and `notes` is no part of the plan revision, so an agent writes it in every open status. A new text of an agent in `problem`, `acceptanceCriteria`, `plan`, or `result` has at most 1,500 characters: a longer one is refused with `invalid_input` on its field, and the message points to `notes` (D144, D147). A new text of an agent in `followUps` has at most 4,000 characters, and in `notes` at most 15,000, also after the join of `notesSection`. A comment body of an agent has at most 4,000 characters, and a `reviewNote` of `approve_plan` and a `note` of `set_issue_status` at most 3,000. A longer text is refused with `invalid_input` on its field, and the message says to shorten the text or split it into parts (D169). A text of a user has none of these limits. A text that equals the stored one is no new text.
- **Category.** `category` of `Issue` and `IssueSummary` is an `IssueCategory` of [common.schema.json](schemas/common.schema.json) (D133). `bug`: something that exists is wrong against its specification, its documentation, or its evident intent. `change`: all else, so a feature, an alteration, a refactoring, or an upgrade. The `problem` of a bug says what is wrong and how to see it; of a change, what is wanted. The `acceptanceCriteria` of a bug say what is expected.
  - `create_issue` needs `category`, with no default. `update_issue` changes it. The change writes a `field_changed` entry and does not set `updatedAt`.
  - An issue stored without a category reads as `change`.
- **Statuses.** `draft`: the problem is incomplete. `backlog`: the problem is complete, and the work waits. `todo`: ready for work. `in_progress`: in work. `in_review`: the work is ready and not merged, and waits for the review of the requester. `approved`: the requester accepted the work, and the assignee merges it. `done`: the work is on the default branch. `wont_do`: not done. `done` and `wont_do` end an issue.
- **Who has the next step.** An issue has a `requester` and an `assignee`, each an `IssueParty` of [issue.schema.json](schemas/issue.schema.json) (D134): `user` with the ID and the login of a user, or `agent`, any agent of the tenant. The requester asks for the work, reviews it, and accepts it. The assignee does it.
  - `create_issue` takes `requester` and `assignee`, each `user` or `agent`. `user` is the user of the caller: the signed-in user, or the user of the token. By default the requester is `user` and the assignee is `agent`. `update_issue` changes them with a `field_changed` entry, and sets `updatedAt`.
  - `waitingFor` of `Issue` and `IssueSummary` is `requester` or `assignee`: the role of the party with the next step. It is null in `backlog`, `done`, and `wont_do`, and set in each other status. A change of the requester or the assignee changes the party that the issue waits for, not its `waitingFor`.
  - `set_issue_status` takes `waitingFor`. Without it, a new status takes its default: the requester in `draft` and `in_review`; the assignee in `todo`, `in_progress`, and `approved`; nobody in `backlog`, `done`, and `wont_do`. In the status that the issue has, the issue keeps its `waitingFor`.
  - A hand-over is the status that the issue has with the other `waitingFor`. Every actor hands over, an agent also from a waiting user to an agent. It writes a `status_changed` entry with `from` equal to `to`. `comment_on_issue` with `waitingFor` hands over with the comment (4.25). `allowedStatuses` does not list the status that the issue has, and the hand-over is allowed in addition.
  - Each `status_changed` entry has the `waitingFor` after the change.
  - `list_issues` with `waitingForKind` returns the issues whose `waitingFor` names a party of that kind. An agent works on an issue that waits for an agent, and leaves an issue that waits for a user.
- **Thread.** Each write that changes the issue appends its entry in the same transaction and sets `updatedAt`. The entry gets the next number of the sequence of its project, which is the cursor of `get_issue_updates` (D128). The entry kinds are `comment`, `status_changed`, `section_changed`, `plan_approved`, and `field_changed`. No write changes or removes a stored entry. A `section_changed` entry stores the new text, so it is one version of its section. The plan revision of an issue is the ID of the newest `section_changed` entry of `plan`.
- **Replaced entries.** A new version replaces an entry, and the replaced entry stays in the thread (D123). `replacedBy` of an entry is the ID of the entry that replaced it, and null for a current entry. `replaces` is the ID of the entry that it replaced, or null.
  - A `section_changed` entry is replaced by the next entry of its section. The server reads this from the order of the entries and stores nothing for it.
  - A `comment` is replaced by the comment that names it in `replaces`. A comment is replaced only once: a third version names the second one. An agent replaces only a comment of an agent, because a user controls the text of a user.
  - A `plan_approved` entry whose `planRevision` is not the plan revision of the issue is replaced by the plan version after the one that it approved. Its `replaces` is null.
  - A `status_changed` entry is never replaced.
  - `thread` of `get_issue` is the current content: no replaced entry, and only the entries with text: a `comment`, a `status_changed` entry with a `note`, and a `plan_approved` entry with a `reviewNote`. The issue has the result of the other entries. With `history: true` it has every entry, and a `section_changed` entry has the text of its version in `body`. `list_comments` returns no replaced comment.
- **Results.** A tool returns only what the agent asks for (D156).
  - Each issue write returns [`IssueWriteResult`](schemas/issue.schema.json): `key`, `status`, `waitingFor`, `approval`, `claim`, `planRevision`, `planApproved`, `allowedStatuses`, `updatedAt`, and `entryId`. It has no text of the issue, no link, and no entry. `planApproved` is true when the plan of `planRevision` has an approval. Whether that approval is enough for the approval mode is in `allowedStatuses`. `entryId` is the ID of the new comment of `comment_on_issue`, and null for every other write.
  - `get_issue` returns [`IssueSelection`](schemas/issue.schema.json). `issue` always has the members of the write result without `entryId`, plus `title`, `category`, `requester`, `assignee`, and `sectionChars`, the size of each section in characters. Each other part comes only when `fields` names it, and a part that `fields` does not name is absent. `createdBy`, `createdAt`, `lastActivityAt`, and `project` are in REST I2 without `fields` only.
  - A size is a count of characters, not of bytes: `sectionChars`, `chars` of an item of `notesOutline`, and `chars` of an entry.
- **Rank.** The issues of a project have one rank sequence, the lowest first, which is the order of the user (D137). `list_issues` returns it by default, with the bugs first, so bugs and changes are ranked apart. `create_issue` takes `priority`, the place of the new issue among the open issues of its category, as REST [I6](rest-api-issues.md#i6-create-an-issue) says. Only a user moves an issue, with REST [I13](rest-api-issues.md#i13-move-an-issue), and no tool does.
- **Activity.** Activity is a thread entry after the creation: a comment, a status change, a section version, a plan approval, or a field change. `lastActivityAt` of `Issue` and `IssueSummary` is the time of the newest one, and null without one (D137). A creation, a link, a move, and a release are no activity.
- **Links.** A pair of issues has at most one link, with a note and a kind of `IssueLinkKind` of [common.schema.json](schemas/common.schema.json) (D126). `relates` is a link without a dependency. `blocked_by` says that the issue of the call waits for its target: the target comes first. `get_issue` shows a link on both issues, and the `blocked_by` link reads as `blocks` on the target. A cycle of `blocked_by` links is not refused. REST [I9](rest-api-issues.md#i9-get-the-dependency-graph-of-a-project) returns the dependencies of a project for the web UI, and has no tool.
- **Labels.** A `comment` entry has a `label` of the closed set `CommentLabel` of [common.schema.json](schemas/common.schema.json), which says what the comment is: `comment`, `decision`, `question`, `answer`, `dismissal`, `finding`, `deviation`, `scope_creep`, `review`, or `coordination`. A `decision` is a choice about the product or the design. A `coordination` comment is an agreement between agents, for example the order of merges: the issue page and the comments page hide it until the user shows it (D168). A comment stored without a label reads as `comment`. An entry of another kind has `label` null (D121). The server sets `question`, `answer`, and `dismissal`, as "Questions" says.
- **Questions.** A comment has `questions`, 0 to 10 items of `Question` of [common.schema.json](schemas/common.schema.json): a `question` in one line of 1 to 200 characters after trimming, a `detail`, null or Markdown, and an `answer` (D124). An entry of another kind has `questions` empty.
  - An agent asks: no item has an `answer`. The comment gets the label `question`, whatever `label` says.
  - A user answers through REST [I3](rest-api-issues.md#i3-comment-on-an-issue): `replaces` names an open question comment, and `questions` repeats its questions in order, each with an `answer`. The comment gets the label `answer`, whatever `label` says, and the `detail` of each question. It replaces the question comment.
  - A user who does not answer dismisses the question comment through REST I3 with `dismiss`. The comment gets the label `dismissal`, whatever `label` says, and the questions without answers. It replaces the question comment. A move to `wont_do` dismisses each open question comment of the issue in the same write, with the actor of the move.
  - An agent that reads a `dismissal` does not ask again. It decides, or leaves the issue as the user left it.
  - A question comment is open while it has at least one question and no comment replaced it. An agent withdraws its questions when it replaces the comment. A comment with the label `question` that is stored without questions is a comment and not a question comment.
  - `get_issue` returns the answer with each question and its `answer`, and not the answered question comment. `list_comments` with the label `question` returns the question comments that wait for an answer.
  - The labels `question`, `answer`, and `dismissal` are refused on a comment without questions: `label`.
  - An agent sets `done` only while no question comment of the issue is open, else `invalid_input` on `status` (D168). A question in a section or in another comment does not reach the user, so `done` of an agent also states `openQuestionsForUser`, the number of such questions that its texts still hold, as "Statements at a move" says.
  - No question, no answer, and no dismissal changes the status. An answer or a dismissal changes `waitingFor` only through REST I3 with `waitingFor` (D136). The agent hands the issue to the requester.
- **Approval.** `planApproval` holds the approval of the plan of `planRevision`. A `plan` with new text clears it. The same text changes nothing and writes no entry. An approval of an agent has a `reviewNote`, and a `reviewer` when another agent reviewed the plan. In `self`, the agent approves its own plan, and `reviewer` is null unless the agent sent one (D158). An approval of a user, REST [I4](rest-api-issues.md#i4-approve-the-plan), has both null.
- **Reviewer.** A `reviewer` of an agent is the session name of the reviewing agent. A reviewer subagent uses its own: the session of its parent, a hyphen, `r`, and 4 hex digits. The server refuses a `reviewer` that is the `session` of the call, which holds the claim, or the session that wrote the newest plan revision, on `approve_plan` and on a move to `approved`, `done`, or `wont_do` (D166). The thread names that session as `planSession` of each `plan_approved` entry. The server cannot prove that a reviewer name is another agent: all agents of one user share one token.
- **Statements at a move.** The server cannot check them. A move of an agent to `done` from another status needs `openQuestionsForUser`, an integer: 0, else `invalid_input` on `openQuestionsForUser` (D168). The agent asks each such question as a question comment first.
- **First commit.** A move of an agent to `in_review` or `done` from another status needs `firstCommitAuthoredAt`: the author time of the first commit of the issue, an ISO 8601 time with its offset as `git log --format=%aI` prints it, or `none` (D167). Else `invalid_input` on `firstCommitAuthoredAt`, also for a time of another form. This check comes before the rules. The issue keeps the earliest stated time. `commitsBeforeApproval` of `IssueSummary` is true when that time is before the plan approval in force, or the plan has none. A tool result leaves it out otherwise. The author time is what git records, and its author can set it. A user states nothing.
- **Approval mode.** The `approvalMode` of the project binds each issue. In `by_issue`, the `approval` of each issue binds it, and an issue without one reads as `user` (D129). `approval` of `Issue` and `IssueSummary` is the mode that binds the issue, in every project mode, except for an ended issue of a `by_issue` project without a stored approval (D163).
  - Each open issue of a `by_issue` project stores its approval (D163). A new issue stores the approval that this part gives it, by default `user`. An issue that leaves `done` or `wont_do` without one stores `user`. When a user sets a project to `by_issue`, each open issue without one stores the former mode of the project. Each of the last two writes a `field_changed` entry with `oldValue` null, which is no activity. An ended issue of a `by_issue` project without a stored approval has no `approval`: absent in a tool result, null in REST.
  - `create_issue` and `update_issue` take `approval` only in a `by_issue` project, else `invalid_input` on `approval`. `by_issue` is no `approval`.
  - An agent never chooses `agent_review` or `self` (D158). In `create_issue` it sends `material`, which is `yes`, `no`, or `unsure`, with `materialReason`, and the project sets the approval: `user` for `yes`, `notMaterialApproval` of the project for `no`, and `unsureApproval` for `unsure`. With `approval` `user` in the same call, the approval is `user`, and the server ignores `material`. A call of an agent without `material` and without `approval` `user` is refused on `material`, one with another `approval` on `approval`, and one without a reason on `materialReason`. The server ignores `material` in a project of another approval mode.
  - The server writes the statement as a comment of the agent on the new issue: `Material: no.` and the reason. No comment replaces it: `replaces` with its ID is `invalid_input` on `replaces`.
  - Later the agent changes the approval only to `user`. In YOLO mode `yolo_set_approval` also raises `self` to `agent_review`, and never lowers an approval (D165). A user sets any value. A change writes a `field_changed` entry. With the agent as the requester, a change to `user` needs `requester: user` in the same call, else it is refused on `requester` (D134).
  - `approvalGuidelines` of the project is Markdown of the user: which issue is material and needs the user. An agent states `material` of a new issue by it, and `unsure` where the guidelines do not cover the issue.
- **Claims.** An agent session holds an issue while it waits for an agent, until 2 hours after its newest write (D130). `update_issue`, `set_issue_status`, `approve_plan`, and `comment_on_issue` need `session`, the name of the agent session, 1 to 64 characters. The holder is the agent of the token and the session together, so two sessions of one token are two holders.
  - A write of `update_issue`, `set_issue_status`, or `approve_plan`, or a comment with `waitingFor`, on an issue of another holder is refused with `invalid_input` on `session`: "Session X of Y holds SM-n until T. Take another issue." This check comes before the rules. Otherwise the write holds the issue for its session until 2 hours from now, also a write that changes nothing. A write after which the issue waits for a user or for nobody ends the claim, also a write of a user.
  - A claim of another holder never refuses a comment without `waitingFor`, and such a comment takes no claim. A comment of the holder renews the claim.
  - A status change ends the claim when it goes to `backlog`, `in_review`, `done`, or `wont_do`, or when it leaves `in_progress`. A comment with `waitingFor`, REST [I3](rest-api-issues.md#i3-comment-on-an-issue) or `comment_on_issue`, after which the issue waits for a user ends it too, also when the issue waited for that party already. A hand-over to an agent keeps it. This holds for a user too.
  - A user is never refused and takes no claim. A user removes a claim with REST [I11](rest-api-issues.md#i11-release-the-claim). An agent gives up an issue in work with `todo` and a note. In YOLO mode, `yolo_release_claim` removes the claim of any holder.
  - `create_issue` and `link_issues` neither check nor take a claim. `create_issue` takes an optional `session` for its first entries only (D157). A refused write changes no claim.
  - `claim` of `Issue` and `IssueSummary` is `{holder, session, since, until}`. It is null without a claim and after `until`. A claim writes no thread entry and does not set `updatedAt`.
- **Rules.** The server checks the state that a write gives (D117), with the `approval` that the write gives. The content rules hold for every actor. The approval rules bind agents only, and the MCP actor is always an agent. The modes of the table are the `approval` of the issue.

  | Status | What must hold | Field of the refusal |
  |---|---|---|
  | `backlog`, `todo`, `in_progress`, `in_review`, `approved`, `done` | `problem` is not empty | `problem` |
  | `in_progress`, `in_review`, `approved`, `done` | `plan` is not empty and approved as `approval` says: `user`, by a user; `agent_review`, by a user or by an agent with a reviewer; `self`, by a user or by an agent, also without a reviewer (D158) | `plan` |
  | `in_review`, `approved`, `done` | `result` is not empty | `result` |
  | `approved`, `done`, `wont_do`, set by an agent from another status | `user`: refused. `agent_review`: `approved` and `done` only from `in_review`, and `reviewer` and `note` given. `self`: allowed. `done` from `approved`: allowed in every mode. A `reviewer` is never the session of the call or the plan author (D166). | `status`, `reviewer`, `note` |
  | `wont_do` of a `bug`, set by an agent from another status | `reviewer` given, in every approval (D166) | `reviewer` |
  | `wont_do` | `note` given | `note` |
  | `backlog`, `done`, `wont_do` | `waitingFor` is null. In each other status it is set. | `waitingFor` |
  | every status, with the `approval` `user` | `requester` is a user | `requester` |

  - A section of whitespace only is empty, and so are a `note` and a `reviewer`.
  - An agent cannot set the status and the `waitingFor` that the issue has: `status`.
  - An agent changes no field and no status of an issue in `done` or `wont_do`: `issue`. It can comment on it and link it.
  - An agent cannot change `plan` in `in_progress`, `in_review`, or `approved`: `plan`. A deviation goes into `result`.
  - An agent cannot change `acceptanceCriteria` in `in_progress`, `in_review`, or `approved`: `acceptanceCriteria` (D147).
  - An approval by a user of an issue in `draft`, `todo`, or `in_progress` that waits for its requester hands it to the assignee, with a `status_changed` entry. An issue in `draft` with a `problem` moves to `todo` with it. Another issue keeps its status. In `in_review` and `approved`, the issue keeps its `waitingFor`.
  - A user, the session of REST [I6](rest-api-issues.md#i6-create-an-issue) to [I8](rest-api-issues.md#i8-set-the-status), is bound by the content rules only: `problem`, a `plan` with text, `result`, the `note` of `wont_do`, `waitingFor`, and the requester of an issue with the approval `user`. A user sets every status, also from `done` and `wont_do`, and changes every field in every status. The status and the `waitingFor` that the issue has are no error for a user and write no entry.
  - After a user changes `plan` of an issue in `in_progress`, `in_review`, or `approved`, the approval is gone. Each write of an agent on the issue is then refused, until the plan is approved again as `approval` says. The field is `plan`, unless another rule refuses the write first: in `user`, `status` for `approved`, `done`, and `wont_do`, and `issue` for `approve_plan`. Only a comment, a link, `approve_plan` in `agent_review` and `self`, and a move to a status that needs no plan pass: `draft`, `backlog`, `todo`, and `wont_do` as the table says. In `user`, the agent asks for the approval with `todo` and `waitingFor` `requester`.
- **Refusals.** A refusal of a rule is `isError` with `invalid_input`, and `details.violations[0]` has the field of the table or the bullet and the reason as its message. The issue tools never return `invalid_transition` or `review_closed`.

### 4.19 `list_projects`

- **Output:** [`lists.schema.json#/$defs/ProjectPage`](schemas/lists.schema.json).
- **Behaviour:** REST P1: the projects that the token sees, in key order, each with its `approvalGuidelines`, its `notMaterialApproval` and `unsureApproval`, its `yoloMode`, and the names of its repositories that the token sees, in name order. `limit` is 1 to 500, by default 100.
- **Errors:** `invalid_input` for the cursor.
- **Example:** arguments `{}`. `structuredContent`: [fixtures/lists.project-page.json](fixtures/lists.project-page.json).

### 4.20 `list_issues`

- **Output:** [`lists.schema.json#/$defs/IssuePage`](schemas/lists.schema.json).
- **Behaviour:** REST I1: the summaries of the issues of the project. `sort` is `rank` by default: the bugs first, then by rank, as "Rank" says, and without `status` only the open issues. `sort: updated` is newest `updatedAt` first, then by ID. `status` returns only the issues with that status, `category` only the issues of that category, and `waitingForKind` only the issues that wait for a party of that kind, as "Who has the next step" says. At most one activity filter, each counted back from the time of the first page: `activeWithinHours`, 1 to 8760, the issues with activity at or after the cutoff; `idleForHours`, 1 to 8760, the issues without activity since the cutoff, an issue without activity counted from its creation; `noActivity: true`, the issues without activity. `limit` is 1 to 200, by default 50. `claim` of a summary names the session that holds the issue, so an agent skips an issue of another session without `get_issue`. `commitsBeforeApproval` marks an issue whose first commit came before its plan approval, as "First commit" says. `blockedBy` lists the keys of the open issues that block the issue with a `blocked_by` link, in key order; an issue in `done` or `wont_do` blocks none, and the member is absent without an open blocker (D172). The next issue to work on is one call: `status: todo`, `waitingForKind: agent`, `limit: 1`.
- **Errors:** `not_found` for the project, `invalid_input` on `idleForHours` or `noActivity` for a second activity filter, and for the cursor or a cursor sent with another sort or filter.
- **Example:** arguments `{"project":"BILL","sort":"updated"}`. `structuredContent`: [fixtures/lists.issue-page.json](fixtures/lists.issue-page.json).

### 4.21 `get_issue`

- **Output:** [`issue.schema.json#/$defs/IssueSelection`](schemas/issue.schema.json).
- **Behaviour:** REST I2 with `fields`. Without `fields`, the result is the state of the issue, as "Results" says, with no text, no link, and no thread. `allowedStatuses` holds the statuses that `set_issue_status` takes from the caller, with a note and a reviewer where the rules need them.
- **Parts:** `fields` is a list of `problem`, `acceptanceCriteria`, `plan`, `result`, `followUps`, `notes`, `notesOutline`, `planApproval`, `links`, and `thread`. A section is its Markdown text or null. `planApproval` is the approval of the plan with its `reviewNote`, or null. `links` and `thread` are oldest first. A link shows the other issue and its `kind` for the issue that is read: `relates`, `blocked_by` when this issue waits for the other issue, or `blocks` when the other issue waits for this issue.
- **Notes:** `notesOutline` lists the headings of `notes` in text order, each with `heading`, `level`, and `chars`. A part runs from its heading to the next heading of the same or a higher level, so it holds its nested headings. Only a heading at the top level of the Markdown document counts: a `#` line in a fenced code block, a list, or a quote is no heading. Text before the first heading is the part with the heading `""` and the level 0. `notesSections` is a list of heading texts: `notes` is then only those parts, in text order, also without `notes` in `fields`. A heading text that occurs twice selects both parts, and a part inside another selected part comes once.
- **Thread:** the thread is the current content, as "Replaced entries" says. `history: true` returns every entry with the text of each section version. `label` keeps the comments with one of the labels. `kind` keeps the entries of one of the kinds. `since` keeps the entries after the entry with that ID. `limit`, 1 to 200, keeps that number of the newest entries. With `bodies: false`, an entry has `body`, `note`, and `reviewNote` null, `questions` empty, and `chars`, the size of those three texts and of each question with its detail and its answer. The filters apply together, and only to `thread`.
- **Errors:** `not_found`, and `invalid_input` on `notesSections` for a heading that the notes do not have. An unknown value of `fields`, `label`, or `kind` is JSON-RPC -32602.
- **Example:** arguments `{"issue":"BILL-12","fields":["plan","notesOutline","thread"],"label":["decision"],"bodies":false}`. `structuredContent`: [fixtures/issue.selection.json](fixtures/issue.selection.json).

### 4.22 `create_issue`

- **Output:** [`issue.schema.json#/$defs/IssueWriteResult`](schemas/issue.schema.json).
- **Behaviour:** REST I6: a new issue with the next number of the project, which the server takes under a lock on the project row. `category` is required, as "Category" says. `status` is `draft`, `backlog`, or `todo`, by default `draft`. `approval`, `material`, and `materialReason` are for a `by_issue` project, as "Approval mode" says: the agent sends `material` with `materialReason`, the project sets the approval, and the server writes the statement as a comment of the new issue, with the `session` of the call. `requester` and `assignee` are `user` and `agent` by default, as "Who has the next step" says, and `waitingFor` is the default of `status`. `priority` places the issue among the open issues of its category: `top`, `urgent`, `high`, `normal`, `low`, or `none`, by default `none`, the last place, as "Rank" says. A `problem` and an `acceptanceCriteria` each write a `section_changed` entry. `session` is optional: these entries store it, so `get_issue_updates` gives them to the other sessions of the token (D157). The call takes no claim. The server stores the title trimmed.
- **Errors:** `not_found` for the project, `invalid_input` for a title of whitespace only or with a line break, on `approval` for a project of another approval mode or for a value other than `user` in a `by_issue` project, on `material` or `materialReason` for a `by_issue` project without the statement, on `requester` for the agent with the `approval` `user`, on `problem` for `backlog` or `todo` without a problem or for a problem of more than 1,500 characters, or on `acceptanceCriteria` for a text of more than 1,500 characters. A call without `category` is JSON-RPC -32602.
- **Example:** arguments `{"project":"BILL","title":"Round invoice totals once per invoice","category":"bug"}`. The result has the shape of [fixtures/issue.plan-approved.json](fixtures/issue.plan-approved.json) with status `draft`, `planRevision` null, and `planApproved` false.

### 4.23 `update_issue`

- **Output:** [`issue.schema.json#/$defs/IssueWriteResult`](schemas/issue.schema.json).
- **Behaviour:** REST I7: changes the given fields. Null leaves a field as it is. Each section with new text writes a `section_changed` entry with that text, which replaces the entry of the version before it, and a `plan` with new text clears `planApproval`. With `notesSection`, a heading of `notes`, `notes` is the new text of that one part (D162). The text starts with that heading, at any level, and replaces the part to the next heading of the same or a higher level, as `notesSections` of `get_issue` reads it. The empty heading is the text before the first heading, and its text starts with no heading. A heading that `notes` does not have adds the part at the end, and the empty heading at the start, each with one blank line between. The server joins the part while it holds the issue, and refuses the join unless the sent text reads back as exactly the part under that heading, so the other parts stay as they are. The `section_changed` entry has the whole `notes`. A change of `title`, `category`, `approval`, `requester`, or `assignee` writes one `field_changed` entry with the value before and after (D149). `approval` changes only to `user`, as "Approval mode" says. A call whose values equal the stored ones changes nothing and writes no entry.
- **Errors:** `not_found`, `invalid_input` on `session` for an issue of another holder, and for a call with no field, a title of whitespace only or with a line break, on `approval` for a project of another approval mode or a change to another value than `user`, on `problem`, `acceptanceCriteria`, `plan`, or `result` for a new text of more than 1,500 characters, on `notesSection` without `notes` or for a heading that `notes` has more than once, on `notes` for a text that is not exactly the part under `notesSection` after the join, for example with a later heading of the same or a higher level or an unclosed code block, or for `notes` of more than 65,536 characters after the join, or a broken rule of the issue tools.
- **Example:** arguments `{"issue":"BILL-12","session":"billing-3f9a","plan":"1. Add `TaxRounding::perInvoice()` ..."}`. The result has the shape of [fixtures/issue.plan-approved.json](fixtures/issue.plan-approved.json) with a new `planRevision` and `planApproved` false.

### 4.24 `set_issue_status`

- **Output:** [`issue.schema.json#/$defs/IssueWriteResult`](schemas/issue.schema.json).
- **Behaviour:** REST I8: moves the issue to `status` under the rules of the issue tools, and writes a `status_changed` entry with `from`, `to`, `waitingFor`, `note`, and `reviewer`. Any status can follow any other status when the rules hold. A move to `in_review` or `done` from another status states `firstCommitAuthoredAt`, as "First commit" says, and a move to `done` states `openQuestionsForUser` and waits for each open question comment, as "Questions" says. `waitingFor` and the hand-over in the same status work as "Who has the next step" says. A move that passes the issue on ends the claim, as "Claims" says. A move to `wont_do` dismisses each open question comment, as "Questions" says.
- **Errors:** `not_found`, `invalid_input` on `session` for an issue of another holder, on `firstCommitAuthoredAt` for a missing statement or a time of another form, on `openQuestionsForUser` for a missing statement or a number above 0, on `status` for `done` with an open question comment, and for a broken rule.
- **Example:** arguments `{"issue":"BILL-12","session":"billing-3f9a","status":"in_progress"}`. A move to review: `{"issue":"BILL-12","session":"billing-3f9a","status":"in_review","firstCommitAuthoredAt":"2026-10-02T09:12:40+10:30"}`. A hand-over: `{"issue":"BILL-12","session":"billing-3f9a","status":"todo","waitingFor":"requester"}` on an issue in `todo` that waits for its assignee. The result has the shape of [fixtures/issue.plan-approved.json](fixtures/issue.plan-approved.json) with status `in_progress`.

### 4.25 `comment_on_issue`

- **Output:** [`issue.schema.json#/$defs/IssueWriteResult`](schemas/issue.schema.json).
- **Behaviour:** REST I3 with the body `{body, label, replaces, reason, questions, waitingFor, session}`: appends a `comment` entry with the label, in any status. Without `waitingFor`, a claim never refuses it, and a comment of the holder renews the claim. `label` is `comment` by default. `replaces` is the ID of a comment of the issue that no longer holds: the new comment replaces it, and `get_issue` without `history` and `list_comments` leave the replaced one out. `reason` is one line on why the comment changes, and the new entry has it in `reason` (D171). It is required to replace a `decision`, a `deviation`, or a `finding`, and for an agent to replace a question comment, which withdraws or rewords its questions.
- **Questions:** D124, as "Questions" of the issue tools says. Each item of `questions` is a question in one line and an optional Markdown `detail`. The tool needs a `body` of at least 1 character also with questions, as `reply_to_request` does; only I3 takes an empty `body` with questions. The comment gets the label `question`. The web UI shows each open question comment above the comment box with "Yes", "No", and a text field for each question. The answers of the user are a comment with the label `answer` that replaces the question comment, so `get_issue` has each question with its `answer`. A comment with the label `dismissal` that replaces it says that the user does not answer.
- **Hand-over:** `waitingFor`, `requester` or `assignee`, hands the issue over with the comment in one write, as I3 does (D136): after the comment, the issue waits for that role in the status that it has, with a `status_changed` entry when the role changes. The comment takes the claim as `set_issue_status` does, and the claim ends when the issue then waits for a user, as "Claims" says. The rules of the issue tools check the state after the write, and a refusal stores no comment. An agent asks and hands the issue to the user with `questions` and `waitingFor: requester` in one call.
- **Errors:** `not_found` for the issue and for a `replaces` that names no entry that the token sees, `invalid_input` for a body of whitespace only without questions, on `label` for `question`, `answer`, or `dismissal` without questions, on `questions` for a question that breaks a rule of D107, on `replaces` for an entry that is no comment of this issue, for a comment that is replaced already, and for a comment of a user, and on `reason` for a missing reason, for a reason without `replaces`, and for a reason that is not one line of 1 to 200 characters after trimming. With `waitingFor`: `invalid_input` on `session` while another session holds the issue, on `issue` for an issue in `done` or `wont_do`, and on `waitingFor` for an issue in `backlog`. A `label` outside `CommentLabel`, a `waitingFor` outside `WaitingFor`, a `replaces` that is no ULID, an empty `body`, and an item of `questions` with an `answer` are JSON-RPC -32602.
- **Example:** arguments `{"issue":"BILL-12"}` plus the `body`, the `label`, the `replaces`, and the `session` of [fixtures/inputs.issue-comment.json](fixtures/inputs.issue-comment.json). The result has the shape of [fixtures/issue.plan-approved.json](fixtures/issue.plan-approved.json) with the ID of the new comment in `entryId`.

### 4.26 `link_issues`

- **Output:** [`issue.schema.json#/$defs/IssueWriteResult`](schemas/issue.schema.json): the state of the issue of `issue`. The result has no link.
- **Behaviour:** one link per pair of issues: `get_issue` of each issue shows it. `kind` is `relates` by default. `blocked_by` says that `issue` waits for `target`. A call for a pair that has a link, in either order, replaces that link: the new link has the order, the kind, the note, the creator, and the time of the call. The link sets `updatedAt` of both issues and writes no entry. The issues can belong to two projects.
- **Errors:** `not_found` for either issue, `invalid_input` on `target` for a link of an issue to itself, and on `note` for a note of whitespace only. A `kind` other than `relates` and `blocked_by` is JSON-RPC -32602.
- **Example:** arguments `{"issue":"BILL-13","target":"BILL-12","kind":"blocked_by","note":"The PDF names the rounding mode that BILL-12 adds."}`. The result has the shape of [fixtures/issue.plan-approved.json](fixtures/issue.plan-approved.json).

### 4.27 `approve_plan`

- **Output:** [`issue.schema.json#/$defs/IssueWriteResult`](schemas/issue.schema.json).
- **Behaviour:** records the approval of the plan: a `plan_approved` entry with `reviewer`, `reviewNote`, and `planRevision`, which becomes `planApproval`. In `agent_review`, another agent reviewed the plan, and `reviewer` is its session name. The builder sends the call, because it holds the claim. The server cannot prove the review. In `self`, the agent approves its own plan before the work, because each plan has an approval on record (D158): `reviewer` is optional, and `reviewNote` says what the agent checked. Such an approval without a reviewer does not count in `agent_review`. A second approval becomes `planApproval`, and the entry of the first one stays in the thread. The approval of a user has no tool: REST [I4](rest-api-issues.md#i4-approve-the-plan).
- **Errors:** `not_found`, `invalid_input` on `session` for an issue of another holder, on `issue` when `approval` is `user` or the issue is in `done` or `wont_do`, on `plan` for an issue without a plan, on `planRevision` for a revision that is not the newest, on `reviewer` when it is absent in `agent_review`, whitespace only, the `session` of the call, or the session that wrote the newest plan revision (D166), and on `reviewNote` for fewer than 20 characters after trimming.
- **Example:** arguments `{"issue":"BILL-12","session":"billing-3f9a","planRevision":"01K7F3C5D6E7F8G9H0J1K2M3N4","reviewer":"plan-reviewer"}` plus the `reviewNote` of the fixture give [fixtures/issue.plan-approved.json](fixtures/issue.plan-approved.json).

### 4.28 `list_comments`

- **Output:** [`lists.schema.json#/$defs/ListCommentsResult`](schemas/lists.schema.json).
- **Behaviour:** REST I5: the `comment` entries of every issue of the project, newest first by entry ID, each with the key of its issue, its label, its actor, its session, its body, and its questions. A replaced comment is left out. `issues` has the summary of the issue of each comment once, in the order of the comments, where I5 has the summary on each comment (D161). `issue` returns only the comments of that issue of the project, and `issues` is empty. `label` is a list, and returns only the comments with one of its labels. `question` returns the question comments that wait for an answer, because the answers and a dismissal replace their question comment. `since` returns only the comments after the entry with that ID. With `bodies: false`, a comment has `body` null, `questions` empty, and `chars`, the size of its body and of each question with its detail and its answer. `limit` is 1 to 200, by default 50.
- **Errors:** `not_found` for the project or the issue, `invalid_input` on `issue` for an issue of another project, and for the cursor or a cursor sent with another filter: `issue`, `label` in any order, `since`, or `bodies`. An unknown value of `label` is JSON-RPC -32602.
- **Example:** arguments `{"project":"BILL"}`. `structuredContent`: [fixtures/lists.list-comments-result.json](fixtures/lists.list-comments-result.json), the short copy of [fixtures/lists.issue-comment-page.json](fixtures/lists.issue-comment-page.json).

### 4.29 `get_issue_updates`

- **Output:** [`issue.schema.json#/$defs/GetIssueUpdatesResult`](schemas/issue.schema.json).
- **Behaviour:** REST [I10](rest-api-issues.md#i10-get-the-updates-of-a-project) (D128). Without a cursor: the issues of the project in `todo`, `in_progress`, `in_review`, and `approved`, and the newest cursor. With a cursor: the entries of every issue of the project after it, oldest first, each with the key of its issue, without the entries of the caller and without a replaced entry. `issues` then has the summary of the issue of each entry once, in the order of the entries, where I10 has the summary on each entry (D161). An entry has no text: `body`, `note`, and `reviewNote` are null, `questions` is empty, and `chars` is the size of the texts that it leaves out, as `bodies: false` of `get_issue` gives them. The agent reads the text with `get_issue` and the part `thread`. The caller is the agent of the token name. With the optional `session`, the entries of the caller are only those with this session or without one, so the entries of another session with the same token name arrive. Without `session`, the entries of every session with the token name are left out. A link and a new issue without a `problem` write no entry. `limit` is 1 to 200, by default 50. The agent that waits for the user calls it with the returned cursor; the answers of the user, a dismissal, a plan approval, a status change, and a change of the approval arrive as entries. A dismissal is a comment with the label `dismissal`, and a change of the approval is a `field_changed` entry with `field: approval`.
- **Errors:** `not_found` for the project, `invalid_input` on `cursor` for a cursor ahead of the server. A `cursor` below 0, a `limit` outside its range, and a `session` outside 1 to 64 characters are JSON-RPC -32602.
- **Example:** arguments `{"project":"BILL"}` give [fixtures/issue.updates-first-call.json](fixtures/issue.updates-first-call.json). Arguments `{"project":"BILL","cursor":41}` give [fixtures/issue.get-issue-updates-result.json](fixtures/issue.get-issue-updates-result.json), the short copy of [fixtures/issue.updates-cursor.json](fixtures/issue.updates-cursor.json).

### Skill resources

`resources/read` of `slopmower://skills/slopmower`, name `skill_slopmower`, and of `slopmower://skills/slopmower-issues`, name `skill_slopmower_issues`, returns the current text of that skill, `docs/user/skill/SKILL.md` or `docs/user/skill-issues/SKILL.md`, with the MIME type `text/markdown` (D158). Every token reads them. The file that a repository installs names its resource, so a change of a skill needs no new install.

### YOLO mode

Sections 4.30 and 4.31 and the resource `yolo_mode` are the YOLO features (D148): steps that otherwise only a user does. `docs/yolo-mode.md` lists them for the user.

- **Setting.** `yoloMode` of `Project` is false by default. Only a signed-in user changes it, with REST [P3](rest-api-issues.md#p3-change-a-project).
- **Names.** The name of each YOLO tool and resource starts with `yolo_`.
- **Off.** A YOLO tool on an issue of a project with `yoloMode` false returns `forbidden` with the message "YOLO mode must be enabled by the user. Please ask the user to go to Project Settings and tick the YOLO mode checkbox", and changes nothing.
- **Resource.** `resources/read` of `slopmower://yolo_mode`, name `yolo_mode`, MIME type `application/json`, returns `{"projects": [{"key": "SM", "yoloMode": true}]}`: each project that the token sees, in key order.

### 4.30 `yolo_set_approval`

- **Output:** [`issue.schema.json#/$defs/IssueWriteResult`](schemas/issue.schema.json).
- **Behaviour:** raises `approval` of the issue, in the order `self`, `agent_review`, `user` (D165). Otherwise as `update_issue` with `approval`: only in a `by_issue` project, under the claim of `session`, and checked by the rules with the new approval. The change writes a `field_changed` entry.
- **Errors:** `not_found`, `forbidden` in a project with `yoloMode` false, `invalid_input` on `session` for an issue of another holder, on `approval` for a project of another approval mode and for an approval lower than the one of the issue, and for a broken rule of the issue tools. The refusal of a lower approval says: ask the user to click Approve plan, or to answer a question comment.
- **Example:** arguments `{"issue":"BILL-12","session":"billing-3f9a","approval":"agent_review"}` on an issue with the approval `self`. The result has the shape of [fixtures/issue.plan-approved.json](fixtures/issue.plan-approved.json) with `approval` `agent_review`.

### 4.31 `yolo_release_claim`

- **Output:** [`issue.schema.json#/$defs/IssueWriteResult`](schemas/issue.schema.json).
- **Behaviour:** removes the claim of the issue, of any holder, as REST [I11](rest-api-issues.md#i11-release-the-claim) does for a user. It takes no claim, writes no entry, and does not set `updatedAt`. An issue without a claim stays as it is. The next write of a session takes the issue.
- **Errors:** `not_found`, `forbidden` in a project with `yoloMode` false.
- **Example:** arguments `{"issue":"BILL-12"}`. The result has the shape of [fixtures/issue.plan-approved.json](fixtures/issue.plan-approved.json) with `claim` null.

## 5. Error codes in MCP

| Code | Delivered as | Agent action |
|---|---|---|
| `unauthorized` | HTTP 401 on the transport, never a tool result | Tell the user to check `SLOPMOWER_TOKEN` |
| `not_found` | isError | Check the ID or name, then list again. Repositories outside the token scope also answer `not_found`. |
| `invalid_input` | isError. Schema violations come as JSON-RPC -32602. | Fix the input. From an issue tool: read `details.violations[0]`, which names the field that breaks a rule of the [issue tools](#issue-tools), fix the issue, then call again. On `session`, another session holds the issue: take another issue. |
| `invalid_transition` | isError, never from an issue tool | `get_request`, then read `allowedActions`, `proposal`, `suggestion`, `title`, and `details.claimedBy` |
| `review_closed` | isError | Stop working on that review |
| `commits_not_available` | isError | Push, or commit for local repositories, then call `mark_ready_for_review` again |
| `commit_not_found` | isError | Push the commit, or leave out `at` |
| `repository_unavailable` | isError | Tell the user: the repository is cloning, removed, or its source cannot be reached |
| `rate_limited` | isError. A refused HTTP request is HTTP 429 on the transport. | Wait `details.retryAfterSeconds`, then retry |
| `limit_exceeded` | isError, from `start_review` and `suggest_request` | Stop and tell the user |
| `internal_error` | isError | Retry once, then tell the user |
| `forbidden` | isError, from a `yolo_` tool in a project with YOLO mode off | Ask the user to turn on YOLO mode, as the message says. Do not retry. |

## 6. MCP and REST

| Tool | REST |
|---|---|
| `list_repositories` | `GET /api/v1/repositories` |
| `list_reviews` | `GET /api/v1/repositories?name=` then `GET /api/v1/repositories/{id}/reviews?state=open\|all` |
| `list_requests` | `GET /api/v1/reviews/{id}/requests` |
| `get_updates` | `GET /api/v1/reviews/{id}/updates` |
| `get_request` | `GET /api/v1/requests/{id}?at=&context=` |
| `claim_request` | `POST /api/v1/requests/{id}/claim` |
| `release_request` | `POST /api/v1/requests/{id}/release` |
| `reply_to_request` | `POST /api/v1/requests/{id}/comments` |
| `link_commits` | `POST /api/v1/commit-links` |
| `unlink_commit` | `DELETE /api/v1/requests/{id}/commits/{sha}` |
| `mark_ready_for_review` | `POST /api/v1/requests/{id}/ready` |
| `mark_wont_do` | `POST /api/v1/requests/{id}/wont-do` |
| `propose_solution` | `POST /api/v1/requests/{id}/propose` |
| `link_pull_request` | `POST /api/v1/pull-request-links` |
| `unlink_pull_request` | `POST /api/v1/requests/{id}/unlink-pull-request` |
| `start_review` | `GET /api/v1/repositories?name=` then `POST /api/v1/repositories/{id}/reviews` |
| `suggest_request` | `POST /api/v1/reviews/{id}/suggestions` |
| `set_request_title` | `POST /api/v1/requests/{id}/title` |
| `list_projects` | `GET /api/v1/projects` |
| `list_issues` | `GET /api/v1/projects/{projectKey}/issues?sort=&status=&category=&waitingForKind=&activeWithinHours=&idleForHours=&noActivity=` |
| `get_issue` | `GET /api/v1/issues/{issueKey}?fields=&notesSections[]=&history=&label=&kind=&since=&limit=&bodies=`. The tool is I2 with `fields`: without the parameter, I2 returns the whole issue. |
| `comment_on_issue` | `POST /api/v1/issues/{issueKey}/comments` |
| `list_comments` | `GET /api/v1/projects/{projectKey}/comments?issue=&label=&since=&bodies=` |
| `get_issue_updates` | `GET /api/v1/projects/{projectKey}/updates?cursor=&limit=&session=` |
| `create_issue` | `POST /api/v1/projects/{projectKey}/issues` |
| `update_issue` | `PATCH /api/v1/issues/{issueKey}` |
| `set_issue_status` | `POST /api/v1/issues/{issueKey}/status` |
| `link_issues` | none yet |
| `approve_plan` | none. `POST /api/v1/issues/{issueKey}/plan-approval` is the approval of a user, for a session only. |
| `yolo_set_approval` | none. `PATCH /api/v1/issues/{issueKey}` with `approval` is the change of a user. |
| `yolo_release_claim` | none. `POST /api/v1/issues/{issueKey}/release` is the release of a user, for a session only. |

`McpRestParityTest` compares the MCP and REST payloads of every tool with a REST endpoint: `list_repositories`, `list_reviews`, `list_requests`, `get_updates`, `get_request`, every write tool of the requests and reviews, `list_projects`, `list_issues`, `get_issue`, `create_issue`, `update_issue`, `set_issue_status`, `comment_on_issue`, `list_comments`, and `get_issue_updates`. For a request write tool, it compares the short result with the same members of the REST result (D160). For `list_comments` and `get_issue_updates`, it compares the result with the REST page after it moves each summary to `issues` (D161).

## 7. Wire examples

Success. The request:

```json
{"jsonrpc":"2.0","id":4,"method":"tools/call","params":{"name":"claim_request","arguments":{"id":"01K6B3P2A9QRSTVWXYZ0123456"}}}
```

The response: the short result of the claim of [fixtures/request-command-result.claim.json](fixtures/request-command-result.claim.json), without the null members `group` and `proposal`. `content[0].text` holds the same data as `structuredContent`, as compact JSON. Tests compare the decoded JSON, not the bytes.

```json
{"jsonrpc":"2.0","id":4,"result":{
 "content":[{"type":"text","text":"{\"id\":\"01K6B3P2A9QRSTVWXYZ0123456\",\"status\":\"in_progress\",\"awaiting\":\"agent\",\"type\":\"change\",\"requireApproval\":false,\"allowedActions\":[\"reply\",\"release\",\"link_commits\",\"link_pull_request\",\"mark_ready_for_review\",\"mark_wont_do\",\"propose_solution\",\"set_title\"],\"eventIds\":[\"01K6C2EVT00000000000001840\"]}"}],
 "structuredContent":{"id":"01K6B3P2A9QRSTVWXYZ0123456","status":"in_progress","awaiting":"agent","type":"change","requireApproval":false,"allowedActions":["reply","release","link_commits","link_pull_request","mark_ready_for_review","mark_wont_do","propose_solution","set_title"],"eventIds":["01K6C2EVT00000000000001840"]},
 "isError":false}}
```

Domain error. The text is [fixtures/error.commits-not-available.json](fixtures/error.commits-not-available.json) as a string. There is no `structuredContent`.

```json
{"jsonrpc":"2.0","id":7,"result":{"content":[{"type":"text","text":"{\"error\":{\"code\":\"commits_not_available\",\"message\":\"1 linked commit is not in the server clone after a fetch. Push it, then try again.\",\"details\":{\"pendingCommits\":[\"e5f6a7b8c9d0e1f2a3b4c5d6e7f8091a2b3c4d5e\"]}}}"}],"isError":true}}
```

Schema violation, answered by the SDK before the tool runs. The message text comes from opis/json-schema.

```json
{"jsonrpc":"2.0","id":8,"error":{"code":-32602,"message":"Invalid parameters for tool 'mark_wont_do': Property '/reason': Minimum string length is 20, found 9","data":{"validation_errors":[{"pointer":"/reason","keyword":"minLength","message":"Minimum string length is 20, found 9"}]}}}
```
