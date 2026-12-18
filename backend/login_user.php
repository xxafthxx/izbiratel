<?php
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once 'db_connection.php';
require_once dirname(__DIR__) . '/app/user_schema.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    izb_redirect('/login');
}

izb_require_csrf($_POST['csrf_token'] ?? null);

$email = trim((string)($_POST['email'] ?? ''));
$password = (string)($_POST['password'] ?? '');
$returnTo = izb_safe_return_path($_POST['return_to'] ?? '/', '/');
$remember = !empty($_POST['remember_me']);

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
    izb_redirect('/login?error=invalid&return_to=' . urlencode($returnTo));
}

izb_ensure_email_verification_columns($pdo);
$stmt = $pdo->prepare('SELECT id, username, email, password, user_type, avatar_url, email_verified_at FROM users WHERE email = ? LIMIT 1');
$stmt->execute([$email]);
$user = $stmt->fetch();

if (!$user || !password_verify($password, (string)$user['password'])) {
    izb_redirect('/login?error=credentials&return_to=' . urlencode($returnTo));
}

if (empty($user['email_verified_at'])) {
    try {
        izb_send_email_verification($pdo, (int)$user['id'], (string)$user['email'], (string)($user['username'] ?? ''), $returnTo, $remember);
    } catch (Throwable $e) {
        error_log('Email verification resend error: ' . $e->getMessage());
    }
    izb_redirect('/login?error=unverified&return_to=' . urlencode($returnTo));
}

izb_set_login_session_from_user($user);
izb_remember_user($pdo, (int)$user['id'], $remember);

izb_redirect($returnTo ?: '/');
