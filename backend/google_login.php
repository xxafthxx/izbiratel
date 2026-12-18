<?php
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/google_auth.php';
$returnTo = izb_safe_return_path($_GET['return_to'] ?? '/', '/');
if (!izb_google_is_configured()) izb_redirect('/login?error=google_not_configured&return_to=' . urlencode($returnTo));
try { header('Location: ' . izb_google_authorize_url($returnTo)); exit; } catch (Throwable $e) { izb_redirect('/login?error=google_auth&return_to=' . urlencode($returnTo)); }
