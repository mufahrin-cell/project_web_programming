<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';

require_role('member');
$user = current_user($pdo);
$userId = (int)$user['user_id'];

// Active membership first, otherwise most recent record
$memStmt =$pdo->prepare(
    "SELECT m.membership_id, m.start_date, m.expiry_date, m.membership_status,
            p.plan_name, p.duration_months, p.price
     FROM membership m
     JOIN plans p ON p.plan_id = m.plan_id
     WHERE m.user_id = :uid
     ORDER BY (m.membership_status = 'active') DESC, m.membership_id DESC
     LIMIT 1"
);
$memStmt->execute(['uid' =>$userId]);
$membership =$memStmt->fetch() ?: null;

// Latest payment
$payStmt =$pdo->prepare(
    'SELECT py.payment_id, py.amount, py.payment_date, py.payment_method, py.verification_status,
            p.plan_name
     FROM payment py
     JOIN membership m ON m.membership_id = py.membership_id
     JOIN plans p ON p.plan_id = m.plan_id
     WHERE m.user_id = :uid
     ORDER BY py.payment_id DESC
     LIMIT 1'
);
$payStmt->execute(['uid' =>$userId]);
$latestPayment =$payStmt->fetch() ?: null;

// Pending requests count
$reqStmt =$pdo->prepare(
    "SELECT COUNT(*) FROM request WHERE user_id = :uid AND request_status = 'pending'"
);
$reqStmt->execute(['uid' =>$userId]);
$pendingRequests = (int)$reqStmt->fetchColumn();

// Latest body weight
$wtStmt =$pdo->prepare(
    'SELECT body_weight, record_date
     FROM record
     WHERE user_id = :uid
     ORDER BY record_date DESC, record_id DESC
     LIMIT 1'
);
$wtStmt->execute(['uid' =>$userId]);
$latestWeight =$wtStmt->fetch() ?: null;

// Current-month workout completion stats (BR-09)
$monthStart = date('Y-m-01');$monthEnd = date('Y-m-t');
$woStatStmt =$pdo->prepare(
    "SELECT COUNT(*) AS total_sessions,
            COALESCE(SUM(completion_status = 'completed'), 0) AS completed_sessions,
            COALESCE(SUM(completion_status = 'planned'), 0) AS planned_sessions,
            COALESCE(SUM(completion_status = 'missed'), 0) AS missed_sessions
     FROM workout
     WHERE user_id = :uid
       AND workout_date BETWEEN :start_date AND :end_date"
);
$woStatStmt->execute([
    'uid' => $userId,
    'start_date' => $monthStart,
    'end_date' => $monthEnd,
]);
$woStats = $woStatStmt->fetch();$totalSessions = (int) $woStats['total_sessions'];$completedSessions = (int) $woStats['completed_sessions'];$completionRate = calculate_completion_rate($completedSessions,$totalSessions);

// Recent 5 workouts
$recentWoStmt =$pdo->prepare(
    'SELECT workout_id, workout_date, workout_type, duration, completion_status
     FROM workout
     WHERE user_id = :uid
     ORDER BY workout_date DESC, workout_id DESC
     LIMIT 5'
);
$recentWoStmt->execute(['uid' =>$userId]);
$recentWorkouts =$recentWoStmt->fetchAll();

$daysLeftText = 'No active expiry';
if ($membership && $membership['membership_status'] === 'active' && !empty($membership['expiry_date'])) {
    $todayTs = strtotime(date('Y-m-d'));$expiryTs = strtotime($membership['expiry_date']);$daysLeft = (int) floor(($expiryTs -$todayTs) / 86400);
    $daysLeftText =$daysLeft >= 0
        ? $daysLeft . ' day' . ($daysLeft === 1 ? '' : 's') . ' left'
        : 'Past expiry date';
}

$pageTitle = 'Member Dashboard';$pageSubtitle = 'Welcome back, ' . $user['full_name'] . ' — overview of your membership and fitness.';$activeNav = 'dashboard';
require_once __DIR__ . '/../includes/header.php';
?>

<section class="stats-grid">
  <article class="stat-card">
    <p>Current Membership</p>
    <h3><?= $membership ? e($membership['plan_name']) : 'None' ?></h3>
    <small>
      <?php if ($membership): ?>
        <span class="badge <?= e(badge_class($membership['membership_status'])) ?>"><?= e($membership['membership_status']) ?></span>
      <?php else: ?>
        <a href="<?= e(url('member/plans.php')) ?>">Browse plans</a>
      <?php endif; ?>
    </small>
  </article>

  <article class="stat-card">
    <p>Expiry Date</p>
    <h3><?= $membership ? e(format_date($membership['expiry_date'])) : '-' ?></h3>
    <small><?= e($daysLeftText) ?></small>
  </article>

  <article class="stat-card">
    <p>Latest Payment</p>
    <h3><?= $latestPayment ? e(format_rm($latestPayment['amount'])) : '-' ?></h3>
    <small>
      <?php if ($latestPayment): ?>
        <span class="badge <?= e(badge_class($latestPayment['verification_status'])) ?>"><?= e($latestPayment['verification_status']) ?></span>
        <?= e(format_date($latestPayment['payment_date'])) ?>
      <?php else: ?>
        No payments submitted yet
      <?php endif; ?>
    </small>
  </article>

  <article class="stat-card">
    <p>Latest Body Weight</p>
    <h3><?= $latestWeight ? e(number_format((float) $latestWeight['body_weight'], 2) . ' kg') : '-' ?></h3>
    <small><?= $latestWeight ? 'Recorded ' . e(format_date($latestWeight['record_date'])) : 'No weight recorded yet' ?></small>
  </article>
</section>

<div class="grid-2">
  <section class="panel">
    <div class="panel-header">
      <div>
        <h2>Monthly Workout Completion</h2>
        <p><?= e(date('F Y')) ?> (completed / all sessions recorded)</p>
      </div>
      <a class="btn btn-outline btn-sm" href="<?= e(url('member/progress.php')) ?>">Full Progress</a>
    </div>

    <h3><?= e(number_format($completionRate, 1)) ?>%</h3>
    <p class="text-muted">
      <?= $completedSessions ?> / <?= $totalSessions ?> sessions completed
      (Planned: <?= (int) $woStats['planned_sessions'] ?>, Missed: <?= (int)$woStats['missed_sessions'] ?>)
    </p>
    <div class="progress-track">
      <div class="progress-fill" style="width: <?= min(100, max(0, $completionRate)) ?>%;"></div>
    </div>

    <div class="actions-row" style="margin-top: 14px;">
      <a class="btn btn-primary btn-sm" href="<?= e(url('member/workout.php')) ?>">Log Workout</a>
      <a class="btn btn-outline btn-sm" href="<?= e(url('member/weight.php')) ?>">Record Weight</a>
    </div>
  </section>

  <section class="panel">
    <div class="panel-header">
      <div>
        <h2>Membership Actions</h2>
        <p>Quick links for your subscription and requests.</p>
      </div>
      <?php if ($pendingRequests > 0): ?>
        <span class="badge badge-warning"><?= $pendingRequests ?> pending request<?= $pendingRequests > 1 ? 's' : '' ?></span>
      <?php endif; ?>
    </div>

    <div class="actions-row" style="margin-bottom: 14px;">
      <a class="btn btn-primary btn-sm" href="<?= e(url('member/plans.php')) ?>">View Plans</a>
      <a class="btn btn-secondary btn-sm" href="<?= e(url('member/apply.php')) ?>">Apply Plan</a>
      <a class="btn btn-outline btn-sm" href="<?= e(url('member/payment.php')) ?>">Submit Payment</a>
      <a class="btn btn-outline btn-sm" href="<?= e(url('member/requests.php')) ?>">Renewal / Cancel</a>
    </div>

    <?php if ($membership &&$membership['membership_status'] === 'pending'): ?>
      <div class="flash flash-error" style="margin-bottom: 0;">
        Your application (#<?= (int) $membership['membership_id'] ?>) is pending staff verification.
        Submit payment details on the <a href="<?= e(url('member/payment.php')) ?>">Payments page</a> if you haven't yet.
      </div>
    <?php elseif ($membership &&$membership['membership_status'] === 'active'): ?>
      <p class="text-muted">
        Active since <strong><?= e(format_date($membership['start_date'])) ?></strong> until
        <strong><?= e(format_date($membership['expiry_date'])) ?></strong>
        (<?= (int) $membership['duration_months'] ?> month<?= (int)$membership['duration_months'] > 1 ? 's' : '' ?> plan).
      </p>
    <?php else: ?>
      <p class="text-muted">Apply for an active plan to start your membership and submit payment for staff review.</p>
    <?php endif; ?>
  </section>
</div>

<section class="panel">
  <div class="panel-header">
    <div>
      <h2>Recent Workouts</h2>
      <p>Your latest 5 recorded sessions.</p>
    </div>
    <a class="btn btn-outline btn-sm" href="<?= e(url('member/workout.php')) ?>">View All Workouts</a>
  </div>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Date</th>
          <th>Type</th>
          <th>Duration</th>
          <th>Status</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($recentWorkouts)): ?>
          <tr>
            <td colspan="4" class="empty-cell">No workouts logged yet. <a href="<?= e(url('member/workout.php')) ?>">Record your first session</a>.</td>
          </tr>
        <?php else: ?>
          <?php foreach ($recentWorkouts as$wo): ?>
            <tr>
              <td><?= e(format_date($wo['workout_date'])) ?></td>
              <td><?= e($wo['workout_type']) ?></td>
              <td><?= (int) $wo['duration'] ?> min</td>
              <td><span class="badge <?= e(badge_class($wo['completion_status'])) ?>"><?= e($wo['completion_status']) ?></span></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
