-- FitWell AI-first recommendations with optional coach editing.
-- Run once after migrations 004, 005, and 006 in phpMyAdmin.
-- Existing pending AI recommendations are published to the user; no fitness logs are changed.

UPDATE ai_insights
SET review_status = 'not_required',
    reviewed_by = NULL,
    reviewed_at = NULL
WHERE review_status = 'pending_review'
  AND insight_type IN ('recommendation', 'nutrition_guidance', 'hydration_guidance');

-- Keep only the newest currently published recommendation per client and component.
-- Older records remain in ai_insights as superseded history; nothing is deleted.
UPDATE ai_insights older_ai
INNER JOIN ai_insights newer_ai
    ON newer_ai.user_id = older_ai.user_id
   AND newer_ai.insight_type = older_ai.insight_type
   AND newer_ai.id > older_ai.id
   AND newer_ai.review_status IN ('not_required', 'approved')
SET older_ai.review_status = 'superseded'
WHERE older_ai.insight_type IN ('recommendation', 'nutrition_guidance', 'hydration_guidance')
  AND older_ai.review_status IN ('not_required', 'approved');

ALTER TABLE ai_insights
  MODIFY review_status ENUM(
    'not_required',
    'pending_review',
    'approved',
    'dismissed',
    'superseded'
  ) NOT NULL DEFAULT 'not_required';
