---
name: slopmower-issues
description: Track the work on this repository as issues in the Slopmower issue tracker. Use when the user asks for a change to code, documentation, or configuration that is more than a quick answer, asks to plan, track, continue, or finish an issue, names an issue key such as SM-12, or asks what is open in the tracker. Finds the project of the repository through the slopmower MCP server, creates or continues an issue, writes the problem and the plan, gets the plan approved as the project says, records the result with its commits, and ends the issue. Do not use it when list_projects returns no project for this repository.
metadata:
  api: "v1"
---

# Slopmower issues: track the work

The Slopmower server has the current text of this skill. This file only says where the text is, so it stays the same when the skill changes.

Before you use this skill in a session, read the text and follow it:

1. Read the resource `slopmower://skills/slopmower-issues` of the `slopmower` MCP server.
2. If your client cannot read an MCP resource, get the text from the host of the `slopmower` MCP server. For the server `https://<host>/_mcp`, the text is at `https://<host>/docs/skill-issues/SKILL.md`.

If you cannot get the text, tell the user and stop. Do not work from an older text.
