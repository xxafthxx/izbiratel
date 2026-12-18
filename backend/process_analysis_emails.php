<?php
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/analysis_mail.php';
require_once dirname(__DIR__) . '/app/upload_helpers.php';
require_once __DIR__ . '/db_connection.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

function analysis_mail_json(array $payload, int $code = 200): void {
    http_response_code($code);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    analysis_mail_json(['success' => false, 'message' => 'Невалидна заявка.'], 405);
}
if (!izb_is_admin()) {
    analysis_mail_json(['success' => false, 'message' => 'Нямате права.'], 403);
}
izb_require_csrf_json($_POST['csrf_token'] ?? null);
$analysisId = (int)($_POST['analysis_id'] ?? 0);
if ($analysisId <= 0) {
    analysis_mail_json(['success' => false, 'message' => 'Невалидно ID на анализ.'], 400);
}

try {
    $retried = 0;
    if (isset($_POST['retry_failed']) && (string)$_POST['retry_failed'] === '1') {
        $retried = izb_retry_failed_analysis_emails($pdo, $analysisId);
    }
    $result = izb_prepare_and_process_analysis_email($pdo, $analysisId);
    if ($retried > 0) {
        $result['retried_failed'] = $retried;
    }
    analysis_mail_json(['success' => true, 'mail' => $result]);
} catch (Throwable $e) {
    error_log('[IZB_ANALYSIS_MAIL] ' . $e->getMessage());
    analysis_mail_json(['success' => false, 'message' => 'Грешка при изпращането на имейлите.'], 500);
}
