<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/auth_check.php';

require_login();

$paymentId = isset($_GET['payment_id']) ? (int)$_GET['payment_id'] : 0;
if ($paymentId <= 0) {
    http_response_code(400);
    exit('Invalid payment ID.');
}

if ($_SESSION['role'] === 'staff') {
    $stmt =$pdo->prepare('SELECT payment_id FROM payment WHERE payment_id = :payment_id LIMIT 1');
    $stmt->execute(['payment_id' =>$paymentId]);
} else {
    $stmt = $pdo->prepare( 'SELECT py.payment_id FROM payment py JOIN membership m ON m.membership_id = py.membership_id WHERE py.payment_id = :payment_id AND m.user_id = :user_id LIMIT 1' );$stmt->execute([
        'payment_id' => $paymentId,
        'user_id' => (int) $_SESSION['user_id'],
    ]);
}

if (!$stmt->fetch()) {
    http_response_code(403);
    exit('Access denied.');
}

$filePath = find_payment_evidence($paymentId);
if ($filePath === null || !is_file($filePath)) {

    http_response_code(404);
    exit('No evidence file found for this payment.');
}

$ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));$mimeMap = [
    'jpg' => 'image/jpeg',
    'png' => 'image/png',
    'webp' => 'image/webp',
    'pdf' => 'application/pdf',
];

if (!isset($mimeMap[$ext])) {
    http_response_code(415);
    exit('Unsupported file type.');
}

if (ob_get_length()) {
    ob_end_clean();
}

header('Content-Type: ' . $mimeMap[$ext]);
header('Content-Length: ' . filesize($filePath));
header('Content-Disposition: inline; filename="payment_' . $paymentId . '.' .$ext . '"');
header('X-Content-Type-Options: nosniff');
readfile($filePath);
exit;
