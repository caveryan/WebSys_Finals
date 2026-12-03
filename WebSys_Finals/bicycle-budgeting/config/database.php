<?php

require_once __DIR__ . '/app.php';

if (isset($GLOBALS['bicycle_budgeting_pdo']) && $GLOBALS['bicycle_budgeting_pdo'] instanceof PDO) {
    return $GLOBALS['bicycle_budgeting_pdo'];
}

$host = getenv('DB_HOST');
$dbname = getenv('DB_NAME');
$username = getenv('DB_USER');
$password = getenv('DB_PASSWORD');

if ($host === false || $host === '') $host = 'localhost';
if ($dbname === false || $dbname === '') $dbname = 'bicycle_budgeting';
if ($username === false || $username === '') $username = 'root';
if ($password === false) $password = '';

$charset = 'utf8mb4';

$dsn = "mysql:host={$host};dbname={$dbname};charset={$charset}";
$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false
];

try {
    $pdo = new PDO($dsn, $username, $password, $options);
    $GLOBALS['bicycle_budgeting_pdo'] = $pdo;
} catch (PDOException $error) {
    error_log('Database connection error: ' . $error->getMessage());
    http_response_code(500);
    exit('Database connection failed. Start MySQL in XAMPP and check config/database.php.');
}

return $pdo;
