<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';

require_role('member');
$userId = (int) $_SESSION['user_id'];

$errors = [];
$recordDate = date('Y-m-d');
$bodyWeight = '';
$notes = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $recordDate = trim($_POST['record_date'] ?? '');
    $bodyWeight = trim($_POST['body_weight'] ?? '');
    $notes = trim($_POST['notes'] ?? '');

    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid form token. Please refresh and try again.';
    }
    if (!is_valid_date($recordDate)) {
        $errors[] = 'Please enter a valid measurement date.';
    }
    if (!is_numeric($bodyWeight) || (float) $bodyWeight <= 0 || (float) $bodyWeight > 500) {
        $errors[] = 'Body weight must be a number greater than 0 and up to 500 kg.';
    }

    if (empty($errors)) {
        $weightVal = round((float) $bodyWeight, 2);
        $insertStmt = $pdo->prepare(
            'INSERT INTO record (record_date, body_weight, notes, user_id)
             VALUES (:record_date, :body_weight, :notes, :user_id)'
        );
        $insertStmt->execute([
            'record_date' => $recordDate,
            'body_weight' => $weightVal,
            'notes' => $notes !== '' ? $notes : null,
            'user_id' => $userId,
        ]);

        set_flash('success', 'Body weight measurement (' . number_format($weightVal, 2) . ' kg) recorded.');
        redirect('member/weight.php');
    }
}

$listStmt = $pdo->prepare(
    'SELECT record_id, record_date, body_weight, notes
     FROM record
     WHERE user_id = :uid
     ORDER BY record_date DESC, record_id DESC'
);
$listStmt->execute(['uid' => $userId]);
$records = $listStmt->fetchAll();

$pageTitle = 'Body Weight Records';
$pageSubtitle = 'Record measurements privately. Every entry is kept as history (BR-10).';
$activeNav = 'weight';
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
      <h2>Add Body Weight Measurement</h2>
      <p>Each new check-in adds a new row to preserve your history.</p>
    </div>
  </div>

  <form class="form-stack" method="post" action="<?= e(url('member/weight.php')) ?>">
    <?= csrf_field() ?>

    <div class="form-grid">
      <div class="field">
        <label for="record_date">Measurement Date</label>
        <input type="date" id="record_date" name="record_date" value="<?= e($recordDate) ?>" required />
      </div>

      <div class="field">
        <label for="body_weight">Body Weight (kg)</label>
        <input type="number" id="body_weight" name="body_weight" step="0.01" min="0.01" max="500" placeholder="72.50" value="<?= e($bodyWeight) ?>" required />
      </div>
    </div>

    <div class="field">
      <label for="notes">Notes (optional)</label>
      <textarea id="notes" name="notes" placeholder="e.g. Morning weigh-in before breakfast"><?= e($notes) ?></textarea>
    </div>

    <div class="actions-row">
      <button type="submit" class="btn btn-primary">Save Measurement</button>
      <a class="btn btn-outline" href="<?= e(url('member/progress.php')) ?>">View Weight Chart</a>
    </div>
  </form>
</section>

<section class="panel">
  <div class="panel-header">
    <div>
      <h2>Measurement History</h2>
      <p><?= count($records) ?> record<?= count($records) === 1 ? '' : 's' ?> stored (no delete — FR-20).</p>
    </div>
  </div>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Date</th>
          <th>Weight (kg)</th>
          <th>Change vs Previous</th>
          <th>Notes</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($records)): ?>
          <tr><td colspan="4" class="empty-cell">No body-weight measurements recorded yet.</td></tr>
        <?php else: ?>
          <?php foreach ($records as $i => $row): ?>
            <?php
              $diffText = '-';
              if (isset($records[$i + 1])) {
                  $diff = (float) $row['body_weight'] - (float) $records[$i + 1]['body_weight'];
                  $sign = $diff > 0 ? '+' : '';
                  $diffText = $sign . number_format($diff, 2) . ' kg';
              }
            ?>
            <tr>
              <td><?= e(format_date($row['record_date'])) ?></td>
              <td><strong><?= e(number_format((float) $row['body_weight'], 2)) ?> kg</strong></td>
              <td><?= e($diffText) ?></td>
              <td><?= e($row['notes'] ?? '-') ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
