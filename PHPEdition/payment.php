<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';

require_role('member');
$user = current_user($pdo);
$userId = (int) $user['user_id'];

// Bahagian bank information
$bankName    = 'Bank Islam';
$accountName = 'AZ FIT GYM';
$accountNo   = '1203 8010 0456 78';
$qrFile      = 'assets/images/duitnowqr.jpeg';

$methods = ['Bank Transfer', 'DuitNow QR', 'Cash'];
$errors = [];
$selectedMid = (int) ($_GET['membership_id'] ?? 0);
$selectedMethod = 'Bank Transfer';
$payDate = date('Y-m-d');

// Handle form actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'submit';

    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid form token. Please refresh and try again.';
    } elseif ($action === 'reselect' || $action === 'cancel_payment') {
        $payId = (int) ($_POST['payment_id'] ?? 0);

        $stmt = $pdo->prepare(
            "SELECT py.payment_id, py.membership_id
             FROM payment py
             JOIN membership m ON m.membership_id = py.membership_id
             WHERE py.payment_id = ? AND m.user_id = ?
               AND py.verification_status = 'pending'
               AND m.membership_status = 'pending'"
        );
        $stmt->execute([$payId, $userId]);
        $row = $stmt->fetch();

        if (!$row) {
            $errors[] = 'Pending payment not found (staff may have already processed it).';
        } else {
            try {
                $pdo->beginTransaction();
                // Reject the pending payment first
                $pdo->prepare("UPDATE payment SET verification_status = 'rejected' WHERE payment_id = ? AND verification_status = 'pending'")
                    ->execute([$row['payment_id']]);

                if ($action === 'cancel_payment') {
                    $pdo->prepare("UPDATE membership SET membership_status = 'cancelled' WHERE membership_id = ? AND user_id = ? AND membership_status = 'pending'")
                        ->execute([$row['membership_id'], $userId]);
                    $pdo->commit();
                    set_flash('success', 'Pending payment and plan application cancelled.');
                    redirect('member/payment.php');
                }

                $pdo->commit();
                set_flash('success', 'Pending payment cancelled. Choose your new payment option below.');
                redirect('member/payment.php?membership_id=' . (int) $row['membership_id']);
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $errors[] = 'Could not update payment. Please try again.';
            }
        }
    } elseif ($action === 'cancel_plan') {
        $mid = (int) ($_POST['membership_id'] ?? 0);

        $stmt = $pdo->prepare(
            "SELECT m.membership_id FROM membership m
             WHERE m.membership_id = ? AND m.user_id = ? AND m.membership_status = 'pending'
               AND NOT EXISTS (
                   SELECT 1 FROM payment py
                   WHERE py.membership_id = m.membership_id AND py.verification_status = 'verified'
               )"
        );
        $stmt->execute([$mid, $userId]);

        if (!$stmt->fetch()) {
            $errors[] = 'This pending plan cannot be cancelled.';
        } else {
            try {
                $pdo->beginTransaction();
                $pdo->prepare("UPDATE payment SET verification_status = 'rejected' WHERE membership_id = ? AND verification_status = 'pending'")
                    ->execute([$mid]);
                $pdo->prepare("UPDATE membership SET membership_status = 'cancelled' WHERE membership_id = ? AND user_id = ? AND membership_status = 'pending'")
                    ->execute([$mid, $userId]);
                $pdo->commit();
                set_flash('success', 'Pending plan application #' . $mid . ' cancelled.');
                redirect('member/payment.php');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $errors[] = 'Could not cancel plan. Please try again.';
            }
        }
    } else {
        // Submit new payment
        $selectedMid = (int) ($_POST['membership_id'] ?? 0);
        $selectedMethod = trim($_POST['payment_method'] ?? '');
        $payDate = trim($_POST['payment_date'] ?? '');
        $uploadExt = '';

        if ($selectedMid <= 0) $errors[] = 'Please select a pending membership.';
        if (!in_array($selectedMethod, $methods, true)) $errors[] = 'Please select a valid payment method.';
        if (!is_valid_date($payDate) || $payDate > date('Y-m-d')) $errors[] = 'Please enter a valid payment date (not in the future).';

        // Validate optional receipt upload
        if (isset($_FILES['evidence']) && $_FILES['evidence']['error'] !== UPLOAD_ERR_NO_FILE) {
            if ($_FILES['evidence']['error'] !== UPLOAD_ERR_OK) {
                $errors[] = 'File upload failed (max 5 MB).';
            } elseif ($_FILES['evidence']['size'] > 5 * 1024 * 1024) {
                $errors[] = 'Receipt must be 5 MB or smaller.';
            } else {
                $mime = (new finfo(FILEINFO_MIME_TYPE))->file($_FILES['evidence']['tmp_name']);
                $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf'];
                if (!isset($types[$mime])) {
                    $errors[] = 'Receipt must be JPG, PNG, WEBP, or PDF.';
                } else {
                    $uploadExt = $types[$mime];
                }
            }
        }

        if (empty($errors)) {
            try {
                $pdo->beginTransaction();

                // Load real plan price from DB and ensure no duplicate pending payment
                $stmt = $pdo->prepare(
                    "SELECT m.membership_id, p.price
                     FROM membership m
                     JOIN plans p ON p.plan_id = m.plan_id
                     WHERE m.membership_id = ? AND m.user_id = ? AND m.membership_status = 'pending'
                       AND NOT EXISTS (
                           SELECT 1 FROM payment py
                           WHERE py.membership_id = m.membership_id AND py.verification_status = 'pending'
                       )
                     FOR UPDATE"
                );
                $stmt->execute([$selectedMid, $userId]);
                $mem = $stmt->fetch();

                if (!$mem) {
                    $pdo->rollBack();
                    $errors[] = 'Membership not payable or already has a pending payment. Use Reselect below to change it.';
                } else {
                    $pdo->prepare(
                        "INSERT INTO payment (amount, payment_date, payment_method, verification_status, membership_id)
                         VALUES (?, ?, ?, 'pending', ?)"
                    )->execute([(float) $mem['price'], $payDate, $selectedMethod, $selectedMid]);

                    $newId = (int) $pdo->lastInsertId();

                    if ($uploadExt !== '') {
                        $dir = __DIR__ . '/../uploads/evidence';
                        if (!is_dir($dir)) mkdir($dir, 0755, true);
                        if (!move_uploaded_file($_FILES['evidence']['tmp_name'], "$dir/payment_$newId.$uploadExt")) {
                            throw new RuntimeException('Upload move failed.');
                        }
                    }

                    $pdo->commit();
                    set_flash('success', "Payment #$newId submitted ($selectedMethod — " . format_rm($mem['price']) . ').');
                    redirect('member/payment.php');
                }
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $errors[] = 'Could not save payment. Please try again.';
            }
        }
    }
}

// Pending memberships ready to pay (no pending payment yet)
$payStmt = $pdo->prepare(
    "SELECT m.membership_id, p.plan_name, p.price
     FROM membership m
     JOIN plans p ON p.plan_id = m.plan_id
     WHERE m.user_id = ? AND m.membership_status = 'pending'
       AND NOT EXISTS (
           SELECT 1 FROM payment py
           WHERE py.membership_id = m.membership_id AND py.verification_status = 'pending'
       )
     ORDER BY m.membership_id DESC"
);
$payStmt->execute([$userId]);
$payable = $payStmt->fetchAll();

$activeMem = $payable[0] ?? null;
foreach ($payable as $row) {
    if ((int) $row['membership_id'] === $selectedMid) {
        $activeMem = $row;
        break;
    }
}

// All payments by this member (single table with Reselect / Cancel for pending rows)
$histStmt = $pdo->prepare(
    "SELECT py.payment_id, py.amount, py.payment_date, py.payment_method, py.verification_status,
            py.membership_id, p.plan_name, m.membership_status
     FROM payment py
     JOIN membership m ON m.membership_id = py.membership_id
     JOIN plans p ON p.plan_id = m.plan_id
     WHERE m.user_id = ?
     ORDER BY py.payment_id DESC"
);
$histStmt->execute([$userId]);
$history = $histStmt->fetchAll();

$qrExists = is_file(__DIR__ . '/../' . $qrFile);
$qrUrl = url($qrFile);

$pageTitle = 'Submit Payment';
$pageSubtitle = 'Pay by Bank Transfer, DuitNow QR, or Cash — or manage pending payments below.';
$activeNav = 'payment';
require_once __DIR__ . '/../includes/header.php';
?>

<?php foreach ($errors as $err): ?>
  <div class="flash flash-error"><?= e($err) ?></div>
<?php endforeach; ?>

<section class="panel">
  <div class="panel-header">
    <div>
      <h2>Make a Payment</h2>
      <p>Amount follows your selected membership plan.</p>
    </div>
    <a class="btn btn-outline btn-sm" href="<?= e(url('member/plans.php')) ?>">View Plans</a>
  </div>

  <?php if (!$activeMem): ?>
    <p class="text-muted" style="margin:0;">
      No pending membership ready to pay. Apply for a plan, or click <strong>Reselect</strong> on a pending row below.
    </p>
  <?php else: ?>
    <?php
      $initId = (int) $activeMem['membership_id'];
      $initAmt = format_rm($activeMem['price']);
      $initRef = 'AF-MEM-' . $initId;
    ?>
    <form class="form-stack" method="post" action="<?= e(url('member/payment.php')) ?>" enctype="multipart/form-data">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="submit">

      <div class="form-grid">
        <div class="field">
          <label for="membership_id">Pending Membership</label>
          <select id="membership_id" name="membership_id" required>
            <?php foreach ($payable as $pm): ?>
              <?php $pmId = (int) $pm['membership_id']; ?>
              <option value="<?= $pmId ?>" data-amount="<?= e(format_rm($pm['price'])) ?>" data-ref="AF-MEM-<?= $pmId ?>" <?= $pmId === $initId ? 'selected' : '' ?>>
                #<?= $pmId ?> — <?= e($pm['plan_name']) ?> (<?= e(format_rm($pm['price'])) ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="field">
          <label for="payment_method">Payment Method</label>
          <select id="payment_method" name="payment_method" required>
            <?php foreach ($methods as $m): ?>
              <option value="<?= e($m) ?>" <?= $selectedMethod === $m ? 'selected' : '' ?>><?= e($m) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <!-- Bank Transfer Info -->
      <div id="boxBank" style="padding:14px 16px;background:#F5F7FA;border:1px solid #D9E0E8;border-radius:10px;<?= $selectedMethod !== 'Bank Transfer' ? 'display:none;' : '' ?>">
        <p style="margin:0 0 6px;"><strong>Bank:</strong> <?= e($bankName) ?> &nbsp;|&nbsp; <strong>Account Name:</strong> <?= e($accountName) ?></p>
        <p style="margin:0 0 6px;font-size:1.15rem;"><strong>Account No:</strong> <?= e($accountNo) ?></p>
        <p style="margin:0;color:#4E5D73;">Transfer <strong class="js-amt"><?= e($initAmt) ?></strong> with reference <strong class="js-ref"><?= e($initRef) ?></strong>, then upload your receipt below.</p>
      </div>

      <!-- DuitNow QR Info -->
      <div id="boxQr" style="padding:14px 16px;background:#F5F7FA;border:1px solid #D9E0E8;border-radius:10px;<?= $selectedMethod !== 'DuitNow QR' ? 'display:none;' : '' ?>">
        <div style="display:flex;flex-wrap:wrap;gap:18px;align-items:center;">
          <?php if ($qrExists): ?>
            <img src="<?= e($qrUrl) ?>" alt="DuitNow QR" style="width:190px;max-width:100%;height:auto;background:#fff;padding:6px;border:1px solid #D9E0E8;border-radius:10px;">
          <?php else: ?>
            <p class="text-muted" style="margin:0;">Save your QR image at <code>PROJECTPHP/<?= e($qrFile) ?></code></p>
          <?php endif; ?>
          <div>
            <p style="margin:0 0 6px;"><strong>Scan DuitNow QR</strong> (<?= e($accountName) ?> — <?= e($bankName) ?>)</p>
            <p style="margin:0 0 6px;">Amount: <strong class="js-amt"><?= e($initAmt) ?></strong></p>
            <p style="margin:0 0 8px;">Reference: <strong class="js-ref"><?= e($initRef) ?></strong></p>
            <?php if ($qrExists): ?>
              <a class="btn btn-outline btn-sm" href="<?= e($qrUrl) ?>" download>Download QR</a>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <!-- Cash Info -->
      <div id="boxCash" style="padding:14px 16px;background:#F5F7FA;border:1px solid #D9E0E8;border-radius:10px;<?= $selectedMethod !== 'Cash' ? 'display:none;' : '' ?>">
        <p style="margin:0;">Pay <strong class="js-amt"><?= e($initAmt) ?></strong> at the front desk and quote <strong class="js-ref"><?= e($initRef) ?></strong>. Submit this form so staff can verify it.</p>
      </div>

      <div class="form-grid">
        <div class="field">
          <label for="payment_date">Payment Date</label>
          <input type="date" id="payment_date" name="payment_date" value="<?= e($payDate) ?>" max="<?= e(date('Y-m-d')) ?>" required>
        </div>

        <div class="field">
          <label for="evidence">Receipt Proof (Optional — JPG, PNG, WEBP, PDF, max 5 MB)</label>
          <input type="file" id="evidence" name="evidence" accept=".jpg,.jpeg,.png,.webp,.pdf">
        </div>
      </div>

      <div style="display:flex;flex-wrap:wrap;gap:10px;">
        <button type="submit" class="btn btn-primary">Submit Payment</button>
        <button type="submit" form="cancelPlanForm" class="btn btn-outline" style="color:#B42318;border-color:#E7B5B8;">Cancel Plan</button>
      </div>
    </form>

    <form id="cancelPlanForm" method="post" action="<?= e(url('member/payment.php')) ?>" onsubmit="return confirm('Cancel this pending plan application?');" hidden>
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="cancel_plan">
      <input type="hidden" name="membership_id" id="cancelPlanId" value="<?= $initId ?>">
    </form>
  <?php endif; ?>
</section>

<section class="panel">
  <div class="panel-header">
    <div>
      <h2>My Payment History</h2>
      <p><?= count($history) ?> record<?= count($history) === 1 ? '' : 's' ?> kept for tracking.</p>
    </div>
  </div>

  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>ID</th><th>Plan</th><th>Amount</th><th>Method</th><th>Date</th><th>Receipt</th><th>Status</th><th>Action</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($history)): ?>
          <tr><td colspan="8" class="empty-cell">No payments yet.</td></tr>
        <?php else: ?>
          <?php foreach ($history as $p): ?>
            <?php
              $pid = (int) $p['payment_id'];
              $canEdit = ($p['verification_status'] === 'pending' && $p['membership_status'] === 'pending');
            ?>
            <tr>
              <td>#<?= $pid ?></td>
              <td><?= e($p['plan_name']) ?> (Mem #<?= (int) $p['membership_id'] ?>)</td>
              <td><strong><?= e(format_rm($p['amount'])) ?></strong></td>
              <td><?= e($p['payment_method']) ?></td>
              <td><?= e(format_date($p['payment_date'])) ?></td>
              <td>
                <?php if (find_payment_evidence($pid) !== null): ?>
                  <a class="btn btn-outline btn-sm" href="<?= e(url('includes/evidence.php?payment_id=' . $pid)) ?>" target="_blank" rel="noopener">View</a>
                <?php else: ?>
                  <span class="text-muted">None</span>
                <?php endif; ?>
              </td>
              <td><span class="badge <?= e(badge_class($p['verification_status'])) ?>"><?= e($p['verification_status']) ?></span></td>
              <td>
                <?php if ($canEdit): ?>
                  <div style="display:flex;gap:6px;flex-wrap:wrap;">
                    <form method="post" action="<?= e(url('member/payment.php')) ?>" style="margin:0;" onsubmit="return confirm('Cancel this payment and reselect your option?');">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="reselect">
                      <input type="hidden" name="payment_id" value="<?= $pid ?>">
                      <button type="submit" class="btn btn-outline btn-sm">Reselect</button>
                    </form>
                    <form method="post" action="<?= e(url('member/payment.php')) ?>" style="margin:0;" onsubmit="return confirm('Cancel this pending payment and plan?');">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="cancel_payment">
                      <input type="hidden" name="payment_id" value="<?= $pid ?>">
                      <button type="submit" class="btn btn-outline btn-sm" style="color:#B42318;border-color:#E7B5B8;">Cancel</button>
                    </form>
                  </div>
                <?php else: ?>
                  <span class="text-muted">&mdash;</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<script>
const memSel = document.getElementById('membership_id');
const paySel = document.getElementById('payment_method');

function updatePaymentUI() {
  if (paySel) {
    document.getElementById('boxBank').style.display = paySel.value === 'Bank Transfer' ? 'block' : 'none';
    document.getElementById('boxQr').style.display   = paySel.value === 'DuitNow QR' ? 'block' : 'none';
    document.getElementById('boxCash').style.display = paySel.value === 'Cash' ? 'block' : 'none';
  }
  if (memSel && memSel.options.length) {
    const opt = memSel.options[memSel.selectedIndex];
    document.querySelectorAll('.js-amt').forEach(el => el.textContent = opt.dataset.amount);
    document.querySelectorAll('.js-ref').forEach(el => el.textContent = opt.dataset.ref);
    const cancelId = document.getElementById('cancelPlanId');
    if (cancelId) cancelId.value = opt.value;
  }
}

memSel?.addEventListener('change', updatePaymentUI);
paySel?.addEventListener('change', updatePaymentUI);
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
