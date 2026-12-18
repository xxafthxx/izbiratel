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
$stmt = $pdo->prepare('SELECT id, username, email, user_type FROM users WHERE id = ? LIMIT 1');
$stmt->execute([$userId]);
$user = $stmt->fetch();
if (!$user) {
    http_response_code(403);
    exit('Потребителят не е намерен.');
}
if (($user['user_type'] ?? '') === 'admin') {
    $returnTo = izb_safe_return_path($_POST['return_to'] ?? '/', '/');
    izb_redirect($returnTo);
}
$returnTo = izb_safe_return_path($_POST['return_to'] ?? '/', '/');

izb_ensure_subscription_schema($pdo);
$current = izb_get_subscription($pdo, $userId);
if ($current && izb_subscription_has_active_access($current)) {
    izb_redirect($returnTo);
}

try {
    $customer = izb_stripe_find_or_create_customer((string)$user['email'], (string)($user['username'] ?? ''), ['user_id' => $userId]);

    // Production guard: if Stripe already has an active/trialing subscription for this customer,
    // sync it locally and do not create a second checkout subscription.
    izb_refresh_user_subscription_from_stripe($pdo, $userId, (string)$customer['id'], $current['stripe_subscription_id'] ?? null, [
        'last_stripe_event_type' => 'checkout.preflight_refresh',
        'last_stripe_event_at' => gmdate('Y-m-d H:i:s'),
    ]);
    $current = izb_get_subscription($pdo, $userId);
    if ($current && izb_subscription_has_active_access($current)) {
        izb_redirect($returnTo);
    }

    $successUrl = izb_url('/stripe_success?session_id={CHECKOUT_SESSION_ID}&return_to=' . urlencode($returnTo));
    $cancelUrl = izb_url('/stripe_cancel?return_to=' . urlencode($returnTo));
    $session = izb_stripe_create_checkout_session([
        'user_id' => $userId,
        'customer_id' => (string)$customer['id'],
        'success_url' => $successUrl,
        'cancel_url' => $cancelUrl,
        'return_to' => $returnTo,
        'price_id' => izb_stripe_price_id(),
    ]);

    izb_upsert_subscription($pdo, $userId, [
        'stripe_customer_id' => (string)$customer['id'],
        'checkout_session_id' => (string)($session['id'] ?? ''),
        'stripe_price_id' => izb_stripe_price_id() ?: ($current['stripe_price_id'] ?? null),
        'status' => $current['status'] ?? 'inactive',
    ]);

    header('Location: ' . $session['url']);
    exit;
} catch (Throwable $e) {
    izb_redirect('/subscribe?error=' . urlencode($e->getMessage()) . '&return_to=' . urlencode($returnTo));
}
