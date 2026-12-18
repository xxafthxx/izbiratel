<?php
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/user_schema.php';
require_once dirname(__DIR__) . '/app/google_auth.php';

$returnTo = izb_safe_return_path($_SESSION['google_oauth_return_to'] ?? '/', '/');
$expectedState = (string)($_SESSION['google_oauth_state'] ?? '');
$state = (string)($_GET['state'] ?? '');
$code = (string)($_GET['code'] ?? '');
$error = (string)($_GET['error'] ?? '');

unset($_SESSION['google_oauth_state'], $_SESSION['google_oauth_return_to']);

if ($error !== '') {
    izb_redirect('/login?error=google_cancelled&return_to=' . urlencode($returnTo));
}
if ($expectedState === '' || $state === '' || !hash_equals($expectedState, $state)) {
    izb_redirect('/login?error=google_state&return_to=' . urlencode($returnTo));
}
if ($code === '') {
    izb_redirect('/login?error=google_code&return_to=' . urlencode($returnTo));
}

try {
    $tokens = izb_google_exchange_code($code);
    $accessToken = (string)($tokens['access_token'] ?? '');
    if ($accessToken === '') {
        throw new RuntimeException('Липсва access token от Google.');
    }
    $profile = izb_google_userinfo($accessToken);
    $user = izb_find_or_create_google_user($pdo, $profile);
    if (!$user) {
        throw new RuntimeException('Неуспешно създаване или вход в профила.');
    }
    izb_login_session_from_user($user);
    izb_redirect($returnTo);
} catch (Throwable $e) {
    error_log('Google login error: ' . $e->getMessage());
    izb_redirect('/login?error=google_auth&google_detail=' . urlencode($e->getMessage()) . '&return_to=' . urlencode($returnTo));
}
