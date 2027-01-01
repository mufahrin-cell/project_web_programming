<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!empty($_SESSION['user_id']) && !empty($_SESSION['role'])) {
    redirect($_SESSION['role'] === 'staff' ? 'staff/dashboard.php' : 'member/dashboard.php');
}

$selectedRole = in_array($_POST['role'] ?? ($_GET['role'] ?? ''), ['member', 'staff'], true)
    ? ($_POST['role'] ?? $_GET['role'])
    : 'member';
$email = '';
$error = '';
$success = isset($_GET['registered']) ? 'Account created successfully! Sign in below to continue.' : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid form token. Please refresh and try again.';
    } elseif ($email === '' || $password === '') {
        $error = 'Please enter both your email address and password.';
    } else {
        $stmt = $pdo->prepare(
            'SELECT user_id, full_name, email, password, role
             FROM users
             WHERE email = :email
             LIMIT 1'
        );
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password'])) {
            $error = 'Incorrect email address or password.';
        } elseif ($user['role'] !== $selectedRole) {
            $error = 'This account is registered as ' . ucfirst($user['role']) . '. Switch to the ' . ucfirst($user['role']) . ' tab to sign in.';
        } else {
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int) $user['user_id'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['role'] = $user['role'];

            redirect($user['role'] === 'staff' ? 'staff/dashboard.php' : 'member/dashboard.php');
        }
    }
}

$publicTitle = 'Login — ActiveFit';
$publicActiveNav = 'login';
require_once __DIR__ . '/../includes/public_header.php';
?>

<link rel="stylesheet" href="<?= e(url('assets/public.css')) ?>" />

  <div class="auth-layout">
    <aside class="auth-aside">
      <p class="aside-eyebrow">WELCOME TO ACTIVEFIT</p>
      <h1>Keep showing up for yourself.</h1>
      <p class="aside-desc">Access your membership and fitness progress in one place.</p>
    </aside>

    <main class="auth-panel">
      <div class="auth-form-box">
        <p class="auth-eyebrow" id="roleEyebrow">
          <?= $selectedRole === 'staff' ? 'STAFF ACCESS' : 'MEMBER ACCESS' ?>
        </p>
        <h2>Welcome back</h2>
        <p class="auth-subtitle">Enter your details to continue.</p>

        <div class="role-switch" role="tablist" aria-label="Account role">
          <button
            type="button"
            class="role-btn <?= $selectedRole === 'member' ? 'is-active' : '' ?>"
            data-role="member"
          >Member</button>
          <button
            type="button"
            class="role-btn <?= $selectedRole === 'staff' ? 'is-active' : '' ?>"
            data-role="staff"
          >Staff</button>
        </div>

        <?php if ($success !== ''): ?>
          <div class="alert alert-success" role="status"><?= e($success) ?></div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
          <div class="alert alert-error" role="alert"><?= e($error) ?></div>
        <?php endif; ?>

        <form class="auth-form" method="post" action="<?= e(url('auth/login.php')) ?>">
          <?= csrf_field() ?>
          <input type="hidden" id="roleInput" name="role" value="<?= e($selectedRole) ?>" />

          <div class="field-group">
            <label for="email">Email address</label>
            <input type="email" id="email" name="email" value="<?= e($email) ?>" placeholder="you@activefit.my" autocomplete="email" required />
          </div>

          <div class="field-group">
            <label for="password">Password</label>
            <div class="password-wrap">
              <input type="password" id="password" name="password" placeholder="Enter your password" autocomplete="current-password" required />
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
          

          <button type="submit" class="auth-submit" id="loginSubmitBtn">
            <?= $selectedRole === 'staff' ? 'Login as staff' : 'Login as member' ?>
          </button>
        </form>

        <p class="auth-foot" id="authFooterText">
          <?php if ($selectedRole === 'staff'): ?>
            Staff accounts are managed by ActiveFit administrators.
          <?php else: ?>
            Don't have an account? <a href="<?= e(url('auth/register.php')) ?>">Register now</a>
          <?php endif; ?>
          
        </p>
      </div>
    </main>
  </div>

  <script>
    const roleBtns = document.querySelectorAll('.role-btn');
    const roleInput = document.getElementById('roleInput');
    const roleEyebrow = document.getElementById('roleEyebrow');
    const loginSubmitBtn = document.getElementById('loginSubmitBtn');
    const authFooterText = document.getElementById('authFooterText');
    const registerHref = <?= json_encode(url('auth/register.php')) ?>;

    roleBtns.forEach((btn) => {
      btn.addEventListener('click', () => {
        const role = btn.dataset.role;
        roleBtns.forEach((b) => b.classList.toggle('is-active', b === btn));
        roleInput.value = role;
        roleEyebrow.textContent = role === 'staff' ? 'STAFF ACCESS' : 'MEMBER ACCESS';
        loginSubmitBtn.textContent = role === 'staff' ? 'Login as staff' : 'Login as member';
        authFooterText.innerHTML = role === 'staff'
          ? 'Staff accounts are managed by ActiveFit administrators.'
          : 'Don\'t have an account? <a href="' + registerHref + '">Register now</a>';
      });
    });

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
