# Papercuts of SM

The comments with the label `papercut` of the project SM, oldest first, exported on 2026-11-27. Since SM-195 they have the label `comment` in their threads.

## SM-8 FrankenPHP 1.14.0 on PHP 8.5 with Mercure 1.x

2026-11-22 05:06 UTC

Papercut: a new worktree has no repository for `make fixtures`. `LOCAL_REPOSITORIES_HOST_DIR` defaults to the empty `./var/local-repositories`, and the dev story connects `APP_DEV_REPOSITORY=holistic-review` from it. The browser check needed a scratch git repository `var/local-repositories/holistic-review` with two commits.

## SM-86 Labels for thread comments

2026-11-22 06:42 UTC

Papercut: the one-test command of the issue brief, `docker compose exec -T php bin/phpunit --filter <Name>`, fails in a new worktree until `npm run build:e2e` has run, and after `make migration` until `make db-test` has run again. `make test` runs the build by itself, the filtered command does not. Cost: one failed run of 240 tests. The brief can name both steps.

## SM-21 make fixtures in a worktree stack

2026-11-22 07:04 UTC

The one-test command of a new worktree fails until `npm run build:e2e` has run, and a test database needs a second `make db-test` after `make migration`. From SM-86. With the missing repository and `APP_LOCAL_SIGN_IN`, a new worktree stack has four set-up gaps.

## SM-102 Structured questions on an issue, as in a review thread

2026-11-23 00:22 UTC

An open question shows twice on the issue screen: in its timeline entry, and in the form directly below the timeline.

## SM-103 An issue key in a text is a link to its issue

2026-11-23 00:36 UTC

`npx playwright test tests/ui/<Spec>.spec.ts`, the command of the issue brief for one UI spec, does not read `UI_PORT` of `.env.make.local`: only `make ui` exports it. The run then uses port 4173. `playwright.config.ts` sets `--strictPort` and `reuseExistingServer: false`, so two worktrees that run one spec at the same time do not share a build: the second run fails to start. Next step: the brief names `UI_PORT=<port> npx playwright test ...`.

## SM-103 An issue key in a text is a link to its issue

2026-11-23 00:36 UTC

The file counts of `docs/developer-guide.md` section 3.2 are stale. It says 12 for `assets/comments/`. `main` at `0c37954c` has 18 `.ts` and `.tsx` files there without the tests. This issue adds 2 and does not change the count.

## SM-104 Dependency graph of a project

2026-11-23 02:50 UTC

`make act` ran three times for this issue and SM-103: one run was killed with exit 137 in `make ui`, and one run failed on the drag selection test (SM-122). Each second run passed.

## SM-122 The drag selection UI test fails sometimes in make act

2026-11-25 02:47 UTC

The MCP tool `comment_on_issue` answers with the four sections of the issue, about 4 KB here, and not with the id of the new comment. To replace my own comment with `replaces`, I had to call `get_issue` and read the whole thread for the id.

## SM-122 The drag selection UI test fails sometimes in make act

2026-11-25 02:47 UTC

`allowedStatuses` of the MCP tool `get_issue` left out `in_review` while `result` was empty, and the answer does not say why. The rule is only in the description of `set_issue_status`. A reason per status that is not allowed would save the lookup.

## SM-111 Typed answers are lost when the question comment is replaced

2026-11-25 03:54 UTC

`comment_on_issue` answers the whole issue with the full `problem` and `plan`, but not the ID of the new comment. A later `replaces` of that comment needs a `get_issue` first to find the ID.

## SM-44 Blame avatars, commit links, and contributors

2026-11-25 03:59 UTC

`comment_on_issue` answers with the whole issue, about 5 KB here, but not with the id of the new comment. To replace that comment later with `replaces`, an agent needs a second call: `list_comments` with the label, or `get_issue` with its whole thread. The skill `slopmower-issues` does not say how to find the id.

## SM-111 Typed answers are lost when the question comment is replaced

2026-11-25 04:06 UTC

`update_issue` and `set_issue_status` also answer the whole issue, with `problem`, `plan`, `result`, and `followUps` in full. One write of `result` echoes about 4 KB of text that the caller just sent. A short answer with `status`, `allowedStatuses`, and `updatedAt` would be enough.

## SM-44 Blame avatars, commit links, and contributors

2026-11-25 04:26 UTC

`list_comments` filters by project and label, not by issue. To find the id of an own comment, an agent reads the newest comments of the whole project and hopes that its comment is among them, or calls `get_issue` with the whole thread. `update_issue` also answers with every section, also the text that the call just sent.

## SM-3 Updates: tell agents and pages what changed

2026-11-25 04:33 UTC

`comment_on_issue` answers the whole issue with `problem` and `plan`: about 9 KB of text for one progress comment of 3 lines. A comment changes no section, so the caller needs only the key, the status, and `updatedAt`.

## SM-44 Blame avatars, commit links, and contributors

2026-11-25 04:35 UTC

Two difficulties came up in the review.
- The issue showed no linked commit (`links: []`), and `result` names `e722a66f`, which no branch contains. The reviewer had to find the commit under review with git. Suggestion: refuse `in_review` without a linked commit, or check that a SHA named in `result` exists.
- chrome-devtools `take_screenshot` with `filePath` refuses the session scratchpad directory ("not within any of the configured workspace roots"). A screenshot can only go inline, and that adds a large image to the context.

## SM-3 Updates: tell agents and pages what changed

2026-11-25 04:41 UTC

`list_issues` takes one `status`, so the issues in work of a project are four calls: `todo`, `in_progress`, `awaiting_user_input`, and `in_review`. `get_issue_updates` without a cursor answers them in one call after this issue.

## SM-130 The shell UI test of the window marker fails sometimes in make act

2026-11-25 05:04 UTC

The papercut of SM-122 on `comment_on_issue` still holds: the answer repeats the problem and the plan of the issue, about 3 KB, and has no id of the new comment. To correct a number in my own finding with `replaces`, I had to call `get_issue` and read the whole thread, about 9 KB.

## SM-3 Updates: tell agents and pages what changed

2026-11-25 05:04 UTC

A reviewer cannot read only the `decision`, `review`, `finding`, and `deviation` comments of one issue. `list_comments` takes one label and no issue, so the reviewer reads the whole thread with `get_issue`, which is about 20 KB here. Also, the `result` names the SHA from before the rebase, and the issue links no commit, so a reviewer cannot get the reviewed commit from the tracker.

## SM-123 Approval per issue: the issue says whether it needs the user

2026-11-25 05:42 UTC

`comment_on_issue` answers the whole issue with `problem` and `plan`. On this issue that is about 6 KB per comment, so five `decision` comments in a row returned the same plan five times. A comment needs only its entry ID and the issue key back.

## SM-127 Agents issue locking

2026-11-25 05:47 UTC

`comment_on_issue` answers with the whole issue, also `problem` and `plan`: about 6 KB for each comment on SM-127. A session that records five decisions reads the plan five times. An answer of the new entry (its `id`, `label`, and `createdAt`) and the `updatedAt` of the issue would be enough.

## SM-127 Agents issue locking

2026-11-25 06:50 UTC

A plan edit takes a claim. `update_issue` of the plan of SM-138 in `todo` gave the session `holistic-review-1e2c` a claim for 2 hours, although it only rewrote the plan for an approval. Another session that starts SM-138 after Jan's approval is refused until the claim ends or the planner moves the issue to a passing status. Here the move to `awaiting_user_input` ended it, but a planner that leaves the issue in `todo` blocks it.

## SM-14 Commits of an issue, by its key in the commit message or the branch name

2026-11-25 06:56 UTC

The schemas of `update_issue`, `set_issue_status`, and `comment_on_issue` that this client loaded have no `session` parameter. The server takes it and needs it (D130). An agent that follows its tool schema leaves it out and is refused.

## SM-14 Commits of an issue, by its key in the commit message or the branch name

2026-11-25 06:56 UTC

Each `comment_on_issue` answer repeats the whole issue with its `problem` and `plan`, about 5 KB here. Five comments in a row cost 25 KB of context for an answer that the agent does not read. The ID of the new entry would be enough, and it is not in the answer, so a later `replaces` needs a `get_issue` first.

## SM-143 The batch review UI test fails under load: the sticky file header covers the draft menu

2026-11-25 06:58 UTC

The write of the plan took a claim for the planning session `holistic-review-1e2c`, until 08:58 UTC, and each later comment renews it. The issue stays in `todo` for Jan's approval, so an implementer in another session is refused until the claim ends or Jan clicks "Release". This is the papercut of SM-127 on plan edits, met again.

## SM-147 Two sessions in one working tree get one session name

2026-11-25 06:58 UTC

`get_issue` of SM-135, read only to see which sections of the skill it changes, answered about 25 KB: the plan, every link, and the whole thread with the answered questions. `get_issue` cannot leave out the thread or the links, so a look at the plan of a related issue costs the whole issue.

## SM-147 Two sessions in one working tree get one session name

2026-11-25 06:58 UTC

The write of the plan took a claim for the planning session `holistic-review-1e2c`, until 08:58 UTC, and each later comment renews it. The issue stays in `todo` for Jan's approval, so an implementer in another session is refused until the claim ends or Jan clicks "Release". This is the papercut of SM-127 on plan edits, met again.

## SM-139 Refusing answers

2026-11-25 06:58 UTC

`comment_on_issue` answers the whole issue with `problem` and `plan`, about 4 kB on this issue, for each comment. `list_comments` has no filter by issue, so the IDs of my own comments need a `get_issue` with the whole thread.

## SM-125 Issue classification

2026-11-25 07:03 UTC

`comment_on_issue` answers the whole issue with the four sections, about 5 KB for this issue. A comment needs only its entry ID and the claim. The `update_issue` schema of the main instance also lists no `session`, and the description of the tool does not name the claim.

## SM-139 Refusing answers

2026-11-25 07:21 UTC

An orchestrator cannot hand its claim to an implementer. `update_issue` with the session of the implementer was refused on `session`, because the orchestrator session `holistic-review-1e2c` holds SM-139 until 08:39Z. The implementer then sent the session of the orchestrator, which the server cannot tell from a real hand-over.

## SM-125 Issue classification

2026-11-25 07:55 UTC

The orchestrator finishes the issue after the implementer, but the implementer's session `sm-125-issue-category-c77d` holds the claim until 09:53Z. The orchestrator sends that session name to write the result. The reverse case was on SM-139. Fix in the process: an implementer that is a subagent sends the session name of the orchestrator, as the skill says for a subagent.

## SM-125 Issue classification

2026-11-25 07:58 UTC

A category change with `update_issue` takes a claim: each write of an agent holds the issue for 2 hours. The classification from the session `holistic-review-1e2c` now holds all 24 bugs until about 09:58 UTC, so another session that starts one of them is refused until then or until Jan clicks "Release". The change writes no entry and keeps `updatedAt`, but it still claims.

## SM-90 Stale test counts in the developer guide

2026-11-25 08:07 UTC

The schema of `update_issue` that the MCP client loaded has no `session` property, and the server refuses the call without it: "Missing required properties: `session`". The call with `session` passes. The client tool list is likely older than the claims of SM-127.

## SM-147 Two sessions in one working tree get one session name

2026-11-25 08:58 UTC

`comment_on_issue` answers with the whole issue: `problem`, `plan`, the claim, and the approval, about 6 KB for a comment of 600 characters. A comment needs only its `id` and the claim back.

## SM-147 Two sessions in one working tree get one session name

2026-11-25 08:58 UTC

The schemas of `set_issue_status`, `update_issue`, and `comment_on_issue` that the client loads in this session list no `session`, but the server requires it. The call passes only because the task said to send `session` anyway. An agent that trusts the loaded schema leaves it out and is refused.

## SM-143 The batch review UI test fails under load: the sticky file header covers the draft menu

2026-11-25 09:02 UTC

`comment_on_issue` and `set_issue_status` answer with the whole issue: problem, plan, and approval, about 5 KB here. A write needs only the key, the status, the claim, and the id of the new entry. The id of the new comment is not in the answer, so a later `replaces` needs a `get_issue` first.

## SM-138 The issue skill does not say where the work is at in_review

2026-11-25 10:05 UTC

`comment_on_issue` returns the whole issue with `problem` and `plan`, about 4 KB here, for each comment. The caller needs only the claim and the entry ID of the new comment.

## SM-135 Improve the issue workflow

2026-11-25 10:05 UTC

The `update_issue` of `followUps` on SM-135, in `in_review` and waiting for the requester, gave the session `holistic-review-1e2c` a claim until 12:05. A section edit on an issue that waits for a user takes a claim of 2 hours, although D134 (the decision on who has the next step) ends a claim when the issue waits for a user. Another session that edits SM-135 is refused until then.

## SM-135 Improve the issue workflow

2026-11-25 10:05 UTC

The tool schemas that this client loaded on 2026-11-25 10:03 are older than the server: `create_issue` has no `category`, no `requester`, and no `assignee`; `update_issue` has no `requester` and no `assignee`; no write tool has `session`. The server takes them. An agent that follows its loaded schema leaves out `category` and `session`.

## SM-177 The approval guidelines do not reach an issue that has the approval user

2026-11-25 11:08 UTC

A change of the approval mode or of `approvalGuidelines` of a project reaches no agent in a running session. `list_projects` at the start of the session gave `user` and no guidelines; Jan changed both later, and `get_issue_updates` had no entry for it. The agent learns of it only by a new `list_projects` call.

## SM-136 make act deletes the trace of the previous run

2026-11-25 11:36 UTC

`comment_on_issue` answers with the whole issue (problem, plan, links) but not with the id of the new comment. To replace that comment later with `replaces`, an agent must call `get_issue` and find its comment in the thread. The id of the new entry in the answer would be enough.

## SM-124 Kanban board

2026-11-25 11:42 UTC

`comment_on_issue` answers the whole issue, with `problem` and `plan` (about 4 KB here), but not the ID of the new comment. A later `replaces` of that comment needs one more `get_issue` with the whole thread. Expected: the answer holds the new entry with its `id`, and no section text.

## SM-4 Agentic retrieval over the issue tracker: search, relations, and the graph database decision

2026-11-25 12:00 UTC

`list_comments` has no `issue` filter. To find the ID of my own decision on SM-4, `list_comments` with `label: decision` returned decisions of SM-156 from another session first. So I called `get_issue` of SM-4, which returned about 20 KB to find one ID.

## SM-156 The commits of an issue miss the commits after the last fetch of a local repository

2026-11-25 12:02 UTC

`comment_on_issue` answers with the whole issue, also `problem` and `plan`: about 6 KB per comment on this issue. A comment needs only its id, its label, and the claim.

## SM-109 Hand an issue back to the agent: request changes, and send answers and hand over

2026-11-25 12:02 UTC

`comment_on_issue` answers the whole issue with `problem` and `plan`: about 9 KB here for a comment of three lines. Two comments in one turn repeat it twice. An answer with the key, the status, `waitingFor`, `claim`, and the ID of the new entry would be enough for a comment.

## SM-126 Issue Ranking

2026-11-25 12:03 UTC

`comment_on_issue` answers with the whole `Issue`, also `problem` and `plan`. For this issue each comment returns about 9 KB that the caller does not read. A comment write could answer with the new entry and the claim.

## SM-126 Issue Ranking

2026-11-25 13:15 UTC

A client connected before the merge cannot use the new filters of `list_issues`: its cached schema lacks `activeWithinHours`, `idleForHours`, and `noActivity`, so Claude Code sends them as strings, and the server refuses them ("Expected `null|integer`, but received `string`"). New string inputs (`session`, `category`) passed this way before; integer and boolean inputs need `/mcp` reconnect. The call without filters works and returns `lastActivityAt` in rank order.
