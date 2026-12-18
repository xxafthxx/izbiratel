<?php
require_once dirname(__DIR__) . '/app/bootstrap.php';

$host = (string)izb_env('DB_HOST', 'localhost');
$dbname = (string)izb_env('DB_NAME', '');
$username = (string)izb_env('DB_USER', '');
$password = (string)izb_env('DB_PASS', '');

try {
    $pdo = new PDO(
        "mysql:host={$host};dbname={$dbname};charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
} catch (PDOException $e) {
    http_response_code(500);
    exit('Database connection failed.');
}
