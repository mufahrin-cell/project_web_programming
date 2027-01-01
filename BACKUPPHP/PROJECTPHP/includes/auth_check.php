<?php
require_once __DIR__ . '/functions.php';

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function is_logged_in()
{
    return !empty($_SESSION['user_id']) && !empty($_SESSION['role']);
}

function redirect_by_role($role)
{
    if ($role === 'staff') {
        redirect('staff/dashboard.php');
    }
    redirect('member/dashboard.php');
}

function require_login()
{
    if (!is_logged_in()) {
        set_flash('error', 'Please sign in to continue.');
        redirect('auth/login.php');
    }
}

function require_role($expectedRole)
{
    require_login();
    if ($_SESSION['role'] !== $expectedRole) {
        set_flash('error', 'You do not have permission to access that page.');
        redirect_by_role($_SESSION['role']);
    }
}

function current_user($pdo)
{
    if (!is_logged_in()) {
        return null;
    }

    $stmt = $pdo->prepare(
        'SELECT user_id, full_name, email, phone, role
         FROM users
         WHERE user_id = :user_id
         LIMIT 1'
    );
    $stmt->execute(['user_id' => (int) $_SESSION['user_id']]);
    $user = $stmt->fetch();

    if (!$user) {
        session_unset();
        session_destroy();
        redirect('auth/login.php');
    }

    return $user;
}
