<?php
session_start();
require __DIR__ . '/db.php';

function e(string $v): string { return htmlspecialchars($v, ENT_QUOTES, 'UTF-8'); }
function money(float $v): string { return 'RM' . rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.'); }

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

$plans   = $pdo->query('SELECT plan_id, plan_name, duration_months, price FROM plans ORDER BY duration_months')->fetchAll();
$planIds = array_column($plans, 'plan_id');

$errors  = [];
$success = false;
$old     = ['full_name' => '', 'phone' => '', 'email' => '', 'plan_id' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old['full_name'] = trim($_POST['full_name'] ?? '');
    $old['phone']     = trim($_POST['phone'] ?? '');
    $old['email']     = trim($_POST['email'] ?? '');
    $old['plan_id']   = $_POST['plan_id'] ?? '';
    $password         = $_POST['password'] ?? '';
    $confirm          = $_POST['confirm_password'] ?? '';

    if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
        $errors[] = 'Your session expired. Please submit the form again.';
    }
    if (mb_strlen($old['full_name']) < 2 || mb_strlen($old['full_name']) > 100) {
        $errors[] = 'Enter your full name (2 to 100 characters).';
    }
    if (!preg_match('/^[0-9+\-\s]{9,15}$/', $old['phone'])) {
        $errors[] = 'Enter a valid phone number, for example 012-345 6789.';
    }
    if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Enter a valid email address.';
    }
    if (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters.';
    }
    if ($password !== $confirm) {
        $errors[] = 'Password and confirm password do not match.';
    }
    if (!in_array((int)$old['plan_id'], array_map('intval', $planIds), true)) {
        $errors[] = 'Choose a membership plan.';
    }

    if (!$errors) {
        $check = $pdo->prepare('SELECT 1 FROM users WHERE email = ?');
        $check->execute([$old['email']]);
        if ($check->fetch()) {
            $errors[] = 'This email is already registered. Login instead.';
        }
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();
            $pdo->prepare('INSERT INTO users (full_name, phone, email, password_hash) VALUES (?, ?, ?, ?)')
                ->execute([$old['full_name'], $old['phone'], $old['email'], password_hash($password, PASSWORD_DEFAULT)]);
            $userId = (int)$pdo->lastInsertId();
            $pdo->prepare("INSERT INTO membership (user_id, plan_id, status) VALUES (?, ?, 'pending')")
                ->execute([$userId, (int)$old['plan_id']]);
            $pdo->commit();

            $success = true;
            $old = ['full_name' => '', 'phone' => '', 'email' => '', 'plan_id' => ''];
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            $errors[] = 'We could not save your application. Try again in a moment.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Register | ActiveFit</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body>

<header class="site-header">
    <div class="header-inner">
        <a class="logo" href="index.php" aria-label="ActiveFit home">
            <span class="logo-mark">
                <svg viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M6.5 6.5v11M17.5 6.5v11M3.5 9v6M20.5 9v6M6.5 12h11"/>
                </svg>
            </span>
            <span class="logo-text">Active<span>Fit</span></span>
        </a>
        <nav aria-label="Main">
            <ul class="nav-links">
                <li><a href="index.php">Home</a></li>
                <li><a href="about.php">About Us</a></li>
                <li><a href="plans.php">Membership Plans</a></li>
                <li><a href="login.php">Login</a></li>
                <li><a class="btn-nav" href="register.php">Register</a></li>
            </ul>
        </nav>
    </div>
</header>

<main class="auth">
    <section class="auth-visual">
        <div class="visual-copy">
            <p class="eyebrow">Welcome to ActiveFit</p>
            <h2>One decision can change your routine.</h2>
            <p>Join our Subang Jaya community and start tracking your progress.</p>
        </div>
    </section>

    <section class="auth-form-wrap">
        <div class="auth-form">
            <p class="eyebrow">Create an account</p>
            <h1>Start your journey</h1>
            <p class="lead">Complete the form below to apply for membership.</p>

            <?php if ($success): ?>
                <div class="alert alert-success" role="status">
                    Application submitted. Our team will review it and contact you soon.
                    <a href="login.php">Login here</a>
                </div>
            <?php endif; ?>

            <?php if ($errors): ?>
                <div class="alert alert-error" role="alert">
                    <ul>
                        <?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="post" action="register.php" novalidate>
                <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">

                <div class="field">
                    <label for="full_name">Full name</label>
                    <input type="text" id="full_name" name="full_name" placeholder="e.g. Nur Aina Binti Razak"
                           value="<?= e($old['full_name']) ?>" autocomplete="name" required>
                </div>

                <div class="field">
                    <label for="phone">Phone number</label>
                    <input type="tel" id="phone" name="phone" placeholder="e.g. 012-345 6789"
                           value="<?= e($old['phone']) ?>" autocomplete="tel" required>
                </div>

                <div class="field">
                    <label for="email">Email address</label>
                    <input type="email" id="email" name="email" placeholder="name@email.com"
                           value="<?= e($old['email']) ?>" autocomplete="email" required>
                </div>

                <div class="field">
                    <label for="password">Password</label>
                    <div class="password-wrap">
                        <input type="password" id="password" name="password" placeholder="Enter your password"
                               autocomplete="new-password" required>
                        <button type="button" class="toggle" data-target="password" aria-label="Show password">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
                        </button>
                    </div>
                </div>

                <div class="field">
                    <label for="confirm_password">Confirm password</label>
                    <div class="password-wrap">
                        <input type="password" id="confirm_password" name="confirm_password" placeholder="Enter your password"
                               autocomplete="new-password" required>
                        <button type="button" class="toggle" data-target="confirm_password" aria-label="Show password">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
                        </button>
                    </div>
                </div>

                <div class="field">
                    <label for="plan_id">Membership plan</label>
                    <select id="plan_id" name="plan_id" required>
                        <?php foreach ($plans as $p):
                            $selected = $old['plan_id'] !== ''
                                ? ((int)$old['plan_id'] === (int)$p['plan_id'])
                                : ($p['plan_name'] === 'Standard');
                            $months = (int)$p['duration_months'];
                        ?>
                            <option value="<?= (int)$p['plan_id'] ?>" <?= $selected ? 'selected' : '' ?>>
                                <?= e($p['plan_name']) ?> — <?= $months ?> Month<?= $months > 1 ? 's' : '' ?> (<?= e(money((float)$p['price'])) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <button type="submit" class="btn-submit">Submit membership application</button>
                <p class="alt">Already registered? <a href="login.php">Login here</a></p>
            </form>
        </div>
    </section>
</main>

<script>
document.querySelectorAll('.toggle').forEach(function (btn) {
    btn.addEventListener('click', function () {
        var input = document.getElementById(btn.dataset.target);
        var show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    });
});
</script>
</body>
</html>
