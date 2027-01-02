<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth_check.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$activePlans = $pdo->query(
    "SELECT plan_id, plan_name, duration_months, price, description
     FROM plans
     WHERE status = 'active'
     ORDER BY price ASC, duration_months ASC
     LIMIT 4"
)->fetchAll();

$defaultPerks = [
    'Full gym floor access',
    'Workout & body-weight tracker',
    'Online renewal & payment history',
];

$isMember = !empty($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === 'member';
$isStaff = !empty($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === 'staff';

$publicTitle = 'ActiveFit — Gym Membership & Health Tracking';
$publicActiveNav = 'home';
$publicBodyClass = 'page-bg';
require_once __DIR__ . '/includes/public_header.php';
?>
<link rel="stylesheet" href="assets/public.css" />

  <section class="hero">
    <div class="container">
      <div class="hero-inner">
        <p class="aside-eyebrow">WELCOME TO ACTIVEFIT SYSTEM</p>
        <h1>Stronger habits start with one smart platform.</h1>
        <p class="hero-copy">
          Apply to join us today and unleash your full potential with our ActiveFit Gym Management & Health Tracking System.
        </p>
        <div class="hero-actions">
          <?php if ($isMember): ?>
            <a class="btn-pub btn-pub-primary" href="member/dashboard.php">Go to Member Dashboard</a>
            <a class="btn-pub btn-pub-ghost" href="member/plans.php">Apply a Plan</a>
          <?php elseif ($isStaff): ?>
            <a class="btn-pub btn-pub-primary" href="staff/dashboard.php">Go to Staff Dashboard</a>
            <a class="btn-pub btn-pub-ghost" href="staff/payments.php">Verify Payments</a>
          <?php else: ?>
            <a class="btn-pub btn-pub-primary" href="auth/register.php">Join ActiveFit</a>
            <a class="btn-pub btn-pub-ghost" href="subscriptionplan.php">View Membership Plans</a>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </section>

  <section class="section section-white">
    <div class="container">
      <div class="section-head">
        <h2>Everything you need to stay consistent</h2>
        <p>Built for both members managing their fitness journey and gym staff management operations.</p>
      </div>

      <div class="feature-grid" style="display: flex; flex-wrap: wrap; justify-content: center; align-items: center; gap: 16px;">
        <article class="info-card" style="display: inline-flex; align-items: center; gap: 12px; width: fit-content; min-height: 0; padding: 14px 20px;">
          <div class="info-icon" aria-hidden="true" style="margin: 0; flex-shrink: 0;">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <rect x="2" y="5" width="20" height="14" rx="2" /><path d="M2 10h20" />
            </svg>
          </div>
          <h3 style="margin: 0; font-size: 1rem; line-height: 1.3;">Easy Membership &amp; Payments</h3>
        </article>

        <article class="info-card" style="display: inline-flex; align-items: center; gap: 12px; width: fit-content; min-height: 0; padding: 14px 20px;">
          <div class="info-icon" aria-hidden="true" style="margin: 0; flex-shrink: 0;">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M3 3v18h18" /><path d="m7 14 4-4 4 3 5-6" />
            </svg>
          </div>
          <h3 style="margin: 0; font-size: 1rem; line-height: 1.3;">Body-Weight &amp; Workout Tracking</h3>
        </article>

        <article class="info-card" style="display: inline-flex; align-items: center; gap: 12px; width: fit-content; min-height: 0; padding: 14px 20px;">
          <div class="info-icon" aria-hidden="true" style="margin: 0; flex-shrink: 0;">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z" />
            </svg>
          </div>
          <h3 style="margin: 0; font-size: 1rem; line-height: 1.3;">Role-Based Staff Control</h3>
        </article>
      </div>
    </div>
  </section>

  <section class="section">
    <div class="container">
      <div class="section-head">
        <h2>Active Membership Plans</h2>
        <p>Join us today with flexible price options!</p>
      </div>

      <div class="plans-grid">
        <?php if (empty($activePlans)): ?>
          <div class="info-card">
            <h3>No active plans available</h3>
            <p>Check back soon or contact ActiveFit staff for current membership rates.</p>
          </div>
        <?php else: ?>
          <?php foreach ($activePlans as $idx => $plan): ?>
            <?php
              $rawDesc = trim((string) ($plan['description'] ?? ''));
              $perks = [];
              if ($rawDesc !== '') {
                  $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", $rawDesc));
                  foreach ($lines as $line) {
                      $line = trim($line);
                      if ($line !== '') {
                          $perks[] = $line;
                      }
                  }
              }
              if (empty($perks)) {
                  $perks = $defaultPerks;
              }
            ?>
            <article class="plan-card <?= $idx === 1 ? 'is-featured' : '' ?>">
              <h3><?= e($plan['plan_name']) ?></h3>
              <div class="plan-price"><?= e(format_rm($plan['price'])) ?></div>
              <p class="plan-meta">
                <?= (int) $plan['duration_months'] ?> month<?= (int) $plan['duration_months'] > 1 ? 's' : '' ?>
                &bull; approx. <?= e(format_rm((float) $plan['price'] / max(1, (int) $plan['duration_months']))) ?>/mo
              </p>
              <ul class="plan-perks">
                <?php foreach ($perks as $perk): ?>
                  <li><?= e($perk) ?></li>
                <?php endforeach; ?>
              </ul>
              <?php if ($isMember): ?>
                <a class="btn-pub btn-pub-primary" href="member/apply.php?plan_id=<?= (int) $plan['plan_id'] ?>">Apply Now</a>
              <?php elseif ($isStaff): ?>
                <a class="btn-pub btn-pub-navy" href="staff/plans.php?edit_id=<?= (int) $plan['plan_id'] ?>">Manage Plan</a>
              <?php else: ?>
                <a class="btn-pub btn-pub-primary" href="auth/register.php">Get Started</a>
              <?php endif; ?>
            </article>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>
  </section>

  <section class="cta-band">
    <div class="container">
      <h2>Ready to track your progress?</h2>
      <p>Create your account today or sign in to continue your current training plan.</p>
      <div class="hero-actions" style="justify-content:center;">
        <a class="btn-pub btn-pub-primary" href="auth/register.php">Register Now</a>
        <a class="btn-pub btn-pub-ghost" href="auth/login.php">Login</a>
      </div>
    </div>
  </section>

  <footer class="site-footer">
    <div class="container footer-inner">
      <span>&copy; <?= date('Y') ?> ActiveFit Gym Management &amp; Health Tracking System.</span>
      <div class="footer-links">
        <a href="index.php">Home</a>
        <a href="about.php">About Us</a>
        <a href="subscriptionplan.php">Plans</a>
        <a href="auth/login.php">Login</a>
      </div>
    </div>
  </footer>
</body>
</html>
