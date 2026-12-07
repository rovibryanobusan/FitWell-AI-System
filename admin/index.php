<?php
declare(strict_types=1);

require_once __DIR__ . '/../api/_init.php';

$sessionUser = $_SESSION['fitwell_user'] ?? null;

if (!$sessionUser || empty($sessionUser['id']) || ($sessionUser['role'] ?? '') !== 'admin') {
    header('Location: ../index.html?login=1');
    exit;
}

try {
    $pdo = fitwell_pdo();

    $check = $pdo->prepare(
        "SELECT id, full_name, email, role, account_status
         FROM users WHERE id = :id LIMIT 1"
    );

    $check->execute([':id' => (int)$sessionUser['id']]);
    $admin = $check->fetch();

    if (
        !$admin ||
        $admin['role'] !== 'admin' ||
        $admin['account_status'] !== 'active'
    ) {
        unset($_SESSION['fitwell_user']);
        header('Location: ../index.html?login=1');
        exit;
    }

    if (empty($_SESSION['fitwell_csrf'])) {
        $_SESSION['fitwell_csrf'] = bin2hex(random_bytes(32));
    }

} catch (Throwable $e) {
    error_log('[FitWell admin dashboard] ' . $e->getMessage());
    http_response_code(500);
    exit('Unable to open the admin dashboard. Check the PHP error log and database connection.');
}

function e(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="csrf-token" content="<?= e((string)$_SESSION['fitwell_csrf']) ?>">
<title>FitWell · Admin Dashboard</title>

<style>
:root {
    --ink:#14231d;
    --muted:#718078;
    --green:#0ebd82;
    --green-dark:#08784f;
    --bg:#f4f8f5;
    --line:#e0e9e3;
    --card:#fff;
    --nav:#10221b;
    --amber:#b87916;
    --red:#bd4249;
    --blue:#2768a5;
    font-family:Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",sans-serif;
    color:var(--ink);
}

* { box-sizing:border-box; }

body {
    margin:0;
    background:var(--bg);
}

button,input,select { font:inherit; }
button { cursor:pointer; }

.layout {
    min-height:100vh;
    display:grid;
    grid-template-columns:238px 1fr;
}

.sidebar {
    background:var(--nav);
    color:#eaf5ee;
    padding:27px 17px;
    display:flex;
    flex-direction:column;
    gap:26px;
}

.brand {
    display:flex;
    align-items:center;
    gap:10px;
    font-size:20px;
    font-weight:800;
    padding:0 8px;
}

.brand-mark {
    width:30px;
    height:30px;
    border-radius:10px;
    background:var(--green);
    color:#052e20;
    display:grid;
    place-items:center;
    font-weight:900;
}

.nav-label {
    font-size:10px;
    text-transform:uppercase;
    letter-spacing:.14em;
    color:#89a99a;
    padding:0 11px;
    margin-bottom:8px;
}

.nav-item {
    display:flex;
    align-items:center;
    gap:11px;
    padding:12px 11px;
    border-radius:10px;
    color:#cce0d4;
    text-decoration:none;
    font-size:13px;
    margin:3px 0;
}

.nav-item:hover { background:#19382c; }

.nav-item.active {
    background:#1b3d30;
    color:white;
}

.nav-icon {
    width:20px;
    text-align:center;
    color:var(--green);
    font-weight:800;
}

.side-note {
    margin-top:auto;
    padding:13px;
    border:1px solid #2e4b3e;
    border-radius:12px;
    color:#a6c2b2;
    font-size:11px;
    line-height:1.55;
}

.main { min-width:0; }

.topbar {
    min-height:76px;
    display:flex;
    align-items:center;
    justify-content:space-between;
    background:#fff;
    border-bottom:1px solid var(--line);
    padding:12px 34px;
    gap:20px;
}

.crumb {
    font-size:12px;
    color:var(--muted);
}

.crumb strong {
    color:var(--ink);
    font-size:14px;
    display:block;
    margin-top:4px;
}

.admin-user {
    display:flex;
    align-items:center;
    gap:10px;
    font-size:12px;
}

.avatar {
    width:34px;
    height:34px;
    border-radius:50%;
    background:#dbf7eb;
    color:var(--green-dark);
    display:grid;
    place-items:center;
    font-weight:800;
}

.btn {
    border:1px solid var(--line);
    background:white;
    color:var(--ink);
    padding:9px 12px;
    border-radius:9px;
    font-weight:650;
    font-size:12px;
}

.btn:hover { border-color:#a9cabb; }

.btn.primary {
    background:var(--green);
    border-color:var(--green);
    color:#063c2a;
}

.btn.danger {
    color:var(--red);
    border-color:#f1cacc;
    background:#fffafa;
}

.btn.small {
    padding:7px 9px;
    font-size:11px;
}

.content {
    padding:30px 34px 38px;
    max-width:1460px;
    margin:auto;
}

.eyebrow {
    font-size:10px;
    letter-spacing:.12em;
    text-transform:uppercase;
    color:var(--green-dark);
    font-weight:800;
}

.heading-row {
    display:flex;
    justify-content:space-between;
    align-items:end;
    gap:20px;
    margin-bottom:24px;
}

.heading-row h1 {
    font-size:29px;
    letter-spacing:-.04em;
    margin:7px 0 5px;
}

.heading-row p {
    margin:0;
    color:var(--muted);
    font-size:13px;
}

.stat-grid {
    display:grid;
    grid-template-columns:repeat(4,minmax(0,1fr));
    gap:14px;
    margin-bottom:24px;
}

.stat {
    background:#fff;
    border:1px solid var(--line);
    border-radius:15px;
    padding:18px 19px;
}

.stat-top {
    display:flex;
    justify-content:space-between;
    align-items:center;
    color:var(--muted);
    font-size:12px;
}

.stat-dot {
    width:9px;
    height:9px;
    border-radius:50%;
    background:var(--green);
}

.stat-number {
    font-size:29px;
    font-weight:800;
    letter-spacing:-.04em;
    margin-top:13px;
}

.stat-caption {
    font-size:11px;
    color:var(--muted);
    margin-top:3px;
}

.panel {
    background:white;
    border:1px solid var(--line);
    border-radius:15px;
    overflow:hidden;
    margin-bottom:20px;
}

.panel-head {
    padding:19px 21px;
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:14px;
    border-bottom:1px solid var(--line);
}

.panel-head h2 {
    font-size:15px;
    margin:0 0 5px;
}

.panel-head p {
    font-size:11px;
    color:var(--muted);
    margin:0;
}

.tools {
    display:flex;
    gap:9px;
    align-items:center;
    flex-wrap:wrap;
}

.search {
    width:min(270px,45vw);
    height:37px;
    border:1px solid var(--line);
    border-radius:9px;
    padding:0 11px;
    outline:none;
    font-size:12px;
}

.search:focus,
.filter:focus {
    border-color:var(--green);
    box-shadow:0 0 0 3px #0ebd821b;
}

.filter {
    height:37px;
    border:1px solid var(--line);
    border-radius:9px;
    padding:0 10px;
    background:#fff;
    font-size:12px;
}

.table-wrap { overflow-x:auto; }

table {
    width:100%;
    border-collapse:collapse;
    min-width:860px;
}

th {
    text-align:left;
    background:#f9fbfa;
    color:#738078;
    font-size:10px;
    letter-spacing:.04em;
    text-transform:uppercase;
    font-weight:750;
    padding:12px 16px;
}

td {
    padding:15px 16px;
    border-top:1px solid #edf1ee;
    vertical-align:middle;
    font-size:12px;
}

tr:hover td { background:#fcfefd; }

.name {
    font-weight:750;
    font-size:12px;
}

.email {
    font-size:11px;
    color:var(--muted);
    margin-top:4px;
}

.subtle {
    color:var(--muted);
    font-size:11px;
    line-height:1.55;
}

.status {
    display:inline-flex;
    align-items:center;
    gap:6px;
    padding:6px 9px;
    border-radius:999px;
    font-size:10px;
    font-weight:800;
    white-space:nowrap;
}

.status:before {
    content:"";
    width:6px;
    height:6px;
    background:currentColor;
    border-radius:50%;
}

.status.pending { background:#fff3d7;color:#98630c; }
.status.needs_info { background:#e8f2ff;color:#2864a4; }
.status.verified { background:#e0f6e9;color:#177345; }
.status.rejected { background:#fbe8e8;color:#b33940; }

.actions {
    display:flex;
    gap:6px;
    align-items:center;
    flex-wrap:wrap;
}

.empty,.loading,.error {
    padding:40px 18px;
    text-align:center;
    color:var(--muted);
    font-size:13px;
}

.error { color:var(--red); }

.notice {
    margin-bottom:18px;
    border-radius:10px;
    padding:12px 14px;
    font-size:12px;
    display:none;
}

.notice.show { display:block; }
.notice.success { background:#e3f7ec;color:#17663e; }
.notice.error { background:#ffecee;color:#a52c35; }

.footer-note {
    font-size:11px;
    color:var(--muted);
    margin-top:17px;
    line-height:1.55;
}

.view-hidden { display:none !important; }

.security-summary {
    display:grid;
    grid-template-columns:repeat(2,minmax(0,1fr));
    gap:14px;
    margin-bottom:18px;
}

.security-card {
    border:1px solid var(--line);
    border-radius:12px;
    padding:16px;
    background:#fff;
}

.security-card h3 {
    margin:0 0 8px;
    font-size:13px;
}

.security-card p {
    margin:0;
    color:var(--muted);
    font-size:11px;
    line-height:1.6;
}

.log-note {
    max-width:300px;
    white-space:normal;
    overflow-wrap:anywhere;
}

@media(max-width:1050px) {
    .layout { grid-template-columns:190px 1fr; }
    .content { padding:24px 20px; }
    .topbar { padding:12px 20px; }
    .stat-grid { grid-template-columns:repeat(2,minmax(0,1fr)); }
}

@media(max-width:700px) {
    .layout { grid-template-columns:1fr; }
    .sidebar { padding:13px 16px;gap:10px; }
    .brand { font-size:18px; }
    .nav-group,.side-note { display:none; }
    .topbar { height:auto;padding:13px 16px; }
    .content { padding:20px 13px; }
    .heading-row { display:block; }
    .heading-row .btn { margin-top:14px; }
    .stat-grid { gap:9px; }
    .stat { padding:13px; }
    .stat-number { font-size:24px; }
    .panel-head { align-items:flex-start;flex-direction:column; }
    .tools { width:100%; }
    .search { width:100%;flex:1; }
    .filter { flex:1; }
    .security-summary { grid-template-columns:1fr; }
}
</style>
</head>

<body>
<div class="layout">

<aside class="sidebar">
    <div class="brand">
        <span class="brand-mark">F</span>
        <span>FitWell <span style="font-weight:400;color:#9eb9ab;font-size:12px">Admin</span></span>
    </div>

    <div class="nav-group">
        <div class="nav-label">Workspace</div>
        <a class="nav-item" href="../index.html">
            <span class="nav-icon">⌂</span>Public website
        </a>
        <a class="nav-item" href="console.php">
            <span class="nav-icon">▦</span>Admin control center
        </a>
        <a class="nav-item active" href="index.php">
            <span class="nav-icon">✓</span>Coach verification
        </a>
    </div>

    <div class="nav-group">
        <div class="nav-label">Administration</div>
        <a class="nav-item active" href="#applications" id="applicationsNav">
            <span class="nav-icon">▤</span>Applications
        </a>
        <a class="nav-item" href="#security-notes" id="securityNotesNav">
            <span class="nav-icon">◇</span>Security notes
        </a>
        <a class="nav-item" href="assignments.php">
            <span class="nav-icon">⇄</span>Client assignments
        </a>
    </div>

    <div class="side-note">
        Coach credentials are private. Review applications carefully and confirm
        the issuing organization where possible. Do not treat document upload
        alone as proof of qualification.
    </div>
</aside>

<main class="main">

<header class="topbar">
    <div class="crumb">
        Administration
        <strong id="breadcrumbTitle">Coach verification</strong>
    </div>

    <div class="admin-user">
        <div class="avatar">
            <?= e(mb_strtoupper(mb_substr((string)$admin['full_name'], 0, 1))) ?>
        </div>
        <div>
            <strong><?= e((string)$admin['full_name']) ?></strong>
            <div class="subtle">Administrator</div>
        </div>
        <button class="btn" id="logoutBtn" type="button">Sign out</button>
    </div>
</header>

<section class="content">

<div id="notice" class="notice" role="status" aria-live="polite"></div>

<!-- APPLICATIONS VIEW -->
<div id="applicationsView">

    <div class="heading-row">
        <div>
            <div class="eyebrow">FitWell administration</div>
            <h1>Coach verification</h1>
            <p>Review credentials before granting verified coach privileges.</p>
        </div>
        <button class="btn primary" id="refreshBtn" type="button">
            ↻ Refresh applications
        </button>
    </div>

    <div class="stat-grid">
        <div class="stat">
            <div class="stat-top">Pending review <span class="stat-dot" style="background:#d79a25"></span></div>
            <div id="countPending" class="stat-number">—</div>
            <div class="stat-caption">Awaiting admin decision</div>
        </div>

        <div class="stat">
            <div class="stat-top">Needs information <span class="stat-dot" style="background:#4e8bd2"></span></div>
            <div id="countNeedsInfo" class="stat-number">—</div>
            <div class="stat-caption">Waiting for more details</div>
        </div>

        <div class="stat">
            <div class="stat-top">Verified <span class="stat-dot" style="background:#19a363"></span></div>
            <div id="countVerified" class="stat-number">—</div>
            <div class="stat-caption">Approved credentials</div>
        </div>

        <div class="stat">
            <div class="stat-top">Rejected <span class="stat-dot" style="background:#d95860"></span></div>
            <div id="countRejected" class="stat-number">—</div>
            <div class="stat-caption">Not approved</div>
        </div>
    </div>

    <section class="panel" id="applications">
        <div class="panel-head">
            <div>
                <h2>Coach applications</h2>
                <p>Credential information and review status from your FitWell database.</p>
            </div>

            <div class="tools">
                <input
                    id="searchInput"
                    class="search"
                    type="search"
                    placeholder="Search name, email, credential…"
                    aria-label="Search coach applications"
                >

                <select id="statusFilter" class="filter" aria-label="Filter status">
                    <option value="all">All statuses</option>
                    <option value="pending">Pending</option>
                    <option value="needs_info">Needs information</option>
                    <option value="verified">Verified</option>
                    <option value="rejected">Rejected</option>
                </select>
            </div>
        </div>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Coach</th>
                        <th>Credential</th>
                        <th>Submitted</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody id="applicationsBody">
                    <tr><td colspan="5" class="loading">Loading coach applications…</td></tr>
                </tbody>
            </table>
        </div>
    </section>

    <p class="footer-note">
        Security reminder: approve only after reviewing the document and checking
        the credential details as reasonably possible. Decisions and review notes
        are recorded in the audit log. This local prototype is intended for
        development; harden it before public deployment.
    </p>
</div>

<!-- SECURITY NOTES VIEW -->
<div id="securityNotesView" class="view-hidden">

    <div class="heading-row">
        <div>
            <div class="eyebrow">FitWell administration</div>
            <h1>Security Notes</h1>
            <p>Review history for coach verification and client assignments.</p>
        </div>

        <button class="btn primary" id="refreshSecurityBtn" type="button">
            ↻ Refresh audit logs
        </button>
    </div>

    <div class="security-summary">
        <div class="security-card">
            <h3>Coach verification history</h3>
            <p>
                Review recorded decisions, status changes, reviewer details,
                and notes for coach credential applications.
            </p>
        </div>

        <div class="security-card">
            <h3>Client assignment history</h3>
            <p>
                Review recorded assignment requests, approvals, status changes,
                and administrator decision notes.
            </p>
        </div>
    </div>

    <section class="panel">
        <div class="panel-head">
            <div>
                <h2>Audit history</h2>
                <p>Latest recorded verification and assignment events.</p>
            </div>

            <div class="tools">
                <input
                    id="securitySearch"
                    class="search"
                    type="search"
                    placeholder="Search audit history…"
                    aria-label="Search audit history"
                >

                <select id="securityTypeFilter" class="filter" aria-label="Filter audit type">
                    <option value="all">All events</option>
                    <option value="verification">Coach verification</option>
                    <option value="assignment">Client assignment</option>
                </select>
            </div>
        </div>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Event</th>
                        <th>Reference</th>
                        <th>Reviewer</th>
                        <th>Status change</th>
                        <th>Decision note</th>
                        <th>Date & time</th>
                    </tr>
                </thead>

                <tbody id="securityLogsBody">
                    <tr>
                        <td colspan="6" class="loading">Open Security Notes to load audit history.</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>

    <p class="footer-note">
        Audit records are read-only in this view. This page does not approve,
        reject, or modify coach applications or client assignments.
    </p>
</div>

</section>
</main>
</div>

<script>
(() => {
    'use strict';

    const apiBase = '../api/admin/';

    const tbody = document.getElementById('applicationsBody');
    const notice = document.getElementById('notice');
    const searchInput = document.getElementById('searchInput');
    const statusFilter = document.getElementById('statusFilter');

    const applicationsView = document.getElementById('applicationsView');
    const securityNotesView = document.getElementById('securityNotesView');

    const applicationsNav = document.getElementById('applicationsNav');
    const securityNotesNav = document.getElementById('securityNotesNav');

    const securityLogsBody = document.getElementById('securityLogsBody');
    const securitySearch = document.getElementById('securitySearch');
    const securityTypeFilter = document.getElementById('securityTypeFilter');

    let csrfToken = document.querySelector('meta[name="csrf-token"]').content;
    let applications = [];
    let auditLogs = [];

    let applicationsTimer = null;
    let securityTimer = null;

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, ch => ({
            '&':'&amp;',
            '<':'&lt;',
            '>':'&gt;',
            '"':'&quot;',
            "'":'&#39;'
        }[ch]));
    }

    function niceStatus(value) {
        return ({
            pending:'Pending',
            needs_info:'Needs information',
            verified:'Verified',
            rejected:'Rejected',
            active:'Active',
            inactive:'Inactive'
        })[value] || value || '—';
    }

    function showNotice(message, type='success') {
        notice.textContent = message;
        notice.className = `notice show ${type}`;

        window.setTimeout(() => {
            notice.classList.remove('show');
        }, 5500);
    }

    function formatDate(value) {
        if (!value) return '—';

        const date = new Date(String(value).replace(' ', 'T'));

        return Number.isNaN(date.getTime())
            ? String(value)
            : date.toLocaleString([], {
                dateStyle:'medium',
                timeStyle:'short'
            });
    }

    function renderStats(counts) {
        document.getElementById('countPending').textContent = counts.pending ?? 0;
        document.getElementById('countNeedsInfo').textContent = counts.needs_info ?? 0;
        document.getElementById('countVerified').textContent = counts.verified ?? 0;
        document.getElementById('countRejected').textContent = counts.rejected ?? 0;
    }

    function renderRows(rows) {
        if (!rows.length) {
            tbody.innerHTML =
                '<tr><td colspan="5" class="empty">No coach applications match this filter.</td></tr>';
            return;
        }

        tbody.innerHTML = rows.map(item => {
            const status = String(item.status || 'pending');
            const canReview = status === 'pending' || status === 'needs_info';

            const actionButtons = [
                `<a class="btn small" href="${apiBase}credential.php?id=${Number(item.id)}" target="_blank" rel="noopener">View credential</a>`
            ];

            if (canReview) {
                actionButtons.push(
                    `<button class="btn small primary" data-action="approve" data-id="${Number(item.id)}">Approve</button>`
                );

                actionButtons.push(
                    `<button class="btn small" data-action="needs_info" data-id="${Number(item.id)}">Request info</button>`
                );

                actionButtons.push(
                    `<button class="btn small danger" data-action="reject" data-id="${Number(item.id)}">Reject</button>`
                );
            }

            return `
                <tr>
                    <td>
                        <div class="name">${escapeHtml(item.full_name)}</div>
                        <div class="email">${escapeHtml(item.email)}</div>
                    </td>

                    <td>
                        <div class="name">${escapeHtml(item.credential_name)}</div>
                        <div class="subtle">
                            ${escapeHtml(item.specialization || 'Specialization not supplied')}
                            <br>
                            Issuer: ${escapeHtml(item.issuing_organization || 'Not provided')}
                            <br>
                            Certificate #: ${escapeHtml(item.credential_number || 'Not provided')}
                        </div>
                    </td>

                    <td>
                        <div>${escapeHtml(formatDate(item.submitted_at))}</div>
                        <div class="subtle">Application #${Number(item.id)}</div>
                    </td>

                    <td>
                        <span class="status ${escapeHtml(status)}">${escapeHtml(niceStatus(status))}</span>
                        ${item.review_notes
                            ? `<div class="subtle">${escapeHtml(item.review_notes).slice(0,110)}</div>`
                            : ''}
                    </td>

                    <td>
                        <div class="actions">${actionButtons.join('')}</div>
                    </td>
                </tr>
            `;
        }).join('');
    }

    async function loadApplications() {
        tbody.innerHTML =
            '<tr><td colspan="5" class="loading">Loading coach applications…</td></tr>';

        const params = new URLSearchParams();
        params.set('status', statusFilter.value);
        params.set('q', searchInput.value.trim());

        try {
            const response = await fetch(
                `${apiBase}dashboard.php?${params.toString()}`,
                {
                    credentials:'same-origin',
                    headers:{'Accept':'application/json'}
                }
            );

            const data = await response.json();

            if (response.status === 401 || response.status === 403) {
                window.location.href = '../index.html?login=1';
                return;
            }

            if (!response.ok || !data.ok) {
                throw new Error(data.message || 'Unable to load applications.');
            }

            csrfToken = data.csrfToken || csrfToken;
            renderStats(data.counts || {});

            applications = data.applications || [];
            renderRows(applications);

        } catch (error) {
            tbody.innerHTML =
                `<tr><td colspan="5" class="error">${escapeHtml(error.message || 'Could not load the application list.')}</td></tr>`;
        }
    }

    async function reviewApplication(id, decision) {
        const item = applications.find(entry => Number(entry.id) === Number(id));

        if (!item) return;

        let note = '';

        if (decision === 'approve') {
            if (!window.confirm(
                `Approve ${item.full_name}'s coach credentials? Verify the credential before approving.`
            )) return;

        } else if (decision === 'reject') {
            note = window.prompt('Enter a reason for rejecting this application:') || '';

            if (!note.trim()) {
                showNotice('A rejection reason is required. No change was made.', 'error');
                return;
            }

        } else {
            note = window.prompt('What additional information should the coach provide?') || '';

            if (!note.trim()) {
                showNotice('Please enter the information needed. No change was made.', 'error');
                return;
            }
        }

        const status = decision === 'approve'
            ? 'verified'
            : decision === 'reject'
                ? 'rejected'
                : 'needs_info';

        const body = new URLSearchParams({
            verification_id:String(id),
            status,
            review_notes:note
        });

        try {
            const response = await fetch(`${apiBase}review_coach.php`, {
                method:'POST',
                credentials:'same-origin',
                headers:{
                    'Content-Type':'application/x-www-form-urlencoded;charset=UTF-8',
                    'Accept':'application/json',
                    'X-CSRF-Token':csrfToken
                },
                body:body.toString()
            });

            const data = await response.json();

            if (response.status === 401 || response.status === 403) {
                showNotice(
                    data.message || 'Admin session or security token expired. Sign in again.',
                    'error'
                );
                return;
            }

            if (!response.ok || !data.ok) {
                throw new Error(data.message || 'The review action failed.');
            }

            showNotice(data.message || 'Review decision saved.');
            await loadApplications();

        } catch (error) {
            showNotice(error.message || 'Unable to save this decision.', 'error');
        }
    }

    function renderAuditLogs() {
        const query = securitySearch.value.trim().toLowerCase();
        const type = securityTypeFilter.value;

        const filtered = auditLogs.filter(log => {
            const logType = String(log.log_type || '');

            if (type !== 'all' && logType !== type) {
                return false;
            }

            const searchable = [
                log.log_type,
                log.log_id,
                log.reference_id,
                log.reviewer_id,
                log.reviewer_name,
                log.previous_status,
                log.new_status,
                log.decision_note,
                log.created_at
            ].join(' ').toLowerCase();

            return searchable.includes(query);
        });

        if (!filtered.length) {
            securityLogsBody.innerHTML =
                '<tr><td colspan="6" class="empty">No audit records match this filter.</td></tr>';
            return;
        }

        securityLogsBody.innerHTML = filtered.map(log => {
            const isVerification = log.log_type === 'verification';

            const eventLabel = isVerification
                ? 'Coach verification'
                : 'Client assignment';

            const referenceLabel = isVerification
                ? 'Verification #'
                : 'Assignment #';

            const reviewer = log.reviewer_name
                || (log.reviewer_id !== null && log.reviewer_id !== undefined
                    ? `Reviewer #${log.reviewer_id}`
                    : 'Not available');

            const previousStatus = log.previous_status ?? '—';
            const newStatus = log.new_status ?? '—';

            return `
                <tr>
                    <td>
                        <div class="name">${escapeHtml(eventLabel)}</div>
                        <div class="subtle">Log #${escapeHtml(log.log_id)}</div>
                    </td>

                    <td>
                        <div class="name">${escapeHtml(referenceLabel + (log.reference_id ?? '—'))}</div>
                    </td>

                    <td>
                        <div>${escapeHtml(reviewer)}</div>
                    </td>

                    <td>
                        <span class="status ${escapeHtml(String(newStatus))}">
                            ${escapeHtml(niceStatus(previousStatus))}
                        </span>
                        <div class="subtle">to</div>
                        <span class="status ${escapeHtml(String(newStatus))}">
                            ${escapeHtml(niceStatus(newStatus))}
                        </span>
                    </td>

                    <td>
                        <div class="subtle log-note">
                            ${escapeHtml(log.decision_note || 'No decision note recorded')}
                        </div>
                    </td>

                    <td>
                        ${escapeHtml(formatDate(log.created_at))}
                    </td>
                </tr>
            `;
        }).join('');
    }

    async function loadSecurityLogs() {
        securityLogsBody.innerHTML =
            '<tr><td colspan="6" class="loading">Loading audit history…</td></tr>';

        try {
            const response = await fetch(`${apiBase}security_notes.php`, {
                method:'GET',
                credentials:'same-origin',
                headers:{'Accept':'application/json'}
            });

            const data = await response.json();

            if (response.status === 401 || response.status === 403) {
                window.location.href = '../index.html?login=1';
                return;
            }

            if (!response.ok || !data.ok) {
                throw new Error(data.message || 'Unable to load audit history.');
            }

            auditLogs = Array.isArray(data.logs) ? data.logs : [];

            renderAuditLogs();

        } catch (error) {
            securityLogsBody.innerHTML =
                `<tr><td colspan="6" class="error">${escapeHtml(error.message || 'Could not load audit history.')}</td></tr>`;
        }
    }

    function switchView(view) {
        const showSecurity = view === 'security';

        applicationsView.classList.toggle('view-hidden', showSecurity);
        securityNotesView.classList.toggle('view-hidden', !showSecurity);

        applicationsNav.classList.toggle('active', !showSecurity);
        securityNotesNav.classList.toggle('active', showSecurity);

        document.getElementById('breadcrumbTitle').textContent =
            showSecurity ? 'Security Notes' : 'Coach verification';

        if (showSecurity) {
            loadSecurityLogs();
        }

        history.replaceState(
            null,
            '',
            showSecurity ? '#security-notes' : '#applications'
        );
    }

    applicationsNav.addEventListener('click', event => {
        event.preventDefault();
        switchView('applications');
    });

    securityNotesNav.addEventListener('click', event => {
        event.preventDefault();
        switchView('security');
    });

    tbody.addEventListener('click', event => {
        const button = event.target.closest('button[data-action]');

        if (!button) return;

        reviewApplication(button.dataset.id, button.dataset.action);
    });

    statusFilter.addEventListener('change', loadApplications);

    searchInput.addEventListener('input', () => {
        clearTimeout(applicationsTimer);
        applicationsTimer = setTimeout(loadApplications, 250);
    });

    document.getElementById('refreshBtn').addEventListener('click', loadApplications);

    document.getElementById('refreshSecurityBtn').addEventListener('click', loadSecurityLogs);

    securityTypeFilter.addEventListener('change', renderAuditLogs);

    securitySearch.addEventListener('input', () => {
        clearTimeout(securityTimer);
        securityTimer = setTimeout(renderAuditLogs, 200);
    });

    document.getElementById('logoutBtn').addEventListener('click', async () => {
        if (!window.confirm('Sign out of FitWell Admin?')) return;

        try {
            await fetch('../api/auth/logout.php', {
                method:'POST',
                credentials:'same-origin',
                headers:{'Accept':'application/json'}
            });
        } finally {
            window.location.href = '../index.html';
        }
    });

    loadApplications();

    if (window.location.hash === '#security-notes' || window.location.hash === '#security-note') {
        switchView('security');
    } else {
        switchView('applications');
    }

})();
</script>
</body>
</html>