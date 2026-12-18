<?php
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once 'db_connection.php';
require_once dirname(__DIR__) . '/app/premium_access.php';
require_once dirname(__DIR__) . '/app/stripe.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    izb_redirect('/subscribe');
}
izb_require_csrf($_POST['csrf_token'] ?? null);
if (izb_current_user_id() <= 0) {
    izb_redirect('/login?return_to=' . urlencode('/subscribe'));
}
$userId = izb_current_user_id();
$returnTo = izb_safe_return_path($_POST['return_to'] ?? '/', '/');
$errorTo = izb_safe_return_path($_POST['error_to'] ?? '/subscribe', '/subscribe');
$errorReturnTo = izb_safe_return_path($_POST['error_return_to'] ?? $returnTo, '/');

// Keep Stripe portal return URLs simple. Nested return_to values such as
// /profile?return_to=/questions can fight clean-URL redirects on some hosts.
if ($returnTo === '/profile' || str_starts_with($returnTo, '/profile?')) {
    $returnTo = '/profile';
}

$sub = izb_get_subscription($pdo, $userId);
if (!$sub || empty($sub['stripe_customer_id'])) {
    izb_redirect($errorTo . '?error=' . urlencode('Няма активен Stripe клиент.') . '&return_to=' . urlencode($errorReturnTo));
}
try {
    $session = izb_stripe_create_portal_session((string)$sub['stripe_customer_id'], izb_url($returnTo));
    header('Location: ' . $session['url']);
    exit;
} catch (Throwable $e) {
    izb_redirect($errorTo . '?error=' . urlencode($e->getMessage()) . '&return_to=' . urlencode($errorReturnTo));
}
