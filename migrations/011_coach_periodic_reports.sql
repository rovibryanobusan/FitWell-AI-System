-- FitWell Coach AI-assisted weekly and monthly reports.
-- Import after migration 010 in the existing fitwell_db database.
-- This creates a separate report-history table; client logs and existing summaries are unchanged.

USE fitwell_db;

CREATE TABLE IF NOT EXISTS coach_ai_periodic_reports (
  id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  coach_id BIGINT(20) UNSIGNED NOT NULL,
  client_id BIGINT(20) UNSIGNED NOT NULL,
  period_type ENUM('weekly','monthly') NOT NULL,
  period_label VARCHAR(80) NOT NULL,
  period_start DATE NOT NULL,
  period_end DATE NOT NULL,
  summary_json MEDIUMTEXT NOT NULL,
  alerts_json MEDIUMTEXT NOT NULL,
  metrics_json MEDIUMTEXT NOT NULL,
  client_authorization_confirmed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_coach_periodic_reports_coach_created (coach_id, created_at),
  KEY idx_coach_periodic_reports_client_period (client_id, period_type, period_start, period_end),
  CONSTRAINT fk_coach_periodic_reports_coach FOREIGN KEY (coach_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_coach_periodic_reports_client FOREIGN KEY (client_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
