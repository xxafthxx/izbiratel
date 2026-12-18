<?php
require_once __DIR__ . '/app/nav_helpers.php';
require_once __DIR__ . '/backend/db_connection.php';
require_once __DIR__ . '/app/premium_access.php';
require_once __DIR__ . '/app/stripe.php';
require_once __DIR__ . '/app/subscription_pricing.php';
require_once __DIR__ . '/app/commission_stats.php';
require_once __DIR__ . '/app/user_schema.php';

if (!izb_is_admin()) {
    izb_redirect('/');
}

izb_ensure_subscription_schema($pdo);
izb_ensure_email_verification_columns($pdo);

// Never trust a request-supplied email or session email for this private report.
$canViewMyCommission = izb_commission_allowed($pdo);
if ($canViewMyCommission) header('Cache-Control: private, no-store, max-age=0');


function admin_user_column_exists_cached(PDO $pdo, string $column): bool {
    static $cache = [];
    if (!array_key_exists($column, $cache)) {
        $cache[$column] = izb_column_exists($pdo, 'users', $column);
    }
    return (bool)$cache[$column];
}

function admin_user_select_column(PDO $pdo, string $column): string {
    if (admin_user_column_exists_cached($pdo, $column)) {
        return 'u.`' . str_replace('`', '``', $column) . '` AS `' . str_replace('`', '``', $column) . '`';
    }
    return 'NULL AS `' . str_replace('`', '``', $column) . '`';
}

function admin_h($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

function admin_datetime($value): string {
    $value = trim((string)($value ?? ''));
    if ($value === '' || $value === '0000-00-00 00:00:00') return '—';
    $ts = strtotime($value);
    return $ts ? date('Y-m-d H:i', $ts) : $value;
}

function admin_status_badge(string $class, string $label): string {
    return '<span class="status-badge status-' . admin_h($class) . '"><span></span>' . admin_h($label) . '</span>';
}

function admin_user_registered_label(array $user): array {
    $emailVerified = !empty($user['email_verified_at']);
    $hasPassword = trim((string)($user['password'] ?? '')) !== '';
    $hasOauth = !empty($user['google_id']) || !empty($user['facebook_id']);
    if ($emailVerified || $hasOauth || $hasPassword) {
        return ['success', 'Registered'];
    }
    return ['warning', 'Pending'];
}

function admin_payment_label(?array $sub): array {
    if (!$sub) return ['neutral', 'No payment'];
    $payment = trim((string)($sub['latest_payment_status'] ?? ''));
    $status = trim((string)($sub['status'] ?? ''));
    $revoked = trim((string)($sub['access_revoked_reason'] ?? ''));

    if ($revoked === 'refunded' || $payment === 'refunded') return ['danger', 'Refunded'];
    if (in_array($payment, ['paid', 'succeeded'], true)) return ['success', 'Paid'];
    if (in_array($status, ['active', 'trialing'], true)) return ['success', 'Paid / active'];
    if (in_array($payment, ['failed', 'canceled'], true) || in_array($status, ['past_due', 'unpaid', 'canceled', 'cancelled', 'incomplete_expired'], true)) return ['danger', $payment ?: $status];
    if ($payment !== '') return ['warning', $payment];
    return ['neutral', 'Unknown'];
}

function admin_access_label(?array $sub): array {
    if (izb_subscription_has_active_access($sub)) return ['success', 'Active access'];
    if ($sub && !empty($sub['cancel_at_period_end']) && in_array((string)($sub['status'] ?? ''), ['active', 'trialing'], true)) return ['warning', 'Cancels later'];
    return ['neutral', 'No premium access'];
}

function admin_sql_datetime_from_stripe($value): ?string {
    if ($value === null || $value === '' || $value === false) return null;
    if (is_numeric($value)) return gmdate('Y-m-d H:i:s', (int)$value);
    return (string)$value;
}

function admin_subscription_data_from_stripe(array $sub): array {
    return [
        'stripe_customer_id' => !empty($sub['customer']) ? (string)$sub['customer'] : null,
        'stripe_subscription_id' => !empty($sub['id']) ? (string)$sub['id'] : null,
        'stripe_price_id' => !empty($sub['items']['data'][0]['price']['id']) ? (string)$sub['items']['data'][0]['price']['id'] : null,
        'status' => (string)($sub['status'] ?? 'inactive'),
        'current_period_end' => admin_sql_datetime_from_stripe($sub['current_period_end'] ?? null),
        'cancel_at_period_end' => !empty($sub['cancel_at_period_end']) ? 1 : 0,
        'cancel_at' => admin_sql_datetime_from_stripe($sub['cancel_at'] ?? null),
        'canceled_at' => admin_sql_datetime_from_stripe($sub['canceled_at'] ?? null),
        'ended_at' => admin_sql_datetime_from_stripe($sub['ended_at'] ?? null),
        'trial_end' => admin_sql_datetime_from_stripe($sub['trial_end'] ?? null),
        'latest_invoice_id' => !empty($sub['latest_invoice']) ? (is_array($sub['latest_invoice']) ? (string)($sub['latest_invoice']['id'] ?? '') : (string)$sub['latest_invoice']) : null,
        'last_stripe_event_type' => 'admin.manual_refresh',
        'last_stripe_event_at' => gmdate('Y-m-d H:i:s'),
    ];
}

function admin_payment_issues_where(): string {
    return "(s.latest_payment_status IN ('failed','canceled','cancelled','refunded') OR s.access_revoked_reason = 'refunded' OR s.status IN ('past_due','unpaid','canceled','cancelled','incomplete','incomplete_expired'))";
}

function admin_build_user_filters(string $q, string $statusFilter, string $paymentFilter): array {
    $where = [];
    $params = [];
    if ($q !== '') {
        $where[] = '(u.username LIKE ? OR u.email LIKE ? OR CAST(u.id AS CHAR) = ? OR s.stripe_customer_id LIKE ? OR s.stripe_subscription_id LIKE ?)';
        $like = '%' . $q . '%';
        array_push($params, $like, $like, $q, $like, $like);
    }
    if ($statusFilter !== '') {
        if ($statusFilter === 'none') {
            $where[] = 's.status IS NULL';
        } else {
            $where[] = 's.status = ?';
            $params[] = $statusFilter;
        }
    }
    if ($paymentFilter !== '') {
        if ($paymentFilter === 'paid') {
            $where[] = "(s.latest_payment_status IN ('paid','succeeded') OR s.status IN ('active','trialing'))";
        } elseif ($paymentFilter === 'failed') {
            $where[] = "(s.latest_payment_status IN ('failed','canceled','cancelled') OR s.status IN ('past_due','unpaid','canceled','cancelled','incomplete','incomplete_expired'))";
        } elseif ($paymentFilter === 'refunded') {
            $where[] = "(s.latest_payment_status = 'refunded' OR s.access_revoked_reason = 'refunded')";
        } elseif ($paymentFilter === 'issues') {
            $where[] = admin_payment_issues_where();
        } elseif ($paymentFilter === 'none') {
            $where[] = 's.id IS NULL';
        }
    }
    return [$where, $params];
}

function admin_batch_refresh_form_html(string $label, string $q, string $statusFilter, string $paymentFilter, string $sort, int $cursor = 0, int $batchSize = 25, string $extraClass = ''): string {
    return '<form method="POST" class="batch-refresh-form ' . admin_h($extraClass) . '">' .
        '<input type="hidden" name="csrf_token" value="' . admin_h(izb_csrf_token()) . '">' .
        '<input type="hidden" name="action" value="batch_refresh_stripe">' .
        '<input type="hidden" name="filter_q" value="' . admin_h($q) . '">' .
        '<input type="hidden" name="filter_status" value="' . admin_h($statusFilter) . '">' .
        '<input type="hidden" name="filter_payment" value="' . admin_h($paymentFilter) . '">' .
        '<input type="hidden" name="filter_sort" value="' . admin_h($sort) . '">' .
        '<input type="hidden" name="batch_cursor" value="' . max(0, $cursor) . '">' .
        '<input type="hidden" name="batch_size" value="' . max(1, min(50, $batchSize)) . '">' .
        '<button class="admin-btn primary" type="submit">' . admin_h($label) . '</button>' .
        '</form>';
}

$notice = '';
$error = '';
$batchContinueHtml = '';
$priceSyncCursor = max(0, (int)($_POST['price_sync_cursor'] ?? 0));
$priceSyncBatchWasFull = false;
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
$q = trim((string)($isPost ? ($_POST['filter_q'] ?? ($_GET['q'] ?? '')) : ($_GET['q'] ?? '')));
$statusFilter = trim((string)($isPost ? ($_POST['filter_status'] ?? ($_GET['status'] ?? '')) : ($_GET['status'] ?? '')));
$paymentFilter = trim((string)($isPost ? ($_POST['filter_payment'] ?? ($_GET['payment'] ?? '')) : ($_GET['payment'] ?? '')));
$sort = trim((string)($isPost ? ($_POST['filter_sort'] ?? ($_GET['sort'] ?? 'newest')) : ($_GET['sort'] ?? 'newest')));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    izb_require_csrf($_POST['csrf_token'] ?? null);
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'sync_my_commission') {
        // Unauthorized admins must not even request a calculation or read cached totals.
        izb_commission_require_owner($pdo);
        $month = (string)($_POST['commission_month'] ?? '');
        try {
            $report = izb_commission_sync_month($pdo, $month);
            $notice = 'Комисионата за ' . $month . ' е обновена: ' .
                izb_commission_display_money((int)$report['commission_cents']) . '.';
            if ((int)$report['ignored_currency_count'] > 0) {
                $error = 'Има ' . (int)$report['ignored_currency_count'] .
                    ' плащания или възстановявания в друга валута, които не са включени в EUR сумите.';
            }
        } catch (Throwable $e) {
            error_log('Private Stripe commission sync failed: ' . $e->getMessage());
            $error = 'Неуспешно обновяване от Stripe. Предходните суми не са променени.';
        }
    } elseif ($action === 'sync_subscription_prices') {
        try {
            $result = izb_sync_subscription_prices($pdo, 20, $priceSyncCursor);
            $priceSyncCursor = (int)$result['next_cursor'];
            $priceSyncBatchWasFull = (int)$result['scanned'] === 20;
            $notice = 'Проверени ' . (int)$result['scanned'] . ' абоната, потвърдени цени за ' .
                (int)$result['synced'] . '.';
            if ($result['failures'] > 0) {
                $error = 'Неуспешни проверки: ' . (int)$result['failures'] . '. ' .
                    implode(' | ', $result['errors']);
            }
        } catch (Throwable $e) {
            error_log('Admin pricing batch failed: ' . $e->getMessage());
            $error = 'Синхронизацията на тарифите не успя. Проверете Stripe API настройките и error_log.';
        }
    } elseif ($action === 'refresh_stripe') {
        $refreshUserId = (int)($_POST['user_id'] ?? 0);
        if ($refreshUserId > 0) {
            $stmt = $pdo->prepare('SELECT stripe_customer_id, stripe_subscription_id FROM user_subscriptions WHERE user_id = ? LIMIT 1');
            $stmt->execute([$refreshUserId]);
            $saved = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $customerId = trim((string)($saved['stripe_customer_id'] ?? ''));
            $subscriptionId = trim((string)($saved['stripe_subscription_id'] ?? ''));
            if ($customerId === '' && $subscriptionId === '') {
                $error = 'This user does not have a Stripe customer or subscription ID saved yet.';
            } else {
                try {
                    izb_refresh_user_subscription_from_stripe($pdo, $refreshUserId, $customerId ?: null, $subscriptionId ?: null, [
                        'last_stripe_event_type' => 'admin.manual_refresh',
                        'last_stripe_event_at' => gmdate('Y-m-d H:i:s'),
                    ]);
                    $notice = 'Stripe status refreshed successfully. If the customer has more than one subscription, the active non-canceling subscription is now preferred.';
                } catch (Throwable $e) {
                    error_log('Admin Stripe refresh failed: ' . $e->getMessage());
                    $error = 'Stripe refresh failed: ' . $e->getMessage();
                }
            }
        }
    } elseif ($action === 'batch_refresh_stripe') {
        $batchSize = max(1, min(50, (int)($_POST['batch_size'] ?? 25)));
        $cursor = max(0, (int)($_POST['batch_cursor'] ?? 0));
        [$batchWhere, $batchParams] = admin_build_user_filters($q, $statusFilter, $paymentFilter);
        $batchWhere[] = "(s.stripe_customer_id IS NOT NULL AND s.stripe_customer_id <> '' OR s.stripe_subscription_id IS NOT NULL AND s.stripe_subscription_id <> '')";
        $batchWhere[] = 'u.id > ?';
        $batchParams[] = $cursor;
        $batchSql = "SELECT u.id, s.stripe_customer_id, s.stripe_subscription_id
            FROM users u
            INNER JOIN user_subscriptions s ON s.user_id = u.id
            WHERE " . implode(' AND ', $batchWhere) . "
            ORDER BY u.id ASC
            LIMIT " . $batchSize;
        $stmt = $pdo->prepare($batchSql);
        $stmt->execute($batchParams);
        $batchRows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $processed = 0;
        $failed = 0;
        $lastId = $cursor;
        foreach ($batchRows as $batchRow) {
            $userId = (int)($batchRow['id'] ?? 0);
            if ($userId <= 0) continue;
            $lastId = max($lastId, $userId);
            try {
                izb_refresh_user_subscription_from_stripe(
                    $pdo,
                    $userId,
                    trim((string)($batchRow['stripe_customer_id'] ?? '')) ?: null,
                    trim((string)($batchRow['stripe_subscription_id'] ?? '')) ?: null,
                    [
                        'last_stripe_event_type' => 'admin.batch_refresh',
                        'last_stripe_event_at' => gmdate('Y-m-d H:i:s'),
                    ]
                );
                $processed++;
            } catch (Throwable $e) {
                $failed++;
                error_log('Admin batch Stripe refresh failed for user #' . $userId . ': ' . $e->getMessage());
            }
        }

        if (!$batchRows) {
            $notice = 'Batch refresh is complete. There are no more matching users with saved Stripe IDs to refresh.';
        } else {
            $notice = 'Batch refreshed ' . $processed . ' users' . ($failed ? ' and skipped ' . $failed . ' failed refreshes' : '') . '. Stripe statuses were refreshed customer-wide.';
            if (count($batchRows) === $batchSize) {
                $batchContinueHtml = admin_batch_refresh_form_html('Continue batch refresh', $q, $statusFilter, $paymentFilter, $sort, $lastId, $batchSize, 'd-inline-flex ms-2');
            } else {
                $notice .= ' Batch refresh is complete for the current filters.';
            }
        }
    }
}

[$where, $params] = admin_build_user_filters($q, $statusFilter, $paymentFilter);

$orderBy = 'u.id DESC';
if ($sort === 'oldest') $orderBy = 'u.id ASC';
if ($sort === 'email') $orderBy = 'u.email ASC';
if ($sort === 'status') $orderBy = 's.status ASC, u.id DESC';
if ($sort === 'period_end') $orderBy = 's.current_period_end DESC, u.id DESC';

$hasActiveFilter = ($q !== '' || $statusFilter !== '' || $paymentFilter !== '');

$optionalUserSelects = implode(',
    ', [
    admin_user_select_column($pdo, 'avatar_url'),
    admin_user_select_column($pdo, 'google_id'),
    admin_user_select_column($pdo, 'facebook_id'),
    admin_user_select_column($pdo, 'email_verified_at'),
    admin_user_select_column($pdo, 'account_deletion_requested_at'),
    admin_user_select_column($pdo, 'account_delete_after'),
    admin_user_select_column($pdo, 'account_deletion_stripe_subscription_id'),
]);

$sql = "SELECT
    u.id, u.username, u.email, u.password, u.user_type,
    $optionalUserSelects,
    s.id AS subscription_row_id, s.stripe_customer_id, s.stripe_subscription_id, s.stripe_price_id,
    s.stripe_unit_amount, s.stripe_currency, s.stripe_interval, s.stripe_interval_count, s.status,
    s.current_period_end, s.cancel_at_period_end, s.cancel_at, s.canceled_at, s.ended_at, s.trial_end,
    s.latest_invoice_id, s.latest_payment_intent_id, s.latest_charge_id, s.latest_payment_status,
    s.refunded_at, s.refunded_amount, s.refund_currency, s.access_revoked_reason,
    s.last_stripe_event_id, s.last_stripe_event_type, s.last_stripe_event_at,
    s.subscription_confirmation_email_sent_at, s.updated_at AS subscription_updated_at
FROM users u
LEFT JOIN user_subscriptions s ON s.user_id = u.id";
if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
$sql .= " ORDER BY $orderBy";
if (!$hasActiveFilter) {
    $sql .= " LIMIT 250";
}
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stats = [
    'total_users' => (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
    'registered_users' => (int)$pdo->query("SELECT COUNT(*) FROM users WHERE password IS NOT NULL" . (admin_user_column_exists_cached($pdo, 'email_verified_at') ? " OR email_verified_at IS NOT NULL" : "") . (admin_user_column_exists_cached($pdo, 'google_id') ? " OR google_id IS NOT NULL" : "") . (admin_user_column_exists_cached($pdo, 'facebook_id') ? " OR facebook_id IS NOT NULL" : ""))->fetchColumn(),
    'active_subscriptions' => (int)$pdo->query("SELECT COUNT(*) FROM user_subscriptions WHERE status IN ('active','trialing') AND (access_revoked_reason IS NULL OR access_revoked_reason = '')")->fetchColumn(),
    'failed_payments' => (int)$pdo->query("SELECT COUNT(*) FROM user_subscriptions WHERE latest_payment_status IN ('failed','canceled','cancelled','refunded') OR access_revoked_reason = 'refunded' OR status IN ('past_due','unpaid','canceled','cancelled','incomplete','incomplete_expired')")->fetchColumn(),
];

$pricingStats = izb_subscription_price_statistics($pdo);
$commissionMonths = [];
$commissionReports = [];
$commissionError = '';
if ($canViewMyCommission) {
    $commissionMonths = izb_commission_month_options();
    try {
        $commissionReports = izb_commission_recent_reports($pdo);
    } catch (Throwable $e) {
        error_log('Private commission display failed: ' . $e->getMessage());
        $commissionError = 'Статистиката временно не може да се зареди.';
    }
}
$knownStatuses = $pdo->query("SELECT DISTINCT status FROM user_subscriptions WHERE status IS NOT NULL AND status <> '' ORDER BY status ASC")->fetchAll(PDO::FETCH_COLUMN) ?: [];
?>
<!DOCTYPE html>
<html lang="bg">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin Users | ИзбирателБГ</title>
<link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
<link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
<link rel="icon" type="image/png" sizes="16x16" href="/favicon-16x16.png">
<link rel="manifest" href="/site.webmanifest">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="/assets/css/common.css?v=20260425-nav5" rel="stylesheet">
<?= izb_render_redesign_head() ?>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
<style>
:root{
  --admin-ink:#111827;
  --admin-muted:#667085;
  --admin-subtle:#98a2b3;
  --admin-line:#e4e7ec;
  --admin-soft:#f9fafb;
  --admin-panel:#ffffff;
  --admin-blue:#2563eb;
  --admin-blue-dark:#1d4ed8;
  --admin-green:#16a34a;
  --admin-amber:#d97706;
  --admin-red:#dc2626;
  --admin-shadow:0 18px 60px rgba(16,24,40,.08);
  --admin-radius:22px;
}
*{box-sizing:border-box}
body{
  min-height:100vh;
  margin:0;
  font-family:Inter,system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;
  color:var(--admin-ink);
  background:
    radial-gradient(circle at 8% 0%, rgba(37,99,235,.12) 0, transparent 30%),
    radial-gradient(circle at 92% 10%, rgba(22,163,74,.10) 0, transparent 28%),
    linear-gradient(180deg,#f8fafc 0%,#eef2f7 100%);
}
.admin-shell{width:min(1440px,calc(100% - 32px));margin:0 auto;padding:96px 0 48px}
.admin-topbar{display:flex;align-items:center;justify-content:space-between;gap:18px;margin-bottom:22px}
.eyebrow{display:inline-flex;align-items:center;gap:.45rem;padding:.35rem .7rem;border:1px solid rgba(37,99,235,.14);background:rgba(37,99,235,.08);color:#1d4ed8;border-radius:999px;font-size:.78rem;font-weight:800;margin-bottom:10px}
.eyebrow-dot{width:8px;height:8px;border-radius:50%;background:var(--admin-blue);display:inline-block}
h1{font-size:clamp(2.1rem,4vw,4rem);font-weight:900;letter-spacing:-.055em;line-height:.95;margin:0;color:#101828}
.lead{max-width:760px;color:var(--admin-muted);font-size:1.04rem;margin:.75rem 0 0}
.top-actions{display:flex;align-items:center;gap:10px;flex-wrap:wrap}.batch-refresh-form{display:inline-flex;margin:0}
.admin-btn{display:inline-flex;align-items:center;justify-content:center;gap:.45rem;border-radius:14px;padding:.82rem 1rem;font-weight:800;text-decoration:none;border:1px solid var(--admin-line);background:#fff;color:#344054;box-shadow:0 1px 2px rgba(16,24,40,.04);white-space:nowrap}
.admin-btn:hover{color:#111827;border-color:#cbd5e1;background:#f8fafc}
.admin-btn.primary{background:var(--admin-blue);border-color:var(--admin-blue);color:#fff}
.admin-btn.primary:hover{background:var(--admin-blue-dark);color:#fff}
.admin-btn.compact{padding:.55rem .75rem;border-radius:12px;font-size:.82rem}
.notice{border-radius:18px;border:0;box-shadow:0 10px 32px rgba(16,24,40,.08)}
.stats-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;margin:22px 0}
.stat-card{position:relative;overflow:hidden;background:rgba(255,255,255,.86);border:1px solid rgba(255,255,255,.9);border-radius:var(--admin-radius);box-shadow:var(--admin-shadow);padding:20px}
a.stat-card{display:block;text-decoration:none;color:inherit;transition:transform .18s ease,box-shadow .18s ease,border-color .18s ease}
a.stat-card:hover{transform:translateY(-2px);box-shadow:0 22px 70px rgba(16,24,40,.12);border-color:#bfdbfe;color:inherit}
.stat-card:after{content:"";position:absolute;right:-24px;top:-34px;width:120px;height:120px;border-radius:999px;background:rgba(37,99,235,.08)}
.stat-card.success:after{background:rgba(22,163,74,.10)}.stat-card.warning:after{background:rgba(217,119,6,.12)}
.stat-label{display:flex;align-items:center;gap:.55rem;color:var(--admin-muted);font-size:.76rem;font-weight:900;text-transform:uppercase;letter-spacing:.07em;position:relative;z-index:1}
.stat-icon{width:30px;height:30px;border-radius:10px;display:grid;place-items:center;background:#eef4ff;color:var(--admin-blue);font-size:1rem}.success .stat-icon{background:#ecfdf3;color:var(--admin-green)}.warning .stat-icon{background:#fffaeb;color:var(--admin-amber)}
.stat-value{display:block;font-size:2.25rem;font-weight:900;letter-spacing:-.05em;margin-top:10px;position:relative;z-index:1}
.price-tiers{margin:18px 0 24px;padding:20px;background:#fff;border:1px solid #e4e7ec;border-radius:22px;box-shadow:var(--admin-shadow)}
.price-tiers h2{font-size:1.3rem;font-weight:900;margin:0 0 6px}
.price-tiers p{color:var(--admin-muted);font-size:.89rem;margin:0}
.price-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin:18px 0}
.price-item{padding:17px;border-radius:16px;background:#f8fafc;border:1px solid #e2e8f0}
.price-item.highlight{background:#eff6ff;border-color:#bfdbfe}
.price-item .price-caption{display:block;font-size:.81rem;color:#475467;font-weight:750}
.price-item strong{font-size:2.1rem;letter-spacing:-.045em;line-height:1.35;display:block}
.price-item small{display:block;color:#64748b;font-size:.79rem}
.price-foot{display:flex;gap:14px;flex-wrap:wrap;justify-content:space-between;align-items:center}
.price-table{font-size:.86rem;color:#475467;margin:12px 0 0}
@media(max-width:1180px){.price-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:640px){.price-grid{grid-template-columns:1fr}}
.commission-priv{margin:18px 0 24px;padding:20px;background:#fff;border:1px solid #e2e8f0;border-radius:22px;box-shadow:var(--admin-shadow)}
.commission-priv h2{font-size:1.3rem;font-weight:900;margin:0 0 6px}
.commission-priv p{color:#667085;font-size:.88rem;margin:0 0 14px}
.commission-hero{display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;background:#f0f9ff;border:1px solid #bae6fd;border-radius:16px;padding:16px;margin:14px 0}
.commission-hero strong{display:block;font-size:2rem;font-weight:900;color:#0c4a6e}
.commission-hero small{color:#475569}
.commission-form{display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin:15px 0}
.commission-form select{max-width:190px}
.commission-table-wrap{overflow:auto}
.commission-table{width:100%;border-collapse:collapse;font-size:.86rem;min-width:710px}
.commission-table th,.commission-table td{padding:10px 12px;border-bottom:1px solid #e5e7eb;text-align:right;white-space:nowrap}
.commission-table th:first-child,.commission-table td:first-child{text-align:left}
.commission-table th{font-size:.78rem;color:#475569}
.commission-table td b{color:#0c4a6e}
.commission-footnote{margin-top:12px!important;font-size:.8rem!important}

.control-panel{background:rgba(255,255,255,.9);border:1px solid rgba(255,255,255,.92);border-radius:var(--admin-radius);box-shadow:var(--admin-shadow);padding:16px;margin-bottom:18px}
.filters{display:grid;grid-template-columns:minmax(260px,1.4fr) repeat(3,minmax(155px,.62fr)) auto;gap:12px;align-items:end}
.form-label{font-size:.78rem;text-transform:uppercase;letter-spacing:.06em;color:#475467;font-weight:900;margin-bottom:7px}
.form-control,.form-select{min-height:48px;border-radius:14px;border:1px solid #d0d5dd;background:#fff;color:#101828;font-weight:600;padding:.72rem .9rem;box-shadow:0 1px 2px rgba(16,24,40,.04)}
.form-control:focus,.form-select:focus{border-color:#84adff;box-shadow:0 0 0 4px rgba(37,99,235,.12)}
.filter-actions{display:flex;gap:8px}.filter-actions .admin-btn{min-height:48px}
.results-header{display:flex;align-items:center;justify-content:space-between;gap:12px;margin:18px 2px 12px;color:var(--admin-muted);font-size:.92rem}
.results-header b{color:#101828}.scroll-hint{font-size:.82rem;color:var(--admin-subtle)}
.user-list{display:grid;gap:12px}
.user-card{background:rgba(255,255,255,.94);border:1px solid rgba(255,255,255,.96);border-radius:20px;box-shadow:0 12px 42px rgba(16,24,40,.07);overflow:hidden}
.user-row{display:grid;grid-template-columns:minmax(270px,1.25fr) minmax(180px,.75fr) minmax(190px,.8fr) minmax(180px,.72fr) auto;gap:18px;align-items:center;padding:18px 18px 16px}
.user-cell{min-width:0}.user-identity{display:flex;align-items:center;gap:13px;min-width:0}.avatar{width:46px;height:46px;border-radius:16px;background:linear-gradient(135deg,#e0ecff,#f0fdf4);border:1px solid #e6edf7;display:grid;place-items:center;font-weight:900;color:#1d4ed8;flex:0 0 auto}.user-name{font-weight:900;letter-spacing:-.02em;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.user-email{font-size:.88rem;color:var(--admin-muted);word-break:break-all;margin-top:2px}.user-id{color:var(--admin-subtle);font-weight:800;margin-left:.25rem}.cell-title{font-size:.73rem;text-transform:uppercase;letter-spacing:.07em;color:var(--admin-subtle);font-weight:900;margin-bottom:7px}.meta-line{font-size:.84rem;color:#475467;line-height:1.55}.meta-line b{color:#101828}.status-badge{display:inline-flex;align-items:center;gap:7px;padding:.43rem .68rem;border-radius:999px;font-size:.8rem;font-weight:900;border:1px solid transparent;white-space:nowrap;line-height:1}.status-badge span{width:8px;height:8px;border-radius:999px;display:inline-block}.status-success{background:#ecfdf3;color:#067647;border-color:#abefc6}.status-success span{background:var(--admin-green)}.status-warning{background:#fffaeb;color:#b54708;border-color:#fedf89}.status-warning span{background:var(--admin-amber)}.status-danger{background:#fef3f2;color:#b42318;border-color:#fecdca}.status-danger span{background:var(--admin-red)}.status-neutral{background:#f2f4f7;color:#475467;border-color:#e4e7ec}.status-neutral span{background:#98a2b3}.details-toggle{appearance:none;border:0;background:transparent;color:var(--admin-blue);font-weight:900;padding:.6rem .1rem}.details-toggle::-webkit-details-marker{display:none}.details-toggle:after{content:"Details"}.user-card[open] .details-toggle:after{content:"Hide"}.details-panel{border-top:1px solid #eef2f6;background:linear-gradient(180deg,#fbfcfe,#fff);padding:16px 18px 18px}.details-grid{display:grid;grid-template-columns:1.1fr 1fr 1fr;gap:14px}.detail-box{border:1px solid #eef2f6;background:#fff;border-radius:16px;padding:14px;min-width:0}.detail-title{font-size:.75rem;text-transform:uppercase;letter-spacing:.07em;color:#667085;font-weight:900;margin-bottom:10px}.stripe-id{font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:.78rem;background:#f8fafc;border:1px solid #e4e7ec;border-radius:10px;padding:.2rem .42rem;display:inline-block;max-width:100%;overflow:hidden;text-overflow:ellipsis;vertical-align:bottom}.empty-state{background:#fff;border:1px dashed #cbd5e1;border-radius:22px;text-align:center;padding:46px 20px;color:var(--admin-muted);box-shadow:var(--admin-shadow)}.row-badges{display:flex;gap:7px;flex-wrap:wrap;margin-top:8px}.refresh-form{margin:0}.mobile-only{display:none}
@media(max-width:1180px){.stats-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.filters{grid-template-columns:1fr 1fr}.filter-actions{grid-column:1/-1}.user-row{grid-template-columns:1fr 1fr 1fr}.user-actions{grid-column:1/-1;display:flex;justify-content:flex-end}.details-grid{grid-template-columns:1fr 1fr}}
@media(max-width:760px){.admin-shell{width:min(100% - 20px,680px);padding-top:84px}.admin-topbar{align-items:flex-start;flex-direction:column}.stats-grid,.filters,.user-row,.details-grid{grid-template-columns:1fr}.stat-card{padding:18px}.user-row{gap:13px}.user-actions{justify-content:flex-start}.desktop-only{display:none}.mobile-only{display:inline}.filter-actions{flex-direction:column}.filter-actions .admin-btn{width:100%}.results-header{align-items:flex-start;flex-direction:column}.details-panel{padding:14px}.user-card{border-radius:18px}}
</style>
</head>
<body>
<?= izb_render_main_nav(['mode' => 'light']); ?>
<main class="admin-shell">
  <section class="admin-topbar">
    <div>
      <div class="eyebrow"><span class="eyebrow-dot"></span> Admin dashboard</div>
      <h1>Users & payments</h1>
      <p class="lead">Review registration, payment state, Stripe subscription status, premium access, billing IDs and webhook activity.</p>
    </div>
    <div class="top-actions">
      <a class="admin-btn" href="/manage_polls.php">Poll admin</a>
      <a class="admin-btn" href="/admin_users.php">Reset view</a>
      <?= admin_batch_refresh_form_html($hasActiveFilter ? 'Batch refresh filtered' : 'Batch refresh all Stripe users', $q, $statusFilter, $paymentFilter, $sort) ?>
    </div>
  </section>

  <?php if ($notice): ?><div class="alert alert-success notice"><?= admin_h($notice) ?><?= $batchContinueHtml ?></div><?php endif; ?>
  <?php if ($error): ?><div class="alert alert-danger notice"><?= admin_h($error) ?></div><?php endif; ?>

  <section class="stats-grid" aria-label="User statistics">
    <div class="stat-card"><div class="stat-label"><span class="stat-icon">👥</span>Total users</div><strong class="stat-value"><?= (int)$stats['total_users'] ?></strong></div>
    <div class="stat-card success"><div class="stat-label"><span class="stat-icon">✓</span>Registered</div><strong class="stat-value"><?= (int)$stats['registered_users'] ?></strong></div>
    <div class="stat-card success"><div class="stat-label"><span class="stat-icon">↻</span>Active Stripe</div><strong class="stat-value"><?= (int)$stats['active_subscriptions'] ?></strong></div>
    <a class="stat-card warning" href="/admin_users.php?payment=issues" title="Show every user with failed, canceled, refunded, unpaid, past due, incomplete or expired payment state"><div class="stat-label"><span class="stat-icon">!</span>Payment issues</div><strong class="stat-value"><?= (int)$stats['failed_payments'] ?></strong></a>
  </section>

  <section id="subscription-prices" class="price-tiers" aria-label="Тарифи на активните абонати">
    <h2>Тарифи на активните абонати</h2>
    <p>Групиране по реалната цена в Stripe, не по дата на регистрация. Включва активни абонаменти и пробни периоди; изключва отнет достъп.</p>
    <div class="price-grid">
      <div class="price-item"><span class="price-caption">Стара цена (под 6 €)</span><strong><?= (int)$pricingStats['legacy'] ?></strong><small>Активни абонати на стария месечен EUR план</small></div>
      <div class="price-item highlight"><span class="price-caption">Нова цена · 6,00 €/месец</span><strong><?= (int)$pricingStats['new'] ?></strong><small>Абонати с потвърдена цена от 6 евро</small></div>
      <div class="price-item"><span class="price-caption">Без установена цена</span><strong><?= (int)$pricingStats['unknown'] ?></strong><small>Нужна е проверка на цената в Stripe</small></div>
      <div class="price-item"><span class="price-caption">Други тарифи</span><strong><?= (int)$pricingStats['other'] ?></strong><small>Други валути, интервали или стойности</small></div>
    </div>
    <div class="price-foot">
      <div>
        <b>Общо с активен Stripe достъп: <?= (int)$pricingStats['total'] ?></b>
        <div class="price-table">Стара тарифа: <b><?= izb_subscription_price_eur((int)$pricingStats['legacy_cents']) ?></b>/мес. ·
          Нова тарифа: <b><?= izb_subscription_price_eur((int)$pricingStats['new_cents']) ?></b>/мес. ·
          Общо: <b><?= izb_subscription_price_eur((int)$pricingStats['legacy_cents'] + (int)$pricingStats['new_cents']) ?></b>/мес.</div>
        <div class="price-table">Месечна стойност по списъчни цени за статус „active“ (без trialing, отстъпки и корекции); не е Stripe отчет за реално получените плащания.
          Пробни абонаменти: <?= (int)$pricingStats['trialing'] ?> · Предстоящо спиране: <?= (int)$pricingStats['canceling'] ?></div>
        <?php if ($pricingStats['price_breakdown']): ?>
          <div class="price-table">Разбивка по точно установена цена:
            <?php foreach ($pricingStats['price_breakdown'] as $cents => $count): ?>
              <span class="badge rounded-pill text-bg-light border me-1"><?= izb_subscription_price_eur((int)$cents) ?>: <?= (int)$count ?></span>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
      <?php if ($pricingStats['unknown'] > 0): ?>
        <form method="POST" class="m-0">
          <input type="hidden" name="csrf_token" value="<?= admin_h(izb_csrf_token()) ?>">
          <input type="hidden" name="action" value="sync_subscription_prices">
          <input type="hidden" name="price_sync_cursor" value="<?= $priceSyncBatchWasFull ? (int)$priceSyncCursor : 0 ?>">
          <button type="submit" class="admin-btn primary"><?= $priceSyncBatchWasFull ? 'Продължи синхронизацията (следващите 20)' : 'Синхронизирай цени със Stripe (до 20)' ?></button>
        </form>
      <?php endif; ?>
    </div>
    <?php if ($pricingStats['unknown'] > 0): ?>
      <p class="mt-3">За точно преброяване натиснете „Синхронизирай цени“ и продължавайте с поредните 20 абоната. Ако след всички проверки останат непотвърдени, вижте грешките по-горе и проверете тези профили ръчно. Стандартното Batch refresh може да обнови Stripe статусите.</p>
    <?php endif; ?>
  </section>

  <?php if ($canViewMyCommission): ?>
  <section id="my-commission" class="commission-priv" aria-label="Лична комисиона от Stripe">
    <h2>Моята комисиона · 10%</h2>
    <p>Личен справочен панел. Само за вашия администраторски профил. Не извършва плащания или преводи.</p>
    <?php if ($commissionError): ?>
      <div class="alert alert-warning"><?= admin_h($commissionError) ?></div>
    <?php else: ?>
      <?php $currentCommission = $commissionReports[$commissionMonths[0]] ?? null; ?>
      <div class="commission-hero">
        <div><small>Дължимо за <?= admin_h($commissionMonths[0]) ?> (по последна проверка)</small>
          <strong><?= $currentCommission ? izb_commission_display_money((int)$currentCommission['commission_cents']) : '—' ?></strong>
          <small><?= $currentCommission ? 'Последно проверено: ' . admin_h($currentCommission['synced_at']) . ' UTC' : 'Натиснете „Обнови от Stripe“ за първоначално изчисление.' ?></small>
        </div>
        <div><small>Формула</small><strong>10%</strong><small>от действително получените EUR плащания минус успешни възстановявания</small></div>
      </div>
      <form method="POST" class="commission-form">
        <input type="hidden" name="csrf_token" value="<?= admin_h(izb_csrf_token()) ?>">
        <input type="hidden" name="action" value="sync_my_commission">
        <label for="commission-month" class="form-label m-0">Месец</label>
        <select id="commission-month" name="commission_month" class="form-select" required>
          <?php foreach ($commissionMonths as $m): ?>
            <option value="<?= admin_h($m) ?>"><?= admin_h($m) ?></option>
          <?php endforeach; ?>
        </select>
        <button class="admin-btn primary" type="submit">Обнови от Stripe</button>
      </form>
      <div class="commission-table-wrap">
        <table class="commission-table" aria-label="Комисиона по месеци">
          <thead><tr><th>Месец</th><th>Получено</th><th>Върнати</th><th>Нетно получено</th><th>Моите 10%</th><th>Обновено (UTC)</th></tr></thead>
          <tbody>
          <?php foreach ($commissionMonths as $m): ?>
            <?php $r = $commissionReports[$m] ?? null; ?>
            <tr>
              <td><?= admin_h($m) ?></td>
              <td><?= $r ? izb_commission_display_money((int)$r['charge_cents']) : '—' ?></td>
              <td><?= $r ? izb_commission_display_money((int)$r['refund_cents']) : '—' ?></td>
              <td><?= $r ? izb_commission_display_money((int)$r['net_cents']) : '—' ?></td>
              <td><b><?= $r ? izb_commission_display_money((int)$r['commission_cents']) : '—' ?></b></td>
              <td><?= $r ? admin_h($r['synced_at']) : 'Не е проверено' ?><?= $r && (int)$r['ignored_currency_count'] > 0 ? ' ⚠️ Друга валута: ' . (int)$r['ignored_currency_count'] : '' ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <p class="commission-footnote">Отчетът използва всички успешни, прихванати плащания в свързания Stripe акаунт, минус успешните refund операции, по месец в часовата зона на България. Включени са само EUR транзакции. Стойностите са преди Stripe такси, без неуспешни/неприхванати плащания. При refund през следващ месец корекцията е в месеца на refund. Резултатите са информационни и не следят реално извършени към вас разплащания; „дължимо“ означава изчислена комисиона, не потвърден непогасен баланс. Обновявайте текущия месец при нужда.</p>
    <?php endif; ?>
  </section>
  <?php endif; ?>

  <section class="control-panel">
    <form method="GET" class="filters">
      <div>
        <label class="form-label" for="q">Search</label>
        <input class="form-control" id="q" name="q" value="<?= admin_h($q) ?>" placeholder="Email, name, user ID, customer ID, subscription ID">
      </div>
      <div>
        <label class="form-label" for="status">Stripe status</label>
        <select class="form-select" id="status" name="status">
          <option value="">All statuses</option>
          <option value="none" <?= $statusFilter === 'none' ? 'selected' : '' ?>>No subscription row</option>
          <?php foreach ($knownStatuses as $known): ?>
            <option value="<?= admin_h($known) ?>" <?= $statusFilter === (string)$known ? 'selected' : '' ?>><?= admin_h($known) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="form-label" for="payment">Payment</label>
        <select class="form-select" id="payment" name="payment">
          <option value="">All payments</option>
          <option value="paid" <?= $paymentFilter === 'paid' ? 'selected' : '' ?>>Paid / active</option>
          <option value="issues" <?= $paymentFilter === 'issues' ? 'selected' : '' ?>>All payment issues</option>
          <option value="failed" <?= $paymentFilter === 'failed' ? 'selected' : '' ?>>Failed / canceled</option>
          <option value="refunded" <?= $paymentFilter === 'refunded' ? 'selected' : '' ?>>Refunded</option>
          <option value="none" <?= $paymentFilter === 'none' ? 'selected' : '' ?>>No payment</option>
        </select>
      </div>
      <div>
        <label class="form-label" for="sort">Sort by</label>
        <select class="form-select" id="sort" name="sort">
          <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Newest users</option>
          <option value="oldest" <?= $sort === 'oldest' ? 'selected' : '' ?>>Oldest users</option>
          <option value="email" <?= $sort === 'email' ? 'selected' : '' ?>>Email</option>
          <option value="status" <?= $sort === 'status' ? 'selected' : '' ?>>Stripe status</option>
          <option value="period_end" <?= $sort === 'period_end' ? 'selected' : '' ?>>Period end</option>
        </select>
      </div>
      <div class="filter-actions">
        <button class="admin-btn primary" type="submit">Filter</button>
        <a class="admin-btn" href="/admin_users.php">Clear</a>
      </div>
    </form>
  </section>

  <div class="results-header">
    <div>Showing <b><?= count($users) ?></b> users<?= !$hasActiveFilter && count($users) >= 250 ? ' (latest 250 — use a filter to show all matches)' : '' ?></div>
    <div class="scroll-hint">Batch refresh runs safely in chunks of up to 25 users. Open “Details” for single-user refresh.</div>
  </div>

  <?php if (!$users): ?>
    <section class="empty-state">
      <h2 class="h5 fw-bold mb-1">No users match these filters</h2>
      <p class="mb-0">Try another search term or clear the filters.</p>
    </section>
  <?php else: ?>
    <section class="user-list" aria-label="Users">
      <?php foreach ($users as $row):
        $sub = !empty($row['subscription_row_id']) ? $row : null;
        [$regClass, $regLabel] = admin_user_registered_label($row);
        [$payClass, $payLabel] = admin_payment_label($sub);
        [$accessClass, $accessLabel] = admin_access_label($sub);
        $display = trim((string)($row['username'] ?? '')) ?: 'User #' . (int)$row['id'];
        $stripeDisplay = izb_subscription_display($sub);
        $initialSource = trim((string)$display);
        $initial = function_exists('mb_substr') ? mb_strtoupper(mb_substr($initialSource, 0, 1, 'UTF-8'), 'UTF-8') : strtoupper(substr($initialSource, 0, 1));
      ?>
        <details class="user-card">
          <summary class="user-row">
            <div class="user-cell user-identity">
              <span class="avatar"><?= admin_h($initial ?: '#') ?></span>
              <span class="min-w-0">
                <span class="user-name"><?= admin_h($display) ?><span class="user-id">#<?= (int)$row['id'] ?></span></span>
                <span class="user-email"><?= admin_h($row['email'] ?? '') ?></span>
                <span class="row-badges">
                  <?php if (($row['user_type'] ?? '') === 'admin'): ?><?= admin_status_badge('warning', 'Admin') ?><?php endif; ?>
                  <?php if (!empty($row['account_deletion_requested_at'])): ?><?= admin_status_badge('danger', 'Deletion requested') ?><?php endif; ?>
                </span>
              </span>
            </div>

            <div class="user-cell">
              <div class="cell-title">Registration</div>
              <?= admin_status_badge($regClass, $regLabel) ?>
              <div class="meta-line mt-2">Login: <b><?= !empty($row['google_id']) ? 'Google' : (!empty($row['facebook_id']) ? 'Facebook' : 'Email') ?></b></div>
            </div>

            <div class="user-cell">
              <div class="cell-title">Payment</div>
              <?= admin_status_badge($payClass, $payLabel) ?>
              <div class="meta-line mt-2">Raw: <b><?= admin_h($row['latest_payment_status'] ?: '—') ?></b></div>
            </div>

            <div class="user-cell">
              <div class="cell-title">Stripe</div>
              <?= admin_status_badge($stripeDisplay['class'] ?? 'neutral', $stripeDisplay['label'] ?? 'No subscription') ?>
              <div class="meta-line mt-2">Access: <b><?= admin_h($accessLabel) ?></b></div>
            </div>

            <div class="user-actions">
              <span class="details-toggle" aria-hidden="true"></span>
            </div>
          </summary>

          <div class="details-panel">
            <div class="details-grid">
              <div class="detail-box">
                <div class="detail-title">User account</div>
                <div class="meta-line">Email verified: <b><?= !empty($row['email_verified_at']) ? admin_datetime($row['email_verified_at']) : 'No' ?></b></div>
                <div class="meta-line">Premium access: <?= admin_status_badge($accessClass, $accessLabel) ?></div>
                <?php if (!empty($row['account_deletion_requested_at'])): ?>
                  <div class="meta-line">Deletion requested: <b><?= admin_datetime($row['account_deletion_requested_at']) ?></b></div>
                  <div class="meta-line">Delete after: <b><?= admin_datetime($row['account_delete_after'] ?? '') ?></b></div>
                <?php endif; ?>
                <?php if (!empty($row['refunded_at'])): ?><div class="meta-line">Refund: <b><?= admin_datetime($row['refunded_at']) ?> <?= admin_h($row['refunded_amount'] ?? '') ?> <?= admin_h($row['refund_currency'] ?? '') ?></b></div><?php endif; ?>
              </div>

              <div class="detail-box">
                <div class="detail-title">Stripe IDs</div>
                <div class="meta-line">Customer: <?= $row['stripe_customer_id'] ? '<span class="stripe-id" title="' . admin_h($row['stripe_customer_id']) . '">' . admin_h($row['stripe_customer_id']) . '</span>' : '<b>—</b>' ?></div>
                <div class="meta-line">Subscription: <?= $row['stripe_subscription_id'] ? '<span class="stripe-id" title="' . admin_h($row['stripe_subscription_id']) . '">' . admin_h($row['stripe_subscription_id']) . '</span>' : '<b>—</b>' ?></div>
                <div class="meta-line">Текуща тарифа: <b><?= admin_h(izb_subscription_price_label($sub)) ?></b></div>
                <div class="meta-line">Price ID: <?= $row['stripe_price_id'] ? '<span class="stripe-id" title="' . admin_h($row['stripe_price_id']) . '">' . admin_h($row['stripe_price_id']) . '</span>' : '<b>—</b>' ?></div>
                <div class="meta-line">Invoice: <?= $row['latest_invoice_id'] ? '<span class="stripe-id" title="' . admin_h($row['latest_invoice_id']) . '">' . admin_h($row['latest_invoice_id']) . '</span>' : '<b>—</b>' ?></div>
              </div>

              <div class="detail-box">
                <div class="detail-title">Billing & webhooks</div>
                <div class="meta-line">Period end: <b><?= admin_datetime($row['current_period_end'] ?? '') ?></b></div>
                <div class="meta-line">Cancel at period end: <b><?= !empty($row['cancel_at_period_end']) ? 'Yes' : 'No' ?></b></div>
                <div class="meta-line">Cancel at: <b><?= admin_datetime($row['cancel_at'] ?? '') ?></b></div>
                <div class="meta-line">Ended: <b><?= admin_datetime($row['ended_at'] ?? '') ?></b></div>
                <hr class="my-2">
                <div class="meta-line">Last event: <b><?= admin_h($row['last_stripe_event_type'] ?: '—') ?></b></div>
                <div class="meta-line">Event time: <b><?= admin_datetime($row['last_stripe_event_at'] ?? '') ?></b></div>
                <div class="meta-line">DB updated: <b><?= admin_datetime($row['subscription_updated_at'] ?? '') ?></b></div>
              </div>
            </div>

            <div class="d-flex justify-content-end mt-3">
              <?php if (!empty($row['stripe_customer_id']) || !empty($row['stripe_subscription_id'])): ?>
                <form method="POST" class="refresh-form">
                  <input type="hidden" name="csrf_token" value="<?= admin_h(izb_csrf_token()) ?>">
                  <input type="hidden" name="action" value="refresh_stripe">
                  <input type="hidden" name="user_id" value="<?= (int)$row['id'] ?>">
                  <button class="admin-btn compact" type="submit">Refresh Stripe</button>
                </form>
              <?php else: ?>
                <span class="text-muted small">No Stripe customer/subscription to refresh</span>
              <?php endif; ?>
            </div>
          </div>
        </details>
      <?php endforeach; ?>
    </section>
  <?php endif; ?>
</main>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
