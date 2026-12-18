<?php
require_once __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/backend/db_connection.php';
require_once __DIR__ . '/app/user_schema.php';

$returnTo = izb_safe_return_path($_GET['return_to'] ?? '/', '/');
$token = trim((string)($_GET['token'] ?? ''));
$remember = !empty($_GET['remember']);

izb_ensure_email_verification_columns($pdo);

if ($token === '' || !preg_match('/^[a-f0-9]{64}$/i', $token)) {
    izb_redirect('/login?error=verification_invalid&return_to=' . urlencode($returnTo));
}

$hash = hash('sha256', $token);
$stmt = $pdo->prepare('SELECT id, username, email, user_type, avatar_url, email_verified_at FROM users WHERE email_verification_token_hash = ? LIMIT 1');
$stmt->execute([$hash]);
$user = $stmt->fetch();

if (!$user) {
    izb_redirect('/login?error=verification_invalid&return_to=' . urlencode($returnTo));
}

$pdo->prepare('UPDATE users SET email_verified_at = COALESCE(email_verified_at, NOW()), email_verification_token_hash = NULL WHERE id = ?')->execute([(int)$user['id']]);

izb_set_login_session_from_user($user);
izb_remember_user($pdo, (int)$user['id'], $remember);

$target = $returnTo !== '/' ? $returnTo : '/questions';
$separator = strpos($target, '?') !== false ? '&' : '?';
izb_redirect($target . $separator . 'email_verified=1');
