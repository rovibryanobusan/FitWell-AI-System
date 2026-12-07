<?php
declare(strict_types=1);
require_once __DIR__ . '/../api/_init.php';
$sessionUser = $_SESSION['fitwell_user'] ?? null;
if (!$sessionUser || empty($sessionUser['id'])) {
    header('Location: ../?login=1', true, 302); exit;
}
try {
    $pdo = fitwell_pdo();
    $stmt = $pdo->prepare('SELECT id, full_name, role, account_status FROM users WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => (int)$sessionUser['id']]);
    $current = $stmt->fetch();
    if (!$current || $current['account_status'] !== 'active') {
        unset($_SESSION['fitwell_user']);
        header('Location: ../?login=1', true, 302); exit;
    }
    if ($current['role'] === 'admin') { header('Location: ../admin/index.php', true, 302); exit; }
    if ($current['role'] !== 'fitness_user') {
        http_response_code(403);
        echo '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>FitWell workspace</title><style>body{font:16px Arial;background:#f4f8f6;color:#17332a;display:grid;place-items:center;min-height:100vh;margin:0}.box{max-width:540px;background:#fff;padding:32px;border-radius:20px;box-shadow:0 20px 60px #17332a12}a{color:#087e55}</style><div class="box"><h1>Coach workspace</h1><p>The fitness-user dashboard is reserved for fitness-user accounts. Coach workspace is a separate module.</p><p><a href="../">Return to FitWell</a></p></div></html>'; exit;
    }
} catch (Throwable $e) {
    http_response_code(500); echo 'FitWell could not verify your account. Check the server logs.'; exit;
}
$name = htmlspecialchars((string)$current['full_name'], ENT_QUOTES, 'UTF-8');
$initial = strtoupper(substr(trim((string)$current['full_name']),0,1) ?: 'U');
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
  <title>My Fitness Dashboard · FitWell</title>
  <link rel="stylesheet" href="dashboard.css">
</head>
<body>
<div class="app-shell">
  <aside class="sidebar" id="sidebar">
    <a class="brand" href="../"><span class="brand-mark">F</span><span>FitWell<small>FITNESS & WELLNESS</small></span></a>
    <div class="side-label">WORKSPACE</div>
    <nav class="side-nav" aria-label="User dashboard navigation">
      <button class="nav-link active" data-section="overview"><span class="nav-icon">⌂</span> Overview</button>
      <button class="nav-link" data-section="plans"><span class="nav-icon">▤</span> My training plan</button>
      <button class="nav-link" data-section="planprogress"><span class="nav-icon">✓</span> Plan progress</button>
      <button class="nav-link" data-section="profile"><span class="nav-icon">◎</span> Fitness profile</button>
      <button class="nav-link" data-section="workouts"><span class="nav-icon">↗</span> Workouts</button>
      <button class="nav-link" data-section="nutrition"><span class="nav-icon">◉</span> Nutrition & water</button>
      <button class="nav-link" data-section="progress"><span class="nav-icon">⌁</span> Progress tracking</button>
      <button class="nav-link" data-section="insights"><span class="nav-icon">✳</span> AI insights</button>
      <button class="nav-link" data-section="coachfeedback"><span class="nav-icon">✎</span> Coach feedback</button>
    </nav>
    <div class="sidebar-bottom"><div class="privacy-dot"></div><div><strong>Your data, your journey</strong><p>Only your account can access these personal records.</p></div></div>
  </aside>

  <main class="main-area">
    <header class="topbar">
      <button id="mobileNav" class="mobile-nav" aria-label="Open navigation">☰</button>
      <div><div class="eyebrow">FITWELL / PERSONAL SPACE</div><div class="top-title" id="pageTitle">Overview</div></div>
      <div class="top-actions"><span class="live-pill"><i></i> Local account</span><div class="user-chip"><span class="avatar" id="avatar"><?= htmlspecialchars($initial, ENT_QUOTES, 'UTF-8') ?></span><span><strong id="userNameTop"><?= $name ?></strong><small>Fitness user</small></span></div><button class="signout" id="signOutBtn">Sign out</button></div>
    </header>

    <div class="page-wrap">
      <div class="load-error hidden" id="globalError" role="alert"></div>
      <section class="page-section active" id="section-overview">
        <div class="welcome-row"><div><div class="eyebrow green">YOUR FITNESS JOURNEY</div><h1>Welcome back, <span id="welcomeName"><?= $name ?></span>.</h1><p>Small, consistent actions help you understand your progress over time.</p></div><div class="date-chip" id="todayLabel">Today</div></div>
        <div class="stats-grid">
          <article class="stat-card"><div class="stat-top"><span>Workouts this week</span><span class="stat-icon blue">↗</span></div><div class="stat-value" id="statWorkoutsWeek">—</div><div class="stat-note">Logged in the last 7 days</div></article>
          <article class="stat-card"><div class="stat-top"><span>Workout minutes</span><span class="stat-icon mint">◷</span></div><div class="stat-value"><span id="statMinutesWeek">—</span><small>min</small></div><div class="stat-note">Total logged this week</div></article>
          <article class="stat-card"><div class="stat-top"><span>Calories logged today</span><span class="stat-icon gold">✳</span></div><div class="stat-value" id="statCalories">—</div><div class="stat-note">From your nutrition entries</div></article>
          <article class="stat-card"><div class="stat-top"><span>Water logged today</span><span class="stat-icon aqua">◉</span></div><div class="stat-value"><span id="statWater">—</span><small>ml</small></div><div class="stat-note">Recorded intake, not a prescribed target</div></article>
        </div>
        <article class="panel daily-checkin-overview">
          <div class="daily-checkin-overview-copy"><div class="eyebrow green">TODAY'S RESET</div><h2 id="dailyCheckinOverviewTitle">Daily check-in</h2><p id="dailyCheckinOverviewMessage">A quick check-in helps FitWell understand how the day went. Missing a goal is information, not failure.</p><div id="dailyCheckinOverviewStatus" class="daily-checkin-overview-status">Loading today's check-in…</div></div>
          <button class="btn btn-primary" type="button" data-goto="workouts">Open daily check-in →</button>
        </article>
        <div class="dashboard-grid">
          <article class="panel activity-panel"><div class="panel-head"><div><h2>Weekly activity</h2><p>Workout logs by day</p></div><button class="text-button" data-goto="workouts">+ Log workout</button></div><div class="activity-chart" id="weeklyChart"><div class="empty-state">Loading activity…</div></div><div class="chart-foot"><span><i class="legend-dot"></i> Number of workout entries</span><span id="weeklyActivityTotal">Last 7 days</span></div></article>
          <article class="panel focus-panel"><div class="panel-head"><div><h2>Your current focus</h2><p>Based on your saved profile</p></div><span class="sparkle">✳</span></div><div class="focus-value" id="focusGoal">Complete your profile</div><p id="focusDescription">Set your fitness goal and activity level to personalize your workspace.</p><div class="focus-divider"></div><div class="focus-row"><span>Activity level</span><strong id="focusActivity">Not set</strong></div><div class="focus-row"><span>Latest weight</span><strong id="focusWeight">No record yet</strong></div><button class="btn btn-dark full-width" data-goto="profile">Update fitness profile →</button></article>
        </div>
        <article class="panel recent-panel"><div class="panel-head"><div><h2>Recent workouts</h2><p>Your latest activity records</p></div><button class="text-button" data-goto="workouts">View all →</button></div><div id="overviewWorkouts" class="table-wrap"><div class="empty-state">No workouts logged yet. Add your first entry from Workouts.</div></div></article>
        <div class="disclaimer"><span>ⓘ</span><p>FitWell helps you track personal information and review wellness-related insights. It is not a medical diagnosis or treatment service. AI insights will appear when the AI analysis feature is connected and approved outputs are available.</p></div>
      </section>

      <section class="page-section" id="section-profile">
        <div class="section-heading"><div><div class="eyebrow green">PERSONALIZATION</div><h1>Fitness profile</h1><p>Tell FitWell about your goals, current activity, and workout preferences.</p></div></div>
        <div class="form-panel panel"><form id="profileForm" class="form-layout">
          <div class="form-field"><label for="age_display">Age</label><input id="age_display" type="text" inputmode="numeric" readonly aria-readonly="true" placeholder="Calculated from your registration details"><input id="birth_date" name="birth_date" type="hidden"><div id="birthDateRecoveryField" class="hidden" style="margin-top:10px"><label for="birth_date_recovery">Date of birth (required for existing account setup)</label><input id="birth_date_recovery" type="date" autocomplete="bday"><small>Your age could not be loaded from your account. Enter your date of birth once so FitWell can calculate and display your age.</small></div></div>
          <div class="form-field"><label for="sex">Sex (for estimate calculation)</label><select id="sex" name="sex" required><option value="">Select</option><option value="female">Female</option><option value="male">Male</option></select></div>
          <div class="form-field full"><p class="form-help">FitWell fitness accounts are intended for adults aged 18–30. These details, together with your height, activity level and latest weight record, help calculate general nutrition and hydration estimates.</p></div>
          <div class="form-field full"><label for="fitness_goal">Main fitness goal</label><select id="fitness_goal" name="fitness_goal" required><option value="">Select a goal</option><option>Build consistency</option><option>Build strength</option><option>Improve endurance</option><option>Manage weight</option><option>General wellness</option><option>Improve mobility</option></select></div>
          <div class="form-field"><label for="activity_level">Activity level</label><select id="activity_level" name="activity_level" required><option value="">Select activity level</option><option value="sedentary">Sedentary</option><option value="lightly_active">Lightly active</option><option value="moderately_active">Moderately active</option><option value="very_active">Very active</option><option value="extremely_active">Extremely active</option></select></div>
          <div class="form-field"><label for="height_cm">Height (cm, optional)</label><input id="height_cm" name="height_cm" type="number" min="50" max="260" step="0.1" placeholder="e.g. 170"></div>
          <div class="form-field"><label for="current_weight_kg">Current weight (kg)</label><input id="current_weight_kg" name="current_weight_kg" type="number" min="1" max="500" step="0.1" placeholder="e.g. 65.5"><small>Enter your current weight to enable personalized nutrition targets and coach progress monitoring. This is saved to your progress history.</small></div>
          <div class="form-field"><label for="target_weight_kg">Target weight (kg, optional)</label><input id="target_weight_kg" name="target_weight_kg" type="number" min="1" max="500" step="0.1" placeholder="Optional goal"></div>
          <div class="form-field"><label for="training_experience">Training experience</label><select id="training_experience" name="training_experience"><option value="">Not specified</option><option value="beginner">Beginner / returning</option><option value="intermediate">Intermediate</option><option value="advanced">Advanced</option></select></div>
          <div class="form-field"><label for="preferred_workout_days">Available workout days / week</label><input id="preferred_workout_days" name="preferred_workout_days" type="number" min="1" max="7" step="1" placeholder="1–7"></div>
          <div class="form-field"><label for="preferred_session_minutes">Preferred session length (minutes)</label><input id="preferred_session_minutes" name="preferred_session_minutes" type="number" min="10" max="240" step="5" placeholder="e.g. 45"></div>
          <div class="form-field"><label for="preferred_workout_clock">Preferred workout time</label><input id="preferred_workout_clock" name="preferred_workout_clock" type="time" step="60" aria-describedby="preferredWorkoutTimeHelp"><small id="preferredWorkoutTimeHelp" class="field-hint">Choose your preferred start time (for example, 06:30 AM or 07:00 PM).</small></div>
          <div class="form-field"><label for="work_activity_context">Daily work / activity context</label><select id="work_activity_context" name="work_activity_context"><option value="">Not specified</option><option value="student">Student</option><option value="desk_based">Mostly desk-based</option><option value="physically_active">Physically active work</option><option value="agricultural">Agricultural / farm work</option><option value="mixed">Mixed activity</option><option value="other">Other</option></select></div>
          <div class="form-field full"><label for="available_equipment">Available equipment (optional)</label><textarea id="available_equipment" name="available_equipment" rows="2" maxlength="2000" placeholder="e.g. dumbbells, resistance band, bodyweight only"></textarea></div>
          <div class="form-field full"><label for="dietary_preferences">Dietary preferences (optional)</label><input id="dietary_preferences" name="dietary_preferences" maxlength="500" placeholder="e.g. vegetarian, budget-friendly meals, foods you prefer"></div>
          <div class="form-field full"><label for="food_allergies">Food allergies / ingredients to avoid (optional)</label><input id="food_allergies" name="food_allergies" maxlength="500" placeholder="List ingredients that must not be suggested"></div>
          <div class="form-status full" id="profileStatus" role="status" aria-live="polite"></div>
          <div class="form-actions full"><span class="form-help">Optional experience, schedule, work context, food preferences, and allergy fields help personalize AI guidance. These details are sent to the AI provider only after you accept the AI data-sharing notice.</span><button class="btn btn-primary" type="submit">Save profile</button></div>
        </form></div>
      </section>

      <section class="page-section" id="section-workouts">
        <div class="section-heading"><div><div class="eyebrow green">ACTIVITY LOG</div><h1>Workouts</h1><p>Record completed exercises, check in on each day, and review your training history.</p></div></div>
        <section class="fw-defense-library panel fw-collapsible-library" aria-labelledby="fwDefenseLibraryTitle">
          <details class="fw-defense-library-details">
            <summary class="fw-defense-library-summary">
              <span class="fw-defense-library-summary-copy">
                <span class="eyebrow green">SAMPLE EXERCISES</span>
                <strong id="fwDefenseLibraryTitle">Exercise Demonstration Library</strong>
                <span>Browse guided video demonstrations for the sample exercises.</span>
              </span>
              <span class="fw-defense-library-summary-action">
                <span class="fw-defense-count">5 VIDEO SAMPLES</span>
                <span class="fw-defense-toggle">
                  <span class="fw-defense-toggle-label">Show library</span>
                  <span class="fw-defense-chevron" aria-hidden="true">⌄</span>
                </span>
              </span>
            </summary>
            <div class="fw-defense-library-content">
              <p class="fw-defense-library-intro">Select a video to review the movement before your workout. These sample clips are separate from your personal workout logs and saved training plans.</p>
              <div class="fw-defense-video-grid">
            <article class="fw-defense-video-card"><video controls playsinline preload="metadata" aria-label="Deep Squat Prying demonstration"><source src="../assets/video/deep-squat-prying.mp4" type="video/mp4">Your browser does not support MP4 video.</video><div><h3>Deep Squat Prying</h3><p>Mobility and squat-position demonstration</p></div></article>
            <article class="fw-defense-video-card"><video controls playsinline preload="metadata" aria-label="Leg Press demonstration"><source src="../assets/video/leg-press.mp4" type="video/mp4">Your browser does not support MP4 video.</video><div><h3>Leg Press</h3><p>Lower-body machine exercise demonstration</p></div></article>
            <article class="fw-defense-video-card"><video controls playsinline preload="metadata" aria-label="Sit-Up demonstration"><source src="../assets/video/sit-up.mp4" type="video/mp4">Your browser does not support MP4 video.</video><div><h3>Sit-Up</h3><p>Core exercise demonstration</p></div></article>
            <article class="fw-defense-video-card"><video controls playsinline preload="metadata" aria-label="Dumbbell Bench Press demonstration"><source src="../assets/video/dumbbell-bench-press.mp4" type="video/mp4">Your browser does not support MP4 video.</video><div><h3>Dumbbell Bench Press</h3><p>Upper-body strength exercise demonstration</p></div></article>
            <article class="fw-defense-video-card"><video controls playsinline preload="metadata" aria-label="Chest Dip demonstration"><source src="../assets/video/chest-dip.mp4" type="video/mp4">Your browser does not support MP4 video.</video><div><h3>Chest Dip</h3><p>Upper-body bodyweight exercise demonstration</p></div></article>
          </div>
          <p class="fw-defense-note"><strong>Demo note:</strong> These are sample exercise videos for presentation purposes. Equipment requirements vary by exercise; use appropriate equipment and supervision.</p>
            </div>
          </details>
        </section>
        <article class="panel daily-checkin-panel">
          <div class="panel-head"><div><div class="eyebrow green">DAILY UPDATE · V5</div><h2>How did today go?</h2><p>Tell FitWell what actually happened. A missed goal does not erase progress, and the app will never stack missed workouts onto tomorrow.</p></div><span class="daily-checkin-date" id="dailyCheckinDate">Today</span></div>
          <div id="dailyCheckinStatus" class="form-status" role="status" aria-live="polite"></div>
          <form id="dailyCheckinForm" class="form-layout daily-checkin-form">
            <div class="form-field"><label for="dailyWorkoutStatus">Today's workout</label><select id="dailyWorkoutStatus" name="workout_status" required><option value="">Choose what happened</option><option value="completed">Completed</option><option value="partial">Partially completed</option><option value="missed">Missed</option><option value="rest_day">Planned rest day</option><option value="not_scheduled">No workout was scheduled</option></select></div>
            <div class="form-field"><label for="dailyMissReason">If missed or partial, what got in the way?</label><select id="dailyMissReason" name="miss_reason"><option value="not_applicable">Not applicable</option><option value="busy">Busy / schedule changed</option><option value="low_energy">Low energy / tired</option><option value="soreness">Soreness / needed recovery</option><option value="unwell">Felt unwell</option><option value="no_equipment">Equipment unavailable</option><option value="forgot">Forgot / ran out of time</option><option value="other">Something else</option></select></div>
            <div class="form-field"><label for="dailyNutritionStatus">Nutrition today</label><select id="dailyNutritionStatus" name="nutrition_status" required><option value="">Choose a status</option><option value="on_track">Mostly on track</option><option value="partly">Partly followed</option><option value="missed">Didn't follow today's guidance</option><option value="not_tracked">Not tracked / not sure</option></select></div>
            <div class="form-field"><label for="dailyHydrationStatus">Hydration today</label><select id="dailyHydrationStatus" name="hydration_status" required><option value="">Choose a status</option><option value="on_track">Mostly on track</option><option value="partly">Partly followed</option><option value="missed">Didn't meet my usual plan</option><option value="not_tracked">Not tracked / not sure</option></select></div>
            <div class="form-field"><label for="dailyEnergyLevel">Energy level</label><select id="dailyEnergyLevel" name="energy_level" required><option value="">Choose how you felt</option><option value="low">Low</option><option value="normal">Normal</option><option value="high">High</option></select></div>
            <div class="form-field"><label for="dailyRecoveryStatus">Recovery / soreness</label><select id="dailyRecoveryStatus" name="recovery_status" required><option value="">Choose how your body feels</option><option value="fine">Feeling okay</option><option value="mild_soreness">Mild soreness</option><option value="high_soreness">Very sore / need more recovery</option><option value="unwell">Feeling unwell</option></select></div>
            <div class="form-status full" id="dailyCheckinFormStatus" role="status" aria-live="polite"></div>
            <div class="form-actions full"><span class="form-help">You can update today's check-in later. Saving it does not call OpenAI or change your workout plan automatically.</span><button class="btn btn-primary" id="saveDailyCheckinBtn" type="submit">Save today's update</button></div>
          </form>
          <div id="dailyCheckinGuidance" class="daily-checkin-guidance"></div>
          <div class="daily-checkin-weekly" id="dailyCheckinWeekly"></div>
          <div class="daily-checkin-history" id="dailyCheckinHistory"></div>
          <div class="daily-checkin-safety"><strong>No catch-up penalty:</strong> A missed or partial day is not a failure. FitWell will not double the next workout, remove rest days, recommend restrictive food compensation, or tell you to rapidly drink extra water. If you feel unwell or have severe/persistent symptoms, prioritize safety and seek appropriate professional advice.</div>
          <button type="button" class="btn btn-secondary daily-checkin-review-btn hidden" id="dailyCheckinReviewBtn" data-goto="insights">Review my routine with AI →</button>
        </article>
        <article class="panel fw-daily-ai-workout-panel">
          <div class="panel-head"><div><div class="eyebrow green">WORKOUT MANAGEMENT</div><h2>Daily AI-Generated Workout</h2><p>View the exercises, sets, repetitions, and recovery guidance from your current published AI program.</p></div><span class="fw-rest-periods-tag">PERSONALIZED PLAN</span></div>
          <div id="dailyAiWorkout"><div class="empty-state">Loading your personalized AI workout…</div></div>
        </article>
        <article class="panel fw-rest-periods-panel">
          <div class="panel-head"><div><div class="eyebrow green">WORKOUT MANAGEMENT</div><h2>Rest Periods</h2><p>View the recovery time prescribed for each exercise and use the timer between sets.</p></div><span class="fw-rest-periods-tag">RECOVERY TIMER</span></div>
          <div id="workoutRestPeriods"><div class="empty-state">Loading prescribed rest periods…</div></div>
        </article>
        <article class="panel v4-performance-panel">
          <div class="panel-head"><div><div class="eyebrow green">AI WORKOUT PROGRESSION · V4</div><h2>Exercise performance tracker</h2><p>Log what you actually completed for each exercise in your current AI workout. These entries help FitWell evaluate progress without changing your records automatically.</p></div><button type="button" class="btn btn-secondary" id="refreshPerformanceTracker">Refresh tracker</button></div>
          <div id="exercisePerformanceStatus" class="form-status" role="status" aria-live="polite"></div>
          <div id="exercisePerformanceTracker"><div class="empty-state">Loading your current AI workout…</div></div>
        </article>
        <div class="content-split"><article class="panel"><div class="panel-head"><div><h2>Add workout</h2><p>Record a general exercise session or activity entry.</p></div></div>
          <form id="workoutForm" class="form-layout">
            <div class="form-field full"><label for="exercise_name">Exercise / activity</label><input id="exercise_name" name="exercise_name" maxlength="150" placeholder="e.g. Brisk walk, squat, push-up" required></div>
            <div class="form-field"><label for="workout_date">Workout date</label><input id="workout_date" name="workout_date" type="date" required></div>
            <div class="form-field"><label for="duration_minutes">Duration (minutes)</label><input id="duration_minutes" name="duration_minutes" type="number" min="1" max="600" placeholder="e.g. 30"></div>
            <div class="form-field"><label for="sets_count">Sets</label><input id="sets_count" name="sets_count" type="number" min="1" max="30" placeholder="Optional"></div>
            <div class="form-field"><label for="reps_per_set">Repetitions</label><input id="reps_per_set" name="reps_per_set" maxlength="50" placeholder="e.g. 3 × 12"></div>
            <div class="form-field"><label for="workout_weight_kg">Exercise weight (kg)</label><input id="workout_weight_kg" name="weight_kg" type="number" min="0" max="1000" step="0.1" placeholder="Optional"></div>
            <div class="form-field"><label for="difficulty">Difficulty</label><select id="difficulty" name="difficulty"><option value="">Not specified</option><option value="easy">Easy</option><option value="moderate">Moderate</option><option value="hard">Hard</option></select></div>
            <div class="form-field full"><label for="workout_notes">Notes (optional)</label><textarea id="workout_notes" name="notes" rows="2" maxlength="2000" placeholder="How did this workout feel?"></textarea></div>
            <div class="form-status full" id="workoutStatus" role="status" aria-live="polite"></div><div class="full form-actions"><span class="form-help">Record only what you actually completed.</span><button class="btn btn-primary" type="submit">Save workout</button></div>
          </form>
        </article><article class="panel"><div class="panel-head"><div><h2>Workout history</h2><p>Latest 8 saved entries</p></div></div><div id="workoutHistory" class="list-stack"><div class="empty-state">Loading history…</div></div></article></div>
      </section>

      <section class="page-section nutrition-page" id="section-nutrition">
        <div class="section-heading nutrition-heading">
          <div><div class="eyebrow green">YOUR DAILY WELLNESS</div><h1>Nutrition & hydration</h1><p>A simple space to keep track of meals and water, at your own pace.</p></div>
          <button class="btn btn-secondary nutrition-ai-link" type="button" data-goto="insights">✳ Explore AI guidance</button>
        </div>

        <div class="nutrition-summary-grid" aria-label="Today's nutrition and hydration summary">
          <article class="nutrition-summary-card">
            <div class="nutrition-summary-label"><span class="nutrition-summary-icon">◌</span> Calories recorded today</div>
            <div class="nutrition-summary-value"><span id="nutritionCaloriesToday">—</span><small>kcal</small></div>
            <p>Based on meals you've logged</p>
          </article>
          <article class="nutrition-summary-card">
            <div class="nutrition-summary-label"><span class="nutrition-summary-icon">⌁</span> Water recorded today</div>
            <div class="nutrition-summary-value"><span id="nutritionWaterToday">—</span><small>ml</small></div>
            <p>Your recorded water intake</p>
          </article>
          <article class="nutrition-summary-card nutrition-summary-note">
            <div class="nutrition-summary-label"><span class="nutrition-summary-icon">✳</span> Small steps count</div>
            <strong>Build a routine that works for you.</strong>
            <p>Entries are helpful snapshots, not a score or a measure of success.</p>
          </article>
        </div>

        <section class="nutrition-targets-panel" aria-labelledby="nutritionTargetsTitle">
          <div class="nutrition-targets-heading"><div><span class="nutrition-kicker">PERSONAL DAILY GUIDE</span><h2 id="nutritionTargetsTitle">Your estimated daily targets</h2><p id="nutritionTargetsBasis">Targets will appear after your fitness profile and current weight are complete.</p></div><span class="nutrition-targets-tag">Auto-calculated</span></div>
          <div id="nutritionTargetsSetup" class="nutrition-targets-setup">Complete your registration details, save your height and activity level in Fitness Profile, and add a current weight in Progress Tracking. FitWell will then calculate estimates automatically.</div>
          <div id="nutritionTargetsGrid" class="nutrition-targets-grid hidden">
            <article class="nutrition-target-card"><div><span>Energy</span><strong><span id="targetCalories">—</span> <small>kcal</small></strong></div><div class="nutrition-target-progress"><i id="caloriesProgress"></i></div><p><span id="consumedCalories">0</span> kcal logged today</p></article>
            <article class="nutrition-target-card"><div><span>Protein</span><strong><span id="targetProtein">—</span> <small>g</small></strong></div><p><span id="consumedProtein">0</span> g logged today</p></article>
            <article class="nutrition-target-card"><div><span>Carbohydrates</span><strong><span id="targetCarbs">—</span> <small>g</small></strong></div><p><span id="consumedCarbs">0</span> g logged today</p></article>
            <article class="nutrition-target-card"><div><span>Fats</span><strong><span id="targetFats">—</span> <small>g</small></strong></div><p><span id="consumedFats">0</span> g logged today</p></article>
            <article class="nutrition-target-card nutrition-target-water"><div><span>Hydration</span><strong><span id="targetWater">—</span> <small>ml</small></strong></div><div class="nutrition-target-progress"><i id="waterProgress"></i></div><p><span id="consumedWater">0</span> ml logged today</p><small id="waterTargetBasis" class="nutrition-field-hint">General hydration estimate; individual needs vary.</small></article>
          </div>
          <p class="nutrition-targets-disclaimer">These are general estimates for wellness tracking, not medical advice or a prescribed diet. Actual needs vary with health, climate, exercise, and other factors. Do not force food or water intake to meet a number; follow professional advice where applicable.</p>
        </section>

        <div class="nutrition-workspace">
          <article class="panel nutrition-meal-panel">
            <div class="nutrition-panel-heading"><div><span class="nutrition-kicker">MEAL JOURNAL</span><h2>What did you eat?</h2><p>Add a meal or snack. Nutrition details are optional.</p></div><span class="nutrition-heading-mark">＋</span></div>
            <form id="nutritionForm" class="form-layout nutrition-form">
              <div class="form-field"><label for="meal_type">Meal type</label><select id="meal_type" name="meal_type"><option value="breakfast">Breakfast</option><option value="lunch">Lunch</option><option value="dinner">Dinner</option><option value="snack">Snack</option><option value="other">Other</option></select></div>
              <div class="form-field"><label for="food_name">Food or meal name</label><input id="food_name" name="food_name" maxlength="180" required list="foodCatalogOptions" autocomplete="off" placeholder="Search foods in the FitWell catalog"><datalist id="foodCatalogOptions"></datalist><small class="nutrition-field-hint" id="foodCatalogStatus" role="status">Choose a food from the FitWell food catalog to fill its nutrition values automatically.</small></div>
              <div class="form-field"><label for="foodQuantity">Quantity <span class="nutrition-optional">Catalog servings</span></label><input id="foodQuantity" type="number" min="0.25" max="100" step="0.25" value="1" inputmode="decimal"><small class="nutrition-field-hint">Nutrition values scale with the selected serving quantity.</small></div>
              <div class="form-field full"><label for="serving_size">Serving description</label><input id="serving_size" name="serving_size" maxlength="100" placeholder="Select a catalog food or enter a serving description"></div>
              <div class="nutrition-macros-label full"><strong>Nutrition details</strong><span>Catalog values are automatically calculated by quantity. You can edit values for custom meals.</span></div>
              <div class="form-field"><label for="calories">Calories <span class="nutrition-optional">kcal</span></label><input id="calories" name="calories" type="number" min="0" max="100000" step="0.1" placeholder="Optional"></div>
              <div class="form-field"><label for="protein_g">Protein <span class="nutrition-optional">g</span></label><input id="protein_g" name="protein_g" type="number" min="0" max="100000" step="0.1" placeholder="Optional"></div>
              <div class="form-field"><label for="carbohydrates_g">Carbohydrates <span class="nutrition-optional">g</span></label><input id="carbohydrates_g" name="carbohydrates_g" type="number" min="0" max="100000" step="0.1" placeholder="Optional"></div>
              <div class="form-field"><label for="fats_g">Fats <span class="nutrition-optional">g</span></label><input id="fats_g" name="fats_g" type="number" min="0" max="100000" step="0.1" placeholder="Optional"></div>
              <div class="form-status full" id="nutritionStatus" role="status" aria-live="polite"></div>
              <div class="full nutrition-form-footer"><span class="form-help">Your entries are personal records, not medical advice.</span><button class="btn btn-primary" type="submit">Save meal</button></div>
            </form>
          </article>

          <div class="nutrition-side-column">
            <article class="panel nutrition-water-panel">
              <div class="nutrition-panel-heading"><div><span class="nutrition-kicker">HYDRATION</span><h2>Log your water</h2><p>Record a glass or bottle whenever you drink.</p></div><span class="nutrition-water-mark"></span></div>
              <form id="waterForm" class="water-form nutrition-water-form">
                <div class="form-field"><label for="amount_ml">Amount <span class="nutrition-optional">ml</span></label><input id="amount_ml" name="amount_ml" type="number" min="1" max="5000" step="1" placeholder="Enter amount, e.g. 250" required></div>
                <div class="nutrition-quick-add" aria-label="Quick water amounts"><span>Quick add</span><button type="button" data-water-amount="250">250 ml</button><button type="button" data-water-amount="500">500 ml</button><button type="button" data-water-amount="750">750 ml</button></div>
                <div class="form-status" id="waterStatus" role="status" aria-live="polite"></div>
                <button class="btn btn-primary full-width" type="submit">Add water intake</button>
              </form>
              <p class="nutrition-water-note">Hydration needs vary with activity, climate and individual circumstances. Follow your body's needs and any professional advice.</p>
            </article>
            <article class="panel nutrition-history-panel"><div class="nutrition-panel-heading"><div><span class="nutrition-kicker">YOUR JOURNAL</span><h2>Nutrition history</h2><p>Review your saved meals and water intake by date.</p></div></div>
              <div class="nutrition-history-filters">
                <div class="form-field"><label for="nutritionHistoryFrom">From</label><input type="date" id="nutritionHistoryFrom"></div>
                <div class="form-field"><label for="nutritionHistoryTo">To</label><input type="date" id="nutritionHistoryTo"></div>
                <button class="btn btn-secondary" type="button" id="loadNutritionHistory">View history</button>
              </div>
              <p class="nutrition-history-result" id="nutritionHistoryResult" role="status" aria-live="polite">Showing your recent records.</p>
              <div id="nutritionHistory" class="list-stack"><div class="empty-state">Loading nutrition history…</div></div></article>
          </div>
        </div>
        <div class="nutrition-ai-card"><div class="nutrition-ai-symbol">✳</div><div><strong>Want guidance that fits your routine?</strong><p>Explore FitWell AI for workout, nutrition and hydration guidance based on your profile and recorded activity.</p></div><button class="btn btn-secondary" type="button" data-goto="insights">Open AI insights <span aria-hidden="true">→</span></button></div>
      </section>

      <section class="page-section" id="section-progress">
        <div class="section-heading"><div><div class="eyebrow green">HISTORY OVER TIME</div><h1>Progress tracking</h1><p>Record measurements consistently and review changes in your history.</p></div></div>
        <div class="content-split"><article class="panel"><div class="panel-head"><div><h2>Add progress record</h2><p>At least one measurement is required.</p></div></div>
          <form id="progressForm" class="form-layout">
            <div class="form-field full"><label for="recorded_on">Record date</label><input id="recorded_on" name="recorded_on" type="date" required></div>
            <div class="form-field"><label for="weight_kg">Weight (kg)</label><input id="weight_kg" name="weight_kg" type="number" min="1" max="500" step="0.1" placeholder="Optional"></div>
            <div class="form-field"><label for="body_fat_percent">Body fat (%)</label><input id="body_fat_percent" name="body_fat_percent" type="number" min="0" max="100" step="0.1" placeholder="Optional"></div>
            <div class="form-field"><label for="waist_cm">Waist (cm)</label><input id="waist_cm" name="waist_cm" type="number" min="1" max="400" step="0.1" placeholder="Optional"></div>
            <div class="form-field"><label for="hip_cm">Hip (cm)</label><input id="hip_cm" name="hip_cm" type="number" min="1" max="400" step="0.1" placeholder="Optional"></div>
            <div class="form-field"><label for="chest_cm">Chest (cm)</label><input id="chest_cm" name="chest_cm" type="number" min="1" max="400" step="0.1" placeholder="Optional"></div>
            <div class="form-field full"><label for="progress_notes">Notes (optional)</label><textarea id="progress_notes" name="notes" rows="2" maxlength="2000" placeholder="Optional context for this record"></textarea></div>
            <div class="form-status full" id="progressStatus" role="status" aria-live="polite"></div><div class="full form-actions"><span class="form-help">Measurements can fluctuate. Review trends over time rather than one reading.</span><button class="btn btn-primary" type="submit">Save progress</button></div>
          </form>
        </article><article class="panel"><div class="panel-head"><div><h2>Progress history</h2><p>Latest 8 entries</p></div></div><div id="progressHistory" class="list-stack"><div class="empty-state">Loading progress…</div></div></article></div>



        <article class="panel progress-report-panel">
          <div class="panel-head"><div><h2>Progress charts & reports</h2><p>Review your saved measurements and activity records over time.</p></div>
            <div class="progress-report-controls"><label class="sr-only" for="progressReportPeriod">Report period</label><select id="progressReportPeriod"><option value="weekly">Weekly · 7 days</option><option value="monthly">Monthly · 30 days</option></select></div>
          </div>
          <div id="progressReportSummary" class="progress-report-summary"><div class="empty-state">Loading your progress report…</div></div>
          <div class="progress-report-grid">
            <section class="progress-report-chart"><h3>Weight trend</h3><div id="progressWeightChart" class="progress-chart" aria-live="polite"></div></section>
            <section class="progress-report-chart"><h3>Body measurements</h3><div id="progressMeasurementChart" class="progress-chart" aria-live="polite"></div></section>
          </div>
          <p class="form-help">Charts use your saved records only. Missing measurements and activity are not treated as zero.</p>
        </article>

        <article class="panel progress-photos-panel" style="margin-top:22px">
          <div class="panel-head"><div><h2>Progress photos</h2><p>Keep private visual records of your fitness journey. Photos are visible only to your account.</p></div></div>
          <form id="progressPhotoForm" class="form-layout" enctype="multipart/form-data">
            <div class="form-field"><label for="progressPhotoDate">Photo date</label><input id="progressPhotoDate" name="recorded_on" type="date" required></div>
            <div class="form-field"><label for="progressPhotoFile">Choose photo</label><input id="progressPhotoFile" name="photo" type="file" accept="image/jpeg,image/png,image/webp" required></div>
            <div class="form-field full"><label for="progressPhotoCaption">Caption (optional)</label><input id="progressPhotoCaption" name="caption" maxlength="300" placeholder="e.g. Monthly progress check-in"></div>
            <div class="form-status full" id="progressPhotoStatus" role="status" aria-live="polite"></div>
            <div class="form-actions full"><span class="form-help">JPG, PNG, or WEBP · Maximum 8 MB per photo.</span><button class="btn btn-primary" type="submit" id="saveProgressPhoto">Save progress photo</button></div>
          </form>
          <div id="progressPhotoGallery" class="progress-photo-gallery" aria-live="polite"><div class="empty-state">Loading your private photo gallery…</div></div>
        </article>

        <article class="panel progress-analyzer-panel">
          <div class="progress-analyzer-heading">
            <div class="insight-symbol">⌁</div>
            <div>
              <div class="eyebrow green">FITWELL AI · PROGRESS ANALYSIS</div>
              <h2>AI Progress Analyzer</h2>
              <p>Review your body measurements, exercise performance, workout consistency, nutrition tracking, training frequency, and progress toward your fitness goal.</p>
            </div>
          </div>
          <div id="progressAnalyzerReadiness" class="progress-analyzer-readiness" aria-live="polite">
            <div class="empty-state">Checking your available progress records…</div>
          </div>
          <label class="ai-consent progress-analyzer-consent"><input id="progressAnalyzerConsent" type="checkbox"> I agree to send a limited, de-identified summary of my fitness profile and recent records to the configured external AI provider for this analysis. My name, email, account ID, passwords, and free-text notes are not included.</label>
          <div class="progress-analyzer-actions">
            <div id="progressAnalyzerStatus" class="form-status" role="status" aria-live="polite"></div>
            <button class="btn btn-primary" id="analyzeProgressBtn" type="button" disabled>Checking available records…</button>
          </div>
          <div id="progressAnalysisResult" class="progress-analysis-result" aria-live="polite">
            <div class="empty-state">Your latest AI progress analysis will appear here.</div>
          </div>
          <p class="ai-adapt-footnote">Analysis is based on available records, not medical evaluation. Missing logs are treated as unknown rather than missed activity. Plateau findings and trends are withheld when dated measurement history is insufficient.</p>
        </article>

        <article class="panel plateau-detection-panel">
          <div class="progress-analyzer-heading">
            <div class="insight-symbol">⌁</div>
            <div>
              <div class="eyebrow green">FITWELL AI · STALLED-PROGRESS REVIEW</div>
              <h2>AI Plateau Detection</h2>
              <p>Checks whether repeated, comparable weight or exercise-performance records show a possible period of limited progress. A flag is a prompt to review your records, not a diagnosis.</p>
            </div>
          </div>
          <div id="plateauDetectionReadiness" class="plateau-readiness" aria-live="polite">
            <div class="empty-state">Checking the records needed for plateau detection…</div>
          </div>
          <label class="ai-consent plateau-consent"><input id="plateauDetectionConsent" type="checkbox"> I agree to send a limited, de-identified summary of eligible plateau evidence to the configured external AI provider for an explanation. My name, email, account ID, passwords, and free-text notes are not included. If records are insufficient, FitWell will show a local readiness result and will not send an AI request.</label>
          <div class="progress-analyzer-actions">
            <div id="plateauDetectionStatus" class="form-status" role="status" aria-live="polite"></div>
            <button class="btn btn-primary" id="detectPlateauBtn" type="button" disabled>Checking records…</button>
          </div>
          <div id="plateauDetectionResult" class="progress-analysis-result" aria-live="polite">
            <div class="empty-state">Your latest plateau assessment will appear here.</div>
          </div>
          <p class="ai-adapt-footnote">Weight review requires at least 4 different measurement dates over 28 days. Exercise review requires at least 4 completed entries for the same exercise over 21 days. Missing records are treated as unknown. This feature is informational and not medical advice.</p>
        </article>

        <article class="panel predictive-analytics-panel">
          <div class="progress-analyzer-heading">
            <div class="insight-symbol">⌁</div>
            <div>
              <div class="eyebrow green">FITWELL AI · TREND ESTIMATES</div>
              <h2>AI Predictive Analytics</h2>
              <p>Review cautious estimates of weight trends, exercise-performance trends, and workout adherence. Numeric trends are calculated from your dated records; the AI explains the results without changing the calculations.</p>
            </div>
          </div>
          <div id="predictiveAnalyticsReadiness" class="predictive-readiness" aria-live="polite">
            <div class="empty-state">Checking the history needed for predictions…</div>
          </div>
          <label class="ai-consent predictive-consent"><input id="predictiveAnalyticsConsent" type="checkbox"> I agree to send a limited, de-identified summary of the calculated trend estimates to the configured external AI provider for an explanation. My name, email, account ID, passwords, and free-text notes are not included. If records are insufficient, FitWell will show a local readiness result and will not send an AI request.</label>
          <div class="progress-analyzer-actions">
            <div id="predictiveAnalyticsStatus" class="form-status" role="status" aria-live="polite"></div>
            <button class="btn btn-primary" id="generatePredictionsBtn" type="button" disabled>Checking available records…</button>
          </div>
          <div id="predictiveAnalyticsResult" class="progress-analysis-result" aria-live="polite">
            <div class="empty-state">Your latest predictive analysis will appear here.</div>
          </div>
          <p class="ai-adapt-footnote">Weight estimates require at least 4 distinct dated readings across 28 days. Exercise estimates require at least 4 completed entries for the same exercise across 21 days. Adherence trends require at least 8 dated check-ins across 14 days and 6 scheduled-workout statuses. Predictions are estimates, not guarantees or medical advice.</p>
        </article>
      </section>

      <section class="page-section" id="section-plans">
        <div class="section-heading">
          <div>
            <div class="eyebrow green">COACH-SHARED PROGRAMMING</div>
            <h1>My training plan</h1>
            <p>View the training plans your verified coach has made available to you.</p>
          </div>
          <button class="btn btn-primary" id="refreshTrainingPlans" type="button">↻ Refresh plans</button>
        </div>
        <article class="panel plan-visibility-note">
          <div class="insight-symbol">▤</div>
          <div>
            <h2>Plans shared by your coach</h2>
            <p>Only plans marked Active or Completed appear here. Draft plans stay private to the coach until activated.</p>
          </div>
        </article>
        <div id="trainingPlansList" class="training-plan-list">
          <div class="empty-state panel">Loading your training plans…</div>
        </div>
        <div class="disclaimer"><span>ⓘ</span><p>Follow the plan only as appropriate for your abilities and circumstances. Ask your coach to clarify any instruction that is unclear or uncomfortable. FitWell is not a medical diagnosis or treatment service.</p></div>
      </section>

      <section class="page-section" id="section-planprogress">
        <div class="section-heading">
          <div>
            <div class="eyebrow green">SESSION CHECK-INS</div>
            <h1>Plan progress</h1>
            <p>Record completed sessions from an active plan shared by your coach.</p>
          </div>
          <button class="btn btn-primary" id="refreshPlanProgress" type="button">↻ Refresh progress</button>
        </div>
        <article class="panel plan-visibility-note">
          <div class="insight-symbol">✓</div>
          <div>
            <h2>Keep your coach informed</h2>
            <p>Log a session after you have completed it. Your coach can review the entry from your assigned client record. This check-in does not automatically change your coach’s training plan.</p>
          </div>
        </article>
        <div class="content-split plan-progress-layout">
          <article class="panel">
            <div class="panel-head"><div><h2>Log a completed session</h2><p>Choose one of your active coach-shared plans.</p></div></div>
            <form id="planProgressForm" class="form-layout">
              <div class="form-field full"><label for="planProgressPlanId">Active training plan</label><select id="planProgressPlanId" name="training_plan_id" required><option value="">Loading active plans…</option></select></div>
              <div class="form-field full"><label for="planProgressSessionTitle">Session name</label><input id="planProgressSessionTitle" name="session_title" required maxlength="160" placeholder="e.g. Full-body strength session"></div>
              <div class="form-field"><label for="planProgressCompletedOn">Completion date</label><input id="planProgressCompletedOn" name="completed_on" type="date" required></div>
              <div class="form-field"><label for="planProgressDuration">Duration (minutes, optional)</label><input id="planProgressDuration" name="duration_minutes" type="number" min="1" max="600" step="1" placeholder="e.g. 45"></div>
              <div class="form-field"><label for="planProgressDifficulty">Effort level (optional)</label><select id="planProgressDifficulty" name="difficulty"><option value="">Not specified</option><option value="easy">Easy</option><option value="moderate">Moderate</option><option value="hard">Hard</option></select></div>
              <div class="form-field full"><label for="planProgressFeedback">Feedback for your coach (optional)</label><textarea id="planProgressFeedback" name="feedback" rows="4" maxlength="2000" placeholder="How did the session feel? Any exercise that needs clarification?"></textarea></div>
              <div class="form-status full" id="planProgressStatus" role="status" aria-live="polite"></div>
              <div class="form-actions full"><span class="form-help">Only record sessions you actually completed.</span><button class="btn btn-primary" id="savePlanProgressBtn" type="submit">Save session check-in</button></div>
            </form>
          </article>
          <article class="panel">
            <div class="panel-head"><div><h2>Session history</h2><p>Your latest 40 check-ins</p></div></div>
            <div id="planProgressHistory" class="list-stack"><div class="empty-state">Loading session history…</div></div>
          </article>
        </div>
        <div class="disclaimer"><span>ⓘ</span><p>Session check-ins are self-reported. Share accurate information with your coach, and ask for clarification if an exercise or plan instruction is unclear or uncomfortable.</p></div>
      </section>

      <section class="page-section" id="section-coachfeedback">
        <div class="section-heading"><div><div class="eyebrow green">COACH COMMUNICATION</div><h1>Coach feedback &amp; notes</h1><p>Read coaching guidance and next steps your assigned coach has chosen to share with you.</p></div><button class="btn" id="refreshCoachFeedback" type="button">Refresh</button></div>
        <div id="coachFeedbackList" class="list-stack"><div class="empty-state panel">Loading shared feedback…</div></div>
      </section>

      <section class="page-section" id="section-insights">
        <div class="section-heading"><div><div class="eyebrow green">PERSONALIZED SUPPORT</div><h1>AI fitness program</h1><p>FitWell AI analyzes your profile and recent records to build coordinated workout, nutrition, and hydration guidance.</p></div></div>
        <article class="panel insight-intro"><div class="insight-symbol">✳</div><div><h2>Your fitness data powers the AI Core</h2><p>FitWell sends a limited, de-identified summary of your profile and recent records to the configured AI provider. Names, email addresses, account IDs, passwords, and free-text log notes are excluded. Dietary preferences and listed food allergies are included when you enter them.</p></div></article>
        <article class="panel ai-insight-summary-panel">
          <div class="ai-insight-summary-heading">
            <div class="insight-symbol">✳</div>
            <div>
              <div class="eyebrow green">FITWELL AI · UNDERSTAND YOUR RECORDS</div>
              <h2>AI Insight Generator</h2>
              <p>Turn your recorded workouts, exercise performance, nutrition, water intake, check-ins, and progress measurements into a plain-language summary with practical next steps.</p>
            </div>
          </div>
          <label class="ai-consent ai-insight-summary-consent"><input id="aiInsightSummaryConsent" type="checkbox"> I agree to send a limited, de-identified summary of my fitness profile and recent recorded activity to the configured external AI provider for this insight summary. My name, email, account ID, passwords, and free-text notes are not included. Logged nutrition and water values may represent only partial days.</label>
          <div class="ai-insight-summary-actions">
            <div id="aiInsightSummaryStatus" class="form-status" role="status" aria-live="polite"></div>
            <button class="btn btn-primary" id="generateInsightSummaryBtn" type="button">Generate my AI insights</button>
          </div>
          <div id="aiInsightSummaryResult" class="ai-insight-summary-result" aria-live="polite">
            <div class="empty-state">Your generated insight summary will appear here. Saved summaries will also appear in AI insights below.</div>
          </div>
          <p class="ai-adapt-footnote">Insights are based only on recorded information. Missing logs are treated as unknown, not missed activity. This summary does not diagnose conditions, prescribe treatment, or make plateau and prediction claims.</p>
        </article>
        <article class="panel ai-generate-panel">
          <div class="ai-generate-copy">
            <h2>Generate or refresh my personalized program</h2>
            <p>The AI Core builds a weekly workout structure with exercises, sets, repetitions and rest, plus practical nutrition and hydration guidance based on your profile and recent records. Plateau alerts and predictions require enough dated progress history.</p>
            <label class="ai-consent"><input id="aiConsent" type="checkbox"> I understand that AI generation and adaptive reviews send a limited, de-identified profile and fitness-record summary to the configured external AI provider. Adaptive reviews may also include my daily check-in statuses and energy/recovery selections. Dietary preferences and listed food allergies may be included when entered.</label>
            <div id="aiGenerateStatus" class="form-status" role="status" aria-live="polite"></div>
          </div>
          <button class="btn btn-primary" id="generateInsightsBtn" type="button">Generate my AI fitness program</button>
        </article>
        <article class="panel ai-adapt-panel">
          <div class="ai-adapt-heading">
            <div class="insight-symbol">↻</div>
            <div>
              <h2>Adaptive AI progress review</h2>
              <p>After recording exercise performance, meals, water intake, or progress measurements, ask FitWell AI to compare your records with your current program. Workout progression requires at least 3 exercise results across 2 different dates. Evidence-supported updates are published immediately; your coach may optionally edit them.</p>
            </div>
          </div>
          <div id="aiAdaptStatus" class="form-status" role="status" aria-live="polite"></div>
          <button class="btn btn-secondary" id="adaptProgramBtn" type="button">Review progress &amp; adapt my program</button>
          <p class="ai-adapt-footnote">This review is user-initiated to control API costs. FitWell does not call the AI automatically after every log entry. Exercise-performance records are separate from general workout, meal, and water logs; AI recommendations never rewrite any of those records.</p>
        </article>
        <section class="ai-adaptation-history" aria-labelledby="aiAdaptHistoryTitle">
          <div class="section-heading compact"><div><div class="eyebrow green">ADAPTATION HISTORY</div><h2 id="aiAdaptHistoryTitle">Recent AI reviews</h2></div></div>
          <div id="aiAdaptationHistory" class="ai-adaptation-history-list"><div class="empty-state panel">Loading adaptive review history…</div></div>
        </section>
        <div id="aiPendingReviewNotice" class="ai-review-notice hidden" role="status" aria-live="polite"></div>
        <div id="insightList" class="insights-grid"><div class="empty-state panel">Loading insights…</div></div>
        <div class="disclaimer"><span>ⓘ</span><p>AI-generated outputs are informational support, not medical diagnosis or treatment, and do not guarantee fitness outcomes. Review recommendations carefully before changing a routine.</p></div>
      </section>
    </div>
  </main>
</div>
<div class="toast" id="toast" role="status" aria-live="polite"></div>
<script src="../assets/js/exercise-demo-library.js" defer></script>
<script src="dashboard.js" defer></script>
</body></html>
