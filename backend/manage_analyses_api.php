<?php
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/upload_helpers.php';
require_once dirname(__DIR__) . '/app/analysis_helpers.php';
require_once dirname(__DIR__) . '/app/analysis_video.php';
require_once dirname(__DIR__) . '/app/analysis_mail.php';
require_once __DIR__ . '/db_connection.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

function analysis_manage_json(array $payload, int $code = 200): void {
    if (!headers_sent()) {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

if (!izb_is_admin()) {
    analysis_manage_json(['success' => false, 'message' => 'Нямате права.'], 403);
}

izb_ensure_analyses_schema($pdo);
$action = $_GET['action'] ?? '';

if ($action === 'update' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    izb_require_csrf_json($_POST['csrf_token'] ?? null);
    $analysisId = (int)($_GET['id'] ?? 0);
    if ($analysisId <= 0) analysis_manage_json(['success' => false, 'message' => 'Невалидно ID.'], 400);

    $title = trim((string)($_POST['title'] ?? ''));
    $description = trim((string)($_POST['description'] ?? ''));
    $isPublished = isset($_POST['is_published']) ? 1 : 0;
    $pollIds = izb_analysis_validate_poll_ids($pdo, $_POST['poll_ids'] ?? ($_POST['poll_id'] ?? []));
    $primaryPollId = $pollIds[0] ?? null;

    if ($title === '') analysis_manage_json(['success' => false, 'message' => 'Заглавието е задължително.'], 400);
    $title = mb_substr($title, 0, 255);
    $description = mb_substr($description, 0, 12000);

    try {
        $stmt = $pdo->prepare("SELECT * FROM analyses WHERE id = ? LIMIT 1");
        $stmt->execute([$analysisId]);
        $analysis = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$analysis) analysis_manage_json(['success' => false, 'message' => 'Няма такъв анализ.'], 404);

        $pdo->beginTransaction();

        $videoUrl = $analysis['video_url'];
        $thumbnailUrl = $analysis['thumbnail_url'];

        if (isset($_FILES['video']) && ($_FILES['video']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $videoUrl = izb_store_uploaded_analysis_video($_FILES['video'], $analysisId, $pdo);
        }
        if (isset($_FILES['thumbnail']) && ($_FILES['thumbnail']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $thumbnailUrl = izb_store_uploaded_analysis_thumbnail($_FILES['thumbnail'], $analysisId);
        }

        $stmt = $pdo->prepare("UPDATE analyses SET poll_id = ?, title = ?, description = ?, video_url = ?, thumbnail_url = ?, is_published = ? WHERE id = ?");
        $stmt->execute([$primaryPollId, $title, $description, $videoUrl, $thumbnailUrl, $isPublished, $analysisId]);
        izb_replace_analysis_polls($pdo, $analysisId, $pollIds);

        $pdo->commit();
        izb_analysis_video_after_commit(); // old video removed, new one compressed in the background

        analysis_manage_json(['success' => true, 'message' => 'Анализът беше обновен успешно.', 'id' => $analysisId]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        // A new upload that was rolled back must not leave its file behind.
        foreach ($GLOBALS['izb_analysis_video_pending'] ?? [] as $job) {
            if (isset($job['start'])) {
                $cur = $pdo->prepare('SELECT video_file FROM analyses WHERE id = ?'); $cur->execute([$analysisId]); $keep = (string)$cur->fetchColumn();
                foreach (glob(izb_analysis_video_dir() . '/analysis-' . $analysisId . '-*') ?: [] as $f) if (basename($f) !== $keep) @unlink($f);
            }
        }
        $GLOBALS['izb_analysis_video_pending'] = [];
        analysis_manage_json(['success' => false, 'message' => $e->getMessage()], 500);
    }
}

if ($action === 'delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    izb_require_csrf_json($_POST['csrf_token'] ?? null);
    $analysisId = (int)($_GET['id'] ?? 0);
    if ($analysisId <= 0) analysis_manage_json(['success' => false, 'message' => 'Невалидно ID.'], 400);

    try {
        izb_analysis_video_schema($pdo);
        $stmt = $pdo->prepare("SELECT * FROM analyses WHERE id = ? LIMIT 1");
        $stmt->execute([$analysisId]);
        $deleted = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$deleted) analysis_manage_json(['success' => false, 'message' => 'Няма такъв анализ.'], 404);

        // The mail tables intentionally have no foreign keys for compatibility
        // with existing installations, so remove their rows explicitly.
        izb_ensure_analysis_email_schema($pdo);
        $pdo->beginTransaction();
        $pdo->prepare("DELETE FROM analysis_email_sends WHERE analysis_id = ?")->execute([$analysisId]);
        $pdo->prepare("DELETE FROM analysis_email_batches WHERE analysis_id = ?")->execute([$analysisId]);
        $pdo->prepare("DELETE FROM analysis_polls WHERE analysis_id = ?")->execute([$analysisId]);
        $pdo->prepare("DELETE FROM analyses WHERE id = ?")->execute([$analysisId]);
        $pdo->commit();
        izb_remove_analysis_dir($analysisId);
        izb_analysis_video_forget($deleted);      // Cloudflare R2 copy + private file
        izb_analysis_video_remove_all($analysisId);
        analysis_manage_json(['success' => true, 'message' => 'Анализът беше изтрит успешно.']);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        analysis_manage_json(['success' => false, 'message' => $e->getMessage()], 500);
    }
}

// Reconvert one analysis (?id=N) or every failed/waiting one (no id) — e.g. after FFmpeg was installed.
if ($action === 'reconvert' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    izb_require_csrf_json($_POST['csrf_token'] ?? null);
    $analysisId = (int)($_GET['id'] ?? 0);
    try {
        $count = izb_analysis_video_requeue($pdo, $analysisId > 0 ? $analysisId : null);
        if ($count === 0) {
            analysis_manage_json(['success' => false, 'message' => $analysisId > 0 ? 'Този анализ няма видео за конвертиране.' : 'Няма видеа, които чакат конвертиране.'], 400);
        }
        $started = izb_analysis_video_start_background($analysisId > 0 ? $analysisId : null);
        $what = $count === 1 ? '1 видео е пуснато' : $count . ' видеа са пуснати';
        $msg = $started
            ? $what . ' за конвертиране. Обикновено отнема няколко минути на видео — презаредете страницата, за да видите състоянието.'
            : $what . ' на опашка. Конвертирането ще започне при следващото пускане на cron (до 15 мин.).';
        if (izb_video_ffmpeg_binary() === null) $msg .= ' Внимание: уеб PHP не вижда FFmpeg — ако cron също не го вижда, задайте VIDEO_FFMPEG_BIN / VIDEO_FFPROBE_BIN в .env.';
        analysis_manage_json(['success' => true, 'message' => $msg, 'count' => $count, 'started' => $started]);
    } catch (Throwable $e) {
        analysis_manage_json(['success' => false, 'message' => $e->getMessage()], 500);
    }
}

analysis_manage_json(['success' => false, 'message' => 'Невалидно действие.'], 400);
