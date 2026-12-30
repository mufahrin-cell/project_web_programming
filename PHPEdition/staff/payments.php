<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';

require_role('staff');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Invalid form token. Please refresh and try again.');
        redirect('staff/payments.php');
    }

    $action = $_POST['action'] ?? '';
    $flashType = 'error';
    $flashMsg = 'Invalid action.';

    if ($action === 'verify_payment') {
        $paymentId = (int) ($_POST['payment_id'] ?? 0);
        $startDate = trim($_POST['start_date'] ?? '');

        if ($paymentId <= 0 || !is_valid_date($startDate)) {
            $flashMsg = 'Please enter a valid start date before verifying payment.';
        } else {
            try {
                $pdo->beginTransaction();

                $stmt = $pdo->prepare(
                    'SELECT py.payment_id, py.verification_status, py.membership_id,
                            m.user_id, m.membership_status, p.plan_name, p.duration_months
                     FROM payment py
                     JOIN membership m ON m.membership_id = py.membership_id
                     JOIN plans p ON p.plan_id = m.plan_id
                     WHERE py.payment_id = :pid
                     LIMIT 1
                     FOR UPDATE'
                );
                $stmt->execute(['pid' => $paymentId]);
                $pay = $stmt->fetch();

                if (!$pay) {
                    $pdo->rollBack();
                    $flashMsg = 'Payment record not found.';
                } elseif ($pay['verification_status'] !== 'pending') {
                    $pdo->rollBack();
                    $flashMsg = 'Payment #' . $paymentId . ' has already been processed.';
                } else {
                    $expiryDate = calculate_expiry_date($startDate, (int) $pay['duration_months']);

                    $updPay = $pdo->prepare(
                        "UPDATE payment SET verification_status = 'verified' WHERE payment_id = :pid"
                    );
                    $updPay->execute(['pid' => $paymentId]);

                    $updMem = $pdo->prepare(
                        "UPDATE membership
                         SET start_date = :start_date, expiry_date = :expiry_date, membership_status = 'active'
                         WHERE membership_id = :mid"
                    );
                    $updMem->execute([
                        'start_date' => $startDate,
                        'expiry_date' => $expiryDate,
                        'mid' => (int) $pay['membership_id'],
                    ]);

                    // Expire any older active membership for this user whose expiry date is before the new start date
                    $expireOld = $pdo->prepare(
                        "UPDATE membership
                         SET membership_status = 'expired'
                         WHERE user_id = :uid
                           AND membership_id <> :mid
                           AND membership_status = 'active'
                           AND expiry_date < :start_check"
                    );
                    $expireOld->execute([
                        'uid' => (int) $pay['user_id'],
                        'mid' => (int) $pay['membership_id'],
                        'start_check' => $startDate,
                    ]);

                    $pdo->commit();
                    $flashType = 'success';
                    $flashMsg = 'Payment #' . $paymentId . ' verified! Membership #' . (int) $pay['membership_id'] . ' (' . $pay['plan_name'] . ') is active from ' . format_date($startDate) . ' to ' . format_date($expiryDate) . '.';
                }
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('ActiveFit staff/payments.php verify error: ' . $e->getMessage());
                $flashMsg = 'Database error while verifying payment.';
            }
        }
    } elseif ($action === 'reject_payment') {
        $paymentId = (int) ($_POST['payment_id'] ?? 0);
        if ($paymentId <= 0) {
            $flashMsg = 'Invalid payment ID.';
        } else {
            $upd = $pdo->prepare(
                "UPDATE payment
                 SET verification_status = 'rejected'
                 WHERE payment_id = :pid AND verification_status = 'pending'"
            );
            $upd->execute(['pid' => $paymentId]);
            if ($upd->rowCount() > 0) {
                $flashType = 'success';
                $flashMsg = 'Payment #' . $paymentId . ' marked as rejected. The member can resubmit payment proof.';
            } else {
                $flashMsg = 'Payment #' . $paymentId . ' is not pending or does not exist.';
            }
        }
    } elseif ($action === 'update_membership_status') {
        $membershipId = (int) ($_POST['membership_id'] ?? 0);
        $newStatus = $_POST['membership_status'] ?? '';
        $startDate = trim($_POST['start_date'] ?? '');
        $allowedStatuses = ['pending', 'active', 'expired', 'cancelled', 'rejected'];

        if ($membershipId <= 0 || !in_array($newStatus, $allowedStatuses, true)) {
            $flashMsg = 'Invalid membership status update.';
        } else {
            $mStmt = $pdo->prepare(
                'SELECT m.membership_id, m.start_date, m.expiry_date, p.duration_months
                 FROM membership m
                 JOIN plans p ON p.plan_id = m.plan_id
                 WHERE m.membership_id = :mid
                 LIMIT 1'
            );
            $mStmt->execute(['mid' => $membershipId]);
            $mem = $mStmt->fetch();

            if (!$mem) {
                $flashMsg = 'Membership record not found.';
            } elseif ($newStatus === 'active') {
                $effectiveStart = is_valid_date($startDate) ? $startDate : ($mem['start_date'] ?? '');
                if (!is_valid_date($effectiveStart)) {
                    $flashMsg = 'A valid start date is required to set a membership to active.';
                } else {
                    $expiryDate = calculate_expiry_date($effectiveStart, (int) $mem['duration_months']);
                    $upd = $pdo->prepare(
                        "UPDATE membership
                         SET start_date = :start_date, expiry_date = :expiry_date, membership_status = 'active'
                         WHERE membership_id = :mid"
                    );
                    $upd->execute([
                        'start_date' => $effectiveStart,
                        'expiry_date' => $expiryDate,
                        'mid' => $membershipId,
                    ]);
                    $flashType = 'success';
                    $flashMsg = 'Membership #' . $membershipId . ' updated to active (' . format_date($effectiveStart) . ' to ' . format_date($expiryDate) . ').';
                }
            } else {
                $upd = $pdo->prepare(
                    'UPDATE membership SET membership_status = :status WHERE membership_id = :mid'
                );
                $upd->execute([
                    'status' => $newStatus,
                    'mid' => $membershipId,
                ]);
                $flashType = 'success';
                $flashMsg = 'Membership #' . $membershipId . ' status updated to ' . $newStatus . '.';
            }
        }
    }

    set_flash($flashType, $flashMsg);
    redirect('staff/payments.php');
}

// Pending payments queue with suggested start date for renewals
$pendingPayments = $pdo->query(
    "SELECT py.payment_id, py.amount, py.payment_date, py.payment_method, py.membership_id,
            m.membership_status, u.full_name, u.email, p.plan_name, p.duration_months,
            (SELECT DATE_ADD(MAX(m2.expiry_date), INTERVAL 1 DAY)
             FROM membership m2
             WHERE m2.user_id = m.user_id
               AND m2.membership_status = 'active'
               AND m2.membership_id <> m.membership_id
               AND m2.expiry_date >= CURDATE()) AS suggested_start
     FROM payment py
     JOIN membership m ON m.membership_id = py.membership_id
     JOIN users u ON u.user_id = m.user_id
     JOIN plans p ON p.plan_id = m.plan_id
     WHERE py.verification_status = 'pending'
     ORDER BY py.payment_date ASC, py.payment_id ASC"
)->fetchAll();

// Processed payments history
$paymentHistory = $pdo->query(
    "SELECT py.payment_id, py.amount, py.payment_date, py.payment_method, py.verification_status,
            py.membership_id, u.full_name, p.plan_name
     FROM payment py
     JOIN membership m ON m.membership_id = py.membership_id
     JOIN users u ON u.user_id = m.user_id
     JOIN plans p ON p.plan_id = m.plan_id
     WHERE py.verification_status <> 'pending'
     ORDER BY py.payment_id DESC
     LIMIT 100"
)->fetchAll();

// Subscriptions list for manual status processing (FR-09)
$memberships = $pdo->query(
    'SELECT m.membership_id, m.start_date, m.expiry_date, m.membership_status,
            u.full_name, u.email, p.plan_name, p.duration_months
     FROM membership m
     JOIN users u ON u.user_id = m.user_id
     JOIN plans p ON p.plan_id = m.plan_id
     ORDER BY (m.membership_status = \'active\') DESC, (m.membership_status = \'pending\') DESC, m.membership_id DESC
     LIMIT 100'
)->fetchAll();

$pageTitle = 'Payment Verification & Subscriptions';
$pageSubtitle = 'Verify member payments, calculate expiry dates (BR-06), and manage subscription statuses (FR-09).';
$activeNav = 'payments';
require_once __DIR__ . '/../includes/header.php';
?>

<section class="panel">
  <div class="panel-header">
    <div>
      <h2>Pending Payments Queue</h2>
      <p><?= count($pendingPayments) ?> payment<?= count($pendingPayments) === 1 ? '' : 's' ?> awaiting verification. Confirming sets start date and calculates expiry automatically.</p>
    </div>
  </div>

  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Payment</th>
          <th>Member / Plan</th>
          <th>Amount</th>
          <th>Method &amp; Date</th>
          <th>Evidence</th>
          <th>Verify / Reject</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($pendingPayments)): ?>
          <tr><td colspan="6" class="empty-cell">No pending payments to verify.</td></tr>
        <?php else: ?>
          <?php foreach ($pendingPayments as $pay): ?>
            <?php
              $defaultStart = !empty($pay['suggested_start']) ? $pay['suggested_start'] : date('Y-m-d');
              $previewExpiry = calculate_expiry_date($defaultStart, (int) $pay['duration_months']);
            ?>
            <tr>
              <td>
                <strong>#<?= (int) $pay['payment_id'] ?></strong><br />
                <span class="text-muted">Mem #<?= (int) $pay['membership_id'] ?></span>
              </td>
              <td>
                <strong><?= e($pay['full_name']) ?></strong><br />
                <span class="text-muted"><?= e($pay['plan_name']) ?> (<?= (int) $pay['duration_months'] ?> mo)</span>
              </td>
              <td><strong><?= e(format_rm($pay['amount'])) ?></strong></td>
              <td>
                <?= e($pay['payment_method']) ?><br />
                <span class="text-muted"><?= e(format_date($pay['payment_date'])) ?></span>
              </td>
              <td>
                <?php if (find_payment_evidence((int) $pay['payment_id']) !== null): ?>
                  <a class="btn btn-outline btn-sm" href="<?= e(url('includes/evidence.php?payment_id=' . (int) $pay['payment_id'])) ?>" target="_blank" rel="noopener">View</a>
                <?php else: ?>
                  <span class="text-muted">None</span>
                <?php endif; ?>
              </td>
              <td>
                <form
                  class="form-stack"
                  method="post"
                  action="<?= e(url('staff/payments.php')) ?>"
                  data-confirm="Verify payment #<?= (int) $pay['payment_id'] ?> and activate membership #<?= (int) $pay['membership_id'] ?>?"
                >
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="verify_payment" />
                  <input type="hidden" name="payment_id" value="<?= (int) $pay['payment_id'] ?>" />
                  <div class="field">
                    <label for="start_<?= (int) $pay['payment_id'] ?>">Start Date</label>
                    <input
                      type="date"
                      id="start_<?= (int) $pay['payment_id'] ?>"
                      name="start_date"
                      value="<?= e($defaultStart) ?>"
                      data-duration-months="<?= (int) $pay['duration_months'] ?>"
                      data-expiry-target="exp_preview_<?= (int) $pay['payment_id'] ?>"
                      required
                    />
                  </div>
                  <small class="text-muted">
                    Est. expiry: <strong id="exp_preview_<?= (int) $pay['payment_id'] ?>"><?= e($previewExpiry) ?></strong>
                  </small>
                  <div class="actions-row">
                    <button type="submit" class="btn btn-primary btn-sm">Verify &amp; Activate</button>
                  </div>
                </form>

                <form
                  class="inline-form"
                  method="post"
                  action="<?= e(url('staff/payments.php')) ?>"
                  style="display: inline-block; margin-top: 6px;"
                  data-confirm="Reject payment #<?= (int) $pay['payment_id'] ?>? The member will be allowed to resubmit."
                >
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="reject_payment" />
                  <input type="hidden" name="payment_id" value="<?= (int) $pay['payment_id'] ?>" />
                  <button type="submit" class="btn btn-danger btn-sm">Reject</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<section class="panel">
  <div class="panel-header">
    <div>
      <h2>Subscription Status Management (FR-09)</h2>
      <p>Update existing memberships (for example, marking past-due subscriptions as expired or cancelling).</p>
    </div>
  </div>

  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>ID</th>
          <th>Member</th>
          <th>Plan</th>
          <th>Start / Expiry</th>
          <th>Current Status</th>
          <th>Update Status</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($memberships)): ?>
          <tr><td colspan="6" class="empty-cell">No membership records found.</td></tr>
        <?php else: ?>
          <?php foreach ($memberships as $mem): ?>
            <tr>
              <td>#<?= (int) $mem['membership_id'] ?></td>
              <td>
                <strong><?= e($mem['full_name']) ?></strong><br />
                <span class="text-muted"><?= e($mem['email']) ?></span>
              </td>
              <td><?= e($mem['plan_name']) ?></td>
              <td>
                <?= e(format_date($mem['start_date'])) ?> &rarr; <?= e(format_date($mem['expiry_date'])) ?>
              </td>
              <td><span class="badge <?= e(badge_class($mem['membership_status'])) ?>"><?= e($mem['membership_status']) ?></span></td>
              <td>
                <form class="inline-form" method="post" action="<?= e(url('staff/payments.php')) ?>" data-confirm="Update membership #<?= (int) $mem['membership_id'] ?> status?">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="update_membership_status" />
                  <input type="hidden" name="membership_id" value="<?= (int) $mem['membership_id'] ?>" />
                  <input type="hidden" name="start_date" value="<?= e($mem['start_date'] ?? '') ?>" />
                  <div class="actions-row">
                    <select name="membership_status" aria-label="Status for membership <?= (int) $mem['membership_id'] ?>">
                      <?php foreach (['pending', 'active', 'expired', 'cancelled', 'rejected'] as $st): ?>
                        <option value="<?= e($st) ?>" <?= $mem['membership_status'] === $st ? 'selected' : '' ?>><?= e(ucfirst($st)) ?></option>
                      <?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn btn-outline btn-sm">Update</button>
                  </div>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<section class="panel">
  <div class="panel-header">
    <div>
      <h2>Processed Payment History</h2>
      <p>Latest 100 verified or rejected payment records (FR-20).</p>
    </div>
  </div>

  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Payment ID</th>
          <th>Member</th>
          <th>Plan</th>
          <th>Amount</th>
          <th>Date</th>
          <th>Method</th>
          <th>Evidence</th>
          <th>Status</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($paymentHistory)): ?>
          <tr><td colspan="8" class="empty-cell">No processed payments yet.</td></tr>
        <?php else: ?>
          <?php foreach ($paymentHistory as $pay): ?>
            <tr>
              <td>#<?= (int) $pay['payment_id'] ?></td>
              <td><?= e($pay['full_name']) ?></td>
              <td><?= e($pay['plan_name']) ?> (#<?= (int) $pay['membership_id'] ?>)</td>
              <td><strong><?= e(format_rm($pay['amount'])) ?></strong></td>
              <td><?= e(format_date($pay['payment_date'])) ?></td>
              <td><?= e($pay['payment_method']) ?></td>
              <td>
                <?php if (find_payment_evidence((int) $pay['payment_id']) !== null): ?>
                  <a class="btn btn-outline btn-sm" href="<?= e(url('includes/evidence.php?payment_id=' . (int) $pay['payment_id'])) ?>" target="_blank" rel="noopener">View</a>
                <?php else: ?>
                  <span class="text-muted">None</span>
                <?php endif; ?>
              </td>
              <td><span class="badge <?= e(badge_class($pay['verification_status'])) ?>"><?= e($pay['verification_status']) ?></span></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<script>
  document.querySelectorAll('[data-duration-months]').forEach((input) => {
    input.addEventListener('change', () => {
      const target = document.getElementById(input.dataset.expiryTarget);
      if (!target || !/^\d{4}-\d{2}-\d{2}$/.test(input.value)) return;
      const [y, m, d] = input.value.split('-').map(Number);
      const months = Number(input.dataset.durationMonths || 1);
      const dt = new Date(Date.UTC(y, m - 1 + months, d));
      const yy = dt.getUTCFullYear();
      const mm = String(dt.getUTCMonth() + 1).padStart(2, '0');
      const dd = String(dt.getUTCDate()).padStart(2, '0');
      target.textContent = yy + '-' + mm + '-' + dd;
    });
  });
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
