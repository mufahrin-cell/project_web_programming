<?php
$publicTitle = $publicTitle ?? 'ActiveFit Gym Management';
$publicActiveNav = $publicActiveNav ?? '';
$isLoggedIn = !empty($_SESSION['user_id']) && !empty($_SESSION['role']);
$dashUrl = ($isLoggedIn && $_SESSION['role'] === 'staff')
    ? 'staff/dashboard.php'
    : 'member/dashboard.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?= e($publicTitle) ?></title>
  <link rel="stylesheet" href="<?= e(url('assets/css/public.css')) ?>" />
</head>
<body class="<?= e($publicBodyClass ?? '') ?>">
  <header class="site-header">
    <div class="nav-container">
      <a href="<?= e(url('index.php')) ?>" class="brand-link">
        <span class="brand-badge" aria-hidden="true">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M6.5 6.5v11" />
            <path d="M17.5 6.5v11" />
            <path d="M3 9.5v5" />
            <path d="M21 9.5v5" />
            <path d="M6.5 12h11" />
          </svg>
        </span>
        <span>Active<span class="brand-fit">Fit</span></span>
      </a>

      <button type="button" class="nav-toggle" id="publicNavToggle" aria-label="Toggle menu" aria-expanded="false">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
          <path d="M4 7h16M4 12h16M4 17h16" />
        </svg>
      </button>

      <nav class="nav-links" id="publicNavLinks" aria-label="Primary navigation">
        <a href="<?= e(url('index.php')) ?>" class="<?= $publicActiveNav === 'home' ? 'is-active' : '' ?>">Home</a>
        <a href="<?= e(url('about.php')) ?>" class="<?= $publicActiveNav === 'about' ? 'is-active' : '' ?>">About Us</a>
        <a href="<?= e(url('subscriptionplan.php')) ?>" class="<?= $publicActiveNav === 'plans' ? 'is-active' : '' ?>">Membership Plans</a>

        <?php if ($isLoggedIn): ?>
          <a href="<?= e(url($dashUrl)) ?>" class="nav-btn">Dashboard</a>
          <a href="<?= e(url('auth/logout.php')) ?>" class="nav-btn nav-btn-outline">Logout</a>
        <?php else: ?>
          <a href="<?= e(url('auth/login.php')) ?>" class="<?= $publicActiveNav === 'login' ? 'is-active' : '' ?>">Login</a>
          <a href="<?= e(url('auth/register.php')) ?>" class="nav-btn">Register</a>
        <?php endif; ?>
      </nav>
    </div>
  </header>

  <script>
    (function () {
      const btn = document.getElementById('publicNavToggle');
      const nav = document.getElementById('publicNavLinks');
      if (btn && nav) {
        btn.addEventListener('click', () => {
          const open = nav.classList.toggle('is-open');
          btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
      }
    })();
  </script>
