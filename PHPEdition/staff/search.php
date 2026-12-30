<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';

require_role('staff');

$allowedTabs = ['members', 'memberships', 'payments', 'fitness'];
$tab = in_array($_GET['tab'] ?? '', $allowedTabs, true) ? $_GET['tab'] : 'members';

$q = trim($_GET['q'] ?? '');
$status = trim($_GET['status'] ?? '');
$planId = isset($_GET['plan_id']) && ctype_digit((string) $_GET['plan_id']) ? (int) $_GET['plan_id'] : 0;
$memberId = isset($_GET['member_id']) && ctype_digit((string) $_GET['member_id']) ? (int) $_GET['member_id'] : 0;

$rawFrom = trim($_GET['from'] ?? '');
$rawTo = trim($_GET['to'] ?? '');
$from = is_valid_date($rawFrom) ? $rawFrom : '';
$to = is_valid_date($rawTo) ? $rawTo : '';
if ($from !== '' && $to !== '' && $from > $to) {
    $tmp = $from;
    $from = $to;
    $to = $tmp;
}

// Reference lists for filter dropdowns
$allPlans = $pdo->query('SELECT plan_id, plan_name FROM plans ORDER BY plan_name ASC')->fetchAll();
$allMembers = $pdo->query("SELECT user_id, full_name, email FROM users WHERE role = 'member' ORDER BY full_name ASC")->fetchAll();

$rows = [];
$fitnessWorkouts = [];
$fitnessWeights = [];
$fitnessTotal = 0;
$fitnessCompleted = 0;
$fitnessRate = 0.0;

if ($tab === 'members') {
    $where = ["u.role = 'member'"];
    $params = [];

    if ($q !== '') {
        $like = '%' . $q . '%';
        $where[] = '(u.full_name LIKE ? OR u.email LIKE ? OR COALESCE(u.phone, \'\') LIKE ?)';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }

    $sql = 'SELECT u.user_id, u.full_name, u.email, u.phone,
                   (SELECT p.plan_name FROM membership m JOIN plans p ON p.plan_id = m.plan_id
                    WHERE m.user_id = u.user_id
                    ORDER BY (m.membership_status = \'active\') DESC, m.membership_id DESC LIMIT 1) AS latest_plan,
                   (SELECT m.membership_status FROM membership m
                    WHERE m.user_id = u.user_id
                    ORDER BY (m.membership_status = \'active\') DESC, m.membership_id DESC LIMIT 1) AS latest_status,
                   (SELECT m.expiry_date FROM membership m
                    WHERE m.user_id = u.user_id
                    ORDER BY (m.membership_status = \'active\') DESC, m.membership_id DESC LIMIT 1) AS latest_expiry,
                   (SELECT COUNT(*) FROM workout w WHERE w.user_id = u.user_id) AS workout_count,
                   (SELECT COUNT(*) FROM record r WHERE r.user_id = u.user_id) AS record_count
            FROM users u
            WHERE ' . implode(' AND ', $where) . '
            ORDER BY u.full_name ASC
            LIMIT 200';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
} elseif ($tab === 'memberships') {
    $where = ['1 = 1'];
    $params = [];

    if ($q !== '') {
        $like = '%' . $q . '%';
        $where[] = '(u.full_name LIKE ? OR u.email LIKE ? OR p.plan_name LIKE ?)';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }
    if (in_array($status, ['pending', 'active', 'expired', 'cancelled', 'rejected'], true)) {
        $where[] = 'm.membership_status = ?';
        $params[] = $status;
    }
    if ($planId > 0) {
        $where[] = 'm.plan_id = ?';
        $params[] = $planId;
    }
    if ($from !== '') {
        $where[] = 'm.expiry_date >= ?';
        $params[] = $from;
    }
    if ($to !== '') {
        $where[] = 'm.expiry_date <= ?';
        $params[] = $to;
    }

    $sql = 'SELECT m.membership_id, m.start_date, m.expiry_date, m.membership_status,
                   u.full_name, u.email, p.plan_name, p.price
            FROM membership m
            JOIN users u ON u.user_id = m.user_id
            JOIN plans p ON p.plan_id = m.plan_id
            WHERE ' . implode(' AND ', $where) . '
            ORDER BY m.membership_id DESC
            LIMIT 200';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
} elseif ($tab === 'payments') {
    $where = ['1 = 1'];
    $params = [];

    if ($q !== '') {
        $like = '%' . $q . '%';
        $where[] = '(u.full_name LIKE ? OR u.email LIKE ? OR py.payment_method LIKE ? OR p.plan_name LIKE ?)';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }
    if (in_array($status, ['pending', 'verified', 'rejected'], true)) {
        $where[] = 'py.verification_status = ?';
        $params[] = $status;
    }
    if ($from !== '') {
        $where[] = 'py.payment_date >= ?';
        $params[] = $from;
    }
    if ($to !== '') {
        $where[] = 'py.payment_date <= ?';
        $params[] = $to;
    }

    $sql = 'SELECT py.payment_id, py.amount, py.payment_date, py.payment_method, py.verification_status,
                   py.membership_id, u.full_name, u.email, p.plan_name
            FROM payment py
            JOIN membership m ON m.membership_id = py.membership_id
            JOIN users u ON u.user_id = m.user_id
            JOIN plans p ON p.plan_id = m.plan_id
            WHERE ' . implode(' AND ', $where) . '
            ORDER BY py.payment_date DESC, py.payment_id DESC
            LIMIT 200';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
} elseif ($tab === 'fitness') {
    $woWhere = ['1 = 1'];
    $woParams = [];
    $wtWhere = ['1 = 1'];
    $wtParams = [];

    if ($memberId > 0) {
        $woWhere[] = 'w.user_id = ?';
        $woParams[] = $memberId;
        $wtWhere[] = 'r.user_id = ?';
        $wtParams[] = $memberId;
    }
    if ($q !== '') {
        $like = '%' . $q . '%';
        $woWhere[] = '(u.full_name LIKE ? OR w.workout_type LIKE ?)';
        $woParams[] = $like;
        $woParams[] = $like;

        $wtWhere[] = '(u.full_name LIKE ? OR COALESCE(r.notes, \'\') LIKE ?)';
        $wtParams[] = $like;
        $wtParams[] = $like;
    }
    if ($from !== '') {
        $woWhere[] = 'w.workout_date >= ?';
        $woParams[] = $from;
        $wtWhere[] = 'r.record_date >= ?';
        $wtParams[] = $from;
    }
    if ($to !== '') {
        $woWhere[] = 'w.workout_date <= ?';
        $woParams[] = $to;
        $wtWhere[] = 'r.record_date <= ?';
        $wtParams[] = $to;
    }

    $woSql = 'SELECT w.workout_id, w.workout_date, w.workout_type, w.duration, w.description, w.completion_status,
                     u.full_name
              FROM workout w
              JOIN users u ON u.user_id = w.user_id
              WHERE ' . implode(' AND ', $woWhere) . '
              ORDER BY w.workout_date DESC, w.workout_id DESC
              LIMIT 200';
    $woStmt = $pdo->prepare($woSql);
    $woStmt->execute($woParams);
    $fitnessWorkouts = $woStmt->fetchAll();

    $wtSql = 'SELECT r.record_id, r.record_date, r.body_weight, r.notes, u.full_name
              FROM record r
              JOIN users u ON u.user_id = r.user_id
              WHERE ' . implode(' AND ', $wtWhere) . '
              ORDER BY r.record_date DESC, r.record_id DESC
              LIMIT 200';
    $wtStmt = $pdo->prepare($wtSql);
    $wtStmt->execute($wtParams);
    $fitnessWeights = $wtStmt->fetchAll();

    $fitnessTotal = count($fitnessWorkouts);
    foreach ($fitnessWorkouts as $fw) {
        if ($fw['completion_status'] === 'completed') {
            $fitnessCompleted++;
        }
    }
    $fitnessRate = calculate_completion_rate($fitnessCompleted, $fitnessTotal);
}

$pageTitle = 'Search & Records';
$pageSubtitle = 'Search members, memberships, payments, and read-only member fitness logs (FR-17).';
$activeNav = 'search';
require_once __DIR__ . '/../includes/header.php';
?>

<section class="panel">
  <div class="actions-row" style="margin-bottom: 16px;">
    <?php foreach (['members' => 'Members', 'memberships' => 'Memberships', 'payments' => 'Payments', 'fitness' => 'Fitness Records (Read-Only)'] as $key => $label): ?>
      <a class="btn btn-sm <?= $tab === $key ? 'btn-primary' : 'btn-outline' ?>" href="<?= e(url('staff/search.php?tab=' . $key)) ?>">
        <?= e($label) ?>
      </a>
    <?php endforeach; ?>
  </div>

  <form method="get" action="<?= e(url('staff/search.php')) ?>" data-date-range>
    <input type="hidden" name="tab" value="<?= e($tab) ?>" />
    <div class="filter-bar">
      <div class="field">
        <label for="q">Keyword</label>
        <input type="text" id="q" name="q" placeholder="Name, email, plan, method..." value="<?= e($q) ?>" />
      </div>

      <?php if ($tab === 'memberships'): ?>
        <div class="field">
          <label for="status">Membership Status</label>
          <select id="status" name="status">
            <option value="">All statuses</option>
            <?php foreach (['pending', 'active', 'expired', 'cancelled', 'rejected'] as $st): ?>
              <option value="<?= e($st) ?>" <?= $status === $st ? 'selected' : '' ?>><?= e(ucfirst($st)) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="field">
          <label for="plan_id">Plan</label>
          <select id="plan_id" name="plan_id">
            <option value="0">All plans</option>
            <?php foreach ($allPlans as $pl): ?>
              <option value="<?= (int) $pl['plan_id'] ?>" <?= $planId === (int) $pl['plan_id'] ? 'selected' : '' ?>><?= e($pl['plan_name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php elseif ($tab === 'payments'): ?>
        <div class="field">
          <label for="status">Verification Status</label>
          <select id="status" name="status">
            <option value="">All statuses</option>
            <?php foreach (['pending', 'verified', 'rejected'] as $st): ?>
              <option value="<?= e($st) ?>" <?= $status === $st ? 'selected' : '' ?>><?= e(ucfirst($st)) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php elseif ($tab === 'fitness'): ?>
        <div class="field">
          <label for="member_id">Member</label>
          <select id="member_id" name="member_id">
            <option value="0">All members</option>
            <?php foreach ($allMembers as $mb): ?>
              <option value="<?= (int) $mb['user_id'] ?>" <?= $memberId === (int) $mb['user_id'] ? 'selected' : '' ?>>
                <?= e($mb['full_name']) ?> (<?= e($mb['email']) ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php endif; ?>

      <?php if ($tab !== 'members'): ?>
        <div class="field">
          <label for="from"><?= $tab === 'memberships' ? 'Expiry From' : 'From Date' ?></label>
          <input type="date" id="from" name="from" value="<?= e($from) ?>" />
        </div>
        <div class="field">
          <label for="to"><?= $tab === 'memberships' ? 'Expiry To' : 'To Date' ?></label>
          <input type="date" id="to" name="to" value="<?= e($to) ?>" />
        </div>
      <?php endif; ?>

      <div class="field" style="justify-content: flex-end;">
        <div class="actions-row">
          <button type="submit" class="btn btn-primary">Filter</button>
          <a class="btn btn-outline" href="<?= e(url('staff/search.php?tab=' . $tab)) ?>">Reset</a>
        </div>
      </div>
    </div>
  </form>
</section>

<?php if ($tab === 'members'): ?>
  <section class="panel">
    <div class="panel-header">
      <div><h2>Members (<?= count($rows) ?>)</h2></div>
    </div>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>ID</th>
            <th>Full Name</th>
            <th>Email / Phone</th>
            <th>Latest Plan</th>
            <th>Status</th>
            <th>Expiry</th>
            <th>Fitness Logs</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($rows)): ?>
            <tr><td colspan="7" class="empty-cell">No members matched your search.</td></tr>
          <?php else: ?>
            <?php foreach ($rows as $r): ?>
              <tr>
                <td>#<?= (int) $r['user_id'] ?></td>
                <td><strong><?= e($r['full_name']) ?></strong></td>
                <td>
                  <?= e($r['email']) ?><br />
                  <span class="text-muted"><?= e($r['phone'] ?? '-') ?></span>
                </td>
                <td><?= e($r['latest_plan'] ?? '-') ?></td>
                <td>
                  <?php if (!empty($r['latest_status'])): ?>
                    <span class="badge <?= e(badge_class($r['latest_status'])) ?>"><?= e($r['latest_status']) ?></span>
                  <?php else: ?>
                    <span class="text-muted">None</span>
                  <?php endif; ?>
                </td>
                <td><?= e(format_date($r['latest_expiry'])) ?></td>
                <td>
                  <a class="btn btn-outline btn-sm" href="<?= e(url('staff/search.php?tab=fitness&member_id=' . (int) $r['user_id'])) ?>">
                    <?= (int) $r['workout_count'] ?> WO / <?= (int) $r['record_count'] ?> WT
                  </a>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>

<?php elseif ($tab === 'memberships'): ?>
  <section class="panel">
    <div class="panel-header">
      <div><h2>Memberships (<?= count($rows) ?>)</h2></div>
    </div>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>ID</th>
            <th>Member</th>
            <th>Plan</th>
            <th>Price</th>
            <th>Start Date</th>
            <th>Expiry Date</th>
            <th>Status</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($rows)): ?>
            <tr><td colspan="7" class="empty-cell">No memberships matched your filters.</td></tr>
          <?php else: ?>
            <?php foreach ($rows as $r): ?>
              <tr>
                <td>#<?= (int) $r['membership_id'] ?></td>
                <td><strong><?= e($r['full_name']) ?></strong><br /><span class="text-muted"><?= e($r['email']) ?></span></td>
                <td><?= e($r['plan_name']) ?></td>
                <td><?= e(format_rm($r['price'])) ?></td>
                <td><?= e(format_date($r['start_date'])) ?></td>
                <td><?= e(format_date($r['expiry_date'])) ?></td>
                <td><span class="badge <?= e(badge_class($r['membership_status'])) ?>"><?= e($r['membership_status']) ?></span></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>

<?php elseif ($tab === 'payments'): ?>
  <section class="panel">
    <div class="panel-header">
      <div><h2>Payments (<?= count($rows) ?>)</h2></div>
    </div>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Payment ID</th>
            <th>Member</th>
            <th>Plan</th>
            <th>Amount</th>
            <th>Payment Date</th>
            <th>Method</th>
            <th>Evidence</th>
            <th>Status</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($rows)): ?>
            <tr><td colspan="8" class="empty-cell">No payments matched your filters.</td></tr>
          <?php else: ?>
            <?php foreach ($rows as $r): ?>
              <tr>
                <td>#<?= (int) $r['payment_id'] ?></td>
                <td><strong><?= e($r['full_name']) ?></strong><br /><span class="text-muted"><?= e($r['email']) ?></span></td>
                <td><?= e($r['plan_name']) ?> (#<?= (int) $r['membership_id'] ?>)</td>
                <td><strong><?= e(format_rm($r['amount'])) ?></strong></td>
                <td><?= e(format_date($r['payment_date'])) ?></td>
                <td><?= e($r['payment_method']) ?></td>
                <td>
                  <?php if (find_payment_evidence((int) $r['payment_id']) !== null): ?>
                    <a class="btn btn-outline btn-sm" href="<?= e(url('includes/evidence.php?payment_id=' . (int) $r['payment_id'])) ?>" target="_blank" rel="noopener">View</a>
                  <?php else: ?>
                    <span class="text-muted">None</span>
                  <?php endif; ?>
                </td>
                <td><span class="badge <?= e(badge_class($r['verification_status'])) ?>"><?= e($r['verification_status']) ?></span></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>

<?php elseif ($tab === 'fitness'): ?>
  <section class="stats-grid">
    <article class="stat-card">
      <p>Workout Sessions Shown</p>
      <h3><?= $fitnessTotal ?></h3>
      <small>Read-only view (BR-08)</small>
    </article>
    <article class="stat-card">
      <p>Completed Sessions</p>
      <h3><?= $fitnessCompleted ?></h3>
      <small>Filtered results</small>
    </article>
    <article class="stat-card">
      <p>Completion Rate (BR-09)</p>
      <h3><?= e(number_format($fitnessRate, 1)) ?>%</h3>
      <small><?= $fitnessCompleted ?> / <?= $fitnessTotal ?> sessions</small>
    </article>
    <article class="stat-card">
      <p>Weight Records Shown</p>
      <h3><?= count($fitnessWeights) ?></h3>
      <small>Read-only history</small>
    </article>
  </section>

  <div class="grid-2">
    <section class="panel">
      <div class="panel-header">
        <div><h2>Workouts (Read-Only)</h2></div>
      </div>
      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>Date</th>
              <th>Member</th>
              <th>Type</th>
              <th>Duration</th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($fitnessWorkouts)): ?>
              <tr><td colspan="5" class="empty-cell">No workouts matched your filters.</td></tr>
            <?php else: ?>
              <?php foreach ($fitnessWorkouts as $fw): ?>
                <tr>
                  <td><?= e(format_date($fw['workout_date'])) ?></td>
                  <td><?= e($fw['full_name']) ?></td>
                  <td><?= e($fw['workout_type']) ?></td>
                  <td><?= (int) $fw['duration'] ?> min</td>
                  <td><span class="badge <?= e(badge_class($fw['completion_status'])) ?>"><?= e($fw['completion_status']) ?></span></td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </section>

    <section class="panel">
      <div class="panel-header">
        <div><h2>Body-Weight Records (Read-Only)</h2></div>
      </div>
      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>Date</th>
              <th>Member</th>
              <th>Weight</th>
              <th>Notes</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($fitnessWeights)): ?>
              <tr><td colspan="4" class="empty-cell">No weight records matched your filters.</td></tr>
            <?php else: ?>
              <?php foreach ($fitnessWeights as $wt): ?>
                <tr>
                  <td><?= e(format_date($wt['record_date'])) ?></td>
                  <td><?= e($wt['full_name']) ?></td>
                  <td><strong><?= e(number_format((float) $wt['body_weight'], 2)) ?> kg</strong></td>
                  <td><?= e($wt['notes'] ?? '-') ?></td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </section>
  </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
