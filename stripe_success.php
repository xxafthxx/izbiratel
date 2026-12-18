<?php
require_once __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/backend/db_connection.php';
require_once __DIR__ . '/app/premium_access.php';
require_once __DIR__ . '/app/stripe.php';
require_once __DIR__ . '/app/nav_helpers.php';

$returnTo = izb_safe_return_path($_GET['return_to'] ?? '/', '/');
$sessionId = (string)($_GET['session_id'] ?? '');
$activationMessage = 'Абонаментът ви се активира. Ако не се отрази веднага, презаредете страницата след няколко секунди.';
$activationOk = false;

if ($sessionId !== '') {
    try {
        $checkout = izb_stripe_retrieve_checkout_session($sessionId);
        $subscriptionId = '';
        $status = 'inactive';
        $periodEndRaw = null;
        $priceId = '';

        if (is_array($checkout['subscription'] ?? null)) {
            $subscriptionId = (string)($checkout['subscription']['id'] ?? '');
            $status = (string)($checkout['subscription']['status'] ?? 'inactive');
            $periodEndRaw = $checkout['subscription']['current_period_end'] ?? null;
            $priceId = (string)($checkout['subscription']['items']['data'][0]['price']['id'] ?? '');
        } else {
            $subscriptionId = (string)($checkout['subscription'] ?? '');
        }

        if ($subscriptionId !== '' && !in_array($status, ['active', 'trialing'], true)) {
            $sub = izb_stripe_retrieve_subscription($subscriptionId);
            $status = (string)($sub['status'] ?? 'inactive');
            $periodEndRaw = $sub['current_period_end'] ?? $periodEndRaw;
            $priceId = (string)($sub['items']['data'][0]['price']['id'] ?? $priceId);
        }

        $currentPeriodEnd = null;
        if ($periodEndRaw !== null && ctype_digit((string)$periodEndRaw)) {
            $currentPeriodEnd = gmdate('Y-m-d H:i:s', (int)$periodEndRaw);
        }

        $metaUserId = (int)($checkout['metadata']['user_id'] ?? 0);
        $sessionUserId = izb_current_user_id();
        $userId = $sessionUserId > 0 ? $sessionUserId : $metaUserId;

        if ($userId > 0 && in_array($status, ['active', 'trialing'], true)) {
            izb_refresh_user_subscription_from_stripe($pdo, $userId, (string)($checkout['customer'] ?? ''), $subscriptionId ?: null, [
                'checkout_session_id' => $sessionId,
                'last_stripe_event_type' => 'stripe_success.sync',
                'last_stripe_event_at' => gmdate('Y-m-d H:i:s'),
            ]);
            $activationOk = true;
            $activationMessage = 'Абонаментът ви е активен.';
        } else {
            $activationMessage = 'Плащането е отчетено, но абонаментът още не е потвърден локално. Проверете webhook настройката и опитайте да презаредите страницата.';
        }
    } catch (Throwable $e) {
        $activationMessage = 'Плащането е отчетено, но не успяхме да синхронизираме абонамента веднага. Проверете webhook настройката и опитайте пак след малко.';
    }
}
?>
<!DOCTYPE html>
<html lang="bg">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
<link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
<link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
<link rel="icon" type="image/png" sizes="16x16" href="/favicon-16x16.png">
<link rel="manifest" href="/site.webmanifest">
  <title>Успешен абонамент</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="/assets/css/common.css?v=20260425-nav5" rel="stylesheet"><?= izb_render_redesign_head() ?>
</head>
<body class="bg-light">
  <?= izb_render_main_nav(['mode' => 'dark']); ?>
  <div class="container py-5" style="padding-top:7rem!important;">
    <div class="card p-4">
      <h1 class="h3">Плащането е успешно</h1>
      <p><?= htmlspecialchars($activationMessage) ?></p>
      <?php if ($sessionId): ?>
        <p class="text-muted">Сесия: <?= htmlspecialchars($sessionId) ?></p>
      <?php endif; ?>
      <?php if (!$activationOk): ?>
        <div class="alert alert-warning mb-3">
          Ако след връщане към анкетата пак ви иска абонамент, най-вероятно липсва или е грешен <code>STRIPE_WEBHOOK_SECRET</code>.
        </div>
      <?php endif; ?>
      <a class="btn btn-primary" href="<?= htmlspecialchars($returnTo) ?>">Обратно към анкетата</a>
    </div>
  </div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
