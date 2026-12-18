<?php
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/upload_helpers.php';
require_once dirname(__DIR__) . '/app/analysis_helpers.php';
require_once dirname(__DIR__) . '/app/analysis_video.php';
require_once __DIR__ . '/db_connection.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

function analysis_json_out(array $payload, int $code = 200): void {
    if (!headers_sent()) {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    analysis_json_out(['success' => false, 'message' => 'Невалидна заявка.'], 405);
}
if (!izb_is_admin()) {
    analysis_json_out(['success' => false, 'message' => 'Нямате права.'], 403);
}

izb_require_csrf_json($_POST['csrf_token'] ?? null);
izb_ensure_analyses_schema($pdo);

$title = trim((string)($_POST['title'] ?? ''));
$description = trim((string)($_POST['description'] ?? ''));
$isPublished = isset($_POST['is_published']) ? 1 : 0;
$pollIds = izb_analysis_validate_poll_ids($pdo, $_POST['poll_ids'] ?? ($_POST['poll_id'] ?? []));
$primaryPollId = $pollIds[0] ?? null;

if ($title === '') {
    analysis_json_out(['success' => false, 'message' => 'Заглавието е задължително.'], 400);
}
$title = mb_substr($title, 0, 255);
$description = mb_substr($description, 0, 12000);

if (!isset($_FILES['video']) || ($_FILES['video']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
    analysis_json_out(['success' => false, 'message' => 'Качете видео файл.'], 400);
}

$createdFolder = null;
$analysisId = 0;

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("INSERT INTO analyses (poll_id, title, description, video_url, thumbnail_url, is_published) VALUES (?, ?, ?, '', NULL, ?)");
    $stmt->execute([$primaryPollId, $title, $description, $isPublished]);
    $analysisId = (int)$pdo->lastInsertId();
    izb_replace_analysis_polls($pdo, $analysisId, $pollIds);

    $createdFolder = izb_ensure_analysis_upload_dir($analysisId);
    $videoUrl = izb_store_uploaded_analysis_video($_FILES['video'], $analysisId, $pdo);
    $thumbnailUrl = null;

    if (isset($_FILES['thumbnail']) && ($_FILES['thumbnail']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $thumbnailUrl = izb_store_uploaded_analysis_thumbnail($_FILES['thumbnail'], $analysisId);
    }

    $stmt = $pdo->prepare("UPDATE analyses SET video_url = ?, thumbnail_url = ? WHERE id = ?");
    $stmt->execute([$videoUrl, $thumbnailUrl, $analysisId]);

    $pdo->commit();
    izb_analysis_video_after_commit(); // starts compression in the background

    analysis_json_out([
        'success' => true,
        'message' => 'Анализът беше качен успешно.',
        'id' => $analysisId,
        'url' => '/analysis?id=' . $analysisId,
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if ($analysisId > 0) {
        izb_remove_analysis_dir($analysisId);
        izb_analysis_video_remove_all($analysisId);
    }
    analysis_json_out(['success' => false, 'message' => $e->getMessage()], 500);
}
