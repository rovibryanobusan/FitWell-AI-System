-- FitWell Coach AI Client Summaries and Alerts
-- Import after migrations 002 through 009, using the existing fitwell_db database.
-- Safe to rerun. This creates a separate history table and does not modify client logs.

USE fitwell_db;

CREATE TABLE IF NOT EXISTS coach_ai_client_summaries (
  id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  coach_id BIGINT(20) UNSIGNED NOT NULL,
  client_id BIGINT(20) UNSIGNED NOT NULL,
  summary_json MEDIUMTEXT NOT NULL,
  alerts_json MEDIUMTEXT NOT NULL,
  metrics_json MEDIUMTEXT NOT NULL,
  client_authorization_confirmed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_coach_ai_summaries_coach_created (coach_id, created_at),
  KEY idx_coach_ai_summaries_client_created (client_id, created_at),
  CONSTRAINT fk_coach_ai_summaries_coach FOREIGN KEY (coach_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_coach_ai_summaries_client FOREIGN KEY (client_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
