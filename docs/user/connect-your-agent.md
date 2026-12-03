# Connect your agent

Your coding agent connects to the Slopmower MCP server with an API token. The Slopmower skills teach the agent the workflow. This page uses Claude Code as the example.

## 1. Create a token

1. Open **Settings**.
2. Under **API tokens**, click **Create token**.
3. Type a name. The name is the agent name that Slopmower shows on every comment and change that the agent makes, for example `claude-code laptop`.
4. Choose the scope: **All repositories**, or one repository. A token for one repository cannot see your other repositories.
5. Optional: choose an expiry date.
6. Click **Create**.
7. Copy the token. It starts with `sm_`. Slopmower shows it only once.

If you lose the token, revoke it and create a new one. **Settings** shows when each token was last used.

## 2. Put the token in an environment variable

Set `SLOPMOWER_TOKEN` in the shell that starts your agent, or in your shell profile:

```sh
export SLOPMOWER_TOKEN=sm_your_token
```

Do not put the token into a file that you commit.

## 3. Configure the MCP server

Add this file as `.mcp.json` in the root of your repository. Replace `<host>` with the address of your Slopmower server. For a local run, the URL is `http://localhost:8000/_mcp`.

```json
{
  "mcpServers": {
    "slopmower": {
      "type": "http",
      "url": "https://<host>/_mcp",
      "headers": {
        "Authorization": "Bearer ${SLOPMOWER_TOKEN}"
      }
    }
  }
}
```

The file contains no secret. Claude Code reads the token from `SLOPMOWER_TOKEN`. When you create a token, **Settings** shows the same snippet with your address.

Other agents: add an HTTP MCP server with the same URL and the same `Authorization` header in the configuration of the agent.

## 4. Install the skill

Slopmower has two skills. The skill `slopmower` teaches the agent to work on the requests of a review. Run this command in the root of your repository:

```sh
curl -fsSL https://<host>/docs/skill/install/SKILL.md --create-dirs -o .claude/skills/slopmower/SKILL.md
```

The skill `slopmower-issues` teaches the agent to track its work as [issues](issues.md). Install it when your repository belongs to a project:

```sh
curl -fsSL https://<host>/docs/skill-issues/install/SKILL.md --create-dirs -o .claude/skills/slopmower-issues/SKILL.md
```

For a local run, use `http://localhost:8000/docs/skill/install/SKILL.md` and `http://localhost:8000/docs/skill-issues/install/SKILL.md`. You can commit the skill files, so that everybody who works on the repository has them.

Each file is short. It tells the agent to read the current text of the skill from your Slopmower server: the MCP resource `slopmower://skills/slopmower` or `slopmower://skills/slopmower-issues`, or the page `/docs/skill/SKILL.md` or `/docs/skill-issues/SKILL.md`. So you do not install a skill again when its text changes.

Other agents that read Agent Skills from another directory need the files in that directory.

## 5. Give your agent a review

1. Open the review in Slopmower.
2. In the review header, click **Agent prompts**, then **Copy prompt** next to the agent prompt. The prompt contains the review ID, for example:

   ```text
   Work on Slopmower review 01K6B3A1B2C3D4E5F6G7H8J9KM
   ```

3. Start the agent in your repository and paste the prompt. If the agent asks to approve the `slopmower` MCP server, approve it.

The agent then lists the requests that wait for it, asks questions, and works on the requests. If you give no review ID and several reviews are open, the agent asks you which review to use.

To let the agent review the code and suggest changes, copy the review prompt of **Agent prompts**:

```text
Review the code of Slopmower review 01K6B3A1B2C3D4E5F6G7H8J9KM and suggest changes
```

The agent changes no code. It opens one suggestion per finding, and you accept or dismiss each one in Slopmower. The agent prompt then lets the agent work on the accepted suggestions. See [Agent suggestions](requests.md#agent-suggestions).

To let the agent keep watching the review for your replies, ask it to do so. Claude Code then starts a watch that wakes the agent within 30 seconds of your reply, decision, or new request. The watch needs `curl` and `jq` on the agent's machine. Other agents check the review again after a pause.

To get a pull request for the work, choose it in the **Submit feedback** dialog, as [Submit feedback](comment.md#submit-feedback) shows. With **Agent decides**, the agent opens one only when you ask for it, or when the instructions of your repository ask for it, for example `CLAUDE.md` or `AGENTS.md`. The agent links the pull request to its requests, and Slopmower shows the link on each request. For a GitHub repository, the pull request must belong to the reviewed repository.

## If something goes wrong

| What you see | What to do |
|---|---|
| The agent reports `unauthorized` | Check that `SLOPMOWER_TOKEN` is set in the shell that started the agent, and that the token is not revoked or expired |
| The agent reports `not_found` for your repository or review | Check the scope of the token. A token for one repository cannot see other repositories. |
| The agent reports `commits_not_available` | For a GitHub repository, push the commits. For a local repository, make sure that the commits are on a branch of the connected repository. |
| The agent reports `review_closed` | The review is closed. Start a new review. |
| The agent reports `rate_limited` | The agent called too often. It waits and tries again by itself. If it happens often, make the agent call less often, for example with a longer pause between checks of the review. |
| Slopmower says that a limit of your plan is reached (`limit_exceeded`) | Settings shows the use and the limit of each item. Close a review, or delete the data of a repository that you no longer review. |
