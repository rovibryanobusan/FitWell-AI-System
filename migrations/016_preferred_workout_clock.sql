-- Adds an exact preferred workout start time without changing legacy period preferences.
ALTER TABLE fitness_profiles
    ADD COLUMN IF NOT EXISTS preferred_workout_clock TIME NULL
    AFTER preferred_workout_time;
