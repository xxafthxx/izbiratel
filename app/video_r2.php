<?php
/**
 * Izbiratel — news videos on Cloudflare R2 (same approach as ClubFit backend/r2.php).
 *
 * Switched on by four .env settings; without them nothing changes and videos keep
 * streaming from this server:
 *   R2_ACCOUNT_ID, R2_ACCESS_KEY_ID, R2_SECRET_ACCESS_KEY, R2_BUCKET
 * Optional:
 *   R2_PREFIX=izbiratel/news/   folder inside the bucket (lets you share ClubFit's bucket)
 *   R2_LINK_TTL=21600           private link lifetime in seconds (default 6 h, so long videos keep seeking)
 *   R2_KEEP_LOCAL=0             1 = keep the server copy after upload
 *   R2_MAX_GB=9.5               stop uploading at this bucket size (stays inside the 10 GB free tier);
 *                               videos that don't fit keep streaming from this server
 *   R2_ANALYSES_PREFIX=izbiratel/analyses/  folder for „Анализи“ (app/analysis_video.php)
 *
 * Flow:
 *   cron (app/cli/video_sync.php): Drive download -> compression -> izb_r2_sync() uploads the
 *   final MP4, checks the bucket size with HEAD, then deletes the server copy;
 *   video_file.php checks the subscription as before, then redirects to a private, expiring
 *   R2 link, so the phone streams directly from Cloudflare instead of through PHP.
 *   Pruning old news / "Изтрий локалното копие" also delete the bucket copy.
 * Requests are signed with AWS Signature V4 (no SDK).
 */
require_once __DIR__ . '/bootstrap.php';

function izb_r2_config(): ?array {
    static $cfg = false;
    if ($cfg !== false) return $cfg;
    $get = static fn(string $k): string => trim((string)izb_env($k, ''));
    $account = $get('R2_ACCOUNT_ID'); $key = $get('R2_ACCESS_KEY_ID');
    $secret = $get('R2_SECRET_ACCESS_KEY'); $bucket = $get('R2_BUCKET');
    if ($account === '' || $key === '' || $secret === '' || $bucket === '') return $cfg = null;
    if (!preg_match('/^[a-f0-9]{32}$/i', $account) || !preg_match('/^[a-z0-9][a-z0-9.-]{1,62}$/', $bucket)) {
        error_log('Izbiratel R2: R2_ACCOUNT_ID or R2_BUCKET looks invalid; R2 disabled');
        return $cfg = null;
    }
    $prefix = trim($get('R2_PREFIX') ?: 'izbiratel/news/', '/');
    $prefix = preg_match('#^[A-Za-z0-9._/-]{1,200}$#', $prefix) ? $prefix . '/' : 'izbiratel/news/';
    $ttl = (int)$get('R2_LINK_TTL');
    return $cfg = [
        'host' => strtolower($account) . '.r2.cloudflarestorage.com', 'key' => $key, 'secret' => $secret,
        'bucket' => $bucket, 'region' => 'auto', 'prefix' => $prefix,
        'ttl' => $ttl >= 300 && $ttl <= 604800 ? $ttl : 21600,
        'keep_local' => $get('R2_KEEP_LOCAL') === '1',
    ];
}
function izb_r2_enabled(): bool { return izb_r2_config() !== null; }

function izb_r2_enc(string $s): string { return str_replace('%7E', '~', rawurlencode($s)); }
function izb_r2_enc_path(string $path): string { return implode('/', array_map('izb_r2_enc', explode('/', $path))); }

/** Core SigV4 signer. Returns [signature, signedHeaders]. */
function izb_r2_sign(string $method, string $encodedPath, array $query, array $headers, string $payloadHash,
                     string $amzDate, string $region, string $service, string $secret): array {
    ksort($query, SORT_STRING);
    $qs = [];
    foreach ($query as $k => $v) $qs[] = izb_r2_enc((string)$k) . '=' . izb_r2_enc((string)$v);
    $h = [];
    foreach ($headers as $k => $v) $h[strtolower($k)] = preg_replace('/\s+/', ' ', trim((string)$v));
    ksort($h, SORT_STRING);
    $canonHeaders = '';
    foreach ($h as $k => $v) $canonHeaders .= $k . ':' . $v . "\n";
    $signed = implode(';', array_keys($h));
    $canonical = $method . "\n" . $encodedPath . "\n" . implode('&', $qs) . "\n" . $canonHeaders . "\n" . $signed . "\n" . $payloadHash;
    $date = substr($amzDate, 0, 8);
    $toSign = "AWS4-HMAC-SHA256\n{$amzDate}\n{$date}/{$region}/{$service}/aws4_request\n" . hash('sha256', $canonical);
    $k = hash_hmac('sha256', $date, 'AWS4' . $secret, true);
    $k = hash_hmac('sha256', $region, $k, true);
    $k = hash_hmac('sha256', $service, $k, true);
    $k = hash_hmac('sha256', 'aws4_request', $k, true);
    return [hash_hmac('sha256', $toSign, $k), $signed];
}

/** Bucket key for a video record. */
function izb_r2_key(array $v): string {
    $c = izb_r2_config();
    return ($c['prefix'] ?? 'izbiratel/news/') . (string)$v['local_filename'];
}

/** Private, expiring GET link for an object key. */
function izb_r2_presign(string $objectKey, ?int $ttl = null): ?string {
    $c = izb_r2_config();
    if (!$c) return null;
    $amzDate = gmdate('Ymd\THis\Z');
    $path = izb_r2_enc_path('/' . $c['bucket'] . '/' . ltrim($objectKey, '/'));
    $query = [
        'X-Amz-Algorithm' => 'AWS4-HMAC-SHA256',
        'X-Amz-Credential' => $c['key'] . '/' . substr($amzDate, 0, 8) . '/auto/s3/aws4_request',
        'X-Amz-Date' => $amzDate,
        'X-Amz-Expires' => (string)($ttl ?? $c['ttl']),
        'X-Amz-SignedHeaders' => 'host',
    ];
    [$sig] = izb_r2_sign('GET', $path, $query, ['host' => $c['host']], 'UNSIGNED-PAYLOAD', $amzDate, 'auto', 's3', $c['secret']);
    ksort($query, SORT_STRING);
    $qs = [];
    foreach ($query as $k => $v) $qs[] = izb_r2_enc($k) . '=' . izb_r2_enc($v);
    return (getenv('R2_TEST_ENDPOINT') ?: 'https://' . $c['host']) . $path . '?' . implode('&', $qs) . '&X-Amz-Signature=' . $sig;
}

/** Signed request. Returns [httpStatus, body-or-headers]. $file streams a local file as the body. */
function izb_r2_request(string $method, string $objectKey, ?string $file = null, string $contentType = 'application/octet-stream'): array {
    $c = izb_r2_config();
    if (!$c) return [0, 'R2 not configured'];
    if (!function_exists('curl_init')) return [0, 'PHP curl extension missing'];
    $amzDate = gmdate('Ymd\THis\Z');
    $path = izb_r2_enc_path('/' . $c['bucket'] . '/' . ltrim($objectKey, '/'));
    $headers = ['host' => $c['host'], 'x-amz-content-sha256' => 'UNSIGNED-PAYLOAD', 'x-amz-date' => $amzDate];
    if ($file !== null) $headers['content-type'] = $contentType;
    [$sig, $signed] = izb_r2_sign($method, $path, [], $headers, 'UNSIGNED-PAYLOAD', $amzDate, 'auto', 's3', $c['secret']);
    $out = ['Authorization: AWS4-HMAC-SHA256 Credential=' . $c['key'] . '/' . substr($amzDate, 0, 8) . '/auto/s3/aws4_request, SignedHeaders=' . $signed . ', Signature=' . $sig];
    foreach ($headers as $k => $v) if ($k !== 'host') $out[] = $k . ': ' . $v;
    $ch = curl_init((getenv('R2_TEST_ENDPOINT') ?: 'https://' . $c['host']) . $path);
    $fh = null;
    if ($file !== null) {
        $fh = fopen($file, 'rb');
        if (!$fh) { curl_close($ch); return [0, 'cannot read local file']; }
        curl_setopt_array($ch, [CURLOPT_UPLOAD => true, CURLOPT_INFILE => $fh, CURLOPT_INFILESIZE => filesize($file)]);
        $out[] = 'Expect:';
    } else {
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        if ($method === 'HEAD') curl_setopt_array($ch, [CURLOPT_NOBODY => true, CURLOPT_HEADER => true]);
    }
    if (getenv('R2_TEST_ENDPOINT')) $out[] = 'Host: ' . $c['host'];
    curl_setopt_array($ch, [CURLOPT_HTTPHEADER => $out, CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_TIMEOUT => 1800, CURLOPT_FOLLOWLOCATION => false]);
    $body = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($fh) fclose($fh);
    return [$status, $body === false ? $err : (string)$body];
}
function izb_r2_put_file(string $local, string $objectKey): bool {
    [$status, $body] = izb_r2_request('PUT', $objectKey, $local, 'video/mp4');
    if ($status !== 200) error_log('Izbiratel R2 upload failed (' . $status . ') for ' . $objectKey . ': ' . substr($body, 0, 300));
    return $status === 200;
}
function izb_r2_head_size(string $objectKey): ?int {
    [$status, $head] = izb_r2_request('HEAD', $objectKey);
    return $status === 200 && preg_match('/^content-length:\s*(\d+)/mi', $head, $m) ? (int)$m[1] : null;
}
function izb_r2_delete(string $objectKey): bool {
    [$status] = izb_r2_request('DELETE', $objectKey);
    return in_array($status, [200, 204, 404], true);
}

/** Remove a video's bucket copy (prune/archive). True when nothing is left in the bucket. */
function izb_r2_forget(array $v): bool {
    $key = (string)($v['r2_key'] ?? '');
    if ($key === '') return true;
    if (!izb_r2_enabled()) { error_log('Izbiratel R2: cannot delete ' . $key . ' — R2 settings missing'); return false; }
    return izb_r2_delete($key);
}

/** Bytes this site keeps in the bucket (news + analyses), from the database. */
function izb_r2_used_bytes(PDO $pdo): int {
    $total = (int)$pdo->query('SELECT COALESCE(SUM(r2_size),0) FROM subscriber_videos WHERE r2_key IS NOT NULL')->fetchColumn();
    try { $total += (int)$pdo->query('SELECT COALESCE(SUM(r2_size),0) FROM analyses WHERE r2_key IS NOT NULL')->fetchColumn(); }
    catch (Throwable $e) { /* analyses table/columns not there yet */ }
    return $total;
}
/** Would uploading $bytes more stay within R2_MAX_GB? */
function izb_r2_has_room(PDO $pdo, int $bytes): bool {
    $v = trim((string)izb_env('R2_MAX_GB', '9.5'));
    $capGb = is_numeric($v) && (float)$v > 0 ? (float)$v : 9.5;
    return izb_r2_used_bytes($pdo) + $bytes <= $capGb * 1000000000;
}

/** Private link for a video stored in the bucket, or null (stream locally). */
function izb_r2_video_url(array $v): ?string {
    if (empty($v['r2_key']) || empty($v['r2_size']) || !izb_r2_enabled()) return null;
    return izb_r2_presign((string)$v['r2_key']);
}

/**
 * Cron step: upload finished videos, verify, then remove server copies.
 * Only touches videos whose compression is finished (or compression is off), so the
 * bucket always receives the final, small file. Caller holds the compression lock.
 * @return string[] log lines
 */
function izb_r2_sync(PDO $pdo, int $limit = 2): array {
    $c = izb_r2_config();
    if (!$c) return [];
    // Compression finished, switched off, or impossible here (no FFmpeg): upload as-is.
    $compressOff = izb_video_config('VIDEO_COMPRESS', '1') === '0' || izb_video_ffmpeg_binary() === null;
    $rows = $pdo->query("SELECT * FROM subscriber_videos WHERE status='published' AND local_filename IS NOT NULL
        ORDER BY COALESCE(drive_created,drive_modified,created_at) DESC, id DESC")->fetchAll(PDO::FETCH_ASSOC);
    $log = []; $uploads = 0;
    foreach ($rows as $v) {
        $id = (int)$v['id'];
        $finished = $compressOff || in_array((string)($v['compress_state'] ?? ''), ['done', 'skipped', 'failed'], true);
        if (!$finished) continue;
        $local = izb_video_file_path($v);
        if ($local === null) continue; // already only in the bucket (or missing)
        $size = (int)filesize($local);
        $key = izb_r2_key($v);
        if ((string)($v['r2_key'] ?? '') !== $key || (int)($v['r2_size'] ?? 0) !== $size) {
            if ($uploads >= $limit) continue;
            if (!izb_r2_has_room($pdo, $size - (int)($v['r2_size'] ?? 0))) { $log[] = 'r2 #' . $id . ': R2_MAX_GB reached, stays on this server'; continue; }
            $uploads++;
            $t = microtime(true);
            if (!izb_r2_put_file($local, $key)) { $log[] = 'r2 #' . $id . ': upload FAILED, will retry'; continue; }
            $remote = izb_r2_head_size($key);
            if ($remote !== $size) { $log[] = 'r2 #' . $id . ': size check failed after upload, will retry'; continue; }
            $pdo->prepare('UPDATE subscriber_videos SET r2_key=?,r2_size=?,r2_uploaded_at=UTC_TIMESTAMP() WHERE id=?')->execute([$key, $size, $id]);
            $v['r2_key'] = $key; $v['r2_size'] = $size;
            $log[] = sprintf('r2 #%d: uploaded %.1f MiB in %ds', $id, $size / 1048576, (int)round(microtime(true) - $t));
        }
        // Delete the server copy once Cloudflare holds the same bytes, the file has settled,
        // and the cover has been made (or the video has been out for 2 hours).
        if ($c['keep_local']) continue;
        $settled = @filemtime($local) !== false && filemtime($local) < time() - 1800;
        $hasCover = !empty($v['thumbnail_filename']) && empty($v['thumbnail_refresh_requested']);
        $old = !empty($v['published_at']) && strtotime($v['published_at'] . ' UTC') < time() - 7200;
        if (!$settled || !($hasCover || $old)) continue;
        if (izb_r2_head_size($key) !== $size) continue;
        if (@unlink($local)) {
            $pdo->prepare('UPDATE subscriber_videos SET local_removed=1 WHERE id=?')->execute([$id]);
            $log[] = sprintf('r2 #%d: server copy removed (%.1f MiB freed), streams from Cloudflare', $id, $size / 1048576);
        }
    }
    return $log;
}
