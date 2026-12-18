<?php
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once 'db_connection.php';
require_once dirname(__DIR__) . '/app/premium_access.php';
require_once dirname(__DIR__) . '/app/stripe.php';
require_once dirname(__DIR__) . '/app/user_schema.php';
require_once dirname(__DIR__) . '/app/account_deletion.php';

$payload = file_get_contents('php://input') ?: '';
$signature = $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '';
$secret = izb_stripe_webhook_secret();
if (!izb_stripe_verify_webhook($payload, $signature, $secret)) {
    http_response_code(400);
    echo 'Invalid signature';
    exit;
}

$event = json_decode($payload, true);
if (!is_array($event)) {
    http_response_code(400);
    echo 'Invalid payload';
    exit;
}

$type = (string)($event['type'] ?? '');
$eventId = (string)($event['id'] ?? '');
$eventCreated = izb_sql_datetime($event['created'] ?? time());
$object = $event['data']['object'] ?? [];

function izb_webhook_common_meta(string $eventId, string $type, ?string $eventCreated): array {
    return [
        'last_stripe_event_id' => $eventId ?: null,
        'last_stripe_event_type' => $type ?: null,
        'last_stripe_event_at' => $eventCreated,
    ];
}

function izb_webhook_find_user(PDO $pdo, array $criteria): int {
    izb_ensure_subscription_schema($pdo);
    $checks = [
        'stripe_subscription_id' => $criteria['subscription_id'] ?? '',
        'stripe_customer_id' => $criteria['customer_id'] ?? '',
        'checkout_session_id' => $criteria['checkout_session_id'] ?? '',
        'latest_invoice_id' => $criteria['invoice_id'] ?? '',
        'latest_charge_id' => $criteria['charge_id'] ?? '',
        'latest_payment_intent_id' => $criteria['payment_intent_id'] ?? '',
    ];
    foreach ($checks as $field => $value) {
        $value = trim((string)$value);
        if ($value === '') continue;
        $stmt = $pdo->prepare("SELECT user_id FROM user_subscriptions WHERE $field = ? LIMIT 1");
        $stmt->execute([$value]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) return (int)$row['user_id'];
    }
    return 0;
}

function izb_webhook_send_subscription_confirmation(PDO $pdo, int $userId, string $eventId): void {
    if ($userId <= 0) return;
    $sub = izb_get_subscription($pdo, $userId);
    if (!$sub || !empty($sub['subscription_confirmation_email_sent_at'])) return;

    $status = (string)($sub['status'] ?? '');
    $paymentStatus = (string)($sub['latest_payment_status'] ?? '');
    if (!in_array($status, ['active', 'trialing'], true) && $paymentStatus !== 'paid') return;

    $stmt = $pdo->prepare('SELECT email, username FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$user || empty($user['email'])) return;

    $loginUrl = izb_url('/login?return_to=' . urlencode('/questions'));
    try {
        if (izb_send_subscription_confirmation_email((string)$user['email'], (string)($user['username'] ?? ''), $loginUrl)) {
            izb_mark_subscription_confirmation_email_sent($pdo, $userId, $eventId ?: null);
        } else {
            error_log('Subscription confirmation email failed for user_id=' . $userId);
        }
    } catch (Throwable $e) {
        error_log('Subscription confirmation email error for user_id=' . $userId . ': ' . $e->getMessage());
    }
}
function izb_webhook_subscription_data(array $sub): array {
    return izb_subscription_data_from_stripe($sub);
}

try {
    izb_ensure_subscription_schema($pdo);

    if ($type === 'checkout.session.completed') {
        $userId = (int)($object['metadata']['user_id'] ?? 0);
        if ($userId > 0) {
            $subscriptionId = (string)($object['subscription'] ?? '');
            $customerId = (string)($object['customer'] ?? '');
            $meta = array_merge([
                'stripe_customer_id' => $customerId ?: null,
                'stripe_subscription_id' => $subscriptionId ?: null,
                'checkout_session_id' => (string)($object['id'] ?? ''),
            ], izb_webhook_common_meta($eventId, $type, $eventCreated));
            if ($subscriptionId !== '' || $customerId !== '') {
                izb_refresh_user_subscription_from_stripe($pdo, $userId, $customerId ?: null, $subscriptionId ?: null, $meta);
            } else {
                izb_upsert_subscription($pdo, $userId, array_merge($meta, [
                    'latest_payment_status' => (string)($object['payment_status'] ?? ''),
                ]));
            }
            izb_webhook_send_subscription_confirmation($pdo, $userId, $eventId);
        }
    } elseif ($type === 'checkout.session.expired') {
        $userId = (int)($object['metadata']['user_id'] ?? 0);
        if ($userId <= 0) {
            $userId = izb_webhook_find_user($pdo, ['checkout_session_id' => (string)($object['id'] ?? '')]);
        }
        if ($userId > 0) {
            $customerId = (string)($object['customer'] ?? '');
            $sessionId = (string)($object['id'] ?? '');
            $meta = izb_webhook_common_meta($eventId, $type, $eventCreated);
            $current = izb_get_subscription($pdo, $userId);

            // A Checkout Session can expire after the same customer has already paid through
            // another session/subscription. Never let an old expired session overwrite active
            // access; Stripe customer-wide subscription state is the source of truth.
            if ($customerId !== '') {
                try {
                    izb_refresh_user_subscription_from_stripe($pdo, $userId, $customerId, null, $meta);
                    $current = izb_get_subscription($pdo, $userId);
                } catch (Throwable $ignored) {
                    // If Stripe cannot be reached, fail safe: do not downgrade an already-active
                    // local subscription because of an expired checkout notification.
                }
            }

            if (izb_subscription_has_active_access($current)) {
                izb_upsert_subscription($pdo, $userId, $meta);
            } else {
                izb_upsert_subscription($pdo, $userId, array_merge([
                    'checkout_session_id' => $sessionId ?: null,
                    'stripe_customer_id' => $customerId ?: null,
                    'status' => 'incomplete_expired',
                    'latest_payment_status' => (string)($object['payment_status'] ?? 'expired'),
                    'access_revoked_reason' => null,
                ], $meta));
            }
        }
    } elseif (substr($type, 0, strlen('customer.subscription.')) === 'customer.subscription.') {
        $subscriptionId = (string)($object['id'] ?? '');
        $customerId = (string)($object['customer'] ?? '');
        $userId = (int)($object['metadata']['user_id'] ?? 0);
        if ($userId <= 0) {
            $userId = izb_webhook_find_user($pdo, ['subscription_id' => $subscriptionId, 'customer_id' => $customerId]);
        }
        if ($userId > 0 && $subscriptionId !== '') {
            izb_refresh_user_subscription_from_stripe($pdo, $userId, $customerId ?: null, $subscriptionId, izb_webhook_common_meta($eventId, $type, $eventCreated));
            if ($type === 'customer.subscription.deleted') {
                izb_complete_due_account_deletion_for_subscription($pdo, $userId, $subscriptionId);
            }
        }
    } elseif (in_array($type, ['invoice.payment_succeeded', 'invoice.paid', 'invoice.payment_failed'], true)) {
        $subscriptionId = (string)($object['subscription'] ?? '');
        $customerId = (string)($object['customer'] ?? '');
        $invoiceId = (string)($object['id'] ?? '');
        $paymentIntentId = (string)($object['payment_intent'] ?? '');
        $chargeId = (string)($object['charge'] ?? '');
        $userId = izb_webhook_find_user($pdo, [
            'subscription_id' => $subscriptionId,
            'customer_id' => $customerId,
            'invoice_id' => $invoiceId,
            'payment_intent_id' => $paymentIntentId,
            'charge_id' => $chargeId,
        ]);
        if ($userId > 0) {
            if ($subscriptionId !== '' || $customerId !== '') {
                try {
                    izb_refresh_user_subscription_from_stripe($pdo, $userId, $customerId ?: null, $subscriptionId ?: null, izb_webhook_common_meta($eventId, $type, $eventCreated));
                } catch (Throwable $ignored) {
                    $paymentStatus = $type === 'invoice.payment_failed' ? 'failed' : 'succeeded';
                    $update = [
                        'stripe_customer_id' => $customerId ?: null,
                        'stripe_subscription_id' => $subscriptionId ?: null,
                        'latest_invoice_id' => $invoiceId ?: null,
                        'latest_payment_intent_id' => $paymentIntentId ?: null,
                        'latest_charge_id' => $chargeId ?: null,
                        'latest_payment_status' => $paymentStatus,
                    ];
                    if ($subscriptionId !== '') {
                        $update['status'] = $type === 'invoice.payment_failed' ? 'past_due' : 'active';
                    }
                    izb_upsert_subscription($pdo, $userId, array_merge($update, izb_webhook_common_meta($eventId, $type, $eventCreated)));
                }
            } else {
                $paymentStatus = $type === 'invoice.payment_failed' ? 'failed' : 'succeeded';
                izb_upsert_subscription($pdo, $userId, array_merge([
                    'latest_invoice_id' => $invoiceId ?: null,
                    'latest_payment_intent_id' => $paymentIntentId ?: null,
                    'latest_charge_id' => $chargeId ?: null,
                    'latest_payment_status' => $paymentStatus,
                ], izb_webhook_common_meta($eventId, $type, $eventCreated)));
            }
        }
    } elseif (in_array($type, ['charge.refunded', 'charge.refund.updated', 'refund.created', 'refund.updated'], true)) {
        $isRefundObject = substr($type, 0, strlen('refund.')) === 'refund.';
        $chargeId = (string)($isRefundObject ? ($object['charge'] ?? '') : ($object['id'] ?? ''));
        $charge = null;

        // refund.* events contain the refund amount, not the original charge amount. Hydrate the
        // charge so partial refunds do not get mistaken for full refunds and so customer/invoice IDs
        // are available for customer-wide subscription refresh.
        if ($chargeId !== '') {
            try {
                $charge = $isRefundObject ? izb_stripe_retrieve_charge($chargeId) : $object;
            } catch (Throwable $ignored) {
                $charge = $isRefundObject ? null : $object;
            }
        }

        $customerId = (string)($object['customer'] ?? ($charge['customer'] ?? ''));
        $invoiceId = (string)($object['invoice'] ?? ($charge['invoice'] ?? ''));
        $paymentIntentId = (string)($object['payment_intent'] ?? ($charge['payment_intent'] ?? ''));
        $amount = (int)($charge['amount'] ?? ($isRefundObject ? 0 : ($object['amount'] ?? 0)));
        $amountRefunded = (int)($charge['amount_refunded'] ?? ($isRefundObject ? 0 : ($object['amount_refunded'] ?? 0)));
        $eventRefundAmount = (int)($object['amount'] ?? 0);
        $currency = (string)($object['currency'] ?? ($charge['currency'] ?? ''));
        $userId = izb_webhook_find_user($pdo, [
            'customer_id' => $customerId,
            'invoice_id' => $invoiceId,
            'payment_intent_id' => $paymentIntentId,
            'charge_id' => $chargeId,
        ]);
        if ($userId > 0) {
            $fullRefund = $amount > 0 && $amountRefunded >= $amount;
            $refreshed = null;
            if ($customerId !== '') {
                try {
                    $refreshed = izb_refresh_user_subscription_from_stripe($pdo, $userId, $customerId, null, izb_webhook_common_meta($eventId, $type, $eventCreated));
                } catch (Throwable $ignored) {
                    $refreshed = null;
                }
            }
            $current = $refreshed ? izb_get_subscription($pdo, $userId) : izb_get_subscription($pdo, $userId);

            // If the customer still has another active/trialing subscription after a full refund on
            // an older charge, leave the active subscription selected and do not mark access revoked.
            if ($fullRefund && izb_subscription_has_active_access($current)) {
                // Keep only event metadata on the currently selected active subscription.
                izb_upsert_subscription($pdo, $userId, izb_webhook_common_meta($eventId, $type, $eventCreated));
            } else {
                $update = [
                    'stripe_customer_id' => $customerId ?: null,
                    'latest_invoice_id' => $invoiceId ?: null,
                    'latest_payment_intent_id' => $paymentIntentId ?: null,
                    'latest_charge_id' => $chargeId ?: null,
                    'latest_payment_status' => $fullRefund ? 'refunded' : 'partially_refunded',
                    'refunded_at' => $eventCreated,
                    'refunded_amount' => max($amountRefunded, $eventRefundAmount, 0),
                    'refund_currency' => $currency ?: null,
                ];
                if ($fullRefund) {
                    $update['status'] = 'refunded';
                    $update['access_revoked_reason'] = 'refunded';
                }
                izb_upsert_subscription($pdo, $userId, array_merge($update, izb_webhook_common_meta($eventId, $type, $eventCreated)));
            }
        }
    } elseif (in_array($type, ['payment_intent.payment_failed', 'payment_intent.canceled', 'payment_intent.succeeded'], true)) {
        $paymentIntentId = (string)($object['id'] ?? '');
        $customerId = (string)($object['customer'] ?? '');
        $userId = izb_webhook_find_user($pdo, ['payment_intent_id' => $paymentIntentId, 'customer_id' => $customerId]);
        if ($userId > 0) {
            if ($customerId !== '') {
                try {
                    izb_refresh_user_subscription_from_stripe($pdo, $userId, $customerId, null, izb_webhook_common_meta($eventId, $type, $eventCreated));
                } catch (Throwable $ignored) {
                    $paymentStatus = $type === 'payment_intent.succeeded' ? 'succeeded' : (($type === 'payment_intent.canceled') ? 'canceled' : 'failed');
                    izb_upsert_subscription($pdo, $userId, array_merge([
                        'stripe_customer_id' => $customerId ?: null,
                        'latest_payment_intent_id' => $paymentIntentId ?: null,
                        'latest_payment_status' => $paymentStatus,
                    ], izb_webhook_common_meta($eventId, $type, $eventCreated)));
                }
            } else {
                $paymentStatus = $type === 'payment_intent.succeeded' ? 'succeeded' : (($type === 'payment_intent.canceled') ? 'canceled' : 'failed');
                izb_upsert_subscription($pdo, $userId, array_merge([
                    'latest_payment_intent_id' => $paymentIntentId ?: null,
                    'latest_payment_status' => $paymentStatus,
                ], izb_webhook_common_meta($eventId, $type, $eventCreated)));
            }
        }
    }

    http_response_code(200);
    echo 'ok';
} catch (Throwable $e) {
    error_log('Stripe webhook error: ' . $e->getMessage());
    http_response_code(500);
    echo 'Webhook error';
}
