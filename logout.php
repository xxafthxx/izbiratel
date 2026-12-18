<?php
require_once __DIR__ . '/app/bootstrap.php';
izb_clear_remember_me_cookie();
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
}
session_destroy();
izb_redirect('/');
