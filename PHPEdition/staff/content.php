<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';

require_role('staff');

$aboutFile = __DIR__ . '/../config/about_content.json';

$defaultPerks = [
    'Full gym floor access',
    'Body-weight check-in history',
    'Workout tracking & completion rate',
    'Easy online renewal & cancellation requests',
];

$defaultAbout = [
    'banner_title'  => 'Built to make fitness simpler and more consistent.',
    'banner_intro'  => 'ActiveFit brings together gym membership management, transparent payment verification, and personal health tracking under one straightforward web platform.',
    'section_title' => 'AZ FIT GYM',
    'paragraph_1'   => 'AZ FIT GYM is a fitness center that provides a comprehensive range of services to help individuals achieve their health and fitness goals. With state-of-the-art equipment, experienced trainers, and a supportive community, AZ FIT GYM offers a welcoming environment for people of all fitness levels.',
    'paragraph_2'   => 'The gym offers a variety of workout options, including strength training, cardio exercises, group fitness classes, and personal training sessions. Members can access a wide range of equipment, from free weights and resistance machines to treadmills and stationary bikes. The trainers at AZ FIT GYM are knowledgeable and dedicated to helping members create personalized workout plans that suit their individual needs and goals.',
];

$about = $defaultAbout;
if (is_file($aboutFile)) {
    $raw = file_get_contents($aboutFile);
    $saved = $raw !== false ? json_decode($raw, true) : null;
    if (is_array($saved)) {
        $about = array_merge($defaultAbout, array_intersect_key($saved, $defaultAbout));
    }
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid form token. Please refresh and try again.';
    } elseif ($action === 'save_about') {
        $newAbout = [
            'banner_title'  => trim((string) ($_POST['banner_title'] ?? '')),
            'banner_intro'  => trim((string) ($_POST['banner_intro'] ?? '')),
            'section_title' => trim((string) ($_POST['section_title'] ?? '')),
            'paragraph_1'   => trim((string) ($_POST['paragraph_1'] ?? '')),
            'paragraph_2'   => trim((string) ($_POST['paragraph_2'] ?? '')),
        ];

        $about = $newAbout;

        if ($newAbout['banner_title'] === '' || $newAbout['section_title'] === '' || $newAbout['paragraph_1'] === '') {
            $errors[] = 'Banner headline, section title, and first paragraph cannot be empty.';
        } else {
            $json = json_encode($newAbout, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
            if ($json === false || file_put_contents($aboutFile, $json, LOCK_EX) === false) {
                $errors[] = 'Could not save config/about_content.json. Check folder write permissions.';
            } else {
                set_flash('success', 'About Us description updated successfully.');
                redirect('staff/content.php');
            }
        }
    } elseif ($action === 'save_plans') {
        $descriptions = $_POST['descriptions'] ?? [];
        if (!is_array($descriptions)) {
            $errors[] = 'Invalid plan description data submitted.';
        } else {
            try {
                $upd = $pdo->prepare('UPDATE plans SET description = ? WHERE plan_id = ?');

                foreach ($descriptions as $pid => $text) {
                    $planId = (int) $pid;
                    if ($planId <= 0) {
                        continue;
                    }

                    $rawLines = explode("\n", str_replace(["\r\n", "\r"], "\n", (string) $text));
                    $lines = [];
                    foreach ($rawLines as $line) {
                        $line = trim($line);
                        if ($line !== '') {
                            $lines[] = $line;
                        }
                    }

                    $cleanText = implode("\n", $lines);
                    $upd->execute([$cleanText !== '' ? $cleanText : null, $planId]);
                }

                set_flash('success', 'Subscription plan descriptions updated successfully.');
                redirect('staff/content.php');
            } catch (PDOException $e) {
                $errors[] = 'Could not update plan descriptions. Make sure the description column exists on the plans table.';
            }
        }
    }
}

$plans = [];
$plansDbError = '';
try {
    $plans = $pdo->query(
        'SELECT plan_id, plan_name, duration_months, price, description
         FROM plans
         ORDER BY duration_months ASC, plan_id ASC'
    )->fetchAll();
} catch (PDOException $e) {
    $plansDbError = 'The plans.description column is missing. Run: ALTER TABLE plans ADD COLUMN description TEXT NULL AFTER price;';
}

$pageTitle = 'Site Content';
$pageSubtitle = 'Update the About Us description and membership plan descriptions.';
$activeNav = 'content';
require_once __DIR__ . '/../includes/header.php';
?>

<?php if (!empty($errors)): ?>
  <div class="flash flash-error" role="alert">
    <?php foreach ($errors as $err): ?>
      <div><?= e($err) ?></div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<section class="panel">
  <div class="panel-header">
    <div>
      <h2>About Us Description</h2>
    </div>
    <a class="btn btn-outline btn-sm" href="../about.php" target="_blank" rel="noopener">Preview About Us</a>
  </div>

  <form class="form-stack" method="post" action="content.php">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save_about">

    <div class="field">
      <label for="banner_title">Top Banner Headline</label>
      <input type="text" id="banner_title" name="banner_title" value="<?= e($about['banner_title']) ?>" maxlength="150" required>
    </div>

    <div class="field">
      <label for="banner_intro">Top Banner Intro</label>
      <textarea id="banner_intro" name="banner_intro" rows="2" maxlength="400"><?= e($about['banner_intro']) ?></textarea>
    </div>

    <div class="field">
      <label for="section_title">Main Section Title</label>
      <input type="text" id="section_title" name="section_title" value="<?= e($about['section_title']) ?>" maxlength="150" required>
    </div>

    <div class="field">
      <label for="paragraph_1">First Paragraph</label>
      <textarea id="paragraph_1" name="paragraph_1" rows="3" maxlength="1000" required><?= e($about['paragraph_1']) ?></textarea>
    </div>

    <div class="field">
      <label for="paragraph_2">Second Paragraph (optional)</label>
      <textarea id="paragraph_2" name="paragraph_2" rows="3" maxlength="1000"><?= e($about['paragraph_2']) ?></textarea>
    </div>

    <div>
      <button type="submit" class="btn btn-primary">Save About Us</button>
    </div>
  </form>
</section>

<section class="panel">
  <div class="panel-header">
    <h2>Subscription Plan Descriptions</h2>
    <a class="btn btn-outline btn-sm" href="../plans.php" target="_blank" rel="noopener">Preview Plans</a>
  </div>

  <?php if ($plansDbError !== ''): ?>
    <div class="flash flash-error"><?= e($plansDbError) ?></div>
  <?php elseif (empty($plans)): ?>
    <p class="text-muted" style="margin:0;">No membership plans found.</p>
  <?php else: ?>
    <form class="form-stack" method="post" action="content.php">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save_plans">

      <?php foreach ($plans as $plan): ?>
        <?php
          $pid = (int) $plan['plan_id'];
          $savedDesc = trim((string) ($plan['description'] ?? ''));
          $textareaValue = $savedDesc !== '' ? $savedDesc : implode("\n", $defaultPerks);
        ?>
        <div class="field">
          <label for="plan_desc_<?= $pid ?>">
            <?= e($plan['plan_name']) ?> &mdash; <?= (int) $plan['duration_months'] ?> month<?= (int) $plan['duration_months'] > 1 ? 's' : '' ?> (<?= e(format_rm($plan['price'])) ?>)
          </label>
          <textarea
            id="plan_desc_<?= $pid ?>"
            name="descriptions[<?= $pid ?>]"
            rows="4"
            maxlength="800"
            placeholder="One perk per line, e.g.&#10;Full gym floor access&#10;Free locker access"
          ><?= e($textareaValue) ?></textarea>
        </div>
      <?php endforeach; ?>

      <div>
        <button type="submit" class="btn btn-primary">Save Plan Descriptions</button>
      </div>
    </form>
  <?php endif; ?>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';

require_role('staff');

$aboutFile = __DIR__ . '/../config/about_content.json';

$defaultPerks = [
    'Full gym floor access',
    'Body-weight check-in history',
    'Workout tracking & completion rate',
    'Easy online renewal & cancellation requests',
];

$defaultAbout = [
    'banner_title'  => 'Built to make fitness simpler and more consistent.',
    'banner_intro'  => 'ActiveFit brings together gym membership management, transparent payment verification, and personal health tracking under one straightforward web platform.',
    'section_title' => 'AZ FIT GYM',
    'paragraph_1'   => 'AZ FIT GYM is a fitness center that provides a comprehensive range of services to help individuals achieve their health and fitness goals. With state-of-the-art equipment, experienced trainers, and a supportive community, AZ FIT GYM offers a welcoming environment for people of all fitness levels.',
    'paragraph_2'   => 'The gym offers a variety of workout options, including strength training, cardio exercises, group fitness classes, and personal training sessions. Members can access a wide range of equipment, from free weights and resistance machines to treadmills and stationary bikes. The trainers at AZ FIT GYM are knowledgeable and dedicated to helping members create personalized workout plans that suit their individual needs and goals.',
];

$about = $defaultAbout;
if (is_file($aboutFile)) {
    $raw = file_get_contents($aboutFile);
    $saved = $raw !== false ? json_decode($raw, true) : null;
    if (is_array($saved)) {
        $about = array_merge($defaultAbout, array_intersect_key($saved, $defaultAbout));
    }
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid form token. Please refresh and try again.';
    } elseif ($action === 'save_about') {
        $newAbout = [
            'banner_title'  => trim((string) ($_POST['banner_title'] ?? '')),
            'banner_intro'  => trim((string) ($_POST['banner_intro'] ?? '')),
            'section_title' => trim((string) ($_POST['section_title'] ?? '')),
            'paragraph_1'   => trim((string) ($_POST['paragraph_1'] ?? '')),
            'paragraph_2'   => trim((string) ($_POST['paragraph_2'] ?? '')),
        ];

        $about = $newAbout;

        if ($newAbout['banner_title'] === '' || $newAbout['section_title'] === '' || $newAbout['paragraph_1'] === '') {
            $errors[] = 'Banner headline, section title, and first paragraph cannot be empty.';
        } else {
            $json = json_encode($newAbout, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
            if ($json === false || file_put_contents($aboutFile, $json, LOCK_EX) === false) {
                $errors[] = 'Could not save config/about_content.json. Check folder write permissions.';
            } else {
                set_flash('success', 'About Us description updated successfully.');
                redirect('staff/content.php');
            }
        }
    } elseif ($action === 'save_plans') {
        $descriptions = $_POST['descriptions'] ?? [];
        if (!is_array($descriptions)) {
            $errors[] = 'Invalid plan description data submitted.';
        } else {
            try {
                $upd = $pdo->prepare('UPDATE plans SET description = ? WHERE plan_id = ?');

                foreach ($descriptions as $pid => $text) {
                    $planId = (int) $pid;
                    if ($planId <= 0) {
                        continue;
                    }

                    $rawLines = explode("\n", str_replace(["\r\n", "\r"], "\n", (string) $text));
                    $lines = [];
                    foreach ($rawLines as $line) {
                        $line = trim($line);
                        if ($line !== '') {
                            $lines[] = $line;
                        }
                    }

                    $cleanText = implode("\n", $lines);
                    $upd->execute([$cleanText !== '' ? $cleanText : null, $planId]);
                }

                set_flash('success', 'Subscription plan descriptions updated successfully.');
                redirect('staff/content.php');
            } catch (PDOException $e) {
                $errors[] = 'Could not update plan descriptions. Make sure the description column exists on the plans table.';
            }
        }
    }
}

$plans = [];
$plansDbError = '';
try {
    $plans = $pdo->query(
        'SELECT plan_id, plan_name, duration_months, price, description
         FROM plans
         ORDER BY duration_months ASC, plan_id ASC'
    )->fetchAll();
} catch (PDOException $e) {
    $plansDbError = 'The plans.description column is missing. Run: ALTER TABLE plans ADD COLUMN description TEXT NULL AFTER price;';
}

$pageTitle = 'Site Content';
$pageSubtitle = 'Update the About Us description and membership plan descriptions.';
$activeNav = 'content';
require_once __DIR__ . '/../includes/header.php';
?>

<?php if (!empty($errors)): ?>
  <div class="flash flash-error" role="alert">
    <?php foreach ($errors as $err): ?>
      <div><?= e($err) ?></div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<section class="panel">
  <div class="panel-header">
    <div>
      <h2>About Us Description</h2>
    </div>
    <a class="btn btn-outline btn-sm" href="../about.php" target="_blank" rel="noopener">Preview About Us</a>
  </div>

  <form class="form-stack" method="post" action="content.php">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save_about">

    <div class="field">
      <label for="banner_title">Top Banner Headline</label>
      <input type="text" id="banner_title" name="banner_title" value="<?= e($about['banner_title']) ?>" maxlength="150" required>
    </div>

    <div class="field">
      <label for="banner_intro">Top Banner Intro</label>
      <textarea id="banner_intro" name="banner_intro" rows="2" maxlength="400"><?= e($about['banner_intro']) ?></textarea>
    </div>

    <div class="field">
      <label for="section_title">Main Section Title</label>
      <input type="text" id="section_title" name="section_title" value="<?= e($about['section_title']) ?>" maxlength="150" required>
    </div>

    <div class="field">
      <label for="paragraph_1">First Paragraph</label>
      <textarea id="paragraph_1" name="paragraph_1" rows="3" maxlength="1000" required><?= e($about['paragraph_1']) ?></textarea>
    </div>

    <div class="field">
      <label for="paragraph_2">Second Paragraph (optional)</label>
      <textarea id="paragraph_2" name="paragraph_2" rows="3" maxlength="1000"><?= e($about['paragraph_2']) ?></textarea>
    </div>

    <div>
      <button type="submit" class="btn btn-primary">Save About Us</button>
    </div>
  </form>
</section>

<section class="panel">
  <div class="panel-header">
    <h2>Subscription Plan Descriptions</h2>
    <a class="btn btn-outline btn-sm" href="../plans.php" target="_blank" rel="noopener">Preview Plans</a>
  </div>

  <?php if ($plansDbError !== ''): ?>
    <div class="flash flash-error"><?= e($plansDbError) ?></div>
  <?php elseif (empty($plans)): ?>
    <p class="text-muted" style="margin:0;">No membership plans found.</p>
  <?php else: ?>
    <form class="form-stack" method="post" action="content.php">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save_plans">

      <?php foreach ($plans as $plan): ?>
        <?php
          $pid = (int) $plan['plan_id'];
          $savedDesc = trim((string) ($plan['description'] ?? ''));
          $textareaValue = $savedDesc !== '' ? $savedDesc : implode("\n", $defaultPerks);
        ?>
        <div class="field">
          <label for="plan_desc_<?= $pid ?>">
            <?= e($plan['plan_name']) ?> &mdash; <?= (int) $plan['duration_months'] ?> month<?= (int) $plan['duration_months'] > 1 ? 's' : '' ?> (<?= e(format_rm($plan['price'])) ?>)
          </label>
          <textarea
            id="plan_desc_<?= $pid ?>"
            name="descriptions[<?= $pid ?>]"
            rows="4"
            maxlength="800"
            placeholder="One perk per line, e.g.&#10;Full gym floor access&#10;Free locker access"
          ><?= e($textareaValue) ?></textarea>
        </div>
      <?php endforeach; ?>

      <div>
        <button type="submit" class="btn btn-primary">Save Plan Descriptions</button>
      </div>
    </form>
  <?php endif; ?>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
