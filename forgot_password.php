<?php
require_once __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/backend/db_connection.php';
require_once __DIR__ . '/app/user_schema.php';
require_once __DIR__ . '/app/nav_helpers.php';

$returnTo = izb_safe_return_path($_GET['return_to'] ?? ($_POST['return_to'] ?? '/'), '/');
$message = '';
$messageClass = 'alert-success';
$emailValue = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    izb_require_csrf($_POST['csrf_token'] ?? null);
    $emailValue = trim((string)($_POST['email'] ?? ''));

    // Always show the same public message so emails cannot be enumerated.
    $message = 'Ако има профил с този имейл, изпратихме линк за смяна на парола.';

    if (filter_var($emailValue, FILTER_VALIDATE_EMAIL)) {
        try {
            izb_ensure_password_reset_columns($pdo);
            $stmt = $pdo->prepare('SELECT id, username, email FROM users WHERE email = ? LIMIT 1');
            $stmt->execute([$emailValue]);
            $user = $stmt->fetch();
            if ($user) {
                izb_send_password_reset_email($pdo, (int)$user['id'], (string)$user['email'], (string)($user['username'] ?? ''), $returnTo);
            }
        } catch (Throwable $e) {
            error_log('Password reset email error: ' . $e->getMessage());
        }
    }
}
?>
<!DOCTYPE html><html lang="bg"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
<link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
<link rel="icon" type="image/png" sizes="16x16" href="/favicon-16x16.png">
<link rel="manifest" href="/site.webmanifest"><title>Забравена парола | Избирател</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="/assets/css/common.css?v=20260425-nav5" rel="stylesheet"><?= izb_render_redesign_head() ?>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
:root{--text:#1b2430;--muted:#64748b;--line:#dbe3ec}*{box-sizing:border-box}body{font-family:'Inter',sans-serif;background:radial-gradient(circle at top,#ffffff 0%,#eef2f6 48%,#e6ebf2 100%);color:var(--text);min-height:100vh}.auth-shell{min-height:calc(100vh - 76px);display:flex;align-items:center;padding:96px 0 40px}.auth-card{max-width:760px;margin:0 auto;background:rgba(255,255,255,.92);border:1px solid rgba(255,255,255,.8);border-radius:28px;overflow:hidden;box-shadow:0 28px 70px rgba(15,23,42,.12)}.form-side{padding:42px}.eyebrow{font-size:.8rem;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:#3b82f6;margin-bottom:.55rem}.form-title{font-size:2rem;font-weight:800;line-height:1.08;margin-bottom:.55rem}.form-subtitle{color:var(--muted);margin-bottom:1.5rem}.auth-panel{background:#fff;border:1px solid var(--line);padding:22px;border-radius:22px}.form-control{border-radius:14px;padding:.88rem 1rem;border:1px solid #d8e0ea}.form-control:focus{box-shadow:0 0 0 .2rem rgba(13,110,253,.12);border-color:#93c5fd}.btn-main{border-radius:14px;padding:.9rem 1rem;font-weight:700}.footer-note{margin-top:1rem;color:var(--muted);font-size:.95rem}.footer-note a{text-decoration:none;font-weight:700}@media (max-width:991.98px){.auth-shell{padding:86px 0 24px}.auth-card{max-width:640px}.form-side{padding:30px}}
</style></head><body>
<?= izb_render_main_nav(['mode' => 'light']); ?>
<div class="auth-shell"><div class="container"><div class="auth-card"><div class="form-side"><div class="eyebrow">Възстановяване</div><div class="form-title">Забравена парола</div><p class="form-subtitle">Въведете имейла си и ще ви изпратим линк за задаване на нова парола.</p><div class="auth-panel"><?php if ($message): ?><div class="alert <?= htmlspecialchars($messageClass) ?> mb-4"><?= htmlspecialchars($message) ?></div><?php endif; ?><form method="POST" action="/forgot_password" novalidate><input type="hidden" name="csrf_token" value="<?= htmlspecialchars(izb_csrf_token()) ?>"><input type="hidden" name="return_to" value="<?= htmlspecialchars($returnTo) ?>"><div class="mb-3"><label for="email" class="form-label fw-semibold">Е-мейл</label><input type="email" class="form-control" id="email" name="email" value="<?= htmlspecialchars($emailValue) ?>" required autocomplete="email"></div><button type="submit" class="btn btn-primary btn-main w-100">Изпрати линк за смяна</button></form><div class="footer-note"><a href="/login?return_to=<?= urlencode($returnTo) ?>">Обратно към вход</a></div></div></div></div></div></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body></html>
