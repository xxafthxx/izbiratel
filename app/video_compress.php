<?php
/**
 * Izbiratel — shrink downloaded news MP4s for smaller disk usage and smoother playback.
 *
 * Same web-safe target as ClubFit (backend/video_encode.php):
 *   H.264 High, 8-bit yuv420p, long side <= 1280 px, capped bitrate, AAC stereo,
 *   "faststart" (index at the front so playback/seeking starts immediately),
 *   iPhone/HDR footage tone-mapped to normal SDR colours when FFmpeg supports it.
 *
 * Runs ONLY from the cron CLI (app/cli/video_sync.php or app/cli/video_compress.php),
 * one video at a time, under its own lock, so the 15-minute Drive sync keeps working
 * while a long encode is in progress.
 *
 * Safety:
 *   - The original keeps being served until the new file is fully written and verified
 *     (same duration, valid MP4, actually smaller). Then it is swapped in atomically
 *     under the SAME file name, so video_file.php / thumbnails need no changes.
 *   - If FFmpeg is missing, fails, is killed by the host or the result is not smaller,
 *     the original stays untouched. After 3 failed attempts the video is left as-is.
 *   - The original remains in Google Drive in any case.
 *
 * Optional .env keys (defaults in brackets):
 *   VIDEO_COMPRESS=1              0 disables compression completely            [1]
 *   VIDEO_COMPRESS_MAX_SIDE=1280  long side in px (1280 = 720p, 1920 = 1080p)  [1280]
 *   VIDEO_COMPRESS_CRF=24         quality, lower = better/larger (18–30)        [24]
 *   VIDEO_COMPRESS_MAXRATE_K=2500 video bitrate cap in kbit/s                   [2500]
 *   VIDEO_COMPRESS_AUDIO_K=96     AAC audio bitrate in kbit/s                   [96]
 *   VIDEO_COMPRESS_PRESET=veryfast x264 preset (ultrafast…slow)                 [veryfast]
 *   VIDEO_COMPRESS_THREADS=2      CPU threads (keep low on shared hosting)      [2]
 *   VIDEO_COMPRESS_TIMEOUT_MIN=240 kill an encode after this many minutes       [240]
 *   VIDEO_COMPRESS_MIN_SAVING=10  keep result only if at least N % smaller      [10]
 */
require_once __DIR__ . '/video_sync.php';

const IZB_COMPRESS_MAX_ATTEMPTS = 3;

// Also defined in newer app/video_sync.php; kept here so an older copy of that file can't break this one.
if (!function_exists('izb_video_tool_runs')) {
    function izb_video_tool_runs(string $tool): bool {
        if (!function_exists('proc_open') || ($tool !== 'ffmpeg' && $tool !== 'ffprobe' && !str_starts_with($tool, '/'))) return false;
        [$ok, $out, $err] = izb_video_process([$tool, '-hide_banner', '-version'], 8);
        return $ok && stripos($out . $err, 'version') !== false;
    }
}

function izb_compress_enabled(): bool { return izb_video_config('VIDEO_COMPRESS', '1') !== '0'; }
function izb_compress_int(string $key, int $default, int $min, int $max): int {
    $v = izb_video_config($key, (string)$default);
    return is_numeric($v) ? max($min, min($max, (int)$v)) : $default;
}
function izb_compress_temp_path(string $final): string { return $final . '.compress'; }

function izb_video_ffprobe_binary(): ?string {
    $configured = izb_video_config('VIDEO_FFPROBE_BIN');
    $ffmpeg = izb_video_ffmpeg_binary();
    $candidates = $configured !== '' ? [$configured] : [
        $ffmpeg !== null ? dirname($ffmpeg) . '/ffprobe' : '',
        '/usr/bin/ffprobe', '/usr/local/bin/ffprobe', '/opt/ffmpeg/bin/ffprobe',
        getenv('HOME') ? getenv('HOME') . '/bin/ffprobe' : '',
    ];
    foreach ($candidates as $c) {
        if ($c === '' || !str_starts_with($c, '/')) continue;
        $real = @realpath($c);
        if ($real !== false && @is_file($real) && @is_executable($real)) return $real;
    }
    // open_basedir fallback, like izb_video_ffmpeg_binary()
    foreach (array_merge(array_filter($candidates), ['ffprobe']) as $c) if (izb_video_tool_runs($c)) return $c;
    return null;
}

/** ffprobe JSON (streams + format) or [] when unavailable. */
function izb_video_probe(string $file): array {
    $probe = izb_video_ffprobe_binary();
    if ($probe === null) return [];
    [$ok, $out] = izb_video_process([$probe, '-v', 'error', '-print_format', 'json', '-show_streams', '-show_format', $file], 30);
    $data = $ok ? json_decode($out, true) : null;
    return is_array($data) ? $data : [];
}
function izb_video_probe_stream(array $probe, string $type): ?array {
    foreach ($probe['streams'] ?? [] as $s) if (($s['codec_type'] ?? '') === $type) return $s;
    return null;
}
function izb_video_probe_duration(array $probe): float {
    $d = (float)($probe['format']['duration'] ?? 0);
    return is_finite($d) && $d > 0 ? $d : 0.0;
}

/** Is the MP4 index (moov) before the media data? */
function izb_video_is_faststart(string $path): bool {
    if (!is_file($path)) return false; // remote (Cloudflare) input: just re-encode with +faststart
    $fh = @fopen($path, 'rb');
    if (!$fh) return false;
    $offset = 0; $size = (int)filesize($path);
    for ($i = 0; $i < 64 && $offset < $size; $i++) {
        fseek($fh, $offset);
        $h = fread($fh, 16);
        if ($h === false || strlen($h) < 8) break;
        $len = unpack('N', substr($h, 0, 4))[1];
        $type = substr($h, 4, 4);
        if ($len === 1 && strlen($h) >= 16) {
            $len = unpack('N', substr($h, 8, 4))[1] * 4294967296 + unpack('N', substr($h, 12, 4))[1];
        }
        if ($type === 'moov') { fclose($fh); return true; }
        if ($type === 'mdat') { fclose($fh); return false; }
        if ($len < 8) break;
        $offset += $len;
    }
    fclose($fh);
    return false;
}

/** Reasons the file would benefit from re-encoding ([] = already small and web-safe). */
function izb_video_compress_reasons(string $path, array $probe): array {
    $v = izb_video_probe_stream($probe, 'video');
    if (!$v) return ['no video stream'];
    $r = [];
    if (strtolower($v['codec_name'] ?? '') !== 'h264') $r[] = 'codec ' . ($v['codec_name'] ?? '?');
    $pix = strtolower($v['pix_fmt'] ?? '');
    if ($pix !== '' && !in_array($pix, ['yuv420p', 'yuvj420p'], true)) $r[] = 'pixels ' . $pix;
    $maxSide = izb_compress_int('VIDEO_COMPRESS_MAX_SIDE', 1280, 360, 3840);
    if (max((int)($v['width'] ?? 0), (int)($v['height'] ?? 0)) > $maxSide) $r[] = 'size ' . ($v['width'] ?? '?') . 'x' . ($v['height'] ?? '?');
    if (in_array(strtolower($v['color_transfer'] ?? ''), ['arib-std-b67', 'smpte2084'], true)) $r[] = 'HDR';
    $limit = (izb_compress_int('VIDEO_COMPRESS_MAXRATE_K', 2500, 300, 20000) + izb_compress_int('VIDEO_COMPRESS_AUDIO_K', 96, 32, 320)) * 1000;
    $br = (int)($probe['format']['bit_rate'] ?? 0);
    if ($br > $limit * 1.25) $r[] = 'bitrate ' . round($br / 1000000, 1) . ' Mbit/s';
    $a = izb_video_probe_stream($probe, 'audio');
    if ($a && strtolower($a['codec_name'] ?? '') !== 'aac') $r[] = 'audio ' . ($a['codec_name'] ?? '?');
    if (!izb_video_is_faststart($path)) $r[] = 'index at the end';
    return $r;
}

function izb_video_ffmpeg_has_filter(string $ffmpeg, string $name): bool {
    static $list = null;
    if ($list === null) { [, $out, $err] = izb_video_process([$ffmpeg, '-hide_banner', '-filters'], 15); $list = $out . $err; }
    return (bool)preg_match('/\s' . preg_quote($name, '/') . '\s/', $list);
}

/** -vf chain: fit within the long side (never upscale), HDR -> SDR when possible, 8-bit 4:2:0. */
function izb_video_filter_chain(string $ffmpeg, array $probe, bool $allowTonemap = true): string {
    $side = izb_compress_int('VIDEO_COMPRESS_MAX_SIDE', 1280, 360, 3840);
    $v = izb_video_probe_stream($probe, 'video') ?? [];
    $transfer = strtolower($v['color_transfer'] ?? '');
    $chain = ["scale='if(gte(iw,ih),min({$side},iw),-2)':'if(gte(iw,ih),-2,min({$side},ih))'"];
    if ($allowTonemap && in_array($transfer, ['arib-std-b67', 'smpte2084'], true)
        && izb_video_ffmpeg_has_filter($ffmpeg, 'zscale') && izb_video_ffmpeg_has_filter($ffmpeg, 'tonemap')) {
        array_push($chain,
            "zscale=tin={$transfer}:min=bt2020nc:pin=bt2020:t=linear:npl=100",
            'format=gbrpf32le', 'zscale=p=bt709', 'tonemap=tonemap=hable:desat=0', 'zscale=t=bt709:m=bt709:r=tv');
    }
    $chain[] = 'format=yuv420p';
    return implode(',', $chain);
}

/** Argument array for FFmpeg (no shell involved). */
function izb_video_compress_command(string $ffmpeg, string $in, string $out, array $probe, bool $allowTonemap = true): array {
    $presets = ['ultrafast', 'superfast', 'veryfast', 'faster', 'fast', 'medium', 'slow'];
    $preset = izb_video_config('VIDEO_COMPRESS_PRESET', 'veryfast');
    if (!in_array($preset, $presets, true)) $preset = 'veryfast';
    $maxrate = izb_compress_int('VIDEO_COMPRESS_MAXRATE_K', 2500, 300, 20000);
    $cmd = [];
    $nice = '/usr/bin/nice';
    if (is_file($nice) && is_executable($nice)) array_push($cmd, $nice, '-n', '15'); // stay polite on shared hosting
    array_push($cmd, $ffmpeg, '-hide_banner', '-nostdin', '-loglevel', 'error', '-y',
        '-i', $in, '-map', '0:v:0',
        '-vf', izb_video_filter_chain($ffmpeg, $probe, $allowTonemap),
        '-c:v', 'libx264', '-preset', $preset, '-profile:v', 'high',
        '-crf', (string)izb_compress_int('VIDEO_COMPRESS_CRF', 24, 16, 34),
        '-maxrate', $maxrate . 'k', '-bufsize', ($maxrate * 2) . 'k', '-pix_fmt', 'yuv420p',
        '-color_primaries', 'bt709', '-color_trc', 'bt709', '-colorspace', 'bt709');
    if (izb_video_probe_stream($probe, 'audio') !== null) {
        array_push($cmd, '-map', '0:a:0?', '-c:a', 'aac', '-b:a', izb_compress_int('VIDEO_COMPRESS_AUDIO_K', 96, 32, 320) . 'k', '-ac', '2');
    } else {
        $cmd[] = '-an';
    }
    array_push($cmd, '-map_metadata', '-1', '-movflags', '+faststart',
        '-threads', (string)izb_compress_int('VIDEO_COMPRESS_THREADS', 2, 1, 16), '-f', 'mp4', $out);
    return $cmd;
}

/** Next published local video that has not been compressed yet. */
function izb_video_compress_candidate(PDO $pdo, ?int $onlyId = null): ?array {
    $sql = "SELECT * FROM subscriber_videos WHERE status='published' AND local_filename IS NOT NULL
            AND (compress_state IS NULL OR compress_state IN ('pending','running'))
            AND compress_attempts < " . IZB_COMPRESS_MAX_ATTEMPTS;
    if ($onlyId !== null) {
        $stmt = $pdo->prepare($sql . ' AND id=? LIMIT 1'); $stmt->execute([$onlyId]);
    } else {
        $stmt = $pdo->query($sql . ' ORDER BY COALESCE(drive_created,drive_modified,created_at) DESC, id DESC LIMIT 1');
    }
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

function izb_video_compress_mark(PDO $pdo, int $id, string $state, ?string $error = null, array $extra = []): void {
    $sets = ['compress_state=?', 'compress_error=?']; $args = [$state, $error !== null ? mb_substr($error, 0, 480) : null];
    foreach ($extra as $col => $val) { $sets[] = $col . '=?'; $args[] = $val; }
    $args[] = $id;
    $pdo->prepare('UPDATE subscriber_videos SET ' . implode(',', $sets) . ' WHERE id=?')->execute($args);
}

/**
 * Compress ONE video. Returns a short log message, or null when there is nothing to do.
 * Caller must hold the compression lock (see izb_video_compress_run()).
 */
function izb_video_compress_one(PDO $pdo, ?int $onlyId = null): ?string {
    $v = izb_video_compress_candidate($pdo, $onlyId);
    if (!$v) return null;
    $id = (int)$v['id'];
    $ffmpeg = izb_video_ffmpeg_binary();
    if ($ffmpeg === null || izb_video_ffprobe_binary() === null || !function_exists('proc_open')) {
        return 'compress: FFmpeg/FFprobe/proc_open unavailable in cron PHP; video #' . $id . ' left as-is (set VIDEO_FFMPEG_BIN / VIDEO_FFPROBE_BIN)';
    }
    $src = izb_video_file_path($v);
    $fromR2 = false;
    if ($src === null) {
        // Only the Cloudflare copy exists (uploaded before FFmpeg worked): FFmpeg reads it from a
        // private link, the result is uploaded back over the same bucket object.
        $timeoutSec = izb_compress_int('VIDEO_COMPRESS_TIMEOUT_MIN', 240, 5, 1440) * 60;
        $url = (!empty($v['local_removed']) && !empty($v['r2_key']) && izb_r2_enabled()) ? izb_r2_presign((string)$v['r2_key'], min(604800, $timeoutSec + 7200)) : null;
        if ($url === null) { izb_video_compress_mark($pdo, $id, 'failed', 'Local MP4 missing'); return 'compress #' . $id . ': local MP4 missing'; }
        $src = $url; $fromR2 = true;
    }
    $tmp = $fromR2 ? izb_compress_temp_path(izb_video_storage_dir() . DIRECTORY_SEPARATOR . (string)$v['local_filename']) : izb_compress_temp_path($src);
    if (is_file($tmp)) @unlink($tmp); // leftover from a run the host killed

    $before = $fromR2 ? (int)$v['r2_size'] : (int)filesize($src);
    $probe = izb_video_probe($src);
    $duration = izb_video_probe_duration($probe);
    if (!$probe || $duration <= 0) {
        izb_video_compress_mark($pdo, $id, 'failed', 'ffprobe could not read the video', ['original_size' => $before]);
        return 'compress #' . $id . ': unreadable by ffprobe';
    }
    $reasons = izb_video_compress_reasons($src, $probe);
    if (!$reasons) {
        izb_video_compress_mark($pdo, $id, 'skipped', null, ['original_size' => $before, 'compressed_size' => $before, 'compressed_at' => gmdate('Y-m-d H:i:s')]);
        return 'compress #' . $id . ': already small and web-safe';
    }

    // Free-space check for the temporary file (estimated from the bitrate cap, never more than the original).
    $estimate = (int)min($before, ((izb_compress_int('VIDEO_COMPRESS_MAXRATE_K', 2500, 300, 20000) + izb_compress_int('VIDEO_COMPRESS_AUDIO_K', 96, 32, 320)) * 125 * $duration) * 1.1);
    $free = @disk_free_space(dirname($tmp));
    $reserve = max(0, (float)izb_video_config('VIDEO_MIN_FREE_GB', '3')) * 1000000000 / 3; // temp file is short-lived
    if ($free !== false && $free - $estimate < $reserve) return 'compress #' . $id . ': not enough free space right now, will retry';

    // Count the attempt BEFORE encoding, so a run killed by the host still counts.
    $pdo->prepare("UPDATE subscriber_videos SET compress_state='running',compress_error=NULL,compress_attempts=compress_attempts+1,original_size=COALESCE(original_size,?) WHERE id=?")
        ->execute([$before, $id]);
    $attempt = (int)$v['compress_attempts'] + 1;

    $timeout = izb_compress_int('VIDEO_COMPRESS_TIMEOUT_MIN', 240, 5, 1440) * 60;
    $started = microtime(true);
    [$ok, , $err] = izb_video_process(izb_video_compress_command($ffmpeg, $src, $tmp, $probe), $timeout);
    if (!$ok && in_array('HDR', $reasons, true)) { // builds without zscale/tonemap: plain conversion
        @unlink($tmp);
        [$ok, , $err] = izb_video_process(izb_video_compress_command($ffmpeg, $src, $tmp, $probe, false), $timeout);
    }
    $seconds = (int)round(microtime(true) - $started);

    $fail = function (string $why) use ($pdo, $id, $tmp, $attempt): string {
        @unlink($tmp);
        $final = $attempt >= IZB_COMPRESS_MAX_ATTEMPTS;
        izb_video_compress_mark($pdo, $id, $final ? 'failed' : 'pending', $why);
        error_log('Izbiratel video compress #' . $id . ': ' . $why);
        return 'compress #' . $id . ' FAILED (attempt ' . $attempt . '/' . IZB_COMPRESS_MAX_ATTEMPTS . '): ' . $why . ($final ? ' — keeping original' : ' — will retry');
    };
    if (!$ok) return $fail('FFmpeg error/timeout after ' . $seconds . 's: ' . mb_substr(trim($err), -300));
    clearstatcache(true, $tmp);
    $after = is_file($tmp) ? (int)filesize($tmp) : 0;
    if ($after <= 0) return $fail('FFmpeg produced no output');
    try { izb_video_validate_mp4($tmp, null); } catch (Throwable $e) { return $fail($e->getMessage()); }
    $outProbe = izb_video_probe($tmp);
    $outDuration = izb_video_probe_duration($outProbe);
    if (!izb_video_probe_stream($outProbe, 'video') || abs($outDuration - $duration) > max(2.0, $duration * 0.01)) {
        return $fail(sprintf('Duration mismatch (%.1fs vs %.1fs)', $outDuration, $duration));
    }
    $minSaving = izb_compress_int('VIDEO_COMPRESS_MIN_SAVING', 10, 0, 90);
    if ($after > $before * (1 - $minSaving / 100)) {
        @unlink($tmp);
        izb_video_compress_mark($pdo, $id, 'skipped', 'Result was not smaller enough; original kept',
            ['original_size' => $before, 'compressed_size' => $before, 'compressed_at' => gmdate('Y-m-d H:i:s')]);
        return 'compress #' . $id . ': result not ' . $minSaving . '% smaller, original kept';
    }

    // The video may have been pruned/archived while we were encoding — never resurrect it.
    $check = $pdo->prepare("SELECT local_filename FROM subscriber_videos WHERE id=? AND status='published' LIMIT 1");
    $check->execute([$id]);
    if ($check->fetchColumn() !== $v['local_filename'] || (!$fromR2 && !is_file($src))) { @unlink($tmp); return 'compress #' . $id . ': video removed during encode, discarded'; }

    if ($fromR2) { // replace the bucket copy with the small file; keep nothing on the server
        $key = (string)$v['r2_key'];
        if (!izb_r2_put_file($tmp, $key) || izb_r2_head_size($key) !== $after) return $fail('Upload of the compressed file to Cloudflare failed');
        @unlink($tmp);
        $pdo->prepare('UPDATE subscriber_videos SET r2_size=?,r2_uploaded_at=UTC_TIMESTAMP() WHERE id=?')->execute([$after, $id]);
        izb_video_compress_mark($pdo, $id, 'done', null,
            ['original_size' => $before, 'compressed_size' => $after, 'compressed_at' => gmdate('Y-m-d H:i:s')]);
        return sprintf('compress #%d (from Cloudflare): %.1f MiB -> %.1f MiB (-%d%%) in %ds', $id, $before / 1048576, $after / 1048576,
            (int)round(100 - $after * 100 / max(1, $before)), $seconds);
    }

    @chmod($tmp, 0600);
    if (!@rename($tmp, $src)) return $fail('Cannot replace the original file');
    @chmod($src, 0600);
    izb_video_compress_mark($pdo, $id, 'done', null,
        ['original_size' => $before, 'compressed_size' => $after, 'compressed_at' => gmdate('Y-m-d H:i:s')]);
    return sprintf('compress #%d: %.1f MiB -> %.1f MiB (-%d%%) in %ds [%s]', $id, $before / 1048576, $after / 1048576,
        (int)round(100 - $after * 100 / $before), $seconds, implode(', ', $reasons));
}

/**
 * Takes the compression lock and compresses up to $limit videos.
 * @return string[] log lines (empty when nothing to do or another run is busy)
 */
function izb_video_compress_run(PDO $pdo, int $limit = 1, ?int $onlyId = null): array {
    if (!izb_compress_enabled()) return [];
    $dir = izb_video_storage_dir();
    $lock = fopen($dir . DIRECTORY_SEPARATOR . '.video-compress.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) return ['compress: another compression is already running'];
    $log = [];
    try {
        // A 'running' row without the lock held means the previous encoder was killed.
        $pdo->exec("UPDATE subscriber_videos SET compress_state='pending' WHERE compress_state='running'");
        for ($i = 0; $i < $limit; $i++) {
            $msg = izb_video_compress_one($pdo, $onlyId);
            if ($msg === null) break;
            $log[] = $msg;
            if (str_contains($msg, 'unavailable') || str_contains($msg, 'free space') || $onlyId !== null) break;
        }
    } finally { flock($lock, LOCK_UN); fclose($lock); }
    return $log;
}

/** Cloudflare R2 upload step, under the compression lock so it never uploads a file mid-encode. */
function izb_video_r2_run(PDO $pdo, int $limit = 2): array {
    if (!izb_r2_enabled()) return [];
    $lock = fopen(izb_video_storage_dir() . DIRECTORY_SEPARATOR . '.video-compress.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) return []; // an encode is running; next cron uploads
    try { return izb_r2_sync($pdo, $limit); }
    finally { flock($lock, LOCK_UN); fclose($lock); }
}

/** Human-readable status for the admin page. */
function izb_video_compress_label(array $v): string {
    $mib = static fn($b) => number_format((int)$b / 1048576, 1) . ' MiB';
    switch ((string)($v['compress_state'] ?? '')) {
        case 'done':
            $o = (int)$v['original_size']; $c = (int)$v['compressed_size'];
            return 'Компресирано: ' . $mib($o) . ' → ' . $mib($c) . ($o > 0 ? ' (−' . (int)round(100 - $c * 100 / $o) . '%)' : '');
        case 'skipped': return 'Компресия: не е нужна (файлът вече е малък)';
        case 'running': return 'Компресия: в процес…';
        case 'failed':  return 'Компресия: неуспешна, пази се оригиналът';
        default:        return (string)($v['status'] ?? '') === 'published' ? 'Компресия: на опашка (при следващия cron)' : '';
    }
}
