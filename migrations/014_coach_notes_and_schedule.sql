-- Coach-only notes and scheduling. Additive migration; existing records are untouched.
CREATE TABLE IF NOT EXISTS coach_client_notes (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  coach_id BIGINT UNSIGNED NOT NULL,
  client_id BIGINT UNSIGNED NOT NULL,
  note_date DATE NOT NULL,
  title VARCHAR(160) NOT NULL,
  body TEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_coach_notes_owner_date (coach_id, note_date),
  KEY idx_coach_notes_client (coach_id, client_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS coach_schedule_events (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  coach_id BIGINT UNSIGNED NOT NULL,
  client_id BIGINT UNSIGNED DEFAULT NULL,
  title VARCHAR(160) NOT NULL,
  session_date DATE NOT NULL,
  start_time TIME NOT NULL,
  end_time TIME NOT NULL,
  location VARCHAR(500) DEFAULT NULL,
  details TEXT DEFAULT NULL,
  status ENUM('scheduled','cancelled','completed') NOT NULL DEFAULT 'scheduled',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_coach_schedule_owner_date (coach_id, session_date, status),
  KEY idx_coach_schedule_client (coach_id, client_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
