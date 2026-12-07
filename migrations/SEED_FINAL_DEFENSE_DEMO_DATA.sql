-- FitWell final-defense demo dataset (synthetic data only)
-- Database: fitwell_db
-- Creates a dedicated demo client and assigns it to the coach currently assigned to test@gmail.com.
-- Does NOT insert demo records into the real test@gmail.com account.
-- Run this only on your LOCAL / DEMO database after migrations 008, 009, 010 and 011 are installed.
-- Demo client login: fitwell.finaldemo@example.test
-- Demo client password: FitWellDemo#2026
-- All dates are anchored to the date this script is first run.

USE fitwell_db;

SET @source_client_id := (
  SELECT id
  FROM users
  WHERE LOWER(email) = 'test@gmail.com'
    AND role = 'fitness_user'
    AND account_status = 'active'
  ORDER BY id DESC
  LIMIT 1
);

SET @demo_coach_id := (
  SELECT cca.coach_id
  FROM coach_client_assignments cca
  INNER JOIN users c ON c.id = cca.coach_id
  WHERE cca.client_id = @source_client_id
    AND cca.status = 'active'
    AND c.role = 'coach'
    AND c.account_status = 'active'
  ORDER BY cca.updated_at DESC, cca.id DESC
  LIMIT 1
);

-- Preflight: this must say READY before proceeding.
SELECT
  CASE
    WHEN @source_client_id IS NULL THEN 'STOP: active source client test@gmail.com was not found.'
    WHEN @demo_coach_id IS NULL THEN 'STOP: no active coach assignment was found for test@gmail.com.'
    ELSE 'READY: dedicated demo account can be created and assigned.'
  END AS preflight_status,
  @source_client_id AS source_client_id,
  @demo_coach_id AS coach_id;

-- Create a separate, clearly named demo account; never seed the real test@gmail.com client.
INSERT INTO users
  (full_name, birth_date, email, password_hash, role, account_status, email_verified_at)
SELECT
  'FitWell Final Defense Demo Client',
  '2004-06-15',
  'fitwell.finaldemo@example.test',
  '$2y$12$2.1LoVE2DxudbDV0ER/uZutDfYFzDAJ0FGL2VIWE2XIWN/cbPCgNG',
  'fitness_user',
  'active',
  NOW()
WHERE @demo_coach_id IS NOT NULL
  AND NOT EXISTS (
    SELECT 1 FROM users WHERE email = 'fitwell.finaldemo@example.test'
  );

SET @demo_client_id := (
  SELECT id FROM users
  WHERE email = 'fitwell.finaldemo@example.test'
    AND full_name = 'FitWell Final Defense Demo Client'
    AND role = 'fitness_user'
    AND @demo_coach_id IS NOT NULL
  LIMIT 1
);

-- Associate the demo client with the verified coach who already manages the test client.
INSERT INTO coach_client_assignments (coach_id, client_id, assigned_by, status)
SELECT @demo_coach_id, @demo_client_id, @demo_coach_id, 'active'
WHERE @demo_coach_id IS NOT NULL AND @demo_client_id IS NOT NULL
ON DUPLICATE KEY UPDATE status = 'active';

-- Create a realistic but fictional fitness profile for the demonstration account.
INSERT INTO fitness_profiles
  (user_id, fitness_goal, activity_level, available_equipment, preferred_workout_days, preferred_session_minutes, height_cm)
SELECT
  @demo_client_id,
  'Build strength',
  'moderately_active',
  'Bodyweight, dumbbells, resistance bands',
  3,
  45,
  170.00
WHERE @demo_client_id IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM fitness_profiles WHERE user_id = @demo_client_id);

-- Fix one anchor date on the first run so re-running this file does not shift the sample window.
SET @demo_marker := 'SYNTHETIC DEMO DATA - FINAL DEFENSE ONLY - NOT REAL CLIENT ACTIVITY';
SET @demo_anchor_date := COALESCE(
  (SELECT MAX(workout_date) FROM workout_logs WHERE user_id = @demo_client_id AND notes = @demo_marker),
  CURDATE()
);

-- Five workout sessions: three in the current rolling 7-day window, two in the preceding window.
INSERT INTO workout_logs
  (user_id, workout_date, exercise_name, sets_count, reps_per_set, duration_minutes, difficulty, notes)
SELECT @demo_client_id, DATE_SUB(@demo_anchor_date, INTERVAL 0 DAY), 'Full Body Strength (DEMO)', 5, '8-12', 45, 'moderate', @demo_marker
WHERE @demo_client_id IS NOT NULL AND NOT EXISTS (
  SELECT 1 FROM workout_logs WHERE user_id=@demo_client_id AND workout_date=DATE_SUB(@demo_anchor_date, INTERVAL 0 DAY) AND exercise_name='Full Body Strength (DEMO)' AND notes=@demo_marker
);

INSERT INTO workout_logs
  (user_id, workout_date, exercise_name, sets_count, reps_per_set, duration_minutes, difficulty, notes)
SELECT @demo_client_id, DATE_SUB(@demo_anchor_date, INTERVAL 2 DAY), 'Upper Body Strength (DEMO)', 4, '10-12', 40, 'moderate', @demo_marker
WHERE @demo_client_id IS NOT NULL AND NOT EXISTS (
  SELECT 1 FROM workout_logs WHERE user_id=@demo_client_id AND workout_date=DATE_SUB(@demo_anchor_date, INTERVAL 2 DAY) AND exercise_name='Upper Body Strength (DEMO)' AND notes=@demo_marker
);

INSERT INTO workout_logs
  (user_id, workout_date, exercise_name, sets_count, reps_per_set, duration_minutes, difficulty, notes)
SELECT @demo_client_id, DATE_SUB(@demo_anchor_date, INTERVAL 4 DAY), 'Lower Body Strength (DEMO)', 4, '10-12', 35, 'moderate', @demo_marker
WHERE @demo_client_id IS NOT NULL AND NOT EXISTS (
  SELECT 1 FROM workout_logs WHERE user_id=@demo_client_id AND workout_date=DATE_SUB(@demo_anchor_date, INTERVAL 4 DAY) AND exercise_name='Lower Body Strength (DEMO)' AND notes=@demo_marker
);

INSERT INTO workout_logs
  (user_id, workout_date, exercise_name, sets_count, reps_per_set, duration_minutes, difficulty, notes)
SELECT @demo_client_id, DATE_SUB(@demo_anchor_date, INTERVAL 7 DAY), 'Full Body Strength (DEMO)', 4, '8-10', 40, 'moderate', @demo_marker
WHERE @demo_client_id IS NOT NULL AND NOT EXISTS (
  SELECT 1 FROM workout_logs WHERE user_id=@demo_client_id AND workout_date=DATE_SUB(@demo_anchor_date, INTERVAL 7 DAY) AND exercise_name='Full Body Strength (DEMO)' AND notes=@demo_marker
);

INSERT INTO workout_logs
  (user_id, workout_date, exercise_name, sets_count, reps_per_set, duration_minutes, difficulty, notes)
SELECT @demo_client_id, DATE_SUB(@demo_anchor_date, INTERVAL 9 DAY), 'Upper Body Strength (DEMO)', 4, '8-10', 30, 'easy', @demo_marker
WHERE @demo_client_id IS NOT NULL AND NOT EXISTS (
  SELECT 1 FROM workout_logs WHERE user_id=@demo_client_id AND workout_date=DATE_SUB(@demo_anchor_date, INTERVAL 9 DAY) AND exercise_name='Upper Body Strength (DEMO)' AND notes=@demo_marker
);

-- Exercise performance: repeated push-up entries span 21 days; additional exercises support weekly comparisons.
INSERT INTO exercise_performance_logs
  (user_id, source_insight_id, log_date, session_label, catalog_id, exercise_name, completion_status, planned_sets, planned_reps, actual_sets, actual_reps, weight_kg, effort, notes)
SELECT @demo_client_id, NULL, DATE_SUB(@demo_anchor_date, INTERVAL 0 DAY), 'Strength A (DEMO)', 'demo_push_up', 'Push-up (DEMO)', 'completed', 3, '10', 3, '10', NULL, 'moderate', @demo_marker
WHERE @demo_client_id IS NOT NULL AND NOT EXISTS (
  SELECT 1 FROM exercise_performance_logs WHERE user_id=@demo_client_id AND log_date=DATE_SUB(@demo_anchor_date, INTERVAL 0 DAY) AND catalog_id='demo_push_up' AND notes=@demo_marker
);

INSERT INTO exercise_performance_logs
  (user_id, source_insight_id, log_date, session_label, catalog_id, exercise_name, completion_status, planned_sets, planned_reps, actual_sets, actual_reps, weight_kg, effort, notes)
SELECT @demo_client_id, NULL, DATE_SUB(@demo_anchor_date, INTERVAL 7 DAY), 'Strength A (DEMO)', 'demo_push_up', 'Push-up (DEMO)', 'completed', 3, '10', 3, '10', NULL, 'moderate', @demo_marker
WHERE @demo_client_id IS NOT NULL AND NOT EXISTS (
  SELECT 1 FROM exercise_performance_logs WHERE user_id=@demo_client_id AND log_date=DATE_SUB(@demo_anchor_date, INTERVAL 7 DAY) AND catalog_id='demo_push_up' AND notes=@demo_marker
);

INSERT INTO exercise_performance_logs
  (user_id, source_insight_id, log_date, session_label, catalog_id, exercise_name, completion_status, planned_sets, planned_reps, actual_sets, actual_reps, weight_kg, effort, notes)
SELECT @demo_client_id, NULL, DATE_SUB(@demo_anchor_date, INTERVAL 14 DAY), 'Strength A (DEMO)', 'demo_push_up', 'Push-up (DEMO)', 'completed', 3, '10', 3, '9', NULL, 'moderate', @demo_marker
WHERE @demo_client_id IS NOT NULL AND NOT EXISTS (
  SELECT 1 FROM exercise_performance_logs WHERE user_id=@demo_client_id AND log_date=DATE_SUB(@demo_anchor_date, INTERVAL 14 DAY) AND catalog_id='demo_push_up' AND notes=@demo_marker
);

INSERT INTO exercise_performance_logs
  (user_id, source_insight_id, log_date, session_label, catalog_id, exercise_name, completion_status, planned_sets, planned_reps, actual_sets, actual_reps, weight_kg, effort, notes)
SELECT @demo_client_id, NULL, DATE_SUB(@demo_anchor_date, INTERVAL 21 DAY), 'Strength A (DEMO)', 'demo_push_up', 'Push-up (DEMO)', 'completed', 3, '10', 3, '9', NULL, 'moderate', @demo_marker
WHERE @demo_client_id IS NOT NULL AND NOT EXISTS (
  SELECT 1 FROM exercise_performance_logs WHERE user_id=@demo_client_id AND log_date=DATE_SUB(@demo_anchor_date, INTERVAL 21 DAY) AND catalog_id='demo_push_up' AND notes=@demo_marker
);

INSERT INTO exercise_performance_logs
  (user_id, source_insight_id, log_date, session_label, catalog_id, exercise_name, completion_status, planned_sets, planned_reps, actual_sets, actual_reps, weight_kg, effort, notes)
SELECT @demo_client_id, NULL, DATE_SUB(@demo_anchor_date, INTERVAL 2 DAY), 'Strength B (DEMO)', 'demo_dumbbell_row', 'Dumbbell Row (DEMO)', 'completed', 3, '12', 3, '12', 8.00, 'moderate', @demo_marker
WHERE @demo_client_id IS NOT NULL AND NOT EXISTS (
  SELECT 1 FROM exercise_performance_logs WHERE user_id=@demo_client_id AND log_date=DATE_SUB(@demo_anchor_date, INTERVAL 2 DAY) AND catalog_id='demo_dumbbell_row' AND notes=@demo_marker
);

INSERT INTO exercise_performance_logs
  (user_id, source_insight_id, log_date, session_label, catalog_id, exercise_name, completion_status, planned_sets, planned_reps, actual_sets, actual_reps, weight_kg, effort, notes)
SELECT @demo_client_id, NULL, DATE_SUB(@demo_anchor_date, INTERVAL 4 DAY), 'Strength C (DEMO)', 'demo_bodyweight_squat', 'Bodyweight Squat (DEMO)', 'completed', 3, '12', 3, '12', NULL, 'moderate', @demo_marker
WHERE @demo_client_id IS NOT NULL AND NOT EXISTS (
  SELECT 1 FROM exercise_performance_logs WHERE user_id=@demo_client_id AND log_date=DATE_SUB(@demo_anchor_date, INTERVAL 4 DAY) AND catalog_id='demo_bodyweight_squat' AND notes=@demo_marker
);

INSERT INTO exercise_performance_logs
  (user_id, source_insight_id, log_date, session_label, catalog_id, exercise_name, completion_status, planned_sets, planned_reps, actual_sets, actual_reps, weight_kg, effort, notes)
SELECT @demo_client_id, NULL, DATE_SUB(@demo_anchor_date, INTERVAL 9 DAY), 'Strength B (DEMO)', 'demo_dumbbell_row', 'Dumbbell Row (DEMO)', 'completed', 3, '10', 3, '10', 8.00, 'moderate', @demo_marker
WHERE @demo_client_id IS NOT NULL AND NOT EXISTS (
  SELECT 1 FROM exercise_performance_logs WHERE user_id=@demo_client_id AND log_date=DATE_SUB(@demo_anchor_date, INTERVAL 9 DAY) AND catalog_id='demo_dumbbell_row' AND notes=@demo_marker
);

-- Four progress records spread across the rolling 30-day window.
INSERT INTO progress_records (user_id, recorded_on, weight_kg, waist_cm, hip_cm, chest_cm, notes)
SELECT @demo_client_id, DATE_SUB(@demo_anchor_date, INTERVAL 0 DAY), 68.00, 82.0, 96.0, 94.0, @demo_marker
WHERE @demo_client_id IS NOT NULL AND NOT EXISTS (
  SELECT 1 FROM progress_records WHERE user_id=@demo_client_id AND recorded_on=DATE_SUB(@demo_anchor_date, INTERVAL 0 DAY) AND notes=@demo_marker
);

INSERT INTO progress_records (user_id, recorded_on, weight_kg, waist_cm, hip_cm, chest_cm, notes)
SELECT @demo_client_id, DATE_SUB(@demo_anchor_date, INTERVAL 10 DAY), 68.20, 82.2, 96.0, 94.0, @demo_marker
WHERE @demo_client_id IS NOT NULL AND NOT EXISTS (
  SELECT 1 FROM progress_records WHERE user_id=@demo_client_id AND recorded_on=DATE_SUB(@demo_anchor_date, INTERVAL 10 DAY) AND notes=@demo_marker
);

INSERT INTO progress_records (user_id, recorded_on, weight_kg, waist_cm, hip_cm, chest_cm, notes)
SELECT @demo_client_id, DATE_SUB(@demo_anchor_date, INTERVAL 20 DAY), 68.40, 82.4, 96.2, 94.0, @demo_marker
WHERE @demo_client_id IS NOT NULL AND NOT EXISTS (
  SELECT 1 FROM progress_records WHERE user_id=@demo_client_id AND recorded_on=DATE_SUB(@demo_anchor_date, INTERVAL 20 DAY) AND notes=@demo_marker
);

INSERT INTO progress_records (user_id, recorded_on, weight_kg, waist_cm, hip_cm, chest_cm, notes)
SELECT @demo_client_id, DATE_SUB(@demo_anchor_date, INTERVAL 29 DAY), 68.50, 82.5, 96.2, 94.0, @demo_marker
WHERE @demo_client_id IS NOT NULL AND NOT EXISTS (
  SELECT 1 FROM progress_records WHERE user_id=@demo_client_id AND recorded_on=DATE_SUB(@demo_anchor_date, INTERVAL 29 DAY) AND notes=@demo_marker
);

-- Three current-window and two previous-window nutrition logging days.
INSERT INTO nutrition_logs (user_id, logged_at, meal_type, food_name, serving_size, calories, protein_g, carbohydrates_g, fats_g, notes)
SELECT @demo_client_id, TIMESTAMP(DATE_SUB(@demo_anchor_date, INTERVAL 0 DAY), '08:00:00'), 'breakfast', 'Oatmeal and eggs (DEMO)', '1 bowl and 2 eggs', 420, 24, 48, 15, @demo_marker
WHERE @demo_client_id IS NOT NULL AND NOT EXISTS (
  SELECT 1 FROM nutrition_logs WHERE user_id=@demo_client_id AND logged_at=TIMESTAMP(DATE_SUB(@demo_anchor_date, INTERVAL 0 DAY), '08:00:00') AND notes=@demo_marker
);

INSERT INTO nutrition_logs (user_id, logged_at, meal_type, food_name, serving_size, calories, protein_g, carbohydrates_g, fats_g, notes)
SELECT @demo_client_id, TIMESTAMP(DATE_SUB(@demo_anchor_date, INTERVAL 2 DAY), '08:00:00'), 'breakfast', 'Chicken rice bowl (DEMO)', '1 bowl', 520, 35, 58, 14, @demo_marker
WHERE @demo_client_id IS NOT NULL AND NOT EXISTS (
  SELECT 1 FROM nutrition_logs WHERE user_id=@demo_client_id AND logged_at=TIMESTAMP(DATE_SUB(@demo_anchor_date, INTERVAL 2 DAY), '08:00:00') AND notes=@demo_marker
);

INSERT INTO nutrition_logs (user_id, logged_at, meal_type, food_name, serving_size, calories, protein_g, carbohydrates_g, fats_g, notes)
SELECT @demo_client_id, TIMESTAMP(DATE_SUB(@demo_anchor_date, INTERVAL 4 DAY), '08:00:00'), 'breakfast', 'Tuna sandwich (DEMO)', '2 slices', 390, 28, 42, 11, @demo_marker
WHERE @demo_client_id IS NOT NULL AND NOT EXISTS (
  SELECT 1 FROM nutrition_logs WHERE user_id=@demo_client_id AND logged_at=TIMESTAMP(DATE_SUB(@demo_anchor_date, INTERVAL 4 DAY), '08:00:00') AND notes=@demo_marker
);

INSERT INTO nutrition_logs (user_id, logged_at, meal_type, food_name, serving_size, calories, protein_g, carbohydrates_g, fats_g, notes)
SELECT @demo_client_id, TIMESTAMP(DATE_SUB(@demo_anchor_date, INTERVAL 7 DAY), '08:00:00'), 'breakfast', 'Banana and yogurt (DEMO)', '1 serving', 280, 12, 48, 5, @demo_marker
WHERE @demo_client_id IS NOT NULL AND NOT EXISTS (
  SELECT 1 FROM nutrition_logs WHERE user_id=@demo_client_id AND logged_at=TIMESTAMP(DATE_SUB(@demo_anchor_date, INTERVAL 7 DAY), '08:00:00') AND notes=@demo_marker
);

INSERT INTO nutrition_logs (user_id, logged_at, meal_type, food_name, serving_size, calories, protein_g, carbohydrates_g, fats_g, notes)
SELECT @demo_client_id, TIMESTAMP(DATE_SUB(@demo_anchor_date, INTERVAL 9 DAY), '08:00:00'), 'breakfast', 'Egg and vegetable wrap (DEMO)', '1 wrap', 350, 20, 38, 12, @demo_marker
WHERE @demo_client_id IS NOT NULL AND NOT EXISTS (
  SELECT 1 FROM nutrition_logs WHERE user_id=@demo_client_id AND logged_at=TIMESTAMP(DATE_SUB(@demo_anchor_date, INTERVAL 9 DAY), '08:00:00') AND notes=@demo_marker
);

-- Water logs have no notes column; they belong only to the dedicated demo account.
INSERT INTO water_logs (user_id, consumed_at, amount_ml)
SELECT @demo_client_id, TIMESTAMP(DATE_SUB(@demo_anchor_date, INTERVAL 0 DAY), '09:00:00'), 750
WHERE @demo_client_id IS NOT NULL AND NOT EXISTS (
  SELECT 1 FROM water_logs WHERE user_id=@demo_client_id AND consumed_at=TIMESTAMP(DATE_SUB(@demo_anchor_date, INTERVAL 0 DAY), '09:00:00') AND amount_ml=750
);

INSERT INTO water_logs (user_id, consumed_at, amount_ml)
SELECT @demo_client_id, TIMESTAMP(DATE_SUB(@demo_anchor_date, INTERVAL 2 DAY), '09:00:00'), 900
WHERE @demo_client_id IS NOT NULL AND NOT EXISTS (
  SELECT 1 FROM water_logs WHERE user_id=@demo_client_id AND consumed_at=TIMESTAMP(DATE_SUB(@demo_anchor_date, INTERVAL 2 DAY), '09:00:00') AND amount_ml=900
);

INSERT INTO water_logs (user_id, consumed_at, amount_ml)
SELECT @demo_client_id, TIMESTAMP(DATE_SUB(@demo_anchor_date, INTERVAL 4 DAY), '09:00:00'), 800
WHERE @demo_client_id IS NOT NULL AND NOT EXISTS (
  SELECT 1 FROM water_logs WHERE user_id=@demo_client_id AND consumed_at=TIMESTAMP(DATE_SUB(@demo_anchor_date, INTERVAL 4 DAY), '09:00:00') AND amount_ml=800
);

INSERT INTO water_logs (user_id, consumed_at, amount_ml)
SELECT @demo_client_id, TIMESTAMP(DATE_SUB(@demo_anchor_date, INTERVAL 7 DAY), '09:00:00'), 700
WHERE @demo_client_id IS NOT NULL AND NOT EXISTS (
  SELECT 1 FROM water_logs WHERE user_id=@demo_client_id AND consumed_at=TIMESTAMP(DATE_SUB(@demo_anchor_date, INTERVAL 7 DAY), '09:00:00') AND amount_ml=700
);

INSERT INTO water_logs (user_id, consumed_at, amount_ml)
SELECT @demo_client_id, TIMESTAMP(DATE_SUB(@demo_anchor_date, INTERVAL 9 DAY), '09:00:00'), 750
WHERE @demo_client_id IS NOT NULL AND NOT EXISTS (
  SELECT 1 FROM water_logs WHERE user_id=@demo_client_id AND consumed_at=TIMESTAMP(DATE_SUB(@demo_anchor_date, INTERVAL 9 DAY), '09:00:00') AND amount_ml=750
);

-- Self-reported check-ins for the dedicated demo client (not claims about a real person).
INSERT INTO daily_checkins (user_id, checkin_date, workout_status, nutrition_status, hydration_status, energy_level, recovery_status, miss_reason)
SELECT @demo_client_id, DATE_SUB(@demo_anchor_date, INTERVAL 0 DAY), 'completed', 'on_track', 'on_track', 'normal', 'fine', 'not_applicable'
WHERE @demo_client_id IS NOT NULL AND NOT EXISTS (
  SELECT 1 FROM daily_checkins WHERE user_id=@demo_client_id AND checkin_date=DATE_SUB(@demo_anchor_date, INTERVAL 0 DAY)
);

INSERT INTO daily_checkins (user_id, checkin_date, workout_status, nutrition_status, hydration_status, energy_level, recovery_status, miss_reason)
SELECT @demo_client_id, DATE_SUB(@demo_anchor_date, INTERVAL 2 DAY), 'completed', 'on_track', 'on_track', 'high', 'fine', 'not_applicable'
WHERE @demo_client_id IS NOT NULL AND NOT EXISTS (
  SELECT 1 FROM daily_checkins WHERE user_id=@demo_client_id AND checkin_date=DATE_SUB(@demo_anchor_date, INTERVAL 2 DAY)
);

INSERT INTO daily_checkins (user_id, checkin_date, workout_status, nutrition_status, hydration_status, energy_level, recovery_status, miss_reason)
SELECT @demo_client_id, DATE_SUB(@demo_anchor_date, INTERVAL 4 DAY), 'completed', 'partly', 'on_track', 'normal', 'mild_soreness', 'not_applicable'
WHERE @demo_client_id IS NOT NULL AND NOT EXISTS (
  SELECT 1 FROM daily_checkins WHERE user_id=@demo_client_id AND checkin_date=DATE_SUB(@demo_anchor_date, INTERVAL 4 DAY)
);

INSERT INTO daily_checkins (user_id, checkin_date, workout_status, nutrition_status, hydration_status, energy_level, recovery_status, miss_reason)
SELECT @demo_client_id, DATE_SUB(@demo_anchor_date, INTERVAL 7 DAY), 'completed', 'on_track', 'on_track', 'normal', 'fine', 'not_applicable'
WHERE @demo_client_id IS NOT NULL AND NOT EXISTS (
  SELECT 1 FROM daily_checkins WHERE user_id=@demo_client_id AND checkin_date=DATE_SUB(@demo_anchor_date, INTERVAL 7 DAY)
);

INSERT INTO daily_checkins (user_id, checkin_date, workout_status, nutrition_status, hydration_status, energy_level, recovery_status, miss_reason)
SELECT @demo_client_id, DATE_SUB(@demo_anchor_date, INTERVAL 9 DAY), 'partial', 'partly', 'on_track', 'normal', 'fine', 'not_applicable'
WHERE @demo_client_id IS NOT NULL AND NOT EXISTS (
  SELECT 1 FROM daily_checkins WHERE user_id=@demo_client_id AND checkin_date=DATE_SUB(@demo_anchor_date, INTERVAL 9 DAY)
);

-- Final check: copy the demo email into the Coach Dashboard client selector after refreshing.
SELECT
  u.id AS demo_client_id,
  u.full_name AS demo_client_name,
  u.email AS demo_client_email,
  cca.coach_id AS assigned_coach_id,
  cca.status AS assignment_status,
  @demo_anchor_date AS sample_anchor_date,
  (SELECT COUNT(*) FROM workout_logs WHERE user_id=u.id AND notes=@demo_marker) AS demo_workout_rows,
  (SELECT COUNT(*) FROM exercise_performance_logs WHERE user_id=u.id AND notes=@demo_marker) AS demo_exercise_rows,
  (SELECT COUNT(*) FROM progress_records WHERE user_id=u.id AND notes=@demo_marker) AS demo_progress_rows,
  (SELECT COUNT(*) FROM nutrition_logs WHERE user_id=u.id AND notes=@demo_marker) AS demo_nutrition_rows,
  (SELECT COUNT(*) FROM water_logs WHERE user_id=u.id) AS total_demo_account_water_rows,
  (SELECT COUNT(*) FROM daily_checkins WHERE user_id=u.id) AS total_demo_account_checkins
FROM users u
LEFT JOIN coach_client_assignments cca ON cca.client_id=u.id AND cca.coach_id=@demo_coach_id
WHERE u.id=@demo_client_id;
