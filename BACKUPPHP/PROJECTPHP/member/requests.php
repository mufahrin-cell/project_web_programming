<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';

require_role('member');
$userId = (int) $_SESSION['user_id'];

// Active plans for renewal requests (BR-12)
$plans = $pdo->query(
    "SELECT plan_id, plan_name, duration_months, price
     FROM plans
     WHERE status = 'active'
     ORDER BY price ASC"
)->fetchAll();

// Check user's membership state
$statusStmt = $pdo->prepare(
    'SELECT membership_status, COUNT(*) AS cnt
     FROM membership
     WHERE user_id = :uid
     GROUP BY membership_status'
);
$statusStmt->execute(['uid' => $userId]);
$statusCounts = [];
foreach ($statusStmt->fetchAll() as $row) {
    $statusCounts[$row['membership_status']] = (int) $row['cnt'];
}
$hasActive = ($statusCounts['active'] ?? 0) > 0;
$hasExpired = ($statusCounts['expired'] ?? 0) > 0;
$canRenew = $hasActive || $hasExpired;
$canCancel = $hasActive;

$errors = [];
$requestType = 'renewal';
$reason = '';
$requestedPlanId = (int) ($plans[0]['plan_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $requestType = $_POST['request_type'] ?? '';
    $reason = trim($_POST['reason'] ?? '');
    $requestedPlanId = isset($_POST['requested_plan_id']) ? (int) $_POST['requested_plan_id'] : 0;

    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid form token. Please refresh and try again.';
    }
    if (!in_array($requestType, ['renewal', 'cancellation'], true)) {
        $errors[] = 'Invalid request type.';
    }

    if (empty($errors)) {
        $dupStmt = $pdo->prepare(
            "SELECT request_id FROM request
             WHERE user_id = :uid AND request_type = :req_type AND request_status = 'pending'
             LIMIT 1"
        );
        $dupStmt->execute([
            'uid' => $userId,
            'req_type' => $requestType,
        ]);
        if ($dupStmt->fetch()) {
            $errors[] = 'You already have a pending ' . $requestType . ' request waiting for staff review.';
        }
    }

    if (empty($errors) && $requestType === 'renewal') {
        if (!$canRenew) {
            $errors[] = 'Only members with an active or expired membership can request a renewal.';
        } else {
            $planStmt = $pdo->prepare(
                "SELECT plan_id FROM plans WHERE plan_id = :pid AND status = 'active' LIMIT 1"
            );
            $planStmt->execute(['pid' => $requestedPlanId]);
            if (!$planStmt->fetch()) {
                $errors[] = 'Please choose an active plan for renewal.';
            }
        }
    }

    if (empty($errors) && $requestType === 'cancellation') {
        if (!$canCancel) {
            $errors[] = 'Only active memberships can submit a cancellation request.';
        }
        $requestedPlanId = 0; // Stored as NULL in DB for cancellations
    }

    if (empty($errors)) {
        if ($requestType === 'renewal') {
            $insertStmt = $pdo->prepare(
                "INSERT INTO request (request_type, reason, request_status, user_id, requested_plan_id)
                 VALUES ('renewal', :reason, 'pending', :user_id, :plan_id)"
            );
            $insertStmt->execute([
                'reason' => $reason !== '' ? $reason : null,
                'user_id' => $userId,
                'plan_id' => $requestedPlanId,
            ]);
        } else {
            $insertStmt = $pdo->prepare(
                "INSERT INTO request (request_type, reason, request_status, user_id, requested_plan_id)
                 VALUES ('cancellation', :reason, 'pending', :user_id, NULL)"
            );
            $insertStmt->execute([
                'reason' => $reason !== '' ? $reason : null,
                'user_id' => $userId,
            ]);
        }

        set_flash('success', 'Your ' . $requestType . ' request has been submitted for staff review.');
        redirect('member/requests.php');
    }
}

$histStmt = $pdo->prepare(
    'SELECT r.request_id, r.request_type, r.request_date, r.reason, r.request_status, p.plan_name
     FROM request r
     LEFT JOIN plans p ON p.plan_id = r.requested_plan_id
     WHERE r.user_id = :uid
     ORDER BY r.request_id DESC'
);
$histStmt->execute(['uid' => $userId]);
$requests = $histStmt->fetchAll();

$pageTitle = 'Renewal & Cancellation Requests';
$pageSubtitle = 'Submit requests for staff review. Cancellations take effect only after approval (BR-07).';
$activeNav = 'requests';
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
      <h2>Submit a Request</h2>
      <p>Choose whether you want to renew your membership or request cancellation.</p>
    </div>
  </div>

  <?php if (!$canRenew && !$canCancel): ?>
    <p class="text-muted">
      You need an active or expired membership before submitting a renewal or cancellation request.
      <a href="<?= e(url('member/plans.php')) ?>">Apply for a plan first</a>.
    </p>
  <?php else: ?>
    <form class="form-stack" method="post" action="<?= e(url('member/requests.php')) ?>">
      <?= csrf_field() ?>

      <div class="form-grid">
        <div class="field">
          <label for="request_type">Request Type</label>
          <select id="request_type" name="request_type" required>
            <?php if ($canRenew): ?>
              <option value="renewal" <?= $requestType === 'renewal' ? 'selected' : '' ?>>Renewal</option>
            <?php endif; ?>
            <?php if ($canCancel): ?>
              <option value="cancellation" <?= $requestType === 'cancellation' ? 'selected' : '' ?>>Cancellation</option>
            <?php endif; ?>
          </select>
        </div>

        <div class="field" id="requestedPlanWrap">
          <label for="requested_plan_id">Requested Plan (for renewal)</label>
          <select id="requested_plan_id" name="requested_plan_id">
            <?php foreach ($plans as $plan): ?>
              <option value="<?= (int) $plan['plan_id'] ?>" <?= (int) $plan['plan_id'] === $requestedPlanId ? 'selected' : '' ?>>
                <?= e($plan['plan_name']) ?> — <?= (int) $plan['duration_months'] ?> month<?= (int) $plan['duration_months'] > 1 ? 's' : '' ?> (<?= e(format_rm($plan['price'])) ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div class="field">
        <label for="reason">Reason / Notes (optional)</label>
        <textarea id="reason" name="reason" placeholder="Share any details or reason for staff review..."><?= e($reason) ?></textarea>
      </div>

      <div class="actions-row">
        <button type="submit" class="btn btn-primary">Submit Request</button>
      </div>
    </form>
  <?php endif; ?>
</section>

<section class="panel">
  <div class="panel-header">
    <div>
      <h2>Request History</h2>
      <p>Track all submitted renewal and cancellation requests (FR-20).</p>
    </div>
  </div>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Request ID</th>
          <th>Type</th>
          <th>Requested Plan</th>
          <th>Date</th>
          <th>Reason</th>
          <th>Status</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($requests)): ?>
          <tr><td colspan="6" class="empty-cell">No requests submitted yet.</td></tr>
        <?php else: ?>
          <?php foreach ($requests as $req): ?>
            <tr>
              <td>#<?= (int) $req['request_id'] ?></td>
              <td><?= e(ucfirst($req['request_type'])) ?></td>
              <td><?= e($req['plan_name'] ?? '-') ?></td>
              <td><?= e(format_date($req['request_date'])) ?></td>
              <td><?= e($req['reason'] ?? '-') ?></td>
              <td><span class="badge <?= e(badge_class($req['request_status'])) ?>"><?= e($req['request_status']) ?></span></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<script>
  const reqTypeSelect = document.getElementById('request_type');
  const planWrap = document.getElementById('requestedPlanWrap');
  const syncPlanVisibility = () => {
    if (!reqTypeSelect || !planWrap) return;
    planWrap.classList.toggle('hidden', reqTypeSelect.value !== 'renewal');
  };
  if (reqTypeSelect) {
    reqTypeSelect.addEventListener('change', syncPlanVisibility);
    syncPlanVisibility();
  }
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
