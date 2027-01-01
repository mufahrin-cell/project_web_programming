<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';

require_role('member');
$userId = (int) $_SESSION['user_id'];

$plans = $pdo->query(
    "SELECT plan_id, plan_name, duration_months, price, status
     FROM plans
     WHERE status = 'active'
     ORDER BY price ASC, duration_months ASC"
)->fetchAll();

$curStmt = $pdo->prepare(
    "SELECT m.membership_id, m.membership_status, p.plan_name, m.expiry_date
     FROM membership m
     JOIN plans p ON p.plan_id = m.plan_id
     WHERE m.user_id = :uid AND m.membership_status IN ('active', 'pending')
     ORDER BY (m.membership_status = 'active') DESC, m.membership_id DESC
     LIMIT 1"
);
$curStmt->execute(['uid' => $userId]);
$openMembership = $curStmt->fetch() ?: null;

$pageTitle = 'Membership Plans';
$pageSubtitle = 'Choose an active plan to apply. Inactive plans are hidden from new applications.';
$activeNav = 'plans';
require_once __DIR__ . '/../includes/header.php';
?>

<?php if ($openMembership): ?>
  <section class="panel">
    <div class="panel-header" style="margin-bottom: 0;">
      <div>
        <h2>Current Subscription Status</h2>
        <p>
          <strong><?= e($openMembership['plan_name']) ?></strong> —
          <span class="badge <?= e(badge_class($openMembership['membership_status'])) ?>"><?= e($openMembership['membership_status']) ?></span>
          <?php if ($openMembership['membership_status'] === 'active' && !empty($openMembership['expiry_date'])): ?>
            (expires <?= e(format_date($openMembership['expiry_date'])) ?>)
          <?php endif; ?>
        </p>
      </div>
      <?php if ($openMembership['membership_status'] === 'pending'): ?>
        <a class="btn btn-primary btn-sm" href="<?= e(url('member/payment.php')) ?>">Submit Payment</a>
      <?php else: ?>
        <a class="btn btn-outline btn-sm" href="<?= e(url('member/requests.php')) ?>">Request Renewal / Cancel</a>
      <?php endif; ?>
    </div>
  </section>
<?php endif; ?>

<section class="plans-grid">
  <?php if (empty($plans)): ?>
    <div class="panel">
      <p class="text-muted">No active membership plans are available right now.</p>
    </div>
  <?php else: ?>
    <?php foreach ($plans as $plan): ?>
      <article class="plan-card">
        <h3><?= e($plan['plan_name']) ?></h3>
        <div class="plan-price"><?= e(format_rm($plan['price'])) ?></div>
        <p class="plan-duration">
          <?= (int) $plan['duration_months'] ?> month<?= (int) $plan['duration_months'] > 1 ? 's' : '' ?> duration
        </p>
        <p class="text-muted">
          Approx. <?= e(format_rm((float) $plan['price'] / max(1, (int) $plan['duration_months']))) ?> / month
        </p>
        <?php if ($openMembership): ?>
          <span class="btn btn-outline btn-block">Unavailable (Active / Pending)</span>
        <?php else: ?>
          <a class="btn btn-primary btn-block" href="<?= e(url('member/apply.php?plan_id=' . (int) $plan['plan_id'])) ?>">
            Apply This Plan
          </a>
        <?php endif; ?>
      </article>
    <?php endforeach; ?>
  <?php endif; ?>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
