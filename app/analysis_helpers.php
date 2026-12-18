<?php
if (defined('IZBIRAI_ANALYSIS_HELPERS_LOADED')) {
    return;
}
define('IZBIRAI_ANALYSIS_HELPERS_LOADED', true);

function izb_analysis_normalize_text($text): string {
    $s = (string)$text;
    for ($i = 0; $i < 3; $i++) {
        $decoded = html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if ($decoded === $s) break;
        $s = $decoded;
    }
    return $s;
}

function izb_analysis_h($value): string {
    return htmlspecialchars(izb_analysis_normalize_text($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

function izb_ensure_analyses_schema(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS analyses (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        title VARCHAR(255) NOT NULL,
        description TEXT NULL,
        video_url VARCHAR(500) NOT NULL,
        thumbnail_url VARCHAR(500) NULL,
        is_published TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY idx_analyses_published_created (is_published, created_at),
        KEY idx_analyses_created (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // Keep the original poll_id column for backwards compatibility with older
    // installations. It stores the first selected poll, while analysis_polls
    // is the source of truth for all current code.
    $dbName = (string)$pdo->query('SELECT DATABASE()')->fetchColumn();
    $columnStmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?');
    $columnStmt->execute([$dbName, 'analyses', 'poll_id']);
    if ((int)$columnStmt->fetchColumn() === 0) {
        $pdo->exec('ALTER TABLE analyses ADD COLUMN poll_id INT NULL AFTER id');
    }

    $indexStmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND INDEX_NAME = ?');
    $indexStmt->execute([$dbName, 'analyses', 'idx_analyses_poll_published']);
    if ((int)$indexStmt->fetchColumn() === 0) {
        $pdo->exec('ALTER TABLE analyses ADD KEY idx_analyses_poll_published (poll_id, is_published, created_at)');
    }

    $pdo->exec("CREATE TABLE IF NOT EXISTS analysis_polls (
        analysis_id INT UNSIGNED NOT NULL,
        poll_id INT NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (analysis_id, poll_id),
        KEY idx_analysis_polls_poll (poll_id, analysis_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // Automatically migrate every existing single-poll relation once. INSERT
    // IGNORE makes this safe to execute on every request.
    $pdo->exec("INSERT IGNORE INTO analysis_polls (analysis_id, poll_id)
        SELECT id, poll_id FROM analyses WHERE poll_id IS NOT NULL AND poll_id > 0");
}

function izb_analysis_upload_dir(int $analysisId): string {
    return dirname(__DIR__) . '/uploads/analysis_' . $analysisId;
}

function izb_ensure_analysis_upload_dir(int $analysisId): string {
    $dir = izb_analysis_upload_dir($analysisId);
    if (!is_dir($dir) && !mkdir($dir, 0775, true)) {
        throw new RuntimeException('Неуспешно създаване на папка за анализа.');
    }
    if (!is_writable($dir)) {
        throw new RuntimeException('Папката за анализа не е достъпна за запис.');
    }
    return $dir;
}

function izb_analysis_safe_basename(string $originalName, string $fallback = 'file'): string {
    $name = basename($originalName);
    $name = preg_replace('/[^a-zA-Z0-9._-]+/', '-', $name) ?: $fallback;
    $name = trim($name, '.-_');
    if ($name === '') $name = $fallback;
    return mb_substr($name, 0, 90);
}

function izb_store_uploaded_analysis_video(array $file, int $analysisId, ?PDO $pdo = null): string {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Видеото не беше качено успешно.');
    }

    $tmp = (string)($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        throw new RuntimeException('Невалиден качен видео файл.');
    }

    $maxBytes = 250 * 1024 * 1024; // 250 MB. Hosting php.ini upload_max_filesize/post_max_size must also allow this.
    $size = (int)($file['size'] ?? 0);
    if ($size <= 0 || $size > $maxBytes) {
        throw new RuntimeException('Видеото трябва да е до 250 MB. Проверете и upload_max_filesize/post_max_size в хостинга.');
    }

    $allowedMimeToExt = [
        'video/mp4' => 'mp4',
        'video/webm' => 'webm',
        'video/ogg' => 'ogv',
        'video/quicktime' => 'mov',
    ];

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($tmp) ?: '';
    if (!isset($allowedMimeToExt[$mime])) {
        throw new RuntimeException('Позволени са само MP4, WEBM, OGV или MOV видео файлове.');
    }

    $ext = $allowedMimeToExt[$mime];
    if ($pdo !== null) {
        // Private storage + compression + Cloudflare R2 (app/analysis_video.php).
        require_once __DIR__ . '/analysis_video.php';
        return izb_analysis_video_store_upload($pdo, $tmp, $ext, $analysisId);
    }
    $dir = izb_ensure_analysis_upload_dir($analysisId);
    $safeOriginal = izb_analysis_safe_basename((string)($file['name'] ?? 'video'), 'video');
    $filename = sprintf('video-%s-%s.%s', bin2hex(random_bytes(8)), pathinfo($safeOriginal, PATHINFO_FILENAME) ?: 'video', $ext);

    $dest = $dir . '/' . $filename;
    if (!move_uploaded_file($tmp, $dest)) {
        throw new RuntimeException('Неуспешно записване на видеото.');
    }

    @chmod($dest, 0644);
    return '/uploads/analysis_' . $analysisId . '/' . $filename;
}

function izb_store_uploaded_analysis_thumbnail(array $file, int $analysisId): string {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Картинката не беше качена успешно.');
    }

    $tmp = (string)($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        throw new RuntimeException('Невалиден качен файл за thumbnail.');
    }

    $maxBytes = 5 * 1024 * 1024;
    $size = (int)($file['size'] ?? 0);
    if ($size <= 0 || $size > $maxBytes) {
        throw new RuntimeException('Thumbnail изображението трябва да е до 5 MB.');
    }

    $imageInfo = @getimagesize($tmp);
    if ($imageInfo === false) {
        throw new RuntimeException('Thumbnail файлът не е валидно изображение.');
    }

    $allowedMimeToExt = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/gif'  => 'gif',
        'image/webp' => 'webp',
    ];

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($tmp) ?: '';
    if (!isset($allowedMimeToExt[$mime])) {
        throw new RuntimeException('Thumbnail: позволени са само JPG, PNG, GIF или WEBP изображения.');
    }
    if (($imageInfo['mime'] ?? '') !== $mime) {
        throw new RuntimeException('Типът на thumbnail изображението не съвпада със съдържанието.');
    }

    $dir = izb_ensure_analysis_upload_dir($analysisId);
    $safeOriginal = izb_analysis_safe_basename((string)($file['name'] ?? 'thumbnail'), 'thumbnail');
    $ext = $allowedMimeToExt[$mime];
    $filename = sprintf('thumb-%s-%s.%s', bin2hex(random_bytes(8)), pathinfo($safeOriginal, PATHINFO_FILENAME) ?: 'thumbnail', $ext);

    $dest = $dir . '/' . $filename;
    if (!move_uploaded_file($tmp, $dest)) {
        throw new RuntimeException('Неуспешно записване на thumbnail изображението.');
    }

    @chmod($dest, 0644);
    return '/uploads/analysis_' . $analysisId . '/' . $filename;
}

function izb_remove_analysis_dir(int $analysisId): void {
    $dir = izb_analysis_upload_dir($analysisId);
    if (!is_dir($dir)) return;
    foreach (scandir($dir) ?: [] as $item) {
        if ($item === '.' || $item === '..') continue;
        $path = $dir . DIRECTORY_SEPARATOR . $item;
        if (is_dir($path)) {
            foreach (glob($path . '/*') ?: [] as $child) {
                if (is_file($child)) @unlink($child);
            }
            @rmdir($path);
        } else {
            @unlink($path);
        }
    }
    @rmdir($dir);
}


function izb_analysis_validate_poll_ids(PDO $pdo, $pollIds): array {
    if (!is_array($pollIds)) {
        $pollIds = ($pollIds === null || $pollIds === '') ? [] : [$pollIds];
    }

    $normalized = [];
    foreach ($pollIds as $pollId) {
        $id = (int)$pollId;
        if ($id > 0 && !isset($normalized[$id])) {
            $normalized[$id] = $id;
        }
        if (count($normalized) >= 250) break;
    }
    if (!$normalized) return [];

    $ids = array_values($normalized);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT id FROM polls WHERE id IN ($placeholders)");
    $stmt->execute($ids);
    $validSet = [];
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) ?: [] as $id) {
        $validSet[(int)$id] = true;
    }

    return array_values(array_filter($ids, static fn($id) => isset($validSet[(int)$id])));
}

// Compatibility helper for any older code path that still submits one poll.
function izb_analysis_validate_poll_id(PDO $pdo, $pollId): ?int {
    $ids = izb_analysis_validate_poll_ids($pdo, [$pollId]);
    return $ids[0] ?? null;
}

function izb_replace_analysis_polls(PDO $pdo, int $analysisId, array $pollIds): void {
    if ($analysisId <= 0) {
        throw new InvalidArgumentException('Невалиден анализ.');
    }

    $pollIds = izb_analysis_validate_poll_ids($pdo, $pollIds);
    $pdo->prepare('DELETE FROM analysis_polls WHERE analysis_id = ?')->execute([$analysisId]);

    if ($pollIds) {
        $insert = $pdo->prepare('INSERT INTO analysis_polls (analysis_id, poll_id) VALUES (?, ?)');
        foreach ($pollIds as $pollId) {
            $insert->execute([$analysisId, $pollId]);
        }
    }

    // Mirror the first relation in the legacy column so old external code does
    // not break, without limiting the current application to one poll.
    $pdo->prepare('UPDATE analyses SET poll_id = ? WHERE id = ?')->execute([$pollIds[0] ?? null, $analysisId]);
}

function izb_fetch_analysis_polls_map(PDO $pdo, array $analysisIds): array {
    $ids = [];
    foreach ($analysisIds as $analysisId) {
        $id = (int)$analysisId;
        if ($id > 0) $ids[$id] = $id;
    }
    if (!$ids) return [];

    izb_ensure_analyses_schema($pdo);
    $ids = array_values($ids);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("
        SELECT ap.analysis_id, p.id, p.question, p.archived, p.created_at
        FROM analysis_polls ap
        INNER JOIN polls p ON p.id = ap.poll_id
        WHERE ap.analysis_id IN ($placeholders)
        ORDER BY p.created_at DESC, p.id DESC
    ");
    $stmt->execute($ids);

    $map = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
        $analysisId = (int)$row['analysis_id'];
        unset($row['analysis_id']);
        $row['id'] = (int)$row['id'];
        $map[$analysisId][] = $row;
    }
    return $map;
}

function izb_fetch_analysis_polls(PDO $pdo, int $analysisId): array {
    $map = izb_fetch_analysis_polls_map($pdo, [$analysisId]);
    return $map[$analysisId] ?? [];
}

function izb_fetch_latest_published_analysis_for_poll(PDO $pdo, int $pollId): ?array {
    if ($pollId <= 0) return null;
    izb_ensure_analyses_schema($pdo);
    $stmt = $pdo->prepare("
        SELECT a.id, a.poll_id, a.title, a.description, a.video_url, a.thumbnail_url, a.created_at
        FROM analysis_polls ap
        INNER JOIN analyses a ON a.id = ap.analysis_id
        WHERE ap.poll_id = ? AND a.is_published = 1
        ORDER BY a.created_at DESC, a.id DESC
        LIMIT 1
    ");
    $stmt->execute([$pollId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

function izb_analysis_poll_join_sql(string $pollAlias = 'p', string $analysisAlias = 'a'): string {
    if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $pollAlias) || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $analysisAlias)) {
        throw new InvalidArgumentException('Invalid SQL alias.');
    }
    return " LEFT JOIN analyses {$analysisAlias}
"
        . "   ON {$analysisAlias}.id = (
"
        . "       SELECT a2.id
"
        . "       FROM analysis_polls ap2
"
        . "       INNER JOIN analyses a2 ON a2.id = ap2.analysis_id
"
        . "       WHERE ap2.poll_id = {$pollAlias}.id AND a2.is_published = 1
"
        . "       ORDER BY a2.created_at DESC, a2.id DESC LIMIT 1
"
        . "   ) ";
}
