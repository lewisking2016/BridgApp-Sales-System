# BridgApp Integrated Sales & Team Management System — Canonical Specification

> **Status:** Spec baseline + analyzed (pre-implementation)  
> **Company:** BridgApp Limited  
> **Target Host:** `crm.bridgapp.africa` (cPanel subdomain)  
> **Specified Stack:** PHP 8.2 + MySQL 8 (PDO), Bootstrap 5, vanilla JavaScript, PHPMailer  
> **Design System in Repo:** "the Green Ledger" ([`frontend/packages/ui/`](../frontend/packages/ui/)) — *see [`ARCHITECTURE-ANALYSIS-AND-GAPS.md`](ARCHITECTURE-ANALYSIS-AND-GAPS.md) for stack reconciliation*  
> **Primary Users:** Admin/Manager (`admin`) and Sales Representatives (`rep`)  
> **Last Updated:** 2026-12-29

---

## 1. System Principles

1. **One source of truth.** If it is not in the system, it did not happen.
2. **Role isolation.** Reps see their own work. Admin sees everything. Every rep query MUST be filtered by session `user_id` — never trust a URL/POST parameter.
3. **Timestamp + GPS proof.** Every field activity has a server-side timestamp (`Africa/Nairobi`) and, where available, GPS proof.
4. **Email is official communication.** WhatsApp is NOT used for internal task assignment, reminders, or records.
5. **Simple, maintainable deployment.** Plain PHP + MySQL fits cPanel deployment, low hosting cost, and easy debugging (unless the owner chooses the Next.js/NestJS alternative documented in [`ARCHITECTURE-ANALYSIS-AND-GAPS.md`](ARCHITECTURE-ANALYSIS-AND-GAPS.md)).
6. **Security first.** PDO prepared statements, CSRF tokens on every POST, strict role checks, HTTPS, `password_hash()` / `password_verify()`, least-privilege DB user.
7. **Mobile-first for reps, desktop-first for admin.**
8. **Authenticated domain email.** Send from `crm.bridgapp.africa` via SMTP over SMTPS with SPF, DKIM, and DMARC configured.

---

## 2. Module Map (13 Modules)

| # | Module | Purpose |
|---|--------|---------|
| 1 | Leads & Pipeline | Track every business opportunity and its stage |
| 2 | Visits | Record physical shop visits with GPS and duration |
| 3 | Calls | Record phone calls, outcomes, and next steps |
| 4 | Active Accounts | Track paying customers, plans, renewals, and ownership |
| 5 | Targets & Performance | Set and measure rep targets |
| 6 | Integrity & Diligence | Detect dishonesty, verify work, score diligence (0–100) |
| 7 | Attendance & HR | Clock in/out, leave requests, statutory balances |
| 8 | Tasks | Daily and assigned tasks per rep |
| 9 | Gamification | Points, streaks, badges, leaderboard |
| 10 | Reports | Answer management questions from live data |
| 11 | Users & Roles | Admin and Rep permissions |
| 12 | Settings | Configurable targets, geofence, leave, email limits |
| 13 | Email Automation & Notifications | Professional emails, reminders, digests, alerts |

---

## 3. Target Directory Structure (PHP/cPanel Spec)

```text
crm.bridgapp.africa/
├── public/                         # cPanel docroot
│   ├── index.php                   # Login
│   ├── logout.php
│   ├── dashboard.php               # Role-based redirect/dashboard
│   ├── leads/                      # index, create, edit, view, convert
│   ├── visits/                     # index, create, view (+ check-out)
│   ├── calls/                      # index, create, view
│   ├── accounts/                   # index, create, edit, view
│   ├── attendance/                 # clock, index, history
│   ├── leave/                      # index, request, approvals
│   ├── tasks/                      # index, create
│   ├── targets/                    # index
│   ├── reports/                    # index, team_weekly, rep_performance, accounts, integrity
│   ├── emails/                     # index (log), compose, templates
│   ├── users/                      # index, create, edit
│   ├── settings/                   # index
│   └── assets/                     # css/, js/, img/
├── app/
│   ├── config.php                  # DB, SMTP, app constants (env/secret outside VCS)
│   ├── db.php                      # PDO connection
│   ├── auth.php                    # Session, login, role guards
│   ├── helpers.php                 # CSRF, validation, dates, Haversine geofence
│   ├── mailer.php                  # PHPMailer wrapper + daily cap
│   ├── email_templates.php         # Template rendering
│   ├── integrity.php               # Geofence, flags, diligence score
│   └── lib/PHPMailer/
├── cron/
│   ├── rep_digest.php              # Daily 08:00
│   ├── manager_daily.php           # Daily 07:30
│   ├── rep_followups.php           # Daily 07:30
│   ├── clockin_reminder.php        # Daily 09:15
│   ├── manager_no_clockin.php      # Daily 10:00
│   ├── integrity_flags.php         # Daily 18:00
│   ├── weekly_rep.php              # Friday 17:00
│   ├── weekly_manager.php          # Friday 17:30
│   ├── under_target.php            # Friday 18:00
│   └── stale_leads.php             # Monday 07:30
├── storage/
│   ├── logs/
│   └── backups/
├── .htaccess
└── README.md
```

---

## 4. Roles & Permissions

| Action | Admin | Rep |
|---|---|---|
| See all leads / accounts / attendance | Yes | No |
| See own leads / accounts | Yes | Yes |
| Create lead | Yes | Yes |
| Edit own lead status | Yes | Yes |
| Edit any lead | Yes | No |
| Log visit / call | Yes | Own only |
| Clock in / clock out | Yes | Yes |
| Request leave | Yes | Yes |
| Approve / reject leave | Yes | No |
| Set targets | Yes | No |
| Create / edit accounts | Yes | Own only |
| Manage users / edit settings | Yes | No |
| Send admin emails / view email log | Yes | No |
| View team reports | Yes | No |
| View own performance | Yes | Yes |

---

## 5. Core Database Schema (17 Base Tables)

1. `users` — `id`, `name`, `email` (UNIQUE), `phone`, `password_hash`, `role` (`admin|rep`), `territory_id` (FK nullable), `status` (`active|suspended`), `created_at`
2. `territories` — `id`, `name`, `daily_visit_target`, `areas`
3. `leads` — `id`, `business_name`, `contact_person`, `phone`, `category` (`duka|minimart|pharmacy|hardware|liquor|restaurant|other`), `location_text`, `latitude`, `longitude`, `territory_id` (FK), `status` (`new|contacted|demo_done|proposal_sent|negotiation|won|lost`), `source` (`field|referral|inbound|campaign`), `assigned_to` (FK users), `created_by` (FK users), `next_follow_up`, `notes`, `created_at`, `updated_at`
4. `lead_activities` — `id`, `lead_id` (FK), `user_id` (FK), `type` (`visit|call|whatsapp|email|demo|note`), `outcome` (`no_interest|interested|callback|demo_booked|closed|other`), `notes`, `next_step`, `created_at`
5. `visits` — `id`, `user_id` (FK), `lead_id` (FK nullable), `business_name`, `latitude`, `longitude`, `check_in_time`, `check_out_time`, `duration_minutes`, `geofence_status` (`verified|unverified|no_location`), `distance_metres`, `notes`, `created_at`
6. `calls` — `id`, `user_id` (FK), `lead_id` (FK nullable), `phone_number`, `direction` (`outbound|inbound`), `call_time`, `duration_seconds`, `outcome` (`no_answer|wrong_number|gatekeeper|spoke_decision_maker|callback_requested|demo_booked|closed|not_interested|other`), `notes`, `next_call_date`, `created_at`
7. `accounts` — `id`, `lead_id` (FK nullable), `business_name`, `contact_person`, `phone`, `product`, `plan` (`basic|pro|ultimate|custom`), `monthly_fee` (`DECIMAL(10,2)` — consider integer cents `monthly_fee_cents`), `start_date`, `renewal_date`, `status` (`active|past_due|churned`), `assigned_to` (FK users), `notes`, `created_at`, `updated_at`
8. `attendance` — `id`, `user_id` (FK), `work_date`, `clock_in_time`, `clock_in_lat`, `clock_in_lng`, `planned_task`, `target_visits`, `expected_end_time`, `clock_out_time`, `clock_out_lat`, `clock_out_lng`, `visits_logged`, `status` (`present|leave|absent|half_day`), `notes`, `UNIQUE(user_id, work_date)`
9. `leave_requests` — `id`, `user_id` (FK), `type` (`annual|sick|compassionate|unpaid`), `start_date`, `end_date`, `days_requested`, `reason`, `status` (`pending|approved|rejected`), `reviewed_by`, `reviewed_at`, `review_comment`, `created_at`
10. `leave_balances` — `id`, `user_id` (FK), `year`, `annual_entitlement` (21), `annual_used`, `sick_entitlement` (14), `sick_used`, `maternity_entitlement` (90), `paternity_entitlement` (14), `UNIQUE(user_id, year)`
11. `tasks` — `id`, `user_id` (FK), `title`, `description`, `due_date`, `status` (`open|done`), `created_by`, `created_at`
12. `targets` — `id`, `user_id` (FK), `month` (first day of month), `target_visits`, `target_new_leads`, `target_calls`, `target_won`, `UNIQUE(user_id, month)`
13. `activity_points` — `id`, `user_id` (FK), `action`, `points`, `reference_id`, `created_at`
14. `settings` — `key` (PK), `value`
15. `email_log` — `id`, `recipient_email`, `recipient_user_id`, `cc_email`, `subject`, `body_preview`, `template_key`, `entity_type`, `entity_id`, `status` (`queued|sent|failed|bounced`), `error_message`, `sent_at`, `created_at`
16. `email_templates` — `id`, `key` (UNIQUE), `name`, `subject`, `body_html`, `body_text`, `is_active`
17. `email_schedule` — `id`, `user_id`, `template_key`, `send_at`, `sent`, `related_entity_type`, `related_entity_id`, `created_at`

> See [`ARCHITECTURE-ANALYSIS-AND-GAPS.md`](ARCHITECTURE-ANALYSIS-AND-GAPS.md) for recommended schema additions (`estimated_value`, `gps_accuracy_m`, `integrity_flags`, `audit_log`, `holidays`, `login_attempts`, `password_resets`, `client_request_id`, etc.).

---

## 6. Seed Settings Keys

| Key | Default | Purpose |
|---|---|---|
| `minutes_per_visit` | `15` | Expected time inside shop |
| `travel_minutes_per_visit` | `10` | Expected travel between shops |
| `break_minutes` | `30` | Daily break buffer |
| `geofence_radius_metres` | `250` | Max distance for `verified` visit |
| `min_visit_duration_minutes` | `3` | Threshold for `Suspicious — too short` |
| `annual_leave_days` | `21` | Annual statutory default |
| `sick_leave_days` | `14` | Sick leave default |
| `stale_lead_days` | `14` | No-activity threshold |
| `email_daily_cap` | `100` | Daily SMTP safety cap |
| `email_from_address` | `crm@bridgapp.africa` | Sender address |
| `email_from_name` | `BridgApp CRM` | Sender display name |
| `email_reply_to` | `admin@bridgapp.africa` | Reply-to header |
| `daily_digest_time` | `08:00` | Rep morning digest |
| `manager_summary_time` | `07:30` | Manager daily snapshot |
| `followup_reminder_time` | `07:30` | Rep follow-up alert |
| `clockin_reminder_time` | `09:15` | Late clock-in reminder |
| `weekly_report_time` | `17:00` | Friday rep weekly summary |

---

## 7. Core Workflows

- **Clock In:** Requires `planned_task` and `target_visits` (prefilled from territory) + GPS capture. Computes:  
  `expected_end_time = clock_in_time + (target_visits * (minutes_per_visit + travel_minutes_per_visit)) + break_minutes`  
  Blocks visit/call logging until active clock-in exists.
- **Log Visit:** Captures business/lead, outcome, notes, next follow-up date, and GPS. Computes Haversine distance to lead coordinates (`<= 250m` → `verified`, else `unverified`). Writes `visits` + `lead_activities`. Outcome `closed` → lead `won`. Duration `< 3 min` → `Suspicious — too short`.
- **Clock Out:** Summarizes hours worked, visits vs target, leads created, accounts won. Locks attendance record. Open tasks require a note before clock-out.
- **Log Call:** Records lead/business, phone, direction, duration, outcome, notes, next call date. Writes `calls` + `lead_activities`. Outcome `closed` → lead `won`. *(See gap note on `demo_booked` vs `demo_done`.)*
- **Convert Lead → Account:** Allowed only for `won` leads. Sets product, plan, monthly fee, start date, renewal date, owner. Renewals within 14 days flag `Renewal due`.
- **Leave Request:** Counts working days only (excluding weekends; recommend adding `holidays` table). Validates `used + requested <= entitlement`. Approval deducts balance, marks `attendance` rows as `leave`, and emails rep.
- **Task Assignment:** Admin assigns to one or all reps. Open tasks display on rep dashboard and guard clock-out.
- **Email Compose:** Admin sends to one or all reps, supports template insertion and scheduling, logs every send in `email_log`.

---

## 8. Integrity, Diligence & Gamification

**Integrity Signals:**
- GPS `<= 250m` → `Verified`
- GPS `> 250m` → `Unverified`
- Visit duration `< 3 min` → `Suspicious — too short`
- GPS denied → `No location proof`
- Same lead visited twice within 2 hours → `Duplicate`
- Clock-in without `planned_task` → `Blocked — task required`

**Weekly Diligence Score (0–100):**
- 40% visits vs target
- 25% calls vs target
- 20% follow-up timeliness
- 15% accounts won / conversion

Visible to both rep and admin; framed for recognition and coaching, not punishment.

---

## 9. Email Automation (SMTP + 20 Templates + 10 Crons)

- **SMTP:** `mail.bridgapp.africa:465` (SMTPS), sender `crm@bridgapp.africa`, reply-to `admin@bridgapp.africa`, daily cap `100`.
- **DNS prerequisites before enabling:** SPF, DKIM, DMARC, inbox delivery test to Gmail & Yahoo.
- **Rep templates (11):** `rep_daily_digest`, `rep_no_clockin`, `rep_followup_due`, `rep_stale_leads`, `rep_callback_today`, `rep_task_assigned`, `rep_leave_decision`, `rep_weekly_summary`, `rep_diligence_score`, `rep_under_target`, `rep_visit_flag`.
- **Manager templates (9):** `manager_daily_summary`, `manager_no_clockin`, `manager_new_account`, `manager_leave_pending`, `manager_integrity_flags`, `manager_renewal_due`, `manager_weekly_report`, `manager_under_target`, `manager_pipeline_summary`.
- **Placeholders:** `{first_name}`, `{business_name}`, `{visits_today}`, `{calls_today}`, `{open_tasks}`, `{rep_name}`, `{account_name}`, `{plan}`, `{renewal_date}`, `{score}`.

---

## 10. 12 Questions the System Must Answer Automatically

1. How many paying customers do we have?
2. Who owns each customer?
3. How many visits happened this week?
4. Which reps are on track?
5. Who is on leave today?
6. What is our pipeline value? *(Requires adding `estimated_value` to `leads`)*
7. Are the records trustworthy?
8. How many accounts renew this week?
9. Who is clocked in right now?
10. Which leads have gone stale?
11. What did each rep do this week?
12. What emails were sent and to whom?

---

## 11. Dependency Order & Definition of Done

**Build order:**
1. Database, config, authentication, users, roles
2. Territories and settings
3. Leads and pipeline
4. Visits and clock-in/out
5. Calls
6. Active Accounts
7. Attendance history, leave, tasks, targets
8. Dashboards and reports
9. Email infrastructure (SMTP, templates, email log)
10. Cron jobs and real-time email triggers
11. Gamification and diligence scoring
12. Security testing and production hardening

**Done when:** Reps run full daily field workflow on mobile; Admin sees full team oversight; every visit has timestamp + GPS status; every call has outcome + next step; won leads convert to active accounts; leave balances enforce; domain emails send and log reliably; all queries are role-filtered; daily DB backups run.

**Operating rule:** *If it is not in the system, it did not happen.*
