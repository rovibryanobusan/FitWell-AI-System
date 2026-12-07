-- FitWell Clean Testing Reset v1.0
-- Database: fitwell_db (confirmed in config/database.php)
--
-- PURPOSE:
--   Remove test/activity data while preserving every registered user account.
--
-- PRESERVED:
--   users                  - all registered users and login credentials
--   coach_verifications   - verification status and credential references
--   nutrition_food_catalog
--   exercise_catalog_overrides
--   subscription_plans
--   system_settings
--
-- CLEARED:
--   Fitness profiles and activity logs, AI-generated records, coach/client
--   assignments, training plans/progress, user subscriptions, and audit logs.
--
-- SAFETY:
--   1. Export/backup fitwell_db in phpMyAdmin before running this script.
--   2. Confirm the selected database is fitwell_db.
--   3. This script uses DELETE only. It does not DROP tables or DELETE users.
--   4. Coach verification records are preserved, but their audit history is cleared.
--   5. Credential files in private uploads are not deleted.
--
-- Run once from phpMyAdmin > fitwell_db > SQL.

USE fitwell_db;

START TRANSACTION;

-- Remove dependent/child records first.
DELETE FROM ai_adaptation_run_items;
DELETE FROM ai_insight_review_history;
DELETE FROM exercise_performance_logs;
DELETE FROM coach_training_plan_progress;
DELETE FROM coach_assignment_audit_logs;
DELETE FROM coach_verification_audit_logs;

-- Remove generated AI records and coach reports.
DELETE FROM ai_adaptation_runs;
DELETE FROM ai_insights;
DELETE FROM coach_ai_client_summaries;
DELETE FROM coach_ai_periodic_reports;

-- Remove coaching relationships and plans.
DELETE FROM coach_training_plans;
DELETE FROM coach_client_assignments;

-- Remove user activity and profile data, but retain users.
DELETE FROM workout_logs;
DELETE FROM nutrition_logs;
DELETE FROM water_logs;
DELETE FROM progress_records;
DELETE FROM daily_checkins;
DELETE FROM fitness_profiles;

-- Remove test subscription assignments, but retain subscription plan definitions.
DELETE FROM user_subscriptions;

-- Clear administrator activity history, but retain system settings.
DELETE FROM admin_action_audit_logs;

COMMIT;

-- Verification: the first result should be zero for all cleared tables.
SELECT 'users (PRESERVED)' AS table_name, COUNT(*) AS remaining_rows FROM users
UNION ALL SELECT 'coach_verifications (PRESERVED)', COUNT(*) FROM coach_verifications
UNION ALL SELECT 'fitness_profiles (CLEARED)', COUNT(*) FROM fitness_profiles
UNION ALL SELECT 'workout_logs (CLEARED)', COUNT(*) FROM workout_logs
UNION ALL SELECT 'nutrition_logs (CLEARED)', COUNT(*) FROM nutrition_logs
UNION ALL SELECT 'water_logs (CLEARED)', COUNT(*) FROM water_logs
UNION ALL SELECT 'progress_records (CLEARED)', COUNT(*) FROM progress_records
UNION ALL SELECT 'daily_checkins (CLEARED)', COUNT(*) FROM daily_checkins
UNION ALL SELECT 'exercise_performance_logs (CLEARED)', COUNT(*) FROM exercise_performance_logs
UNION ALL SELECT 'ai_insights (CLEARED)', COUNT(*) FROM ai_insights
UNION ALL SELECT 'coach_client_assignments (CLEARED)', COUNT(*) FROM coach_client_assignments
UNION ALL SELECT 'coach_training_plans (CLEARED)', COUNT(*) FROM coach_training_plans
UNION ALL SELECT 'coach_training_plan_progress (CLEARED)', COUNT(*) FROM coach_training_plan_progress
UNION ALL SELECT 'coach_ai_client_summaries (CLEARED)', COUNT(*) FROM coach_ai_client_summaries
UNION ALL SELECT 'coach_ai_periodic_reports (CLEARED)', COUNT(*) FROM coach_ai_periodic_reports
UNION ALL SELECT 'user_subscriptions (CLEARED)', COUNT(*) FROM user_subscriptions
UNION ALL SELECT 'admin_action_audit_logs (CLEARED)', COUNT(*) FROM admin_action_audit_logs;
