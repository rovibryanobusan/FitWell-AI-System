-- FitWell AI Core V1 profile context fields.
-- Run after migrations 002, 003, and 004. Safe to re-run on MariaDB 10.4+.
-- Existing profile data and workout/nutrition/water/progress logs are preserved.

ALTER TABLE fitness_profiles
  ADD COLUMN IF NOT EXISTS target_weight_kg DECIMAL(6,2) NULL AFTER height_cm,
  ADD COLUMN IF NOT EXISTS training_experience ENUM('beginner','intermediate','advanced') NULL AFTER target_weight_kg,
  ADD COLUMN IF NOT EXISTS preferred_workout_time ENUM('morning','afternoon','evening','flexible') NULL AFTER training_experience,
  ADD COLUMN IF NOT EXISTS dietary_preferences VARCHAR(500) NULL AFTER preferred_workout_time,
  ADD COLUMN IF NOT EXISTS food_allergies VARCHAR(500) NULL AFTER dietary_preferences,
  ADD COLUMN IF NOT EXISTS work_activity_context ENUM('student','desk_based','physically_active','agricultural','mixed','other') NULL AFTER food_allergies;
