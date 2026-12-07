-- FitWell Coach Dashboard migration for MySQL/MariaDB.
-- Import this in phpMyAdmin after selecting/importing the existing fitwell_db schema.
-- Safe to rerun: tables are created only if absent.
USE fitwell_db;

CREATE TABLE IF NOT EXISTS coach_training_plans (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  coach_id BIGINT UNSIGNED NOT NULL,
  client_id BIGINT UNSIGNED NOT NULL,
  title VARCHAR(160) NOT NULL,
  goal VARCHAR(255) NOT NULL,
  plan_details TEXT NOT NULL,
  start_date DATE NOT NULL,
  end_date DATE NULL,
  status ENUM('draft','active','completed','archived') NOT NULL DEFAULT 'draft',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_training_plans_coach_status (coach_id, status, created_at),
  KEY idx_training_plans_client_status (client_id, status),
  CONSTRAINT fk_training_plans_coach FOREIGN KEY (coach_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_training_plans_client FOREIGN KEY (client_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS coach_assignment_audit_logs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  assignment_id BIGINT UNSIGNED NOT NULL,
  reviewer_id BIGINT UNSIGNED NULL,
  previous_status ENUM('pending','active','inactive') NULL,
  new_status ENUM('pending','active','inactive') NOT NULL,
  decision_note VARCHAR(1000) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_assignment_audit_assignment (assignment_id),
  KEY idx_assignment_audit_reviewer (reviewer_id),
  CONSTRAINT fk_assignment_audit_assignment FOREIGN KEY (assignment_id) REFERENCES coach_client_assignments(id) ON DELETE CASCADE,
  CONSTRAINT fk_assignment_audit_reviewer FOREIGN KEY (reviewer_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
