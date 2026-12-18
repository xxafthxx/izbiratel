<?php
require_once __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/backend/db_connection.php';
require_once __DIR__ . '/app/user_schema.php';
require_once __DIR__ . '/app/nav_helpers.php';

$returnTo = izb_safe_return_path($_GET['return_to'] ?? ($_POST['return_to'] ?? '/'), '/');
$token = trim((string)($_GET['token'] ?? ($_POST['token'] ?? '')));
$message = '';
$messageClass = 'alert-danger';
$validToken = false;

izb_ensure_password_reset_columns($pdo);

function izb_reset_user_for_token(PDO $pdo, string $token): ?array {
    if ($token === '' || !preg_match('/^[a-f0-9]{64}$/i', $token)) return null;
    $hash = hash('sha256', $token);
    $stmt = $pdo->prepare("SELECT id, email FROM users WHERE password_reset_token_hash = ? AND password_reset_sent_at IS NOT NULL AND password_reset_sent_at >= (NOW() - INTERVAL 2 HOUR) LIMIT 1");
    $stmt->execute([$hash]);
    $user = $stmt->fetch();
    return $user ?: null;
}

$userForToken = izb_reset_user_for_token($pdo, $token);
$validToken = (bool)$userForToken;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    izb_require_csrf($_POST['csrf_token'] ?? null);
    $password = (string)($_POST['password'] ?? '');
    $confirmPassword = (string)($_POST['confirm_password'] ?? '');
    $userForToken = izb_reset_user_for_token($pdo, $token);

    if (!$userForToken) {
        $message = 'Линкът е невалиден или е изтекъл. Заявете нов линк за смяна на парола.';
        $validToken = false;
    } elseif (strlen($password) < 8) {
        $message = 'Новата парола трябва да е поне 8 символа.';
        $validToken = true;
    } elseif (!hash_equals($password, $confirmPassword)) {
        $message = 'Потвърждението на паролата не съвпада.';
        $validToken = true;
    } else {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare('UPDATE users SET password = ?, password_reset_token_hash = NULL, password_reset_sent_at = NULL WHERE id = ?');
        $stmt->execute([$hash, (int)$userForToken['id']]);
        izb_redirect('/login?error=password_reset&return_to=' . urlencode($returnTo));
    }
} elseif (!$validToken) {
    $message = 'Линкът е невалиден или е изтекъл. Заявете нов линк за смяна на парола.';
}
?>
<!DOCTYPE html><html lang="bg"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
<link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
<link rel="icon" type="image/png" sizes="16x16" href="/favicon-16x16.png">
<link rel="manifest" href="/site.webmanifest"><title>Нова парола | Избирател</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="/assets/css/common.css?v=20260425-nav5" rel="stylesheet"><?= izb_render_redesign_head() ?>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
:root{--text:#1b2430;--muted:#64748b;--line:#dbe3ec}*{box-sizing:border-box}body{font-family:'Inter',sans-serif;background:radial-gradient(circle at top,#ffffff 0%,#eef2f6 48%,#e6ebf2 100%);color:var(--text);min-height:100vh}.auth-shell{min-height:calc(100vh - 76px);display:flex;align-items:center;padding:96px 0 40px}.auth-card{max-width:760px;margin:0 auto;background:rgba(255,255,255,.92);border:1px solid rgba(255,255,255,.8);border-radius:28px;overflow:hidden;box-shadow:0 28px 70px rgba(15,23,42,.12)}.form-side{padding:42px}.eyebrow{font-size:.8rem;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:#3b82f6;margin-bottom:.55rem}.form-title{font-size:2rem;font-weight:800;line-height:1.08;margin-bottom:.55rem}.form-subtitle{color:var(--muted);margin-bottom:1.5rem}.auth-panel{background:#fff;border:1px solid var(--line);padding:22px;border-radius:22px}.form-control{border-radius:14px;padding:.88rem 1rem;border:1px solid #d8e0ea}.form-control:focus{box-shadow:0 0 0 .2rem rgba(13,110,253,.12);border-color:#93c5fd}.btn-main{border-radius:14px;padding:.9rem 1rem;font-weight:700}.footer-note{margin-top:1rem;color:var(--muted);font-size:.95rem}.footer-note a{text-decoration:none;font-weight:700}@media (max-width:991.98px){.auth-shell{padding:86px 0 24px}.auth-card{max-width:640px}.form-side{padding:30px}}
</style></head><body>
<?= izb_render_main_nav(['mode' => 'light']); ?>
<div class="auth-shell"><div class="container"><div class="auth-card"><div class="form-side"><div class="eyebrow">Възстановяване</div><div class="form-title">Задайте нова парола</div><p class="form-subtitle">Новата парола трябва да бъде поне 8 символа.</p><div class="auth-panel"><?php if ($message): ?><div class="alert <?= htmlspecialchars($messageClass) ?> mb-4"><?= htmlspecialchars($message) ?></div><?php endif; ?><?php if ($validToken): ?><form method="POST" action="/reset_password" novalidate><input type="hidden" name="csrf_token" value="<?= htmlspecialchars(izb_csrf_token()) ?>"><input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>"><input type="hidden" name="return_to" value="<?= htmlspecialchars($returnTo) ?>"><div class="mb-3"><label for="password" class="form-label fw-semibold">Нова парола</label><input type="password" class="form-control" id="password" name="password" required autocomplete="new-password"></div><div class="mb-3"><label for="confirm_password" class="form-label fw-semibold">Потвърдете новата парола</label><input type="password" class="form-control" id="confirm_password" name="confirm_password" required autocomplete="new-password"></div><button type="submit" class="btn btn-primary btn-main w-100">Запази новата парола</button></form><?php else: ?><a class="btn btn-primary btn-main w-100" href="/forgot_password?return_to=<?= urlencode($returnTo) ?>">Заяви нов линк</a><?php endif; ?><div class="footer-note"><a href="/login?return_to=<?= urlencode($returnTo) ?>">Обратно към вход</a></div></div></div></div></div></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body></html>
