-- FitWell migration 013: private user progress photo gallery
-- Additive migration; does not alter or delete existing user/progress records.
CREATE TABLE IF NOT EXISTS user_progress_photos (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  photo_path VARCHAR(255) NOT NULL,
  mime_type VARCHAR(40) NOT NULL,
  file_size INT UNSIGNED NOT NULL,
  caption VARCHAR(300) DEFAULT NULL,
  recorded_on DATE NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_user_progress_photos_user_date (user_id, recorded_on, id),
  CONSTRAINT fk_user_progress_photos_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
