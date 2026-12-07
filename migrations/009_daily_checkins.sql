-- FitWell Daily Check-ins V5
-- Run once after migration 008. Existing logs and AI recommendations remain unchanged.

CREATE TABLE IF NOT EXISTS daily_checkins (
  id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT(20) UNSIGNED NOT NULL,
  checkin_date DATE NOT NULL,
  workout_status ENUM('completed','partial','missed','rest_day','not_scheduled') NOT NULL,
  nutrition_status ENUM('on_track','partly','missed','not_tracked') NOT NULL DEFAULT 'not_tracked',
  hydration_status ENUM('on_track','partly','missed','not_tracked') NOT NULL DEFAULT 'not_tracked',
  energy_level ENUM('low','normal','high') NOT NULL DEFAULT 'normal',
  recovery_status ENUM('fine','mild_soreness','high_soreness','unwell') NOT NULL DEFAULT 'fine',
  miss_reason ENUM('not_applicable','busy','low_energy','soreness','unwell','no_equipment','forgot','other') NOT NULL DEFAULT 'not_applicable',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_daily_checkins_user_date (user_id, checkin_date),
  KEY idx_daily_checkins_user_date (user_id, checkin_date),
  CONSTRAINT fk_daily_checkins_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
