-- FitWell AI V4: exercise-by-exercise performance tracking for cautious workout progression.
-- Run once after migrations 004, 005, 006, and 007 in the fitwell_db database.
-- Existing workout_logs, training plans, and AI recommendations remain unchanged.

CREATE TABLE IF NOT EXISTS exercise_performance_logs (
  id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT(20) UNSIGNED NOT NULL,
  source_insight_id BIGINT(20) UNSIGNED DEFAULT NULL,
  log_date DATE NOT NULL,
  session_label VARCHAR(80) NOT NULL,
  catalog_id VARCHAR(100) NOT NULL,
  exercise_name VARCHAR(150) NOT NULL,
  completion_status ENUM('completed','partial','skipped') NOT NULL,
  planned_sets TINYINT(3) UNSIGNED DEFAULT NULL,
  planned_reps VARCHAR(50) DEFAULT NULL,
  actual_sets TINYINT(3) UNSIGNED DEFAULT NULL,
  actual_reps VARCHAR(50) DEFAULT NULL,
  weight_kg DECIMAL(7,2) DEFAULT NULL,
  effort ENUM('easy','moderate','hard') DEFAULT NULL,
  notes VARCHAR(500) DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_exercise_performance_user_date (user_id, log_date, id),
  KEY idx_exercise_performance_user_catalog (user_id, catalog_id, log_date),
  KEY idx_exercise_performance_source (source_insight_id),
  CONSTRAINT fk_exercise_performance_user
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_exercise_performance_insight
    FOREIGN KEY (source_insight_id) REFERENCES ai_insights(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
