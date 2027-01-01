<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';

require_role('member');
$userId = (int) $_SESSION['user_id'];

$workoutTypes = ['Strength', 'Cardio', 'HIIT', 'Cycling', 'Swimming', 'Flexibility', 'Walking', 'Other'];
$allowedStatuses = ['planned', 'completed', 'missed'];

$errors = [];
$workoutDate = date('Y-m-d');
$workoutType = 'Strength';
$duration = '45';
$description = '';
$completionStatus = 'planned';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Invalid form token. Please refresh and try again.');
        redirect('member/workout.php');
    }

    $action = $_POST['action'] ?? 'create';

    if ($action === 'update_status') {
        $workoutId = (int) ($_POST['workout_id'] ?? 0);
        $newStatus = $_POST['completion_status'] ?? '';

        if ($workoutId <= 0 || !in_array($newStatus, $allowedStatuses, true)) {
            set_flash('error', 'Invalid workout status update.');
        } else {
            $updStmt = $pdo->prepare(
                'UPDATE workout
                 SET completion_status = :status
                 WHERE workout_id = :workout_id AND user_id = :user_id'
            );
            $updStmt->execute([
                'status' => $newStatus,
                'workout_id' => $workoutId,
                'user_id' => $userId,
            ]);
            set_flash('success', 'Workout #' . $workoutId . ' status updated to ' . $newStatus . '.');
        }
        redirect('member/workout.php');
    }

    // Create new workout session
    $workoutDate = trim($_POST['workout_date'] ?? '');
    $workoutType = trim($_POST['workout_type'] ?? '');
    $duration = trim($_POST['duration'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $completionStatus = trim($_POST['completion_status'] ?? 'planned');

    if (!is_valid_date($workoutDate)) {
        $errors[] = 'Please enter a valid workout date.';
    }
    if (!in_array($workoutType, $workoutTypes, true)) {
        $errors[] = 'Please select a valid workout type.';
    }
    if (!ctype_digit($duration) || (int) $duration <= 0 || (int) $duration > 1440) {
        $errors[] = 'Duration must be a whole number of minutes between 1 and 1440.';
    }
    if (!in_array($completionStatus, $allowedStatuses, true)) {
        $errors[] = 'Invalid completion status selected.';
    }

    if (empty($errors)) {
        $insertStmt = $pdo->prepare(
            'INSERT INTO workout (workout_date, workout_type, duration, description, completion_status, user_id)
             VALUES (:workout_date, :workout_type, :duration, :description, :completion_status, :user_id)'
        );
        $insertStmt->execute([
            'workout_date' => $workoutDate,
            'workout_type' => $workoutType,
            'duration' => (int) $duration,
            'description' => $description !== '' ? $description : null,
            'completion_status' => $completionStatus,
            'user_id' => $userId,
        ]);

        set_flash('success', 'Workout session recorded.');
        redirect('member/workout.php');
    }
}

$listStmt = $pdo->prepare(
    'SELECT workout_id, workout_date, workout_type, duration, description, completion_status
     FROM workout
     WHERE user_id = :uid
     ORDER BY workout_date DESC, workout_id DESC'
);
$listStmt->execute(['uid' => $userId]);
$workouts = $listStmt->fetchAll();

$counts = ['planned' => 0, 'completed' => 0, 'missed' => 0];
foreach ($workouts as $wo) {
    if (isset($counts[$wo['completion_status']])) {
        $counts[$wo['completion_status']]++;
    }
}
$totalCount = count($workouts);
$overallRate = calculate_completion_rate($counts['completed'], $totalCount);

$pageTitle = 'Workout Logs';
$pageSubtitle = 'Plan or log your workouts and update completion status. History is never deleted (FR-20).';
$activeNav = 'workout';
require_once __DIR__ . '/../includes/header.php';
?>

<?php if (!empty($errors)): ?>
  <div class="flash flash-error" role="alert">
    <?php foreach ($errors as $error): ?>
      <div><?= e($error) ?></div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<section class="stats-grid">
  <article class="stat-card">
    <p>Total Recorded</p>
    <h3><?= $totalCount ?></h3>
    <small>All sessions</small>
  </article>
  <article class="stat-card">
    <p>Completed</p>
    <h3><?= $counts['completed'] ?></h3>
    <small>Rate: <?= e(number_format($overallRate, 1)) ?>% (<?= $counts['completed'] ?> / <?= $totalCount ?>)</small>
  </article>
  <article class="stat-card">
    <p>Planned</p>
    <h3><?= $counts['planned'] ?></h3>
    <small>Upcoming or pending</small>
  </article>
  <article class="stat-card">
    <p>Missed</p>
    <h3><?= $counts['missed'] ?></h3>
    <small>Counted in denominator (BR-09)</small>
  </article>
</section>

<section class="panel">
  <div class="panel-header">
    <div>
      <h2>Log a Workout Session</h2>
      <p>Members record workouts only for themselves (BR-08).</p>
    </div>
  </div>

  <form class="form-stack" method="post" action="<?= e(url('member/workout.php')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="create" />

    <div class="form-grid">
      <div class="field">
        <label for="workout_date">Workout Date</label>
        <input type="date" id="workout_date" name="workout_date" value="<?= e($workoutDate) ?>" required />
      </div>

      <div class="field">
        <label for="workout_type">Workout Type</label>
        <select id="workout_type" name="workout_type" required>
          <?php foreach ($workoutTypes as $type): ?>
            <option value="<?= e($type) ?>" <?= $workoutType === $type ? 'selected' : '' ?>><?= e($type) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <div class="form-grid">
      <div class="field">
        <label for="duration">Duration (minutes)</label>
        <input type="number" id="duration" name="duration" min="1" max="1440" value="<?= e($duration) ?>" required />
      </div>

      <div class="field">
        <label for="completion_status">Status</label>
        <select id="completion_status" name="completion_status" required>
          <?php foreach ($allowedStatuses as $st): ?>
            <option value="<?= e($st) ?>" <?= $completionStatus === $st ? 'selected' : '' ?>><?= e(ucfirst($st)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <div class="field">
      <label for="description">Description / Exercises (optional)</label>
      <textarea id="description" name="description" placeholder="e.g. Upper body push — bench press, shoulder press, triceps"><?= e($description) ?></textarea>
    </div>

    <div class="actions-row">
      <button type="submit" class="btn btn-primary">Save Workout</button>
      <a class="btn btn-outline" href="<?= e(url('member/progress.php')) ?>">View Period Progress</a>
    </div>
  </form>
</section>

<section class="panel">
  <div class="panel-header">
    <div>
      <h2>Workout History</h2>
      <p>Update session status between planned, completed, and missed.</p>
    </div>
  </div>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Date</th>
          <th>Type</th>
          <th>Duration</th>
          <th>Description</th>
          <th>Status</th>
          <th>Update Status</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($workouts)): ?>
          <tr><td colspan="6" class="empty-cell">No workouts logged yet.</td></tr>
        <?php else: ?>
          <?php foreach ($workouts as $wo): ?>
            <tr>
              <td><?= e(format_date($wo['workout_date'])) ?></td>
              <td><strong><?= e($wo['workout_type']) ?></strong></td>
              <td><?= (int) $wo['duration'] ?> min</td>
              <td><?= e($wo['description'] ?? '-') ?></td>
              <td><span class="badge <?= e(badge_class($wo['completion_status'])) ?>"><?= e($wo['completion_status']) ?></span></td>
              <td>
                <form class="inline-form" method="post" action="<?= e(url('member/workout.php')) ?>">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="update_status" />
                  <input type="hidden" name="workout_id" value="<?= (int) $wo['workout_id'] ?>" />
                  <div class="actions-row">
                    <select name="completion_status" aria-label="Change status for workout <?= (int) $wo['workout_id'] ?>">
                      <?php foreach ($allowedStatuses as $st): ?>
                        <option value="<?= e($st) ?>" <?= $wo['completion_status'] === $st ? 'selected' : '' ?>><?= e(ucfirst($st)) ?></option>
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

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
