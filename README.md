# FitWell User Dashboard update (XAMPP + PHP + MySQL)

## Install
1. Back up `C:\xampp\htdocs\fitwell`.
2. Extract this ZIP directly into `C:\xampp\htdocs\fitwell`, replacing files when prompted. It includes the existing landing/admin files so the update stays compatible; do not extract into an extra nested folder.
3. Start Apache and MySQL.
4. Sign in with a `fitness_user` account at `http://localhost/fitwell/`. Successful login redirects to `http://localhost/fitwell/user/index.php`.

## User dashboard scope
- Protected fitness-user dashboard with server-side account/role check.
- Profile preferences backed by `fitness_profiles`.
- Create and review workout logs (`workout_logs`).
- Create and review nutrition entries (`nutrition_logs`).
- Add water-intake entries (`water_logs`).
- Add and review progress records (`progress_records`).
- Dashboard statistics and 7-day activity summary generated from saved database records.
- AI Insights section displays only saved `ai_insights` rows with review status `approved` or `not_required`. It intentionally does not invent AI results; AI model integration is not implemented by this update.
- Session checks, prepared SQL statements, role checks, and CSRF token validation for data-changing requests.

## API endpoints
- `GET api/user/dashboard.php` — profile, stats, recent records, chart data, CSRF token.
- `POST api/user/profile.php` — update profile.
- `POST api/user/workouts.php` — add workout.
- `POST api/user/nutrition.php` — add nutrition log.
- `POST api/user/water.php` — add water intake.
- `POST api/user/progress.php` — add progress measurement.
- `GET api/user/analyze_progress.php` — load available data coverage and the latest saved progress analysis.
- `POST api/user/analyze_progress.php` — analyze the signed-in user's de-identified progress data with the configured AI provider (requires consent and CSRF token).

Data-changing requests are session-bound and need `X-CSRF-Token` returned by `dashboard.php`.

## Database
Uses the existing `fitwell_db` tables from the setup schema. This update does not require re-importing SQL or altering tables. DB settings remain in `config/database.php`.

## Test checklist
1. Log in as a fitness user and confirm redirect to `/user/index.php`.
2. Save a fitness profile and check `fitness_profiles`.
3. Add one workout and check `workout_logs`.
4. Add one meal and check `nutrition_logs`.
5. Add a water entry and check `water_logs`.
6. Add a progress record and check `progress_records`.
7. Sign out, then verify `/user/index.php` redirects to login when unauthenticated.

## Notes
- Admin and coach accounts cannot access the fitness-user APIs.
- Verified coach workspace is still a separate development module.
- This is for local development. Before public deployment, review security, configure least-privilege database credentials, HTTPS, privacy/retention, rate limiting, and backup procedures.
- Fitness records and any future AI outputs must not be represented as medical advice or guaranteed outcomes.


## AI Progress Analyzer
- Adds a dedicated analyzer panel to the User Dashboard's **Progress tracking** section.
- Reviews body measurements, general workout logs, exercise-by-exercise performance, daily check-ins, nutrition logging, training frequency, and the user's saved fitness goal.
- Uses only the signed-in fitness user's records. Direct identifiers and free-text notes are excluded from the AI payload.
- Missing logs are treated as unknown, not as missed activity. Nutrition log dates are treated as tracking activity, not proof of dietary adherence.
- Weight trend / possible plateau analysis is gated behind at least three dated weight records spanning at least 14 days.
- Saves the latest result in the existing `ai_insights` table as `progress_analysis`; no database migration is required.
- Requires an explicit consent checkbox, a valid session/CSRF token, PHP cURL, and a locally configured API key in `config/ai.php`. The project archive intentionally contains a placeholder, not an API key.
- Local rate limit: two progress-analysis requests per PHP session per hour.
- This is informational support, not medical advice or a guaranteed prediction.
