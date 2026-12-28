---
name: claude-red-audit
description: Apply Claude-Red's web/API security review checklists to Wangari's owned source code. Use for defensive code review, threat modeling, tenant-boundary review, and secure remediation. Do not use this skill to test third-party systems or to run destructive/intrusive tests against Wangari production.
---

# Claude-Red security audit (curated)

Use this curated reference set for defensive reviews of code and systems the user owns or is authorized to assess. The upstream project is an offensive-security library; these references are checklists, not permission to run attack techniques.

## Safe workflow

1. Confirm scope from repository guidance and map architecture/trust boundaries.
2. Review authentication, tenant/object authorization, validation, outbound requests, file handling, secrets, deployment, and dependencies.
3. Prefer static review and local tests. Do not send exploit payloads to production; do not scan unrelated infrastructure or third parties.
4. Report only evidenced findings, label unverified concerns as risks, and state what was not tested.
5. Fix root causes, run the narrowest relevant tests/build, and follow the repository's deployment runbook.

## Included references

See `references/` for the reviewed upstream API, IDOR, JWT, business-logic, file-upload, SQL injection, SSRF, XSS, and reporting checklists. The original install script and unrelated categories were not run or copied into this active skill.

## Source and provenance

Curated from SnailSploit/Claude-Red commit `6196ba7464662de34e8744d359f175d1a7bca530` (MIT). Preserve the included `LICENSE` when redistributing source material.
