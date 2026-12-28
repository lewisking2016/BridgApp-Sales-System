# BridgApp CRM — Architecture Analysis, Gap Audit & Brainstorming

> Purpose: Give the owner and every future AI agent a clear, honest engineering review of [`SYSTEM-SPEC.md`](SYSTEM-SPEC.md), flag contradictions before code is written, identify schema/workflow gaps, and map how the copied Green Ledger UI system applies.

---

## 1. Critical Architectural Conflict to Resolve First

This repository currently contains **two incompatible runtime stacks** from the first two requests:

| Aspect | First Prompt (Copied into Repo) | Second Prompt (BridgApp Spec) |
|---|---|---|
| Runtime / Backend | NestJS API + PostgreSQL | Plain PHP 8.2 + MySQL 8 (PDO) |
| Frontend | Next.js + React + Tailwind v4 (`@mandela/ui`) | Server-rendered PHP + Bootstrap 5 + vanilla JS |
| Hosting target | Node/Docker/VPS | cPanel shared subdomain (`crm.bridgapp.africa`) |
| Email | Not specified | PHPMailer via `mail.bridgapp.africa:465` |

### Options (pick ONE before scaffolding)

- **Option A — PHP 8.2 + MySQL 8 on cPanel, styled with the Green Ledger CSS tokens *(recommended if staying on cPanel)***  
  - Copy/port the visual layer of [`frontend/packages/ui/tokens.css`](../frontend/packages/ui/tokens.css) (pale sage `#f7f9f2`, white floating shell, deep ink `#1c2a20`, marigold `#f0a22e`, flat 1px hairline borders, Poppins + Inter + Geist Mono, dark mode) into `public/assets/css/green-ledger.css` on top of Bootstrap 5 (overriding BS variables).
  - Keep `frontend/packages/ui/` as the design reference (or compile/archive it once tokens are mirrored) — do **not** run a React/Next.js build on cPanel unless Node hosting is confirmed.
- **Option B — Next.js + NestJS + PostgreSQL *(recommended if moving off shared cPanel to a VPS/Render/Railway)***  
  - Reuse **every** `@mandela/ui` React component directly (`RoleShell`, `FunnelBars`, `RouteStrip`, `StandingsBars`, `WeekdayHeatmap`, `RadialGauge`, `CashflowChart`, `DataTable`, `KpiCard`, `StatusPill`, `Wizard`).
  - Port the 17 MySQL tables to PostgreSQL with RLS / tenant-ready schema and integer cents (`monthly_fee_cents`), and use Nodemailer instead of PHPMailer.
- **Option C — Hybrid (not recommended)**  
  - Static Next.js frontend + PHP API on cPanel. Doubles tooling complexity and breaks simple cPanel debugging with little benefit for an internal team tool.

> **Decision needed from owner:** Confirm **Option A** (cPanel PHP + Green Ledger CSS) or **Option B** (Node/Next.js/NestJS/Postgres using `@mandela/ui` directly) before scaffolding app code.

---

## 2. Design System Reconciliation (`@mandela/ui` Notes)

When inspecting the copied files from `C:\Users\lewis\Desktop\mandela`:
1. **Accent mismatch:** [`BRAND.md`](../frontend/packages/ui/BRAND.md) still calls the accent **lime** (`#8de24f`), while [`tokens.css`](../frontend/packages/ui/tokens.css) actually defines **marigold** (`#f0a22e` / `#e0791c`) under the `--lime-*` and `--accent` variable names. BridgApp should standardize on **marigold** (matching the first prompt) and avoid renaming CSS vars prematurely if keeping parity with `@mandela/ui`.
2. **Flatness vs shadow:** Light mode in `tokens.css` sets `--shadow-1: none; --shadow-2: none;` (1px hairline borders, no shadows). `globals.css` contains `.schoolhouse-hot` with a `linear-gradient(...)` — avoid using `.schoolhouse-hot` since the rule is **no gradients anywhere**.
3. **Domain adaptation of shared pickers:** The Mandela rule asked for `FilteredLearnerSelect` and a shared staff picker. In BridgApp Sales CRM, the equivalents are:
   - **`FilteredLeadSelect`** — filter by territory + status + assigned rep (phone-searchable, shows last visit date).
   - **`FilteredRepSelect`** — filter by role + territory + active/clocked-in status.
4. **Existing `@mandela/ui` components mapped to BridgApp modules:**

| BridgApp Feature | Existing `@mandela/ui` Component |
|---|---|
| Admin Pipeline by stage | `FunnelBars` |
| Daily field visits sequence | `RouteStrip` |
| Rep leaderboard | `StandingsBars` |
| Attendance / daily activity heatmap | `WeekdayHeatmap` |
| Diligence score (0–100) / target % | `RadialGauge` + `Meter` |
| Monthly MRR trend | `CashflowChart` |
| Accounts by plan / lead source | `StatisticDonut` + `DonutLegend` |
| KPI rows (MRR, visits, calls, renewals) | `KpiCard` + `Delta` + `CountUp` |
| Calls / visits 7-day trend | `SparklineStrip` |
| All list/ledger views | `DataTable` + `ViewToggle` (Cards vs List) |
| Lead → Account conversion | `Wizard` |
| Status tags (active/past_due/verified/unverified) | `StatusPill` (`ok`, `warn`, `danger`) |

---

## 3. Schema & Logic Gaps Found in the Raw Spec

These should be fixed **before** running the initial migration:

### High Priority (breaks required reports or workflows)
1. **Missing `estimated_value` on `leads`.** Question #6 and Report #9 ask *"What is our pipeline value?"*, yet `leads` has no monetary column. Add `estimated_value_cents INT UNSIGNED NULL` (or `DECIMAL(10,2)`) + optional `expected_plan`.
2. **Visit duration lifecycle contradiction.** Workflow 6.2 describes a single-step *New Visit* form, yet `visits` has `check_in_time`, `check_out_time`, `duration_minutes`, and flags `duration < 3 min`. Specify an explicit **2-step flow** (*Tap "Check In at Shop"* → records GPS/time → *Tap "Check Out & Log Outcome"* → calculates duration) OR allow editing check-out before closing the visit.
3. **`demo_booked` vs `demo_done` status bug.** Workflow 6.4 says: *"If outcome is `demo_booked`, lead status moves to `demo_done`."* Booking a demo is not completing a demo! Either add `demo_booked` to `leads.status` or keep status as `contacted` with `next_follow_up` set, moving to `demo_done` only after a demo activity occurs.
4. **Leave enum mismatch.** `leave_balances` has `maternity_entitlement` and `paternity_entitlement`, but `leave_requests.type` ENUM omits `'maternity'` and `'paternity'`, and `leave_balances` omits `maternity_used`, `paternity_used`, and `compassionate_used`. Add them + a `holidays` table so Kenya public holidays aren't deducted as leave days.
5. **Missing `integrity_flags` table.** If flags are only computed ad-hoc, an admin cannot review/acknowledge/dismiss a legitimate exception (e.g., mall basement GPS drift). Add:
   - `integrity_flags`: `id`, `user_id`, `entity_type`, `entity_id`, `flag_type`, `severity` (`amber|red`), `details`, `status` (`open|resolved|dismissed`), `reviewed_by`, `reviewed_at`, `resolution_note`, `created_at`.
6. **Clock-out open-task note has no home.** Workflow 6.7 blocks clock-out with open tasks unless the rep adds a note. Add `attendance.clock_out_note TEXT NULL`.
7. **Cron / email idempotency & retries.** `email_schedule` has only `sent TINYINT(1)`. Add `attempts`, `last_error`, `payload_json`, and `dedupe_key VARCHAR(120) UNIQUE` so a repeated cron invocation never double-sends emails.

### Medium Priority (data integrity, security, operations)
8. **Missing `audit_log` table.** For *"one source of truth"* and honesty oversight, record mutations to sensitive records (`leads` reassignment, `accounts` fee/status change, `attendance` manual edit, `leave_requests` approval, `users` role/status change, `settings` change): `id`, `actor_user_id`, `action`, `entity_type`, `entity_id`, `before_json`, `after_json`, `ip_address`, `created_at`.
9. **Auth hardening tables.** Add `login_attempts` (IP + email rate limiting / lockout) and `password_resets` (hashed single-use expiring tokens). Never email plaintext passwords.
10. **GPS accuracy (`gps_accuracy_m`).** Store `coords.accuracy` from the browser Geolocation API on `visits` and `attendance`. Cell-tower fixes often report ±500–2000m; distinguishing bad signal from spoofing prevents unfair integrity flags.
11. **Duplicate visit check gap.** The spec checks same `lead_id` within 2 hours, which misses ad-hoc visits (`lead_id IS NULL`). Normalize `phone` / `business_name` + 50m Haversine proximity as a fallback check.
12. **Idempotency for mobile retries.** Patchy 3G causes double-taps/retries. Add `client_request_id CHAR(36) NULL UNIQUE` on `visits`, `calls`, and `leads`.
13. **Timezone lock.** Explicitly set `Africa/Nairobi` (UTC+3) in PHP (`date_default_timezone_set`), MySQL session (`SET time_zone = '+03:00'`), and cPanel cron notes.
14. **Money precision.** Consider storing `monthly_fee_cents` (integer cents) instead of `DECIMAL` floats in JS calculations to avoid rounding drift, formatted only at display time.
15. **Missing indexes & foreign key rules.** Add composite indexes:
    - `leads(assigned_to, status, next_follow_up)`
    - `leads(phone)` (dedupe lookup)
    - `visits(user_id, check_in_time)`
    - `calls(user_id, call_time)`
    - `accounts(status, renewal_date)`
    - `attendance(work_date, status)`
    - `email_log(status, created_at)` (fast daily cap check)
16. **Account payment ledger.** `accounts.status` includes `past_due`, yet there is no `payments` / `invoices` table to track actual collections, M-Pesa codes, or renewal payments.
17. **Point farming guard.** Add `UNIQUE(user_id, action, reference_id)` (or daily caps) on `activity_points` so re-saving a visit/lead doesn't award duplicate points.
18. **Daily target proration.** `targets` is monthly (`target_visits`, `target_calls`, etc.), while `attendance` uses territory `daily_visit_target`. Define explicitly how weekly/daily target attainment handles leave days, weekends, and holidays (exclude approved leave days from denominator!).

---

## 4. Brainstormed Enhancements (Prioritized)

### P1 — High Value, Low Effort (Include in v1 or v1.1)
- **Lead deduplication warning on create:** Warn when phone number or similar business name + territory already exists (reduces duplicate shops across reps).
- **One-tap mobile field actions:** `tel:` link opens dialer and pre-fills *Log Call* on return; optional `wa.me/` link for customer outreach (while keeping **internal** team comms strictly email-only).
- **CSV export (role-filtered):** Every Admin report and table supports formula-safe CSV export (prefix `=`, `+`, `-`, `@` with `'` to prevent spreadsheet formula injection).
- **Territory working-day proration:** Automatically exclude approved leave + Kenyan public holidays from a rep's expected visits/calls when calculating diligence score and under-target alerts.
- **Admin quick filter bar:** Filter dashboard & lists by Territory, Rep, Date Range, and Status with URL-persisted query params.
- **Health check & cron heartbeat:** Record `last_run_at` per cron job in a tiny `cron_runs` table; Admin dashboard flags amber if any daily cron didn't run in the last 26 hours.

### P2 — Operational Scale (v2)
- **Shop visit photo proof:** Optional camera capture, client-side resized/compressed (<300KB WebP/JPEG), stored **outside** `public/` docroot and served via an authenticated PHP/API route with role checks.
- **M-Pesa / Payment ledger:** `account_payments` table (`mpesa_receipt`, `amount_cents`, `period_start`, `period_end`, `recorded_by`) feeding real collections vs MRR and auto-updating `renewal_date` / `past_due`.
- **Renewal reminder ladder:** Automated emails at `30`, `14`, `7`, and `1` day before `renewal_date`, plus `past_due` escalation.
- **Territory & visit map view:** Free Leaflet + OpenStreetMap view plotting leads, today's rep visit pins, and geofence circles (250m) without Google Maps API billing.
- **PWA / offline draft queue:** `manifest.json` + service worker caching shell assets and saving draft visit/call forms in `localStorage`/IndexedDB when a rep loses signal inside a shop, syncing with `client_request_id` when back online.
- **Supervisor / Team Lead role (`lead`):** Optional mid-tier role between `rep` and `admin` if territories expand.

### P3 — Growth & Automation (v3)
- **Inbound web lead webhook:** Authenticated endpoint (`POST /api/inbound-lead` with HMAC signature) pushing website demo requests straight into `leads` (`source='inbound'`) and notifying Admin.
- **Off-site encrypted backups:** Daily MySQL dump rotated locally + synced to off-site object storage / Drive so a cPanel outage doesn't lose CRM history.
- **Saved customer sequences:** Optional follow-up email drafts sent to prospects (distinct from internal rep emails) with explicit daily cap protection.
- **Win/Loss reason analytics:** Add structured `lost_reason` (`price|competitor|no_need|unreachable|timing|other`) on `leads` to surface *why* deals stall.

---

## 5. Non-Negotiable Security Notes (BridgApp Specific)

1. Never place `config.php`, database dumps, logs, or uploaded photos inside `public/` docroot.
2. Disable directory listing (`Options -Indexes`) and block dotfiles in `.htaccess`.
3. Escape **all** rendered HTML (`htmlspecialchars(..., ENT_QUOTES, 'UTF-8')` in PHP; React auto-escapes in TSX).
4. Set secure session cookies: `HttpOnly`, `Secure`, `SameSite=Lax`, plus `session_regenerate_id(true)` on login and timeout/inactivity expiry.
5. Enforce CSRF token verification on every state-changing `POST`/`PUT`/`DELETE` request.
6. Check role **and** row ownership on every single read/write/export endpoint — never rely on hiding a button.
7. Never send plaintext passwords, API keys, or SMTP credentials in emails, logs, or Git.
8. Add `Content-Security-Policy`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, and `X-Frame-Options: DENY`.
9. Verify SPF, DKIM, and DMARC and test deliverability before enabling automated cron emails.
