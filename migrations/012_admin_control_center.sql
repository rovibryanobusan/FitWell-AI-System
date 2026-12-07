-- FitWell Administrator Control Center
-- Import into fitwell_db after migrations 002-011.
-- Safe to run more than once. Existing fitness records are not modified.

USE fitwell_db;

CREATE TABLE IF NOT EXISTS system_settings (
  setting_key VARCHAR(80) NOT NULL,
  setting_value TEXT NOT NULL,
  updated_by BIGINT(20) UNSIGNED DEFAULT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (setting_key),
  KEY idx_system_settings_updated_by (updated_by),
  CONSTRAINT fk_system_settings_admin FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS subscription_plans (
  id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  plan_name VARCHAR(120) NOT NULL,
  description VARCHAR(500) DEFAULT NULL,
  price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  billing_cycle ENUM('weekly','monthly','yearly','one_time') NOT NULL DEFAULT 'monthly',
  features_text TEXT DEFAULT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_by BIGINT(20) UNSIGNED DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_subscription_plans_active (is_active),
  CONSTRAINT fk_subscription_plans_admin FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_subscriptions (
  id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT(20) UNSIGNED NOT NULL,
  plan_id BIGINT(20) UNSIGNED NOT NULL,
  status ENUM('trial','active','past_due','cancelled','expired') NOT NULL DEFAULT 'active',
  start_date DATE NOT NULL,
  end_date DATE DEFAULT NULL,
  admin_notes VARCHAR(1000) DEFAULT NULL,
  created_by BIGINT(20) UNSIGNED DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_user_subscriptions_user_status (user_id, status),
  KEY idx_user_subscriptions_plan (plan_id),
  CONSTRAINT fk_user_subscriptions_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_user_subscriptions_plan FOREIGN KEY (plan_id) REFERENCES subscription_plans(id),
  CONSTRAINT fk_user_subscriptions_admin FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nutrition_food_catalog (
  id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  food_name VARCHAR(180) NOT NULL,
  serving_size VARCHAR(100) NOT NULL,
  category VARCHAR(80) DEFAULT NULL,
  calories DECIMAL(8,2) DEFAULT NULL,
  protein_g DECIMAL(8,2) DEFAULT NULL,
  carbohydrates_g DECIMAL(8,2) DEFAULT NULL,
  fats_g DECIMAL(8,2) DEFAULT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_by BIGINT(20) UNSIGNED DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_food_catalog_active_name (is_active, food_name),
  CONSTRAINT fk_food_catalog_admin FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS exercise_catalog_overrides (
  exercise_id VARCHAR(120) NOT NULL,
  is_enabled TINYINT(1) NOT NULL DEFAULT 1,
  admin_note VARCHAR(500) DEFAULT NULL,
  updated_by BIGINT(20) UNSIGNED DEFAULT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (exercise_id),
  KEY idx_exercise_override_enabled (is_enabled),
  CONSTRAINT fk_exercise_override_admin FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admin_action_audit_logs (
  id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  admin_id BIGINT(20) UNSIGNED DEFAULT NULL,
  action_type VARCHAR(80) NOT NULL,
  target_type VARCHAR(80) NOT NULL,
  target_id BIGINT(20) UNSIGNED DEFAULT NULL,
  description VARCHAR(1000) NOT NULL,
  metadata_json TEXT DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_admin_audit_created (created_at),
  KEY idx_admin_audit_admin (admin_id),
  KEY idx_admin_audit_target (target_type, target_id),
  CONSTRAINT fk_admin_audit_admin FOREIGN KEY (admin_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO system_settings (setting_key, setting_value) VALUES
  ('site_name', 'FitWell'),
  ('registration_enabled', '1'),
  ('ai_enabled', '1'),
  ('ai_generation_limit_per_hour', '3');

-- A starter plan is included for local demonstration. It does not process payments.
INSERT INTO subscription_plans (plan_name, description, price, billing_cycle, features_text, is_active)
SELECT 'Demo Basic', 'Local demonstration plan. No payment is collected.', 0.00, 'monthly', 'Fitness profile|Workout logging|Nutrition and water tracking|Progress tracking', 1
WHERE NOT EXISTS (SELECT 1 FROM subscription_plans WHERE plan_name = 'Demo Basic');
