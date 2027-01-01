<?php
$dbConfig = [
    'host' => '127.0.0.1',
    'port' => '3307',
    'dbname' => 'activefit',
    'username' => 'root',
    'password' => '123456',
];

$localConfigPath = __DIR__ . '/db_local.php';
if (file_exists($localConfigPath)) {
    $localConfig = require $localConfigPath;
    if (is_array($localConfig)) {
        $dbConfig = array_merge($dbConfig, $localConfig);
    }
}

$dsn = sprintf(
    'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
    $dbConfig['host'],
    $dbConfig['port'],
    $dbConfig['dbname']
);

try {
    $pdo = new PDO($dsn, $dbConfig['username'], $dbConfig['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $e) {
    // Log full details privately; show a safe generic message to visitors.
    error_log('ActiveFit DB connection failed: ' . $e->getMessage());
    http_response_code(500);
    exit('Database connection error. Please check config/db_local.php and ensure MySQL is running.');
}
