-- FitWell: ensure coach-controlled AI recommendation approval statuses exist.
-- Safe for existing published recommendations: no existing ai_insights rows are updated.
ALTER TABLE ai_insights
  MODIFY review_status ENUM(
    'not_required',
    'pending_review',
    'approved',
    'dismissed',
    'superseded'
  ) NOT NULL DEFAULT 'not_required';

CREATE TABLE IF NOT EXISTS ai_insight_review_history (
  id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  insight_id BIGINT(20) UNSIGNED NOT NULL,
  coach_id BIGINT(20) UNSIGNED DEFAULT NULL,
  action ENUM('approved','edited','dismissed') NOT NULL,
  previous_title VARCHAR(180) NOT NULL,
  previous_content TEXT NOT NULL,
  new_title VARCHAR(180) NOT NULL,
  new_content TEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_ai_insight_history_insight (insight_id, created_at),
  KEY idx_ai_insight_history_coach (coach_id, created_at),
  CONSTRAINT fk_ai_insight_history_insight FOREIGN KEY (insight_id) REFERENCES ai_insights(id) ON DELETE CASCADE,
  CONSTRAINT fk_ai_insight_history_coach FOREIGN KEY (coach_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
