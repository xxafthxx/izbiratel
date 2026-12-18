<?php
require_once __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/app/mail.php';
require_once __DIR__ . '/app/poll_results_mail.php';
require_once __DIR__ . '/app/nav_helpers.php';
require_once __DIR__ . '/backend/db_connection.php';

if (!izb_is_admin()) {
    http_response_code(403);
    exit('Forbidden');
}

$diagnostics = izb_mail_smtp_diagnostics();
$testResult = null;
$resultsEmailResult = null;
$testEmail = trim((string)($_POST['test_email'] ?? ''));
$resultsEmail = trim((string)($_POST['results_email'] ?? $testEmail));
$action = (string)($_POST['action'] ?? 'smtp_test');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    izb_require_csrf($_POST['csrf_token'] ?? null);

    if ($action === 'poll_results_test') {
        if (!filter_var($resultsEmail, FILTER_VALIDATE_EMAIL)) {
            $resultsEmailResult = ['ok' => false, 'message' => 'Invalid recipient email address for the poll-results test.'];
        } else {
            $days = max(1, min(90, (int)($_POST['days'] ?? 7)));
            $pollLimit = max(1, min(100, (int)($_POST['poll_limit'] ?? 50)));

            try {
                // Keep the test close to the real cron behavior: archive due polls first,
                // then build the same weekly HTML template used for subscribers/admins.
                $archivedNow = izb_archive_due_polls_for_results($pdo, $days);
                $polls = izb_fetch_poll_results_for_email($pdo, $days, $pollLimit);
                $subject = 'Тест: Седмични резултати от анкетите — ' . date('d.m.Y');
                $analysisUrl = izb_fetch_latest_published_analysis_url($pdo);
                $html = izb_build_poll_results_email_html($polls, ['subject' => $subject, 'analysis_url' => $analysisUrl]);

                $ok = izb_send_mail($resultsEmail, $subject, $html, [
                    'from_email' => trim((string)izb_env('MAIL_FROM', 'no-reply@example.com')),
                    'from_name' => trim((string)izb_env('MAIL_FROM_NAME', 'Избирател БГ')),
                    'reply_to' => trim((string)izb_env('MAIL_FROM', 'no-reply@example.com')),
                    'content_type' => 'text/html',
                ]);

                $resultsEmailResult = [
                    'ok' => $ok,
                    'message' => $ok
                        ? 'Poll-results test email sent with the same template, including the latest analysis button. Analysis URL: ' . $analysisUrl . '. Polls included: ' . count($polls) . '. Archived now: ' . $archivedNow . '.'
                        : 'The app could not send the poll-results test email. Check the PHP error_log for [IZB_MAIL] details.',
                ];
            } catch (Throwable $e) {
                error_log('[IZB_MAIL_TEST_POLL_RESULTS] ' . $e->getMessage());
                $resultsEmailResult = ['ok' => false, 'message' => 'Poll-results test failed: ' . $e->getMessage()];
            }
        }
    } else {
        if (!filter_var($testEmail, FILTER_VALIDATE_EMAIL)) {
            $testResult = ['ok' => false, 'message' => 'Invalid test email address.'];
        } else {
            $ok = izb_send_mail($testEmail, 'Тестов имейл от Избирател', implode("\n", [
                'Здравейте,',
                '',
                'Това е тестов имейл от системата на Избирател.',
                'Ако го получавате, SMTP изпращането от сайта работи.',
                '',
                'Изпратено на: ' . date('Y-m-d H:i:s'),
            ]), [
                'from_email' => trim((string)izb_env('MAIL_FROM', 'no-reply@example.com')),
                'from_name' => trim((string)izb_env('MAIL_FROM_NAME', 'Избирател')),
                'reply_to' => trim((string)izb_env('MAIL_FROM', 'no-reply@example.com')),
                'content_type' => 'text/plain',
            ]);
            $testResult = [
                'ok' => $ok,
                'message' => $ok
                    ? 'SMTP server accepted the test email. If Yahoo still does not receive it, check Spam and domain DNS/authentication: SPF, DKIM, DMARC.'
                    : 'The app could not send the test email. Check the PHP error_log for [IZB_MAIL] details.',
            ];
        }
    }
}

function mail_test_h($value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
?>
<!doctype html>
<html lang="bg">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Mail test • Избирател</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    body{background:#f6f8fb;color:#111827}.wrap{max-width:900px;margin:90px auto 40px;padding:0 16px}.cardx{background:#fff;border:1px solid #e5e7eb;border-radius:20px;box-shadow:0 14px 50px rgba(16,24,40,.08);padding:24px}.status-ok{color:#15803d;font-weight:800}.status-bad{color:#b91c1c;font-weight:800}.kv{display:grid;grid-template-columns:220px 1fr;gap:8px 16px}.kv div{padding:8px 0;border-bottom:1px solid #eef2f7}.muted{color:#667085}
  </style>
</head>
<body>
<?php if (function_exists('izb_render_nav')) izb_render_nav(''); ?>
<div class="wrap">
  <div class="d-flex align-items-center justify-content-between gap-3 mb-3">
    <div>
      <h1 class="fw-bold mb-1">Mail test</h1>
      <div class="muted">SMTP diagnostics and confirmation email test.</div>
    </div>
    <a class="btn btn-outline-secondary" href="/admin_users.php">Admin users</a>
  </div>

  <div class="cardx mb-3">
    <h5 class="fw-bold">SMTP diagnostics</h5>
    <p class="<?= $diagnostics['ok'] ? 'status-ok' : 'status-bad' ?>">
      <?= $diagnostics['ok'] ? 'OK' : 'FAILED' ?> — <?= mail_test_h($diagnostics['message']) ?>
    </p>
    <div class="kv">
      <div class="fw-semibold">Stage</div><div><?= mail_test_h($diagnostics['stage']) ?></div>
      <div class="fw-semibold">Host</div><div><?= mail_test_h($diagnostics['host']) ?></div>
      <div class="fw-semibold">Port</div><div><?= mail_test_h($diagnostics['port']) ?></div>
      <div class="fw-semibold">Encryption</div><div><?= mail_test_h($diagnostics['encryption']) ?></div>
      <div class="fw-semibold">Username configured</div><div><?= $diagnostics['username_set'] ? 'Yes' : 'No' ?></div>
      <div class="fw-semibold">Password configured</div><div><?= $diagnostics['password_set'] ? 'Yes' : 'No' ?></div>
    </div>
  </div>

  <div class="cardx mb-3">
    <h5 class="fw-bold">Send test email</h5>
    <?php if ($testResult): ?>
      <div class="alert <?= $testResult['ok'] ? 'alert-success' : 'alert-danger' ?>"><?= mail_test_h($testResult['message']) ?></div>
    <?php endif; ?>
    <form method="post" class="row g-2 align-items-end">
      <input type="hidden" name="csrf_token" value="<?= mail_test_h(izb_csrf_token()) ?>">
      <input type="hidden" name="action" value="smtp_test">
      <div class="col-md-8">
        <label class="form-label fw-semibold">Test recipient</label>
        <input class="form-control" type="email" name="test_email" value="<?= mail_test_h($testEmail) ?>" placeholder="example@yahoo.com" required>
      </div>
      <div class="col-md-4">
        <button class="btn btn-primary w-100" type="submit">Send test email</button>
      </div>
    </form>
    <p class="small muted mt-3 mb-0">If this page says SMTP accepted the message but Yahoo does not show it, the problem is not PHP code anymore; it is mailbox/domain deliverability or Yahoo spam filtering. Check SPF, DKIM, DMARC and the mailbox sent/bounce logs.</p>
  </div>

  <div class="cardx mb-3">
    <h5 class="fw-bold">Send weekly poll-results test email</h5>
    <?php if ($resultsEmailResult): ?>
      <div class="alert <?= $resultsEmailResult['ok'] ? 'alert-success' : 'alert-danger' ?>"><?= mail_test_h($resultsEmailResult['message']) ?></div>
    <?php endif; ?>
    <form method="post" class="row g-2 align-items-end">
      <input type="hidden" name="csrf_token" value="<?= mail_test_h(izb_csrf_token()) ?>">
      <input type="hidden" name="action" value="poll_results_test">
      <div class="col-md-6">
        <label class="form-label fw-semibold">Recipient</label>
        <input class="form-control" type="email" name="results_email" value="<?= mail_test_h($resultsEmail) ?>" placeholder="example@yahoo.com" required>
      </div>
      <div class="col-md-3">
        <label class="form-label fw-semibold">Days</label>
        <input class="form-control" type="number" name="days" value="7" min="1" max="90">
      </div>
      <div class="col-md-3">
        <label class="form-label fw-semibold">Poll limit</label>
        <input class="form-control" type="number" name="poll_limit" value="50" min="1" max="100">
      </div>
      <div class="col-12">
        <button class="btn btn-dark" type="submit">Send poll-results test email</button>
      </div>
    </form>
    <p class="small muted mt-3 mb-0">This sends the same HTML template used by the weekly cron, including the buttons to Анализи. It is a direct test to the chosen email and does not queue emails to subscribers/admins.</p>
  </div>


</div>
</body>
</html>
