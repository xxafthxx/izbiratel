<?php
/**
 * Izbiratel subscription pricing. An immutable Stripe Price's actual unit_amount,
 * currency and recurrence determine the tier; neither signup date nor price ID
 * string can tell an old price from €6/month.
 */
require_once __DIR__ . '/premium_access.php';

function izb_subscription_price_tier(?array $row): string {
    if (!$row || !isset($row['stripe_unit_amount']) || $row['stripe_unit_amount'] === '' ||
        empty($row['stripe_currency']) || empty($row['stripe_interval']) ||
        !isset($row['stripe_interval_count'])) {
        return 'unknown';
    }
    $amount = (int)$row['stripe_unit_amount'];
    $currency = strtolower((string)$row['stripe_currency']);
    $interval = strtolower((string)$row['stripe_interval']);
    $count = (int)$row['stripe_interval_count'];
    if ($currency === 'eur' && $interval === 'month' && $count === 1) {
        if ($amount === 600) return 'new';
        if ($amount > 0 && $amount < 600) return 'legacy';
    }
    return 'other';
}

function izb_subscription_price_eur(int $cents): string {
    return number_format($cents / 100, 2, ',', ' ') . ' €';
}

function izb_subscription_price_label(?array $sub): string {
    $tier = izb_subscription_price_tier($sub);
    if ($tier === 'unknown') return 'Цената не е синхронизирана';
    $amount = (int)$sub['stripe_unit_amount'];
    $currency = strtoupper((string)$sub['stripe_currency']);
    $interval = (string)$sub['stripe_interval'];
    $frequency = $interval === 'month' && (int)$sub['stripe_interval_count'] === 1 ? '/месец' : ('/' . $interval . ' × ' . (int)$sub['stripe_interval_count']);
    return number_format($amount / 100, 2, ',', ' ') . ' ' . $currency . $frequency;
}

function izb_subscription_price_statistics(PDO $pdo): array {
    // Statuses/revocation rules match the existing admin's Active Stripe figure.
    $rows = $pdo->query("SELECT s.status, s.cancel_at_period_end, s.stripe_unit_amount,
        s.stripe_currency, s.stripe_interval, s.stripe_interval_count
        FROM user_subscriptions s INNER JOIN users u ON u.id=s.user_id
        WHERE s.status IN ('active','trialing') AND
        (s.access_revoked_reason IS NULL OR s.access_revoked_reason='')")->fetchAll(PDO::FETCH_ASSOC);
    $stats = ['total' => 0, 'legacy' => 0, 'new' => 0, 'other' => 0, 'unknown' => 0,
              'legacy_cents' => 0, 'new_cents' => 0, 'trialing' => 0,
              'canceling' => 0, 'price_breakdown' => []];
    foreach ($rows as $row) {
        $group = izb_subscription_price_tier($row);
        $stats['total']++;
        $stats[$group]++;
        if ((string)$row['status'] === 'trialing') $stats['trialing']++;
        if (!empty($row['cancel_at_period_end'])) $stats['canceling']++;
        if ($group === 'legacy' || $group === 'new') {
            $cents = (int)$row['stripe_unit_amount'];
            // Trial subscriptions have an assigned plan, but aren't yet paying.
            if ((string)$row['status'] === 'active') $stats[$group . '_cents'] += $cents;
            $key = (string)$cents;
            if (!isset($stats['price_breakdown'][$key])) $stats['price_breakdown'][$key] = 0;
            $stats['price_breakdown'][$key]++;
        }
    }
    ksort($stats['price_breakdown'], SORT_NUMERIC);
    return $stats;
}

/**
 * Resolve up to $limit currently active subscription rows missing exact prices.
 * Safely updates only rows whose Stripe price ID has not changed in the meantime.
 * Subscription records without a price ID are refreshed via the existing Stripe
 * sync routine (which also applies the established best-subscription logic).
 */
function izb_sync_subscription_prices(PDO $pdo, int $limit = 20, int $afterUserId = 0): array {
    require_once __DIR__ . '/stripe.php';
    $limit = max(1, min(25, $limit));
    $afterUserId = max(0, $afterUserId);
    $stmt = $pdo->prepare("SELECT s.user_id, s.stripe_price_id, s.stripe_customer_id,
            s.stripe_subscription_id FROM user_subscriptions s
        WHERE s.status IN ('active','trialing') AND
              (s.access_revoked_reason IS NULL OR s.access_revoked_reason='') AND
              (s.stripe_unit_amount IS NULL OR s.stripe_currency IS NULL OR
               s.stripe_interval IS NULL OR s.stripe_interval_count IS NULL) AND
              s.user_id > ? ORDER BY s.user_id ASC LIMIT " . $limit);
    $stmt->execute([$afterUserId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $synced = 0;
    $failures = 0;
    $errors = [];
    $cache = [];
    foreach ($rows as $row) {
        $userId = (int)$row['user_id'];
        $priceId = trim((string)($row['stripe_price_id'] ?? ''));
        try {
            if ($priceId !== '') {
                if (!isset($cache[$priceId])) {
                    // Reuse already known exact metadata from a sibling subscription.
                    $stmt = $pdo->prepare("SELECT stripe_unit_amount, stripe_currency, stripe_interval,
                            stripe_interval_count FROM user_subscriptions
                        WHERE stripe_price_id = ? AND stripe_unit_amount IS NOT NULL
                            AND stripe_currency IS NOT NULL AND stripe_interval IS NOT NULL
                            AND stripe_interval_count IS NOT NULL LIMIT 1");
                    $stmt->execute([$priceId]);
                    $known = $stmt->fetch(PDO::FETCH_ASSOC);
                    if ($known) {
                        $cache[$priceId] = $known;
                    } else {
                        // Price lookups can fail for stale IDs or IDs from a different
                        // Stripe account/mode. Try the saved subscription's embedded
                        // price, but NEVER replace the stored status/access during a
                        // price-only synchronization.
                        try {
                            $price = izb_stripe_retrieve_price($priceId);
                        } catch (Throwable $priceError) {
                            $subscriptionId = trim((string)($row['stripe_subscription_id'] ?? ''));
                            if ($subscriptionId === '') {
                                throw new RuntimeException('Price cannot be verified in the configured Stripe account; no subscription ID for fallback.', 0, $priceError);
                            }
                            try {
                                $subscription = izb_stripe_retrieve_subscription($subscriptionId);
                            } catch (Throwable $subscriptionError) {
                                throw new RuntimeException('Neither the saved price nor subscription exists in this Stripe account/mode. Check live/test mode and account; leave price unknown.', 0, $subscriptionError);
                            }
                            $price = $subscription['items']['data'][0]['price'] ?? null;
                            $resolvedId = is_array($price) ? (string)($price['id'] ?? '') : (string)$price;
                            if ($resolvedId !== $priceId || !is_array($price)) {
                                // Do not silently assign the price of another product or
                                // a changed subscription to this stored historical ID.
                                throw new RuntimeException('Saved price differs from current subscription price; refresh this user separately after verifying Stripe.');
                            }
                        }
                        $recur = is_array($price['recurring'] ?? null) ? $price['recurring'] : [];
                        if (!isset($price['unit_amount']) || !is_numeric($price['unit_amount'])) {
                            throw new RuntimeException('Stripe price has no fixed unit amount.');
                        }
                        $cache[$priceId] = [
                            'stripe_unit_amount' => (int)$price['unit_amount'],
                            'stripe_currency' => strtolower((string)($price['currency'] ?? '')),
                            'stripe_interval' => strtolower((string)($recur['interval'] ?? 'none')),
                            'stripe_interval_count' => (int)($recur['interval_count'] ?? 0),
                        ];
                    }
                }
                $price = $cache[$priceId];
                $update = $pdo->prepare("UPDATE user_subscriptions
                    SET stripe_unit_amount=?, stripe_currency=?, stripe_interval=?, stripe_interval_count=?
                    WHERE user_id=? AND stripe_price_id=?");
                $update->execute([$price['stripe_unit_amount'], $price['stripe_currency'],
                    $price['stripe_interval'], $price['stripe_interval_count'], $userId, $priceId]);
                if ($update->rowCount() > 0) $synced++;
            } elseif (!empty($row['stripe_subscription_id']) || !empty($row['stripe_customer_id'])) {
                $fresh = izb_refresh_user_subscription_from_stripe($pdo, $userId,
                    $row['stripe_customer_id'] ?: null, $row['stripe_subscription_id'] ?: null,
                    ['last_stripe_event_type' => 'admin.price_sync',
                     'last_stripe_event_at' => gmdate('Y-m-d H:i:s')]);
                if ($fresh && $fresh['stripe_unit_amount'] !== null) $synced++;
                else throw new RuntimeException('Subscription has no fixed price.');
            } else {
                throw new RuntimeException('No Stripe identifiers.');
            }
        } catch (Throwable $e) {
            $failures++;
            error_log('Admin price sync failed for user #' . $userId . ': ' . $e->getMessage());
            if (count($errors) < 3) $errors[] = 'User #' . $userId . ': ' . $e->getMessage();
        }
    }
    return ['scanned' => count($rows), 'synced' => $synced,
            'failures' => $failures, 'errors' => $errors,
            'next_cursor' => $rows ? (int)end($rows)['user_id'] : $afterUserId];
}
