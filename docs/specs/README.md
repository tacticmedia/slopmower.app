# Slopmower API specification v1

This directory is the v1 contract of Slopmower: the REST API, the MCP server, the GitHub webhooks, the live updates, and the JSON Schemas that all of them share. REST responses, MCP `structuredContent`, the PHP contract tests, and the TypeScript types of the web UI use the same schema files. [architecture.md](../architecture.md) gives the overview and the decisions.

## 1. Files

| File | Content |
|---|---|
| [README.md](README.md) | Conventions, authentication, errors, pagination, caching, repository sources, versioning, schema and fixture index |
| [rest-api.md](rest-api.md) | REST endpoint index, account, repositories, reviews and code |
| [rest-api-requests.md](rest-api-requests.md) | REST requests, updates, drafts, API tokens, and the routes outside `/api/v1` |
| [rest-api-issues.md](rest-api-issues.md) | REST projects and issues: the lists, a new and a changed project, an issue with its thread, a new and a changed issue, its status, a comment, the plan approval of a user, the comments of a project, its dependency graph, and its updates |
| [mcp.md](mcp.md) | MCP endpoint, server instructions, the 31 tools, the issue rules, error mapping, parity with REST |
| [webhooks-and-live-updates.md](webhooks-and-live-updates.md) | GitHub webhooks, fetch triggers and post-fetch steps, Mercure live updates |
| [schemas/](schemas/) | 36 JSON Schema files, draft 2020-12. See [section 10](#10-schemas). |
| [fixtures/](fixtures/) | One realistic example per response shape, error code, live-update type, and request body. See [section 11](#11-fixtures). |

## 2. Conventions

### 2.1 Transport and formats

| Topic | Rule |
|---|---|
| Base path | `/api/v1`. Hosted runs use HTTPS only, through the Caddy server in FrankenPHP. The local development environment serves `http://localhost:8000`. |
| Request body | `Content-Type: application/json`, UTF-8, at most 1 MiB. Other content types get 415 `invalid_input`. Larger bodies get 413 `invalid_input`. |
| Response body | `application/json; charset=utf-8`. The raw and blob endpoints return bytes. Every response under `/api/v1` with a status other than 2xx or 3xx is an [Error](schemas/error.schema.json). That includes unknown routes, which get 404 `not_found`, and wrong methods, which get 405 `invalid_input` with an `Allow` header. |
| IDs | ULID, 26 characters of Crockford base32. Output is upper case. Input is case-insensitive. |
| SHAs | Lower-case hex, 40 characters for SHA-1 or 64 characters for SHA-256 |
| Times | RFC 3339 in UTC with `Z`, second precision: `2026-09-29T07:31:12Z` |
| Nulls | Responses contain every property of their schema. An empty value is `null` or `[]`, never left out. A map is never serialized as `[]`. Two exceptions: in `IssueSelection`, a part that `fields` does not name is absent (D156), and an MCP tool result leaves out each member whose value is null (D159). |
| Unknown input | Unknown body properties and query parameters are ignored. Optional body properties may be left out or sent as `null`. |
| Strings | No input string holds a NUL byte (U+0000), because PostgreSQL cannot store one: no query value, no string in a JSON body, and no MCP argument. REST answers 422 `invalid_input` with the field as a dotted path, for example `anchor.path`. MCP answers -32602, because each string parameter has the pattern of `NoNulText` in [common.schema.json](schemas/common.schema.json), or a pattern that excludes it. |
| Query values | Booleans: `true`, `false`, `1`, `0`. Lists: comma-separated, for example `status=open,reopened`. The one list of free text, `notesSections[]` of I2, repeats the parameter. |
| CORS | None. The browser UI is same-origin. Bearer clients are not browsers. |

### 2.2 Text limits

| Field | Limit |
|---|---|
| `body`, required `note`, proposal `plan` | 1 to 65,536 characters, at least one non-whitespace character. A proposal `plan` has at most 1,500 characters (D145). A comment `body` with `questions` can be empty. |
| proposal `diff` | 1 to 65,536 characters, a unified diff in git format with 1 to 9 lines that start with `diff --git ` |
| optional `note`, `summary`, close `note` | 0 to 65,536 characters, or null |
| `reason` of won't do | at least 20 characters after trimming, at most 65,536 characters |
| review `title` | 1 to 200 characters |
| request `title` | 1 to 200 characters after trimming, one line without CR or LF, at least one non-whitespace character. The server stores it trimmed. |
| comment `questions` | 0 to 10. `question`: 1 to 200 characters after trimming, one line without CR or LF, at least one non-whitespace character, stored trimmed. `detail`: at most 4,000 characters, or null. `answer`: 1 to 4,000 characters after trimming, or null (D107). |
| request `group` | 1 to 80 characters after trimming, one line without CR or LF, at least one non-whitespace character. The server stores it trimmed. |
| `ref` | 1 to 255 characters |
| pull request `url` | `https`, at most 2,048 characters, no whitespace. For a GitHub repository, `https://github.com/{owner}/{name}/pull/{number}` of the review's repository, compared case-insensitively. The server stores such a URL with the repository name as connected. A local repository accepts any such URL as written. |
| token `name` | 1 to 64 characters, pattern in [api-token.schema.json](schemas/api-token.schema.json) |
| pending suggestions | At most 500 per review. One more gets 422 `invalid_input`. |
| issue `title` | 1 to 200 characters after trimming, one line without CR or LF, at least one non-whitespace character. The server stores it trimmed. |
| issue `problem`, `acceptanceCriteria`, `plan`, `result`, `followUps`, `notes`, comment `body`, link `note`, status `note` | 1 to 65,536 characters. A new text of `problem`, `acceptanceCriteria`, `plan`, or `result` from a token or an MCP call has at most 1,500 characters (D144, D147). A section or a status `note` of whitespace only counts as empty for the [issue rules](mcp.md#issue-tools). A comment `body` and a link `note` need one non-whitespace character. |
| issue `reviewer` | 1 to 64 characters |
| project `name` | 1 to 255 characters after trimming, at least one non-whitespace character. The server stores it trimmed. |
| issue `reviewNote` | at least 20 characters after trimming, at most 65,536 characters |

## 3. Authentication, actors, and scope

| Mode | Credential | Actor | CSRF | Used by |
|---|---|---|---|---|
| Session (`S`) | Session cookie from the GitHub sign-in at `/login/check-github` through HWIOAuthBundle, or from the local sign-in when `APP_ENV=dev` and `APP_LOCAL_SIGN_IN` holds a login | `user` | Required for POST, PUT, PATCH, DELETE | Web UI |
| Bearer (`B`) | `Authorization: Bearer sm_<43 base64url characters>` | `agent`: `userId` is the token owner, `agentName` is the token name | Not checked | Agents without MCP |

- **Firewalls.** The stateless firewall `api_bearer` comes first. A request matcher selects it for `^/api/v1` requests with an `Authorization: Bearer` header. It uses an `access_token` authenticator whose token handler looks up the SHA-256 hex digest of the full token string. The firewalls `api`, for the other `^/api/v1` requests, and `main` both set `context: web`, so `api` shares the security token of `main`. `api` sets `lazy: true`. The MCP endpoint has its own stateless firewall. See [mcp.md](mcp.md#1-endpoint-and-authentication).
- **Precedence and sessions.** When a request has both an `Authorization` header and a session cookie, the bearer token wins, because `api_bearer` matches first. A bearer request never starts a session: the response has no `Set-Cookie`.
- **Token checks.** A token that does not match `^sm_[A-Za-z0-9_-]{43}$` gets 401 without a database lookup. Unknown, revoked, and expired tokens get 401. A token is expired when `expiresAt <= now`. `lastUsedAt` is updated at most once per 60 seconds.
- **401 headers.** Every 401 carries `WWW-Authenticate: Bearer realm="slopmower"`. When the request sent a token, the header adds `, error="invalid_token"`.
- **CSRF.** Session writes must pass `SameOriginCsrfTokenManager` with the stateless token ID `api`. The request needs `Sec-Fetch-Site: same-origin`, an `Origin` or `Referer` header that matches the host, or a double-submit token of at least 24 characters in the `csrf-token` header. A session that passed a write with the double-submit token needs the token on each later write, and a session that passed with origin proof needs origin proof, decision D61 in [architecture.md](../architecture.md#11-decisions). The web UI sends both proofs on each write, so after a write of the web UI, a later write without the token in that session gets 403, also with `Sec-Fetch-Site: same-origin`. An origin header that does not match fails also with the token. A failure gets 403 `forbidden`.
- **Tenant context.** Each request sets a fail-closed tenant context from the session user or from the token. A Doctrine SQL filter limits every ORM query to that tenant. Without a tenant context, no tenant data is read.
- **Visibility.** A caller sees only its own tenant. A token scoped to one repository sees only that repository and its reviews, requests, drafts, and blobs. Any ID outside that visibility gets **404 `not_found`**, in the path, the query, or the body. An unknown name in the MCP `repository` argument, and a connect input that is not a candidate, also get 404. `GET /api/v1/repositories?name=` returns an empty page instead. Of the issue tracker, such a token sees only the project of its repository, with its issues, their entries, and the links between them. A project without a repository is invisible to it (D116).
- **Actor kinds.** The "Authentication" column of the [endpoint index](rest-api.md#2-endpoint-index) lists the modes that may call each endpoint. A token call to an `S`-only endpoint, or a session call to a `B`-only endpoint, gets 403 `forbidden`.

## 4. Errors

The body is `{"error": {"code", "message", "details"}}`. `message` is English and not stable. `details` is `null` or an object. Its shape depends on the code. [error.schema.json](schemas/error.schema.json) defines each shape.

| Code | HTTP | Meaning | `details` |
|---|---|---|---|
| `unauthorized` | 401 | No credential, or the credential is wrong, revoked, or expired | null |
| `forbidden` | 403 | Authenticated, but this actor kind may not call this endpoint, or the CSRF check failed. In MCP: a `yolo_` tool in a project with YOLO mode off (D148). | null |
| `not_found` | 404 | Unknown route, ID, or name. Also another tenant's ID, a repository outside the token's scope, a commit that is not linked to the request, and a blob that is not in the clone. | null |
| `invalid_input` | 400, 405, 413, 415, 422 | 400: unparsable JSON or a query value of the wrong type. 405: wrong method. 413: body too large. 415: not JSON. 422: validation or domain rule failed. | `{violations: [{field, message}]}` for 400 and 422. Otherwise null. |
| `invalid_transition` | 409 | The status of the request, the claim holder, or the proposal state does not allow the command | `{requestId, action, status, claimedBy, allowedActions}` |
| `review_closed` | 409 | A write on a closed review or on one of its requests | `{reviewId, closedAt}` |
| `commits_not_available` | 409 | `mark_ready_for_review` while a linked commit is still `pending` after one fetch, or a commit diff of a pending link | `{pendingCommits: [sha]}` |
| `commit_not_found` | 422 | A ref or commit that the caller named, such as `at` or the review `ref`, is not in the server clone after one fetch, or for `codeAccess: pass_through` not on GitHub. An endpoint that does not fetch, such as [R9](rest-api.md#r9-list-the-latest-commits), checks the clone as it is. On `pass_through`, an ambiguous SHA prefix also answers `commit_not_found`, because GitHub answers it as a missing commit. | `{commit}` |
| `repository_unavailable` | 409 | The operation needs the code or a sync, and the repository is cloning, its clone or its access check failed, its fetch or GitHub read failed, or its access was removed. `code_in_browser`: the operation reads file content of a `browser` repository. `code_on_server`: [R11](rest-api.md#r11-get-a-code-token) for a repository that is not `browser`. | `{repositoryId, reason: cloning\|clone_failed\|fetch_failed\|removed\|code_in_browser\|code_on_server}` |
| `rate_limited` | 429 | A rate limit refused the call, or GitHub refused a read of a `pass_through` repository for the rate limit of the installation. See [Rate limits](#rate-limits). | `{retryAfterSeconds, limit}` |
| `limit_exceeded` | 409 | The call would pass a usage limit of the tenant. See [Usage limits](#usage-limits). | `{limit, max, current}` |
| `internal_error` | 500 | An unexpected failure. The server logs it with the exception. The message is generic. | null |

Check order:

1. 401 `unauthorized`.
2. 429 `rate_limited` of the limiters per call.
3. 404 `not_found`: existence and visibility.
4. 403 `forbidden`: actor kind or CSRF.
5. 400 or 422 `invalid_input`.
6. 409 `review_closed`.
7. 409 `invalid_transition`.
8. `repository_unavailable`, `commit_not_found`, and `commits_not_available`. The limiters `review_start`, `sync_fetch`, and `code_token` answer 429 `rate_limited` at the step that they protect.
9. 409 `limit_exceeded`.

If an ID is not visible, the caller gets 404 before any 403.

Two exceptions follow from the Symfony request cycle:

- The router runs before the firewall. An unknown route gets 404, and a wrong method gets 405, also without a credential.
- IDs in the request body are checked after the body validation. An invalid body gets 400 or 422 before a 404 for a body ID.

Fixtures: one file per code, `fixtures/error.<code>.json` with `-` in place of `_`. See [section 11](#11-fixtures).

### Rate limits

Each call consumes one token of every limiter that applies to it. The limits are values of the instance, not of a plan. [Deployment](../deployment/README.md#usage-and-rate-limits) lists their variables.

| Limiter | Counts | Key | Default |
|---|---|---|---|
| `api_token` | Each call under `/api/v1` with a token, and each MCP `tools/call` | Token | 300 per minute, token bucket |
| `api_user` | Each call under `/api/v1`, and each MCP `tools/call`: the session and all tokens of the user together | User | 1,200 per minute, token bucket |
| `mcp_http` | Each HTTP request to `/_mcp` | User | 600 per minute, token bucket |
| `sync_fetch` | Each synchronous fetch: [V1](rest-api.md#v1-start-a-review), [Q3](rest-api-requests.md#q3-get-a-request) with `at`, and [Q10](rest-api-requests.md#q10-mark-ready-for-review) | Repository | 10 per minute, token bucket |
| `review_start` | Each [V1](rest-api.md#v1-start-a-review) | Tenant | 30 per hour, token bucket |
| `code_token` | Each [R11](rest-api.md#r11-get-a-code-token) of a `browser` repository that is ready | User | 600 per hour, token bucket |

- REST: a refused call gets 429 `rate_limited` with `Retry-After` in seconds, `X-RateLimit-Limit`, and `X-RateLimit-Remaining`. `details.retryAfterSeconds` equals `Retry-After`, and `details.limit` equals `X-RateLimit-Limit`.
- MCP: a refused `tools/call` is an `isError` result with `rate_limited`. `mcp_http` is the last line of defence: a refused HTTP request gets HTTP 429 with the same headers and Error body, before JSON-RPC.
- `/webhook/github` has no rate limit. Its signature check protects it.
- `codeAccess: pass_through` and `browser`: a read of the server that GitHub refuses with 403 or 429 and `x-ratelimit-remaining: 0` gets 429 `rate_limited`. `Retry-After` and `details.retryAfterSeconds` are the seconds until `x-ratelimit-reset`, and `details.limit` is `x-ratelimit-limit`.

### Usage limits

The [plan of the tenant](webhooks-and-live-updates.md#marketplace-plans) sets each usage limit. A tenant without a GitHub Marketplace plan has the free plan. The instance sets the values of each plan, and the table gives the defaults of the free plan. A limit with the value 0 is off.

| `limit` | Use, `current` | Free plan | Checked at |
|---|---|---|---|
| `repositories` | Connected repositories of the tenant | 25 | [R3](rest-api.md#r3-connect-a-repository) of a new repository |
| `open_reviews` | Open reviews of the tenant | 20 | [V1](rest-api.md#v1-start-a-review) |
| `requests_per_review` | Requests of the review | 1,000 | [Q2](rest-api-requests.md#q2-open-a-request), [Q20](rest-api-requests.md#q20-suggest-a-request), [D5](rest-api-requests.md#d5-submit-drafts) for its `new_request` drafts, and [V15](rest-api.md#v15-carry-over-open-requests) for the carried requests |
| `repository_size` | Bytes of one clone: `size` plus `size-pack` of `git count-objects -v`, because git keeps a fetch of fewer than 100 objects loose. For `pass_through`, the GitHub `size` before a scratch copy. | 2 GiB | Clone and fetch, and each scratch copy |
| `tenant_storage` | Bytes of all clones of the tenant. A `pass_through` or `browser` repository has no clone and counts 0. | 10 GiB | Clone and fetch |

- A call that would pass a limit gets 409 `limit_exceeded`. `details.current` is the use before the call, and `details.max` is the limit. Sizes are in bytes.
- A clone above a size limit fails: `sync.state` is `failed`, `sync.lastError` names the limit, and the server deletes the clone. For a GitHub repository, the server also checks the `size` of the repository in the GitHub API before the clone.
- A fetch that passes a size limit keeps the clone and sets `sync.lastError`. While the clone or the tenant is above a size limit, each fetch of the repository fails, so an operation that needs a fetch gets `repository_unavailable` with reason `fetch_failed`.
- [A1](rest-api.md#a1-get-the-caller) returns the use and the limits in `usage`.

## 5. Pagination

- Lists that can grow take `limit` and `cursor` and return `nextCursor`. `nextCursor` is null on the last page.
- A cursor is opaque: base64url JSON of the sort key of the last item, plus a hash of the filters. It never expires. A cursor sent with other filters gets 422 `invalid_input`.
- Bounded lists are not paginated: drafts, tokens, viewed files, candidates, symbols, declarations, search hits, and commits. Candidates stop at 1,000 items and set `truncated`.
- `GET /api/v1/reviews/{reviewId}/updates` uses a different cursor: the integer event number. See [rest-api-requests.md](rest-api-requests.md#4-updates).

## 6. Caching and ETags

| Endpoint | ETag | Cache-Control | 304 |
|---|---|---|---|
| `GET /reviews/{id}/raw`, `GET /repositories/{id}/blobs/{sha}` | `"<blobSha>"`, strong | `private, max-age=31536000, immutable` | When `If-None-Match` matches with the weak comparison, or is `*` |
| `GET /reviews/{id}/file` | `W/"v2-<language>-<blobSha>"`, and `W/"v2-<language>-browser-<blobSha>"` for `browser`. `<language>` is the `language` of the file, or `none`, so a new `language` value of a file name changes the ETag. Increase `v2` when the representation changes. | `private, no-cache` | Same rule |
| `GET /reviews/{id}/symbols` | `W/"v7-<language>-<blobSha>"`, with `<language>` as for the file. Increase `v7` when the representation changes, also for a changed grammar, query, or extraction rule of a language. | `private, no-cache` | Same rule |
| `GET /reviews/{id}/blame` | `W/"v2-<codeAccess>-<commitSha>-<blobSha>"`, from the code access of the repository, the review commit, and the file. Increase `v2` when the representation changes. | `private, no-cache` | Same rule |
| Everything else | none | `no-store` | never |

All cacheable responses send `Vary: Authorization, Cookie`. A 304 has no body and repeats `ETag` and `Cache-Control`.

## 7. Repository sources, names, and commit availability

| Source | `name` | Identity | Connect input |
|---|---|---|---|
| `github` | `owner/name` as on GitHub. The `repository.renamed` webhook and each sign-in update it. | `github.repositoryId` | `githubRepositoryId` from the candidates |
| `local` | The name of a **direct child directory** of `APP_LOCAL_REPOSITORIES_DIR`: no `/`, no leading `.` | `local.directory` | `directory` from the candidates |

- **Local repositories are an instance feature.** When `APP_LOCAL_REPOSITORIES_DIR` is set, every tenant of the instance may list and connect the repositories under it. The feature is meant for local and self-hosted runs. When the variable is unset or empty, the feature is off.
- **Resolving a `repository` argument** in MCP tools and in `GET /api/v1/repositories?name=`:
  1. A valid ULID is a repository ID.
  2. A value that contains `/` is a GitHub name, compared case-insensitively.
  3. Any other value is a local directory name, compared exactly.
- **Uniqueness.** Names are unique per tenant: GitHub names always contain `/`, local names never do. A second connect of the same source identity returns the existing repository.
- **Local directories.** The server resolves the directory with `realpath()`. Its parent must equal `realpath(APP_LOCAL_REPOSITORIES_DIR)`, so symlinks cannot escape the mount. For a local source, the `git upload-pack` command that reads the source runs with `-c safe.directory=<realpath>` and `-c safe.directory=<realpath>/.git`. The server never writes to the source directory.
- **Code access.** `codeAccess` of a GitHub repository is `clone` (Server copy), `pass_through`, or `browser` (Browser only). A local repository is always `clone`. The user picks it at [R3](rest-api.md#r3-connect-a-repository) and changes it with [R10](rest-api.md#r10-change-the-code-access).
- **Server clone.** Every `clone` repository has one bare clone at `$APP_TENANT_DATA_DIR/<tenantId>/repositories/<repositoryId>.git`. Two tenants that connect the same source get two clones.
- **Pass-through.** A `pass_through` repository has no clone. Each read goes to the GitHub REST API, and blame to GraphQL, with an installation token, and the server holds code in memory only during a request or a job. The symbol index and `git grep` of the re-anchoring use a scratch copy: a `git fetch --depth=1` of one commit into a directory under `APP_SCRATCH_DIR`, a tmpfs. A diff of two blobs writes them into an empty scratch repository there. One HTTP request or job reuses the copy of a commit and deletes it at its end. A sync of a `pass_through` repository is a head sync: the suspension and access checks, the default branch, and its head, without code.
- **Browser only.** A `browser` repository has no clone and no scratch copy, and the server reads no file content. It reads from GitHub only the repository, refs, commits, commit lists, trees, and the GraphQL blame, as for `pass_through`, so every `pass_through` rule of these reads holds for `browser` too. Its sync is a head sync. The browser reads file content from `api.github.com` with the token of [R11](rest-api.md#r11-get-a-code-token).
  - [R7](rest-api.md#r7-get-a-blob), [V8](rest-api.md#v8-get-raw-file-content), [V9](rest-api.md#v9-list-symbols), and [V14](rest-api.md#v14-find-declarations) answer 409 `repository_unavailable` with the reason `code_in_browser`. [V7](rest-api.md#v7-get-file-metadata) and [Q9](rest-api-requests.md#q9-get-a-commit-diff) leave out what needs a blob.
  - The index of a review holds the paths, without symbols, so [V16](rest-api.md#v16-search-files-and-symbols) finds files only.
  - A `symbol` anchor answers 422 `invalid_input`. A `line` or `range` anchor has no snapshot, see [Q2](rest-api-requests.md#q2-open-a-request).
  - Re-anchoring compares blob SHAs only: the blob of the anchor at its path is `exact`, and the same blob at another path is `shifted`. The other path comes from the trees that differ between the anchor commit and the target. Another blob at the path of the anchor is `unverified`, with the path and the range of the anchor, and sets `outdated`. A path that is gone, without the same blob at another path, is `orphaned` with `file_deleted`.
  - An anchor that Browser only captured without a snapshot gets its snapshot from its blob in the other modes, after a switch.
- **Fetch.** A fetch from the source takes `+refs/heads/*:refs/heads/*` and `+refs/tags/*:refs/tags/*` with `--prune`, never `--mirror`. A second `git fetch` then gets the pending linked SHAs of links from the last 7 days by ID into `refs/slopmower/commits/<sha>`. One unknown SHA fails a whole `git fetch`, so when the second fetch fails, the server fetches one SHA per command and ignores the failures. The pending SHAs come after the heads, the tags, and `HEAD`, and they stop at the timeout of the fetch without failing it. An older pending link stays `pending` until a branch or a tag brings its commit.
- **Pin refs.** At review start the server writes `refs/slopmower/reviews/<reviewId>` to the review commit. When a linked commit is present in the clone, the server writes `refs/slopmower/commits/<sha>`. The fetch refspecs never touch the `refs/slopmower/` namespace, so force-pushes, pruning, and `git gc` cannot remove reviewed or linked commits. Deleting a review, unlinking the last link of a commit, or deleting the repository data deletes the matching pin refs. A `pass_through` repository has no pin refs: a review commit that GitHub deletes after a force-push becomes unreadable.
- **Available.** A commit is *available* when `git cat-file -e <sha>^{commit}` succeeds in the clone, or for `pass_through` when `GET repos/{owner}/{repo}/git/commits/{sha}` answers 200. GitHub also answers for commits of forks of the repository. For a local source, a local commit becomes available at the next fetch, without a push. For a GitHub source, the commit must be pushed.
- **When fetches run.** See [webhooks-and-live-updates.md](webhooks-and-live-updates.md#2-fetches-and-commit-availability).

## 8. Versioning and compatibility

1. **Version identifiers.** REST uses `/api/v1`. MCP is one endpoint, `/_mcp`. Its contract version is the major number of `serverInfo.version`, which is `1.x.y`. Schemas are served at `/docs/schemas/v1/`. One v1 contract covers REST, MCP, the schemas, the live-update payloads, and `SKILL.md`.
2. **Allowed within v1:**
   - new endpoints and tools;
   - new optional input fields or query parameters whose absence keeps the old behaviour;
   - new response properties;
   - new values in **open** sets: `Action`, `EventType`, `ThreadEntryType`, `ErrorCode`, `SymbolKind`, `UsageLimit`, `Tour`, `Workspace`, `RequestType`, `IssueEntryKind`, `language`, the live-update `type`, and the search hit `kind`;
   - new error codes for new situations;
   - relaxed validation, for example higher limits;
   - new headers.
3. **Breaking changes, which need v2:**
   - removing or renaming an endpoint, tool, parameter, or property;
   - changing a type, format, or nullability. Making a non-null field nullable is breaking.
   - a new required input;
   - tighter validation;
   - new values in **closed** sets: `RequestStatus`, `Awaiting`, `Resolution`, `AnchorKind`, `ActorKind`, `CommitLinkState`, `LocationStatus`, `OrphanReason`, `ProposalState`, `PullRequestState`, `SuggestionState`, `RepositorySource`, `RepositoryAccess`, `ReviewState`, `IndexState`, `CarryOverOutcome`, `IssueStatus`, `IssueCategory`, `WaitingFor`, `IssuePartyKind`, `ApprovalMode`, `IssueApproval`, `IssueSection`, `CommentLabel`, `IssueField`, `sync.state`, token `scope` and `state`, commit file `status`, tree entry `type`;
   - a different HTTP status or error code for an existing situation;
   - changed defaults, sort orders, or pagination style;
   - a changed meaning of an existing field.
4. **Clients must:**
   - ignore unknown properties;
   - show unknown open-set values generically;
   - treat unknown error codes by HTTP status class, and in MCP as a generic failure;
   - not parse `message`;
   - pass cursors back unchanged;
   - follow `nextCursor` and `hasMore`.
5. **The server must:**
   - emit every schema property;
   - never add `additionalProperties: false` to response schemas;
   - validate the responses in tests: REST responses against the files in [schemas/](schemas/), and MCP `structuredContent` against the `outputSchema` of each tool, both with `opis/json-schema` 2.6.0.
   - keep a client with an older `tools/list` working within v1: the MCP output schemas have open sets and no value limits, and a `tools/call` takes the string form of an integer or boolean input (decisions D135 and D146 of [architecture.md](../architecture.md) section 11).
6. **Deprecation:**
   - The `/docs` changelog announces it.
   - Deprecated REST endpoints send `Deprecation: @<unix time>` as in RFC 9745, `Sunset: <HTTP-date>` as in RFC 8594, and `Link: <https://<host>/docs/<page>>; rel="deprecation"`.
   - The description of a deprecated MCP tool starts with `Deprecated: use <tool>.`
   - A v2 runs next to v1 for at least 90 days.
7. **SKILL.md** carries `metadata: {api: "v1"}` in its frontmatter and names only v1 tools. Its source is `docs/user/skill/SKILL.md`, and `GET /docs/skill/SKILL.md` serves it raw. The second skill `slopmower-issues`, `docs/user/skill-issues/SKILL.md`, has the issue tools and the same frontmatter, and `GET /docs/skill-issues/SKILL.md` serves it raw. The PHPUnit skill test fails when the tools of the two skills together differ from `tools/list`. A repository does not install these texts: `GET /docs/skill/install/SKILL.md` and `GET /docs/skill-issues/install/SKILL.md` serve the file that it installs, which has the frontmatter and the title of the skill and tells the agent to read the text from the MCP resource `slopmower://skills/slopmower` or `slopmower://skills/slopmower-issues` (D158).
8. **Stored events** are never rewritten. New payload fields are additive, and readers use a default for a missing field. The API `Event` is a derived representation, not the stored payload.
9. **MCP protocol revisions**, 2025-11-25 with the handshake and 2026-07-28 stateless, are independent of the API version. Every output schema keeps an object root, which the handshake era requires.
10. **Amendments before the first release.** Until the first release, v1 is amended in place, without a v2, because its only clients are the web UI and the bundled skill. The amendments:
    - General requests, decision D45 of [architecture.md](../architecture.md) section 11: `anchor` is nullable in `Request`, `RequestSummary`, and `Draft`, and optional in `OpenRequestInput` and `CreateDraftInput`.
    - Agent proposals, decision D49: `link_commits` and `mark_ready_for_review` are refused while a proposal is pending or rejected, and while `requireApproval` holds without an approved proposal. `awaiting` rule 2 counts a proposal decision as a user message, and rule 3 also matches a pending proposal. `request.opened` has the payload field `requireApproval`, read as false when missing. New: the actions `propose_solution`, `approve_proposal`, and `reject_proposal`, three event and thread entry types, the closed set `ProposalState` on the new property `proposal`, and `diff` in `Event` and `ThreadEntry`.
    - Pull request links, decision D50: the endpoint Q17 and the tool `link_pull_request`, the `Action` value `link_pull_request`, the `EventType` and `ThreadEntryType` value `pull_request.linked`, `Request.pullRequestUrls`, and `pullRequestUrl` in `ThreadEntry` and `Event`. All are additive. On an `in_progress` request, the gate of D49 applies to `link_pull_request` as to `link_commits`.
    - Q9 file order, decision D51: `files` of `CommitDiff` lists the files that touch the anchor first, then the other files in the order of `git diff-tree`. It is the order that the server returns, so no client sees a change.
    - Plan requirement changes, decision D52: the endpoint Q18, the `Action` value `set_plan_requirement`, the `EventType` and `ThreadEntryType` values `request.plan_required` and `request.plan_waived`, and the input `PlanRequirementInput`. All are additive. `requireApproval` changes after the request opens, and the gate of D49 uses its current value.
    - Pull request unlinks, decision D53: the endpoint Q19 and the tool `unlink_pull_request`, the `Action` value `unlink_pull_request`, the `EventType` and `ThreadEntryType` value `pull_request.unlinked`, and `UnlinkPullRequestInput`. All are additive.
    - Blame, decision D59: the endpoint V17 and the schema `Blame`. All are additive.
    - Quick open ranking, decision D54: V16 also matches a name by word starts, for example `CE` for `CommandExecutor`, ranks word starts between a name prefix and a name substring, and orders by the length of the name before the length of the path. The wire format does not change.
    - Symbols for more languages, decisions D56 and D57: V9, symbol anchors, and V16 also cover JavaScript, JSX, TypeScript, TSX, Python, Go, Rust, Java, C#, Ruby, Bash, Scala, Zig, and Lua files. `language` takes their V7 values, the open set `SymbolKind` gets `struct`, `type`, `module`, and `macro`, and the V9 ETag has its own version `v4`. V7 gives `scala`, `zig`, and `lua` for `.scala`, `.zig`, and `.lua` files, and its ETag is `v2`. V14 stays PHP only.
    - Twig symbols, decision D60: V9, symbol anchors, and V16 also cover Twig files. `language` is `twig`, the open set `SymbolKind` gets `block`, and the V9 ETag is `v5`.
    - Pull request state, decision D64: `Request.pullRequests` with the closed set `PullRequestState`, and the live update type `pull_request`. All are additive. For a GitHub repository, `link_pull_request` and `unlink_pull_request` match a linked pull request by its number, so a link under an earlier name of the repository still matches after a rename, and `unlink_pull_request` also takes the URL as linked. The server reads the state of a linked GitHub pull request.
    - Check of every pull request, decision D64: the endpoint R8, the input `CheckEveryPullRequestInput`, and `github.checkEveryPullRequest` in `Repository`. All are additive.
    - Product name, decision D14: the MCP server name, `serverInfo.name`, the skill name, the Bearer realm, the pin refs, the live update ID, and the schema `$id` base use `slopmower`. Token secrets start with `sm_`.
    - Agent suggestions, decision D72: the endpoints Q20, Q21, and Q22, the tools `start_review` and `suggest_request`, the `Action` values `accept_suggestion` and `dismiss_suggestion`, the `EventType` and `ThreadEntryType` values `request.suggestion_accepted` and `request.suggestion_dismissed`, the inputs `SuggestRequestInput`, `AcceptSuggestionInput`, and `DismissSuggestionInput`, the closed set `SuggestionState` on the new property `suggestion`, and the filter `suggestion` of Q1 and `list_requests`. All are additive. V1 also accepts `B`. A `request.opened` with an agent actor opens a suggestion with the same payload, and one with a user actor gives `suggestion: null`, so stored events need no change. While a suggestion is pending, `claim`, `mark_wont_do`, and `set_plan_requirement` are refused, `awaiting` rule 3 matches it, and rule 2 counts an accept as a user message. V15 does not carry a pending suggestion.
    - Request titles, decision D75: the endpoint Q23 and the tool `set_request_title`, the `Action` value `set_title`, the `EventType` and `ThreadEntryType` value `request.retitled`, the input `TitleInput`, the property `title` of `Request`, `RequestSummary`, and `Draft`, and the optional input `title` of Q2, D2, and D3. These are additive. Not additive: the required `title` of Q20 and `suggest_request`, and the new meaning of `summary`, which is the title when one is set. `request.opened` has the payload field `title`, read as null when missing, so stored events need no change.
    - Latest commits, decision D76: the endpoint R9 and the schemas `Commit` and `CommitLog`. All are additive.
    - Review tour, decision D77: the endpoint A4, the input `PreferencesInput`, the open set `Tour`, and the property `preferences` of `Me` with the schema `Preferences`. All are additive. A4 records no event.
    - Plain-text summary, decision D80: without a title, `summary` is the plain text of the first non-blank line of the body, without Markdown syntax. It is a changed meaning of an existing field. The wire format does not change.
    - NUL bytes, F85: an input string with U+0000 gets 422 `invalid_input` in REST and -32602 in MCP, where it gave 500 `internal_error` or, for a name lookup, an empty result. `PullRequestUrl` excludes it too. It is tighter validation, so it is listed here.
    - Pull request hosts, decision D83: Q17 and `link_pull_request` refuse a review of a local repository with 422 `invalid_input` on `url`, where they stored any https URL. Q19 and `unlink_pull_request` still remove a stored link, and `allowedActions` does not change. Not additive: it is tighter validation.
    - Delivery choices, decision D85: the properties `delivery` and `capabilities` of `Review` and `Request`, the schemas `Delivery`, `DeliveryInput`, and `Capabilities`, the open set `Workspace`, the optional inputs `delivery` of D5 and `pullRequest` of Q15, and the payload fields `delivery` of `batch.submitted` and `pullRequest` of `request.proposal_approved`, read as null when missing. All are additive. The API `Event` does not change.
    - MCP transport limit and sync fetch wait, F86: `mcp_http` counts per user, not per token, so all tokens of a user share one bucket. A synchronous fetch answers `fetch_failed` after waiting 5 s for a running fetch, where it waited up to 60 s (D93). Both are tighter limits, so they are listed here.
    - One draft now, decision D101: the optional input `draftIds` of D5. It is additive. Without it, D5 submits every draft of the caller.
    - Request types, decision D102: the open set `RequestType`, the property `type` of `Request`, `RequestSummary`, and `Draft`, and the optional input `type` of Q2, D2, and D3. All are additive. `request.opened` has the payload field `type`, read as `change` when missing, so stored events need no change.
    - Comment groups, decision D103: the property `group` of `Request`, `RequestSummary`, and `Draft`, the optional input `group` of Q2, D2, and D3, and the optional query `group` of Q1 and `list_requests`. All are additive. `request.opened` has the payload field `group`, read as null when missing, so stored events need no change.
    - Structured agent questions, decision D107: the optional input `questions` of Q4 and `reply_to_request`, the schema `Question`, and the property `questions` of `Event` and `ThreadEntry`. All are additive. `request.commented` has the payload field `questions`, read as `[]` when missing, so stored events need no change.
    - No pull request choice on an approval, decision D108: Q15 has no input `pullRequest`, and a body with it answers as one without it. `Request.delivery` is `Review.delivery`, so a stored approval with `pullRequest` no longer changes it. Not additive: it removes an input and changes the meaning of `Request.delivery`. Readers ignore the `pullRequest` of a stored `request.proposal_approved`, so stored events need no change.
    - No rejection of a proposal, decision D110: Q16, the input `RejectProposalInput`, and the `Action` value `reject_proposal` are gone. The user asks for changes with a reply (Q4), which keeps the proposal pending. Not additive: it removes an endpoint and an `Action` value. `ProposalState` keeps `rejected` and `ThreadEntryType` keeps `request.proposal_rejected`, so stored events need no change.
    - Draft anchor change, decision D115: the optional input `anchor` of D3, which moves a `new_request` draft. It is additive.
    - Issue tracker, decisions D116 to D118: the nine issue tools of [mcp.md](mcp.md#issue-tools), the schemas `Project` and `Issue` with their pages, the definitions `ProjectKey`, `IssueKey`, `IssueStatus`, `ApprovalMode`, `IssueSection`, and `IssueEntryKind`, and the second skill. All are additive. Issues are not event data.
    - Issue endpoints, decision D120: the endpoints P1 and I1 to I4 of [rest-api-issues.md](rest-api-issues.md), and the inputs `IssueCommentInput` and `ApprovePlanInput`. All are additive. An approval by a user has `reviewer` and `reviewNote` null, and it hands an issue that waits for its requester to the assignee (D134).
    - Comment labels, decision D121: the closed set `CommentLabel`, the property `label` of `IssueEntry`, the optional input `label` of I3 and `comment_on_issue`, the endpoint I5 and the tool `list_comments`, and the schemas `IssueComment` and `IssueCommentPage`. All are additive. Without `label`, a comment gets `comment`, and a comment stored without a label reads as `comment`.
    - Projects and issue writes in REST, decision D122: the endpoints P2, P3, and I6 to I8 of [rest-api-issues.md](rest-api-issues.md), and the inputs `CreateProjectInput`, `UpdateProjectInput`, `CreateIssueInput`, `UpdateIssueInput`, and `IssueStatusInput`. All are additive. No rule of the issue tools changes: a user was bound by the content rules only. The refusal of an empty section names no tool, because a user reads it too.
    - Timeline of an issue, decision D123: the properties `replaces` and `replacedBy` of `IssueEntry`, the optional input `replaces` of I3 and `comment_on_issue`, and the optional `history` of I2 and `get_issue`. Not additive: without `history`, I2 and `get_issue` leave out each replaced entry, and I5 and `list_comments` leave out each replaced comment. With `history`, a `section_changed` entry has its text in `body`. The stored entries need no change.
    - Questions on an issue, decision D124: the optional input `questions` of I3 and `comment_on_issue`, and the property `questions` of `IssueEntry` and `IssueComment`. Not additive: `CommentLabel` gets the value `answer`, the server sets `question` and `answer` on a comment with questions and refuses both on a comment without, and `body` of `IssueComment` can be empty. A stored comment has `questions` empty, and one with the label `question` keeps it.
    - Issue key links, decision D125: the property `projectKeys` of `Me`. It is additive.
    - Dependencies of issues, decision D126: the set `IssueLinkKind`, the property `kind` of `IssueLink`, the optional input `kind` of `link_issues`, the endpoint I9, and the schema `IssueGraph`. Not additive: a second `link_issues` call for a pair replaces its link, where it gave `invalid_input`. A stored link has the kind `relates`.
    - Blame authors, decision D127: the property `contributors` of `Blame` with the schema `BlameContributor`, and the properties `contributorIndex` and `htmlUrl` of `BlameCommit`. All are additive. The V17 ETag is `v2` and holds the code access.
    - Updates of a project, decision D128: the tool `get_issue_updates`, the endpoint I10, the schema `IssueUpdatesPage`, the topic of a project, the live-update type `issue`, and the third selector of A3. All are additive. A stored entry has no number and comes before every cursor.
    - Approval per issue, decision D129: the property `approvalGuidelines` of `Project`, the property `approval` of `Issue` and `IssueSummary` with the closed set `IssueApproval`, and the optional inputs `approvalGuidelines` of P2 and P3 and `approval` of I6, I7, `create_issue`, and `update_issue`. Not additive: `ApprovalMode` gets the value `by_issue`. A stored issue has no approval and reads as `user`.
    - Claims of issues, decision D130: the definition `SessionName`, the schema `IssueClaim`, the property `claim` of `Issue` and `IssueSummary`, the input `session` of `update_issue`, `set_issue_status`, `approve_plan`, `comment_on_issue`, I3, I7, and I8, and the endpoint I11. Not additive: the four tools need `session`, and so do I3, I7, and I8 from a token. A write of an agent on an issue that another session holds answers `invalid_input` on `session`. A stored issue has no claim.
    - Dismissed questions, decision D124: the optional input `dismiss` of I3. Not additive: `CommentLabel` gets the value `dismissal`, which the server sets and refuses on a comment without questions and without `dismiss`, and a move to `wont_do` writes a `dismissal` comment for each open question comment. A stored question comment stays open until a comment replaces it.
    - Commits of an issue, decision D132: the endpoint I12 and the schema `IssueCommits`. All are additive.
    - Issue category, decision D133: the closed set `IssueCategory`, the property `category` of `Issue` and `IssueSummary`, the optional input `category` of I7 and `update_issue`, and the filter `category` of I1 and `list_issues`. Not additive: I6 and `create_issue` need `category`. A stored issue reads as `change`.
    - Who has the next step, decision D134: the closed sets `WaitingFor` and `IssuePartyKind`, the schema `IssueParty`, the properties `requester`, `assignee`, and `waitingFor` of `Issue` and `IssueSummary`, the property `waitingFor` of `IssueEntry`, the optional inputs `requester` and `assignee` of I6, I7, `create_issue`, and `update_issue`, the optional input `waitingFor` of I8 and `set_issue_status`, and the filter `waitingForKind` of I1 and `list_issues`. Not additive: `IssueStatus` loses `awaiting_user_input` and gets `approved`, an approval of a user hands the issue to its assignee in place of a move to `todo`, I9 shows the issues that wait for a user and are not in `draft` in place of those in `awaiting_user_input` and `in_review`, and an agent sets `done` from `approved` in every mode. A migration rewrites the stored `status_changed` entries with `awaiting_user_input` as hand-overs, which D123 otherwise forbids.
    - Open sets in the MCP output schemas, decision D135: each closed set of an `outputSchema` of `tools/list` accepts any string. It relaxes validation. The schema files and REST keep the closed sets.
    - Hand-over with a comment, decision D136: the optional input `waitingFor` of I3. It is additive.
    - Request for changes of a plan, decision D136: the optional input `planRevision` of I3, and `IssueEntry.planRevision` on a `review` comment. A new plan version does not replace such a comment. It is additive.
    - Issue ranking, decision D137: the closed set `IssuePriority`, the optional input `priority` of I6 and `create_issue`, the property `lastActivityAt` of `Issue` and `IssueSummary`, the optional inputs `sort`, `activeWithinHours`, `idleForHours`, and `noActivity` of I1 and `list_issues`, and the endpoint I13 with the input `RankIssueInput`. Not additive: I1 and `list_issues` sort by rank by default, bugs first, and without `status` return only the open issues. A stored issue has the rank of its number.
    - Agent notes, decision D143: the property `notes` of `Issue` and the optional input `notes` of I7 and `update_issue`. Not additive: `IssueSection` gets the value `notes`. The MCP output schemas accept it as an open set (D135). A stored issue has `notes` null.
    - Length limit on agent text, decision D144: a token or an MCP call writes at most 1,500 characters into `problem`, `plan`, and `result`, where it wrote 65,536. Not additive: it is tighter validation. A stored longer text stays, and a resend of it passes.
    - Length limit on a proposal plan, decision D145: Q14 and `propose_solution` take at most 1,500 characters in `plan`, where they took 65,536. Not additive: it is tighter validation. A stored longer proposal stays.
    - A client with an older `tools/list`, decision D146: the MCP output schemas of `tools/list` have no value limits, and a `tools/call` takes the string form of an integer or boolean input. It relaxes validation, so it is additive. The schema files and REST keep the limits.
    - Acceptance criteria, decision D147: the property `acceptanceCriteria` of `Issue`, and the optional input `acceptanceCriteria` of I6, I7, `create_issue`, and `update_issue`. Not additive: `IssueSection` gets the value `acceptanceCriteria`, which the MCP output schemas accept as an open set (D135). A stored issue has `acceptanceCriteria` null.
    - YOLO mode, decision D148: the property `yoloMode` of `Project`, the optional input `yoloMode` of P3, the tools `yolo_set_approval` and `yolo_release_claim`, the resource `yolo_mode`, and the error `forbidden` from these tools. Additive: new properties, an optional input, new tools, and `forbidden` for a new situation. A stored project has `yoloMode` false.
    - Plan approval after the result, SM-168: I4 hands an issue that waits for its requester to the assignee only in `draft`, `todo`, and `in_progress`. Not additive: in `in_review` and `approved`, I4 writes no `status_changed` entry, and the issue keeps its `waitingFor`.
    - No comment label `papercut`, decision D121: `CommentLabel` loses the value `papercut`. Not additive: it removes a value of a closed set. A migration gives each stored `papercut` comment the label `comment` and keeps its text.
    - Field changes in the thread, decision D149: the `IssueEntryKind` value `field_changed`, the closed set `IssueField`, and the properties `field`, `oldValue`, and `newValue` of `IssueEntry`, null on the other kinds. Additive: a value of an open set and new properties. Not additive: a change of the title, `category`, `approval`, `requester`, or `assignee` through I7, `update_issue`, or `yolo_set_approval` now writes an entry, which counts as activity and reaches I10 and `get_issue_updates`. A stored issue has no such entry for earlier changes.
    - Claims of issues, decision D130, amended by SM-211 and SM-169: a write after which the issue waits for no agent ends the claim, also a change of a party. It changes a rule and no field.
    - Sessions on thread entries, SM-148: the property `session` of `IssueEntry`, and the optional input `session` of I10 and `get_issue_updates`. Additive: a new property and an optional input, without which I10 and `get_issue_updates` leave out every entry of the token. A stored entry has `session` null.
    - Entries with text in the current content, SM-16: without `history`, I2 and `get_issue` keep only a `comment`, a `status_changed` entry with a `note`, and a `plan_approved` entry with a `reviewNote`. Not additive: a changed default. `history: true` returns every entry, and I10 and `get_issue_updates` do not change.
    - Hand-over with a question, SM-164: the optional input `waitingFor` of `comment_on_issue`, and `waitingFor` of I3 from a token. It relaxes validation, so it is additive.
    - Suggested diff, decision D153: the optional input `diff` of Q20 and `suggest_request`, and the payload field `diff` of `request.opened`, read as null when missing. `ThreadEntry.diff` and `Event.diff` are set on the `request.opened` entry of a suggestion with a diff. Additive: an optional input, and a nullable property on one more event type.
    - Edited suggestion, decision D154: the optional input `body` of Q21, and the payload field `body` of `request.suggestion_accepted`, read as null when missing. Additive: an optional input. Not additive: `Request.body` and `summary` are the accepted text and can differ from the body of the first thread entry, and the `request.suggestion_accepted` entry has `body` after an edit, where it was always null.
    - Type and group changes, decision D155: the endpoints Q24 and Q25, the inputs `TypeInput` and `GroupInput`, the `Action` values `set_type` and `set_group`, and the `EventType` and `ThreadEntryType` values `request.retyped` and `request.regrouped`. These are additive. Not additive: `type` and `group` of `Request` and `RequestSummary` can change after the request opens, a changed meaning.
    - Results of the issue tools, decision D156. Not additive: I3, I4, I6 to I8, I11, I13, and the eight issue write tools return `IssueWriteResult`, where they returned `Issue`. `get_issue` returns `IssueSelection`, where it returned `IssueDetail`, and its sections, `planApproval`, `links`, and `thread` come only with `fields`. `label` of I5 and `list_comments` is a list. `IssueComment.body` is nullable. Additive: `fields`, `notesSections`, `label`, `kind`, `since`, `limit`, and `bodies` of I2 and `get_issue`, `since` and `bodies` of I5 and `list_comments`, and `chars` of `IssueEntry` and `IssueComment`. A client that connected before the change reconnects once, as D146 says.
    - Updates without text, decision D128. Not additive: an entry of I10 and `get_issue_updates` has `body`, `note`, and `reviewNote` null, `questions` empty, and `chars` set, where it had the text. A client that read the answers of the user from the updates reads them with I2 or `get_issue`. An open session needs no reconnect, because the schema of the entry does not change.
    - Session of the first entries, decision D157: the optional input `session` of I6 and `create_issue`, and the property `session` of `IssueComment`. All are additive.
    - Approval by material, decision D158. Not additive: in a `by_issue` project, I6 of a token and `create_issue` need `material` and `materialReason`, or `approval` `user`, and refuse `approval` `agent_review` and `self`. In the approval `self`, an agent needs `approve_plan` before `in_progress`, where it needed no approval. A new issue of a token that states `material` has a comment entry with the statement, in its thread and in the lists of comments. `skillUrl` and `issuesSkillUrl` of `Me.links` name the install file of a skill, where they named its text. Additive: the inputs `material` and `materialReason`, `notMaterialApproval` and `unsureApproval` of `Project` and P3, an optional `reviewer` of `approve_plan`, the pages `/docs/skill/install/SKILL.md` and `/docs/skill-issues/install/SKILL.md`, and the MCP resources `slopmower://skills/slopmower` and `slopmower://skills/slopmower-issues`. A client that connected before the change reconnects once, as D146 says.
    - Tool results without null members, decision D159. Not additive: a tool result leaves out each member whose value is null, and its text copy is compact JSON, where it was indented. The bundled output schemas require no member. REST does not change. A connected session reconnects once, because the `outputSchema` of each tool changes.
    - Approval on record, decision D163. Not additive: `approval` of `Issue`, `IssueSummary`, `IssueWriteResult`, and `IssueSelection` is null for an ended issue without a stored approval, and absent in a tool result. A `field_changed` entry of the approval can have `oldValue` null. A connected session reconnects once, because the `outputSchema` of the issue tools changes.
    - Size of an answer, bug SM-279. Not additive, a changed meaning: `chars` of I2, I5, I10, `get_issue`, `list_comments`, and `get_issue_updates` also counts each question of the entry with its detail and its answer, so an answer of a user no longer has `chars` 0. The schemas do not change.
    - Short results of the request write tools, decision D160. Not additive: the ten request write tools return `RequestWriteResult`, `link_commits` returns `LinkCommitsWriteResult`, and `link_pull_request` returns `LinkPullRequestWriteResult`, where they returned the REST result with the whole request summary and each new event. REST keeps its results. A connected session reconnects once, because the `outputSchema` of each of the twelve tools changes.
    - Each issue summary once, decision D161. Not additive: an item of `list_comments` and an entry of `get_issue_updates` have `issue`, the key, where they had the summary, and the result has `issues` with the summary of each issue once. `list_comments` with `issue` has `issues` empty. I5 and I10 keep their pages. `IssueComment` is `IssueCommentEntry` with `issue`, the same members. A connected session reconnects once, because the `outputSchema` of the two tools changes.
    - One part of the notes, decision D162: the optional input `notesSection` of I7 and `update_issue`. Additive.
    - Approval raised only, decision D165. Not additive, a changed meaning: `yolo_set_approval` refuses a lower approval with `invalid_input` on `approval`, and raises `self` to `agent_review`.
    - The builder is no reviewer, decision D166. Not additive: `approve_plan` and a move of an agent to `approved`, `done`, or `wont_do` refuse with `invalid_input` on `reviewer` the session of the call and the session that wrote the newest plan revision. In `agent_review` an agent sets `approved` and `done` only from `in_review`. The property `planSession` of `IssueEntry` is additive.
    - Commits before the plan approval, decision D167: the property `commitsBeforeApproval` of `IssueSummary`, the properties `authoredAt` and `beforeApproval` of each commit of I12, and the input `firstCommitAuthoredAt` of I8 and `set_issue_status`. Not additive: a move of a token to `in_review` or `done` from another status needs `firstCommitAuthoredAt`.
    - Decisions of the user stay with the user, decision D168: the input `openQuestionsForUser` of I8 and `set_issue_status`, and the `CommentLabel` value `coordination`. Not additive: a move of a token to `done` needs `openQuestionsForUser` 0 and no open question comment.
    - Limits of the texts of an agent, decision D169. Not additive: a token gets `invalid_input` for a new text above 15,000 characters in `notes`, 4,000 in `followUps` and in a comment body, and 3,000 in a review note and a status note. The schemas do not change.
    - Actors of a tool result, decision D170. Not additive: in a tool result each actor is `ToolActor` and each requester and assignee is `ToolIssueParty`, `{kind, name}`, without `userId`, `agentName`, and `avatarUrl`. REST and the `details` of an error keep the whole actor. A connected session reconnects once, because the `outputSchema` of the tools changes.
    - Open blockers in the summary, decision D172: the property `blockedBy` of `IssueSummary`. Additive in REST. A connected session reconnects once, because the `outputSchema` of the issue tools changes.
    - Reason of a replacement, decision D171: the optional input `reason` of I3 and `comment_on_issue`, and the property `reason` of `IssueEntry`. Not additive: I3 and `comment_on_issue` refuse a replacement of a `decision`, a `deviation`, or a `finding` without `reason`, and of a question comment by a token. A connected session reconnects once, because the input schema of `comment_on_issue` changes.

## 9. Contract tests

- Functional tests validate REST responses with `JsonApiAssertions::assertApiResponse()`, which uses `opis/json-schema` 2.6.0.
- Every MCP `structuredContent` is validated against the `outputSchema` of its tool, has no null member, and equals its compact text copy. Every fixture of a tool result is validated, without its null members, against the bundled copy of its schema.
- Every fixture in [section 11](#11-fixtures) is validated against the schema that the table names. The TypeScript types of the web UI are checked against the same fixture files.
- `McpRestParityTest` compares the MCP payload with the REST payload with each actor and issue party as `{kind, name}` and without its null members, for every tool with a REST endpoint: `list_repositories`, `list_reviews`, `list_requests`, `get_updates`, `get_request`, every write tool of the requests and reviews, `list_projects`, `list_issues`, `get_issue`, `create_issue`, `update_issue`, `set_issue_status`, `comment_on_issue`, `list_comments`, and `get_issue_updates`. For a request write tool, it compares the short result with the same members of the REST payload (D160). For `list_comments` and `get_issue_updates`, it compares the result with the REST page after it moves each summary to `issues` (D161). See [mcp.md](mcp.md#6-mcp-and-rest).

## 10. Schemas

- Every file uses `"$schema": "https://json-schema.org/draft/2020-12/schema"` and a 2-space indent.
- `$id` has the base `https://slopmower.invalid/schemas/v1/`. The `.invalid` top-level domain of RFC 2606 makes it a stable identifier that never resolves.
- The tests register an `opis/json-schema` loader that maps this prefix to `docs/specs/schemas/`: `$validator->resolver()->registerPrefix('https://slopmower.invalid/schemas/v1/', $schemaDir)`.
- `GET /docs/schemas/v1/{file}.schema.json` serves the same files as `application/schema+json`.
- Response schemas never set `additionalProperties: false`.
- Patterns use only syntax that both ECMA-262 and PCRE accept, for example `\x00` and not `\u0000`.

| File | `$id` | Content |
|---|---|---|
| [common.schema.json](schemas/common.schema.json) | `https://slopmower.invalid/schemas/v1/common.schema.json` | `$defs` only: IDs, SHAs, paths, times, cursors, `NoNulText`, `Markdown`, `Title`, `Group`, `UnifiedDiff`, `Proposal`, `ProjectKey`, `IssueKey`, and the shared enums |
| [error.schema.json](schemas/error.schema.json) | `https://slopmower.invalid/schemas/v1/error.schema.json` | Error body and the `details` shape per code |
| [actor.schema.json](schemas/actor.schema.json) | `https://slopmower.invalid/schemas/v1/actor.schema.json` | Actor: user, agent, or system |
| [anchor.schema.json](schemas/anchor.schema.json) | `https://slopmower.invalid/schemas/v1/anchor.schema.json` | Anchor of a request with a code location, plus `LineRange`, `SymbolRef`, `ContentSnapshot`, `AnchorSummary`, `AnchorInput`. A general request has no anchor. |
| [location.schema.json](schemas/location.schema.json) | `https://slopmower.invalid/schemas/v1/location.schema.json` | Location of an anchor at another commit |
| [repository.schema.json](schemas/repository.schema.json) | `https://slopmower.invalid/schemas/v1/repository.schema.json` | Repository, plus `LocalDirectory` and `Sync` |
| [repository-candidate.schema.json](schemas/repository-candidate.schema.json) | `https://slopmower.invalid/schemas/v1/repository-candidate.schema.json` | A repository that the user can connect |
| [review.schema.json](schemas/review.schema.json) | `https://slopmower.invalid/schemas/v1/review.schema.json` | Review, plus `IndexStatus` and `RequestCounts` |
| [request-summary.schema.json](schemas/request-summary.schema.json) | `https://slopmower.invalid/schemas/v1/request-summary.schema.json` | RequestSummary for lists and command results, plus `CarriedFrom`. `anchor` is null for a general request, `title` is null for a request without a title, and `suggestion` is null for a request of the user. |
| [request.schema.json](schemas/request.schema.json) | `https://slopmower.invalid/schemas/v1/request.schema.json` | Request in full, plus `PullRequest` and `CodeExcerpt`. A general request has `anchor`, `location`, `excerpt`, and `outdated` null. A request without a title has `title` null. A request of the user has `suggestion` null. |
| [thread-entry.schema.json](schemas/thread-entry.schema.json) | `https://slopmower.invalid/schemas/v1/thread-entry.schema.json` | One entry of a request thread |
| [event.schema.json](schemas/event.schema.json) | `https://slopmower.invalid/schemas/v1/event.schema.json` | One event of the review event log |
| [commit-link.schema.json](schemas/commit-link.schema.json) | `https://slopmower.invalid/schemas/v1/commit-link.schema.json` | A commit linked to a request |
| [commit-diff.schema.json](schemas/commit-diff.schema.json) | `https://slopmower.invalid/schemas/v1/commit-diff.schema.json` | Diff data of one linked commit, plus `CommitDiffFile` |
| [commit.schema.json](schemas/commit.schema.json) | `https://slopmower.invalid/schemas/v1/commit.schema.json` | One commit of a commit list |
| [tree-entry.schema.json](schemas/tree-entry.schema.json) | `https://slopmower.invalid/schemas/v1/tree-entry.schema.json` | One entry of a tree listing |
| [file-content.schema.json](schemas/file-content.schema.json) | `https://slopmower.invalid/schemas/v1/file-content.schema.json` | File metadata at the review commit |
| [blame.schema.json](schemas/blame.schema.json) | `https://slopmower.invalid/schemas/v1/blame.schema.json` | The blame of a file at the review commit, plus `BlameRange`, `BlameCommit`, and `BlameContributor` |
| [symbol.schema.json](schemas/symbol.schema.json) | `https://slopmower.invalid/schemas/v1/symbol.schema.json` | One symbol of a file |
| [declaration.schema.json](schemas/declaration.schema.json) | `https://slopmower.invalid/schemas/v1/declaration.schema.json` | One declaration of a name at the review commit |
| [search-hit.schema.json](schemas/search-hit.schema.json) | `https://slopmower.invalid/schemas/v1/search-hit.schema.json` | One hit of a search at the review commit: `FileHit` or `SymbolHit` |
| [draft.schema.json](schemas/draft.schema.json) | `https://slopmower.invalid/schemas/v1/draft.schema.json` | A draft of the pending batch |
| [batch-submission.schema.json](schemas/batch-submission.schema.json) | `https://slopmower.invalid/schemas/v1/batch-submission.schema.json` | Result of a batch submission |
| [carry-over-result.schema.json](schemas/carry-over-result.schema.json) | `https://slopmower.invalid/schemas/v1/carry-over-result.schema.json` | Result of a carry-over, plus `CarryOverItem` and `CarryOverOutcome` |
| [api-token.schema.json](schemas/api-token.schema.json) | `https://slopmower.invalid/schemas/v1/api-token.schema.json` | ApiToken, plus `TokenName` and `ApiTokenWithSecret` |
| [updates-page.schema.json](schemas/updates-page.schema.json) | `https://slopmower.invalid/schemas/v1/updates-page.schema.json` | Result of the updates endpoint and `get_updates`, plus `UpdatedRequest` |
| [request-command-result.schema.json](schemas/request-command-result.schema.json) | `https://slopmower.invalid/schemas/v1/request-command-result.schema.json` | Result of a request command |
| [link-commits-result.schema.json](schemas/link-commits-result.schema.json) | `https://slopmower.invalid/schemas/v1/link-commits-result.schema.json` | Result of Q7 |
| [link-pull-request-result.schema.json](schemas/link-pull-request-result.schema.json) | `https://slopmower.invalid/schemas/v1/link-pull-request-result.schema.json` | Result of Q17 |
| [request-write-result.schema.json](schemas/request-write-result.schema.json) | `https://slopmower.invalid/schemas/v1/request-write-result.schema.json` | MCP only: the short result of a request write tool, plus `RequestWriteState`, `LinkCommitsWriteResult`, and `LinkPullRequestWriteResult` |
| [me.schema.json](schemas/me.schema.json) | `https://slopmower.invalid/schemas/v1/me.schema.json` | The caller, the tenant, the features, the plan, the usage, the links, the preferences, and the project keys, plus `TenantPlan`, `LimitUsage`, and `Preferences` |
| [lists.schema.json](schemas/lists.schema.json) | `https://slopmower.invalid/schemas/v1/lists.schema.json` | `$defs` only: every page and list, `MercureAuthorization`, and `CodeToken` |
| [inputs.schema.json](schemas/inputs.schema.json) | `https://slopmower.invalid/schemas/v1/inputs.schema.json` | `$defs` only: every REST request body |
| [live-update.schema.json](schemas/live-update.schema.json) | `https://slopmower.invalid/schemas/v1/live-update.schema.json` | Data of one Mercure update, IDs only |
| [project.schema.json](schemas/project.schema.json) | `https://slopmower.invalid/schemas/v1/project.schema.json` | A project of the issue tracker, with the names of its repositories |
| [issue.schema.json](schemas/issue.schema.json) | `https://slopmower.invalid/schemas/v1/issue.schema.json` | An issue without its links and its thread, plus `PlanApproval`, `IssueSummary`, `IssueLink`, `IssueEntry`, `IssueCommentEntry`, `IssueComment`, `KeyedIssueComment`, `IssueDetail`, the result of I2 and `get_issue`, `IssueGraph`, the result of I9, `IssueUpdatesPage`, the result of I10, `GetIssueUpdatesResult`, the result of `get_issue_updates`, and `IssueCommits`, the result of I12 |

## 11. Fixtures

- A fixture is a complete, realistic document. Its name is `<schema>.<case>.json`, where `<schema>` is the base name of its schema file.
- Most fixtures tell one story: the user reviews `acme/billing` at commit `79f8595a4c1e`, opens two requests, and the agent `claude-code laptop` works on them and suggests one more. The others show a closed review, other token states, a local sign-in, and the issue `BILL-12` of the project `BILL`.
- Every fixture must validate against the schema in the table. Every inline JSON example in these specification files that names a fixture must equal that fixture.

| Fixture | Schema | Used by |
|---|---|---|
| [api-token.with-secret.json](fixtures/api-token.with-secret.json) | `api-token.schema.json#/$defs/ApiTokenWithSecret` | T2 |
| [batch-submission.submitted.json](fixtures/batch-submission.submitted.json) | `batch-submission.schema.json` | D5 |
| [blame.php.json](fixtures/blame.php.json) | `blame.schema.json` | V17 |
| [carry-over-result.mixed.json](fixtures/carry-over-result.mixed.json) | `carry-over-result.schema.json` | V15 |
| [commit-diff.modified.json](fixtures/commit-diff.modified.json) | `commit-diff.schema.json` | Q9 |
| [draft.new-general-request.json](fixtures/draft.new-general-request.json) | `draft.schema.json` | D2 |
| [draft.new-request.json](fixtures/draft.new-request.json) | `draft.schema.json` | D2, D3 |
| [draft.reply.json](fixtures/draft.reply.json) | `draft.schema.json` | D2, D3 |
| [error.commit-not-found.json](fixtures/error.commit-not-found.json) | `error.schema.json` | R9, V1, Q3, `get_request`, `start_review` |
| [error.commits-not-available.json](fixtures/error.commits-not-available.json) | `error.schema.json` | Q9, Q10, `mark_ready_for_review` |
| [error.forbidden.json](fixtures/error.forbidden.json) | `error.schema.json` | Any `S`-only endpoint called with a token |
| [error.internal-error.json](fixtures/error.internal-error.json) | `error.schema.json` | Any endpoint and tool |
| [error.invalid-input-method.json](fixtures/error.invalid-input-method.json) | `error.schema.json` | Any path with a wrong method, 405 |
| [error.invalid-input.json](fixtures/error.invalid-input.json) | `error.schema.json` | Q11, `mark_wont_do` |
| [error.invalid-transition.json](fixtures/error.invalid-transition.json) | `error.schema.json` | Q5, `claim_request` |
| [error.limit-exceeded.json](fixtures/error.limit-exceeded.json) | `error.schema.json` | R3, V1, V15, Q2, Q20, D5 |
| [error.not-found.json](fixtures/error.not-found.json) | `error.schema.json` | Any invisible ID |
| [error.rate-limited.json](fixtures/error.rate-limited.json) | `error.schema.json` | Any endpoint and tool, the MCP transport |
| [error.repository-unavailable.json](fixtures/error.repository-unavailable.json) | `error.schema.json` | R5, R9, V1, V6 to V9, V14, V17, Q2, Q3, Q9, Q10, Q20 |
| [error.review-closed.json](fixtures/error.review-closed.json) | `error.schema.json` | Writes on a closed review |
| [error.unauthorized.json](fixtures/error.unauthorized.json) | `error.schema.json` | Any endpoint, the MCP transport |
| [file-content.browser.json](fixtures/file-content.browser.json) | `file-content.schema.json` | V7 of a `browser` repository |
| [file-content.php.json](fixtures/file-content.php.json) | `file-content.schema.json` | V7 |
| [issue.commits.json](fixtures/issue.commits.json) | `issue.schema.json#/$defs/IssueCommits` | I12 |
| [issue.detail.json](fixtures/issue.detail.json) | `issue.schema.json#/$defs/IssueDetail` | I2 without `fields`, with `history` |
| [issue.graph.json](fixtures/issue.graph.json) | `issue.schema.json#/$defs/IssueGraph` | I9 |
| [issue.updates-cursor.json](fixtures/issue.updates-cursor.json) | `issue.schema.json#/$defs/IssueUpdatesPage` | I10 with a cursor, `get_issue_updates` as a short copy |
| [issue.get-issue-updates-result.json](fixtures/issue.get-issue-updates-result.json) | `issue.schema.json#/$defs/GetIssueUpdatesResult` | `get_issue_updates` with a cursor |
| [issue.updates-first-call.json](fixtures/issue.updates-first-call.json) | `issue.schema.json#/$defs/IssueUpdatesPage` | I10 without a cursor, `get_issue_updates` |
| [issue.plan-approved.json](fixtures/issue.plan-approved.json) | `issue.schema.json#/$defs/IssueWriteResult` | `approve_plan`, and the shape of every issue write: I3, I4, I6 to I8, I11, I13, and the write tools |
| [issue.selection.json](fixtures/issue.selection.json) | `issue.schema.json#/$defs/IssueSelection` | `get_issue` and I2 with `fields` of `plan`, `notesOutline`, and `thread`, `label` of `decision`, and `bodies` false |
| [inputs.accept-suggestion.json](fixtures/inputs.accept-suggestion.json) | `inputs.schema.json#/$defs/AcceptSuggestionInput` | Q21 |
| [inputs.approve-plan.json](fixtures/inputs.approve-plan.json) | `inputs.schema.json#/$defs/ApprovePlanInput` | I4 |
| [inputs.approve-proposal.json](fixtures/inputs.approve-proposal.json) | `inputs.schema.json#/$defs/ApproveProposalInput` | Q15 |
| [inputs.carry-over.json](fixtures/inputs.carry-over.json) | `inputs.schema.json#/$defs/CarryOverInput` | V15 |
| [inputs.close-review.json](fixtures/inputs.close-review.json) | `inputs.schema.json#/$defs/CloseReviewInput` | V4 |
| [inputs.comment.json](fixtures/inputs.comment.json) | `inputs.schema.json#/$defs/CommentInput` | Q4 |
| [inputs.code-access.json](fixtures/inputs.code-access.json) | `inputs.schema.json#/$defs/CodeAccessInput` | R10 |
| [inputs.connect-github.json](fixtures/inputs.connect-github.json) | `inputs.schema.json#/$defs/ConnectRepositoryInput` | R3 |
| [inputs.connect-local.json](fixtures/inputs.connect-local.json) | `inputs.schema.json#/$defs/ConnectRepositoryInput` | R3 |
| [inputs.create-draft-general-request.json](fixtures/inputs.create-draft-general-request.json) | `inputs.schema.json#/$defs/CreateDraftInput` | D2 with a title |
| [inputs.create-draft-new-request.json](fixtures/inputs.create-draft-new-request.json) | `inputs.schema.json#/$defs/CreateDraftInput` | D2 |
| [inputs.create-draft-reply.json](fixtures/inputs.create-draft-reply.json) | `inputs.schema.json#/$defs/CreateDraftInput` | D2 |
| [inputs.create-issue.json](fixtures/inputs.create-issue.json) | `inputs.schema.json#/$defs/CreateIssueInput` | I6 with `priority`, `create_issue` |
| [inputs.create-project.json](fixtures/inputs.create-project.json) | `inputs.schema.json#/$defs/CreateProjectInput` | P2 |
| [inputs.create-token.json](fixtures/inputs.create-token.json) | `inputs.schema.json#/$defs/CreateTokenInput` | T2 |
| [inputs.dismiss-suggestion.json](fixtures/inputs.dismiss-suggestion.json) | `inputs.schema.json#/$defs/DismissSuggestionInput` | Q22 |
| [inputs.group.json](fixtures/inputs.group.json) | `inputs.schema.json#/$defs/GroupInput` | Q25 |
| [inputs.issue-comment-dismiss.json](fixtures/inputs.issue-comment-dismiss.json) | `inputs.schema.json#/$defs/IssueCommentInput` | I3 with `dismiss` (D124) |
| [inputs.issue-comment-review.json](fixtures/inputs.issue-comment-review.json) | `inputs.schema.json#/$defs/IssueCommentInput` | I3 with the label `review`, `waitingFor`, and `planRevision`, "Request changes" on a plan (D136) |
| [inputs.issue-comment.json](fixtures/inputs.issue-comment.json) | `inputs.schema.json#/$defs/IssueCommentInput` | I3 with a label and `replaces`, `comment_on_issue` |
| [inputs.issue-status.json](fixtures/inputs.issue-status.json) | `inputs.schema.json#/$defs/IssueStatusInput` | I8 with the note of `wont_do`, `set_issue_status` |
| [inputs.link-commits.json](fixtures/inputs.link-commits.json) | `inputs.schema.json#/$defs/LinkCommitsInput` | Q7 |
| [inputs.link-pull-request.json](fixtures/inputs.link-pull-request.json) | `inputs.schema.json#/$defs/LinkPullRequestInput` | Q17 |
| [inputs.open-general-request.json](fixtures/inputs.open-general-request.json) | `inputs.schema.json#/$defs/OpenRequestInput` | Q2 with a title |
| [inputs.open-request-approval.json](fixtures/inputs.open-request-approval.json) | `inputs.schema.json#/$defs/OpenRequestInput` | Q2 with "Ask for a plan first" |
| [inputs.open-request.json](fixtures/inputs.open-request.json) | `inputs.schema.json#/$defs/OpenRequestInput` | Q2 |
| [inputs.plan-requirement.json](fixtures/inputs.plan-requirement.json) | `inputs.schema.json#/$defs/PlanRequirementInput` | Q18 |
| [inputs.preferences.json](fixtures/inputs.preferences.json) | `inputs.schema.json#/$defs/PreferencesInput` | A4 |
| [inputs.propose-solution.json](fixtures/inputs.propose-solution.json) | `inputs.schema.json#/$defs/ProposeSolutionInput` | Q14, `propose_solution` |
| [inputs.rank-issue.json](fixtures/inputs.rank-issue.json) | `inputs.schema.json#/$defs/RankIssueInput` | I13 |
| [inputs.ready.json](fixtures/inputs.ready.json) | `inputs.schema.json#/$defs/RequiredNoteInput` | Q10, Q13 |
| [inputs.release.json](fixtures/inputs.release.json) | `inputs.schema.json#/$defs/OptionalNoteInput` | Q6, Q12 |
| [inputs.start-review.json](fixtures/inputs.start-review.json) | `inputs.schema.json#/$defs/StartReviewInput` | V1 |
| [inputs.submit-drafts.json](fixtures/inputs.submit-drafts.json) | `inputs.schema.json#/$defs/SubmitDraftsInput` | D5 |
| [inputs.submit-one-draft.json](fixtures/inputs.submit-one-draft.json) | `inputs.schema.json#/$defs/SubmitDraftsInput` | D5 with `draftIds` |
| [inputs.suggest-request.json](fixtures/inputs.suggest-request.json) | `inputs.schema.json#/$defs/SuggestRequestInput` | Q20, `suggest_request` |
| [inputs.title.json](fixtures/inputs.title.json) | `inputs.schema.json#/$defs/TitleInput` | Q23, `set_request_title` |
| [inputs.type.json](fixtures/inputs.type.json) | `inputs.schema.json#/$defs/TypeInput` | Q24 |
| [inputs.unlink-pull-request.json](fixtures/inputs.unlink-pull-request.json) | `inputs.schema.json#/$defs/UnlinkPullRequestInput` | Q19 |
| [inputs.update-draft.json](fixtures/inputs.update-draft.json) | `inputs.schema.json#/$defs/UpdateDraftInput` | D3 |
| [inputs.update-issue.json](fixtures/inputs.update-issue.json) | `inputs.schema.json#/$defs/UpdateIssueInput` | I7, `update_issue` |
| [inputs.update-project.json](fixtures/inputs.update-project.json) | `inputs.schema.json#/$defs/UpdateProjectInput` | P3 |
| [inputs.viewed-file.json](fixtures/inputs.viewed-file.json) | `inputs.schema.json#/$defs/ViewedFileInput` | V12 |
| [inputs.wont-do.json](fixtures/inputs.wont-do.json) | `inputs.schema.json#/$defs/WontDoInput` | Q11 |
| [link-commits-result.available.json](fixtures/link-commits-result.available.json) | `link-commits-result.schema.json` | Q7, `link_commits` as a short copy |
| [link-commits-result.pending.json](fixtures/link-commits-result.pending.json) | `link-commits-result.schema.json` | Q7, `link_commits` as a short copy |
| [link-pull-request-result.linked.json](fixtures/link-pull-request-result.linked.json) | `link-pull-request-result.schema.json` | Q17, `link_pull_request` as a short copy |
| [lists.candidate-list.json](fixtures/lists.candidate-list.json) | `lists.schema.json#/$defs/CandidateList` | R2 |
| [lists.code-token.json](fixtures/lists.code-token.json) | `lists.schema.json#/$defs/CodeToken` | R11 |
| [lists.commit-list.json](fixtures/lists.commit-list.json) | `lists.schema.json#/$defs/CommitLog` | R9 |
| [lists.declaration-list.json](fixtures/lists.declaration-list.json) | `lists.schema.json#/$defs/DeclarationList` | V14 |
| [lists.draft-list.json](fixtures/lists.draft-list.json) | `lists.schema.json#/$defs/DraftList` | D1 |
| [lists.issue-comment-page.json](fixtures/lists.issue-comment-page.json) | `lists.schema.json#/$defs/IssueCommentPage` | I5, `list_comments` as a short copy |
| [lists.list-comments-result.json](fixtures/lists.list-comments-result.json) | `lists.schema.json#/$defs/ListCommentsResult` | `list_comments` |
| [lists.issue-page.json](fixtures/lists.issue-page.json) | `lists.schema.json#/$defs/IssuePage` | I1 and `list_issues` with `sort=updated` |
| [lists.mercure-authorization.json](fixtures/lists.mercure-authorization.json) | `lists.schema.json#/$defs/MercureAuthorization` | A3 |
| [lists.project-page.json](fixtures/lists.project-page.json) | `lists.schema.json#/$defs/ProjectPage` | P1, `list_projects` |
| [lists.repository-page.json](fixtures/lists.repository-page.json) | `lists.schema.json#/$defs/RepositoryPage` | R1, `list_repositories` |
| [lists.request-page.json](fixtures/lists.request-page.json) | `lists.schema.json#/$defs/RequestPage` | Q1, `list_requests` |
| [lists.request-thread-page.json](fixtures/lists.request-thread-page.json) | `lists.schema.json#/$defs/RequestThreadPage` | Q1 with `thread=true` |
| [lists.review-page.json](fixtures/lists.review-page.json) | `lists.schema.json#/$defs/ReviewPage` | V2, `list_reviews` |
| [lists.search-hit-list.json](fixtures/lists.search-hit-list.json) | `lists.schema.json#/$defs/SearchHitList` | V16 |
| [lists.symbol-list.json](fixtures/lists.symbol-list.json) | `lists.schema.json#/$defs/SymbolList` | V9 |
| [lists.token-list.json](fixtures/lists.token-list.json) | `lists.schema.json#/$defs/TokenList` | T1 |
| [lists.tree-listing.json](fixtures/lists.tree-listing.json) | `lists.schema.json#/$defs/TreeListing` | V6 |
| [lists.viewed-files.json](fixtures/lists.viewed-files.json) | `lists.schema.json#/$defs/ViewedFiles` | V11, V12 |
| [live-update.candidates-changed.json](fixtures/live-update.candidates-changed.json) | `live-update.schema.json` | Repositories topic |
| [live-update.events-batch.json](fixtures/live-update.events-batch.json) | `live-update.schema.json` | Review topic |
| [live-update.events.json](fixtures/live-update.events.json) | `live-update.schema.json` | Review topic |
| [live-update.index.json](fixtures/live-update.index.json) | `live-update.schema.json` | Review topic |
| [live-update.issue.json](fixtures/live-update.issue.json) | `live-update.schema.json` | Project topic |
| [live-update.outdated.json](fixtures/live-update.outdated.json) | `live-update.schema.json` | Review topic |
| [live-update.pull-request.json](fixtures/live-update.pull-request.json) | `live-update.schema.json` | Review topic |
| [live-update.repository-deleted.json](fixtures/live-update.repository-deleted.json) | `live-update.schema.json` | Repositories topic |
| [live-update.repository.json](fixtures/live-update.repository.json) | `live-update.schema.json` | Repositories topic |
| [me.agent.json](fixtures/me.agent.json) | `me.schema.json` | A1 with a scoped token |
| [me.local-user.json](fixtures/me.local-user.json) | `me.schema.json` | A1 with a local sign-in session |
| [me.preferences.json](fixtures/me.preferences.json) | `me.schema.json#/$defs/Preferences` | A4 |
| [repository.github-cloning.json](fixtures/repository.github-cloning.json) | `repository.schema.json` | R3, R4, R5 |
| [repository.github-browser.json](fixtures/repository.github-browser.json) | `repository.schema.json` | R4, R10 of a `browser` repository |
| [repository.github-pass-through.json](fixtures/repository.github-pass-through.json) | `repository.schema.json` | R4, R10 |
| [repository.local-idle.json](fixtures/repository.local-idle.json) | `repository.schema.json` | R3, R4, R5 |
| [request-command-result.claim.json](fixtures/request-command-result.claim.json) | `request-command-result.schema.json` | Q5, `claim_request` as a short copy |
| [request-command-result.proposed.json](fixtures/request-command-result.proposed.json) | `request-command-result.schema.json` | Q14, `propose_solution` as a short copy |
| [request-command-result.question.json](fixtures/request-command-result.question.json) | `request-command-result.schema.json` | Q4, `reply_to_request` as a short copy |
| [request-command-result.ready.json](fixtures/request-command-result.ready.json) | `request-command-result.schema.json` | Q10, `mark_ready_for_review` as a short copy |
| [request-command-result.release.json](fixtures/request-command-result.release.json) | `request-command-result.schema.json` | Q6, `release_request` as a short copy |
| [request-command-result.retitled.json](fixtures/request-command-result.retitled.json) | `request-command-result.schema.json` | Q23, `set_request_title` as a short copy |
| [request-command-result.suggested.json](fixtures/request-command-result.suggested.json) | `request-command-result.schema.json` | Q20, `suggest_request` as a short copy |
| [request-write-result.link-commits.json](fixtures/request-write-result.link-commits.json) | `request-write-result.schema.json#/$defs/LinkCommitsWriteResult` | `link_commits` |
| [request-write-result.link-pull-request.json](fixtures/request-write-result.link-pull-request.json) | `request-write-result.schema.json#/$defs/LinkPullRequestWriteResult` | `link_pull_request` |
| [request-write-result.proposed.json](fixtures/request-write-result.proposed.json) | `request-write-result.schema.json` | `propose_solution` |
| [request.carried.json](fixtures/request.carried.json) | `request.schema.json` | Q3 of a carried request, `get_request` |
| [request.general.json](fixtures/request.general.json) | `request.schema.json` | Q2, Q3, `get_request` |
| [request.in-progress.json](fixtures/request.in-progress.json) | `request.schema.json` | Q3 with `at`, `get_request` |
| [request.opened-range.json](fixtures/request.opened-range.json) | `request.schema.json` | Q2 |
| [request.proposal-pending.json](fixtures/request.proposal-pending.json) | `request.schema.json` | Q3 of a request with a pending proposal, read by the user |
| [request.pull-request.json](fixtures/request.pull-request.json) | `request.schema.json` | Q3 with `at` of a request with a linked pull request, `get_request` |
| [request.suggestion-pending.json](fixtures/request.suggestion-pending.json) | `request.schema.json` | Q3 of a pending suggestion, read by the user |
| [request.with-excerpt.json](fixtures/request.with-excerpt.json) | `request.schema.json` | Q3 with `context`, `get_request` |
| [review.closed.json](fixtures/review.closed.json) | `review.schema.json` | V3, V4 |
| [review.index-status.json](fixtures/review.index-status.json) | `review.schema.json#/$defs/IndexStatus` | V5 |
| [review.open.json](fixtures/review.open.json) | `review.schema.json` | V1, V3, `start_review` |
| [updates-page.cursor.json](fixtures/updates-page.cursor.json) | `updates-page.schema.json` | V10 with a cursor, `get_updates` |
| [updates-page.first-call.json](fixtures/updates-page.first-call.json) | `updates-page.schema.json` | V10 without a cursor, `get_updates` |
