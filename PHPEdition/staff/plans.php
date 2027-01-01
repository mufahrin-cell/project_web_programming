<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';

require_role('staff');

$errors = [];
$editingPlan = null;

// Load plan for edit mode
if (isset($_GET['edit_id']) && ctype_digit((string) $_GET['edit_id'])) {
    $editStmt = $pdo->prepare(
        'SELECT plan_id, plan_name, duration_months, price, status
         FROM plans
         WHERE plan_id = :plan_id
         LIMIT 1'
    );
    $editStmt->execute(['plan_id' => (int) $_GET['edit_id']]);
    $editingPlan = $editStmt->fetch() ?: null;
}

$planName = $editingPlan['plan_name'] ?? '';
$durationMonths = isset($editingPlan['duration_months']) ? (string) $editingPlan['duration_months'] : '';
$price = isset($editingPlan['price']) ? (string) $editingPlan['price'] : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Invalid form token. Please refresh and try again.');
        redirect('staff/plans.php');
    }

    $action = $_POST['action'] ?? 'save';

    if ($action === 'toggle_status') {
        $planId = (int) ($_POST['plan_id'] ?? 0);
        if ($planId <= 0) {
            set_flash('error', 'Invalid plan selected.');
            redirect('staff/plans.php');
        }

        $curStmt = $pdo->prepare('SELECT plan_name, status FROM plans WHERE plan_id = :pid LIMIT 1');
        $curStmt->execute(['pid' => $planId]);
        $target = $curStmt->fetch();

        if (!$target) {
            set_flash('error', 'Plan not found.');
        } else {
            $newStatus = $target['status'] === 'active' ? 'inactive' : 'active';
            $updStmt = $pdo->prepare('UPDATE plans SET status = :status WHERE plan_id = :pid');
            $updStmt->execute([
                'status' => $newStatus,
                'pid' => $planId,
            ]);
            set_flash('success', 'Plan "' . $target['plan_name'] . '" is now ' . $newStatus . '.');
        }
        redirect('staff/plans.php');
    }

    if ($action === 'delete') {
        $planId = (int) ($_POST['plan_id'] ?? 0);
        if ($planId <= 0) {
            set_flash('error', 'Invalid plan selected.');
            redirect('staff/plans.php');
        }

        try {
            $pdo->beginTransaction();

            $curStmt = $pdo->prepare('SELECT plan_name FROM plans WHERE plan_id = :pid LIMIT 1 FOR UPDATE');
            $curStmt->execute(['pid' => $planId]);
            $target = $curStmt->fetch();

            if (!$target) {
                $pdo->rollBack();
                set_flash('error', 'Plan not found.');
            } else {
                $memChk = $pdo->prepare('SELECT COUNT(*) FROM membership WHERE plan_id = :pid');
                $memChk->execute(['pid' => $planId]);
                $memCount = (int) $memChk->fetchColumn();

                $reqChk = $pdo->prepare('SELECT COUNT(*) FROM request WHERE requested_plan_id = :pid');
                $reqChk->execute(['pid' => $planId]);
                $reqCount = (int) $reqChk->fetchColumn();

                if ($memCount > 0 || $reqCount > 0) {
                    $pdo->rollBack();
                    set_flash('error', 'Cannot delete "' . $target['plan_name'] . '" because it is linked to existing membership or request records. Deactivate it instead.');
                } else {
                    $delStmt = $pdo->prepare('DELETE FROM plans WHERE plan_id = :pid');
                    $delStmt->execute(['pid' => $planId]);
                    $pdo->commit();
                    set_flash('success', 'Plan "' . $target['plan_name'] . '" deleted.');
                }
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('error', 'Could not delete this plan because it is still referenced by other records. Deactivate it instead.');
        }

        redirect('staff/plans.php');
    }

    // Create or update plan
    $planId = (int) ($_POST['plan_id'] ?? 0);
    $planName = trim($_POST['plan_name'] ?? '');
    $durationMonths = trim($_POST['duration_months'] ?? '');
    $price = trim($_POST['price'] ?? '');

    if ($planName === '' || strlen($planName) > 100) {
        $errors[] = 'Plan name is required (maximum 100 characters).';
    }
    if (!ctype_digit($durationMonths) || (int) $durationMonths < 1 || (int) $durationMonths > 120) {
        $errors[] = 'Duration must be a whole number of months between 1 and 120.';
    }
    if (!is_numeric($price) || (float) $price < 0 || (float) $price > 999999.99) {
        $errors[] = 'Price must be a valid amount of 0.00 or higher.';
    }

    // Check unique plan_name
    if (empty($errors)) {
        if ($planId > 0) {
            $dupStmt = $pdo->prepare(
                'SELECT plan_id FROM plans WHERE plan_name = :plan_name AND plan_id <> :plan_id LIMIT 1'
            );
            $dupStmt->execute([
                'plan_name' => $planName,
                'plan_id' => $planId,
            ]);
        } else {
            $dupStmt = $pdo->prepare('SELECT plan_id FROM plans WHERE plan_name = :plan_name LIMIT 1');
            $dupStmt->execute(['plan_name' => $planName]);
        }
        if ($dupStmt->fetch()) {
            $errors[] = 'A plan with that name already exists.';
        }
    }

    if (empty($errors)) {
        $priceVal = round((float) $price, 2);
        $durationVal = (int) $durationMonths;

        if ($planId > 0) {
            $updStmt = $pdo->prepare(
                'UPDATE plans
                 SET plan_name = :plan_name, duration_months = :duration_months, price = :price
                 WHERE plan_id = :plan_id'
            );
            $updStmt->execute([
                'plan_name' => $planName,
                'duration_months' => $durationVal,
                'price' => $priceVal,
                'plan_id' => $planId,
            ]);
            set_flash('success', 'Plan "' . $planName . '" updated.');
        } else {
            $insStmt = $pdo->prepare(
                "INSERT INTO plans (plan_name, duration_months, price, status)
                 VALUES (:plan_name, :duration_months, :price, 'active')"
            );
            $insStmt->execute([
                'plan_name' => $planName,
                'duration_months' => $durationVal,
                'price' => $priceVal,
            ]);
            set_flash('success', 'New plan "' . $planName . '" added.');
        }
        redirect('staff/plans.php');
    }

    // Keep edit mode context if validation failed during update
    if ($planId > 0) {
        $editingPlan = ['plan_id' => $planId];
    }
}

$plans = $pdo->query(
    'SELECT p.plan_id, p.plan_name, p.duration_months, p.price, p.status,
            (SELECT COUNT(*) FROM membership m WHERE m.plan_id = p.plan_id) AS membership_count,
            (SELECT COUNT(*) FROM request r WHERE r.requested_plan_id = p.plan_id) AS request_count
     FROM plans p
     ORDER BY p.status ASC, p.price ASC, p.plan_id ASC'
)->fetchAll();

$pageTitle = 'Manage Membership Plans';
$pageSubtitle = 'Add, edit, deactivate, or delete unused plans. Used plans stay protected so history remains linked.';
$activeNav = 'plans';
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
      <h2><?= $editingPlan ? 'Edit Plan #' . (int) $editingPlan['plan_id'] : 'Add New Plan' ?></h2>
      <p>Changing a plan price affects future charges only; stored payment and membership rows stay intact.</p>
    </div>
    <?php if ($editingPlan): ?>
      <a class="btn btn-outline btn-sm" href="<?= e(url('staff/plans.php')) ?>">Cancel Edit</a>
    <?php endif; ?>
  </div>

  <form class="form-stack" method="post" action="<?= e(url('staff/plans.php')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save" />
    <input type="hidden" name="plan_id" value="<?= (int) ($editingPlan['plan_id'] ?? 0) ?>" />

    <div class="form-grid">
      <div class="field">
        <label for="plan_name">Plan Name</label>
        <input type="text" id="plan_name" name="plan_name" maxlength="100" placeholder="e.g. Student Monthly" value="<?= e($planName) ?>" required />
      </div>

      <div class="field">
        <label for="duration_months">Duration (months)</label>
        <input type="number" id="duration_months" name="duration_months" min="1" max="120" placeholder="3" value="<?= e($durationMonths) ?>" required />
      </div>
    </div>

    <div class="form-grid">
      <div class="field">
        <label for="price">Price (RM)</label>
        <input type="number" id="price" name="price" step="0.01" min="0" max="999999.99" placeholder="159.00" value="<?= e($price) ?>" required />
      </div>
      <div class="field" style="justify-content: flex-end;">
        <button type="submit" class="btn btn-primary"><?= $editingPlan ? 'Save Plan Changes' : 'Add Membership Plan' ?></button>
      </div>
    </div>
  </form>
</section>

<section class="panel">
  <div class="panel-header">
    <div>
      <h2>All Membership Plans</h2>
      <p><?= count($plans) ?> plan<?= count($plans) === 1 ? '' : 's' ?> configured. Deactivating hides a plan from new applications; only unused plans can be deleted.</p>
    </div>
  </div>

  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>ID</th>
          <th>Plan Name</th>
          <th>Duration</th>
          <th>Price</th>
          <th>Linked Records</th>
          <th>Status</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($plans)): ?>
          <tr><td colspan="7" class="empty-cell">No plans created yet.</td></tr>
        <?php else: ?>
          <?php foreach ($plans as $plan): ?>
            <?php
              $memCount = (int) $plan['membership_count'];
              $reqCount = (int) $plan['request_count'];
              $isUsed = ($memCount > 0 || $reqCount > 0);
            ?>
            <tr>
              <td>#<?= (int) $plan['plan_id'] ?></td>
              <td><strong><?= e($plan['plan_name']) ?></strong></td>
              <td><?= (int) $plan['duration_months'] ?> month<?= (int) $plan['duration_months'] > 1 ? 's' : '' ?></td>
              <td><?= e(format_rm($plan['price'])) ?></td>
              <td>
                <?= $memCount ?> membership<?= $memCount === 1 ? '' : 's' ?>
                <?php if ($reqCount > 0): ?>
                  <br /><small class="text-muted"><?= $reqCount ?> request<?= $reqCount === 1 ? '' : 's' ?></small>
                <?php endif; ?>
              </td>
              <td><span class="badge <?= e(badge_class($plan['status'])) ?>"><?= e($plan['status']) ?></span></td>
              <td>
                <div class="actions-row">
                  <a class="btn btn-outline btn-sm" href="<?= e(url('staff/plans.php?edit_id=' . (int) $plan['plan_id'])) ?>">Edit</a>

                  <form
                    class="inline-form"
                    method="post"
                    action="<?= e(url('staff/plans.php')) ?>"
                    data-confirm="<?= $plan['status'] === 'active' ? 'Deactivate this plan? It will be hidden from new applications.' : 'Reactivate this plan for new applications?' ?>"
                  >
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="toggle_status" />
                    <input type="hidden" name="plan_id" value="<?= (int) $plan['plan_id'] ?>" />
                    <button type="submit" class="btn btn-sm <?= $plan['status'] === 'active' ? 'btn-danger' : 'btn-primary' ?>">
                      <?= $plan['status'] === 'active' ? 'Deactivate' : 'Activate' ?>
                    </button>
                  </form>

                  <?php if (!$isUsed): ?>
                    <form
                      class="inline-form"
                      method="post"
                      action="<?= e(url('staff/plans.php')) ?>"
                      data-confirm="Permanently delete this unused plan? This cannot be undone."
                    >
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="delete" />
                      <input type="hidden" name="plan_id" value="<?= (int) $plan['plan_id'] ?>" />
                      <button type="submit" class="btn btn-outline btn-sm" style="color:#B42318;border-color:#E7B5B8;background:#FFFFFF;">Delete</button>
                    </form>
                  <?php else: ?>
                    <span class="text-muted" style="font-size:0.8rem;" title="Deactivate instead to preserve history">In use</span>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
                    
