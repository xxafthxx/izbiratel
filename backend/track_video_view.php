<?php
/** Same-origin, authenticated playback event; does not expose any analytics publicly. */
require_once __DIR__.'/../app/bootstrap.php';
require_once __DIR__.'/../backend/db_connection.php';
require_once __DIR__.'/../app/premium_access.php';
require_once __DIR__.'/../app/video_views.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Allow: POST'); http_response_code(405); echo '{"ok":false}'; exit;
}

// POST with a session-bound CSRF token. Never log the session token.
$csrf = (string)($_POST['csrf_token'] ?? '');
if ($csrf === '' || strlen($csrf) > 256) {
    http_response_code(419); echo '{"ok":false}'; exit;
}
izb_start_session();
if (empty($_SESSION['csrf_token']) || !hash_equals((string)$_SESSION['csrf_token'], $csrf)) {
    http_response_code(419); echo '{"ok":false}'; exit;
}

$type = (string)($_POST['content_type'] ?? '');
$id = filter_input(INPUT_POST, 'content_id', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
if (!in_array($type, ['analysis', 'news'], true) || !$id) {
    http_response_code(400); echo '{"ok":false}'; exit;
}
$userId = izb_current_user_id();
if ($userId <= 0) {
    http_response_code(401); echo '{"ok":false}'; exit;
}
// Admin previews should not inflate audience counts.
if (izb_is_admin()) {
    echo '{"ok":true,"counted":false}'; exit;
}
if (!izb_user_has_premium($pdo, $userId)) {
    http_response_code(403); echo '{"ok":false}'; exit;
}

try {
    if ($type === 'analysis') {
        $stmt = $pdo->prepare('SELECT 1 FROM analyses WHERE id=? AND is_published=1 LIMIT 1');
    } else {
        $stmt = $pdo->prepare("SELECT 1 FROM subscriber_videos WHERE id=? AND status='published' AND is_published=1 AND local_filename IS NOT NULL LIMIT 1");
    }
    $stmt->execute([(int)$id]);
    if (!$stmt->fetchColumn()) {
        http_response_code(404); echo '{"ok":false}'; exit;
    }
    $inserted = izb_video_views_record($pdo, $type, (int)$id, $userId);
    echo json_encode(['ok'=>true, 'counted'=>$inserted]);
} catch (Throwable $e) {
    error_log('Video view tracking failed: '.$e->getMessage());
    http_response_code(500);
    echo '{"ok":false}';
}
