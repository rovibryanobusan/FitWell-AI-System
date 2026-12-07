# FitWell User Training Plans (overlay update)

This package adds the coach-shared training plan view to the existing XAMPP FitWell website.

## Install
1. Back up `C:\xampp\htdocs\fitwell`.
2. Extract and merge these files into `C:\xampp\htdocs\fitwell`, preserving paths. Replace `user/index.php`, `user/dashboard.js`, and `user/dashboard.css` when prompted; add `api/user/training_plans.php`.
3. Keep the existing `config`, database settings, auth, coach dashboard, admin dashboard, AI Insights configuration, and other API files.
4. Make sure the coach dashboard migration was already imported and `coach_training_plans` exists.
5. Log in as the fitness user at `http://localhost/fitwell/`, open **My training plan**, and use **Refresh plans** if needed.

## Behavior
- Fitness users see only their own coach-created plans with status `active` or `completed`.
- Draft and archived plans are not shown to clients.
- The endpoint verifies the signed-in user is an active fitness-user account and filters by the current user ID.
- Plans are shown only while the coach-client assignment is active and the coach is active and verified.
- The page is read-only; clients cannot edit or change a coach's plan.
- No AI provider is called, and no SQL migration is needed.
- This is a local student project. Test access boundaries with more than one user before public deployment.
