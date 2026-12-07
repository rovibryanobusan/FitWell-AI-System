-- FitWell AI Core V2: adaptive review history and recommendation version lifecycle.
-- Run once after migrations 004 and 005 against the fitwell_db database.
-- Existing logs and existing AI insights are preserved.

ALTER TABLE ai_insights
  MODIFY review_status ENUM(
    'not_required',
    'pending_review',
    'approved',
    'dismissed',
    'superseded'
  ) NOT NULL DEFAULT 'pending_review';

CREATE TABLE IF NOT EXISTS ai_adaptation_runs (
  id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT(20) UNSIGNED NOT NULL,
  decision ENUM('adjust','maintain','insufficient_data') NOT NULL,
  summary TEXT NOT NULL,
  evidence_json LONGTEXT NOT NULL,
  items_created TINYINT(3) UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_ai_adaptation_user_created (user_id, created_at),
  CONSTRAINT fk_ai_adaptation_runs_user
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ai_adaptation_run_items (
  run_id BIGINT(20) UNSIGNED NOT NULL,
  insight_id BIGINT(20) UNSIGNED NOT NULL,
  component ENUM('workout','nutrition','hydration','progress') NOT NULL,
  PRIMARY KEY (run_id, insight_id),
  UNIQUE KEY uq_ai_adaptation_insight (insight_id),
  KEY idx_ai_adaptation_component (component),
  CONSTRAINT fk_ai_adaptation_items_run
    FOREIGN KEY (run_id) REFERENCES ai_adaptation_runs(id) ON DELETE CASCADE,
  CONSTRAINT fk_ai_adaptation_items_insight
    FOREIGN KEY (insight_id) REFERENCES ai_insights(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
