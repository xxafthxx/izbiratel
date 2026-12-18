<?php
/**
 * Manual / optional cron runner for video compression (normally video_sync.php already does it).
 *   php app/cli/video_compress.php            compress the next waiting video
 *   php app/cli/video_compress.php --all      compress every waiting video, one after another
 *   php app/cli/video_compress.php --id=12    (re)compress video #12 now (also retries a failed one)
 *   php app/cli/video_compress.php --status   list compression state of all local videos
 *   php app/cli/video_compress.php --analysis=5  process „Анализ“ #5 now (started automatically after upload)
 *   php app/cli/video_compress.php --analyses    process all waiting „Анализи“ now
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden'); }
umask(0077);
require_once dirname(__DIR__) . '/analysis_video.php';
require_once dirname(__DIR__, 2) . '/backend/db_connection.php';
@set_time_limit(0);
$opts = getopt('', ['all', 'id:', 'status', 'analysis:', 'analyses']);
try {
    izb_video_schema($pdo);
    if (isset($opts['status'])) {
        $df = (string)ini_get('disable_functions');
        echo 'PHP ' . PHP_VERSION . ' (' . PHP_BINARY . ")\n";
        echo 'proc_open: ' . (function_exists('proc_open') ? 'OK' : 'DISABLED (enable it in cPanel » PHP Manager by SuperHosting)') . "\n";
        echo 'open_basedir: ' . ((string)ini_get('open_basedir') ?: '(none)') . "\n";
        echo 'disable_functions: ' . ($df ?: '(none)') . "\n";
        foreach (['/usr/bin/ffmpeg', '/usr/bin/ffprobe', (getenv('HOME') ?: '~') . '/bin/ffmpeg', (getenv('HOME') ?: '~') . '/bin/ffprobe'] as $p) {
            echo $p . ': ' . (@is_file($p) ? (@is_executable($p) ? 'present, executable' : 'present, NOT executable (set permissions 0755)') : 'not visible') . "\n";
        }
        echo 'R2: ' . (izb_r2_enabled() ? 'configured' : 'not configured') . "\n";
        echo 'FFmpeg: ' . (izb_video_ffmpeg_binary() ?? 'NOT FOUND') . '  FFprobe: ' . (izb_video_ffprobe_binary() ?? 'NOT FOUND') . "\n";
        foreach ($pdo->query("SELECT * FROM subscriber_videos WHERE local_filename IS NOT NULL ORDER BY id DESC") as $v) {
            printf("#%d %-9s attempts=%d %s %s\n", $v['id'], $v['compress_state'] ?? 'pending', $v['compress_attempts'],
                izb_video_compress_label($v), $v['compress_error'] ? '(' . $v['compress_error'] . ')' : '');
        }
        exit(0);
    }
    if (isset($opts['analysis']) || isset($opts['analyses'])) {
        $only = isset($opts['analysis']) ? (int)$opts['analysis'] : null;
        // Uploaded a moment ago: wait (max 2 h) while another encode holds the lock, then go.
        for ($i = 0; $i < ($only !== null ? 240 : 50); $i++) {
            $lines = izb_analysis_video_run($pdo, $only);
            foreach ($lines as $line) echo gmdate('c') . ' ' . $line . "\n";
            if (preg_grep('/unavailable/', $lines)) break; // no FFmpeg: nothing more to do now
            if ($only !== null) {
                $st = $pdo->prepare("SELECT video_state FROM analyses WHERE id=?"); $st->execute([$only]);
                if ($st->fetchColumn() !== 'processing') break;
                if (!$lines) sleep(30); // lock busy
            } elseif (!$lines) break;
        }
        exit(0);
    }
    $id = isset($opts['id']) ? (int)$opts['id'] : null;
    if ($id !== null) {
        $pdo->prepare("UPDATE subscriber_videos SET compress_state='pending',compress_attempts=0,compress_error=NULL WHERE id=? AND status='published'")->execute([$id]);
    }
    if (!izb_compress_enabled()) { echo "Compression disabled (VIDEO_COMPRESS=0)\n"; exit(0); }
    $lines = izb_video_compress_run($pdo, isset($opts['all']) ? 50 : 1, $id);
    foreach ($lines ?: ['compress: nothing waiting'] as $line) echo gmdate('c') . ' ' . $line . "\n";
} catch (Throwable $e) {
    error_log('Izbiratel video compress error: ' . $e->getMessage());
    fwrite(STDERR, 'Video compress failed: ' . $e->getMessage() . "\n");
    exit(1);
}
