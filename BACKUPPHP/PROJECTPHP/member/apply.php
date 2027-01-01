<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';

require_role('member');
$userId = (int) $_SESSION['user_id'];

// Active plans only (BR-12)
$plans = $pdo->query(
    "SELECT plan_id, plan_name, duration_months, price
     FROM plans
     WHERE status = 'active'
     ORDER BY price ASC"
)->fetchAll();

$planMap = [];
foreach ($plans as $plan) {
    $planMap[(int) $plan['plan_id']] = $plan;
}

// Block duplicate pending/active application
$openStmt = $pdo->prepare(
    "SELECT m.membership_id, m.membership_status, m.expiry_date, p.plan_name
     FROM membership m
     JOIN plans p ON p.plan_id = m.plan_id
     WHERE m.user_id = :uid AND m.membership_status IN ('pending', 'active')
     ORDER BY (m.membership_status = 'active') DESC, m.membership_id DESC
     LIMIT 1"
);
$openStmt->execute(['uid' => $userId]);
$openMembership = $openStmt->fetch() ?: null;

$selectedPlanId = isset($_GET['plan_id']) ? (int) $_GET['plan_id'] : (int) ($plans[0]['plan_id'] ?? 0);
if (!isset($planMap[$selectedPlanId]) && !empty($plans)) {
    $selectedPlanId = (int) $plans[0]['plan_id'];
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid form token. Please refresh and try again.';
    }
    if ($openMembership) {
        $errors[] = 'You already have an active or pending membership. Use Requests for renewals or cancellations.';
    }

    $postedPlanId = (int) ($_POST['plan_id'] ?? 0);
    $planCheck = $pdo->prepare(
        "SELECT plan_id, plan_name, duration_months, price
         FROM plans
         WHERE plan_id = :plan_id AND status = 'active'
         LIMIT 1"
    );
    $planCheck->execute(['plan_id' => $postedPlanId]);
    $chosenPlan = $planCheck->fetch();

    if (!$chosenPlan) {
        $errors[] = 'Selected plan is invalid or no longer active.';
    }

    if (empty($errors)) {
        $insertStmt = $pdo->prepare(
            "INSERT INTO membership (start_date, expiry_date, membership_status, user_id, plan_id)
             VALUES (NULL, NULL, 'pending', :user_id, :plan_id)"
        );
        $insertStmt->execute([
            'user_id' => $userId,
            'plan_id' => (int) $chosenPlan['plan_id'],
        ]);
        $newMembershipId = (int) $pdo->lastInsertId();

        set_flash(
            'success',
            'Application #' . $newMembershipId . ' for ' . $chosenPlan['plan_name'] . ' created. Please record your payment details below.'
        );
        redirect('member/payment.php?membership_id=' . $newMembershipId);
    }
}

$memHistStmt = $pdo->prepare(
    'SELECT m.membership_id, m.start_date, m.expiry_date, m.membership_status, p.plan_name, p.price
     FROM membership m
     JOIN plans p ON p.plan_id = m.plan_id
     WHERE m.user_id = :uid
     ORDER BY m.membership_id DESC'
);
$memHistStmt->execute(['uid' => $userId]);
$history = $memHistStmt->fetchAll();

$pageTitle = 'Apply for Membership';
$pageSubtitle = 'Submit a new membership application based on an active plan.';
$activeNav = 'apply';
require_once __DIR__ . '/../includes/header.php';
?>

<?php if (!empty($errors)): ?>
  <div class="flash flash-error" role="alert">
    <?php foreach ($errors as $error): ?>
      <div><?= e($error) ?></div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<section class="panel">
  <div class="panel-header">
    <div>
      <h2>New Membership Application</h2>
      <p>The membership charge is automatically calculated from the selected plan price.</p>
    </div>
  </div>

  <?php if ($openMembership): ?>
    <div class="flash flash-error" style="margin-bottom: 12px;">
      You currently have a <strong><?= e($openMembership['membership_status']) ?></strong> membership
      (<?= e($openMembership['plan_name']) ?>, #<?= (int) $openMembership['membership_id'] ?>).
    </div>
    <div class="actions-row">
      <?php if ($openMembership['membership_status'] === 'pending'): ?>
        <a class="btn btn-primary" href="<?= e(url('member/payment.php?membership_id=' . (int) $openMembership['membership_id'])) ?>">Go to Payment</a>
      <?php else: ?>
        <a class="btn btn-primary" href="<?= e(url('member/requests.php')) ?>">Request Renewal or Cancellation</a>
      <?php endif; ?>
    </div>
  <?php elseif (empty($plans)): ?>
    <p class="text-muted">No active plans are available for application.</p>
  <?php else: ?>
    <form class="form-stack" method="post" action="<?= e(url('member/apply.php')) ?>" data-confirm="Submit this membership application?">
      <?= csrf_field() ?>

      <div class="field">
        <label for="plan_id">Select Membership Plan</label>
        <select id="plan_id" name="plan_id" required>
          <?php foreach ($plans as $plan): ?>
            <option
              value="<?= (int) $plan['plan_id'] ?>"
              data-price="<?= e(number_format((float) $plan['price'], 2)) ?>"
              data-duration="<?= (int) $plan['duration_months'] ?>"
              <?= (int) $plan['plan_id'] === $selectedPlanId ? 'selected' : '' ?>
            >
              <?= e($plan['plan_name']) ?> — <?= (int) $plan['duration_months'] ?> month<?= (int) $plan['duration_months'] > 1 ? 's' : '' ?> (<?= e(format_rm($plan['price'])) ?>)
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="panel" style="background: var(--bg);">
        <p class="text-muted">Charge Summary (stored plan price — FR-06 / BR-05)</p>
        <h3 id="chargeAmount"><?= e(format_rm($planMap[$selectedPlanId]['price'])) ?></h3>
        <p class="text-muted" id="chargeDuration">
          Duration: <?= (int) $planMap[$selectedPlanId]['duration_months'] ?> month<?= (int) $planMap[$selectedPlanId]['duration_months'] > 1 ? 's' : '' ?>
          (start and expiry dates are confirmed by staff after payment verification)
        </p>
      </div>

      <div class="actions-row">
        <button type="submit" class="btn btn-primary">Confirm &amp; Apply</button>
        <a class="btn btn-outline" href="<?= e(url('member/plans.php')) ?>">Back to Plans</a>
      </div>
    </form>
  <?php endif; ?>
</section>

<section class="panel">
  <div class="panel-header">
    <div>
      <h2>My Membership History</h2>
      <p>Past records are preserved permanently (FR-20).</p>
    </div>
  </div>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>ID</th>
          <th>Plan</th>
          <th>Plan Price</th>
          <th>Start Date</th>
          <th>Expiry Date</th>
          <th>Status</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($history)): ?>
          <tr><td colspan="6" class="empty-cell">No membership applications yet.</td></tr>
        <?php else: ?>
          <?php foreach ($history as $row): ?>
            <tr>
              <td>#<?= (int) $row['membership_id'] ?></td>
              <td><?= e($row['plan_name']) ?></td>
              <td><?= e(format_rm($row['price'])) ?></td>
              <td><?= e(format_date($row['start_date'])) ?></td>
              <td><?= e(format_date($row['expiry_date'])) ?></td>
              <td><span class="badge <?= e(badge_class($row['membership_status'])) ?>"><?= e($row['membership_status']) ?></span></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<script>
  const planSelect = document.getElementById('plan_id');
  const chargeAmount = document.getElementById('chargeAmount');
  const chargeDuration = document.getElementById('chargeDuration');
  if (planSelect && chargeAmount && chargeDuration) {
    planSelect.addEventListener('change', () => {
      const opt = planSelect.options[planSelect.selectedIndex];
      const months = Number(opt.dataset.duration || 1);
      chargeAmount.textContent = 'RM ' + opt.dataset.price;
      chargeDuration.textContent = 'Duration: ' + months + ' month' + (months > 1 ? 's' : '') + ' (start and expiry dates are confirmed by staff after payment verification)';
    });
  }
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
