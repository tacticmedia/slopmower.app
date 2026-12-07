# Slopmower REST API v1: projects and issues

This file continues [rest-api.md](rest-api.md). That file has the conventions, the [endpoint index](rest-api.md#2-endpoint-index), and the common errors, which this file does not repeat. Request bodies are defined in [inputs.schema.json](schemas/inputs.schema.json).

The endpoints are the issue tracker for the web UI and for agents without MCP (D120, D122). The issue endpoints call the same application services as the [issue tools](mcp.md#issue-tools) and return the same JSON, except that `list_comments` and `get_issue_updates` give each issue summary once (D161). The model, the visibility, and the rules of the issue tools hold here too. P2 and P3 have no tool: only a signed-in user creates and changes a project. I9 has no tool: the graph is for the web UI. I10 is the twin of the tool `get_issue_updates`, for the watch loop of the `slopmower-issues` skill (D128). I11 has no tool: only a user releases a claim. I12 has no tool. I13 has no tool: only a user moves an issue (D137).

## 1. Keys, actors, and rules

- **Keys.** A path names a project by its key and an issue by its key, not by a ULID. `{projectKey}` matches `ProjectKey` and `{issueKey}` matches `IssueKey` of [common.schema.json](schemas/common.schema.json). A key that does not match its pattern answers 404 `not_found`, as an unknown route does.
- **Check order.** A key that the caller cannot see answers 404 `not_found` before the 403 of the actor kind or the CSRF check and before the 400 or 422 of the body, as [README.md section 4](README.md#4-errors) orders.
- **Actors.** A session is the actor `user`, and a token is the actor `agent`. The approval rules of the [issue tools](mcp.md#issue-tools) bind an agent only. The content rules bind a user too: `problem`, a `plan` with text, `result`, the `note` of `wont_do`, `waitingFor`, and the requester of an issue with the approval `user`. A user sets every status, also from `done` and `wont_do`, and changes every field in every status.
- **Claims.** The claims of the [issue tools](mcp.md#issue-tools) hold here too (D130). A token sends `session` in the body of I3, I7, and I8, and a body without it answers 422 `invalid_input` on `session`. I6 takes `session` as an option, for its first entries only (D157). The server ignores `session` of a session, because a user is never refused and takes no claim. I11 removes a claim.
- **Refusals.** A refusal of a rule is 422 `invalid_input`, and `details.violations[0]` has the field and the reason. The endpoints never answer `invalid_transition` or `review_closed`.
- **Rank.** The issues of a project have one rank sequence, the lowest first (D137). The list of the user is the rank order with the bugs first, so bugs and changes are ranked apart. A new issue takes the place of its `priority` (I6), and only a user moves an issue (I13). Each place change runs under the row lock of the project, and the ranks from the place on rise by 1, so the order of every other issue stays.
- **Activity.** Activity is a thread entry after the creation: a comment, a status change, a section version, a plan approval, or a field change. `lastActivityAt` of `Issue` and `IssueSummary` is the time of the newest one, and null without one. A creation, a link, a move, and a release are no activity.

## 2. Endpoints

### P1 List projects

- **Request:** `GET /api/v1/projects`
- **Authentication:** S, B
- **Success:** 200 [`ProjectPage`](schemas/lists.schema.json): the projects that the caller sees, each with its `approvalGuidelines`, its `notMaterialApproval` and `unsureApproval`, its `yoloMode`, and the names of its repositories that the caller sees, in name order. Example: [fixtures/lists.project-page.json](fixtures/lists.project-page.json).
- **Errors:** common errors only.

| Query | Type | Default | Notes |
|---|---|---|---|
| `limit` | integer 1-500 | 100 | |
| `cursor` | Cursor | none | |

The list is sorted by `key`. The MCP tool `list_projects` returns the same body.

### P2 Create a project

- **Request:** `POST /api/v1/projects`
- **Authentication:** S
- **Body:** [`CreateProjectInput`](schemas/inputs.schema.json), `{key, name, approvalMode, approvalGuidelines}`. `approvalGuidelines` is optional. Example: [fixtures/inputs.create-project.json](fixtures/inputs.create-project.json).
- **Success:** 201 [`Project`](schemas/project.schema.json) with `repositories` empty, and `Location: /api/v1/projects/{projectKey}`, the path of P3.
- **Errors:** 422 `invalid_input`:
  - on `key`, for a value that is no `ProjectKey`, and for a key that the tenant has already;
  - on `name`, for whitespace only or more than 255 characters;
  - on `approvalMode`, for a value outside `ApprovalMode`;
  - on `approvalGuidelines`, for more than 10,000 characters.

The key never changes, because the issue keys hold it. The server stores the name trimmed. It stores `approvalGuidelines` as sent, and whitespace only as null. The new project has no repository, so a token of one repository does not see it until P3 gives it that repository.

### P3 Change a project

- **Request:** `PATCH /api/v1/projects/{projectKey}`
- **Authentication:** S
- **Body:** [`UpdateProjectInput`](schemas/inputs.schema.json), `{name, approvalMode, approvalGuidelines, notMaterialApproval, unsureApproval, yoloMode, repositoryIds}`. Absent or null keeps a value, and a body without a field changes nothing. Example: [fixtures/inputs.update-project.json](fixtures/inputs.update-project.json).
- **Success:** 200 [`Project`](schemas/project.schema.json).
- **Errors**, in this order:
  - 422 `invalid_input` on `name`, `approvalMode`, `approvalGuidelines`, `notMaterialApproval`, `unsureApproval`, `yoloMode`, or `repositoryIds`, for a malformed value;
  - 404 `not_found`, for an ID of `repositoryIds` that the caller cannot see;
  - 422 `invalid_input` on `repositoryIds`, for a repository of another project. The message names the repository and that project.

`repositoryIds` is the whole list of the repositories of the project, at most 500 IDs: a repository that the list leaves out leaves the project, an empty list removes every repository, and an ID twice counts once. A refused call changes nothing. Of two concurrent calls that add one repository to two projects, the later answers 422 on `repositoryIds`. A token of one repository sees the project only while its repository belongs to it.

A new `approvalMode` holds for each later write. After a change to `user`, an issue in `in_progress`, `in_review`, or `approved` whose plan no user approved needs that approval ([I4](#i4-approve-the-plan)) before an agent writes its sections or sets `in_review` or `done`. In `by_issue`, the `approval` of each issue binds it, as "Approval mode" of the [issue tools](mcp.md#issue-tools) says (D129). A change to `by_issue` stores the former mode on each open issue without an approval, with a `field_changed` entry of the user (D163).

`yoloMode` true lets the agents of the project use the YOLO features, as "YOLO mode" of the [issue tools](mcp.md#yolo-mode) says (D148). A new project has it false. No tool changes it.

Whitespace only in `approvalGuidelines` removes the guidelines. They stay when the mode changes.

`notMaterialApproval` and `unsureApproval` are `user`, `agent_review`, or `self`: the approval that a `by_issue` project gives a new issue of an agent, by the `material` that the agent states, as "Approval mode" of the [issue tools](mcp.md#issue-tools) says (D158). A new project has `agent_review` for both. They stay when the mode changes.

### I1 List issues

- **Request:** `GET /api/v1/projects/{projectKey}/issues`
- **Authentication:** S, B
- **Success:** 200 [`IssuePage`](schemas/lists.schema.json): the summaries of the issues of the project. `commitsBeforeApproval` of a summary is true or null, as "First commit" of the [issue tools](mcp.md#issue-tools) says (D167). `blockedBy` of a summary lists the keys of the open issues that block the issue with a `blocked_by` link, in key order, or is null for none (D172). Each summary of a response has it, from one query per response. Example: [fixtures/lists.issue-page.json](fixtures/lists.issue-page.json), with `sort=updated`.
- **Errors:** 422 `invalid_input`:
  - on `idleForHours` or `noActivity`, for a second activity filter in one call: at most one of `activeWithinHours`, `idleForHours`, and `noActivity=true`;
  - for a cursor sent with another `sort`, `status`, `category`, `waitingForKind`, or activity filter than that of the page that returned it.

| Query | Type | Default | Notes |
|---|---|---|---|
| `sort` | `rank` or `updated` | `rank` | `rank`: the bugs first, then by rank. Without `status`, only the open issues. `updated`: `updatedAt` descending, then `id` descending. |
| `status` | IssueStatus | all, open for `rank` | One value |
| `category` | IssueCategory | all | One value |
| `waitingForKind` | IssuePartyKind | all | The issues whose `waitingFor` names a party of this kind (D134) |
| `activeWithinHours` | integer 1-8760 | none | The issues with activity at or after the cutoff |
| `idleForHours` | integer 1-8760 | none | The issues without activity since the cutoff. An issue without activity counts from its creation, so a newer one is left out. |
| `noActivity` | boolean | false | true: the issues without activity |
| `limit` | integer 1-200 | 50 | |
| `cursor` | Cursor | none | |

An issue is open while its status is not `done` and not `wont_do`. The cutoff of an activity filter is the time of the first page minus the hours. The cursor holds that time, so the pages of one listing use one cutoff. The MCP tool `list_issues` returns the same body.

### I2 Get an issue

- **Request:** `GET /api/v1/issues/{issueKey}`
- **Authentication:** S, B
- **Success:** 200. Without `fields`: [`IssueDetail`](schemas/issue.schema.json), the issue, its links, and its thread, each oldest first, for the issue page. With `fields`: [`IssueSelection`](schemas/issue.schema.json), the state of the issue and the parts that `fields` names, as ["Results"](mcp.md#issue-tools) and [`get_issue`](mcp.md#421-get_issue) say (D156). Example: [fixtures/issue.selection.json](fixtures/issue.selection.json). A link shows the other issue and its `kind` for the issue that is read: `relates`, `blocked_by` when this issue waits for the other issue, or `blocks` when the other issue waits for this issue (D126). `allowedStatuses` holds the statuses that the rules allow the caller to set. Example: [fixtures/issue.detail.json](fixtures/issue.detail.json), with `history=true`.
- **Errors:** 422 `invalid_input` on `fields`, `label`, or `kind` for an unknown value, on `since` for a value that is no ULID, and on `notesSections` for a heading that the notes do not have.

| Query | Type | Default | Notes |
|---|---|---|---|
| `fields` | list of `problem`, `acceptanceCriteria`, `plan`, `result`, `followUps`, `notes`, `notesOutline`, `planApproval`, `links`, `thread` | none | Not sent: the whole issue. Sent, also empty: the state and the named parts. |
| `notesSections[]` | string, repeated | none | Only with `fields`. Heading texts of `notes`: `notes` is then only the parts under these headings. One value per parameter, because a heading can hold a comma. |
| `label` | list of CommentLabel | all | Of the thread: only the comments with one of these labels. |
| `kind` | list of IssueEntryKind | all | Of the thread: only the entries of one of these kinds. |
| `since` | Ulid | none | Of the thread: only the entries after this entry. |
| `limit` | integer 1-200 | all | Of the thread: only this number of the newest entries. |
| `bodies` | boolean | true | false: each entry has `body`, `note`, and `reviewNote` null, `questions` empty, and `chars`, the size of those texts and of each question with its detail and its answer, in characters. |
| `history` | boolean | false | false: the current content. The thread has no replaced entry, and only the entries with text: a `comment`, a `status_changed` entry with a `note`, and a `plan_approved` entry with a `reviewNote`, because the issue has the result of the others. true: every entry, and a `section_changed` entry has the text of its version in `body`. |

An entry is replaced when its `replacedBy` is not null, as the [issue tools](mcp.md#issue-tools) define. The MCP tool `get_issue` returns the body of I2 with `fields`: its `fields` is `[]` by default.

### I3 Comment on an issue

- **Request:** `POST /api/v1/issues/{issueKey}/comments`
- **Authentication:** S, B
- **Body:** [`IssueCommentInput`](schemas/inputs.schema.json), `{body, label, replaces, reason, questions, dismiss, waitingFor, planRevision, session}`. `label` is a `CommentLabel` of [common.schema.json](schemas/common.schema.json), by default `comment`. `replaces` is the ID of a comment of this issue that no longer holds. `questions` is 0 to 10 items of `{question, detail, answer}`, and `body` can be empty with them. `dismiss` is a boolean, by default false, and `body` can be empty with it. `waitingFor` is `requester`, `assignee`, or null, by default null. `planRevision` is a ULID or null, by default null. Example: [fixtures/inputs.issue-comment.json](fixtures/inputs.issue-comment.json).
- **Success:** 201 [`IssueWriteResult`](schemas/issue.schema.json), the state of the issue with the ID of the new comment in `entryId` (D156). The comment is a `comment` entry of the thread with the label and with the caller as its actor. Without `waitingFor`, it is allowed in any status. With `replaces`, the named comment is replaced: it stays stored, and I2 without `history` and I5 leave it out.
- **Questions:** "Questions" of the [issue tools](mcp.md#issue-tools) has the rules (D124). A token asks: no item has an `answer`, and the comment gets the label `question`. A session answers: `replaces` names an open question comment, `questions` repeats its questions in order, each with an `answer`, and the comment gets the label `answer` and the `detail` of each question. The server sets both labels, whatever `label` says, and changes no status: only `waitingFor` hands the issue over. Example of an answer: `{"body":"","replaces":"01K7F3G0H1J2K3M4N5P6Q7R8S9","questions":[{"question":"Remove `InvoiceTotals::round()` in 3.0?","answer":"Yes"}]}`.
- **Dismissal:** a session that does not answer an open question comment sends `dismiss: true` and `replaces`, which names that comment (D124). The comment gets the label `dismissal`, whatever `label` says, and the questions of that comment without answers, and it replaces the question comment. An empty or whitespace `body` becomes "Dismissed.". It changes no status: only `waitingFor` hands the issue over. Example: [fixtures/inputs.issue-comment-dismiss.json](fixtures/inputs.issue-comment-dismiss.json).
- **Hand-over:** a caller that sends `waitingFor` hands the issue over with the comment, in one write (D136). After the comment, the issue waits for that role in the status that it has, as a hand-over of I8: a `status_changed` entry with `from` equal to `to` and the caller as its actor follows the comment. The `waitingFor` that the issue has writes no entry. A token takes the claim of its session, as I8 does. The claim ends when the issue then waits for a user, also without a change of `waitingFor` (D130). The rules of the issue tools check the state after the write, and a refusal stores no comment.
- **Request for changes of a plan:** a session that sends `planRevision` with the label `review` asks for changes of that plan revision (D136). `planRevision` is the newest plan revision of the issue. The comment entry stores it in `planRevision`, and a new plan version does not replace the comment. Example, with a hand-over: [fixtures/inputs.issue-comment-review.json](fixtures/inputs.issue-comment-review.json).
- **Errors**, in this order:
  - 422 `invalid_input`:
    - on `session`, for a token without it, and for a token with `waitingFor` while another session holds the issue;
    - on `dismiss`, for a token, and with `questions`;
    - on `planRevision`, for a token;
    - on `body`, "Must contain a non-whitespace character.", for a comment without questions and without `dismiss`;
    - on `body`, for a body of a token of more than 4,000 characters (D169);
    - on `label`, for a value outside `CommentLabel`, and for `question`, `answer`, or `dismissal` on a comment without questions and without `dismiss`;
    - on `replaces`, for a value that is no ULID, and for answers or `dismiss` without it;
    - on `planRevision`, for a value that is no ULID;
    - on `questions`, for more than 10 items, and on `questions.<index>.question`, `.detail`, or `.answer`, for an item that breaks a rule of D107: a question that is not one line of 1 to 200 characters, a `detail` of more than 4,000 characters, an `answer` from a token, and an item without an `answer` from a session;
  - 404 `not_found`, for a `replaces` that names no entry that the caller can see;
  - 422 `invalid_input` on `replaces`, for an entry that is no comment of this issue, for a comment that is replaced already, for a comment of a user when the caller is a token, and, with answers or `dismiss`, for a comment that is no open question comment;
  - 422 `invalid_input` on `questions`, for answers that do not repeat the questions of that comment in order;
  - 422 `invalid_input` on `reason` (D171), for a reason without `replaces`, for a reason that is not one line of 1 to 200 characters after trimming, and without a reason for a `replaces` that names a `decision`, a `deviation`, or a `finding`, or that names a question comment when the caller is a token. The answers and the dismissal of a session need no reason;
  - 422 `invalid_input` on `planRevision`, for a comment whose label is not `review`, and for a revision that is not the newest plan revision of the issue;
  - 422 `invalid_input` with `waitingFor`, on the field of a broken rule of the [issue tools](mcp.md#issue-tools): `waitingFor` for an issue in `backlog`, and from a session also in `done` or `wont_do`; from a token, `issue` for an issue in `done` or `wont_do`.

A token call gives the same result as the MCP tool `comment_on_issue`.

### I4 Approve the plan

- **Request:** `POST /api/v1/issues/{issueKey}/plan-approval`
- **Authentication:** S
- **Body:** [`ApprovePlanInput`](schemas/inputs.schema.json), `{planRevision}`: `Issue.planRevision` of the plan that the user read. Example: [fixtures/inputs.approve-plan.json](fixtures/inputs.approve-plan.json).
- **Success:** 200 [`IssueWriteResult`](schemas/issue.schema.json). The approval is a `plan_approved` entry with the user as its actor, `reviewer` and `reviewNote` null, and `planRevision`. It becomes `planApproval`, also after an approval of an agent. The entry of the earlier approval stays in the thread.
- **Errors:** 422 `invalid_input`:
  - on `plan`, when the issue has no plan;
  - on `planRevision`, when it is not the newest revision of the plan. The client reads the issue again and approves its `planRevision`.

The approval of a user is valid in every approval mode. An approval of an issue in `draft`, `todo`, or `in_progress` that waits for its requester hands it to the assignee and writes a `status_changed` entry (D134). An issue in `draft` with a `problem` moves to `todo` with it. Another issue keeps its status, and an issue in `draft` without a `problem` stays in `draft`, because `todo` needs one. In `in_review` and `approved`, the approval writes no `status_changed` entry, and the issue keeps its `waitingFor`. An issue in `done` or `wont_do` has no own error.

An agent does not call I4. Its approval is the MCP tool `approve_plan`, which records the review of another agent, or in `self` the approval of the agent of its own plan (D158).

### I5 List the comments of a project

- **Request:** `GET /api/v1/projects/{projectKey}/comments`
- **Authentication:** S, B
- **Success:** 200 [`IssueCommentPage`](schemas/lists.schema.json): the `comment` entries of every issue of the project, each with the summary of its issue, its label, its actor, its session, its body, and its questions. Entries of another kind and replaced comments are left out. With the label `question`, the list has the question comments that wait for an answer, because the answers and a dismissal replace their question comment. Example: [fixtures/lists.issue-comment-page.json](fixtures/lists.issue-comment-page.json).
- **Errors:** 404 `not_found` for the project or the issue. 422 `invalid_input` on `issue` for a value that is not an issue key or is an issue of another project, on `label` for an unknown value, on `since` for a value that is no ULID, and for a cursor sent with another `issue`, `label`, `since`, or `bodies` than that of the page that returned it. The order of the labels does not change the cursor.

| Query | Type | Default | Notes |
|---|---|---|---|
| `issue` | IssueKey | all | Only the comments of this issue of the project. |
| `label` | list of CommentLabel | all | Only the comments with one of these labels. A comment stored without a label counts as `comment`. |
| `since` | Ulid | none | Only the comments after this entry. |
| `bodies` | boolean | true | false: each comment has `body` null, `questions` empty, and `chars`, the size of its body and of each question with its detail and its answer, in characters. |
| `limit` | integer 1-200 | 50 | |
| `cursor` | Cursor | none | |

The list is sorted by the entry `id` descending, which is newest first. The MCP tool `list_comments` returns the same comments with the key of the issue on each, and the summary of each issue once in `issues` (D161).

### I6 Create an issue

- **Request:** `POST /api/v1/projects/{projectKey}/issues`
- **Authentication:** S, B
- **Body:** [`CreateIssueInput`](schemas/inputs.schema.json), `{title, category, problem, acceptanceCriteria, status, approval, requester, assignee, priority, session, material, materialReason}`. `category` is `bug` or `change`, with no default (D133). `status` is `draft`, `backlog`, or `todo`, by default `draft`. `approval` is `user`, `agent_review`, or `self`, only in a project with the approval mode `by_issue`. Without it the issue of a user stores `user` (D163). A token sends `material`, which is `yes`, `no`, or `unsure`, with `materialReason` of 1 to 1,000 characters, and the project sets the approval, as "Approval mode" of the [issue tools](mcp.md#issue-tools) says (D158). The server ignores both for a user. `requester` and `assignee` are `user` or `agent`, by default `user` and `agent`; `user` is the user of the caller (D134). `priority` is an `IssuePriority` of [common.schema.json](schemas/common.schema.json), by default `none`. `session` is the optional session of a token, 1 to 64 characters: the first entries of the issue store it (D157), and the call takes no claim. The server ignores it for a user. Example: [fixtures/inputs.create-issue.json](fixtures/inputs.create-issue.json).
- **Success:** 201 [`IssueWriteResult`](schemas/issue.schema.json) with `Location: /api/v1/issues/{issueKey}`. The issue has the next number of the project, and `waitingFor` is the default of its status. A `problem` and an `acceptanceCriteria` each write a `section_changed` entry, which is no activity. The server stores the title trimmed.
- **Priority:** `priority` places the issue among the n open issues of its category, in rank order (D137). `top`: first. `urgent`, `high`, `normal`, and `low`: directly after the first ceil(n x p) issues, with p 10, 25, 50, and 75 percent, so it is the last issue of that share. `none`: last. The server stores no priority.
- **Errors:** 422 `invalid_input`:
  - on `title`, for whitespace only, more than 200 characters, or a line break;
  - on `category`, for a body without it, and for a value outside `IssueCategory`;
  - on `priority`, for a value outside `IssuePriority`;
  - on `status`, for a status other than `draft`, `backlog`, and `todo`;
  - on `approval`, for `by_issue`, for a project of another approval mode, and for a token in a `by_issue` project with a value other than `user` (D158);
  - on `material`, for a token in a `by_issue` project without `material` and without `approval` `user`, and on `materialReason`, without a reason;
  - on `requester`, for `agent` when the approval of the issue is `user`;
  - on `problem`, for `backlog` or `todo` without a problem, and for a problem of a token of more than 1,500 characters (D144);
  - on `acceptanceCriteria`, for a text of a token of more than 1,500 characters (D147).

A token call gives the same result as the MCP tool `create_issue`.

### I7 Change an issue

- **Request:** `PATCH /api/v1/issues/{issueKey}`
- **Authentication:** S, B
- **Body:** [`UpdateIssueInput`](schemas/inputs.schema.json), `{title, category, problem, acceptanceCriteria, plan, result, followUps, notes, notesSection, approval, requester, assignee, session}`. Absent or null keeps a field, and `session` and `notesSection` are no fields to change. With `notesSection`, `notes` is the new text of the part under that heading, as `update_issue` says (D162). A text has at least 1 character, so no section is cleared. A session sets any `approval`, and a token changes it only to `user`. Example: [fixtures/inputs.update-issue.json](fixtures/inputs.update-issue.json).
- **Success:** 200 [`IssueWriteResult`](schemas/issue.schema.json). Each section with new text writes a `section_changed` entry with that text, which replaces the entry of the version before it, and a `plan` with new text clears `planApproval`. A change of `title`, `category`, `approval`, `requester`, or `assignee` writes one `field_changed` entry with the value before and after (D149), and a change of `category` does not set `updatedAt`. A value that equals the stored one changes nothing and writes no entry.
- **Errors:** 422 `invalid_input`:
  - on `session`, for a token without it, and for an issue that another session holds;
  - for a body without a field;
  - on `title`, for whitespace only, more than 200 characters, or a line break;
  - on `category`, for a value outside `IssueCategory`;
  - on `approval`, for `by_issue`, for a project of another approval mode, and for a change of a token to another value than `user`;
  - on `requester`, for `agent` when the approval of the issue is `user`;
  - on `problem`, `acceptanceCriteria`, `plan`, or `result`, for a new text of a token of more than 1,500 characters (D144, D147), on `followUps` of more than 4,000, and on `notes` of more than 15,000 after the join (D169);
  - on `notesSection`, without `notes`, and for a heading that `notes` has more than once;
  - on `notes`, for a text that is not exactly the part under `notesSection` after the join, and for `notes` of more than 65,536 characters after the join;
  - on the field of a broken rule of the [issue tools](mcp.md#issue-tools), for example on `plan` for a plan of whitespace only in `in_progress`.

The call has no precondition: the last write wins. A token call gives the same result as the MCP tool `update_issue`.

### I8 Set the status

- **Request:** `POST /api/v1/issues/{issueKey}/status`
- **Authentication:** S, B
- **Body:** [`IssueStatusInput`](schemas/inputs.schema.json), `{status, waitingFor, note, reviewer, session, firstCommitAuthoredAt, openQuestionsForUser}`. A token states `firstCommitAuthoredAt` at a move to `in_review` or `done`, and `openQuestionsForUser` at a move to `done`, as "First commit" and "Statements at a move" of the [issue tools](mcp.md#issue-tools) say (D167, D168). `waitingFor` is `requester` or `assignee`, by default that of the status, as "Who has the next step" of the [issue tools](mcp.md#issue-tools) says. The status that the issue has with the other `waitingFor` is a hand-over (D134). Example: [fixtures/inputs.issue-status.json](fixtures/inputs.issue-status.json).
- **Success:** 200 [`IssueWriteResult`](schemas/issue.schema.json). The move writes a `status_changed` entry with `from`, `to`, `waitingFor`, `note`, and `reviewer`, and a hand-over one with `from` equal to `to`. Any status can follow any other status when the rules hold. A move to `wont_do` also dismisses each open question comment of the issue: one `comment` entry with the label `dismissal` each, with the caller as its actor and the body "Dismissed: the issue is won't do." (D124).
- **Errors:** 422 `invalid_input` on `session`, for a token without it and for an issue that another session holds, on `firstCommitAuthoredAt`, for a token without it at a move to `in_review` or `done` and for a time of another form, on `openQuestionsForUser`, for a token without it at a move to `done` and for a number above 0, on `status`, for `done` of a token while a question comment of the issue is open, and on the field of a broken rule of the [issue tools](mcp.md#issue-tools): `problem`, `plan`, `result`, `note`, `reviewer`, `status`, `waitingFor`, `requester`, or `issue`. The message says what is missing.

A user needs no approval of the plan, no reviewer, no `firstCommitAuthoredAt`, and no `openQuestionsForUser`, and sets `done` with an open question comment. The status and the `waitingFor` that the issue has answer 200 for a user and write no entry, when the content rules hold: `wont_do` still needs its `note`. A token call gives the same result as the MCP tool `set_issue_status`.

### I9 Get the dependency graph of a project

- **Request:** `GET /api/v1/projects/{projectKey}/graph`
- **Authentication:** S, B
- **Success:** 200 [`IssueGraph`](schemas/issue.schema.json), `{issues, links, otherOpenIssues}` (D126). Example: [fixtures/issue.graph.json](fixtures/issue.graph.json).
- **Errors:** common errors only.

An issue is open while its status is not `done` and not `wont_do`. A dependency is a `blocked_by` link of two open issues: the tool `link_issues` with `kind: blocked_by` sets it.

- `issues` has the summaries of:
  - each open issue of the project that waits for an open issue, or that an open issue waits for;
  - each open issue of the project that waits for a user and is not in `draft`, also without a link;
  - each open issue of another project at the other end of a dependency of an issue of the project.
- `links` has each dependency with at least one issue of the project as `{issue, blockedBy}`, two issue keys: `issue` waits for `blockedBy`. Both keys are in `issues`.
- `otherOpenIssues` is the count of the open issues of the project that are not in `issues`.

`issues` is sorted by project key, then by number. `links` is sorted in that order by `issue`, then by `blockedBy`. The body has no page: it holds every such issue. A link with an issue that the caller cannot see is left out, so a token of one repository gets no issue of another project. A cycle is no error, and each of its links is in `links`. No MCP tool returns the graph: an agent reads `kind` of the links of `get_issue`.

### I10 Get the updates of a project

- **Request:** `GET /api/v1/projects/{projectKey}/updates`
- **Authentication:** S, B
- **Success:** 200 [`IssueUpdatesPage`](schemas/issue.schema.json), `{cursor, hasMore, issues, entries}` (D128). Examples: [fixtures/issue.updates-first-call.json](fixtures/issue.updates-first-call.json) without a cursor, [fixtures/issue.updates-cursor.json](fixtures/issue.updates-cursor.json) with one.
- **Errors:** 422 `invalid_input` on `cursor` for a cursor ahead of the server, and on `cursor`, `limit`, or `session` for a value outside its range.

| Query | Type | Default | Notes |
|---|---|---|---|
| `cursor` | integer, at least 0 | none | `cursor` of the previous answer |
| `limit` | integer 1-200 | 50 | Issues without a cursor, entries with one |
| `session` | string 1-64 | none | The session of the calling agent (D130) |

Each write that appends an entry to the thread of an issue gives the entry the next number of a sequence of its project, under the row lock of the project. `cursor` is such a number.

- **Without a cursor:** `issues` holds the summaries of the issues of the project in `todo`, `in_progress`, `in_review`, and `approved`, newest `updatedAt` first, then by ID, at most `limit`. `entries` is empty, `hasMore` is false, and `cursor` is the newest number of the project, 0 for a project without a numbered entry.
- **With a cursor:** `entries` holds the entries after `cursor`, oldest first, each as `{issue, entry}`: the summary of its issue and the entry. `issues` is empty. The read takes the newest number of the project first, then the entries up to it, so it misses no entry that commits later. It reads at most `limit` entries. With more, `hasMore` is true and `cursor` is the number of the last entry that it read; else `cursor` is the newest number. A page can hold fewer than `limit` entries, also none, while `hasMore` is true, because it leaves out entries.
- **Left out:** the entries of the caller, and each entry that is replaced at the time of the read. `replacedBy` of an entry is null, and a `section_changed` entry has `body` null, because the issue has the text. An entry from before the sequence has no number and comes before every cursor.
- **No text:** each entry has `body`, `note`, and `reviewNote` null, `questions` empty, and `chars`, the size of the texts that it leaves out in characters, as `bodies=false` of I2 gives them. I2 with `fields=thread` has the text.
- **The caller** is the actor of the call: a session is its user, and a token is the agent of its name and its user. Two tokens of one user with the same name are one caller. With `session`, the entries of the caller are only those with this session or without one, so an agent sees the entries of its other sessions. Without `session`, an agent does not see the entries of another session with its token name, for example the review comment that it recorded. An entry of a user, of a `create_issue` without `session`, or from before the column has no session.
- **No entry:** a link, a new issue without a `problem`, and the release of a claim (I11) write no entry, so no update tells of them. A change of the title, `category`, `approval`, `requester`, or `assignee` is a `field_changed` entry (D149).

The answers of a user are one `comment` entry with the label `answer`, which replaces the question comment (D124). The entry has no answer: I2 with `fields=thread` and `label=answer` has each question with its `answer`. A dismissal is a `comment` entry with the label `dismissal`, which replaces the question comment. A plan approval of a user is a `plan_approved` entry, followed by a `status_changed` entry when it hands the issue to the assignee. The MCP tool `get_issue_updates` returns the same entries with the key of the issue on each, and the summary of each issue once in `issues` (D161).

### I11 Release the claim

- **Request:** `POST /api/v1/issues/{issueKey}/release`
- **Authentication:** S
- **Body:** none.
- **Success:** 200 [`IssueWriteResult`](schemas/issue.schema.json) with `claim` null. The release writes no thread entry, does not set `updatedAt`, and publishes the `issue` live update. An issue without a claim answers the same, so a second click changes nothing.
- **Errors:** common errors only.

The user frees an issue that an agent session holds, for example after the session ended. An agent gives up an issue in work with `todo` and a note (D130). In YOLO mode, the tool `yolo_release_claim` releases a claim too (D148).

### I12 List the commits of an issue

- **Request:** `GET /api/v1/issues/{issueKey}/commits`
- **Authentication:** S, B
- **Success:** 200 [`IssueCommits`](schemas/issue.schema.json), `{items, unavailable}` (D132). Example: [fixtures/issue.commits.json](fixtures/issue.commits.json).
- **Errors:** common errors only.

The server reads the server clone of each repository of the project that the caller sees, as it is. For a local repository in the sync state `idle` it also requests an asynchronous fetch, as [R5](rest-api.md#r5-fetch-a-repository) does, at most once in 10 s per repository (D138). The limit counts each request, also a request whose fetch fails. The `repository` live update at the end of the fetch makes the issue page read again. A GitHub repository is not fetched. The request never changes the answer. The server stores nothing, so after a rebase and a fetch the next read has the new commits and not the old ones.

- **Key in the message:** each commit of a branch with the issue key in its message between word boundaries, as D125 finds a key. The match is case-sensitive, and `BILL-12` does not match `BILL-123`. Tags and the pin refs of the server do not count.
- **Key in the branch name:** each commit of a branch whose name has the issue key between word boundaries in any letter case, for example `bill-12-round-totals`.
- **Copies:** a commit of a branch other than the default branch is left out when the default branch has it, or has a commit with the same patch after the fork point of the branch, as `git log --cherry-pick` compares them. So the old copy of a rebased or cherry-picked commit is not listed. Known limit: the commits of a branch that was squash-merged from several commits stay listed until the branch is deleted, because the patch of the squashed commit differs from each of theirs.
- `onDefaultBranch` is true when the default branch has the commit, and `branch` is null then. Else `branch` names a branch that has the commit, a branch with the key in its name first.
- At most 100 commits per repository, the newest `committedAt` first. `items` is sorted by `committedAt` descending.
- `beforeApproval` is true when `authoredAt` is before the plan approval in force, or the issue has no plan approval, in every approval (D167). A new plan text clears the approval, so each commit before the next approval has the mark. The author of a commit can set its author time.
- `subject` and `authorName` are as in [R9](rest-api.md#r9-list-the-latest-commits). `htmlUrl` is `https://github.com/{owner}/{name}/commit/{sha}` for a GitHub repository and null for a local one, as in V17 (D127).
- `unavailable` names each repository of the project whose clone the server cannot read, in name order, with its `reason`: `no_server_copy` for the code access `pass_through` and `browser`, `read_failed` when git fails on the clone, else the reason of `repository_unavailable` of R9: `cloning`, `clone_failed`, or `removed`.

### I13 Move an issue

- **Request:** `POST /api/v1/issues/{issueKey}/rank`
- **Authentication:** S
- **Body:** [`RankIssueInput`](schemas/inputs.schema.json), `{before, after}`: exactly one, the key of another issue of the same project and category. Example: [fixtures/inputs.rank-issue.json](fixtures/inputs.rank-issue.json).
- **Success:** 200 [`IssueWriteResult`](schemas/issue.schema.json). With `before`, the issue takes the place of that issue. With `after`, it takes the place directly after that issue. Under the row lock of the project, the ranks from that place on rise by 1, so the order of every other issue stays (D137). The move writes no entry, sets neither `updatedAt` nor `lastActivityAt`, and publishes the `issue` live update.
- **Errors**, in this order:
  - 422 `invalid_input` on `before`, for a body with both keys or with none, and on `before` or `after`, for a value that is no `IssueKey`;
  - 404 `not_found`, for a key of the body that the caller cannot see;
  - 422 `invalid_input` on the key of the body, for the issue itself, an issue of another project, and an issue of another category.

The place is relative, so a move in a filtered list keeps the order of the issues that the filter hides. No tool moves an issue: an agent gives the place of a new issue with `priority` of I6 and `create_issue`.
