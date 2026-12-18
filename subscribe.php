<?php
require_once __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/backend/db_connection.php';
require_once __DIR__ . '/app/premium_access.php';
require_once __DIR__ . '/app/google_auth.php';
require_once __DIR__ . '/app/nav_helpers.php';

$returnTo = izb_safe_return_path($_GET['return_to'] ?? '/', '/');
$loggedIn = izb_current_user_id() > 0;
$sub = $loggedIn ? izb_get_subscription($pdo, izb_current_user_id()) : null;
$hasPremium = $loggedIn ? izb_user_has_premium($pdo, izb_current_user_id()) : false;
$statusInfo = izb_subscription_display($sub);
$error = (string)($_GET['error'] ?? '');
$registered = isset($_GET['registered']);
$emailVerified = isset($_GET['email_verified']);
$googleEnabled = izb_google_is_configured();

function izb_fmt_amount(?int $amount, ?string $currency): string {
    if (!$amount || $amount <= 0) return '';
    $cur = strtoupper($currency ?: 'EUR');
    return number_format($amount / 100, 2) . ' ' . $cur;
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
<title>Абонамент | ИзбирателБГ</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="/assets/css/common.css?v=20260425-nav5" rel="stylesheet"><?= izb_render_redesign_head() ?>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
:root{--blue:#2563eb;--ink:#172033;--muted:#64748b;--soft:#eff3f8;--ok:#16a34a;--warn:#d97706;--bad:#dc2626}*{box-sizing:border-box}body{background:radial-gradient(circle at top,#fff 0%,#eff3f8 45%,#e8edf5 100%);font-family:Inter,sans-serif;color:var(--ink);min-height:100vh}.wrap{max-width:1140px;margin:0 auto;padding:96px 12px 42px}.layout{display:grid;grid-template-columns:1.06fr .94fr;gap:26px}.panel{background:rgba(255,255,255,.92);border:1px solid rgba(255,255,255,.95);border-radius:28px;box-shadow:0 24px 70px rgba(15,23,42,.1);overflow:hidden}.left{padding:34px;background:linear-gradient(160deg,#0f213c 0%,#173c68 45%,#215d9e 100%);color:#fff}.right{padding:30px}.kicker{display:inline-flex;padding:.5rem .85rem;border-radius:999px;background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.14);font-size:.85rem;font-weight:700}.left h1{font-size:clamp(2rem,3vw,3rem);line-height:1.02;margin:1rem 0 .85rem;font-weight:800}.left p{color:rgba(255,255,255,.82);max-width:34rem}.feature-list{display:grid;gap:14px;margin-top:28px}.feature{display:flex;gap:12px;align-items:flex-start;padding:16px;border-radius:18px;background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.1)}.feature-icon{width:34px;height:34px;display:grid;place-items:center;border-radius:12px;background:rgba(255,255,255,.13);font-weight:800}.feature strong{display:block;margin-bottom:2px}.price-card{padding:8px}.price{font-weight:800;font-size:clamp(2.5rem,5vw,4rem);letter-spacing:-.05em;margin:18px 0 4px}.price small{font-size:1rem;color:var(--muted);letter-spacing:0;font-weight:700}.price-tax-note{font-size:.9rem;color:var(--muted);font-weight:700;margin:0 0 12px}.status-pill{display:inline-flex;align-items:center;gap:8px;padding:.55rem .85rem;border-radius:999px;font-weight:800;font-size:.86rem;border:1px solid transparent}.status-dot{width:9px;height:9px;border-radius:999px;display:inline-block}.status-success{background:rgba(22,163,74,.1);color:#166534;border-color:rgba(22,163,74,.18)}.status-success .status-dot{background:var(--ok)}.status-warning{background:rgba(217,119,6,.11);color:#92400e;border-color:rgba(217,119,6,.18)}.status-warning .status-dot{background:var(--warn)}.status-danger{background:rgba(220,38,38,.1);color:#991b1b;border-color:rgba(220,38,38,.18)}.status-danger .status-dot{background:var(--bad)}.status-neutral{background:#f8fafc;color:#475569;border-color:#e2e8f0}.status-neutral .status-dot{background:#94a3b8}.subscription-state{margin:18px 0;padding:16px;border-radius:20px;border:1px solid #e2e8f0;background:#f8fafc}.subscription-state.success{border-color:rgba(22,163,74,.18);background:rgba(22,163,74,.055)}.subscription-state.warning{border-color:rgba(217,119,6,.2);background:rgba(217,119,6,.065)}.subscription-state.danger{border-color:rgba(220,38,38,.2);background:rgba(220,38,38,.06)}.subscription-state.neutral{border-color:#e2e8f0;background:#f8fafc}.state-title{font-weight:800;margin-bottom:4px}.state-message{color:#475569;font-size:.95rem;margin:0}.state-grid{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:14px}.state-item{background:rgba(255,255,255,.72);border:1px solid rgba(148,163,184,.18);border-radius:14px;padding:10px}.state-item span{display:block;color:#64748b;font-size:.78rem;font-weight:700}.state-item strong{display:block;font-size:.92rem;word-break:break-word}.check-list{list-style:none;padding:0;margin:20px 0;display:grid;gap:12px}.check-list li{display:flex;gap:10px;align-items:flex-start}.dot{width:24px;height:24px;border-radius:999px;background:#e0efff;color:#1d4ed8;display:grid;place-items:center;font-weight:800;flex:0 0 24px}.mini-note{background:#f8fafc;border:1px solid #e2e8f0;color:#475569;border-radius:18px;padding:14px}.cta-stack{display:grid;gap:12px;margin-top:18px}.btn{border-radius:14px;padding:.9rem 1rem;font-weight:800}.btn-primary{background:#2563eb;border-color:#2563eb}.google-btn{display:flex;align-items:center;justify-content:center;gap:10px;text-decoration:none;border:1px solid #d7dee9;background:#fff;color:#172033;border-radius:14px;padding:.88rem 1rem;font-weight:800}.tiny-muted{font-size:.82rem;color:#64748b}.raw-status{font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:.78rem;background:#f1f5f9;border-radius:999px;padding:.2rem .5rem;color:#475569}@media(max-width:900px){.layout{grid-template-columns:1fr}.wrap{padding:86px 12px 24px}.left,.right{padding:24px}.state-grid{grid-template-columns:1fr}.navbar-collapse{padding-top:10px}}

/* Subscribe page mobile cleanup */
/* Subscribe page: standalone card without blue side panel */
.layout{display:block;max-width:720px;margin:0 auto;}
.panel.left{display:none !important;}
.panel.right{border-radius:28px;}
@media(max-width:900px){
  .layout{display:block;}
  .panel.left{display:none !important;}
  .panel.right{border-radius:24px;}
}
</style>
</head>
<body>
<?= izb_render_main_nav(['mode' => 'light']); ?>

<div class="wrap">
  <div class="layout">
    <div class="panel left">
      <span class="kicker">Платен достъп</span>
      <h1>Гласуване и пълни резултати с един абонамент.</h1>
      <p>Разглеждането на анкетите е свободно. За да гласувате и да виждате пълните резултати, е нужен активен месечен абонамент.</p>
      <div class="feature-list">
        <div class="feature"><div class="feature-icon">✓</div><div><strong>Гласувате във всички анкети</strong><span class="text-white-50 small">Достъп до всяка активна анкета в платформата.</span></div></div>
        <div class="feature"><div class="feature-icon">↺</div><div><strong>Променяте гласа си</strong><span class="text-white-50 small">Докато гласуването е активно, можете да редактирате избора си.</span></div></div>
        <div class="feature"><div class="feature-icon">📊</div><div><strong>Виждате пълни резултати</strong><span class="text-white-50 small">Проценти и разпределение на отговорите за всички анкети.</span></div></div>
      </div>
    </div>

    <div class="panel right">
      <?php if ($emailVerified): ?><div class="alert alert-success">Имейлът е потвърден успешно. Можете да активирате абонамента си.</div><?php endif; ?>
      <?php if ($registered): ?><div class="alert alert-success">Профилът е създаден успешно. Остава да активирате абонамента.</div><?php endif; ?>
      <?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>

      <div class="price-card">
        <?php if ($loggedIn): ?>
          <div class="mb-3 d-flex justify-content-between align-items-start gap-3 flex-wrap">
            <div>
              <div class="text-muted small mb-1">Влезли сте като</div>
              <div class="fw-bold fs-5"><?= htmlspecialchars(izb_current_username() ?: izb_current_user_email()) ?></div>
            </div>
            <div>
              <span class="status-pill status-<?= htmlspecialchars($statusInfo['class']) ?>"><span class="status-dot"></span><?= htmlspecialchars($statusInfo['label']) ?></span>
            </div>
          </div>

          <div class="subscription-state <?= htmlspecialchars($statusInfo['class']) ?>">
            <div class="state-title">Статус от Stripe</div>
            <p class="state-message"><?= htmlspecialchars($statusInfo['message']) ?></p>
            <?php if ($sub): ?>
              <div class="state-grid">
                <div class="state-item"><span>Stripe статус</span><strong><?= htmlspecialchars($sub['status'] ?? 'inactive') ?></strong></div>
                <div class="state-item"><span>Достъп</span><strong><?= $hasPremium ? 'Активен' : 'Спрян / неактивен' ?></strong></div>
                <?php if (!empty($sub['current_period_end'])): ?><div class="state-item"><span>Край на периода</span><strong><?= htmlspecialchars($sub['current_period_end']) ?></strong></div><?php endif; ?>
                <?php if (!empty($sub['canceled_at'])): ?><div class="state-item"><span>Отказан на</span><strong><?= htmlspecialchars($sub['canceled_at']) ?></strong></div><?php endif; ?>
                <?php if (!empty($sub['ended_at'])): ?><div class="state-item"><span>Прекратен на</span><strong><?= htmlspecialchars($sub['ended_at']) ?></strong></div><?php endif; ?>
                <?php if (!empty($sub['latest_payment_status'])): ?><div class="state-item"><span>Последно плащане</span><strong><?= htmlspecialchars($sub['latest_payment_status']) ?></strong></div><?php endif; ?>
                <?php if (!empty($sub['refunded_at'])): ?><div class="state-item"><span>Refund</span><strong><?= htmlspecialchars($sub['refunded_at']) ?><?= izb_fmt_amount((int)($sub['refunded_amount'] ?? 0), $sub['refund_currency'] ?? null) ? ' · ' . htmlspecialchars(izb_fmt_amount((int)$sub['refunded_amount'], $sub['refund_currency'] ?? null)) : '' ?></strong></div><?php endif; ?>
                <?php if (!empty($sub['last_stripe_event_type'])): ?><div class="state-item"><span>Последно Stripe събитие</span><strong><?= htmlspecialchars($sub['last_stripe_event_type']) ?></strong></div><?php endif; ?>
              </div>
            <?php endif; ?>
          </div>
        <?php endif; ?>

        <div class="price">€6 <small>/ месец</small></div>
        <div class="price-tax-note">Крайна обща цена за нови абонати - без допълнителна такса от сайта.</div>
        <ul class="check-list">
          <li><span class="dot">✓</span><span>Достъп до гласуване във всички анкети</span></li>
          <li><span class="dot">✓</span><span>Пълни резултати и разбивки</span></li>
          <li><span class="dot">✓</span><span>Управление на абонамента през Stripe</span></li>
        </ul>
        <div class="mini-note mt-4">Безплатно остават видими самите анкети и общият брой гласували.</div>

        <div class="cta-stack">
          <?php if (!$loggedIn): ?>
            <?php if ($googleEnabled): ?>
              <a class="google-btn" href="/backend/google_login.php?return_to=<?= urlencode('/subscribe?return_to=' . urlencode($returnTo)) ?>">Вход / регистрация с Google</a>
            <?php endif; ?>
            <a class="btn btn-primary" href="/login?return_to=<?= urlencode('/subscribe?return_to=' . urlencode($returnTo)) ?>">Вход</a>
            <a class="btn btn-outline-primary" href="/register?return_to=<?= urlencode($returnTo) ?>">Регистрация</a>
          <?php elseif ($hasPremium): ?>
            <a class="btn btn-primary" href="<?= htmlspecialchars($returnTo) ?>">Продължи към анкетата</a>
            <?php if (!empty($sub['stripe_customer_id'])): ?>
              <form method="POST" action="/backend/create_billing_portal_session.php" class="m-0">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(izb_csrf_token()) ?>">
                <input type="hidden" name="return_to" value="<?= htmlspecialchars($returnTo) ?>">
                <button type="submit" class="btn btn-outline-secondary w-100">Управление на абонамента</button>
              </form>
            <?php endif; ?>
          <?php else: ?>
            <form method="POST" action="/backend/create_checkout_session.php" class="m-0">
              <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(izb_csrf_token()) ?>">
              <input type="hidden" name="return_to" value="<?= htmlspecialchars($returnTo) ?>">
              <button type="submit" class="btn btn-primary w-100">Активирай абонамента</button>
            </form>
            <?php if (!empty($sub['stripe_customer_id'])): ?>
              <form method="POST" action="/backend/create_billing_portal_session.php" class="m-0">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(izb_csrf_token()) ?>">
                <input type="hidden" name="return_to" value="<?= htmlspecialchars($returnTo) ?>">
                <button type="submit" class="btn btn-outline-secondary w-100">Отвори Stripe портала</button>
              </form>
            <?php endif; ?>
            <a class="btn btn-outline-secondary" href="<?= htmlspecialchars($returnTo) ?>">Назад</a>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/bodymovin/5.9.6/lottie.min.js"></script>
<script>
(function(){
  const box = document.getElementById("hamburgerLottie");
  const nav = document.getElementById("navbarNav");
  if (!box || !nav || typeof lottie === "undefined") return;
  const anim = lottie.loadAnimation({ container: box, renderer: "svg", loop: false, autoplay: false, path: "/assets/lottie/hamburger.json" });
  anim.setSpeed(2);
  nav.addEventListener("show.bs.collapse", function(){ anim.setDirection(1); anim.play(); });
  nav.addEventListener("hide.bs.collapse", function(){ anim.setDirection(-1); anim.play(); });
})();
</script>
</body>
</html>
