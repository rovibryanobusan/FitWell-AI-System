-- FitWell workout plan progress tracking
-- Import this migration into the existing fitwell_db database.
USE fitwell_db;

CREATE TABLE IF NOT EXISTS coach_training_plan_progress (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  training_plan_id BIGINT UNSIGNED NOT NULL,
  coach_id BIGINT UNSIGNED NOT NULL,
  client_id BIGINT UNSIGNED NOT NULL,
  session_title VARCHAR(160) NOT NULL,
  completed_on DATE NOT NULL,
  duration_minutes SMALLINT UNSIGNED NULL,
  difficulty ENUM('easy','moderate','hard') NULL,
  feedback TEXT NULL,
  coach_review_status ENUM('new','reviewed') NOT NULL DEFAULT 'new',
  reviewed_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_plan_progress_client_date (client_id, completed_on, id),
  KEY idx_plan_progress_coach_review (coach_id, coach_review_status, completed_on),
  KEY idx_plan_progress_plan_date (training_plan_id, completed_on),
  CONSTRAINT fk_plan_progress_plan
    FOREIGN KEY (training_plan_id) REFERENCES coach_training_plans(id) ON DELETE CASCADE,
  CONSTRAINT fk_plan_progress_coach
    FOREIGN KEY (coach_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_plan_progress_client
    FOREIGN KEY (client_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
