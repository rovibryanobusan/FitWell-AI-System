<?php
declare(strict_types=1);

require_once __DIR__ . '/../api/_init.php';

$sessionUser = $_SESSION['fitwell_user'] ?? null;

if (!$sessionUser || empty($sessionUser['id'])) {
    header('Location: ../index.html?login=1', true, 302);
    exit;
}

try {
    $pdo = fitwell_pdo();

    $stmt = $pdo->prepare(
        'SELECT id, full_name, role, account_status
         FROM users
         WHERE id = :id
         LIMIT 1'
    );

    $stmt->execute([
        ':id' => (int)$sessionUser['id']
    ]);

    $current = $stmt->fetch();

    if (!$current || $current['account_status'] !== 'active') {
        unset($_SESSION['fitwell_user']);
        header('Location: ../index.html?login=1', true, 302);
        exit;
    }

    if ($current['role'] === 'admin') {
        header('Location: ../admin/index.php', true, 302);
        exit;
    }

    if ($current['role'] === 'fitness_user') {
        header('Location: ../user/index.php', true, 302);
        exit;
    }

    if ($current['role'] !== 'coach') {
        header('Location: ../index.html', true, 302);
        exit;
    }

    $v = $pdo->prepare(
        'SELECT status
         FROM coach_verifications
         WHERE user_id = :id
         LIMIT 1'
    );

    $v->execute([
        ':id' => (int)$current['id']
    ]);

    $status = $v->fetchColumn() ?: 'pending';

    if ($status !== 'verified') {
        header('Location: status.php', true, 302);
        exit;
    }

    $_SESSION['fitwell_user'] = [
        'id' => (int)$current['id'],
        'full_name' => $current['full_name'],
        'role' => 'coach',
        'verification_status' => 'verified'
    ];

    if (empty($_SESSION['fitwell_csrf'])) {
        $_SESSION['fitwell_csrf'] = bin2hex(random_bytes(32));
    }

} catch (Throwable $e) {
    error_log('[FitWell coach page] ' . $e->getMessage());

    http_response_code(500);
    exit('Unable to open the coach dashboard. Check the PHP error log.');
}

function coach_e(string $v): string
{
    return htmlspecialchars(
        $v,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

$name = (string)$current['full_name'];

$initial = mb_strtoupper(
    mb_substr(trim($name) ?: 'C', 0, 1)
);
?>

<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1"
    >

    <meta
        name="csrf-token"
        content="<?= coach_e((string)$_SESSION['fitwell_csrf']) ?>"
    >

    <title>FitWell · Coach Dashboard</title>

    <link rel="stylesheet" href="dashboard.css">
</head>

<body>

<div class="coach-shell">

    <aside class="coach-sidebar" id="sidebar">

        <a class="coach-brand" href="../">
            <span class="brand-mark">F</span>

            <span>
                FitWell
                <small>COACH WORKSPACE</small>
            </span>
        </a>

        <div class="side-label">WORKSPACE</div>

        <nav class="coach-nav">

            <button
                class="nav-item active"
                data-section="overview"
            >
                <span>⌂</span>
                Overview
            </button>

            <button
                class="nav-item"
                data-section="clients"
            >
                <span>♙</span>
                My clients
            </button>

            <button
                class="nav-item"
                data-section="directory"
            >
                <span>⌕</span>
                Client directory
            </button>

            <button
                class="nav-item"
                data-section="ai-summaries"
            >
                <span>✦</span>
                AI summaries &amp; alerts
            </button>

            <button
                class="nav-item"
                data-section="reports"
            >
                <span>▣</span>
                Weekly &amp; monthly reports
            </button>

            <button
                class="nav-item"
                data-section="plans"
            >
                <span>▤</span>
                Training plans
            </button>

            <button
                class="nav-item"
                data-section="recommendations"
            >
                <span>✦</span>
                Recommendations
            </button>

            <button
                class="nav-item"
                data-section="requests"
            >
                <span>＋</span>
                Client requests
            </button>

            <button class="nav-item" data-section="notes"><span>✎</span> Coach notes</button>
            <button class="nav-item" data-section="schedule"><span>◷</span> Schedule</button>

        </nav>

        <div class="sidebar-note">

            <strong>
                <i></i>
                Verified coach
            </strong>

            <p>
                Your credential was approved by a FitWell administrator.
                Client information is limited to active assignments.
            </p>

        </div>

    </aside>

    <main class="coach-main">

        <header class="topbar">

            <button
                id="mobileNav"
                class="mobile-nav"
                aria-label="Open navigation"
            >
                ☰
            </button>

            <div>

                <div class="eyebrow">
                    FITWELL / COACH WORKSPACE
                </div>

                <div
                    class="top-title"
                    id="pageTitle"
                >
                    Overview
                </div>

            </div>

            <div class="top-actions">

                <span class="verified-pill">
                    ✓ Verified coach
                </span>

                <div class="user-chip">

                    <span
                        class="avatar"
                        id="avatar"
                    >
                        <?= coach_e($initial) ?>
                    </span>

                    <span>

                        <strong id="coachName">
                            <?= coach_e($name) ?>
                        </strong>

                        <small>
                            Coach / Trainer
                        </small>

                    </span>

                </div>

                <button
                    class="signout"
                    id="signOutBtn"
                    type="button"
                >
                    Sign out
                </button>

            </div>

        </header>

        <div class="page-wrap">

            <div
                id="globalError"
                class="global-error hidden"
                role="alert"
            ></div>

            <div
                id="toast"
                class="toast"
                role="status"
                aria-live="polite"
            ></div>

            <!-- OVERVIEW -->

            <section
                class="page-section active"
                id="section-overview"
            >

                <div class="welcome-row">

                    <div>

                        <div class="eyebrow green">
                            COACHING OVERVIEW
                        </div>

                        <h1>
                            Welcome back,
                            <span id="welcomeName">
                                <?= coach_e(explode(' ', trim($name))[0] ?: $name) ?>
                            </span>.
                        </h1>

                        <p>
                            Review your active clients, their recent activity,
                            and training plans.
                        </p>

                    </div>

                    <button
                        class="btn btn-primary"
                        data-goto="plans"
                    >
                        ＋ Create training plan
                    </button>

                </div>

                <div class="stats-grid">

                    <article class="stat-card">

                        <div class="stat-label">
                            Active clients
                        </div>

                        <div
                            class="stat-value"
                            id="statClients"
                        >
                            —
                        </div>

                        <div class="stat-note">
                            Currently assigned to you
                        </div>

                    </article>

                    <article class="stat-card">

                        <div class="stat-label">
                            Active plans
                        </div>

                        <div
                            class="stat-value"
                            id="statPlans"
                        >
                            —
                        </div>

                        <div class="stat-note">
                            Training plans in progress
                        </div>

                    </article>

                    <article class="stat-card">

                        <div class="stat-label">
                            Client workouts
                        </div>

                        <div
                            class="stat-value"
                            id="statWorkouts"
                        >
                            —
                        </div>

                        <div class="stat-note">
                            Entries in the last 30 days
                        </div>

                    </article>

                    <article class="stat-card">

                        <div class="stat-label">
                            Pending requests
                        </div>

                        <div
                            class="stat-value"
                            id="statRequests"
                        >
                            —
                        </div>

                        <div class="stat-note">
                            Awaiting administrator review
                        </div>

                    </article>

                </div>

                <div class="panel section-panel">

                    <div class="panel-head">

                        <div>

                            <h2>
                                Recent client activity
                            </h2>

                            <p>
                                Only clients with an active assignment appear here.
                            </p>

                        </div>

                        <button
                            class="text-button"
                            data-goto="clients"
                        >
                            View clients →
                        </button>

                    </div>

                    <div class="table-wrap">

                        <table>

                            <thead>

                                <tr>
                                    <th>Client</th>
                                    <th>Fitness goal</th>
                                    <th>Latest weight</th>
                                    <th>Workouts / 30 days</th>
                                    <th></th>
                                </tr>

                            </thead>

                            <tbody id="overviewClients">

                                <tr>
                                    <td
                                        colspan="5"
                                        class="empty"
                                    >
                                        Loading client data…
                                    </td>
                                </tr>

                            </tbody>

                        </table>

                    </div>

                </div>

                <div class="panel section-panel">

                    <div class="panel-head">

                        <div>

                            <h2>
                                Recent training plans
                            </h2>

                            <p>
                                Your latest saved plans.
                            </p>

                        </div>

                        <button
                            class="text-button"
                            data-goto="plans"
                        >
                            Manage plans →
                        </button>

                    </div>

                    <div
                        id="overviewPlans"
                        class="plan-list"
                    >

                        <div class="empty">
                            Loading plans…
                        </div>

                    </div>

                </div>

            </section>

            <!-- MY CLIENTS -->

            <section
                class="page-section"
                id="section-clients"
            >

                <div class="section-heading">

                    <div>

                        <div class="eyebrow green">
                            CLIENT MANAGEMENT
                        </div>

                        <h1>
                            My clients
                        </h1>

                        <p>
                            Review the profiles and fitness history
                            of clients actively assigned to you.
                        </p>

                    </div>

                    <button
                        class="btn btn-primary"
                        data-goto="requests"
                    >
                        ＋ Request a client
                    </button>

                </div>

                <div class="toolbar">

                    <input
                        id="clientSearch"
                        type="search"
                        placeholder="Search client name or email…"
                        aria-label="Search clients"
                    >

                    <button
                        class="btn"
                        id="refreshClients"
                        type="button"
                    >
                        ↻ Refresh
                    </button>

                </div>

                <div
                    id="clientsGrid"
                    class="clients-grid"
                >

                    <div class="panel empty">
                        Loading clients…
                    </div>

                </div>

            </section>

            <!-- CLIENT DIRECTORY: BASIC PROFILE VISIBILITY FOR VERIFIED COACHES -->
            <section class="page-section" id="section-directory">
                <div class="section-heading">
                    <div>
                        <div class="eyebrow green">COLLABORATIVE COACHING</div>
                        <h1>Client directory</h1>
                        <p>Browse basic profiles of active FitWell fitness users. Detailed records, AI reports, and training-plan actions remain limited to your active assignments.</p>
                    </div>
                    <button class="btn" id="refreshDirectory" type="button">↻ Refresh directory</button>
                </div>
                <div class="toolbar">
                    <input id="directorySearch" type="search" placeholder="Search client name, email, or fitness goal…" aria-label="Search client directory">
                </div>
                <div id="directoryGrid" class="clients-grid">
                    <div class="panel empty">Loading client directory…</div>
                </div>
            </section>

            <!-- COACH AI CLIENT SUMMARIES AND ALERTS -->

            <section
                class="page-section"
                id="section-ai-summaries"
            >
                <div class="section-heading">
                    <div>
                        <div class="eyebrow green">COACH SUPPORT · AI-ASSISTED REVIEW</div>
                        <h1>AI client summaries &amp; alerts</h1>
                        <p>Review a concise summary of an actively assigned client's recorded fitness activity, data gaps, and possible follow-up points.</p>
                    </div>
                    <button class="btn" id="refreshCoachAiHistory" type="button">↻ Refresh history</button>
                </div>

                <div class="coach-ai-privacy-note">
                    <strong>Client privacy and coach oversight</strong>
                    <p>Only choose a client who is actively assigned to you. Before generating a report, confirm that the client has been informed and has authorized this limited, de-identified review by the external AI provider. Names, emails, account IDs, passwords, and free-text notes are not sent. AI summaries and alerts are advisory; they do not diagnose or change client plans.</p>
                </div>

                <article class="panel coach-ai-generator-panel">
                    <div class="panel-head">
                        <div>
                            <h2>Generate a client summary</h2>
                            <p>FitWell calculates activity metrics locally. AI explains the aggregated evidence for coach review.</p>
                        </div>
                    </div>
                    <div class="coach-ai-form-grid">
                        <label class="coach-ai-field" for="coachAiSummaryClient">
                            <span>Active assigned client</span>
                            <select id="coachAiSummaryClient">
                                <option value="">Choose a client</option>
                            </select>
                        </label>
                        <div class="coach-ai-field coach-ai-consent-field">
                            <label class="coach-ai-consent" for="coachAiSummaryConsent">
                                <input type="checkbox" id="coachAiSummaryConsent" value="1">
                                <span>I confirm this client has been informed and authorized sharing this limited, de-identified fitness summary with the configured external AI provider for coach review.</span>
                            </label>
                        </div>
                    </div>
                    <div class="coach-ai-action-row">
                        <div id="coachAiSummaryStatus" class="coach-ai-status" aria-live="polite">Choose an active client to begin.</div>
                        <button class="btn btn-primary" id="generateCoachAiSummary" type="button">Generate AI client summary</button>
                    </div>
                </article>

                <div id="coachAiSummaryResult" class="coach-ai-result" aria-live="polite">
                    <div class="panel empty">Your latest client summary and locally generated alerts will appear here.</div>
                </div>

                <article class="panel coach-ai-history-panel">
                    <div class="panel-head">
                        <div>
                            <h2>Recent saved summaries</h2>
                            <p>Reports are visible only to the coach who generated them while the client remains actively assigned.</p>
                        </div>
                    </div>
                    <div id="coachAiSummaryHistory" class="coach-ai-history-list">
                        <div class="empty">Loading saved summaries…</div>
                    </div>
                </article>

                <div class="recommendation-note">
                    <strong>Important</strong>
                    <p>Alerts describe the presence or absence of FitWell records, not the client's real-world behavior or health status. Review context with the client before taking action. Do not use this feature as a medical assessment.</p>
                </div>
            </section>

            <!-- AI-ASSISTED WEEKLY AND MONTHLY COACH REPORTS -->

            <section class="page-section" id="section-reports">
                <div class="section-heading">
                    <div>
                        <div class="eyebrow green">COACH SUPPORT · PERIODIC REPORTING</div>
                        <h1>Weekly &amp; monthly reports</h1>
                        <p>Compare an actively assigned client's recorded activity with the immediately preceding period of equal length.</p>
                    </div>
                    <button class="btn" id="refreshPeriodicReportHistory" type="button">↻ Refresh reports</button>
                </div>

                <div class="coach-ai-privacy-note">
                    <strong>Client privacy and coach oversight</strong>
                    <p>Before generating a report, confirm the client has been informed and authorized this limited, de-identified review by the external AI provider. Names, emails, account IDs, passwords, food names, and free-text notes are not sent. AI reports are advisory and do not diagnose or change client plans.</p>
                </div>

                <article class="panel coach-ai-generator-panel">
                    <div class="panel-head">
                        <div>
                            <h2>Generate a periodic report</h2>
                            <p>Weekly means the rolling 7 days ending today. Monthly means the rolling 30 days ending today. Each report compares the same length of time immediately before it.</p>
                        </div>
                    </div>
                    <div class="coach-ai-form-grid">
                        <label class="coach-ai-field" for="periodicReportClient">
                            <span>Active assigned client</span>
                            <select id="periodicReportClient">
                                <option value="">Choose a client</option>
                            </select>
                        </label>
                        <label class="coach-ai-field" for="periodicReportType">
                            <span>Reporting period</span>
                            <select id="periodicReportType">
                                <option value="weekly">Weekly · rolling 7 days</option>
                                <option value="monthly">Monthly · rolling 30 days</option>
                            </select>
                        </label>
                    </div>
                    <div class="coach-ai-consent-field periodic-report-consent-field">
                        <label class="coach-ai-consent" for="periodicReportConsent">
                            <input type="checkbox" id="periodicReportConsent" value="1">
                            <span>I confirm this client has been informed and authorized sharing this limited, de-identified periodic fitness summary with the configured external AI provider for coach review.</span>
                        </label>
                    </div>
                    <div class="coach-ai-action-row">
                        <div id="periodicReportStatus" class="coach-ai-status" aria-live="polite">Choose an active client and reporting period to begin.</div>
                        <button class="btn btn-primary" id="generatePeriodicReport" type="button">Generate periodic report</button>
                    </div>
                </article>

                <div id="periodicReportResult" class="coach-ai-result" aria-live="polite">
                    <div class="panel empty">Your generated weekly or monthly report will appear here.</div>
                </div>

                <article class="panel coach-ai-history-panel">
                    <div class="panel-head">
                        <div>
                            <h2>Saved weekly &amp; monthly reports</h2>
                            <p>Only reports created by your coach account for currently active client assignments are available here.</p>
                        </div>
                    </div>
                    <div id="periodicReportHistory" class="coach-ai-history-list">
                        <div class="empty">No periodic reports loaded yet.</div>
                    </div>
                </article>

                <div class="recommendation-note">
                    <strong>Important</strong>
                    <p>Period comparisons summarize FitWell records only. Missing logs do not prove that a client missed activity. Review context with the client before making coaching decisions; reports do not automatically modify training, nutrition, or hydration plans.</p>
                </div>
            </section>

            <!-- TRAINING PLANS -->

            <section
                class="page-section"
                id="section-plans"
            >

                <div class="section-heading">

                    <div>

                        <div class="eyebrow green">
                            PROGRAMMING
                        </div>

                        <h1>
                            Training plans
                        </h1>

                        <p>
                            Create and manage plans for clients
                            actively assigned to you.
                        </p>

                    </div>

                </div>

                <div class="plans-layout">

                    <!-- CREATE PLAN FORM -->

                    <article class="panel form-panel">

                        <div class="panel-head">

                            <div>

                                <h2 id="planFormHeading">
                                    Create training plan
                                </h2>

                                <p>
                                    Plan details are written and reviewed by the coach.
                                </p>

                            </div>

                        </div>

                        <form
                            id="planForm"
                            class="form-grid"
                        >
                            <input type="hidden" name="action" id="planAction" value="create">
                            <input type="hidden" name="plan_id" id="planId" value="">

                            <!-- CLIENT -->

                            <div class="form-field full">

                                <label for="planClient">
                                    Client
                                </label>

                                <select
                                    id="planClient"
                                    name="client_id"
                                    required
                                >

                                    <option value="">
                                        Choose an active client
                                    </option>

                                </select>

                            </div>

                            <!-- TITLE -->

                            <div class="form-field full">

                                <label for="planTitle">
                                    Plan title
                                </label>

                                <input
                                    id="planTitle"
                                    name="title"
                                    maxlength="160"
                                    required
                                    placeholder="e.g. Beginner Strength — 4 weeks"
                                >

                            </div>

                            <!-- GOAL -->

                            <div class="form-field full">

                                <label for="planGoal">
                                    Main goal
                                </label>

                                <input
                                    id="planGoal"
                                    name="goal"
                                    maxlength="255"
                                    required
                                    placeholder="e.g. Build strength and consistency"
                                >

                            </div>

                            <!-- DATES -->

                            <div class="form-field">

                                <label for="planStart">
                                    Start date
                                </label>

                                <input
                                    id="planStart"
                                    name="start_date"
                                    type="date"
                                    required
                                >

                            </div>

                            <div class="form-field">

                                <label for="planEnd">
                                    End date (optional)
                                </label>

                                <input
                                    id="planEnd"
                                    name="end_date"
                                    type="date"
                                >

                            </div>

                            <!-- STATUS -->

                            <div class="form-field">

                                <label for="planStatus">
                                    Initial status
                                </label>

                                <select
                                    id="planStatus"
                                    name="status"
                                >

                                    <option value="draft">
                                        Draft
                                    </option>

                                    <option value="active">
                                        Active
                                    </option>

                                </select>

                            </div>

                            <!-- PLAN DETAILS -->

                            <div class="form-field full">

                                <label for="planDetails">
                                    Plan details
                                </label>

                                <textarea
                                    id="planDetails"
                                    name="plan_details"
                                    rows="7"
                                    maxlength="6000"
                                    required
                                    placeholder="Outline the schedule, exercises, sets/repetitions, rest, progression, and any coaching notes. Use professional judgment and safety considerations."
                                ></textarea>

                                <small>
                                    Do not include medical diagnoses
                                    or unnecessary sensitive information.
                                </small>

                            </div>

                            <!-- EXERCISE GUIDE -->

                            <div class="form-field full">

                                <label for="planExercises">
                                    Exercise Guide
                                </label>

                                <textarea
                                    id="planExercises"
                                    name="exercise_data"
                                    rows="8"
                                    maxlength="6000"
                                    placeholder="Enter one exercise per line:
Bodyweight Squat | 3 | 12 | 60
Push-up | 3 | 10 | 60
Forward Lunge | 3 | 10 | 60
Forearm Plank | 3 | 30 sec | 60"
                                ></textarea>

                                <small>
                                    Format: Exercise name | Sets | Reps or duration | Rest in seconds.
                                    Use one exercise per line.
                                </small>

                            </div>

                            <!-- FORM STATUS -->

                            <div
                                id="planStatusMessage"
                                class="form-status full"
                                role="status"
                                aria-live="polite"
                            ></div>

                            <!-- FORM ACTIONS -->

                            <div class="form-actions full">

                                <span class="form-help">
                                    Only clients with an active assignment
                                    can receive a plan.
                                </span>

                                <button class="btn btn-primary" id="planSubmit" type="submit">Save plan</button>
                                <button class="btn" id="cancelPlanEdit" type="button" hidden>Cancel edit</button>

                            </div>

                        </form>

                    </article>

                    <!-- SAVED PLANS -->

                    <article class="panel saved-plans">

                        <div class="panel-head">

                            <div>

                                <h2>
                                    Saved plans
                                </h2>

                                <p>
                                    Edit plan details and manage its status as work progresses.
                                </p>

                            </div>

                            <button
                                class="text-button"
                                id="refreshPlans"
                                type="button"
                            >
                                Refresh
                            </button>

                        </div>

                        <div
                            id="plansList"
                            class="plan-list"
                        >

                            <div class="empty">
                                Loading plans…
                            </div>

                        </div>

                    </article>

                </div>

            </section>

            <!-- AI-GENERATED RECOMMENDATIONS -->
            <section class="page-section" id="section-recommendations">
                <div class="section-heading">
                    <div>
                        <div class="eyebrow green">PERSONALIZED CLIENT GUIDANCE</div>
                        <h1>Recommendations</h1>
                        <p>AI-generated recommendations wait here for your review. Edit, approve, or reject each recommendation before it is shared with the client.</p>
                    </div>
                    <button class="btn" id="refreshRecommendations" type="button">↻ Refresh</button>
                </div>

                <div id="recommendationError" class="global-error hidden" role="alert"></div>

                <div class="recommendations-layout">
                    <article class="panel">
                        <div class="panel-head">
                            <div>
                                <h2>Pending coach review</h2>
                                <p>These AI-generated recommendations are not visible to clients until you approve them.</p>
                            </div>
                            <span class="tag" id="pendingRecommendationCount">0 pending</span>
                        </div>
                        <div id="pendingRecommendations" class="ai-recommendation-list">
                            <div class="empty">Loading recommendations awaiting review…</div>
                        </div>
                    </article>
                    <article class="panel">
                        <div class="panel-head">
                            <div>
                                <h2>Published recommendations</h2>
                                <p>These recommendations have been approved or were published before coach review was introduced. You can still edit them.</p>
                            </div>
                            <span class="tag" id="publishedRecommendationCount">0 published</span>
                        </div>
                        <div id="publishedRecommendations" class="ai-recommendation-list">
                            <div class="empty">Loading published AI recommendations…</div>
                        </div>
                    </article>
                </div>

                <div class="recommendation-note">
                    <strong>Important</strong>
                    <p>AI outputs are informational guidance, not medical advice. Review for accuracy, suitability, and safety. This workflow does not create workout, meal, or water log entries.</p>
                </div>
            </section>

            <!-- CLIENT REQUESTS -->

            <section
                class="page-section"
                id="section-requests"
            >

                <div class="section-heading">

                    <div>

                        <div class="eyebrow green">
                            CLIENT ASSIGNMENTS
                        </div>

                        <h1>
                            Client requests
                        </h1>

                        <p>
                            Request a client assignment.
                            An administrator must approve the request
                            before client records are available.
                        </p>

                    </div>

                </div>

                <div class="request-grid">

                    <!-- REQUEST FORM -->

                    <article class="panel form-panel">

                        <div class="panel-head">

                            <div>

                                <h2>
                                    Request client assignment
                                </h2>

                                <p>
                                    Enter the email address
                                    the client uses for FitWell.
                                </p>

                            </div>

                        </div>

                        <form
                            id="requestForm"
                            class="form-grid"
                        >

                            <div class="form-field full">

                                <label for="clientEmail">
                                    Client email address
                                </label>

                                <input
                                    id="clientEmail"
                                    name="client_email"
                                    type="email"
                                    maxlength="190"
                                    required
                                    placeholder="client@example.com"
                                >

                            </div>

                            <div
                                class="form-status full"
                                id="requestStatusMessage"
                                role="status"
                                aria-live="polite"
                            ></div>

                            <div class="form-actions full">

                                <span class="form-help">
                                    The client must have an active
                                    Fitness User account.
                                </span>

                                <button
                                    class="btn btn-primary"
                                    type="submit"
                                >
                                    Submit request
                                </button>

                            </div>

                        </form>

                    </article>

                    <!-- REQUEST HISTORY -->

                    <article class="panel">

                        <div class="panel-head">

                            <div>

                                <h2>
                                    Assignment history
                                </h2>

                                <p>
                                    Approval is controlled by a FitWell administrator.
                                </p>

                            </div>

                        </div>

                        <div
                            id="requestsList"
                            class="request-list"
                        >

                            <div class="empty">
                                Loading requests…
                            </div>

                        </div>

                    </article>

                </div>

            </section>

            <section class="page-section" id="section-notes">
                <div class="section-heading"><div><div class="eyebrow green">CLIENT MANAGEMENT</div><h1>Coach notes</h1><p>Write private notes or share coaching feedback with an actively assigned client.</p></div></div>
                <div class="panel form-panel">
                    <div class="panel-head"><div><h2>Add a client note</h2><p>Record observations, follow-ups, or coaching guidance.</p></div></div>
                    <form id="coachNoteForm" class="form-grid">
                        <div class="form-field"><label for="noteClient">Assigned client</label><select id="noteClient" required><option value="">Choose a client</option></select></div>
                        <div class="form-field"><label for="noteDate">Note date</label><input id="noteDate" type="date" required></div>
                        <div class="form-field full"><label for="noteTitle">Title</label><input id="noteTitle" maxlength="160" required placeholder="e.g. Form review and next steps"></div>
                        <div class="form-field full"><label for="noteBody">Note</label><textarea id="noteBody" rows="4" maxlength="5000" required placeholder="Write your coaching note..."></textarea></div>
                        <div class="form-field full"><label><input id="noteShareWithClient" type="checkbox" value="shared"> Share with client — visible in the client's User Dashboard</label><small>Leave unchecked to keep this note private to you.</small></div>
                        <div class="form-status full" id="coachNoteStatus" role="status"></div>
                        <div class="form-actions full"><button class="btn btn-primary" type="submit">Save note</button></div>
                    </form>
                </div>
                <div class="panel"><div class="panel-head"><div><h2>Saved notes</h2><p>Private notes are coach-only; shared notes are also visible to the assigned client.</p></div><button class="btn" id="refreshCoachNotes" type="button">Refresh</button></div><div id="coachNotesList" class="request-list"><div class="empty">Loading notes…</div></div></div>
            </section>

            <section class="page-section" id="section-schedule">
                <div class="section-heading"><div><div class="eyebrow green">COACH WORKSPACE</div><h1>Schedule management</h1><p>Create and manage coaching sessions and follow-up appointments.</p></div></div>
                <div class="panel form-panel">
                    <div class="panel-head"><div><h2>Schedule a session</h2><p>Appointments are stored in your coach calendar.</p></div></div>
                    <form id="coachScheduleForm" class="form-grid">
                        <input id="scheduleEventId" type="hidden" value="">
                        <div class="form-field"><label for="scheduleClient">Client (optional)</label><select id="scheduleClient"><option value="">General / unavailable</option></select></div>
                        <div class="form-field"><label for="scheduleTitle">Session title</label><input id="scheduleTitle" maxlength="160" required placeholder="e.g. Weekly progress review"></div>
                        <div class="form-field"><label for="scheduleDate">Date</label><input id="scheduleDate" type="date" required></div>
                        <div class="form-field"><label for="scheduleStart">Start time</label><input id="scheduleStart" type="time" required></div>
                        <div class="form-field"><label for="scheduleEnd">End time</label><input id="scheduleEnd" type="time" required></div>
                        <div class="form-field"><label for="scheduleLocation">Location / meeting link</label><input id="scheduleLocation" maxlength="500" placeholder="Gym, online meeting link, etc."></div>
                        <div class="form-field full"><label for="scheduleDetails">Details (optional)</label><textarea id="scheduleDetails" rows="3" maxlength="3000" placeholder="Session agenda or preparation notes"></textarea></div>
                        <div class="form-status full" id="coachScheduleStatus" role="status"></div>
                        <div class="form-actions full"><button class="btn btn-primary" id="saveCoachSchedule" type="submit">Save schedule</button><button class="btn hidden" id="cancelScheduleEdit" type="button">Cancel editing</button></div>
                    </form>
                </div>
                <div class="panel"><div class="panel-head"><div><h2>Scheduled sessions</h2><p>Edit or reschedule upcoming sessions, mark completed sessions, or cancel appointments.</p></div><button class="btn" id="refreshCoachSchedule" type="button">Refresh</button></div><div id="coachScheduleList" class="request-list"><div class="empty">Loading schedule…</div></div></div>
            </section>

        </div>

    </main>

</div>

<!-- CLIENT MODAL -->

<div
    id="clientModal"
    class="modal-backdrop hidden"
    role="dialog"
    aria-modal="true"
    aria-labelledby="clientModalTitle"
>

    <div class="modal">

        <div class="modal-head">

            <div>

                <div class="eyebrow green">
                    CLIENT RECORD
                </div>

                <h2 id="clientModalTitle">
                    Client details
                </h2>

            </div>

            <button
                class="icon-close"
                id="closeClientModal"
                type="button"
                aria-label="Close"
            >
                ×
            </button>

        </div>

        <div id="clientModalBody">

            <div class="empty">
                Loading client details…
            </div>

        </div>

    </div>

</div>

<script src="../assets/js/exercise-demo-library.js" defer></script>
<script src="dashboard.js?v=20261207-coach-nutrition-review" defer></script>

</body>
</html>
