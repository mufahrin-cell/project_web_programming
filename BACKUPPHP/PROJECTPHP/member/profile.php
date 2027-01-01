<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';

require_role('member');
$user = current_user($pdo);
$userId = (int) $user['user_id'];

// Load fresh account row (including phone and password hash)
$profileStmt = $pdo->prepare(
    'SELECT user_id, full_name, email, phone, password, role
     FROM users
     WHERE user_id = ?
     LIMIT 1'
);
$profileStmt->execute([$userId]);
$profile = $profileStmt->fetch();

if (!$profile) {
    redirect('auth/logout.php');
}

$fullName = $profile['full_name'];
$email = $profile['email'];
$phone = $profile['phone'] ?? '';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid form token. Please refresh and try again.';
    } elseif ($action === 'update_profile') {
        $fullName = trim($_POST['full_name'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $phone = trim($_POST['phone'] ?? '');

        if ($fullName === '' || strlen($fullName) > 100) {
            $errors[] = 'Full name is required (maximum 100 characters).';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address.';
        }
        if (strlen($phone) > 20) {
            $errors[] = 'Phone number must be 20 characters or fewer.';
        }

        if (empty($errors)) {
            $dupStmt = $pdo->prepare(
                'SELECT user_id FROM users WHERE email = ? AND user_id <> ? LIMIT 1'
            );
            $dupStmt->execute([$email, $userId]);
            if ($dupStmt->fetch()) {
                $errors[] = 'That email address is already used by another account.';
            }
        }

        if (empty($errors)) {
            $updStmt = $pdo->prepare(
                'UPDATE users
                 SET full_name = ?, email = ?, phone = ?
                 WHERE user_id = ?'
            );
            $updStmt->execute([
                $fullName,
                $email,
                $phone !== '' ? $phone : null,
                $userId,
            ]);

            $_SESSION['full_name'] = $fullName;
            set_flash('success', 'Profile details updated successfully.');
            redirect('member/profile.php');
        }
    } elseif ($action === 'change_password') {
        $currentPassword = $_POST['current_password'] ?? '';
        $newPassword = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        if ($currentPassword === '' || $newPassword === '' || $confirmPassword === '') {
            $errors[] = 'Please fill in all three password fields.';
        } elseif (!password_verify($currentPassword, $profile['password'])) {
            $errors[] = 'Your current password is incorrect.';
        } elseif (strlen($newPassword) < 6) {
            $errors[] = 'New password must be at least 6 characters long.';
        } elseif ($newPassword !== $confirmPassword) {
            $errors[] = 'New password and confirmation do not match.';
        } else {
            $pwStmt = $pdo->prepare('UPDATE users SET password = ? WHERE user_id = ?');
            $pwStmt->execute([password_hash($newPassword, PASSWORD_DEFAULT), $userId]);

            set_flash('success', 'Password changed successfully.');
            redirect('member/profile.php');
        }
    }
}

// Fetch latest membership summary for account card
$memStmt = $pdo->prepare(
    "SELECT m.membership_status, m.expiry_date, p.plan_name
     FROM membership m
     JOIN plans p ON p.plan_id = m.plan_id
     WHERE m.user_id = ?
     ORDER BY (m.membership_status = 'active') DESC, m.membership_id DESC
     LIMIT 1"
);
$memStmt->execute([$userId]);
$latestMem = $memStmt->fetch() ?: null;

$pageTitle = 'My Profile';
$pageSubtitle = 'Update your personal contact details and account password.';
$activeNav = 'profile';
require_once __DIR__ . '/../includes/header.php';
?>

<?php if (!empty($errors)): ?>
  <div class="flash flash-error" role="alert">
    <?php foreach ($errors as $err): ?>
      <div><?= e($err) ?></div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<section class="stats-grid">
  <article class="stat-card">
    <p>Member ID</p>
    <h3>#<?= (int) $profile['user_id'] ?></h3>
    <small>Role: <?= e(ucfirst($profile['role'])) ?></small>
  </article>

  <article class="stat-card">
    <p>Current Plan</p>
    <h3><?= e($latestMem['plan_name'] ?? 'No plan yet') ?></h3>
    <small><?= $latestMem ? 'Latest membership record' : 'Browse plans to apply' ?></small>
  </article>

  <article class="stat-card">
    <p>Membership Status</p>
    <h3>
      <?php if ($latestMem): ?>
        <span class="badge <?= e(badge_class($latestMem['membership_status'])) ?>"><?= e($latestMem['membership_status']) ?></span>
      <?php else: ?>
        Inactive
      <?php endif; ?>
    </h3>
    <small>Expiry: <?= e($latestMem ? format_date($latestMem['expiry_date']) : '-') ?></small>
  </article>
</section>

<div class="grid-2">
  <section class="panel">
    <div class="panel-header">
      <div>
        <h2>Personal Information</h2>
        <p>Keep your name, email, and phone number up to date.</p>
      </div>
    </div>

    <form class="form-stack" method="post" action="<?= e(url('member/profile.php')) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="update_profile">

      <div class="field">
        <label for="full_name">Full Name</label>
        <input type="text" id="full_name" name="full_name" maxlength="100" value="<?= e($fullName) ?>" required>
      </div>

      <div class="field">
        <label for="email">Email Address</label>
        <input type="email" id="email" name="email" value="<?= e($email) ?>" autocomplete="email" required>
      </div>

      <div class="field">
        <label for="phone">Phone Number</label>
        <input type="tel" id="phone" name="phone" maxlength="20" value="<?= e($phone) ?>" placeholder="012-3456789">
      </div>

      <div>
        <button type="submit" class="btn btn-primary">Save Profile Changes</button>
      </div>
    </form>
  </section>

  <section class="panel">
    <div class="panel-header">
      <div>
        <h2>Change Password</h2>
        <p>Enter your current password before setting a new one.</p>
      </div>
    </div>

    <form class="form-stack" method="post" action="<?= e(url('member/profile.php')) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="change_password">

      <div class="field">
        <label for="current_password">Current Password</label>
        <div style="display:flex;gap:8px;align-items:center;">
          <input type="password" id="current_password" name="current_password" autocomplete="current-password" style="flex:1;" required>
          <button type="button" class="btn btn-outline btn-sm" data-toggle-pw="current_password">Show</button>
        </div>
      </div>

      <div class="field">
        <label for="new_password">New Password</label>
        <div style="display:flex;gap:8px;align-items:center;">
          <input type="password" id="new_password" name="new_password" minlength="6" autocomplete="new-password" placeholder="Minimum 6 characters" style="flex:1;" required>
          <button type="button" class="btn btn-outline btn-sm" data-toggle-pw="new_password">Show</button>
        </div>
      </div>

      <div class="field">
        <label for="confirm_password">Confirm New Password</label>
        <div style="display:flex;gap:8px;align-items:center;">
          <input type="password" id="confirm_password" name="confirm_password" minlength="6" autocomplete="new-password" style="flex:1;" required>
          <button type="button" class="btn btn-outline btn-sm" data-toggle-pw="confirm_password">Show</button>
        </div>
      </div>

      <div>
        <button type="submit" class="btn btn-primary">Update Password</button>
      </div>
    </form>
  </section>
</div>

<script>
document.querySelectorAll('[data-toggle-pw]').forEach((btn) => {
  btn.addEventListener('click', () => {
    const input = document.getElementById(btn.dataset.togglePw);
    if (!input) return;
    const isHidden = input.type === 'password';
    input.type = isHidden ? 'text' : 'password';
    btn.textContent = isHidden ? 'Hide' : 'Show';
  });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
