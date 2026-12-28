# AI Handoff Guide — BridgApp Sales System

> Read this first before making any changes in `c:\Users\lewis\Desktop\BridgApp-Sales-System`.

## 1. Read Order for Any Future AI

1. [`docs/SYSTEM-SPEC.md`](SYSTEM-SPEC.md) — Canonical 13-module specification, roles, schema, workflows, emails, cron jobs.
2. [`docs/ARCHITECTURE-ANALYSIS-AND-GAPS.md`](ARCHITECTURE-ANALYSIS-AND-GAPS.md) — Stack conflict analysis, schema/workflow gap fixes, design token mapping, and prioritized backlog.
3. [`frontend/packages/ui/BRAND.md`](../frontend/packages/ui/BRAND.md) and [`frontend/packages/ui/tokens.css`](../frontend/packages/ui/tokens.css) — Visual source of truth ("the Green Ledger").
4. Only the **1–3 relevant skills** from [`.agents/skills/`](../.agents/skills/) for your active slice.

## 2. Current Repository State (as of 2026-12-29)

- **Present:**
  - `frontend/packages/ui/` — Copied from `C:\Users\lewis\Desktop\mandela\frontend\packages\ui\` (29 files, `@mandela/ui` React + Tailwind v4 components & tokens).
  - `frontend/apps/web/src/app/globals.css` — Tailwind v4 bridge referencing `@mandela/ui/tokens.css`.
  - `frontend/scripts/check-theme-colors.mjs` — Enforces zero raw hex literals outside the allowlist.
  - `.agents/skills/` — 12 installed skills (`accessibility`, `antislop`, `antislop-ui`, `claude-red-audit`, `database-design`, `frontend-dev-guidelines`, `performance-engineer`, `product-design`, `review`, `tdd`, `vercel-react-best-practices`, `verification-before-completion`).
  - `docs/` — This guide, `SYSTEM-SPEC.md`, `ARCHITECTURE-ANALYSIS-AND-GAPS.md`.
- **Not yet scaffolded:** No `package.json`, `pnpm-workspace.yaml`, `backend/`, `public/`, `app/`, or database migrations yet.
- **Missing skills (do not claim to have loaded):** `product-manager-toolkit`, `backend-security-coder`, `postgres-best-practices` (use `database-design` for schema/SQL work).

## 3. Open Decisions (Confirm With Owner Before Coding)

1. **Stack choice:** **Option A** (PHP 8.2 + MySQL 8 on cPanel, styled with Green Ledger CSS tokens) vs **Option B** (Next.js + NestJS + PostgreSQL reusing `@mandela/ui` React components directly).
2. **Accent color confirmation:** `tokens.css` currently ships **marigold** (`#f0a22e` / `#e0791c`), while `BRAND.md` still says **lime** (`#8de24f`). Confirm marigold is final.
3. **Package scope rename:** If keeping the Node/React monorepo, confirm whether to rename `@mandela/*` to `@bridgapp/*`.
4. **Visit check-in/out flow:** Confirm 2-step check-in → check-out flow vs single-step visit log.
5. **Schema v1 additions:** Confirm inclusion of `estimated_value_cents`, `integrity_flags`, `audit_log`, `holidays`, `gps_accuracy_m`, `client_request_id`, `cron_runs`, and `login_attempts` in the initial migration.

## 4. Non-Negotiable Rules

- **No root clutter:** Backend code goes in `backend/` (or `app/`+`cron/` if PHP), frontend code goes in `frontend/` (or `public/assets/` if PHP), docs go in `docs/`.
- **Design rules:** Use only Green Ledger tokens (`tokens.css`); no raw hex outside allowlist; no gradients; one primary action per screen; vivid (marigold) at most once per screen for navigation/energy (never status); status uses `ok`/`warn`/`danger`; Poppins display, Inter body, Geist Mono micro-labels/tabular numerals; reduced-motion aware; light + dark tokens.
- **Security & role isolation:** Every rep query MUST scope by session `user_id`. Prepared statements only. CSRF on every POST. No secrets/passwords in logs, emails, or Git.
- **Official comms:** Team task assignments, reminders, and alerts go through domain email (`crm@bridgapp.africa`) and are logged in `email_log`.

## 5. Skill Routing by Slice

| Work Slice | Load 1–3 Skills |
|---|---|
| Feature scoping / UX flow | `product-design` *(note: `product-manager-toolkit` unavailable)* |
| UI screens & components | `antislop`, `antislop-ui`, `frontend-dev-guidelines` (+ `accessibility` for audits) |
| Schema, migrations, indexing, SQL | `database-design` (+ `claude-red-audit` for access/PII) |
| Auth, roles, CSRF, cron, email security | `claude-red-audit` |
| Performance (queries, bundles, render) | `vercel-react-best-practices`, `performance-engineer` |
| Bug fix / regression test | `tdd` |
| Final check before claiming done | `verification-before-completion` (+ `review`) |

## 6. Verification Commands (Current & Planned)

- **Works today:** `node frontend/scripts/check-theme-colors.mjs`
- **Once monorepo exists (Option B):** `pnpm check:theme`, `pnpm --filter <web> typecheck`, `pnpm --filter <web> build`
- **Once PHP app exists (Option A):** `php -l` syntax checks across `public/`, `app/`, `cron/`, plus `node frontend/scripts/check-theme-colors.mjs` on CSS/JS assets, and local smoke tests against MySQL 8.

## 7. Slice-by-Slice Checklist for Future AIs

1. Confirm the 5 open decisions in Section 3 (do not guess).
2. State the exact slice, user-visible behavior, and acceptance check.
3. Load only the 1–3 matching skills.
4. Implement in dependency order (`SYSTEM-SPEC.md` §11), keeping migrations forward-only.
5. Run relevant checks and record exact command outputs and remaining gaps.
6. Update this file's "Current Repository State" when a major slice lands.
