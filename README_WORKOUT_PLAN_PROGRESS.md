# FitWell Workout Plan Progress Tracking

This is an overlay update for the existing XAMPP project at `C:\xampp\htdocs\fitwell`.
It adds session check-ins for coach-shared training plans and lets the verified coach review them.

## Package contents
- `migrations/003_training_plan_progress.sql`
- `api/user/training_plan_progress.php`
- `api/coach/plan_progress.php`
- Updated `user/index.php`, `user/dashboard.js`, `user/dashboard.css`
- Updated `api/coach/client_detail.php`, `coach/dashboard.js`, `coach/dashboard.css`

## Install
1. Back up the entire `C:\xampp\htdocs\fitwell` folder.
2. Extract this ZIP and merge folders into `C:\xampp\htdocs\fitwell`, preserving the paths. Replace the included files when prompted.
3. In phpMyAdmin select `fitwell_db` → Import → choose `migrations/003_training_plan_progress.sql` from the extracted package → Go.
4. Confirm `coach_training_plan_progress` now appears under `fitwell_db`.
5. Refresh the fitness-user dashboard with Ctrl+F5, then open **Plan progress**.
6. The user can select an active plan, record a completed session, date, duration, effort level, and optional feedback.
7. Sign in as the verified coach, open **My clients**, open the assigned client record, and view the **Training plan progress** block. The coach can mark a check-in as reviewed.

## Security and behavior
- Only the authenticated fitness user's own records can be read.
- Only a currently active plan from an active assignment with an active, verified coach can accept new check-ins.
- Completion dates cannot be in the future or outside the plan date range.
- The session log is self-reported; it does not automatically modify the training plan or fabricate exercise data.
- Coach review actions require a verified coach session, CSRF token, and an active coach-client assignment.
- The AI API is not used; no API credits are needed.
- No data-entry tables from previous modules are dropped or changed.
