<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/user_schema.php';
require_once __DIR__ . '/premium_access.php';
require_once __DIR__ . '/stripe.php';

function izb_account_deletion_table_exists(PDO $pdo, string $table): bool {
    if (!preg_match('/^[A-Za-z0-9_]+$/', $table)) return false;
    $dbName = (string)$pdo->query('SELECT DATABASE()')->fetchColumn();
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?');
    $stmt->execute([$dbName, $table]);
    return (int)$stmt->fetchColumn() > 0;
}

function izb_ensure_account_deletion_schema(PDO $pdo): void {
    static $done = false;
    if ($done) return;
    $done = true;

    $columns = [
        'account_deletion_requested_at' => 'DATETIME NULL DEFAULT NULL',
        'account_delete_after' => 'DATETIME NULL DEFAULT NULL',
        'account_deletion_stripe_subscription_id' => 'VARCHAR(255) NULL DEFAULT NULL',
    ];
    foreach ($columns as $column => $definition) {
        if (!izb_column_exists($pdo, 'users', $column)) {
            $pdo->exec('ALTER TABLE users ADD COLUMN ' . izb_quote_mysql_identifier($column) . ' ' . $definition);
        }
    }
}

function izb_subscription_data_from_stripe_response(array $sub): array {
    return [
        'stripe_customer_id' => !empty($sub['customer']) ? (string)$sub['customer'] : null,
        'stripe_subscription_id' => !empty($sub['id']) ? (string)$sub['id'] : null,
        'stripe_price_id' => !empty($sub['items']['data'][0]['price']['id']) ? (string)$sub['items']['data'][0]['price']['id'] : null,
        'status' => (string)($sub['status'] ?? 'inactive'),
        'current_period_end' => izb_sql_datetime($sub['current_period_end'] ?? null),
        'cancel_at_period_end' => !empty($sub['cancel_at_period_end']) ? 1 : 0,
        'cancel_at' => izb_sql_datetime($sub['cancel_at'] ?? null),
        'canceled_at' => izb_sql_datetime($sub['canceled_at'] ?? null),
        'ended_at' => izb_sql_datetime($sub['ended_at'] ?? null),
        'trial_end' => izb_sql_datetime($sub['trial_end'] ?? null),
        'latest_invoice_id' => !empty($sub['latest_invoice']) ? (string)$sub['latest_invoice'] : null,
    ];
}

function izb_user_deletion_pending(PDO $pdo, int $userId): ?array {
    if ($userId <= 0) return null;
    izb_ensure_account_deletion_schema($pdo);
    $stmt = $pdo->prepare('SELECT account_deletion_requested_at, account_delete_after, account_deletion_stripe_subscription_id FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row || empty($row['account_deletion_requested_at'])) return null;
    return $row;
}

function izb_complete_account_deletion(PDO $pdo, int $userId): void {
    if ($userId <= 0) return;
    izb_ensure_account_deletion_schema($pdo);

    $pdo->beginTransaction();
    try {
        if (izb_account_deletion_table_exists($pdo, 'poll_votes')) {
            $stmt = $pdo->prepare('DELETE FROM poll_votes WHERE user_id = ?');
            $stmt->execute([$userId]);
        }
        if (izb_account_deletion_table_exists($pdo, 'user_subscriptions')) {
            $stmt = $pdo->prepare('DELETE FROM user_subscriptions WHERE user_id = ?');
            $stmt->execute([$userId]);
        }
        $stmt = $pdo->prepare('DELETE FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$userId]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function izb_request_account_deletion(PDO $pdo, int $userId): array {
    if ($userId <= 0) {
        throw new InvalidArgumentException('Missing user id.');
    }
    izb_ensure_account_deletion_schema($pdo);
    izb_ensure_subscription_schema($pdo);

    $sub = izb_get_subscription($pdo, $userId);
    $subscriptionId = trim((string)($sub['stripe_subscription_id'] ?? ''));
    $hasActiveSubscription = $subscriptionId !== '' && izb_subscription_has_active_access($sub);

    if (!$hasActiveSubscription) {
        izb_complete_account_deletion($pdo, $userId);
        return ['mode' => 'deleted_now', 'delete_after' => null];
    }

    $stripeSub = izb_stripe_cancel_subscription_at_period_end($subscriptionId, [
        'account_deletion_requested' => 'true',
        'izbirai_user_id' => (string)$userId,
    ]);
    $subData = izb_subscription_data_from_stripe_response($stripeSub);
    izb_upsert_subscription($pdo, $userId, $subData);

    $deleteAfter = $subData['current_period_end'] ?: $subData['cancel_at'] ?: null;
    $stmt = $pdo->prepare('UPDATE users SET account_deletion_requested_at = NOW(), account_delete_after = ?, account_deletion_stripe_subscription_id = ?, remember_token_hash = NULL, remember_expires_at = NULL WHERE id = ?');
    $stmt->execute([$deleteAfter, $subscriptionId, $userId]);

    return ['mode' => 'scheduled', 'delete_after' => $deleteAfter, 'stripe_subscription_id' => $subscriptionId];
}

function izb_complete_due_account_deletion_for_subscription(PDO $pdo, int $userId, string $subscriptionId = ''): void {
    if ($userId <= 0) return;
    izb_ensure_account_deletion_schema($pdo);
    $stmt = $pdo->prepare('SELECT account_deletion_requested_at, account_deletion_stripe_subscription_id FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row || empty($row['account_deletion_requested_at'])) return;
    $expectedSubscriptionId = trim((string)($row['account_deletion_stripe_subscription_id'] ?? ''));
    if ($expectedSubscriptionId !== '' && $subscriptionId !== '' && !hash_equals($expectedSubscriptionId, $subscriptionId)) return;
    izb_complete_account_deletion($pdo, $userId);
}
