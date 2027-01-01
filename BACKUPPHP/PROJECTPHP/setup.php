<?php
// Jalankan setup.php ini SEKALI SAHAJA untuk membuat database
// Creates the database, 7 tables, default plans (from sql/activefit.sql), and demo accounts.

$dbConfig = [
    'host' => '127.0.0.1',
    'port' => '3307',
    'dbname' => 'activefit',
    'username' => 'root',
    'password' => '123456',
];

$localConfigPath = __DIR__ . '/config/db_local.php';
if (file_exists($localConfigPath)) {
    $localConfig = require $localConfigPath;
    if (is_array($localConfig)) {
        $dbConfig = array_merge($dbConfig, $localConfig);
    }
}

header('Content-Type: text/plain; charset=utf-8');

try {
    $dsn = sprintf('mysql:host=%s;port=%s;charset=utf8mb4', $dbConfig['host'], $dbConfig['port']);
    $pdo = new PDO($dsn, $dbConfig['username'], $dbConfig['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    exit("Database connection failed: " . $e->getMessage() . "\nCheck config/db_local.php and make sure MySQL is running.\n");
}

// INI AKAN RUN SQL FILE DARI sql/activefit.sql UNTUK CREATE DATABASE
$sqlFile = __DIR__ . '/sql/activefit.sql';
if (!is_file($sqlFile)) {
    http_response_code(500);
    exit("Error: Missing sql/activefit.sql\n");
}

$sql = file_get_contents($sqlFile);
if ($sql === false) {
    http_response_code(500);
    exit("Error: Could not read sql/activefit.sql\n");
}

$sql = preg_replace('/^\s*--.*$/m', '', $sql);
try {
    foreach (explode(';', $sql) as $statement) {
        $statement = trim($statement);
        if ($statement !== '') {
            $pdo->exec($statement);
        }
    }
    echo "Database, 7 tables, and default plans created from sql/activefit.sql.\n";
} catch (PDOException $e) {
    http_response_code(500);
    exit("SQL setup failed: " . $e->getMessage() . "\n");
}

// Account demo dan juga account admin/staff sistem activefit
$accounts = [
    ['ActiveFit Staff Admin', 'staff@activefit.my', '012-3456789', 'Staff123!', 'staff'],
    ['Aina Sofea', 'member@activefit.my', '019-8765432', 'Member123!', 'member'],
];

$checkStmt = $pdo->prepare('SELECT user_id FROM users WHERE email = ? LIMIT 1');
$insertStmt = $pdo->prepare(
    'INSERT INTO users (full_name, email, phone, password, role) VALUES (?, ?, ?, ?, ?)'
);

foreach ($accounts as $account) {
    [$fullName, $email, $phone, $password, $role] = $account;

    $checkStmt->execute([$email]);
    if ($checkStmt->fetch()) {
        echo "Skipped (already exists): {$email}\n";
        continue;
    }

    $insertStmt->execute([
        $fullName,
        $email,
        $phone,
        password_hash($password, PASSWORD_DEFAULT),
        $role,
    ]);
    echo "Created {$role}: {$email} / {$password}\n";
}

echo "\nDone! Remove or restrict setup.php before deploying.\n";
