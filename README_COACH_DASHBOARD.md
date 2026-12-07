# FitWell Coach Dashboard update

This is an overlay package for the existing XAMPP site at `C:\xampp\htdocs\fitwell`.

## Features
- Separate coach sign-in redirect for verified coaches; pending/needs-info/rejected coaches see their verification status, review note, and restricted-access message.
- Server-side verified-coach and active-account checks for all coach APIs.
- Coach overview, active clients, client detail (fitness profile, recent workouts, progress, and last-7-day nutrition), client assignment requests, and training plan CRUD/status management.
- Assignment requests are approved/rejected by an administrator on `admin/assignments.php`.
- Adds auditable assignment decisions and coach-created training plans.
- No AI API call is made; AI Insights remains postponed to avoid API charges.

## Install
1. Back up `C:\xampp\htdocs\fitwell` first.
2. Extract this ZIP and merge its folders/files into the existing `fitwell` folder. Replace only the included `app.js` and `admin/index.php` and add the new files/folders.
3. Import `migrations/002_coach_dashboard.sql` using phpMyAdmin (select `fitwell_db` > Import > choose SQL file > Go). The migration creates `coach_training_plans` and `coach_assignment_audit_logs`; it does not delete or reset existing records.
4. Ensure your existing config, private_uploads protection, and `api/_init.php` remain intact.
5. Log in as a coach. If credentials are verified, the login page sends the coach to `coach/index.php`; if not, the coach is sent to `coach/status.php`.
6. Admins can open the Client assignments page from the existing Admin Dashboard sidebar or directly at `http://localhost/fitwell/admin/assignments.php`.

## Flow
1. A verified coach requests client assignment by the email the client uses in FitWell.
2. The assignment is saved with `pending` status. To avoid unnecessary account enumeration, the coach receives a generic confirmation message.
3. Administrator reviews the request and approves or rejects it. Approval is restricted to an active, verified coach and an active fitness-user account; the action is recorded in `coach_assignment_audit_logs`.
4. An active client assignment appears in the coach's client list. Only actively assigned clients' permitted records are available to that coach.
5. A coach can create a training plan only for an active assigned client; plan ownership and assignment are validated server-side.

## Testing
- Test with a coach account whose `coach_verifications.status` is `verified`; pending or rejected coaches must not see the dashboard.
- Use an existing fitness-user test email to submit an assignment request.
- In the admin account, open `admin/assignments.php`, approve the request, then refresh the coach dashboard. The client should appear.
- Create a training plan and confirm it appears in `coach_training_plans`.
- Confirm coach APIs return 403 for a different coach's client ID or plan ID.

## Important
- The migration assumes the original `coach_client_assignments` table exists as in `FitWell_MySQL_Setup.sql`.
- Coach plans are authored by the coach and do not automatically create workout log entries. Client-side plan viewing is a future integration step.
- This is a local student-project prototype; review access control, file handling, validation, and privacy before any public deployment.
