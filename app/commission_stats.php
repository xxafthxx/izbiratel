<?php
/**
 * Private, read-only 10% commission overview for a single named account.
 * Does NOT send money, create transfers, or change any Stripe transaction.
 * Only this site's configured Stripe account is queried.
 */
require_once __DIR__ . '/stripe.php';

// Owner account allowed to see the commission page (set COMMISSION_OWNER_EMAIL in .env).
define('IZB_COMMISSION_OWNER_EMAIL', strtolower(trim((string)izb_env('COMMISSION_OWNER_EMAIL', ''))));
const IZB_COMMISSION_RATE = 10;

function izb_commission_allowed(PDO $pdo): bool {
    if (!izb_is_admin()) return false;
    $userId = izb_current_user_id();
    if ($userId <= 0) return false;
    $stmt = $pdo->prepare('SELECT email, user_type FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return IZB_COMMISSION_OWNER_EMAIL !== '' && $row && (string)($row['user_type'] ?? '') === 'admin'
        && strtolower(trim((string)($row['email'] ?? ''))) === IZB_COMMISSION_OWNER_EMAIL;
}

function izb_commission_require_owner(PDO $pdo): void {
    if (izb_commission_allowed($pdo)) return;
    http_response_code(404);
    exit('Not found');
}

function izb_commission_ensure_schema(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS admin_monthly_commissions (
        month_key CHAR(7) NOT NULL PRIMARY KEY,
        charge_cents BIGINT NOT NULL DEFAULT 0,
        refund_cents BIGINT NOT NULL DEFAULT 0,
        net_cents BIGINT NOT NULL DEFAULT 0,
        commission_cents BIGINT NOT NULL DEFAULT 0,
        charge_count INT UNSIGNED NOT NULL DEFAULT 0,
        refund_count INT UNSIGNED NOT NULL DEFAULT 0,
        ignored_currency_count INT UNSIGNED NOT NULL DEFAULT 0,
        synced_at DATETIME NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function izb_commission_month_options(int $count = 24): array {
    $tz = new DateTimeZone('Europe/Sofia');
    $current = new DateTimeImmutable('first day of this month 00:00:00', $tz);
    $months = [];
    for ($i = 0; $i < $count; $i++) {
        $months[] = $current->modify('-' . $i . ' months')->format('Y-m');
    }
    return $months;
}

function izb_commission_month_bounds(string $month): array {
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $month)) {
        throw new InvalidArgumentException('Invalid month.');
    }
    $tz = new DateTimeZone('Europe/Sofia');
    $start = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $month . '-01 00:00:00', $tz);
    if (!$start || $start->format('Y-m') !== $month) throw new InvalidArgumentException('Invalid month.');
    return [$start->getTimestamp(), $start->modify('+1 month')->getTimestamp()];
}

/** List every page. If fetching fails, never commit partial monthly totals. */
function izb_commission_fetch_stripe_list(string $endpoint, int $start, int $end): array {
    if (!in_array($endpoint, ['charges', 'refunds'], true)) throw new InvalidArgumentException('Unsupported endpoint');
    $records = [];
    $cursor = '';
    $seen = [];
    for ($page = 0; $page < 200; $page++) {
        $params = ['created[gte]' => $start, 'created[lt]' => $end, 'limit' => 100];
        if ($cursor !== '') $params['starting_after'] = $cursor;
        $response = izb_stripe_request('GET', $endpoint, $params);
        if (!isset($response['data']) || !is_array($response['data'])) {
            throw new RuntimeException('Incomplete Stripe pagination response');
        }
        foreach ($response['data'] as $record) {
            if (is_array($record)) $records[] = $record;
        }
        if (empty($response['has_more'])) return $records;
        if (!$response['data']) throw new RuntimeException('Stripe pagination returned no records');
        $last = end($response['data']);
        $next = is_array($last) ? trim((string)($last['id'] ?? '')) : '';
        if ($next === '' || isset($seen[$next])) throw new RuntimeException('Stripe pagination cursor invalid');
        $seen[$next] = true;
        $cursor = $next;
    }
    throw new RuntimeException('Stripe pagination safety limit exceeded; no totals saved');
}

/** Gross captured EUR receipts minus succeeded EUR refunds, not net of Stripe fees. */
function izb_commission_calculate(array $charges, array $refunds): array {
    $gross = 0;
    $returned = 0;
    $chargesCount = 0;
    $refundsCount = 0;
    $otherCurrencies = 0;
    foreach ($charges as $charge) {
        if (!is_array($charge) || empty($charge['paid']) || empty($charge['captured']) ||
            ($charge['status'] ?? '') !== 'succeeded') continue;
        if (strtolower((string)($charge['currency'] ?? '')) !== 'eur') {
            $otherCurrencies++;
            continue;
        }
        $amount = isset($charge['amount_captured']) ? (int)$charge['amount_captured'] : (int)($charge['amount'] ?? 0);
        if ($amount < 0) throw new RuntimeException('Invalid Stripe charge amount');
        $gross += $amount;
        $chargesCount++;
    }
    foreach ($refunds as $refund) {
        if (!is_array($refund) || ($refund['status'] ?? '') !== 'succeeded') continue;
        if (strtolower((string)($refund['currency'] ?? '')) !== 'eur') {
            $otherCurrencies++;
            continue;
        }
        $amount = (int)($refund['amount'] ?? 0);
        if ($amount < 0) throw new RuntimeException('Invalid Stripe refund amount');
        $returned += $amount;
        $refundsCount++;
    }
    $net = $gross - $returned;
    return [
        'charge_cents' => $gross, 'refund_cents' => $returned,
        'net_cents' => $net, 'commission_cents' => (int)round($net * 0.10, 0, PHP_ROUND_HALF_UP),
        'charge_count' => $chargesCount, 'refund_count' => $refundsCount,
        'ignored_currency_count' => $otherCurrencies,
    ];
}

function izb_commission_sync_month(PDO $pdo, string $month): array {
    izb_commission_require_owner($pdo);
    if (!in_array($month, izb_commission_month_options(), true)) {
        throw new InvalidArgumentException('Month outside the available range');
    }
    [$start, $end] = izb_commission_month_bounds($month);
    // Stripe is queried read-only. Failed API calls cannot alter stored previous totals.
    $charges = izb_commission_fetch_stripe_list('charges', $start, $end);
    $refunds = izb_commission_fetch_stripe_list('refunds', $start, $end);
    $totals = izb_commission_calculate($charges, $refunds);
    izb_commission_ensure_schema($pdo);
    $stmt = $pdo->prepare('INSERT INTO admin_monthly_commissions
        (month_key, charge_cents, refund_cents, net_cents, commission_cents,
         charge_count, refund_count, ignored_currency_count, synced_at)
        VALUES (:month_key, :charge_cents, :refund_cents, :net_cents, :commission_cents,
                :charge_count, :refund_count, :ignored_currency_count, UTC_TIMESTAMP())
        ON DUPLICATE KEY UPDATE
        charge_cents = VALUES(charge_cents), refund_cents = VALUES(refund_cents),
        net_cents = VALUES(net_cents), commission_cents = VALUES(commission_cents),
        charge_count = VALUES(charge_count), refund_count = VALUES(refund_count),
        ignored_currency_count = VALUES(ignored_currency_count), synced_at = UTC_TIMESTAMP()');
    $stmt->execute(array_merge(['month_key' => $month], $totals));
    return $totals;
}

function izb_commission_recent_reports(PDO $pdo): array {
    izb_commission_require_owner($pdo);
    izb_commission_ensure_schema($pdo);
    $months = izb_commission_month_options();
    $params = implode(',', array_fill(0, count($months), '?'));
    $stmt = $pdo->prepare("SELECT * FROM admin_monthly_commissions WHERE month_key IN ($params)");
    $stmt->execute($months);
    $byMonth = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) $byMonth[(string)$row['month_key']] = $row;
    return $byMonth;
}

function izb_commission_display_money(int $cents): string {
    return number_format($cents / 100, 2, ',', ' ') . ' €';
}
