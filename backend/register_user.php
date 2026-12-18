<?php
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once 'db_connection.php';
require_once dirname(__DIR__) . '/app/user_schema.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    izb_redirect('/register');
}

izb_require_csrf($_POST['csrf_token'] ?? null);

$username = trim((string)($_POST['username'] ?? ''));
$email = trim((string)($_POST['email'] ?? ''));
$password = (string)($_POST['password'] ?? '');
$confirmPassword = (string)($_POST['confirm_password'] ?? '');
$returnTo = izb_safe_return_path($_POST['return_to'] ?? '/', '/');
$remember = !empty($_POST['remember_me']);

if ($username === '' || mb_strlen($username) < 3 || mb_strlen($username) > 60) {
    izb_redirect('/register?error=username&return_to=' . urlencode($returnTo));
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    izb_redirect('/register?error=email&return_to=' . urlencode($returnTo));
}
if (strlen($password) < 8) {
    izb_redirect('/register?error=password&return_to=' . urlencode($returnTo));
}
if (!hash_equals($password, $confirmPassword)) {
    izb_redirect('/register?error=confirm&return_to=' . urlencode($returnTo));
}

// Email is the login identity and must be unique. The name/username is only a display name,
// so different users are allowed to have the same name.
$stmt = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
$stmt->execute([$email]);
if ($stmt->fetch()) {
    izb_redirect('/register?error=exists&return_to=' . urlencode($returnTo));
}

// Older database versions may still have a UNIQUE index on users.username. Drop only that old
// single-column unique index so people with the same name can create separate accounts.
izb_drop_unique_username_indexes($pdo);
izb_ensure_email_verification_columns($pdo);

$hash = password_hash($password, PASSWORD_DEFAULT);
$stmt = $pdo->prepare('INSERT INTO users (username, email, password, user_type) VALUES (?, ?, ?, ?)');
try {
    $stmt->execute([$username, $email, $hash, 'user']);
} catch (PDOException $e) {
    // Duplicate email race condition or a database that still has an old UNIQUE username index.
    if ($e->getCode() === '23000') {
        izb_redirect('/register?error=exists&return_to=' . urlencode($returnTo));
    }
    throw $e;
}

$newUserId = (int)$pdo->lastInsertId();
$emailSent = false;
try {
    $emailSent = izb_send_email_verification($pdo, $newUserId, $email, $username, $returnTo, $remember);
} catch (Throwable $e) {
    error_log('Email verification send error: ' . $e->getMessage());
}

$status = $emailSent ? 'verify_sent' : 'verify_send_failed';
izb_redirect('/register?status=' . $status . '&return_to=' . urlencode($returnTo));
