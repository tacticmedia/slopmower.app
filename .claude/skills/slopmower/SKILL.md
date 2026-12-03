---
name: slopmower
description: Work through change requests from a Slopmower review of this repository, or review the code and suggest changes. Use when the user asks to address, fix, discuss, or work on Slopmower requests, review feedback, or the review queue, gives a Slopmower review ID, asks to keep watching a review, or asks to review code with Slopmower and suggest changes. Finds the review through the slopmower MCP server, discusses requests in their threads, proposes a plan first when the user asks for one, fixes them with one commit per request, links the commits, and marks requests ready for review. For a code review, starts a review or uses the named one and suggests one change per finding without editing code.
metadata:
  api: "v1"
---

# Slopmower: work the request queue

The Slopmower server has the current text of this skill. This file only says where the text is, so it stays the same when the skill changes.

Before you use this skill in a session, read the text and follow it:

1. Read the resource `slopmower://skills/slopmower` of the `slopmower` MCP server.
2. If your client cannot read an MCP resource, get the text from the host of the `slopmower` MCP server. For the server `https://<host>/_mcp`, the text is at `https://<host>/docs/skill/SKILL.md`.

If you cannot get the text, tell the user and stop. Do not work from an older text.
