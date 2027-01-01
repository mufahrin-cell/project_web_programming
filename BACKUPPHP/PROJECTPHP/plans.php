<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth_check.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$plans = $pdo->query(
    "SELECT plan_id, plan_name, duration_months, price, description
     FROM plans
     WHERE status = 'active'
     ORDER BY price ASC, duration_months ASC"
)->fetchAll();

$defaultPerks = [
    'Full gym floor access',
    'Body-weight check-in history',
    'Workout tracking & completion rate',
    'Easy online renewal & cancellation requests',
];

$isMember = !empty($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === 'member';
$isStaff = !empty($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === 'staff';

$publicTitle = 'Membership Plans — ActiveFit';
$publicActiveNav = 'plans';
$publicBodyClass = 'page-bg';
require_once __DIR__ . '/includes/public_header.php';
?>
<link rel="stylesheet" href="<?= e(url('assets/public.css')) ?>" />

<section class="about-banner">
  <div class="container">
    <p class="aside-eyebrow">MEMBERSHIP PLANS</p>
    <h1>Simple plans, transparent pricing.</h1>
    <p>Every active plan includes full gym access, workout logging, body-weight tracking, and online payment history.</p>
  </div>
</section>

<section class="section">
  <div class="container">
    <div class="plans-grid">
      <?php if (empty($plans)): ?>
        <div class="info-card">
          <h3>No active membership plans right now</h3>
          <p>Please check back later or contact ActiveFit staff.</p>
        </div>
      <?php else: ?>
        <?php foreach ($plans as $idx => $plan): ?>
          <?php
            $rawDesc = trim((string) ($plan['description'] ?? ''));
            $perks = [];
            if ($rawDesc !== '') {
                foreach (preg_split('/\R/', $rawDesc) as $line) {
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
              <?= (int) $plan['duration_months'] ?> month<?= (int) $plan['duration_months'] > 1 ? 's' : '' ?> duration
              &bull; approx. <?= e(format_rm((float) $plan['price'] / max(1, (int) $plan['duration_months']))) ?>/mo
            </p>

            <ul class="plan-perks">
              <?php foreach ($perks as $perk): ?>
                <li><?= e($perk) ?></li>
              <?php endforeach; ?>
            </ul>

            <?php if ($isMember): ?>
              <a class="btn-pub btn-pub-primary" href="<?= e(url('member/apply.php?plan_id=' . (int) $plan['plan_id'])) ?>">Apply This Plan</a>
            <?php elseif ($isStaff): ?>
              <a class="btn-pub btn-pub-navy" href="<?= e(url('staff/plans.php?edit_id=' . (int) $plan['plan_id'])) ?>">Edit Plan</a>
            <?php else: ?>
              <a class="btn-pub btn-pub-primary" href="<?= e(url('auth/register.php')) ?>">Register to Apply</a>
            <?php endif; ?>
          </article>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>
</section>

<footer class="site-footer">
  <div class="container footer-inner">
    <span>&copy; <?= date('Y') ?> ActiveFit Gym Management &amp; Health Tracking System.</span>
    <div class="footer-links">
      <a href="<?= e(url('index.php')) ?>">Home</a>
      <a href="<?= e(url('about.php')) ?>">About Us</a>
      <a href="<?= e(url('plans.php')) ?>">Plans</a>
      <a href="<?= e(url('auth/login.php')) ?>">Login</a>
    </div>
  </div>
</footer>
</body>
</html>
