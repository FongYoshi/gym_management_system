<?php
/**
 * Page header. Before including it, a page may set:
 *   $pageTitle  - text for the browser tab
 *   $admin      - logged-in staff  (shows the staff navigation bar)
 *   $member     - logged-in member (shows the member navigation bar)
 *   $bodyClass  - extra CSS class for <body>, e.g. 'auth-page'
 */
$pageTitle = $pageTitle ?? 'Welcome';
$admin     = $admin ?? null;
$member    = $member ?? null;
$navUser   = $admin ?? $member;
$bodyClass = $bodyClass ?? '';
$current   = basename($_SERVER['SCRIPT_NAME'] ?? '');

// Each role only sees its own links: [file, icon, label, files that highlight it]
$navLinks = $admin
    ? [['dashboard.php', 'bi-speedometer2', 'Dashboard', ['dashboard.php']],
       ['members.php', 'bi-people', 'Members', ['members.php', 'membership.php', 'member_form.php', 'member_view.php']],
       ['plans.php', 'bi-card-checklist', 'Plans', ['plans.php', 'plan_form.php']],
       ['schedule.php', 'bi-calendar-week', 'Schedule', ['schedule.php', 'schedule_form.php', 'classes.php', 'class_form.php']],
       ['trainers.php', 'bi-person-badge', 'Trainers', ['trainers.php', 'trainer_form.php', 'trainer_view.php']],
       ['bookings.php', 'bi-clipboard-check', 'Session Rosters', ['bookings.php', 'class_roster.php']],
       ['equipment.php', 'bi-tools', 'Equipment', ['equipment.php', 'equipment_form.php', 'equipment_view.php']],
       ['staff.php', 'bi-shield-lock', 'Staff', ['staff.php', 'staff_form.php']],
       ...(($admin['role'] ?? '') === 'manager' ? [['reports.php', 'bi-bar-chart-line', 'Reports', ['reports.php']]] : [])]
    : [['home.php', 'bi-house-door', 'Home', ['home.php']],
       ['member_schedule.php', 'bi-calendar-week', 'Classes', ['member_schedule.php']],
       ['my_bookings.php', 'bi-ticket-perforated', 'My Sessions', ['my_bookings.php']],
       ['member_trainers.php', 'bi-person-badge', 'Trainers', ['member_trainers.php']],
       ['member_plans.php', 'bi-card-checklist', 'Plans', ['member_plans.php']],
       ['profile.php', 'bi-person-circle', 'My Profile', ['profile.php']]];
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> | <?= e(APP_NAME) ?></title>
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>💪</text></svg>">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <!-- Bebas Neue: bold condensed "sports" font for big headlines (.display-font) -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Bebas+Neue&display=swap">
    <?php $themeKey = $admin ? 'staff-theme' : ($member ? 'member-theme' : 'auth-theme'); ?>
    <!-- Dark mode: applied before the page draws, so there is no white flash. Saved per browser,
         separately for staff, members and the login pages (a shared front-desk PC keeps each choice). -->
    <script>try { if (localStorage.getItem('<?= $themeKey ?>') === 'dark') document.documentElement.setAttribute('data-bs-theme', 'dark'); } catch (e) {}</script>
    <!-- ?v= changes whenever the file changes, so browsers never use an old cached copy -->
    <link rel="stylesheet" href="<?= e(url('assets/css/style.css?v=' . filemtime(__DIR__ . '/../assets/css/style.css'))) ?>">
</head>
<body class="<?= e(trim($bodyClass . ($member ? ' member-area' : '') . ($admin ? ' staff-area' : ''))) ?>">

<?php if ($navUser): ?>
<!-- expand-xl: below 1200px the links fold into the ☰ menu instead of wrapping -->
<nav class="navbar navbar-expand-xl navbar-dark shadow-sm <?= $admin ? 'bg-dark' : 'member-nav' ?>">
    <div class="container">
        <a class="navbar-brand fw-semibold" href="<?= e(url(home_page())) ?>">
            <span class="brand-icon me-1" aria-hidden="true">💪</span><span class="brand-name"><?= e(APP_NAME) ?></span>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav"
                aria-controls="mainNav" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="mainNav">
            <ul class="navbar-nav me-auto">
                <?php foreach ($navLinks as [$file, $icon, $label, $activeFiles]): ?>
                    <li class="nav-item">
                        <a class="nav-link text-nowrap <?= in_array($current, $activeFiles, true) ? 'active' : '' ?>"
                           href="<?= e(url($file)) ?>"><i class="bi <?= e($icon) ?> me-1"></i><?= e($label) ?></a>
                    </li>
                <?php endforeach; ?>
            </ul>
            <div class="d-flex align-items-center gap-3 py-2 py-xl-0 ms-xl-3">
                <button type="button" class="btn btn-outline-light btn-sm" data-theme-toggle="<?= $themeKey ?>"
                        title="Switch to Polar Night (dark mode)" aria-label="Switch to Polar Night (dark mode)">
                    <i class="bi bi-stars"></i>
                </button>
                <!-- Name + role: hidden on mid-size screens (1200-1399px) so the links and Logout still fit on one line -->
                <span class="navbar-text text-light small text-nowrap" title="<?= e($navUser['full_name']) ?>">
                    <i class="bi bi-person-circle me-1"></i><span class="d-xl-none d-xxl-inline"><?= e($navUser['full_name']) ?>
                    <span class="badge text-bg-secondary ms-1"><?= $admin ? (($admin['role'] ?? '') === 'manager' ? 'Manager' : 'Staff') : 'Member' ?></span></span>
                </span>
                <!-- Logout is a POST form with a CSRF token, so other sites cannot log you out -->
                <form action="<?= e(url('logout.php')) ?>" method="post" class="m-0">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-outline-light btn-sm text-nowrap">
                        <i class="bi bi-box-arrow-right me-1"></i>Logout
                    </button>
                </form>
            </div>
        </div>
    </div>
</nav>
<?php if ($member): ?>
<!-- Member bottom tab bar (phones / tablets, like a fitness app). The top bar keeps Plans + Logout in ☰. -->
<nav class="m-tabbar d-xl-none" aria-label="Member menu">
    <?php foreach ([['home.php', 'bi-house-door', 'bi-house-door-fill', 'Home', ['home.php']],
                    ['member_schedule.php', 'bi-calendar-week', 'bi-calendar-week-fill', 'Classes', ['member_schedule.php']],
                    ['my_bookings.php', 'bi-ticket-perforated', 'bi-ticket-perforated-fill', 'Sessions', ['my_bookings.php']],
                    ['member_trainers.php', 'bi-person-badge', 'bi-person-badge-fill', 'Trainers', ['member_trainers.php']],
                    ['profile.php', 'bi-person-circle', 'bi-person-circle', 'Me', ['profile.php', 'member_plans.php']]]
                   as [$file, $icon, $iconActive, $label, $activeFiles]):
        $on = in_array($current, $activeFiles, true); ?>
        <a href="<?= e(url($file)) ?>" class="m-tab <?= $on ? 'active' : '' ?>" <?= $on ? 'aria-current="page"' : '' ?>>
            <i class="bi <?= e($on ? $iconActive : $icon) ?>"></i><span><?= e($label) ?></span>
        </a>
    <?php endforeach; ?>
</nav>
<?php endif; ?>
<main class="container py-4">
    <?= render_flashes() ?>
<?php else: ?>
<main>
<?php endif; ?>
