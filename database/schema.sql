-- BridgApp Integrated Sales & Team Management System
-- MySQL 8.0+ Schema (v1 with high-priority gap fixes applied)
-- Charset: utf8mb4 / InnoDB / Timezone: Africa/Nairobi (+03:00)

SET NAMES utf8mb4;
SET time_zone = '+03:00';

CREATE TABLE territories (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL UNIQUE,
  daily_visit_target INT UNSIGNED NOT NULL DEFAULT 15,
  areas TEXT NULL,
  center_lat DECIMAL(10,7) NULL,
  center_lng DECIMAL(10,7) NULL,
  radius_metres INT UNSIGNED NULL DEFAULT 2500,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(150) NOT NULL UNIQUE,
  phone VARCHAR(25) NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('admin','manager','rep','stakeholder') NOT NULL DEFAULT 'rep',
  territory_id INT UNSIGNED NULL,
  status ENUM('active','suspended') NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_users_territory FOREIGN KEY (territory_id) REFERENCES territories(id) ON DELETE SET NULL,
  INDEX idx_users_role_status (role, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE leads (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_name VARCHAR(150) NOT NULL,
  contact_person VARCHAR(100) NULL,
  phone VARCHAR(25) NULL,
  category ENUM('duka','minimart','pharmacy','hardware','liquor','restaurant','other') NOT NULL DEFAULT 'other',
  location_text VARCHAR(150) NOT NULL,
  latitude DECIMAL(10,7) NULL,
  longitude DECIMAL(10,7) NULL,
  territory_id INT UNSIGNED NULL,
  status ENUM('new','contacted','demo_booked','demo_done','proposal_sent','negotiation','won','lost') NOT NULL DEFAULT 'new',
  lost_reason ENUM('price','competitor','no_need','unreachable','timing','other') NULL,
  estimated_value_cents INT UNSIGNED NULL,
  source ENUM('field','referral','inbound','campaign') NOT NULL DEFAULT 'field',
  dukapos_activated TINYINT(1) NOT NULL DEFAULT 0,
  flyer_left TINYINT(1) NOT NULL DEFAULT 0,
  etims_interest TINYINT(1) NOT NULL DEFAULT 0,
  shift_state ENUM('on_duty','before_clock_in','after_clock_out') NOT NULL DEFAULT 'on_duty',
  assigned_to INT UNSIGNED NOT NULL,
  created_by INT UNSIGNED NOT NULL,
  next_follow_up DATE NULL,
  notes TEXT NULL,
  client_request_id CHAR(36) NULL UNIQUE,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_leads_territory FOREIGN KEY (territory_id) REFERENCES territories(id) ON DELETE SET NULL,
  CONSTRAINT fk_leads_assigned FOREIGN KEY (assigned_to) REFERENCES users(id),
  CONSTRAINT fk_leads_creator FOREIGN KEY (created_by) REFERENCES users(id),
  INDEX idx_leads_owner_status_followup (assigned_to, status, next_follow_up),
  INDEX idx_leads_phone (phone),
  INDEX idx_leads_territory (territory_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE lead_activities (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  lead_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  type ENUM('visit','call','whatsapp','email','demo','note') NOT NULL,
  outcome ENUM('no_interest','interested','callback','demo_booked','closed','other') NOT NULL DEFAULT 'other',
  notes TEXT NULL,
  next_step VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_activities_lead FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE CASCADE,
  CONSTRAINT fk_activities_user FOREIGN KEY (user_id) REFERENCES users(id),
  INDEX idx_activities_lead_created (lead_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE visits (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  lead_id INT UNSIGNED NULL,
  business_name VARCHAR(150) NOT NULL,
  latitude DECIMAL(10,7) NULL,
  longitude DECIMAL(10,7) NULL,
  gps_accuracy_m INT UNSIGNED NULL,
  check_in_time DATETIME NOT NULL,
  check_out_time DATETIME NULL,
  duration_minutes INT UNSIGNED NULL,
  geofence_status ENUM('verified','unverified','no_location') NOT NULL DEFAULT 'no_location',
  distance_metres INT UNSIGNED NULL,
  shift_state ENUM('on_duty','before_clock_in','after_clock_out') NOT NULL DEFAULT 'on_duty',
  notes TEXT NULL,
  client_request_id CHAR(36) NULL UNIQUE,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_visits_user FOREIGN KEY (user_id) REFERENCES users(id),
  CONSTRAINT fk_visits_lead FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE SET NULL,
  INDEX idx_visits_user_checkin (user_id, check_in_time),
  INDEX idx_visits_geofence (geofence_status, check_in_time)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE calls (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  lead_id INT UNSIGNED NULL,
  phone_number VARCHAR(25) NOT NULL,
  direction ENUM('outbound','inbound') NOT NULL DEFAULT 'outbound',
  call_time DATETIME NOT NULL,
  duration_seconds INT UNSIGNED NULL,
  outcome ENUM('no_answer','wrong_number','gatekeeper','spoke_decision_maker','callback_requested','demo_booked','closed','not_interested','other') NOT NULL,
  notes TEXT NULL,
  next_call_date DATE NULL,
  client_request_id CHAR(36) NULL UNIQUE,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_calls_user FOREIGN KEY (user_id) REFERENCES users(id),
  CONSTRAINT fk_calls_lead FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE SET NULL,
  INDEX idx_calls_user_time (user_id, call_time),
  INDEX idx_calls_next_date (next_call_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE accounts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  lead_id INT UNSIGNED NULL,
  business_name VARCHAR(150) NOT NULL,
  contact_person VARCHAR(100) NULL,
  phone VARCHAR(25) NULL,
  product VARCHAR(100) NOT NULL,
  plan ENUM('basic','pro','ultimate','custom') NOT NULL DEFAULT 'basic',
  monthly_fee_cents INT UNSIGNED NOT NULL DEFAULT 0,
  start_date DATE NOT NULL,
  renewal_date DATE NULL,
  status ENUM('active','past_due','churned') NOT NULL DEFAULT 'active',
  mpesa_connected TINYINT(1) NOT NULL DEFAULT 0,
  products_listed INT UNSIGNED NOT NULL DEFAULT 0,
  etims_enabled TINYINT(1) NOT NULL DEFAULT 0,
  branches_count INT UNSIGNED NOT NULL DEFAULT 1,
  assigned_to INT UNSIGNED NOT NULL,
  notes TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_accounts_lead FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE SET NULL,
  CONSTRAINT fk_accounts_owner FOREIGN KEY (assigned_to) REFERENCES users(id),
  INDEX idx_accounts_status_renewal (status, renewal_date),
  INDEX idx_accounts_owner (assigned_to)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE attendance (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  work_date DATE NOT NULL,
  clock_in_time DATETIME NULL,
  clock_in_lat DECIMAL(10,7) NULL,
  clock_in_lng DECIMAL(10,7) NULL,
  clock_in_accuracy_m INT UNSIGNED NULL,
  clock_in_address VARCHAR(255) NULL,
  planned_task TEXT NULL,
  target_visits INT UNSIGNED NOT NULL DEFAULT 0,
  expected_end_time DATETIME NULL,
  clock_out_time DATETIME NULL,
  clock_out_lat DECIMAL(10,7) NULL,
  clock_out_lng DECIMAL(10,7) NULL,
  clock_out_address VARCHAR(255) NULL,
  clock_out_accuracy_m INT UNSIGNED NULL,
  clock_out_note TEXT NULL,
  is_locked TINYINT(1) NOT NULL DEFAULT 0,
  visits_logged INT UNSIGNED NOT NULL DEFAULT 0,
  status ENUM('present','leave','absent','half_day') NOT NULL DEFAULT 'present',
  notes TEXT NULL,
  UNIQUE KEY uq_attendance_user_date (user_id, work_date),
  INDEX idx_attendance_date_status (work_date, status),
  CONSTRAINT fk_attendance_user FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE holidays (
  holiday_date DATE PRIMARY KEY,
  name VARCHAR(120) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE leave_requests (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  type ENUM('annual','sick','compassionate','maternity','paternity','unpaid') NOT NULL,
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  days_requested INT UNSIGNED NOT NULL,
  reason TEXT NOT NULL,
  status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  reviewed_by INT UNSIGNED NULL,
  reviewed_at DATETIME NULL,
  review_comment TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_leave_user FOREIGN KEY (user_id) REFERENCES users(id),
  CONSTRAINT fk_leave_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_leave_status (status, start_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE leave_balances (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  year YEAR NOT NULL,
  annual_entitlement INT UNSIGNED NOT NULL DEFAULT 21,
  annual_used INT UNSIGNED NOT NULL DEFAULT 0,
  sick_entitlement INT UNSIGNED NOT NULL DEFAULT 14,
  sick_used INT UNSIGNED NOT NULL DEFAULT 0,
  compassionate_entitlement INT UNSIGNED NOT NULL DEFAULT 7,
  compassionate_used INT UNSIGNED NOT NULL DEFAULT 0,
  maternity_entitlement INT UNSIGNED NOT NULL DEFAULT 90,
  maternity_used INT UNSIGNED NOT NULL DEFAULT 0,
  paternity_entitlement INT UNSIGNED NOT NULL DEFAULT 14,
  paternity_used INT UNSIGNED NOT NULL DEFAULT 0,
  UNIQUE KEY uq_leave_balance_user_year (user_id, year),
  CONSTRAINT fk_leave_balance_user FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tasks (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  title VARCHAR(200) NOT NULL,
  description TEXT NULL,
  due_date DATE NOT NULL,
  status ENUM('open','done') NOT NULL DEFAULT 'open',
  created_by INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_tasks_user FOREIGN KEY (user_id) REFERENCES users(id),
  CONSTRAINT fk_tasks_creator FOREIGN KEY (created_by) REFERENCES users(id),
  INDEX idx_tasks_user_status_due (user_id, status, due_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE targets (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  month DATE NOT NULL,
  target_visits INT UNSIGNED NOT NULL DEFAULT 0,
  target_new_leads INT UNSIGNED NOT NULL DEFAULT 0,
  target_calls INT UNSIGNED NOT NULL DEFAULT 0,
  target_won INT UNSIGNED NOT NULL DEFAULT 0,
  UNIQUE KEY uq_targets_user_month (user_id, month),
  CONSTRAINT fk_targets_user FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE activity_points (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  action VARCHAR(50) NOT NULL,
  points INT NOT NULL,
  reference_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_points_dedupe (user_id, action, reference_id),
  CONSTRAINT fk_points_user FOREIGN KEY (user_id) REFERENCES users(id),
  INDEX idx_points_user_date (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE integrity_flags (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  entity_type VARCHAR(40) NOT NULL,
  entity_id INT UNSIGNED NOT NULL,
  flag_type VARCHAR(60) NOT NULL,
  severity ENUM('amber','red') NOT NULL DEFAULT 'amber',
  details TEXT NULL,
  status ENUM('open','resolved','dismissed') NOT NULL DEFAULT 'open',
  reviewed_by INT UNSIGNED NULL,
  reviewed_at DATETIME NULL,
  resolution_note TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_flags_user FOREIGN KEY (user_id) REFERENCES users(id),
  CONSTRAINT fk_flags_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_flags_status_severity (status, severity, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE audit_log (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  actor_user_id INT UNSIGNED NULL,
  action VARCHAR(80) NOT NULL,
  entity_type VARCHAR(50) NOT NULL,
  entity_id INT UNSIGNED NULL,
  before_json JSON NULL,
  after_json JSON NULL,
  ip_address VARCHAR(45) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_audit_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_audit_entity (entity_type, entity_id),
  INDEX idx_audit_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE login_attempts (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(150) NOT NULL,
  ip_address VARCHAR(45) NOT NULL,
  succeeded TINYINT(1) NOT NULL DEFAULT 0,
  attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_login_email_time (email, attempted_at),
  INDEX idx_login_ip_time (ip_address, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE password_resets (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL UNIQUE,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_pwreset_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE settings (
  `key` VARCHAR(50) PRIMARY KEY,
  `value` VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE email_templates (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `key` VARCHAR(50) NOT NULL UNIQUE,
  name VARCHAR(100) NOT NULL,
  subject VARCHAR(255) NOT NULL,
  body_html TEXT NOT NULL,
  body_text TEXT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE email_log (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  recipient_email VARCHAR(150) NOT NULL,
  recipient_user_id INT UNSIGNED NULL,
  cc_email VARCHAR(150) NULL,
  subject VARCHAR(255) NOT NULL,
  body_preview TEXT NULL,
  template_key VARCHAR(50) NULL,
  entity_type VARCHAR(50) NULL,
  entity_id INT UNSIGNED NULL,
  status ENUM('queued','sent','failed','bounced') NOT NULL DEFAULT 'queued',
  error_message TEXT NULL,
  sent_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_emaillog_user FOREIGN KEY (recipient_user_id) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_emaillog_status_created (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE email_schedule (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  template_key VARCHAR(50) NOT NULL,
  payload_json JSON NULL,
  dedupe_key VARCHAR(120) NULL UNIQUE,
  send_at DATETIME NOT NULL,
  sent TINYINT(1) NOT NULL DEFAULT 0,
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  last_error TEXT NULL,
  related_entity_type VARCHAR(50) NULL,
  related_entity_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_emailsched_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_emailsched_due (sent, send_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE cron_runs (
  job_name VARCHAR(60) PRIMARY KEY,
  last_run_at DATETIME NOT NULL,
  last_status ENUM('ok','error') NOT NULL DEFAULT 'ok',
  last_summary VARCHAR(255) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE role_module_permissions (
  role VARCHAR(30) NOT NULL,
  module_key VARCHAR(40) NOT NULL,
  can_access TINYINT(1) NOT NULL DEFAULT 0,
  scope ENUM('own','all') NOT NULL DEFAULT 'own',
  PRIMARY KEY (role, module_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_module_overrides (
  user_id INT UNSIGNED NOT NULL,
  module_key VARCHAR(40) NOT NULL,
  can_access TINYINT(1) NOT NULL DEFAULT 0,
  scope ENUM('own','all') NOT NULL DEFAULT 'own',
  PRIMARY KEY (user_id, module_key),
  CONSTRAINT fk_umo_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO role_module_permissions (role, module_key, can_access, scope) VALUES
  ('manager','dashboard',1,'all'),('manager','leads',1,'all'),('manager','visits',1,'all'),
  ('manager','calls',1,'all'),('manager','accounts',1,'all'),('manager','targets',1,'all'),
  ('manager','integrity',1,'all'),('manager','attendance',1,'all'),('manager','leave',1,'all'),
  ('manager','tasks',1,'all'),('manager','reports',1,'all'),('manager','emails',1,'all'),
  ('manager','users',0,'own'),('manager','settings',0,'own'),
  ('rep','dashboard',1,'own'),('rep','leads',1,'own'),('rep','visits',1,'own'),
  ('rep','calls',1,'own'),('rep','accounts',1,'own'),('rep','targets',1,'own'),
  ('rep','integrity',0,'own'),('rep','attendance',1,'own'),('rep','leave',1,'own'),
  ('rep','tasks',1,'own'),('rep','reports',1,'own'),('rep','emails',0,'own'),
  ('rep','users',0,'own'),('rep','settings',0,'own'),
  ('stakeholder','dashboard',1,'all'),('stakeholder','accounts',1,'all'),('stakeholder','reports',1,'all'),
  ('stakeholder','targets',1,'all'),('stakeholder','leads',0,'all'),('stakeholder','visits',0,'all'),
  ('stakeholder','calls',0,'all'),('stakeholder','integrity',0,'all'),('stakeholder','attendance',0,'all'),
  ('stakeholder','leave',0,'all'),('stakeholder','tasks',0,'all'),('stakeholder','emails',0,'all'),
  ('stakeholder','users',0,'all'),('stakeholder','settings',0,'all');

-- Seed default settings
INSERT INTO settings (`key`, `value`) VALUES
  ('minutes_per_visit', '15'),
  ('travel_minutes_per_visit', '10'),
  ('break_minutes', '30'),
  ('geofence_radius_metres', '250'),
  ('min_visit_duration_minutes', '3'),
  ('annual_leave_days', '21'),
  ('sick_leave_days', '14'),
  ('stale_lead_days', '14'),
  ('email_daily_cap', '100'),
  ('email_from_address', 'crm@bridgapp.africa'),
  ('email_from_name', 'BridgApp CRM'),
  ('email_reply_to', 'admin@bridgapp.africa'),
  ('daily_digest_time', '08:00'),
  ('manager_summary_time', '07:30'),
  ('followup_reminder_time', '07:30'),
  ('clockin_reminder_time', '09:15'),
  ('weekly_report_time', '17:00'),
  ('target_2027_active_users', '1500'),
  ('target_2027_mrr_kes', '500000'),
  ('target_2027_mrr_stretch_kes', '1000000'),
  ('dukapos_demo_url', 'https://dukapos.africa'),
  ('clock_in_cutoff_time', '17:00'),
  ('auto_clockout_time', '17:00'),
  ('min_daily_hours', '5')
ON DUPLICATE KEY UPDATE `value` = VALUES(`value`);
