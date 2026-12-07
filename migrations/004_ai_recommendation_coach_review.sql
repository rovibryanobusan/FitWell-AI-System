-- FitWell: route AI-generated actionable recommendations through verified coach review.
-- Run this migration once in phpMyAdmin against the fitwell_db database.
-- It preserves existing ai_insights rows and does not modify workout, nutrition, or water logs.

ALTER TABLE ai_insights
  MODIFY insight_type ENUM(
    'recommendation',
    'progress_analysis',
    'plateau_alert',
    'prediction',
    'nutrition_guidance',
    'hydration_guidance'
  ) NOT NULL;

-- Older AI-generated actionable guidance was inserted as not_required.
-- Move those records into the coach-review queue so they are not shown to clients
-- until an active assigned coach approves them.
UPDATE ai_insights
SET review_status = 'pending_review',
    reviewed_by = NULL,
    reviewed_at = NULL
WHERE insight_type IN ('recommendation', 'nutrition_guidance', 'hydration_guidance')
  AND review_status = 'not_required';

CREATE TABLE IF NOT EXISTS ai_insight_review_history (
  id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  insight_id BIGINT(20) UNSIGNED NOT NULL,
  coach_id BIGINT(20) UNSIGNED DEFAULT NULL,
  action ENUM('approved', 'edited', 'dismissed') NOT NULL,
  previous_title VARCHAR(180) NOT NULL,
  previous_content TEXT NOT NULL,
  new_title VARCHAR(180) NOT NULL,
  new_content TEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_ai_insight_history_insight (insight_id, created_at),
  KEY idx_ai_insight_history_coach (coach_id, created_at),
  CONSTRAINT fk_ai_insight_history_insight
    FOREIGN KEY (insight_id) REFERENCES ai_insights(id) ON DELETE CASCADE,
  CONSTRAINT fk_ai_insight_history_coach
    FOREIGN KEY (coach_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
