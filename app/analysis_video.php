<?php
/**
 * Izbiratel — „Анализи“ videos: private storage, ClubFit-style compression, Cloudflare R2.
 *
 * Before: uploads were saved as-is in public_html/uploads/analysis_N/ and anyone with the
 * file URL could watch/download them. Now:
 *   1. Upload (backend/upload_analysis.php, manage_analyses_api.php) saves the original into
 *      the PRIVATE video folder: VIDEO_STORAGE_DIR/analyses/analysis-N-<hex>-src.<ext>.
 *      analyses.video_url becomes "/analysis_video?id=N" (subscription-checked streamer).
 *   2. Compression starts in the background right after upload (cron is the fallback):
 *      same H.264 720p / AAC / faststart target as the news (app/video_compress.php).
 *      The original keeps playing until the small file is verified, then it is deleted.
 *      An automatic cover is made when the admin did not upload one.
 *   3. When R2 is configured the final MP4 goes to the bucket (R2_ANALYSES_PREFIX, default
 *      "izbiratel/analyses/"), then the server copy is removed. analysis_video.php redirects
 *      to a private expiring link.
 *   4. Existing public videos are moved into the private folder automatically by the cron
 *      (old /uploads/... links stop working on purpose). Thumbnails stay where they are.
 *   5. Deleting an analysis or replacing its video deletes the old file and bucket copy.
 */
require_once __DIR__ . '/video_compress.php';

function izb_analysis_video_schema(PDO $pdo): void {
    static $done = false;
    if ($done) return;
    $done = true;
    $cols = $pdo->query('SHOW COLUMNS FROM analyses')->fetchAll(PDO::FETCH_COLUMN);
    $add = [
        'video_file' => 'VARCHAR(140) NULL',          // current playable file in the private folder
        'video_state' => 'VARCHAR(12) NULL',          // processing | ready | failed (NULL = legacy public file)
        'video_attempts' => 'INT UNSIGNED NOT NULL DEFAULT 0',
        'video_error' => 'VARCHAR(500) NULL',
        'video_original_size' => 'BIGINT UNSIGNED NULL',
        'video_size' => 'BIGINT UNSIGNED NULL',
        'r2_key' => 'VARCHAR(255) NULL',
        'r2_size' => 'BIGINT UNSIGNED NULL',
        'local_removed' => 'TINYINT(1) NOT NULL DEFAULT 0',
    ];
    foreach ($add as $col => $def) if (!in_array($col, $cols, true)) $pdo->exec("ALTER TABLE analyses ADD COLUMN {$col} {$def}");
}

function izb_analysis_video_dir(): string {
    $dir = izb_video_storage_dir() . DIRECTORY_SEPARATOR . 'analyses';
    if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) throw new RuntimeException('Cannot create the private analyses video folder');
    return $dir;
}
function izb_analysis_video_url(int $id): string { return '/analysis_video?id=' . $id; }
function izb_analysis_video_valid_name(string $name): bool {
    return (bool)preg_match('/^analysis-[0-9]+-[a-f0-9]{16}(?:-src)?\.(?:mp4|webm|ogv|mov)$/D', $name);
}
function izb_analysis_video_path(array $a): ?string {
    $name = (string)($a['video_file'] ?? '');
    if (!izb_analysis_video_valid_name($name)) return null;
    $dir = izb_analysis_video_dir();
    $real = realpath($dir . DIRECTORY_SEPARATOR . $name);
    return $real && dirname($real) === $dir && is_file($real) ? $real : null;
}
function izb_analysis_r2_prefix(): string {
    $p = trim((string)izb_env('R2_ANALYSES_PREFIX', 'izbiratel/analyses/'), '/');
    return preg_match('#^[A-Za-z0-9._/-]{1,200}$#', $p) ? $p . '/' : 'izbiratel/analyses/';
}
function izb_analysis_r2_url(array $a): ?string {
    if (empty($a['r2_key']) || empty($a['r2_size']) || !izb_r2_enabled()) return null;
    // Short-lived on purpose (default 10 min): a copied link stops working quickly. The player on
    // analysis.php fetches a fresh one automatically when it expires mid-video.
    $ttl = (int)izb_env('R2_ANALYSES_LINK_TTL', '600');
    return izb_r2_presign((string)$a['r2_key'], max(120, min(21600, $ttl)));
}

/** Delete an analysis video's local file(s) and bucket copy. */
function izb_analysis_video_forget(array $a): bool {
    $ok = true;
    try {
        $dir = izb_analysis_video_dir();
        $name = (string)($a['video_file'] ?? '');
        if (izb_analysis_video_valid_name($name)) {
            foreach ([$name, $name . '.compress'] as $n) { $p = $dir . DIRECTORY_SEPARATOR . $n; if (is_file($p) && !is_link($p)) $ok = @unlink($p) && $ok; }
        }
    } catch (Throwable $e) { error_log('Analysis video cleanup: ' . $e->getMessage()); $ok = false; }
    if (!empty($a['r2_key'])) {
        if (!izb_r2_enabled() || !izb_r2_delete((string)$a['r2_key'])) {
            error_log('Izbiratel R2: could not delete ' . $a['r2_key']);
            $ok = false;
        }
    }
    return $ok;
}

/**
 * Store a freshly uploaded analysis video privately and queue it for compression.
 * Replaces any previous video of that analysis. Returns the new video_url.
 */
function izb_analysis_video_store_upload(PDO $pdo, string $tmp, string $ext, int $analysisId): string {
    izb_analysis_video_schema($pdo);
    $dir = izb_analysis_video_dir();
    $name = sprintf('analysis-%d-%s-src.%s', $analysisId, bin2hex(random_bytes(8)), $ext);
    $dest = $dir . DIRECTORY_SEPARATOR . $name;
    if (!move_uploaded_file($tmp, $dest)) throw new RuntimeException('Неуспешно записване на видеото.');
    @chmod($dest, 0600);
    $old = $pdo->prepare('SELECT * FROM analyses WHERE id=?');
    $old->execute([$analysisId]);
    $previous = $old->fetch(PDO::FETCH_ASSOC) ?: null;
    $pdo->prepare("UPDATE analyses SET video_url=?, video_file=?, video_state='processing', video_attempts=0, video_error=NULL,
        video_original_size=?, video_size=?, r2_key=NULL, r2_size=NULL, local_removed=0 WHERE id=?")
        ->execute([izb_analysis_video_url($analysisId), $name, (int)filesize($dest), (int)filesize($dest), $analysisId]);
    // Old file/bucket copy are removed only after the caller's transaction commits.
    if ($previous && ($previous['video_file'] ?? '') !== '' && $previous['video_file'] !== $name) $GLOBALS['izb_analysis_video_pending'][] = ['forget' => $previous];
    $GLOBALS['izb_analysis_video_pending'][] = ['start' => $analysisId];
    return izb_analysis_video_url($analysisId);
}
/** Call after the upload transaction committed: delete replaced files, start compression. */
function izb_analysis_video_after_commit(): void {
    foreach ($GLOBALS['izb_analysis_video_pending'] ?? [] as $job) {
        if (isset($job['forget'])) izb_analysis_video_forget($job['forget']);
        if (isset($job['start'])) izb_analysis_video_start_background((int)$job['start']);
    }
    $GLOBALS['izb_analysis_video_pending'] = [];
}
/** Upload failed / analysis deleted: remove every private file of that analysis. */
function izb_analysis_video_remove_all(int $analysisId): void {
    $GLOBALS['izb_analysis_video_pending'] = [];
    try { foreach (glob(izb_analysis_video_dir() . DIRECTORY_SEPARATOR . 'analysis-' . $analysisId . '-*') ?: [] as $f) if (is_file($f) && !is_link($f)) @unlink($f); }
    catch (Throwable $e) { error_log('Analysis video cleanup: ' . $e->getMessage()); }
}

/**
 * Start compression in the background: one analysis, or (null) every waiting one.
 * Returns false when the hosting doesn't allow it — the 15-minute cron then does it.
 */
function izb_analysis_video_start_background(?int $analysisId): bool {
    if (!function_exists('exec') || izb_video_config('VIDEO_COMPRESS', '1') === '0') return false;
    $php = trim((string)izb_env('PHP_CLI', ''));
    if ($php === '') foreach (['/usr/local/bin/php', '/usr/bin/php', '/opt/cpanel/ea-php83/root/usr/bin/php', '/opt/cpanel/ea-php82/root/usr/bin/php'] as $p) {
        if (@is_executable($p)) { $php = $p; break; }
    }
    if ($php === '') return false;
    $script = dirname(__DIR__) . '/app/cli/video_compress.php';
    $arg = $analysisId !== null ? '--analysis=' . (int)$analysisId : '--analyses';
    @exec('nohup ' . escapeshellarg($php) . ' ' . escapeshellarg($script) . ' ' . $arg . ' > /dev/null 2>&1 &', $out, $code);
    return $code === 0;
}

/**
 * Put analysis videos back in the conversion queue (button on /upload_analysis).
 *   $id given: that analysis, whatever its state (e.g. a video kept unconverted).
 *   $id null:  every analysis whose conversion failed or is still waiting
 *              (e.g. uploaded while FFmpeg was missing).
 * Returns the number of analyses queued.
 */
function izb_analysis_video_requeue(PDO $pdo, ?int $id = null): int {
    izb_analysis_video_schema($pdo);
    $where = $id !== null ? 'video_file IS NOT NULL AND id=' . (int)$id : "video_file IS NOT NULL AND video_state IN ('failed','processing')";
    $count = (int)$pdo->query('SELECT COUNT(*) FROM analyses WHERE ' . $where)->fetchColumn();
    if ($count > 0) $pdo->exec("UPDATE analyses SET video_state='processing', video_attempts=0, video_error=NULL WHERE " . $where);
    return $count;
}
/** How many analyses would the "convert all" button pick up. */
function izb_analysis_video_pending_count(PDO $pdo): int {
    return (int)$pdo->query("SELECT COUNT(*) FROM analyses WHERE video_file IS NOT NULL AND video_state IN ('failed','processing')")->fetchColumn();
}

/** Move legacy public uploads (/uploads/analysis_N/video-*.ext) into the private folder. */
function izb_analysis_video_migrate_legacy(PDO $pdo): array {
    $log = [];
    $rows = $pdo->query("SELECT * FROM analyses WHERE video_file IS NULL AND video_url LIKE '/uploads/analysis%'")->fetchAll(PDO::FETCH_ASSOC);
    $site = realpath(dirname(__DIR__));
    foreach ($rows as $a) {
        $id = (int)$a['id'];
        if (!preg_match('#^/uploads/analysis_' . $id . '/(video-[A-Za-z0-9._-]+\.(mp4|webm|ogv|mov))$#i', (string)$a['video_url'], $m)) continue;
        $src = realpath($site . '/uploads/analysis_' . $id . '/' . $m[1]);
        if (!$src || !str_starts_with($src, $site . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR) || !is_file($src)) {
            $log[] = 'analysis #' . $id . ': legacy file missing, left unchanged'; continue;
        }
        $name = sprintf('analysis-%d-%s-src.%s', $id, bin2hex(random_bytes(8)), strtolower($m[2]));
        $dest = izb_analysis_video_dir() . DIRECTORY_SEPARATOR . $name;
        $moved = @rename($src, $dest);
        if (!$moved && @copy($src, $dest) && filesize($dest) === filesize($src)) { @unlink($src); $moved = true; }
        if (!$moved) { @unlink($dest); $log[] = 'analysis #' . $id . ': could not move legacy file'; continue; }
        @chmod($dest, 0600);
        $size = (int)filesize($dest);
        $pdo->prepare("UPDATE analyses SET video_url=?, video_file=?, video_state='processing', video_attempts=0, video_original_size=?, video_size=? WHERE id=?")
            ->execute([izb_analysis_video_url($id), $name, $size, $size, $id]);
        $log[] = sprintf('analysis #%d: moved to private storage (%.1f MiB)', $id, $size / 1048576);
    }
    return $log;
}

/** Auto cover when the admin did not upload one (saved next to existing public thumbnails). */
function izb_analysis_auto_thumbnail(PDO $pdo, array $a, string $video): void {
    if (!empty($a['thumbnail_url'])) return;
    $id = (int)$a['id'];
    try {
        $dir = dirname(__DIR__) . '/uploads/analysis_' . $id;
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) return;
        $name = 'thumb-' . bin2hex(random_bytes(8)) . '-auto.jpg';
        if (izb_video_ffmpeg_thumbnail($video, $dir . '/' . $name)) {
            @chmod($dir . '/' . $name, 0644);
            $pdo->prepare('UPDATE analyses SET thumbnail_url=? WHERE id=? AND (thumbnail_url IS NULL OR thumbnail_url=\'\')')
                ->execute(['/uploads/analysis_' . $id . '/' . $name, $id]);
        }
    } catch (Throwable $e) { error_log('Analysis auto thumbnail #' . $id . ': ' . $e->getMessage()); }
}

/** Compress ONE waiting analysis (or the given one). Caller holds the compression lock. */
function izb_analysis_video_compress_one(PDO $pdo, ?int $onlyId = null): ?string {
    $sql = "SELECT * FROM analyses WHERE video_state='processing' AND video_attempts < " . IZB_COMPRESS_MAX_ATTEMPTS;
    if ($onlyId !== null) { $st = $pdo->prepare($sql . ' AND id=? LIMIT 1'); $st->execute([$onlyId]); }
    else $st = $pdo->query($sql . ' ORDER BY id DESC LIMIT 1');
    $a = $st->fetch(PDO::FETCH_ASSOC);
    if (!$a) return null;
    $id = (int)$a['id'];
    $src = izb_analysis_video_path($a);
    $fromR2 = false;
    if ($src === null) {
        // The server copy was already removed after the upload to Cloudflare (e.g. it went there
        // unconverted while FFmpeg was missing): FFmpeg reads it from a private link instead.
        $ttl = izb_compress_int('VIDEO_COMPRESS_TIMEOUT_MIN', 240, 5, 1440) * 60 + 7200;
        $url = (!empty($a['r2_key']) && izb_r2_enabled()) ? izb_r2_presign((string)$a['r2_key'], min(604800, $ttl)) : null;
        if ($url === null) {
            $pdo->prepare("UPDATE analyses SET video_state='failed', video_error='Video file missing' WHERE id=?")->execute([$id]);
            return 'analysis #' . $id . ': video file missing';
        }
        $src = $url; $fromR2 = true;
    }
    $ffmpeg = izb_video_ffmpeg_binary();
    $finish = function (string $file, string $state, ?string $error = null) use ($pdo, $id, $a, $src, $fromR2): void {
        if ($fromR2 && $file === $src) { // nothing new on the server: the Cloudflare copy stays as it is
            $pdo->prepare('UPDATE analyses SET video_state=?, video_error=? WHERE id=?')->execute([$state, $error, $id]);
            return;
        }
        $name = basename($file);
        $pdo->prepare('UPDATE analyses SET video_file=?, video_state=?, video_error=?, video_size=?, local_removed=0 WHERE id=?')
            ->execute([$name, $state, $error, (int)filesize($file), $id]);
        if ($file !== $src && !$fromR2) @unlink($src);
        izb_analysis_auto_thumbnail($pdo, $a, $file);
    };
    if (izb_video_config('VIDEO_COMPRESS', '1') === '0') { $finish($src, 'ready'); return 'analysis #' . $id . ': compression off, original kept'; }
    if ($ffmpeg === null || izb_video_ffprobe_binary() === null || !function_exists('proc_open')) {
        // Keep it queued (the original keeps playing); it is converted once FFmpeg works.
        $pdo->prepare("UPDATE analyses SET video_error='FFmpeg not available yet' WHERE id=?")->execute([$id]);
        return 'analysis #' . $id . ': FFmpeg/FFprobe unavailable, waiting (set VIDEO_FFMPEG_BIN / VIDEO_FFPROBE_BIN)';
    }
    $before = $fromR2 ? (int)($a['r2_size'] ?? 0) : (int)filesize($src);
    $probe = izb_video_probe($src);
    $duration = izb_video_probe_duration($probe);
    if (!$probe || $duration <= 0) { $finish($src, 'failed', 'ffprobe could not read the video; original kept'); return 'analysis #' . $id . ': unreadable, original kept'; }
    $isMp4 = (bool)preg_match('/\.mp4$/', (string)$a['video_file']);
    $reasons = izb_video_compress_reasons($src, $probe);
    if (!$reasons && $isMp4) { $finish($src, 'ready'); return 'analysis #' . $id . ': already small and web-safe'; }

    $pdo->prepare('UPDATE analyses SET video_attempts=video_attempts+1 WHERE id=?')->execute([$id]);
    $attempt = (int)$a['video_attempts'] + 1;
    $out = izb_analysis_video_dir() . DIRECTORY_SEPARATOR . sprintf('analysis-%d-%s.mp4', $id, bin2hex(random_bytes(8)));
    $tmp = $out . '.compress';
    $timeout = izb_compress_int('VIDEO_COMPRESS_TIMEOUT_MIN', 240, 5, 1440) * 60;
    $t = microtime(true);
    [$ok, , $err] = izb_video_process(izb_video_compress_command($ffmpeg, $src, $tmp, $probe), $timeout);
    if (!$ok && in_array('HDR', $reasons, true)) { @unlink($tmp); [$ok, , $err] = izb_video_process(izb_video_compress_command($ffmpeg, $src, $tmp, $probe, false), $timeout); }
    $outProbe = $ok && is_file($tmp) ? izb_video_probe($tmp) : [];
    $valid = $outProbe && izb_video_probe_stream($outProbe, 'video') && abs(izb_video_probe_duration($outProbe) - $duration) <= max(2.0, $duration * 0.01);
    if (!$valid) {
        @unlink($tmp);
        $why = $ok ? 'Converted file failed verification' : 'FFmpeg error/timeout: ' . mb_substr(trim($err), -200);
        if ($attempt < IZB_COMPRESS_MAX_ATTEMPTS) {
            $pdo->prepare('UPDATE analyses SET video_error=? WHERE id=?')->execute([$why, $id]);
            return 'analysis #' . $id . ' FAILED (attempt ' . $attempt . '): ' . $why . ' — will retry';
        }
        $finish($src, 'failed', $why . '; original kept');
        return 'analysis #' . $id . ' FAILED: ' . $why . ' — original kept';
    }
    $after = (int)filesize($tmp);
    // Keep the original only if it is a playable MP4 and the new file isn't meaningfully smaller.
    if ($isMp4 && $after > $before * (1 - izb_compress_int('VIDEO_COMPRESS_MIN_SAVING', 10, 0, 90) / 100)
        && !array_intersect(['HDR', 'index at the end'], $reasons) && !preg_grep('/^(codec|pixels|audio) /', $reasons)) {
        @unlink($tmp); $finish($src, 'ready'); return 'analysis #' . $id . ': result not smaller, original kept';
    }
    // Still the same video? (it may have been replaced or deleted during the encode)
    $chk = $pdo->prepare('SELECT video_file FROM analyses WHERE id=?'); $chk->execute([$id]);
    if ($chk->fetchColumn() !== $a['video_file']) { @unlink($tmp); return 'analysis #' . $id . ': video changed during encode, discarded'; }
    if (!@rename($tmp, $out)) { @unlink($tmp); return 'analysis #' . $id . ': cannot save converted file, will retry'; }
    @chmod($out, 0600);
    $finish($out, 'ready');
    return sprintf('analysis #%d: %.1f MiB -> %.1f MiB (-%d%%) in %ds', $id, $before / 1048576, $after / 1048576,
        (int)round(100 - $after * 100 / max(1, $before)), (int)round(microtime(true) - $t));
}

/** Upload finished analyses to R2 and remove server copies. Caller holds the compression lock. */
function izb_analysis_r2_sync(PDO $pdo, int $limit = 2): array {
    $c = izb_r2_config();
    if (!$c) return [];
    $log = []; $uploads = 0;
    foreach ($pdo->query("SELECT * FROM analyses WHERE video_state IN ('ready','failed') AND video_file IS NOT NULL ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC) as $a) {
        $id = (int)$a['id'];
        $local = izb_analysis_video_path($a);
        if ($local === null) continue;
        if (!preg_match('/\.mp4$/', $local)) continue; // only web-safe MP4s go to the bucket
        $size = (int)filesize($local);
        $key = izb_analysis_r2_prefix() . basename($local);
        if ((string)($a['r2_key'] ?? '') !== $key || (int)($a['r2_size'] ?? 0) !== $size) {
            if ($uploads >= $limit) continue;
            if (!izb_r2_has_room($pdo, $size - (int)($a['r2_size'] ?? 0))) { $log[] = 'r2 analysis #' . $id . ': R2_MAX_GB reached, stays on this server'; continue; }
            $uploads++;
            if (!izb_r2_put_file($local, $key) || izb_r2_head_size($key) !== $size) { $log[] = 'r2 analysis #' . $id . ': upload FAILED, will retry'; continue; }
            $pdo->prepare('UPDATE analyses SET r2_key=?, r2_size=? WHERE id=?')->execute([$key, $size, $id]);
            $log[] = sprintf('r2 analysis #%d: uploaded %.1f MiB', $id, $size / 1048576);
            // Reconverted video: the old (unconverted) bucket copy is no longer used.
            $oldKey = (string)($a['r2_key'] ?? '');
            if ($oldKey !== '' && $oldKey !== $key) {
                $log[] = 'r2 analysis #' . $id . ': ' . (izb_r2_delete($oldKey) ? 'old copy deleted' : 'could not delete old copy ' . $oldKey);
            }
        }
        if ($c['keep_local'] || @filemtime($local) > time() - 1800 || empty($a['thumbnail_url'])) continue;
        if (izb_r2_head_size($key) !== $size) continue;
        if (@unlink($local)) {
            $pdo->prepare('UPDATE analyses SET local_removed=1 WHERE id=?')->execute([$id]);
            $log[] = sprintf('r2 analysis #%d: server copy removed (%.1f MiB freed)', $id, $size / 1048576);
        }
    }
    return $log;
}

/** Cron entry: migrate legacy files, compress one analysis, sync to R2. */
function izb_analysis_video_run(PDO $pdo, ?int $onlyId = null): array {
    try { $pdo->query('SELECT 1 FROM analyses LIMIT 1'); } catch (Throwable $e) { return []; } // no analyses table yet
    izb_analysis_video_schema($pdo);
    $lock = fopen(izb_video_storage_dir() . DIRECTORY_SEPARATOR . '.video-compress.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) return [];
    try {
        $log = izb_analysis_video_migrate_legacy($pdo);
        if ($msg = izb_analysis_video_compress_one($pdo, $onlyId)) $log[] = $msg;
        return array_merge($log, izb_analysis_r2_sync($pdo, 2));
    } finally { flock($lock, LOCK_UN); fclose($lock); }
}

function izb_analysis_video_label(array $a): string {
    $mib = static fn($b) => number_format((int)$b / 1048576, 1) . ' MiB';
    $s = match ((string)($a['video_state'] ?? '')) {
        'processing' => 'Видео: компресира се… (оригиналът вече може да се гледа)',
        'ready' => 'Видео: ' . $mib($a['video_size']) . ((int)$a['video_original_size'] > (int)$a['video_size'] ? ' (от ' . $mib($a['video_original_size']) . ')' : ''),
        'failed' => 'Видео: компресията не успя, пази се оригиналът',
        default => 'Видео: публичен файл, ще бъде преместен при следващия cron',
    };
    if (!empty($a['r2_key'])) $s .= ' · Cloudflare R2';
    return $s;
}
