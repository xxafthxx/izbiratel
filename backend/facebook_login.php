<?php
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/facebook_auth.php';

$returnTo = izb_safe_return_path($_GET['return_to'] ?? '/', '/');
if (!izb_facebook_is_configured()) {
    izb_redirect('/login?error=facebook_not_configured&return_to=' . urlencode($returnTo));
}

try {
    header('Location: ' . izb_facebook_authorize_url($returnTo));
    exit;
} catch (Throwable $e) {
    izb_redirect('/login?error=facebook_auth&return_to=' . urlencode($returnTo));
}
