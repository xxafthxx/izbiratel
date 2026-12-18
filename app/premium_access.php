<?php
require_once __DIR__ . '/bootstrap.php';
require_once dirname(__DIR__) . '/backend/db_connection.php';


/**
 * All real polls can be voted on without an account or subscription.
 * The normal active/archive lifetime is enforced separately by poll.php and
 * backend/vote.php, so enabling guest voting does not reopen old polls.
 */
function izb_poll_allows_guest_voting(int $pollId): bool {
    return $pollId > 0;
}

/**
 * Legacy exception: poll 116 was intentionally made permanently public/open.
 * Keep this separate from guest voting so other archived polls stay closed.
 */
function izb_poll_is_permanently_public(int $pollId): bool {
    return $pollId === 116;
}

/**
 * Return a stable, anonymous browser identifier hash for guest voting.
 * The raw random token is stored only in an HttpOnly cookie; the database
 * receives only its SHA-256 hash.
 */
function izb_guest_voter_hash(bool $create = true): string {
    $cookieName = 'izbirai_guest_voter';
    $token = (string)($_COOKIE[$cookieName] ?? '');

    if (!preg_match('/^[a-f0-9]{64}$/i', $token)) {
        if (!$create) return '';
        $token = bin2hex(random_bytes(32));
        $_COOKIE[$cookieName] = $token;
        izb_set_app_cookie($cookieName, $token, time() + (60 * 60 * 24 * 365 * 2));
    }

    return hash('sha256', strtolower($token));
}

function izb_sql_datetime($ts): ?string {
    if ($ts === null || $ts === '' || $ts === false) return null;
    if (is_numeric($ts)) return gmdate('Y-m-d H:i:s', (int)$ts);
    return (string)$ts;
}

function izb_sub_valid_identifier(string $name): string {
    if (!preg_match('/^[A-Za-z0-9_]+$/', $name)) {
        throw new InvalidArgumentException('Invalid SQL identifier.');
    }
    return $name;
}

function izb_sub_column_exists(PDO $pdo, string $table, string $column): bool {
    $table = izb_sub_valid_identifier($table);
    $column = izb_sub_valid_identifier($column);
    $dbName = (string)$pdo->query('SELECT DATABASE()')->fetchColumn();
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?');
    $stmt->execute([$dbName, $table, $column]);
    return (int)$stmt->fetchColumn() > 0;
}

function izb_add_column_if_missing(PDO $pdo, string $table, string $column, string $definition): void {
    $table = izb_sub_valid_identifier($table);
    $column = izb_sub_valid_identifier($column);
    if (!izb_sub_column_exists($pdo, $table, $column)) {
        $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
    }
}


function izb_sub_column_is_nullable(PDO $pdo, string $table, string $column): bool {
    $table = izb_sub_valid_identifier($table);
    $column = izb_sub_valid_identifier($column);
    $dbName = (string)$pdo->query('SELECT DATABASE()')->fetchColumn();
    $stmt = $pdo->prepare('SELECT IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 1');
    $stmt->execute([$dbName, $table, $column]);
    return strtoupper((string)$stmt->fetchColumn()) === 'YES';
}

function izb_sub_index_exists(PDO $pdo, string $table, string $index): bool {
    $table = izb_sub_valid_identifier($table);
    $index = izb_sub_valid_identifier($index);
    $dbName = (string)$pdo->query('SELECT DATABASE()')->fetchColumn();
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND INDEX_NAME = ?');
    $stmt->execute([$dbName, $table, $index]);
    return (int)$stmt->fetchColumn() > 0;
}

function izb_add_index_if_missing(PDO $pdo, string $table, string $index, string $definition): void {
    $table = izb_sub_valid_identifier($table);
    $index = izb_sub_valid_identifier($index);
    if (!izb_sub_index_exists($pdo, $table, $index)) {
        $pdo->exec("ALTER TABLE `$table` ADD $definition");
    }
}

function izb_ensure_subscription_schema(PDO $pdo): void {
    static $done = false;
    if ($done) return;
    $done = true;

    $pdo->exec("CREATE TABLE IF NOT EXISTS user_subscriptions (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        stripe_customer_id VARCHAR(255) DEFAULT NULL,
        stripe_subscription_id VARCHAR(255) DEFAULT NULL,
        stripe_price_id VARCHAR(255) DEFAULT NULL,
        status VARCHAR(50) NOT NULL DEFAULT 'inactive',
        current_period_end DATETIME NULL,
        checkout_session_id VARCHAR(255) DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_user_subscriptions_user (user_id),
        KEY idx_user_subscriptions_status (status),
        KEY idx_user_subscriptions_customer (stripe_customer_id),
        KEY idx_user_subscriptions_subscription (stripe_subscription_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $extra = [
        'stripe_unit_amount' => "BIGINT UNSIGNED NULL AFTER stripe_price_id",
        'stripe_currency' => "VARCHAR(12) NULL AFTER stripe_unit_amount",
        'stripe_interval' => "VARCHAR(24) NULL AFTER stripe_currency",
        'stripe_interval_count' => "INT UNSIGNED NULL AFTER stripe_interval",
        'cancel_at_period_end' => "TINYINT(1) NOT NULL DEFAULT 0 AFTER current_period_end",
        'cancel_at' => "DATETIME NULL AFTER cancel_at_period_end",
        'canceled_at' => "DATETIME NULL AFTER cancel_at",
        'ended_at' => "DATETIME NULL AFTER canceled_at",
        'trial_end' => "DATETIME NULL AFTER ended_at",
        'latest_invoice_id' => "VARCHAR(255) DEFAULT NULL AFTER trial_end",
        'latest_payment_intent_id' => "VARCHAR(255) DEFAULT NULL AFTER latest_invoice_id",
        'latest_charge_id' => "VARCHAR(255) DEFAULT NULL AFTER latest_payment_intent_id",
        'latest_payment_status' => "VARCHAR(80) DEFAULT NULL AFTER latest_charge_id",
        'refunded_at' => "DATETIME NULL AFTER latest_payment_status",
        'refunded_amount' => "INT UNSIGNED NOT NULL DEFAULT 0 AFTER refunded_at",
        'refund_currency' => "VARCHAR(10) DEFAULT NULL AFTER refunded_amount",
        'access_revoked_reason' => "VARCHAR(100) DEFAULT NULL AFTER refund_currency",
        'last_stripe_event_id' => "VARCHAR(255) DEFAULT NULL AFTER access_revoked_reason",
        'last_stripe_event_type' => "VARCHAR(120) DEFAULT NULL AFTER last_stripe_event_id",
        'last_stripe_event_at' => "DATETIME NULL AFTER last_stripe_event_type",
        'subscription_confirmation_email_sent_at' => "DATETIME NULL AFTER last_stripe_event_at",
        'subscription_confirmation_email_event_id' => "VARCHAR(255) DEFAULT NULL AFTER subscription_confirmation_email_sent_at",
    ];
    foreach ($extra as $column => $definition) {
        izb_add_column_if_missing($pdo, 'user_subscriptions', $column, $definition);
    }
    izb_add_index_if_missing($pdo, 'user_subscriptions', 'idx_user_subscriptions_invoice', 'KEY idx_user_subscriptions_invoice (latest_invoice_id)');
    izb_add_index_if_missing($pdo, 'user_subscriptions', 'idx_user_subscriptions_charge', 'KEY idx_user_subscriptions_charge (latest_charge_id)');

    $pdo->exec("CREATE TABLE IF NOT EXISTS poll_votes (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        poll_id INT NOT NULL,
        user_id INT NULL,
        voter_token_hash CHAR(64) DEFAULT NULL,
        answer_id INT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_poll_user_vote (poll_id, user_id),
        UNIQUE KEY uniq_poll_guest_vote (poll_id, voter_token_hash),
        KEY idx_poll_votes_poll (poll_id),
        KEY idx_poll_votes_answer (answer_id),
        KEY idx_poll_votes_user (user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // Existing installations originally required user_id for every vote.
    // Anonymous votes use voter_token_hash instead, so user_id must be nullable.
    izb_add_column_if_missing($pdo, 'poll_votes', 'voter_token_hash', 'CHAR(64) DEFAULT NULL AFTER user_id');
    if (!izb_sub_column_is_nullable($pdo, 'poll_votes', 'user_id')) {
        $pdo->exec('ALTER TABLE poll_votes MODIFY COLUMN user_id INT NULL');
    }
    izb_add_index_if_missing($pdo, 'poll_votes', 'uniq_poll_guest_vote', 'UNIQUE KEY uniq_poll_guest_vote (poll_id, voter_token_hash)');
}

function izb_get_subscription(PDO $pdo, int $userId): ?array {
    if ($userId <= 0) return null;
    izb_ensure_subscription_schema($pdo);
    $stmt = $pdo->prepare('SELECT * FROM user_subscriptions WHERE user_id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

function izb_subscription_has_active_access(?array $sub): bool {
    if (!$sub) return false;
    $status = (string)($sub['status'] ?? 'inactive');
    $revoked = (string)($sub['access_revoked_reason'] ?? '');
    if ($revoked === 'refunded' || $revoked === 'disputed') return false;
    if (in_array($status, ['active', 'trialing'], true)) return true;
    if ($status === 'past_due') return false;
    return false;
}

function izb_stripe_value_id($value): ?string {
    if (is_array($value)) {
        $id = trim((string)($value['id'] ?? ''));
        return $id !== '' ? $id : null;
    }
    $id = trim((string)($value ?? ''));
    return $id !== '' ? $id : null;
}

function izb_subscription_data_from_stripe(array $sub): array {
    $latestInvoice = $sub['latest_invoice'] ?? null;
    $paymentIntent = is_array($latestInvoice) ? ($latestInvoice['payment_intent'] ?? null) : null;
    $charge = is_array($latestInvoice) ? ($latestInvoice['charge'] ?? null) : null;
    $invoiceStatus = is_array($latestInvoice) ? trim((string)($latestInvoice['status'] ?? '')) : '';
    $price = $sub['items']['data'][0]['price'] ?? null;
    $priceData = is_array($price) ? $price : [];
    $recurring = is_array($priceData['recurring'] ?? null) ? $priceData['recurring'] : [];

    return [
        'stripe_customer_id' => izb_stripe_value_id($sub['customer'] ?? null),
        'stripe_subscription_id' => izb_stripe_value_id($sub['id'] ?? null),
        'stripe_price_id' => izb_stripe_value_id($price),
        'stripe_unit_amount' => isset($priceData['unit_amount']) && is_numeric($priceData['unit_amount']) ? (int)$priceData['unit_amount'] : null,
        'stripe_currency' => !empty($priceData['currency']) ? strtolower((string)$priceData['currency']) : null,
        'stripe_interval' => !empty($recurring['interval']) ? strtolower((string)$recurring['interval']) : null,
        'stripe_interval_count' => isset($recurring['interval_count']) ? (int)$recurring['interval_count'] : null,
        'status' => (string)($sub['status'] ?? 'inactive'),
        'current_period_end' => izb_sql_datetime($sub['current_period_end'] ?? null),
        'cancel_at_period_end' => !empty($sub['cancel_at_period_end']) ? 1 : 0,
        'cancel_at' => izb_sql_datetime($sub['cancel_at'] ?? null),
        'canceled_at' => izb_sql_datetime($sub['canceled_at'] ?? null),
        'ended_at' => izb_sql_datetime($sub['ended_at'] ?? null),
        'trial_end' => izb_sql_datetime($sub['trial_end'] ?? null),
        'latest_invoice_id' => izb_stripe_value_id($latestInvoice),
        'latest_payment_intent_id' => izb_stripe_value_id($paymentIntent),
        'latest_charge_id' => izb_stripe_value_id($charge),
        'latest_payment_status' => $invoiceStatus !== '' ? $invoiceStatus : null,
        // A newly selected live Stripe subscription must clear revoke/refund flags from an older row.
        'refunded_at' => null,
        'refunded_amount' => 0,
        'refund_currency' => null,
        'access_revoked_reason' => null,
    ];
}

function izb_subscription_choice_score(array $sub): array {
    $status = (string)($sub['status'] ?? '');
    $cancelAtPeriodEnd = !empty($sub['cancel_at_period_end']);
    $endedAt = (int)($sub['ended_at'] ?? 0);
    $periodEnd = (int)($sub['current_period_end'] ?? 0);
    $created = (int)($sub['created'] ?? 0);

    if (in_array($status, ['active', 'trialing'], true) && !$cancelAtPeriodEnd) $bucket = 0;
    elseif (in_array($status, ['active', 'trialing'], true)) $bucket = 1;
    elseif ($status === 'past_due') $bucket = 2;
    elseif (in_array($status, ['incomplete', 'unpaid'], true)) $bucket = 3;
    elseif ($status === 'canceled' || $status === 'cancelled') $bucket = 4;
    else $bucket = 5;

    return [$bucket, -max($periodEnd, $endedAt, $created)];
}

function izb_choose_best_stripe_subscription(array $subscriptions): ?array {
    $valid = array_values(array_filter($subscriptions, 'is_array'));
    if (!$valid) return null;
    usort($valid, function (array $a, array $b): int {
        return izb_subscription_choice_score($a) <=> izb_subscription_choice_score($b);
    });
    return $valid[0] ?? null;
}

function izb_refresh_user_subscription_from_stripe(PDO $pdo, int $userId, ?string $customerId = null, ?string $subscriptionId = null, array $meta = []): ?array {
    if ($userId <= 0) return null;
    require_once __DIR__ . '/stripe.php';
    izb_ensure_subscription_schema($pdo);

    $existing = izb_get_subscription($pdo, $userId) ?: [];
    $customerId = trim((string)($customerId ?: ($existing['stripe_customer_id'] ?? '')));
    $subscriptionId = trim((string)($subscriptionId ?: ($existing['stripe_subscription_id'] ?? '')));

    $fallbackSub = null;
    if ($customerId === '' && $subscriptionId !== '') {
        $fallbackSub = izb_stripe_retrieve_subscription($subscriptionId);
        $customerId = (string)(izb_stripe_value_id($fallbackSub['customer'] ?? null) ?: '');
    }

    $bestSub = null;
    if ($customerId !== '') {
        $bestSub = izb_choose_best_stripe_subscription(izb_stripe_list_customer_subscriptions($customerId, 'all', 100));
    }
    if (!$bestSub && $fallbackSub) {
        $bestSub = $fallbackSub;
    } elseif (!$bestSub && $subscriptionId !== '') {
        $bestSub = izb_stripe_retrieve_subscription($subscriptionId);
    }

    if ($bestSub) {
        $data = array_merge(izb_subscription_data_from_stripe($bestSub), $meta);
        if (empty($data['stripe_customer_id']) && $customerId !== '') $data['stripe_customer_id'] = $customerId;
        izb_upsert_subscription($pdo, $userId, $data);
        return $data;
    }

    if ($customerId !== '') {
        $data = array_merge([
            'stripe_customer_id' => $customerId,
            'status' => 'inactive',
            'access_revoked_reason' => null,
        ], $meta);
        izb_upsert_subscription($pdo, $userId, $data);
        return $data;
    }

    return null;
}

function izb_user_has_premium(PDO $pdo, int $userId): bool {
    if ($userId <= 0) return false;
    if (izb_is_admin()) return true;
    return izb_subscription_has_active_access(izb_get_subscription($pdo, $userId));
}

function izb_upsert_subscription(PDO $pdo, int $userId, array $data): void {
    izb_ensure_subscription_schema($pdo);
    $existing = izb_get_subscription($pdo, $userId);
    $defaults = [
        'stripe_customer_id' => null,
        'stripe_subscription_id' => null,
        'stripe_price_id' => null,
        'stripe_unit_amount' => null,
        'stripe_currency' => null,
        'stripe_interval' => null,
        'stripe_interval_count' => null,
        'status' => 'inactive',
        'current_period_end' => null,
        'checkout_session_id' => null,
        'cancel_at_period_end' => 0,
        'cancel_at' => null,
        'canceled_at' => null,
        'ended_at' => null,
        'trial_end' => null,
        'latest_invoice_id' => null,
        'latest_payment_intent_id' => null,
        'latest_charge_id' => null,
        'latest_payment_status' => null,
        'refunded_at' => null,
        'refunded_amount' => 0,
        'refund_currency' => null,
        'access_revoked_reason' => null,
        'last_stripe_event_id' => null,
        'last_stripe_event_type' => null,
        'last_stripe_event_at' => null,
        'subscription_confirmation_email_sent_at' => null,
        'subscription_confirmation_email_event_id' => null,
    ];
    $merged = array_merge($defaults, $existing ?: [], $data);

    $fields = array_keys($defaults);
    if ($existing) {
        $set = implode(', ', array_map(fn($f) => "$f = ?", $fields));
        $stmt = $pdo->prepare("UPDATE user_subscriptions SET $set WHERE user_id = ?");
        $values = array_map(fn($f) => $merged[$f], $fields);
        $values[] = $userId;
        $stmt->execute($values);
    } else {
        $columns = 'user_id, ' . implode(', ', $fields);
        $placeholders = implode(', ', array_fill(0, count($fields) + 1, '?'));
        $stmt = $pdo->prepare("INSERT INTO user_subscriptions ($columns) VALUES ($placeholders)");
        $values = [$userId];
        foreach ($fields as $f) $values[] = $merged[$f];
        $stmt->execute($values);
    }
}

function izb_mark_subscription_confirmation_email_sent(PDO $pdo, int $userId, ?string $eventId = null): void {
    if ($userId <= 0) return;
    izb_ensure_subscription_schema($pdo);
    $stmt = $pdo->prepare('UPDATE user_subscriptions SET subscription_confirmation_email_sent_at = NOW(), subscription_confirmation_email_event_id = ? WHERE user_id = ? AND subscription_confirmation_email_sent_at IS NULL');
    $stmt->execute([$eventId, $userId]);
}
function izb_subscription_display(array $sub = null): array {
    if (!$sub) {
        return ['label' => 'Няма абонамент', 'class' => 'neutral', 'message' => 'Все още няма активиран абонамент към този профил.'];
    }
    $status = (string)($sub['status'] ?? 'inactive');
    $cancelAtPeriodEnd = !empty($sub['cancel_at_period_end']);
    $periodEnd = $sub['current_period_end'] ?? null;
    $revoked = (string)($sub['access_revoked_reason'] ?? '');
    $payment = (string)($sub['latest_payment_status'] ?? '');

    if ($revoked === 'refunded') {
        return ['label' => 'Възстановено плащане', 'class' => 'danger', 'message' => 'Плащането е refund-нато през Stripe. Достъпът е спрян.'];
    }
    if ($status === 'active' && $cancelAtPeriodEnd) {
        return ['label' => 'Отказан, активен до края на периода', 'class' => 'warning', 'message' => $periodEnd ? 'Абонаментът е отказан, но остава активен до ' . $periodEnd . '.' : 'Абонаментът е отказан, но остава активен до края на вече платения период.'];
    }
    if ($status === 'trialing') return ['label' => 'Пробен период', 'class' => 'success', 'message' => 'Абонаментът е в пробен период и достъпът е активен.'];
    if ($status === 'active') return ['label' => 'Активен абонамент', 'class' => 'success', 'message' => $periodEnd ? 'Достъпът е активен до ' . $periodEnd . '.' : 'Достъпът е активен.'];
    if ($status === 'past_due') return ['label' => 'Просрочено плащане', 'class' => 'warning', 'message' => 'Stripe отчита проблем с последното плащане. Проверете метода на плащане.'];
    if ($status === 'unpaid') return ['label' => 'Неплатен абонамент', 'class' => 'danger', 'message' => 'Абонаментът е маркиран като неплатен в Stripe.'];
    if ($status === 'canceled' || $status === 'cancelled') return ['label' => 'Отказан абонамент', 'class' => 'danger', 'message' => 'Абонаментът е прекратен в Stripe.'];
    if ($status === 'incomplete') return ['label' => 'Незавършено плащане', 'class' => 'warning', 'message' => 'Плащането не е завършено.'];
    if ($status === 'incomplete_expired') return ['label' => 'Изтекла сесия за плащане', 'class' => 'danger', 'message' => 'Сесията за плащане е изтекла преди успешно плащане.'];
    if ($payment === 'failed') return ['label' => 'Неуспешно плащане', 'class' => 'danger', 'message' => 'Последният опит за плащане е неуспешен.'];
    return ['label' => 'Няма активен абонамент', 'class' => 'neutral', 'message' => 'Текущ статус в Stripe: ' . ($status ?: 'inactive') . '.'];
}
