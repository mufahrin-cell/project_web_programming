<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!empty($_SESSION['user_id']) && !empty($_SESSION['role'])) {
    redirect($_SESSION['role'] === 'staff' ? 'staff/dashboard.php' : 'member/dashboard.php');
}

$fullName = '';
$email = '';
$phone = '';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullName = trim($_POST['full_name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $phone = trim($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid form token. Please refresh and try again.';
    }
    if ($fullName === '' || strlen($fullName) > 100) {
        $errors[] = 'Please enter your full name (maximum 100 characters).';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }
    if (strlen($password) < 6) {
        $errors[] = 'Password must be at least 6 characters long.';
    }
    if ($password !== $confirmPassword) {
        $errors[] = 'Passwords do not match.';
    }

    if (empty($errors)) {
        $checkStmt = $pdo->prepare('SELECT user_id FROM users WHERE email = :email LIMIT 1');
        $checkStmt->execute(['email' => $email]);
        if ($checkStmt->fetch()) {
            $errors[] = 'An account with this email address already exists.';
        }
    }

    if (empty($errors)) {
        $insertStmt = $pdo->prepare(
            "INSERT INTO users (full_name, email, phone, password, role)
             VALUES (:full_name, :email, :phone, :password, 'member')"
        );
        $insertStmt->execute([
            'full_name' => $fullName,
            'email' => $email,
            'phone' => $phone !== '' ? $phone : null,
            'password' => password_hash($password, PASSWORD_DEFAULT),
        ]);

        redirect('auth/login.php?registered=1');
    }
}

$publicTitle = 'Register — ActiveFit';
$publicActiveNav = 'register';
require_once __DIR__ . '/../includes/public_header.php';
?>
<link rel="stylesheet" href="<?= e(url('assets/public.css')) ?>" />

  <div class="auth-layout">
    <aside class="auth-aside">
      <p class="aside-eyebrow">JOIN ACTIVEFIT</p>
      <h1>Start building a stronger routine today.</h1>
      <p class="aside-desc">Create your member account to apply for plans, submit payments, and track every workout and weigh-in.</p>
    </aside>

    <main class="auth-panel">
      <div class="auth-form-box">
        <p class="auth-eyebrow">MEMBER REGISTRATION</p>
        <h2>Create your account</h2>
        <p class="auth-subtitle">Sign up to join ActiveFit in under a minute.</p>

        <?php if (!empty($errors)): ?>
          <div class="alert alert-error" role="alert">
            <?php foreach ($errors as $err): ?>
              <div><?= e($err) ?></div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <form class="auth-form" method="post" action="<?= e(url('auth/register.php')) ?>">
          <?= csrf_field() ?>

          <div class="field-group">
            <label for="full_name">Full name</label>
            <input type="text" id="full_name" name="full_name" maxlength="100" value="<?= e($fullName) ?>" placeholder="Aina Sofea" required />
          </div>

          <div class="field-row-2">
            <div class="field-group">
              <label for="email">Email address</label>
              <input type="email" id="email" name="email" value="<?= e($email) ?>" placeholder="you@email.com" autocomplete="email" required />
            </div>

            <div class="field-group">
              <label for="phone">Phone number</label>
              <input type="tel" id="phone" name="phone" maxlength="20" value="<?= e($phone) ?>" placeholder="012-3456789" />
            </div>
          </div>

          <div class="field-group">
            <label for="password">Password</label>
            <div class="password-wrap">
              <input type="password" id="password" name="password" minlength="6" placeholder="Minimum 6 characters" autocomplete="new-password" required />
              <button type="button" class="eye-btn" data-toggle-password="password" aria-label="Show password">
                <svg class="icon-eye" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                  <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z" />
                  <circle cx="12" cy="12" r="3" />
                </svg>
                <svg class="icon-eye-off" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="display:none;">
                  <path d="m3 3 18 18" />
                  <path d="M10.58 10.58a2 2 0 1 0 2.83 2.83" />
                  <path d="M9.88 5.09A10.94 10.94 0 0 1 12 5c6.5 0 10 7 10 7a18.5 18.5 0 0 1-2.16 3.19" />
                  <path d="M6.61 6.61A18.5 18.5 0 0 0 2 12s3.5 7 10 7a10.94 10.94 0 0 0 5.39-1.61" />
                </svg>
              </button>
            </div>
          </div>

          <div class="field-group">
            <label for="confirm_password">Confirm password</label>
            <div class="password-wrap">
              <input type="password" id="confirm_password" name="confirm_password" minlength="6" placeholder="Re-enter your password" autocomplete="new-password" required />
              <button type="button" class="eye-btn" data-toggle-password="confirm_password" aria-label="Show confirm password">
                <svg class="icon-eye" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                  <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z" />
                  <circle cx="12" cy="12" r="3" />
                </svg>
                <svg class="icon-eye-off" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="display:none;">
                  <path d="m3 3 18 18" />
                  <path d="M10.58 10.58a2 2 0 1 0 2.83 2.83" />
                  <path d="M9.88 5.09A10.94 10.94 0 0 1 12 5c6.5 0 10 7 10 7a18.5 18.5 0 0 1-2.16 3.19" />
                  <path d="M6.61 6.61A18.5 18.5 0 0 0 2 12s3.5 7 10 7a10.94 10.94 0 0 0 5.39-1.61" />
                </svg>
              </button>
            </div>
          </div>

          <button type="submit" class="auth-submit">Create member account</button>
        </form>

        <p class="auth-foot">
          Already have an account? <a href="<?= e(url('auth/login.php')) ?>">Login here</a>
        </p>
      </div>
    </main>
  </div>

  <script>
    document.querySelectorAll('[data-toggle-password]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const input = document.getElementById(btn.dataset.togglePassword);
        if (!input) return;
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        btn.querySelector('.icon-eye').style.display = show ? 'none' : '';
        btn.querySelector('.icon-eye-off').style.display = show ? '' : 'none';
      });
    });
  </script>
</body>
</html>
