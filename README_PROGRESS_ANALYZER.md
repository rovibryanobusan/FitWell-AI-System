# FitWell AI Progress Analyzer

## What it analyzes
- Body weight and measurement history (up to 120 days).
- General workout entries and training frequency (up to 30 days).
- Exercise-by-exercise performance (up to 60 days, when migration 008 is installed).
- Daily workout, nutrition, and hydration check-ins (up to 30 days, when migration 009 is installed).
- Nutrition log coverage and recorded macro totals (up to 30 days).
- The saved fitness goal and profile context.

## User flow
1. Sign in to a fitness-user account.
2. Open **Progress tracking**.
3. Review the data-coverage indicators.
4. Read and confirm the data-sharing notice.
5. Select **Analyze my progress**.
6. The analysis is saved as `progress_analysis` in the existing `ai_insights` table.

## Privacy and safeguards
- Uses only records belonging to the authenticated user.
- Does not send the user's name, email, user ID, password, uploaded files, or free-text notes.
- Does not infer missed workouts or poor nutrition from absent logs.
- A weight trend or possible plateau is only assessed when at least three dated weight records span 14 or more days.
- Limits requests to two per PHP session per hour.
- AI output is informational and should not be treated as medical advice or a guaranteed outcome.

## Configuration
The archive keeps `config/ai.php` free of secrets. Add a valid API key locally on the developer's computer, keep that file private, and do not upload it to chat or commit it to a public repository. The endpoint also requires the existing AI Core configuration and PHP cURL.

## Database
No new table is introduced. The analyzer uses `progress_records`, `workout_logs`, `nutrition_logs`, `water_logs`, and `ai_insights`, plus `exercise_performance_logs` and `daily_checkins` when those optional tables exist.
