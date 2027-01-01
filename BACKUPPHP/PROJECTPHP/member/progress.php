<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';

require_role('member');
$userId = (int) $_SESSION['user_id'];

$isAllTime = isset($_GET['range']) && $_GET['range'] === 'all';
$fromDate = '';
$toDate = '';

if (!$isAllTime) {
    $rawFrom = trim($_GET['from'] ?? date('Y-m-01'));
    $rawTo = trim($_GET['to'] ?? date('Y-m-d'));
    $fromDate = is_valid_date($rawFrom) ? $rawFrom : date('Y-m-01');
    $toDate = is_valid_date($rawTo) ? $rawTo : date('Y-m-d');
    if ($fromDate > $toDate) {
        $tmp = $fromDate;
        $fromDate = $toDate;
        $toDate = $tmp;
    }
}

// Fetch weight records for selected period
if ($isAllTime) {
    $wtStmt = $pdo->prepare(
        'SELECT record_id, record_date, body_weight, notes
         FROM record
         WHERE user_id = :uid
         ORDER BY record_date ASC, record_id ASC'
    );
    $wtStmt->execute(['uid' => $userId]);
} else {
    $wtStmt = $pdo->prepare(
        'SELECT record_id, record_date, body_weight, notes
         FROM record
         WHERE user_id = :uid AND record_date BETWEEN :from_date AND :to_date
         ORDER BY record_date ASC, record_id ASC'
    );
    $wtStmt->execute([
        'uid' => $userId,
        'from_date' => $fromDate,
        'to_date' => $toDate,
    ]);
}
$weightRows = $wtStmt->fetchAll();

// Fetch workouts for selected period
if ($isAllTime) {
    $woStmt = $pdo->prepare(
        'SELECT workout_id, workout_date, workout_type, duration, description, completion_status
         FROM workout
         WHERE user_id = :uid
         ORDER BY workout_date DESC, workout_id DESC'
    );
    $woStmt->execute(['uid' => $userId]);
} else {
    $woStmt = $pdo->prepare(
        'SELECT workout_id, workout_date, workout_type, duration, description, completion_status
         FROM workout
         WHERE user_id = :uid AND workout_date BETWEEN :from_date AND :to_date
         ORDER BY workout_date DESC, workout_id DESC'
    );
    $woStmt->execute([
        'uid' => $userId,
        'from_date' => $fromDate,
        'to_date' => $toDate,
    ]);
}
$workoutRows = $woStmt->fetchAll();

// Compute workout completion metrics (BR-09)
$totalWorkouts = count($workoutRows);
$completedCount = 0;
$plannedCount = 0;
$missedCount = 0;
$completedMinutes = 0;

foreach ($workoutRows as $wo) {
    if ($wo['completion_status'] === 'completed') {
        $completedCount++;
        $completedMinutes += (int) $wo['duration'];
    } elseif ($wo['completion_status'] === 'planned') {
        $plannedCount++;
    } else {
        $missedCount++;
    }
}
$completionRate = calculate_completion_rate($completedCount, $totalWorkouts);

// Compute weight summary & SVG chart geometry
$weightDeltaText = '-';
$chartPoints = [];
$linePath = '';
$areaPath = '';
$yLabels = [];

if (!empty($weightRows)) {
    $weights = array_map(function ($r) {
        return (float) $r['body_weight'];
    }, $weightRows);

    $firstW = $weights[0];
    $lastW = end($weights);
    if (count($weights) > 1) {
        $delta = $lastW - $firstW;
        $weightDeltaText = ($delta > 0 ? '+' : '') . number_format($delta, 2) . ' kg';
    } else {
        $weightDeltaText = '1 entry';
    }

    $minW = min($weights);
    $maxW = max($weights);
    $plotMin = floor(($minW - 0.5) * 2) / 2;
    $plotMax = ceil(($maxW + 0.5) * 2) / 2;
    if ($plotMax - $plotMin < 2.0) {
        $plotMax = $plotMin + 2.0;
    }
    $range = $plotMax - $plotMin;

    $yLabels = [
        ['y' => 24, 'text' => number_format($plotMax, 1)],
        ['y' => 96, 'text' => number_format($plotMin + $range / 2, 1)],
        ['y' => 176, 'text' => number_format($plotMin, 1)],
    ];

    $n = count($weightRows);
    $parts = [];
    foreach ($weightRows as $i => $row) {
        $x = $n === 1 ? 350.0 : 52.0 + ($i / ($n - 1)) * 620.0;
        $y = 176.0 - ((((float) $row['body_weight'] - $plotMin) / $range) * 152.0);
        $parts[] = ($i === 0 ? 'M' : 'L') . round($x, 1) . ' ' . round($y, 1);
        $chartPoints[] = [
            'x' => round($x, 1),
            'y' => round($y, 1),
            'tip' => format_date($row['record_date']) . ': ' . number_format((float) $row['body_weight'], 2) . ' kg',
        ];
    }

    if ($n === 1) {
        $y0 = $chartPoints[0]['y'];
        $linePath = "M52 {$y0} L672 {$y0}";
        $areaPath = "M52 {$y0} L672 {$y0} L672 176 L52 176 Z";
    } else {
        $linePath = implode(' ', $parts);
        $firstX = $chartPoints[0]['x'];
        $lastX = $chartPoints[$n - 1]['x'];
        $areaPath = $linePath . " L{$lastX} 176 L{$firstX} 176 Z";
    }
}

$periodLabel = $isAllTime
    ? 'All recorded dates'
    : format_date($fromDate) . ' to ' . format_date($toDate);

$pageTitle = 'Fitness Progress';
$pageSubtitle = 'Period summary of your workout completion rate and body-weight trend.';
$activeNav = 'progress';
require_once __DIR__ . '/../includes/header.php';
?>

<section class="panel">
  <div class="panel-header">
    <div>
      <h2>Select Period</h2>
      <p>Showing: <strong><?= e($periodLabel) ?></strong></p>
    </div>
    <div class="actions-row">
      <a class="btn btn-outline btn-sm" href="<?= e(url('member/progress.php?from=' . date('Y-m-01') . '&to=' . date('Y-m-d'))) ?>">This Month</a>
      <a class="btn btn-outline btn-sm" href="<?= e(url('member/progress.php?from=' . date('Y-m-d', strtotime('-29 days')) . '&to=' . date('Y-m-d'))) ?>">Last 30 Days</a>
      <a class="btn btn-outline btn-sm" href="<?= e(url('member/progress.php?range=all')) ?>">All Time</a>
    </div>
  </div>

  <form method="get" action="<?= e(url('member/progress.php')) ?>" data-date-range>
    <div class="filter-bar">
      <div class="field">
        <label for="from">From Date</label>
        <input type="date" id="from" name="from" value="<?= e($fromDate) ?>" required />
      </div>
      <div class="field">
        <label for="to">To Date</label>
        <input type="date" id="to" name="to" value="<?= e($toDate) ?>" required />
      </div>
      <div class="field" style="justify-content: flex-end;">
        <button type="submit" class="btn btn-primary">Apply Period</button>
      </div>
    </div>
  </form>
</section>

<section class="stats-grid">
  <article class="stat-card">
    <p>Workout Completion Rate</p>
    <h3><?= e(number_format($completionRate, 1)) ?>%</h3>
    <small><?= $completedCount ?> / <?= $totalWorkouts ?> sessions (completed / total)</small>
  </article>
  <article class="stat-card">
    <p>Status Breakdown</p>
    <h3><?= $completedCount ?> / <?= $plannedCount ?> / <?= $missedCount ?></h3>
    <small>Completed / Planned / Missed</small>
  </article>
  <article class="stat-card">
    <p>Completed Duration</p>
    <h3><?= $completedMinutes ?> min</h3>
    <small>Total active minutes in period</small>
  </article>
  <article class="stat-card">
    <p>Weight Change (Period)</p>
    <h3><?= e($weightDeltaText) ?></h3>
    <small><?= count($weightRows) ?> measurement<?= count($weightRows) === 1 ? '' : 's' ?></small>
  </article>
</section>

<section class="panel">
  <div class="panel-header">
    <div>
      <h2>Completion Rate Formula (BR-09)</h2>
      <p>
        Completion rate = (completed sessions / all sessions recorded in selected period) &times; 100
        = (<?= $completedCount ?> / <?= $totalWorkouts ?>) &times; 100 = <strong><?= e(number_format($completionRate, 1)) ?>%</strong>
      </p>
    </div>
  </div>
  <div class="progress-track">
    <div class="progress-fill" style="width: <?= min(100, max(0, $completionRate)) ?>%;"></div>
  </div>
</section>

<section class="panel">
  <div class="panel-header">
    <div>
      <h2>Body-Weight Trend</h2>
      <p>Measurements recorded during <?= e($periodLabel) ?>.</p>
    </div>
    <a class="btn btn-outline btn-sm" href="<?= e(url('member/weight.php')) ?>">Add Measurement</a>
  </div>

  <?php if (empty($weightRows)): ?>
    <p class="text-muted">No body-weight measurements were recorded in this period.</p>
  <?php else: ?>
    <div class="chart-wrap">
      <svg class="chart-svg" viewBox="0 0 700 215" role="img" aria-label="Body weight trend chart">
        <defs>
          <linearGradient id="weightArea" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0%" stop-color="#2ECC71" stop-opacity="0.30" />
            <stop offset="100%" stop-color="#2ECC71" stop-opacity="0.02" />
          </linearGradient>
        </defs>

        <?php foreach ($yLabels as $yl): ?>
          <line x1="52" y1="<?= $yl['y'] ?>" x2="672" y2="<?= $yl['y'] ?>" stroke="#D9E0E8" stroke-width="1" />
          <text x="44" y="<?= $yl['y'] + 4 ?>" text-anchor="end" font-size="11" fill="#4E5D73"><?= e($yl['text']) ?></text>
        <?php endforeach; ?>

        <path d="<?= e($areaPath) ?>" fill="url(#weightArea)" />
        <path d="<?= e($linePath) ?>" fill="none" stroke="#2ECC71" stroke-width="3" stroke-linejoin="round" stroke-linecap="round" />

        <?php foreach ($chartPoints as $pt): ?>
          <circle cx="<?= $pt['x'] ?>" cy="<?= $pt['y'] ?>" r="4.5" fill="#14213D" stroke="#2ECC71" stroke-width="2">
            <title><?= e($pt['tip']) ?></title>
          </circle>
        <?php endforeach; ?>

        <text x="<?= $chartPoints[0]['x'] ?>" y="200" text-anchor="start" font-size="11" fill="#4E5D73">
          <?= e(format_date($weightRows[0]['record_date'], 'd M Y')) ?>
        </text>
        <?php if (count($weightRows) > 1): ?>
          <text x="<?= $chartPoints[count($chartPoints) - 1]['x'] ?>" y="200" text-anchor="end" font-size="11" fill="#4E5D73">
            <?= e(format_date($weightRows[count($weightRows) - 1]['record_date'], 'd M Y')) ?>
          </text>
        <?php endif; ?>
      </svg>
    </div>
  <?php endif; ?>
</section>

<div class="grid-2">
  <section class="panel">
    <div class="panel-header">
      <div>
        <h2>Period Workouts</h2>
        <p><?= $totalWorkouts ?> session<?= $totalWorkouts === 1 ? '' : 's' ?></p>
      </div>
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
          <?php if (empty($workoutRows)): ?>
            <tr><td colspan="4" class="empty-cell">No workouts in this period.</td></tr>
          <?php else: ?>
            <?php foreach ($workoutRows as $wo): ?>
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

  <section class="panel">
    <div class="panel-header">
      <div>
        <h2>Period Weight Records</h2>
        <p><?= count($weightRows) ?> measurement<?= count($weightRows) === 1 ? '' : 's' ?></p>
      </div>
    </div>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Date</th>
            <th>Weight</th>
            <th>Notes</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($weightRows)): ?>
            <tr><td colspan="3" class="empty-cell">No weight records in this period.</td></tr>
          <?php else: ?>
            <?php foreach (array_reverse($weightRows) as $wr): ?>
              <tr>
                <td><?= e(format_date($wr['record_date'])) ?></td>
                <td><strong><?= e(number_format((float) $wr['body_weight'], 2)) ?> kg</strong></td>
                <td><?= e($wr['notes'] ?? '-') ?></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
