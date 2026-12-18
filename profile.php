<?php
require_once __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/backend/db_connection.php';
require_once __DIR__ . '/app/premium_access.php';
require_once __DIR__ . '/app/nav_helpers.php';
require_once __DIR__ . '/app/user_schema.php';
require_once __DIR__ . '/app/account_deletion.php';

$returnTo = izb_safe_return_path($_GET['return_to'] ?? $_POST['return_to'] ?? '/questions', '/questions');
if (izb_current_user_id() <= 0) {
    izb_redirect('/login?return_to=' . urlencode('/profile?return_to=' . urlencode($returnTo)));
}

$userId = izb_current_user_id();
$notice = '';
$error = (string)($_GET['error'] ?? '');

function izb_profile_flash_redirect(string $type, string $message, string $returnTo): void {
    $param = $type === 'error' ? 'error' : 'notice';
    izb_redirect('/profile?' . $param . '=' . urlencode($message) . '&return_to=' . urlencode($returnTo));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    izb_require_csrf($_POST['csrf_token'] ?? null);
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'update_name') {
        $name = trim((string)($_POST['username'] ?? ''));
        if ($name === '' || mb_strlen($name) < 2 || mb_strlen($name) > 80) {
            izb_profile_flash_redirect('error', 'Моля, въведете валидно име и фамилия.', $returnTo);
        }
        izb_drop_unique_username_indexes($pdo);
        $stmt = $pdo->prepare('UPDATE users SET username = ? WHERE id = ?');
        $stmt->execute([$name, $userId]);
        $_SESSION['username'] = $name;
        izb_profile_flash_redirect('notice', 'Името е обновено успешно.', $returnTo);
    }

    if ($action === 'update_email') {
        $email = trim((string)($_POST['email'] ?? ''));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            izb_profile_flash_redirect('error', 'Моля, въведете валиден имейл адрес.', $returnTo);
        }
        $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1');
        $stmt->execute([$email, $userId]);
        if ($stmt->fetch()) {
            izb_profile_flash_redirect('error', 'Този имейл вече се използва от друг профил.', $returnTo);
        }
        $stmt = $pdo->prepare('UPDATE users SET email = ? WHERE id = ?');
        $stmt->execute([$email, $userId]);
        $_SESSION['user_email'] = $email;
        izb_profile_flash_redirect('notice', 'Имейл адресът е обновен успешно.', $returnTo);
    }

    if ($action === 'delete_account') {
        $confirm = trim((string)($_POST['delete_confirm'] ?? ''));
        if ($confirm !== 'DELETE') {
            izb_profile_flash_redirect('error', 'За изтриване на профила въведете DELETE.', $returnTo);
        }
        try {
            $result = izb_request_account_deletion($pdo, $userId);
            izb_clear_remember_me_cookie();
            $_SESSION = [];
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_destroy();
            }
            if (($result['mode'] ?? '') === 'scheduled') {
                $when = !empty($result['delete_after']) ? (' на ' . $result['delete_after']) : ' в края на платения период';
                izb_redirect('/login?notice=' . urlencode('Абонаментът е отказан в Stripe. Профилът ще бъде изтрит' . $when . '.'));
            }
            izb_redirect('/login?notice=' . urlencode('Профилът беше изтрит успешно.'));
        } catch (Throwable $e) {
            error_log('Account deletion request failed for user_id=' . $userId . ': ' . $e->getMessage());
            izb_profile_flash_redirect('error', 'Не успяхме да изтрием профила. Моля, опитайте отново или се свържете с поддръжката.', $returnTo);
        }
    }

    if ($action === 'update_password') {
        $currentPassword = (string)($_POST['current_password'] ?? '');
        $newPassword = (string)($_POST['new_password'] ?? '');
        $confirmPassword = (string)($_POST['confirm_password'] ?? '');

        $stmt = $pdo->prepare('SELECT password FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$userId]);
        $hash = (string)($stmt->fetchColumn() ?: '');

        if ($hash !== '' && !password_verify($currentPassword, $hash)) {
            izb_profile_flash_redirect('error', 'Текущата парола не е правилна.', $returnTo);
        }
        if (strlen($newPassword) < 8) {
            izb_profile_flash_redirect('error', 'Новата парола трябва да е поне 8 символа.', $returnTo);
        }
        if (!hash_equals($newPassword, $confirmPassword)) {
            izb_profile_flash_redirect('error', 'Потвърждението на паролата не съвпада.', $returnTo);
        }

        $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare('UPDATE users SET password = ? WHERE id = ?');
        $stmt->execute([$newHash, $userId]);
        izb_profile_flash_redirect('notice', 'Паролата е обновена успешно.', $returnTo);
    }
}

$notice = (string)($_GET['notice'] ?? '');
$stmt = $pdo->prepare('SELECT id, username, email, user_type, avatar_url FROM users WHERE id = ? LIMIT 1');
$stmt->execute([$userId]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$user) {
    session_destroy();
    izb_redirect('/login');
}

$sub = izb_get_subscription($pdo, $userId);
$hasStripeCustomer = !empty($sub['stripe_customer_id']);
$hasActiveSubscription = izb_subscription_has_active_access($sub);
$pendingDeletion = izb_user_deletion_pending($pdo, $userId);
$displayName = trim((string)($user['username'] ?? '')) ?: 'Потребител';
$email = trim((string)($user['email'] ?? ''));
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
<title>Профил | Избирател</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="/assets/css/common.css?v=20260425b" rel="stylesheet"><?= izb_render_redesign_head() ?>
<link rel="stylesheet" href="assets/vendor/fontawesome/css/all.min.css">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
:root{--ink:#172033;--muted:#64748b;--soft:#f4f7fb;--line:#e2e8f0;--green:#16a34a;--blue:#2563eb}*{box-sizing:border-box}body{min-height:100vh;background:radial-gradient(circle at top,#fff 0%,#f3f6fb 48%,#e8edf5 100%);font-family:Inter,sans-serif;color:var(--ink)}.wrap{width:min(920px,calc(100% - 24px));margin:0 auto;padding:96px 0 42px}.profile-card{background:rgba(255,255,255,.94);border:1px solid rgba(255,255,255,.95);border-radius:28px;box-shadow:0 24px 70px rgba(15,23,42,.10);overflow:hidden}.profile-head{padding:28px 30px 18px;border-bottom:1px solid var(--line);display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap}.profile-title{font-weight:800;font-size:clamp(1.6rem,3vw,2.25rem);letter-spacing:-.03em;margin:0}.status-inline{display:inline-flex;align-items:center;gap:8px;padding:.48rem .78rem;border-radius:999px;border:1px solid rgba(22,163,74,.18);background:rgba(22,163,74,.08);color:#166534;font-size:.86rem;font-weight:800}.status-inline::before{content:"";width:8px;height:8px;border-radius:50%;background:var(--green)}.profile-body{padding:18px 30px 30px}.field-list{display:grid;gap:12px}.profile-field{border:1px solid var(--line);background:#f8fafc;border-radius:18px;padding:15px 16px;transition:border-color .2s ease,background-color .2s ease,box-shadow .2s ease}.profile-field:hover{border-color:#cbd5e1;background:#fff;box-shadow:0 10px 28px rgba(15,23,42,.055)}.field-top{display:flex;align-items:center;justify-content:space-between;gap:12px}.field-label{display:block;color:var(--muted);font-size:.78rem;font-weight:800;text-transform:uppercase;letter-spacing:.05em;margin-bottom:3px}.field-value{font-size:1.02rem;font-weight:800;word-break:break-word}.edit-btn{width:38px;height:38px;border-radius:14px;border:1px solid #dbe3ef;background:#fff;color:#2563eb;display:inline-grid;place-items:center;transition:transform .18s ease,border-color .18s ease,background-color .18s ease}.edit-btn:hover{transform:translateY(-1px);border-color:#bfdbfe;background:#eff6ff}.edit-panel{display:none;margin-top:14px;padding-top:14px;border-top:1px dashed #cbd5e1}.profile-field.is-editing .edit-panel{display:block}.form-control{border-radius:13px;border-color:#d7dee9;padding:.78rem .9rem}.form-control:focus{box-shadow:0 0 0 .2rem rgba(37,99,235,.12);border-color:#93c5fd}.actions{display:flex;gap:12px;flex-wrap:wrap;margin-top:20px}.btn{border-radius:14px;padding:.86rem 1rem;font-weight:800}.btn-primary{background:#2563eb;border-color:#2563eb}.btn-outline-secondary{border-color:#cbd5e1;color:#334155;background:#fff}.btn-outline-secondary:hover{background:#f8fafc;color:#172033;border-color:#94a3b8}.alert{border-radius:18px}.tiny-hint{font-size:.82rem;color:#64748b;margin-top:8px}.field-actions{display:flex;gap:10px;flex-wrap:wrap;margin-top:12px}.danger-zone{margin-top:26px;padding:18px;border:1px solid rgba(220,38,38,.22);background:rgba(254,242,242,.82);border-radius:20px}.danger-zone h2{font-size:1.05rem;font-weight:800;color:#991b1b;margin:0 0 6px}.danger-zone p{color:#7f1d1d;margin-bottom:12px}.btn-danger{background:#dc2626;border-color:#dc2626}.btn-danger:hover{background:#b91c1c;border-color:#b91c1c}.pending-delete{border-radius:18px;border:1px solid rgba(217,119,6,.25);background:rgba(255,251,235,.9);color:#92400e;padding:14px;margin-bottom:16px;font-weight:700}@media(max-width:768px){.wrap{padding:86px 0 24px}.profile-head,.profile-body{padding-left:18px;padding-right:18px}.actions{display:grid}.actions .btn,.actions form{width:100%}.actions form .btn{width:100%}.navbar-collapse{padding-top:10px}.navbar-nav{align-items:flex-start!important}}
</style>
</head>
<body>
<?= izb_render_main_nav(['mode' => 'light']); ?>
<main class="wrap">
  <section class="profile-card">
    <div class="profile-head">
      <div>
        <h1 class="profile-title">Профил</h1>
        <div class="tiny-hint">Управлявайте основните данни за профила си.</div>
      </div>
      <span class="status-inline">Активен</span>
    </div>
    <div class="profile-body">
      <?php if ($notice): ?><div class="alert alert-success mb-3"><?= htmlspecialchars($notice) ?></div><?php endif; ?>
      <?php if ($error): ?><div class="alert alert-danger mb-3"><?= htmlspecialchars($error) ?></div><?php endif; ?>
      <?php if ($pendingDeletion): ?>
        <div class="pending-delete">Профилът е заявен за изтриване<?= !empty($pendingDeletion['account_delete_after']) ? ' след ' . htmlspecialchars($pendingDeletion['account_delete_after']) : '' ?>. Абонаментът е отказан и профилът ще бъде премахнат след края на платения период.</div>
      <?php endif; ?>

      <div class="field-list">
        <div class="profile-field" data-edit-field>
          <div class="field-top">
            <div><span class="field-label">Име и фамилия</span><div class="field-value"><?= htmlspecialchars($displayName) ?></div></div>
            <button class="edit-btn" type="button" data-edit-toggle aria-label="Редакция на име"><i class="fa-solid fa-pen"></i></button>
          </div>
          <div class="edit-panel">
            <form method="POST">
              <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(izb_csrf_token()) ?>">
              <input type="hidden" name="return_to" value="<?= htmlspecialchars($returnTo) ?>">
              <input type="hidden" name="action" value="update_name">
              <label class="form-label fw-semibold" for="profileName">Ново име и фамилия</label>
              <input class="form-control" id="profileName" name="username" type="text" value="<?= htmlspecialchars($displayName) ?>" autocomplete="name" required>
              <div class="field-actions"><button class="btn btn-primary" type="submit">Запази</button><button class="btn btn-outline-secondary" type="button" data-edit-cancel>Отказ</button></div>
            </form>
          </div>
        </div>

        <div class="profile-field" data-edit-field>
          <div class="field-top">
            <div><span class="field-label">Имейл адрес</span><div class="field-value"><?= htmlspecialchars($email) ?></div></div>
            <button class="edit-btn" type="button" data-edit-toggle aria-label="Редакция на имейл"><i class="fa-solid fa-pen"></i></button>
          </div>
          <div class="edit-panel">
            <form method="POST">
              <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(izb_csrf_token()) ?>">
              <input type="hidden" name="return_to" value="<?= htmlspecialchars($returnTo) ?>">
              <input type="hidden" name="action" value="update_email">
              <label class="form-label fw-semibold" for="profileEmail">Нов имейл адрес</label>
              <input class="form-control" id="profileEmail" name="email" type="email" value="<?= htmlspecialchars($email) ?>" autocomplete="email" required>
              <div class="field-actions"><button class="btn btn-primary" type="submit">Запази</button><button class="btn btn-outline-secondary" type="button" data-edit-cancel>Отказ</button></div>
            </form>
          </div>
        </div>

        <div class="profile-field" data-edit-field>
          <div class="field-top">
            <div><span class="field-label">Парола</span><div class="field-value">••••••••</div></div>
            <button class="edit-btn" type="button" data-edit-toggle aria-label="Редакция на парола"><i class="fa-solid fa-pen"></i></button>
          </div>
          <div class="edit-panel">
            <form method="POST">
              <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(izb_csrf_token()) ?>">
              <input type="hidden" name="return_to" value="<?= htmlspecialchars($returnTo) ?>">
              <input type="hidden" name="action" value="update_password">
              <div class="row g-3">
                <div class="col-md-4"><label class="form-label fw-semibold" for="currentPassword">Текуща парола</label><input class="form-control" id="currentPassword" name="current_password" type="password" autocomplete="current-password" required></div>
                <div class="col-md-4"><label class="form-label fw-semibold" for="newPassword">Нова парола</label><input class="form-control" id="newPassword" name="new_password" type="password" autocomplete="new-password" required></div>
                <div class="col-md-4"><label class="form-label fw-semibold" for="confirmPassword">Потвърждение</label><input class="form-control" id="confirmPassword" name="confirm_password" type="password" autocomplete="new-password" required></div>
              </div>
              <p class="tiny-hint">Паролата трябва да бъде поне 8 символа.</p>
              <div class="field-actions"><button class="btn btn-primary" type="submit">Запази</button><button class="btn btn-outline-secondary" type="button" data-edit-cancel>Отказ</button></div>
            </form>
          </div>
        </div>
      </div>

      <div class="actions">
        <a class="btn btn-primary" href="<?= htmlspecialchars($returnTo) ?>">Продължи към анкетата</a>
        <?php if ($hasActiveSubscription && $hasStripeCustomer): ?>
          <form method="POST" action="/backend/create_billing_portal_session.php" class="m-0">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(izb_csrf_token()) ?>">
            <input type="hidden" name="return_to" value="/profile">
            <input type="hidden" name="error_to" value="/profile.php">
            <input type="hidden" name="error_return_to" value="<?= htmlspecialchars($returnTo) ?>">
            <button type="submit" class="btn btn-outline-secondary">Управление абонамент</button>
          </form>
        <?php else: ?>
          <a class="btn btn-outline-secondary" href="/subscribe?return_to=<?= urlencode($returnTo) ?>">Абонирай се</a>
        <?php endif; ?>
      </div>

      <div class="danger-zone">
        <h2>Изтриване на профил</h2>
        <?php if ($hasActiveSubscription && $hasStripeCustomer): ?>
          <p>Това ще откаже абонамента в Stripe в края на текущия платен период. Профилът ще бъде изтрит автоматично, когато абонаментът приключи.</p>
        <?php else: ?>
          <p>Това ще изтрие профила веднага. Действието не може да бъде отменено.</p>
        <?php endif; ?>
        <form method="POST" onsubmit="return confirm('Сигурни ли сте, че искате да изтриете профила?');">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(izb_csrf_token()) ?>">
          <input type="hidden" name="return_to" value="<?= htmlspecialchars($returnTo) ?>">
          <input type="hidden" name="action" value="delete_account">
          <label class="form-label fw-semibold" for="deleteConfirm">Въведете DELETE за потвърждение</label>
          <input class="form-control" id="deleteConfirm" name="delete_confirm" type="text" autocomplete="off" required>
          <div class="field-actions"><button class="btn btn-danger" type="submit">Изтрий профила</button></div>
        </form>
      </div>
    </div>
  </section>
</main>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.querySelectorAll('[data-edit-toggle]').forEach((button) => {
  button.addEventListener('click', () => {
    const field = button.closest('[data-edit-field]');
    if (!field) return;
    document.querySelectorAll('[data-edit-field].is-editing').forEach((openField) => {
      if (openField !== field) openField.classList.remove('is-editing');
    });
    field.classList.toggle('is-editing');
    const input = field.querySelector('.edit-panel input:not([type="hidden"])');
    if (field.classList.contains('is-editing') && input) setTimeout(() => input.focus(), 80);
  });
});
document.querySelectorAll('[data-edit-cancel]').forEach((button) => {
  button.addEventListener('click', () => {
    const field = button.closest('[data-edit-field]');
    if (field) field.classList.remove('is-editing');
  });
});
</script>
</body>
</html>
