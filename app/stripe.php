<?php
require_once __DIR__ . '/bootstrap.php';

function izb_stripe_secret_key(): string {
    return (string)izb_env('STRIPE_SECRET_KEY', '');
}
function izb_stripe_publishable_key(): string {
    return (string)izb_env('STRIPE_PUBLISHABLE_KEY', '');
}
function izb_stripe_webhook_secret(): string {
    return (string)izb_env('STRIPE_WEBHOOK_SECRET', '');
}
function izb_stripe_price_id(): string {
    $id = trim((string)izb_env('STRIPE_PRICE_ID', ''));
    return str_starts_with($id, 'price_') ? $id : '';
}

function izb_stripe_request(string $method, string $path, array $params = []): array {
    $key = izb_stripe_secret_key();
    if ($key === '') {
        throw new RuntimeException('Stripe secret key is missing.');
    }
    $ch = curl_init();
    $url = 'https://api.stripe.com/v1/' . ltrim($path, '/');
    if ($method === 'GET' && $params) {
        $url .= '?' . http_build_query($params);
    }
    curl_setopt_array($ch, [
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 45,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $key,
            'Content-Type: application/x-www-form-urlencoded',
        ],
    ]);
    if ($method !== 'GET') {
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
    }
    $body = curl_exec($ch);
    if ($body === false) {
        $err = curl_error($ch);
        curl_close($ch);
        throw new RuntimeException('Stripe connection failed: ' . $err);
    }
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $json = json_decode($body, true);
    if ($code >= 400) {
        $msg = $json['error']['message'] ?? ('Stripe request failed with HTTP ' . $code);
        throw new RuntimeException($msg);
    }
    if (!is_array($json)) {
        throw new RuntimeException('Invalid Stripe response.');
    }
    return $json;
}

function izb_stripe_find_or_create_customer(string $email, string $name = '', array $metadata = []): array {
    $found = izb_stripe_request('GET', 'customers', ['email' => $email, 'limit' => 1]);
    if (!empty($found['data'][0])) return $found['data'][0];
    $params = ['email' => $email];
    if ($name !== '') $params['name'] = $name;
    foreach ($metadata as $k => $v) $params['metadata[' . $k . ']'] = (string)$v;
    return izb_stripe_request('POST', 'customers', $params);
}

function izb_stripe_create_checkout_session(array $args): array {
    $params = [
        'mode' => 'subscription',
        'success_url' => $args['success_url'],
        'cancel_url' => $args['cancel_url'],
        'customer' => $args['customer_id'],
        'allow_promotion_codes' => 'true',
        'billing_address_collection' => 'auto',
        'metadata[user_id]' => (string)$args['user_id'],
        'metadata[return_to]' => (string)$args['return_to'],
        'subscription_data[metadata][user_id]' => (string)$args['user_id'],
        'subscription_data[metadata][return_to]' => (string)$args['return_to'],
    ];
    // New subscriptions are charged a fixed final total of €6.00 per month.
    // Inline price_data prevents an older STRIPE_PRICE_ID from overriding the current website price.
    $params["line_items[0][price_data][currency]"] = "eur";
    $params["line_items[0][price_data][unit_amount]"] = 600;
    $params["line_items[0][price_data][product_data][name]"] = "ИзбирателБГ абонамент";
    $params["line_items[0][price_data][recurring][interval]"] = "month";
    $params["line_items[0][quantity]"] = 1;
    return izb_stripe_request('POST', 'checkout/sessions', $params);
}

function izb_stripe_create_portal_session(string $customerId, string $returnUrl): array {
    return izb_stripe_request('POST', 'billing_portal/sessions', [
        'customer' => $customerId,
        'return_url' => $returnUrl,
    ]);
}

function izb_stripe_retrieve_subscription(string $subscriptionId): array {
    return izb_stripe_request('GET', 'subscriptions/' . rawurlencode($subscriptionId));
}

function izb_stripe_retrieve_price(string $priceId): array {
    if (!str_starts_with($priceId, 'price_')) {
        throw new InvalidArgumentException('Invalid Stripe price ID.');
    }
    return izb_stripe_request('GET', 'prices/' . rawurlencode($priceId));
}


function izb_stripe_retrieve_charge(string $chargeId): array {
    return izb_stripe_request('GET', 'charges/' . rawurlencode($chargeId));
}

function izb_stripe_list_customer_subscriptions(string $customerId, string $status = 'all', int $limit = 100): array {
    $customerId = trim($customerId);
    if ($customerId === '') return [];
    $limit = max(1, min(100, $limit));
    $res = izb_stripe_request('GET', 'subscriptions', [
        'customer' => $customerId,
        'status' => $status,
        'limit' => $limit,
        'expand[0]' => 'data.latest_invoice',
    ]);
    return is_array($res['data'] ?? null) ? $res['data'] : [];
}

function izb_stripe_cancel_subscription_at_period_end(string $subscriptionId, array $metadata = []): array {
    $params = ['cancel_at_period_end' => 'true'];
    foreach ($metadata as $k => $v) {
        $params['metadata[' . $k . ']'] = (string)$v;
    }
    return izb_stripe_request('POST', 'subscriptions/' . rawurlencode($subscriptionId), $params);
}

function izb_stripe_retrieve_checkout_session(string $sessionId): array {
    return izb_stripe_request('GET', 'checkout/sessions/' . rawurlencode($sessionId), [
        'expand[0]' => 'subscription',
    ]);
}


function izb_stripe_verify_webhook(string $payload, string $signature, string $secret): bool {
    if ($secret === '' || $signature === '') return false;
    $parts = [];
    foreach (explode(',', $signature) as $item) {
        [$k, $v] = array_pad(explode('=', trim($item), 2), 2, null);
        if ($k && $v) $parts[$k][] = $v;
    }
    $timestamp = $parts['t'][0] ?? null;
    $signatures = $parts['v1'] ?? [];
    if (!$timestamp || !$signatures) return false;
    if (abs(time() - (int)$timestamp) > 300) return false;
    $signedPayload = $timestamp . '.' . $payload;
    $expected = hash_hmac('sha256', $signedPayload, $secret);
    foreach ($signatures as $sig) {
        if (hash_equals($expected, $sig)) return true;
    }
    return false;
}
