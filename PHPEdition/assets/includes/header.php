<?php
$pageTitle = $pageTitle ?? 'ActiveFit Gym';
$pageSubtitle = $pageSubtitle ?? 'Commercial Gym Management & Fitness Tracking';
$activeNav = $activeNav ?? '';
$role = $_SESSION['role'] ?? 'guest';
$displayName = $_SESSION['full_name'] ?? 'Guest';
$initials = user_initials($displayName);
$flash = get_flash();

$navItems = [];
if ($role === 'staff') {
    $navItems = [
        ['key' => 'dashboard', 'label' => 'Dashboard', 'href' => 'staff/dashboard.php'],
        ['key' => 'plans', 'label' => 'Manage Plans', 'href' => 'staff/plans.php'],
        ['key' => 'requests', 'label' => 'Requests', 'href' => 'staff/requests.php'],
        ['key' => 'payments', 'label' => 'Verify Payments', 'href' => 'staff/payments.php'],
        ['key' => 'search', 'label' => 'Search & Records', 'href' => 'staff/search.php'],
        ['key' => 'reports', 'label' => 'Reports (PDF)', 'href' => 'staff/report_pdf.php'],
    ];
} elseif ($role === 'member') {
    $navItems = [
        ['key' => 'dashboard', 'label' => 'Dashboard', 'href' => 'member/dashboard.php'],
        ['key' => 'plans', 'label' => 'Membership Plans', 'href' => 'member/plans.php'],
        ['key' => 'apply', 'label' => 'Apply', 'href' => 'member/apply.php'],
        ['key' => 'payment', 'label' => 'Payments', 'href' => 'member/payment.php'],
        ['key' => 'requests', 'label' => 'Requests', 'href' => 'member/requests.php'],
        ['key' => 'weight', 'label' => 'Body Weight', 'href' => 'member/weight.php'],
        ['key' => 'workout', 'label' => 'Workouts', 'href' => 'member/workout.php'],
        ['key' => 'progress', 'label' => 'Progress', 'href' => 'member/progress.php'],
        ['key' => 'profile', 'label' => 'Profile', 'href' => 'member/profile.php'],
    ];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?= e($pageTitle) ?> — ActiveFit</title>
  <link rel="stylesheet" href="<?= e(url('assets/style.css')) ?>" />
</head>
<body>
  <div class="portal">
    <button type="button" class="mobile-menu-btn" id="menuToggleBtn" aria-label="Toggle navigation" aria-expanded="false">
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
      <span>Menu</span>
    </button>
    <button type="button" class="sidebar-scrim hidden" id="sidebarScrim" aria-label="Close navigation"></button>

    <aside class="sidebar" id="sidebar">
      <a class="logo" href="<?= e(url('index.php')) ?>">
        <span class="logo-mark" aria-hidden="true">
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 7v10M18 7v10M3 9v6M21 9v6M6 12h12"/></svg>
        </span>
        <span>Active<span class="logo-accent">Fit</span></span>
      </a>

      <div class="role-label"><?= e($role === 'staff' ? 'STAFF PORTAL' : 'MEMBER PORTAL') ?></div>

      <nav aria-label="Main navigation">
        <?php foreach ($navItems as $item): ?>
          <a href="<?= e(url($item['href'])) ?>" class="<?= $activeNav === $item['key'] ? 'active' : '' ?>">
            <span class="nav-dot" aria-hidden="true"></span>
            <span><?= e($item['label']) ?></span>
          </a>
        <?php endforeach; ?>
      </nav>

      <div class="sidebar-user">
        <span class="avatar"><?= e($initials) ?></span>
        <div class="sidebar-user-meta">
          <strong><?= e($displayName) ?></strong>
          <small><?= e(ucfirst($role)) ?></small>
        </div>
      </div>

      <a href="<?= e(url('auth/logout.php')) ?>" class="logout-link">Logout</a>
    </aside>

    <main class="portal-main">
      <header class="portal-header">
        <div>
          <p class="eyebrow"><?= e($role === 'staff' ? 'Staff Workspace' : 'Member Portal') ?></p>
          <h1><?= e($pageTitle) ?></h1>
          <p class="header-sub"><?= e($pageSubtitle) ?></p>
        </div>
        <div class="header-user">
          <div class="header-user-meta">
            <strong><?= e($displayName) ?></strong>
            <small><?= e(ucfirst($role)) ?> Account</small>
          </div>
          <span class="avatar"><?= e($initials) ?></span>
        </div>
      </header>

      <div class="portal-content">
        <?php if ($flash): ?>
          <div class="flash <?= $flash['type'] === 'success' ? 'flash-success' : 'flash-error' ?>" role="alert">
            <?= e($flash['message']) ?>
          </div>
        <?php endif; ?>
