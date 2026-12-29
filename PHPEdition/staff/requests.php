<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';

require_role('staff');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Invalid form token. Please refresh and try again.');
        redirect('staff/requests.php');
    }

    $requestId = (int) ($_POST['request_id'] ?? 0);
    $decision = $_POST['decision'] ?? '';

    if ($requestId <= 0 || !in_array($decision, ['approve', 'reject'], true)) {
        set_flash('error', 'Invalid request action.');
        redirect('staff/requests.php');
    }

    $flashType = 'error';
    $flashMsg = 'Could not process request.';

    try {
        $pdo->beginTransaction();

        $reqStmt = $pdo->prepare(
            'SELECT r.request_id, r.request_type, r.request_status, r.user_id, r.requested_plan_id,
                    p.plan_name, p.status AS plan_status
             FROM request r
             LEFT JOIN plans p ON p.plan_id = r.requested_plan_id
             WHERE r.request_id = :rid
             LIMIT 1
             FOR UPDATE'
        );
        $reqStmt->execute(['rid' => $requestId]);
        $req = $reqStmt->fetch();

        if (!$req) {
            $pdo->rollBack();
            $flashMsg = 'Request not found.';
        } elseif ($req['request_status'] !== 'pending') {
            $pdo->rollBack();
            $flashMsg = 'Request #' . $requestId . ' has already been processed.';
        } elseif ($decision === 'reject') {
            $updStmt = $pdo->prepare("UPDATE request SET request_status = 'rejected' WHERE request_id = :rid");
            $updStmt->execute(['rid' => $requestId]);
            $pdo->commit();
            $flashType = 'success';
            $flashMsg = 'Request #' . $requestId . ' has been rejected.';
        } elseif ($req['request_type'] === 'renewal') {
            if (empty($req['requested_plan_id']) || $req['plan_status'] !== 'active') {
                $pdo->rollBack();
                $flashMsg = 'Cannot approve renewal because the requested plan is missing or inactive (BR-12). Reject this request so the member can choose an active plan.';
            } else {
                // Prevent duplicate pending membership rows
                $dupPendingStmt = $pdo->prepare(
                    "SELECT membership_id FROM membership
                     WHERE user_id = :uid AND membership_status = 'pending'
                     LIMIT 1 FOR UPDATE"
                );
                $dupPendingStmt->execute(['uid' => (int) $req['user_id']]);
                if ($dupPendingStmt->fetch()) {
                    $pdo->rollBack();
                    $flashMsg = 'This member already has a pending membership application awaiting payment/verification.';
                } else {
                    $insMemStmt = $pdo->prepare(
                        "INSERT INTO membership (start_date, expiry_date, membership_status, user_id, plan_id)
                         VALUES (NULL, NULL, 'pending', :uid, :pid)"
                    );
                    $insMemStmt->execute([
                        'uid' => (int) $req['user_id'],
                        'pid' => (int) $req['requested_plan_id'],
                    ]);
                    $newMemId = (int) $pdo->lastInsertId();

                    $updStmt = $pdo->prepare("UPDATE request SET request_status = 'approved' WHERE request_id = :rid");
                    $updStmt->execute(['rid' => $requestId]);

                    $pdo->commit();
                    $flashType = 'success';
                    $flashMsg = 'Renewal #' . $requestId . ' approved. Pending membership #' . $newMemId . ' (' . $req['plan_name'] . ') created for member payment.';
                }
            }
        } else {
            // Approve cancellation (BR-07)
            $cancelStmt = $pdo->prepare(
                "UPDATE membership
                 SET membership_status = 'cancelled'
                 WHERE user_id = :uid AND membership_status = 'active'"
            );
            $cancelStmt->execute(['uid' => (int) $req['user_id']]);
            $cancelledCount = $cancelStmt->rowCount();

            $updStmt = $pdo->prepare("UPDATE request SET request_status = 'approved' WHERE request_id = :rid");
            $updStmt->execute(['rid' => $requestId]);

            $pdo->commit();
            $flashType = 'success';
            $flashMsg = 'Cancellation request #' . $requestId . ' approved (' . $cancelledCount . ' active membership' . ($cancelledCount === 1 ? '' : 's') . ' set to cancelled).';
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('ActiveFit staff/requests.php error: ' . $e->getMessage());
        $flashMsg = 'A database error occurred while processing the request.';
    }

    set_flash($flashType, $flashMsg);
    redirect('staff/requests.php');
}

// Pending requests queue
$pendingList = $pdo->query(
    "SELECT r.request_id, r.request_type, r.request_date, r.reason, r.request_status,
            u.full_name, u.email, p.plan_name, p.price, p.status AS plan_status
     FROM request r
     JOIN users u ON u.user_id = r.user_id
     LEFT JOIN plans p ON p.plan_id = r.requested_plan_id
     WHERE r.request_status = 'pending'
     ORDER BY r.request_date ASC, r.request_id ASC"
)->fetchAll();

// Processed request history
$historyList = $pdo->query(
    "SELECT r.request_id, r.request_type, r.request_date, r.reason, r.request_status,
            u.full_name, u.email, p.plan_name
     FROM request r
     JOIN users u ON u.user_id = r.user_id
     LEFT JOIN plans p ON p.plan_id = r.requested_plan_id
     WHERE r.request_status <> 'pending'
     ORDER BY r.request_id DESC
     LIMIT 100"
)->fetchAll();

$pageTitle = 'Renewal & Cancellation Requests';
$pageSubtitle = 'Review member requests. History is never deleted (FR-20).';
$activeNav = 'requests';
require_once __DIR__ . '/../includes/header.php';
?>

<section class="panel">
  <div class="panel-header">
    <div>
      <h2>Pending Requests Queue</h2>
      <p><?= count($pendingList) ?> pending request<?= count($pendingList) === 1 ? '' : 's' ?> awaiting review.</p>
    </div>
  </div>

  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>ID</th>
          <th>Member</th>
          <th>Type</th>
          <th>Requested Plan</th>
          <th>Date</th>
          <th>Reason</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($pendingList)): ?>
          <tr><td colspan="7" class="empty-cell">No pending renewal or cancellation requests.</td></tr>
        <?php else: ?>
          <?php foreach ($pendingList as $req): ?>
            <tr>
              <td>#<?= (int) $req['request_id'] ?></td>
              <td>
                <strong><?= e($req['full_name']) ?></strong><br />
                <span class="text-muted"><?= e($req['email']) ?></span>
              </td>
              <td><span class="badge <?= $req['request_type'] === 'renewal' ? 'badge-success' : 'badge-danger' ?>"><?= e($req['request_type']) ?></span></td>
              <td>
                <?php if ($req['request_type'] === 'renewal'): ?>
                  <?= e($req['plan_name'] ?? 'Missing') ?>
                  <?php if ($req['price'] !== null): ?>
                    <br /><span class="text-muted"><?= e(format_rm($req['price'])) ?> (<?= e($req['plan_status']) ?>)</span>
                  <?php endif; ?>
                <?php else: ?>
                  <span class="text-muted">-</span>
                <?php endif; ?>
              </td>
              <td><?= e(format_date($req['request_date'])) ?></td>
              <td><?= e($req['reason'] ?? '-') ?></td>
              <td>
                <div class="actions-row">
                  <form
                    class="inline-form"
                    method="post"
                    action="<?= e(url('staff/requests.php')) ?>"
                    data-confirm="<?= $req['request_type'] === 'renewal' ? 'Approve renewal and create a pending membership for payment?' : 'Approve cancellation and mark this member\'s active membership as cancelled?' ?>"
                  >
                    <?= csrf_field() ?>
                    <input type="hidden" name="request_id" value="<?= (int) $req['request_id'] ?>" />
                    <input type="hidden" name="decision" value="approve" />
                    <button type="submit" class="btn btn-primary btn-sm">Approve</button>
                  </form>

                  <form
                    class="inline-form"
                    method="post"
                    action="<?= e(url('staff/requests.php')) ?>"
                    data-confirm="Reject request #<?= (int) $req['request_id'] ?>?"
                  >
                    <?= csrf_field() ?>
                    <input type="hidden" name="request_id" value="<?= (int) $req['request_id'] ?>" />
                    <input type="hidden" name="decision" value="reject" />
                    <button type="submit" class="btn btn-danger btn-sm">Reject</button>
                  </form>
                </div>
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
      <h2>Processed Request History</h2>
      <p>Latest 100 approved or rejected requests.</p>
    </div>
  </div>

  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>ID</th>
          <th>Member</th>
          <th>Type</th>
          <th>Requested Plan</th>
          <th>Date</th>
          <th>Reason</th>
          <th>Status</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($historyList)): ?>
          <tr><td colspan="7" class="empty-cell">No processed requests yet.</td></tr>
        <?php else: ?>
          <?php foreach ($historyList as $req): ?>
            <tr>
              <td>#<?= (int) $req['request_id'] ?></td>
              <td>
                <strong><?= e($req['full_name']) ?></strong><br />
                <span class="text-muted"><?= e($req['email']) ?></span>
              </td>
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

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
