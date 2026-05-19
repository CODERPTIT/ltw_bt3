<?php
// admin/layout.php - Bootstrap admin layout
if (session_status() === PHP_SESSION_NONE) session_start();

$user_name = $_SESSION['full_name'] ?? $_SESSION['username'] ?? 'Admin';
$user_role = $_SESSION['user_role'] ?? 'staff';
$user_init = strtoupper(substr($user_name, 0, 1));
$pending_c = $pending_count ?? 0;

function sidebarItem(string $href, string $icon, string $label, string $section, int $badge = 0, bool $adminOnly = false): string {
    global $user_role;
    if ($adminOnly && $user_role !== 'admin') return '';

    $isActive = str_contains($_SERVER['REQUEST_URI'], "/admin/{$section}");
    $activeClass = $isActive ? 'active' : '';
    $badgeHtml = $badge > 0 ? "<span class=\"badge text-bg-danger ms-auto\" data-admin-pending-badge>{$badge}</span>" : '';

    return "<a class=\"nav-link {$activeClass}\" href=\"{$href}\">
                <i class=\"bi bi-{$icon}\"></i>
                <span>{$label}</span>
                {$badgeHtml}
            </a>";
}
?>
<!DOCTYPE html>
<html lang="vi" data-bs-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($page_title ?? 'Admin') ?> - TransSpeed Admin</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="/assets/css/theme.css" rel="stylesheet">

    <style>
        :root {
            --admin-sidebar-width: 300px;
            --admin-primary: var(--app-primary);
            --admin-blue: var(--app-primary);
            --admin-accent: var(--app-warning);
            --admin-bg: var(--app-bg);
            --admin-sidebar-bg: var(--app-surface);
            --admin-sidebar-bg-strong: #f1f5f9;
            --admin-card: var(--app-surface);
            --admin-border: var(--app-border);
            --admin-muted: var(--app-text-muted);
            --admin-soft: #f1f5f9;
            --admin-neutral: #eef2f6;
            --admin-neutral-strong: var(--app-text-muted);
            --admin-shadow: var(--app-shadow);
        }

        [data-bs-theme="dark"] {
            --admin-primary: #60a5fa;
            --admin-accent: var(--app-warning);
            --admin-bg: #0d1117;
            --admin-sidebar-bg: #111827;
            --admin-sidebar-bg-strong: #1f2937;
            --admin-card: #161b22;
            --admin-border: #30363d;
            --admin-muted: #8b949e;
            --admin-neutral: #202a36;
            --admin-neutral-strong: #9aa6b2;
        }

        html { scrollbar-gutter: stable; }
        body {
            min-height: 100vh;
            overflow-y: scroll;
            font-family: Inter, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            background: var(--admin-bg);
            color: var(--admin-primary);
        }

        a, a:hover, a:focus, a:visited, .btn, .nav-link, .text-decoration-underline {
            text-decoration: none !important;
        }

        .admin-sidebar {
            position: fixed;
            inset: 0 auto 0 0;
            width: var(--admin-sidebar-width);
            background: var(--admin-sidebar-bg);
            border-right: 1px solid var(--admin-border);
            z-index: 1030;
        }

        .admin-main {
            margin-left: var(--admin-sidebar-width);
            min-height: 100vh;
            padding: 42px 48px;
        }

        .brand-title {
            color: var(--admin-primary);
            font-size: 1.55rem;
            font-weight: 800;
            letter-spacing: 0;
            line-height: 1.15;
        }
        .brand-mark {
            width: 44px; height: 44px; flex: 0 0 44px;
            border-radius: .75rem;
            display: inline-flex; align-items: center; justify-content: center;
            color: #fff; background: var(--admin-primary);
            box-shadow: 0 .75rem 1.35rem rgba(0,30,64,.18);
        }
        .brand-subtitle { color: var(--admin-muted); font-size: .95rem; }

        .admin-sidebar .nav-link {
            display: flex; align-items: center; gap: 1rem;
            margin: .25rem .75rem; padding: 1rem 1.25rem;
            border-radius: .5rem;
            color: var(--admin-primary);
            font-size: 1rem; font-weight: 500; min-height: 56px;
        }
        .admin-sidebar .nav-link:hover { background: rgba(255,255,255,.52); color: var(--admin-primary); }
        .admin-sidebar .nav-link.active {
            background: var(--admin-primary); color: #fff;
            font-weight: 700; box-shadow: 0 .5rem 1.25rem rgba(37,99,235,.18);
        }
        .admin-sidebar .nav-link i { width: 24px; font-size: 1.35rem; line-height: 1; text-align: center; }

        .sidebar-cta {
            min-height: 58px; border-radius: .5rem;
            background: var(--admin-primary); color: #fff;
            font-weight: 800; text-decoration: none;
            box-shadow: 0 .5rem 1.25rem rgba(0,30,64,.18);
        }
        .sidebar-cta:hover { background: var(--app-primary-hover); color: #fff; }

        .admin-avatar {
            width: 42px; height: 42px; border-radius: 50%;
            display: inline-flex; align-items: center; justify-content: center;
            color: #fff; background: var(--admin-primary); font-weight: 800;
        }

        .card, .table, .modal-content { border-color: var(--admin-border); }

        .admin-main h2, .admin-main .fs-3 { font-weight: 800; color: var(--admin-primary); }

        .admin-card {
            background: var(--admin-card);
            border: 1px solid var(--admin-border);
            border-radius: .75rem;
            box-shadow: var(--admin-shadow);
        }

        .admin-main > header, .admin-main > .d-flex:first-child { margin-bottom: 1.75rem !important; }

        .admin-main .bg-body.border,
        .admin-main section.bg-body,
        .admin-main div.bg-body.border {
            background: var(--admin-card) !important;
            border-color: var(--admin-border) !important;
            border-radius: .75rem !important;
            box-shadow: var(--admin-shadow) !important;
        }

        .admin-main .row { --bs-gutter-x: 1.25rem; --bs-gutter-y: 1.25rem; }
        .admin-main .table { margin-bottom: 0; vertical-align: middle; }

        .admin-main .table th, .admin-main table.w-100 th {
            font-size: .82rem; text-transform: uppercase; letter-spacing: .05em;
            background: var(--admin-sidebar-bg) !important; padding: 1.25rem 1.5rem;
        }
        .admin-main .table td, .admin-main table.w-100 td { padding: 1.35rem 1.5rem; }

        .admin-main table.w-100 { width: 100%; border-collapse: separate; border-spacing: 0; }
        .admin-main table.w-100 thead tr { background: var(--admin-sidebar-bg) !important; }
        .admin-main table.w-100 th:first-child, .admin-main table.w-100 td:first-child { padding-left: 1.75rem; }
        .admin-main table.w-100 th:last-child, .admin-main table.w-100 td:last-child { padding-right: 1.75rem; }
        .admin-main table.w-100 td, .admin-main table.w-100 th { border-bottom: 1px solid var(--admin-border); }
        .admin-main table.w-100 tbody tr:last-child td { border-bottom: 0; }
        .admin-main td p { margin-bottom: 0; }

        .admin-main tbody tr { transition: background-color .15s ease, transform .15s ease; }
        .admin-main tbody tr:nth-child(even) { background: var(--admin-soft); }
        .admin-main tbody tr:hover { background: #dce9ff; }

        .admin-main .position-absolute.rounded-pill:empty { display: none; }
        .admin-main .status-dot,
        .admin-main .rounded-pill.bg-success:empty,
        .admin-main .rounded-pill.bg-warning:empty,
        .admin-main .rounded-pill.bg-primary:empty,
        .admin-main .rounded-pill.bg-danger:empty {
            width: .55rem; height: .55rem; display: inline-block; flex: 0 0 .55rem;
        }

        .admin-main .fs-3 { color: var(--admin-blue) !important; }

        .admin-main .text-primary, .admin-main .text-success, .admin-main .text-info { color: var(--admin-primary) !important; }
        .admin-main .text-warning, .admin-main .text-danger { color: var(--admin-accent) !important; }
        .admin-main .text-muted, .admin-main .text-secondary { color: var(--admin-neutral-strong) !important; }

        .admin-main .bg-primary, .admin-main .bg-success, .admin-main .bg-info { background-color: var(--admin-primary) !important; }
        .admin-main .bg-warning, .admin-main .bg-danger { background-color: var(--admin-accent) !important; }
        .admin-main .bg-primary-subtle, .admin-main .bg-success-subtle, .admin-main .bg-info-subtle,
        .admin-main .bg-warning-subtle, .admin-main .bg-danger-subtle { background-color: var(--admin-soft) !important; }
        .admin-main .bg-secondary-subtle, .admin-main .bg-body-tertiary { background-color: var(--admin-neutral) !important; }

        .admin-main .border-primary-subtle, .admin-main .border-success-subtle, .admin-main .border-info-subtle,
        .admin-main .border-warning-subtle, .admin-main .border-danger-subtle, .admin-main .border-secondary-subtle {
            border-color: var(--admin-border) !important;
        }

        .admin-main .btn-primary, .admin-main .btn-success, .admin-main .btn-info,
        .admin-main a.bg-primary, .admin-main button.bg-primary {
            color: #fff !important;
            background-color: var(--admin-primary) !important;
            border-color: var(--admin-primary) !important;
        }
        .admin-main .btn-warning, .admin-main .btn-danger,
        .admin-main a.bg-warning, .admin-main button.bg-warning,
        .admin-main a.bg-danger, .admin-main button.bg-danger {
            color: #fff !important;
            background-color: var(--admin-accent) !important;
            border-color: var(--admin-accent) !important;
        }

        .admin-main .badge.text-bg-danger, .admin-sidebar .badge.text-bg-danger {
            background-color: var(--admin-accent) !important; color: #fff !important;
        }

        .admin-main .row > [class*="col"] > .bg-body:not(.dash-panel):not(.dash-kpi),
        .admin-main .row > .bg-body:not(.dash-panel):not(.dash-kpi),
        .admin-main .row > div.bg-body:not(.dash-panel):not(.dash-kpi) { min-height: 132px; }

        .admin-main .rounded-3 > i, .admin-main .rounded-4 > i, .admin-main .d-flex > i.bi:first-child { line-height: 1; }

        .admin-main .bg-body .rounded-3:has(> i.bi),
        .admin-main .bg-body .rounded-pill:has(> i.bi),
        .admin-main td .rounded-pill:has(> i.bi) { width: 44px; height: 44px; display: inline-flex; align-items: center; justify-content: center; }

        .admin-main .row .bg-body > .d-flex:first-child .rounded-3 { width: 46px; height: 46px; background: var(--admin-soft); }

        .admin-main .btn, .admin-main button, .admin-main a.bg-primary, .admin-main a.bg-warning { text-decoration: none; border: 0; }

        .admin-main a.bg-primary, .admin-main button.bg-primary,
        .admin-main a.bg-warning, .admin-main button.bg-warning { box-shadow: 0 .75rem 1.5rem rgba(0,30,64,.14); }

        .admin-main .form-control, .admin-main .form-select, .admin-main input, .admin-main select {
            background: var(--admin-card); border: 1px solid var(--admin-border) !important;
        }
        .admin-main .form-control:focus, .admin-main .form-select:focus,
        .admin-main input:focus, .admin-main select:focus {
            border-color: var(--admin-primary) !important;
            box-shadow: 0 0 0 .2rem rgba(0,30,64,.12); outline: 0;
        }

        .admin-main .small { line-height: 1.35; }
        .admin-main .justify-end { justify-content: flex-end !important; }
        .admin-main .items-end { align-items: flex-end !important; }
        .admin-main .z-10 { z-index: 1; }
        .admin-main .inline { display: inline; }
        .admin-main .space-y-4 > * + * { margin-top: 1rem; }
        .admin-main .px-1\.5 { padding-left: .375rem; padding-right: .375rem; }
        .admin-main .aspect-square { aspect-ratio: 1 / 1; }
        .admin-main .seat-btn { min-width: 42px; min-height: 42px; }
        .admin-main .progress-mini { width: 72px; height: .45rem; background: #e9eef6; }

        .admin-main .icon-btn { width: 34px; height: 34px; display: inline-flex; align-items: center; justify-content: center; }

        .admin-main .admin-action-bar { display: flex; justify-content: flex-end; align-items: center; gap: .5rem; flex-wrap: nowrap; }
        .admin-main .admin-action-btn {
            min-width: 36px; height: 36px; padding: 0 .75rem; border-radius: .5rem;
            display: inline-flex; align-items: center; justify-content: center; gap: .4rem;
            border: 1px solid transparent; font-size: .82rem; font-weight: 800; line-height: 1; white-space: nowrap;
        }
        .admin-main .admin-action-btn.is-icon { width: 36px; padding: 0; flex: 0 0 36px; }

        .admin-main .admin-pagination .page-link, .admin-main .pagination-btn {
            min-width: 40px; height: 40px;
            display: inline-flex; align-items: center; justify-content: center;
            border-radius: .5rem !important; margin: 0 .15rem; font-weight: 800;
        }

        .btn, .form-control, .form-select { border-radius: .5rem; }
        .form-control, .form-select, input, select { min-height: 44px; }
        .badge, .rounded-pill { font-weight: 700; }

        @media (max-width: 768px) {
            .admin-sidebar { position: static; width: 100%; height: auto; }
            .admin-main { margin-left: 0; padding: 1rem; }
        }
    </style>
    <script>
        (function() {
            const saved = localStorage.getItem('admin_theme');
            if (saved === 'dark') {
                document.documentElement.setAttribute('data-bs-theme', 'dark');
                document.documentElement.classList.add('dark');
            }
        })();
    </script>
</head>
<body>
<aside class="admin-sidebar d-flex flex-column py-4">
    <div class="px-4 mb-5 d-flex align-items-center gap-3">
        <div class="brand-mark"><i class="bi bi-bus-front-fill fs-4"></i></div>
        <div>
            <div class="brand-title mb-1">TransSpeed</div>
            <div class="brand-subtitle">Admin Console</div>
        </div>
    </div>

    <nav class="nav flex-column flex-grow-1">
        <?= sidebarItem('/admin/dashboard.php', 'speedometer2', 'Dashboard', 'dashboard') ?>
        <?= sidebarItem('/admin/trips/', 'bus-front', 'Quản lý chuyến', 'trips') ?>
        <?= sidebarItem('/admin/orders/', 'ticket-perforated', 'Đơn hàng', 'orders', $pending_c) ?>
        <?= sidebarItem('/admin/locations/', 'buildings', 'Bến xe', 'locations') ?>
    </nav>

    <div class="border-top px-3 pt-4">
        <div class="d-flex align-items-center gap-3 px-2 mb-3">
            <div class="admin-avatar"><?= htmlspecialchars($user_init) ?></div>
            <div class="min-w-0">
                <div class="fw-bold text-truncate"><?= htmlspecialchars($user_name) ?></div>
                <div class="small text-muted text-uppercase"><?= htmlspecialchars($user_role) ?></div>
            </div>
        </div>
        <a class="nav-link px-2 d-flex align-items-center gap-2" href="/">
            <i class="bi bi-globe"></i><span>Xem trang khách</span>
        </a>
        <a class="nav-link px-2 d-flex align-items-center gap-2 text-danger" href="/logout.php">
            <i class="bi bi-box-arrow-right"></i><span>Đăng xuất</span>
        </a>
    </div>
</aside>

<main class="admin-main">
    <?= $content ?? '' ?>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function applyThemeUI(isDark) {
    const icon = document.getElementById('theme-icon');
    const label = document.getElementById('theme-label');
    if (!icon || !label) return;
    icon.className = isDark ? 'bi bi-moon-stars me-2' : 'bi bi-sun me-2';
    label.textContent = isDark ? 'Chế độ tối' : 'Chế độ sáng';
}

function toggleTheme() {
    const html = document.documentElement;
    const isDark = html.getAttribute('data-bs-theme') === 'dark';
    const nextTheme = isDark ? 'light' : 'dark';
    html.setAttribute('data-bs-theme', nextTheme);
    html.classList.toggle('dark', nextTheme === 'dark');
    localStorage.setItem('admin_theme', nextTheme);
    applyThemeUI(nextTheme === 'dark');
    window.dispatchEvent(new CustomEvent('themeChanged', { detail: { isDark: nextTheme === 'dark' } }));
}

document.addEventListener('DOMContentLoaded', () => {
    applyThemeUI(document.documentElement.getAttribute('data-bs-theme') === 'dark');
});

(function () {
    let lastRealtimeSignature = '';
    let realtimeBusy = false;

    function updateSidebarPending(count) {
        const ordersLink = document.querySelector('.admin-sidebar a[href="/admin/orders/"]');
        if (!ordersLink) return;

        let badge = ordersLink.querySelector('[data-admin-pending-badge]');
        if (count > 0) {
            if (!badge) {
                badge = document.createElement('span');
                badge.className = 'badge text-bg-danger ms-auto';
                badge.setAttribute('data-admin-pending-badge', '');
                ordersLink.appendChild(badge);
            }
            badge.textContent = count;
        } else if (badge) {
            badge.remove();
        }
    }

    function pollAdminRealtime() {
        if (realtimeBusy) return;
        realtimeBusy = true;

        fetch('/admin/realtime.php', {
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Cache-Control': 'no-cache'
            }
        })
        .then(response => response.ok ? response.json() : null)
        .then(data => {
            if (!data || !data.success) return;
            updateSidebarPending(data.orders.pending);

            const signature = data.orders.signature + '::' + data.trips.signature;
            if (lastRealtimeSignature && signature !== lastRealtimeSignature) {
                window.dispatchEvent(new CustomEvent('adminRealtimeChanged', { detail: data }));
            }
            lastRealtimeSignature = signature;
        })
        .catch(() => {})
        .finally(() => {
            realtimeBusy = false;
        });
    }

    document.addEventListener('DOMContentLoaded', () => {
        pollAdminRealtime();
        setInterval(pollAdminRealtime, 3000);
    });
})();
</script>
<?= $extra_js ?? '' ?>
</body>
</html>
