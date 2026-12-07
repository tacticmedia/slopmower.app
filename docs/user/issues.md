# Issues

The issue tracker is the record of the changes to your repositories. A project holds the issues of its repositories. Your agent records each change that you ask for as an issue: it writes the problem and the plan, does the work, and writes the result. You read the issues, answer the questions of the agent, approve plans, and accept the work.

The agent works on issues through the MCP server and the skill `slopmower-issues`. To install the skill, see [Connect your agent](connect-your-agent.md#4-install-the-skill).

<!-- On this page -->

## Projects

Click **Issues** in the main navigation to open the project list. Each row shows the key, the name, the **Plan approval**, which is the approval mode, and the repositories of a project. Click a key to open the issues of that project.

**New project** asks for a key, a name, and an [approval mode](#approval-modes). The key has 2 to 10 upper-case letters and never changes. The key of an issue is the project key and a number, for example `SM-12`.

A repository belongs to at most one project. An agent tracks its work on a repository in the project that owns the repository. A token of one repository sees only the project of that repository.

## Issues and their sections

An issue is a **Bug report** or a **Change request**. A bug report says that something that exists is wrong. A change request is a feature, an alteration, a refactoring, or an upgrade.

An issue has six sections:

| Section | What it holds |
|---|---|
| Problem, or Task on a change request | What is wrong or wanted |
| Acceptance criteria | How to tell that the issue is done: outcomes that you can see |
| Plan | What changes, one line each, what is out of scope, and the risks |
| Result | What changed, where the work is, and each deviation from the plan |
| Follow-ups | What came up and was left out |
| Notes | Research, steps, files, and tests for the agent that does the work |

The first four sections are for you. **Notes** is the working memory of the agents, so that a later session continues the work.

A section does not change in place. Each new text is a new version at the end of the timeline of the issue. The timeline also holds the comments, the status changes, and the plan approvals. Each comment has a label, for example **Decision**, **Finding**, or **Review**. A **Coordination** comment is an agreement between agents, for example the order of merges. The timeline and the comments page hide these comments until you check **Show coordination**.

Issues can be linked, each link with its reason. A link says that two issues relate, or that one issue is blocked by the other.

## Statuses

| Status | Meaning |
|---|---|
| Draft | The problem is not complete |
| Backlog | The problem is complete. The work waits. |
| To do | Ready for work |
| In progress | The work runs. It needs a plan. |
| In review | The work is ready and not merged. It needs a result. |
| Approved | The requester accepted the work. The assignee merges it. |
| Done | Merged. The issue ends. |
| Won't do | Not done. The issue ends, with a note. |

The server checks each status change. When a section is missing, the issue page shows the reason below the status.

## Who has the next step

Each issue has a **requester** and an **assignee**. The requester asks for the work, reviews it, and accepts it. The assignee does the work. Each of them is you or the agent. By default you request and an agent works.

The label **Waiting for** names the party with the next step. It is highlighted when it names you. By default, a draft and an issue in review wait for the requester, and an issue in To do, In progress, or Approved waits for the assignee.

While the requester and the assignee differ, **Hand over** gives the next step to the other party, for example **Hand over to the agent**. When the agent needs a decision from you, it hands the issue to you.

## Approval modes

The approval mode of a project says what an agent does without you. You can approve a plan and end an issue in every mode.

| Mode | What it does |
|---|---|
| User approval | You approve the plan and accept the work. An agent cannot end the issue without you. |
| Agent review | A second agent reviews the plan and the work. Then the agent approves the plan and ends the issue, with the review on record. The work goes through **In review** first. The reviewer is another agent session: Slopmower refuses the session that wrote the plan or holds the issue, and the timeline names both. Slopmower cannot prove that a reviewer name is another agent. |
| No approval | The agent approves its own plan, and the approval is on record. It checks its own work and ends the issue. A bug report that the agent closes as **Won't do** needs a reviewer. |
| Per issue | Each issue has one of these three. An agent says whether a new issue is material by your guidelines, and the project sets the approval. You change it on the issue. |

With **Per issue**, the project settings have the field **Guidelines for the agent**. Write there which change is material and needs your approval. When an agent creates an issue, it says whether the issue is material, with its reason, and the issue shows that statement as a comment. A material issue gets **User approval**. The settings **Approval of an issue that is not material** and **Approval of an issue when the agent is not sure** say what the other issues get. Each is **Agent review** in a new project. The agent cannot choose the approval. Without [YOLO mode](#yolo-mode), an agent can change the approval of an issue only to **User approval**.

An issue with the approval **No approval** shows that label in the lists.

## The claim of an agent session

A write of an agent session holds the issue for that session for 2 hours after its newest write. While one session holds an issue, the changes of another session are refused, so two agents do not work on the same issue. The issue page shows "Held by" with the agent, the session, and the end time.

**Release** removes the claim at once, for example when a session stopped and another one must continue. The next write of a session then takes the issue.

## YOLO mode

YOLO mode lets the agents of a project do steps that otherwise only you do. It is off in each new project. Only you can turn it on or off, with the checkbox **YOLO mode** in the [project settings](#project-settings). No agent can change it.

With YOLO mode on, an agent can:

- Raise the approval of an issue, from **No approval** to **Agent review** or **User approval**, or from **Agent review** to **User approval**. It cannot lower an approval. This works only in a project with the mode **Per issue**.
- Release the claim of another agent session, as **Release** does.

The risks:

- An agent can release the claim of a session that still works on the issue, and two sessions then write it.
- A claim release writes no entry in the timeline of the issue.

## The issue list

The issue list of a project shows the name, the key, the approval mode, and the repositories of the project. The issues are in two lists, **Bug reports** and then **Change requests**. Each row shows the title, the status, the waiting label, the key, the session that holds the issue, and when it changed last.

- **Status** shows one status only. Without a status, the list shows the open issues, or all issues when it is sorted by **Last update**.
- **Category** shows only bug reports or only change requests.
- **Activity** shows the issues with activity in a time span, or without activity for a time span.
- **Sort** orders the list by **Rank**, the default, or by **Last update**.

A row has the label **Commits before approval** when the first commit of the issue came before its plan approval. The agent states the time of the first commit when it moves the issue to **In review** or **Done**, so the label also works for a repository without a server copy.

The rank is the order of work. While the list is sorted by **Rank**, each row has a handle at its right end. To change the rank, drag the handle to the new place. Without a mouse, the handle opens a menu with **Move to top**, **Move up**, **Move down**, and **Move to bottom**.

**Comments**, **Graph**, and **Board** open the other views of the project. **Project settings** and **New issue** are in the page header.

## The issue page

The header shows the title with the key, the status, the waiting label, the category, the creator, and the ages. **Edit** changes the title. **Set status** lists each other status with its meaning. **Won't do** asks for a note first.

The row **Current** links to the current version of each section. **Revise** opens a section in the editor, and **Write** adds a section that has no text. **Show changes** marks the words that changed from the version before.

- **Approve plan** approves the current plan. It shows while the plan does not have the approval that its issue needs. **Plan approval** in the sidebar names who approved the plan. **Request changes** sends your comment to the agent and gives the next step back to it.
- When the agent asks questions, answer each one with **Yes**, **No**, or a text, then click **Send answers**. **Send answers and hand over** also gives the next step back to the agent. **Dismiss** closes the questions without an answer. An answer counts only here: when you decide in the session of the agent, the agent asks you to answer on the issue page. An agent cannot set **Done** while a question waits for you.
- The comment box has a **Label** menu. The **Label** menu above the timeline shows only the comments of one label.

The sidebar shows the project, the links of the issue, and its commits. The commits are the commits whose message or branch name has the issue key. Slopmower reads them from the server copy of each repository of the project each time the page loads. A commit that was written before the current plan approval, or while the plan has no approval, has the mark **before approval**. Slopmower reads the author time of the commit, which its author can set. When it cannot read a repository, for example a repository without a server copy, the sidebar says that the commits of that repository are not listed, and why. Its menus change the category, the requester, the assignee, and, in a project with **Per issue**, the approval.

## The board

**Board** shows the issues of the project in one column per status, newest change first. The backlog is not a column: a link below the board opens it. **Done** and **Won't do** show their 10 newest issues. No card moves on the board. To change a status, open the issue.

## The dependency graph

**Graph** shows the open issues that have a dependency, or that wait for you. A blocker stands left of the issue that waits for it, and an arrow goes from the blocker to that issue. An issue with an open blocker is dimmed. An issue that waits for you and has no open blocker has a thick border: look at it first.

## The comments page

**Comments** lists the comments of all issues of the project, newest first. The **Label** menu shows only the comments of one label, for example all decisions.

## The issue panel

On the board, the graph, and the comments page, a click on an issue opens it in a panel over the page. The panel has all parts of the issue page, and a change in the panel shows on the page behind it. On the comments page, the **Label** menu of the page also sets the timeline in the panel.

- To change the width, drag the left edge of the panel, or move the focus to the edge and press the arrow keys. Slopmower remembers the width in this browser. On a small screen the panel fills the window.
- **Escape**, the close button, a click beside the panel, and the back button of the browser close it.
- The key at the top of the panel opens the issue page. A Ctrl-click or a Cmd-click on an issue, or **Open in new tab**, also opens the issue page.

## Project settings

**Project settings** changes the name, the approval mode, the guidelines for the agent, [YOLO mode](#yolo-mode), and the repositories of the project. A repository of another project is disabled and names that project. When a repository leaves the project, a token of that repository no longer sees the project.

## New issue

**New issue** asks for a title, the category **Bug report** or **Change request**, a priority, and optionally the problem and the acceptance criteria. The priority places the issue among the open issues of its category. The new issue is a draft. When its problem is complete, set its status to **Backlog** or **To do**.
