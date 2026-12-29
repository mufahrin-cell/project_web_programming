<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';

require_role('staff');
$user = current_user($pdo);

// Member count
$totalMembers = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'member'")->fetchColumn();

// Membership status counts
$memCounts = [
    'pending' => 0,
    'active' => 0,
    'expired' => 0,
    'cancelled' => 0,
    'rejected' => 0,
];
$memCountRows =$pdo->query(
    'SELECT membership_status, COUNT(*) AS cnt FROM membership GROUP BY membership_status'
)->fetchAll();
foreach ($memCountRows as$row) {
    if (isset($memCounts[$row['membership_status']])) {$memCounts[$row['membership_status']] = (int)$row['cnt'];
    }
}

// Pending queues & verified revenue
$pendingPayments = (int)$pdo->query("SELECT COUNT(*) FROM payment WHERE verification_status = 'pending'")->fetchColumn();
$pendingRequests = (int)$pdo->query("SELECT COUNT(*) FROM request WHERE request_status = 'pending'")->fetchColumn();
$verifiedRevenue = (float)$pdo->query("SELECT COALESCE(SUM(amount), 0) FROM payment WHERE verification_status = 'verified'")->fetchColumn();

$expiringSoonCount = (int)$pdo->query(
    "SELECT COUNT(*) FROM membership
     WHERE membership_status = 'active'
       AND expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)"
)->fetchColumn();

// Latest 5 pending payments
$latestPayments =$pdo->query(
    "SELECT py.payment_id, py.amount, py.payment_date, py.payment_method,
            u.full_name, p.plan_name
     FROM payment py
     JOIN membership m ON m.membership_id = py.membership_id
     JOIN users u ON u.user_id = m.user_id
     JOIN plans p ON p.plan_id = m.plan_id
     WHERE py.verification_status = 'pending'
     ORDER BY py.payment_date ASC, py.payment_id ASC
     LIMIT 5"
)->fetchAll();

// Latest 5 pending requests
$latestRequests =$pdo->query(
    "SELECT r.request_id, r.request_type, r.request_date, u.full_name, p.plan_name
     FROM request r
     JOIN users u ON u.user_id = r.user_id
     LEFT JOIN plans p ON p.plan_id = r.requested_plan_id
     WHERE r.request_status = 'pending'
     ORDER BY r.request_date ASC, r.request_id ASC
     LIMIT 5"
)->fetchAll();

// Active memberships expiring within 7 days
$expiringList =$pdo->query(
    "SELECT m.membership_id, m.expiry_date, u.full_name, u.email, p.plan_name
     FROM membership m
     JOIN users u ON u.user_id = m.user_id
     JOIN plans p ON p.plan_id = m.plan_id
     WHERE m.membership_status = 'active'
       AND m.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)
     ORDER BY m.expiry_date ASC
     LIMIT 5"
)->fetchAll();

$pageTitle = 'Staff Dashboard';$pageSubtitle = 'Operational overview for ' . $user['full_name'] . ' — memberships, payments, and requests.';$activeNav = 'dashboard';
require_once __DIR__ . '/../includes/header.php';
?>

<section class="stats-grid">
  <article class="stat-card">
    <p>Registered Members</p>
    <h3><?= $totalMembers ?></h3>
    <small><?= $memCounts['pending'] ?> pending application<?=$memCounts['pending'] === 1 ? '' : 's' ?></small>
  </article>

  <article class="stat-card">
    <p>Active Memberships</p>
    <h3><?= $memCounts['active'] ?></h3>
    <small><?= $expiringSoonCount ?> expiring within 7 days</small>
  </article>

  <article class="stat-card">
    <p>Expired / Cancelled</p>
    <h3><?= $memCounts['expired'] ?> / <?=$memCounts['cancelled'] ?></h3>
    <small><?= $memCounts['rejected'] ?> rejected</small>
  </article>

  <article class="stat-card">
    <p>Pending Payments</p>
    <h3><?= $pendingPayments ?></h3>
    <small>Verified total: <?= e(format_rm($verifiedRevenue)) ?></small>
  </article>
</section>

<div class="grid-2">
  <section class="panel">
    <div class="panel-header">
      <div>
        <h2>Pending Payments Queue</h2>
        <p><?= $pendingPayments ?> awaiting staff verification (BR-04, BR-11).</p>
      </div>
      <a class="btn btn-primary btn-sm" href="<?= e(url('staff/payments.php')) ?>">Review All</a>
    </div>

    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>ID</th>
            <th>Member</th>
            <th>Plan</th>
            <th>Amount</th>
            <th>Date</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($latestPayments)): ?>
            <tr><td colspan="5" class="empty-cell">No pending payments right now.</td></tr>
          <?php else: ?>
            <?php foreach ($latestPayments as$pay): ?>
              <tr>
                <td>#<?= (int) $pay['payment_id'] ?></td>
                <td><?= e($pay['full_name']) ?></td>
                <td><?= e($pay['plan_name']) ?></td>
                <td><strong><?= e(format_rm($pay['amount'])) ?></strong></td>
                <td><?= e(format_date($pay['payment_date'])) ?></td>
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
        <h2>Pending Requests Queue</h2>
        <p><?= $pendingRequests ?> renewal / cancellation request<?= $pendingRequests === 1 ? '' : 's' ?>.</p>
      </div>
      <a class="btn btn-primary btn-sm" href="<?= e(url('staff/requests.php')) ?>">Review All</a>
    </div>

    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>ID</th>
            <th>Member</th>
            <th>Type</th>
            <th>Plan</th>
            <th>Date</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($latestRequests)): ?>
            <tr><td colspan="5" class="empty-cell">No pending requests right now.</td></tr>
          <?php else: ?>
            <?php foreach ($latestRequests as$req): ?>
              <tr>
                <td>#<?= (int) $req['request_id'] ?></td>
                <td><?= e($req['full_name']) ?></td>
                <td><?= e(ucfirst($req['request_type'])) ?></td>
                <td><?= e($req['plan_name'] ?? '-') ?></td>
                <td><?= e(format_date($req['request_date'])) ?></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>
</div>

<section class="panel">
  <div class="panel-header">
    <div>
      <h2>Memberships Expiring Within 7 Days</h2>
      <p>Follow up or update status once past expiry date.</p>
    </div>
    <div class="actions-row">
      <a class="btn btn-outline btn-sm" href="<?= e(url('staff/search.php?tab=memberships&status=active')) ?>">Search Memberships</a>
      <a class="btn btn-secondary btn-sm" href="<?= e(url('staff/report_pdf.php')) ?>">Generate PDF Report</a>
    </div>
  </div>

  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Membership ID</th>
          <th>Member</th>
          <th>Email</th>
          <th>Plan</th>
          <th>Expiry Date</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($expiringList)): ?>
          <tr><td colspan="5" class="empty-cell">No active memberships are expiring in the next 7 days.</td></tr>
        <?php else: ?>
          <?php foreach ($expiringList as$exp): ?>
            <tr>
              <td>#<?= (int) $exp['membership_id'] ?></td>
              <td><?= e($exp['full_name']) ?></td>
              <td><?= e($exp['email']) ?></td>
              <td><?= e($exp['plan_name']) ?></td>
              <td><strong><?= e(format_date($exp['expiry_date'])) ?></strong></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
