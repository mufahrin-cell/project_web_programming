<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';

require_role('member');
$userId = (int) $_SESSION['user_id'];

// Kategori BMI (WHO, dewasa)
function bmi_category($bmi)
{
    if ($bmi < 18.5) return 'Underweight';
    if ($bmi < 25) return 'Normal';
    if ($bmi < 30) return 'Overweight';
    if ($bmi < 40) return 'Obese';
    return 'Extremely Obese';
}

// Nilai awal: tinggi dari BMI terakhir, berat dari rekod Body Weight terakhir
$stmt = $pdo->prepare('SELECT height_cm FROM bmi_record WHERE user_id = ? ORDER BY bmi_id DESC LIMIT 1');
$stmt->execute([$userId]);
$height = (string) ($stmt->fetchColumn() ?: '');

$stmt = $pdo->prepare('SELECT body_weight FROM record WHERE user_id = ? ORDER BY record_date DESC, record_id DESC LIMIT 1');
$stmt->execute([$userId]);
$weight = (string) ($stmt->fetchColumn() ?: '');

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $height = trim($_POST['height_cm'] ?? '');
    $weight = trim($_POST['weight_kg'] ?? '');

    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid form token. Please refresh and try again.';
    }
    if (!is_numeric($height) || (float) $height < 50 || (float) $height > 250) {
        $errors[] = 'Height must be between 50 and 250 cm.';
    }
    if (!is_numeric($weight) || (float) $weight < 10 || (float) $weight > 500) {
        $errors[] = 'Weight must be between 10 and 500 kg.';
    }

    if (empty($errors)) {
        $meter = (float) $height / 100;
        $bmi = round((float) $weight / ($meter * $meter), 2);

        $stmt = $pdo->prepare(
            'INSERT INTO bmi_record (record_date, height_cm, weight_kg, bmi, user_id)
             VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([date('Y-m-d'), $height, $weight, $bmi, $userId]);

        set_flash('success', 'Your BMI is ' . number_format($bmi, 2) . ' (' . bmi_category($bmi) . ').');
        redirect('member/bmi.php');
    }
}

$stmt = $pdo->prepare('SELECT * FROM bmi_record WHERE user_id = ? ORDER BY bmi_id DESC');
$stmt->execute([$userId]);
$rows = $stmt->fetchAll();

$pageTitle = 'BMI Calculator';
$activeNav = 'bmi';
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
      <h2>Calculate BMI</h2>
      <p>BMI = weight (kg) / height (m)². For adults only.</p>
    </div>
  </div>

  <form class="form-stack" method="post" action="<?= e(url('member/bmi.php')) ?>">
    <?= csrf_field() ?>
    <div class="form-grid">
      <div class="field">
        <label for="height_cm">Height (cm)</label>
        <input type="number" id="height_cm" name="height_cm" step="0.1" min="50" max="250" value="<?= e($height) ?>" required />
      </div>
      <div class="field">
        <label for="weight_kg">Weight (kg)</label>
        <input type="number" id="weight_kg" name="weight_kg" step="0.01" min="10" max="500" value="<?= e($weight) ?>" required />
      </div>
    </div>
    <div class="actions-row">
      <button type="submit" class="btn btn-primary">Calculate &amp; Save</button>
    </div>
  </form>
</section>

<section class="panel">
  <div class="panel-header">
    <div><h2>BMI Range</h2></div>
  </div>
  <div class="table-wrap">
    <table>
      <thead>
        <tr><th>Category</th><th>BMI (kg/m²)</th></tr>
      </thead>
      <tbody>
        <tr><td>Underweight</td><td>Below 18.5</td></tr>
        <tr><td>Normal</td><td>18.5 – 24.9</td></tr>
        <tr><td>Overweight</td><td>25.0 – 29.9</td></tr>
        <tr><td>Obese</td><td>30.0 – 39.9</td></tr>
        <tr><td>Extremely Obese</td><td>40.0 and above</td></tr>
      </tbody>
    </table>
  </div>
</section>

<section class="panel">
  <div class="panel-header">
    <div><h2>BMI History</h2></div>
  </div>
  <div class="table-wrap">
    <table>
      <thead>
        <tr><th>Date</th><th>Height (cm)</th><th>Weight (kg)</th><th>BMI</th><th>Category</th></tr>
      </thead>
      <tbody>
        <?php if (empty($rows)): ?>
          <tr><td colspan="5" class="empty-cell">No BMI records yet.</td></tr>
        <?php endif; ?>
        <?php foreach ($rows as $row): ?>
          <tr>
            <td><?= e(format_date($row['record_date'])) ?></td>
            <td><?= e($row['height_cm']) ?></td>
            <td><?= e($row['weight_kg']) ?></td>
            <td><strong><?= e($row['bmi']) ?></strong></td>
            <td><?= e(bmi_category((float) $row['bmi'])) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>