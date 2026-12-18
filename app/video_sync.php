<?php
/** Google Drive -> private local MP4 library. No Bunny, FTP, or public file URLs. PHP 8.1+. */
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/video_r2.php';

function izb_video_h($value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function izb_video_config(string $key, string $default = ''): string { return trim((string)izb_env($key, $default)); }
function izb_video_schema(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS subscriber_videos (
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
      drive_file_id VARCHAR(180) NOT NULL,
      source_name VARCHAR(500) NOT NULL,
      title VARCHAR(500) NOT NULL,
      title_is_custom TINYINT(1) NOT NULL DEFAULT 0,
      description TEXT NULL,
      drive_size BIGINT UNSIGNED NOT NULL DEFAULT 0,
      drive_modified DATETIME NULL,
      drive_created DATETIME NULL,
      drive_md5 CHAR(32) NULL,
      local_filename VARCHAR(100) NULL,
      thumbnail_filename VARCHAR(120) NULL,
      thumbnail_checked_at DATETIME NULL,
      thumbnail_origin VARCHAR(12) NULL,
      thumbnail_refresh_requested TINYINT(1) NOT NULL DEFAULT 0,
      status VARCHAR(24) NOT NULL DEFAULT 'pending',
      is_published TINYINT(1) NOT NULL DEFAULT 1,
      attempt_count INT UNSIGNED NOT NULL DEFAULT 0,
      next_attempt_at DATETIME NULL,
      last_error VARCHAR(700) NULL,
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      published_at DATETIME NULL,
      UNIQUE KEY uniq_video_drive (drive_file_id),
      KEY idx_video_public (status, is_published, published_at),
      KEY idx_video_retries (status, next_attempt_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    // Compatible with the earlier (uninstalled) Bunny draft if it was already tried.
    $columns = $pdo->query('SHOW COLUMNS FROM subscriber_videos')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('local_filename', $columns, true)) $pdo->exec('ALTER TABLE subscriber_videos ADD COLUMN local_filename VARCHAR(100) NULL');
    if (!in_array('drive_md5', $columns, true)) $pdo->exec('ALTER TABLE subscriber_videos ADD COLUMN drive_md5 CHAR(32) NULL');
    if (!in_array('drive_created', $columns, true)) $pdo->exec('ALTER TABLE subscriber_videos ADD COLUMN drive_created DATETIME NULL AFTER drive_modified');
    if (!in_array('title_is_custom', $columns, true)) $pdo->exec('ALTER TABLE subscriber_videos ADD COLUMN title_is_custom TINYINT(1) NOT NULL DEFAULT 0 AFTER title');
    if (!in_array('thumbnail_filename', $columns, true)) $pdo->exec('ALTER TABLE subscriber_videos ADD COLUMN thumbnail_filename VARCHAR(120) NULL AFTER local_filename');
    if (!in_array('thumbnail_checked_at', $columns, true)) $pdo->exec('ALTER TABLE subscriber_videos ADD COLUMN thumbnail_checked_at DATETIME NULL AFTER thumbnail_filename');
    if (!in_array('thumbnail_origin', $columns, true)) $pdo->exec('ALTER TABLE subscriber_videos ADD COLUMN thumbnail_origin VARCHAR(12) NULL AFTER thumbnail_checked_at');
    if (!in_array('thumbnail_refresh_requested', $columns, true)) $pdo->exec('ALTER TABLE subscriber_videos ADD COLUMN thumbnail_refresh_requested TINYINT(1) NOT NULL DEFAULT 0 AFTER thumbnail_origin');
    // Compression (app/video_compress.php). NULL state = not compressed yet.
    if (!in_array('compress_state', $columns, true)) $pdo->exec('ALTER TABLE subscriber_videos ADD COLUMN compress_state VARCHAR(12) NULL');
    if (!in_array('compress_attempts', $columns, true)) $pdo->exec('ALTER TABLE subscriber_videos ADD COLUMN compress_attempts INT UNSIGNED NOT NULL DEFAULT 0');
    if (!in_array('compress_error', $columns, true)) $pdo->exec('ALTER TABLE subscriber_videos ADD COLUMN compress_error VARCHAR(500) NULL');
    if (!in_array('original_size', $columns, true)) $pdo->exec('ALTER TABLE subscriber_videos ADD COLUMN original_size BIGINT UNSIGNED NULL');
    if (!in_array('compressed_size', $columns, true)) $pdo->exec('ALTER TABLE subscriber_videos ADD COLUMN compressed_size BIGINT UNSIGNED NULL');
    if (!in_array('compressed_at', $columns, true)) $pdo->exec('ALTER TABLE subscriber_videos ADD COLUMN compressed_at DATETIME NULL');
    // Cloudflare R2 (app/video_r2.php). local_removed=1: only the bucket has the MP4.
    if (!in_array('r2_key', $columns, true)) $pdo->exec('ALTER TABLE subscriber_videos ADD COLUMN r2_key VARCHAR(255) NULL');
    if (!in_array('r2_size', $columns, true)) $pdo->exec('ALTER TABLE subscriber_videos ADD COLUMN r2_size BIGINT UNSIGNED NULL');
    if (!in_array('r2_uploaded_at', $columns, true)) $pdo->exec('ALTER TABLE subscriber_videos ADD COLUMN r2_uploaded_at DATETIME NULL');
    if (!in_array('local_removed', $columns, true)) $pdo->exec('ALTER TABLE subscriber_videos ADD COLUMN local_removed TINYINT(1) NOT NULL DEFAULT 0');
}
function izb_video_b64url(string $raw): string { return rtrim(strtr(base64_encode($raw), '+/', '-_'), '='); }
function izb_video_json($raw, string $context): array {
    $data = json_decode((string)$raw, true);
    if (!is_array($data)) throw new RuntimeException('Invalid JSON from '.$context);
    return $data;
}
function izb_video_api(string $url, array $headers = [], ?string $method = null, ?string $body = null): array {
    if (!extension_loaded('curl')) throw new RuntimeException('PHP curl extension required');
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_CONNECTTIMEOUT=>15, CURLOPT_TIMEOUT=>60,
      CURLOPT_FOLLOWLOCATION=>false, CURLOPT_SSL_VERIFYPEER=>true, CURLOPT_SSL_VERIFYHOST=>2,
      CURLOPT_HTTPHEADER=>$headers, CURLOPT_USERAGENT=>'IzbiratelLocalVideoSync/1.0']);
    if ($method !== null) curl_setopt($ch,CURLOPT_CUSTOMREQUEST,$method);
    if ($body !== null) curl_setopt($ch,CURLOPT_POSTFIELDS,$body);
    $response = curl_exec($ch);
    $status = (int)curl_getinfo($ch,CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    if ($response === false || $status < 200 || $status >= 300) {
        // Intentionally excludes authorization headers, body, secret keys and full URLs.
        throw new RuntimeException('Remote API request failed: HTTP '.$status.($error ? ' (transport error)' : ''));
    }
    return [$status, (string)$response];
}
function izb_video_drive_token(): string {
    $path = izb_video_config('VIDEO_GOOGLE_SERVICE_JSON');
    if (!$path || !is_readable($path) || !is_file($path)) throw new RuntimeException('Google service-account JSON is missing/unreadable');
    $keyReal=realpath($path); $publicReal=realpath(dirname(__DIR__));
    if ($keyReal===false || $publicReal===false || $keyReal===$publicReal || str_starts_with($keyReal,$publicReal.DIRECTORY_SEPARATOR)) {
        throw new RuntimeException('Service-account key must be OUTSIDE the public website directory');
    }
    $json = izb_video_json(file_get_contents($path),'service account');
    if (($json['type'] ?? '') !== 'service_account' || empty($json['client_email']) || empty($json['private_key'])) {
        throw new RuntimeException('Google service-account JSON is invalid');
    }
    if (!extension_loaded('openssl')) throw new RuntimeException('OpenSSL extension required');
    $now = time();
    $header = izb_video_b64url(json_encode(['alg'=>'RS256','typ'=>'JWT']));
    $claims = izb_video_b64url(json_encode([
      'iss'=>$json['client_email'], 'scope'=>'https://www.googleapis.com/auth/drive.readonly',
      'aud'=>'https://oauth2.googleapis.com/token', 'iat'=>$now, 'exp'=>$now+3500]));
    $toSign = $header.'.'.$claims;
    if (!openssl_sign($toSign,$signature,$json['private_key'],OPENSSL_ALGO_SHA256)) throw new RuntimeException('Google token signature failed');
    [, $raw] = izb_video_api('https://oauth2.googleapis.com/token', ['Content-Type: application/x-www-form-urlencoded'],
      'POST', http_build_query(['grant_type'=>'urn:ietf:params:oauth:grant-type:jwt-bearer','assertion'=>$toSign.'.'.izb_video_b64url($signature)]));
    $data = izb_video_json($raw, 'Google OAuth');
    if (!is_string($data['access_token'] ?? null) || $data['access_token'] === '') throw new RuntimeException('Google did not issue a token');
    return $data['access_token'];
}
function izb_video_drive_list(string $token, string $folder): array {
    if (!preg_match('/^[A-Za-z0-9_-]{10,180}$/', $folder)) throw new RuntimeException('Drive folder ID missing or invalid');
    $results=[]; $next=null;
    do {
        $args=['q'=>"'".$folder."' in parents and trashed = false",
          'fields'=>'nextPageToken,files(id,name,mimeType,size,createdTime,modifiedTime,md5Checksum,thumbnailLink)',
          'pageSize'=>100, 'supportsAllDrives'=>'true', 'includeItemsFromAllDrives'=>'true'];
        if ($next) $args['pageToken']=$next;
        [, $raw] = izb_video_api('https://www.googleapis.com/drive/v3/files?'.http_build_query($args),
            ['Authorization: Bearer '.$token]);
        $obj = izb_video_json($raw,'Drive listing');
        foreach ($obj['files'] ?? [] as $f) if (is_array($f)) $results[] = $f;
        $next = $obj['nextPageToken'] ?? null;
    } while ($next && count($results) < 3000);
    // A partial Drive listing must NEVER be used as authority for deleting local files.
    if ($next) throw new RuntimeException('Drive folder has too many items; listing incomplete, cleanup cancelled');
    return $results;
}
/** Keep precisely the seven newest eligible, settled MP4 uploads in the news folder.
 * Selection is based on Drive creation/upload time, NOT download order or DB id.
 * Analyses use a different table and are completely outside this retention policy.
 */
function izb_video_latest_news_files(array $files): array {
    $now=time();
    $maxMB=max(1,min(10000,(int)izb_video_config('VIDEO_MAX_FILE_MB','2048')));
    $eligible=[];
    $seen=[];
    foreach ($files as $file) {
        if (!is_array($file)) continue;
        $id=(string)($file['id']??'');
        $name=(string)($file['name']??'');
        if (!preg_match('/^[A-Za-z0-9_-]{10,180}$/D',$id) || isset($seen[$id])) continue;
        if (!preg_match('/\.mp4$/iD',$name) || strtolower((string)($file['mimeType']??''))!=='video/mp4') continue;
        $size=(int)($file['size']??0);
        if ($size<=0 || $size>$maxMB*1048576) continue;
        $modified=strtotime((string)($file['modifiedTime']??''));
        if (!$modified || $modified>$now-300) continue; // Wait for Drive uploads to finish.
        $created=strtotime((string)($file['createdTime']??'')) ?: $modified;
        $eligible[]=['created'=>$created,'id'=>$id,'file'=>$file];
        $seen[$id]=true;
    }
    usort($eligible,static function(array $a,array $b): int {
        return ($b['created']<=>$a['created']) ?: strcmp($b['id'],$a['id']);
    });
    return array_map(static fn(array $item): array => $item['file'],array_slice($eligible,0,7));
}
/** Date displayed on Izbiratel is the Google Drive upload/creation date, in Bulgaria's timezone. */
function izb_video_bulgarian_day(string $utcDateTime): string {
    $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $utcDateTime, new DateTimeZone('UTC'));
    if (!$date) throw new RuntimeException('Invalid Drive upload date');
    return $date->setTimezone(new DateTimeZone('Europe/Sofia'))->format('d.m.Y');
}
/** Regenerate default titles for unedited videos, including already-imported ones.
 * Manually edited titles (title_is_custom=1) must never be overwritten by cron.
 * The order is stable across runs: Drive creation timestamp, then Drive file ID.
 * A single upload uses "Новини от DD.MM.YYYY г."; multiple uploads use #1, #2, ...
 */
function izb_video_refresh_titles(PDO $pdo): int {
    $rows=$pdo->query("SELECT id, drive_file_id, drive_created, drive_modified, title, title_is_custom FROM subscriber_videos")
        ->fetchAll(PDO::FETCH_ASSOC);
    $groups=[];
    foreach ($rows as $row) {
        $utc=(string)($row['drive_created'] ?: $row['drive_modified'] ?: '');
        if ($utc === '') continue;
        try { $date=izb_video_bulgarian_day($utc); }
        catch (Throwable $e) { continue; }
        $groups[$date][]=$row;
    }
    $update=$pdo->prepare('UPDATE subscriber_videos SET title=?,description=NULL WHERE id=? AND title_is_custom=0');
    $changed=0;
    foreach ($groups as $date=>$items) {
        usort($items, static function (array $a,array $b): int {
            $aTime=(string)($a['drive_created'] ?: $a['drive_modified']);
            $bTime=(string)($b['drive_created'] ?: $b['drive_modified']);
            return strcmp($aTime,$bTime) ?: strcmp((string)$a['drive_file_id'],(string)$b['drive_file_id']);
        });
        $numbered=count($items)>1;
        foreach ($items as $i=>$item) {
            // Keep the full day's numbering even when some videos are custom-titled.
            if ((int)($item['title_is_custom'] ?? 0)===1) continue;
            $title='Новини'.($numbered ? ' #'.($i+1) : '').' от '.$date.' г.';
            if ($title === (string)$item['title']) continue;
            $update->execute([$title,(int)$item['id']]);
            $changed++;
        }
    }
    // Legacy descriptions may exist in the database but are no longer used.
    $pdo->exec('UPDATE subscriber_videos SET description=NULL WHERE description IS NOT NULL');
    return $changed;
}
function izb_video_discover(PDO $pdo, array $files): int {
    $added=0;
    $insert=$pdo->prepare("INSERT IGNORE INTO subscriber_videos
      (drive_file_id,source_name,title,description,drive_size,drive_modified,drive_created,drive_md5,status,is_published,next_attempt_at)
      VALUES (?,?,?,NULL,?,?,?,?,'pending',?,UTC_TIMESTAMP())");
    $setCreated=$pdo->prepare('UPDATE subscriber_videos SET drive_created=? WHERE drive_file_id=? AND (drive_created IS NULL OR drive_created<>?)');
    $maxMB=max(1,min(10000,(int)izb_video_config('VIDEO_MAX_FILE_MB','2048')));
    foreach ($files as $f) {
        $id=(string)($f['id']??''); $name=(string)($f['name']??'');
        if (!preg_match('/^[A-Za-z0-9_-]{10,180}$/',$id) || !preg_match('/\.mp4$/i',$name)) continue;
        if (strtolower((string)($f['mimeType']??''))!=='video/mp4') continue;
        $size=(int)($f['size']??0);
        if ($size <= 0 || $size > $maxMB*1048576) continue;
        $modified=strtotime((string)($f['modifiedTime']??''));
        if (!$modified || $modified > time()-300) continue; // wait for upload to settle
        $created=strtotime((string)($f['createdTime']??''));
        // createdTime is normally populated by Drive; use modifiedTime only as fallback.
        $created=$created ?: $modified;
        $createdUtc=gmdate('Y-m-d H:i:s',$created);
        $modifiedUtc=gmdate('Y-m-d H:i:s',$modified);
        $date=izb_video_bulgarian_day($createdUtc);
        $name=mb_substr($name,0,500);
        $md5 = (string)($f['md5Checksum']??'');
        $md5 = preg_match('/^[0-9a-f]{32}$/i',$md5) ? strtolower($md5) : null;
        $auto=izb_video_config('VIDEO_AUTO_PUBLISH','1')==='1' ? 1 : 0;
        $insert->execute([$id,$name,'Новини от '.$date.' г.',$size,$modifiedUtc,$createdUtc,$md5,$auto]);
        $added += $insert->rowCount();
        // Backfill old rows without touching download state, local files or publication flags.
        $setCreated->execute([$createdUtc,$id,$createdUtc]);
    }
    izb_video_refresh_titles($pdo);
    return $added;
}
function izb_video_storage_dir(): string {
    $configured=izb_video_config('VIDEO_STORAGE_DIR');
    if ($configured==='' || !is_dir($configured) || !is_writable($configured)) throw new RuntimeException('VIDEO_STORAGE_DIR must exist and be writable');
    $real=realpath($configured); $site=realpath(dirname(__DIR__));
    if ($real===false || $site===false || !str_starts_with($real,DIRECTORY_SEPARATOR)) throw new RuntimeException('VIDEO_STORAGE_DIR path is not absolute');
    if ($real===$site || str_starts_with($real.DIRECTORY_SEPARATOR,$site.DIRECTORY_SEPARATOR)) {
        throw new RuntimeException('VIDEO_STORAGE_DIR must be OUTSIDE the public website directory');
    }
    return $real;
}
/** Enforces a hard library budget independently of shared filesystem free space.
 * disk_free_space() on cPanel may report the whole disk, NOT the hosting-account quota. */
function izb_video_local_usage_bytes(string $dir): int {
    $total=0;
    foreach (scandir($dir) ?: [] as $item) {
        if (!preg_match('/^video-[0-9]+-[a-f0-9]{16}\.mp4(?:\.part|\.compress)?$/',$item)) continue;
        $path=$dir.DIRECTORY_SEPARATOR.$item;
        if (is_link($path) || !is_file($path)) continue;
        $size=filesize($path);
        if ($size!==false) $total+=(int)$size;
    }
    return $total;
}
function izb_video_local_basename(array $record): string {
    $id=(int)$record['id'];
    return 'video-'.$id.'-'.substr(hash('sha256',(string)$record['drive_file_id']),0,16).'.mp4';
}
/** Remove expired news records AND their real MP4s, partial downloads and thumbnails.
 * Require a nonempty, fully fetched Drive candidate list before ANY deletion.
 * The cron runs under an exclusive lock, so it cannot prune its own active transfer.
 * Fail closed on unexpected paths or filesystem errors; retry safely at next cron.
 * Does NOT call the Google Drive delete API and never touches analyses.
 * @return array{0:int,1:int} Number of rows deleted and bytes freed.
 */
function izb_video_prune_old_news(PDO $pdo,array $latestFiles): array {
    if (!$latestFiles || count($latestFiles)>7) {
        throw new RuntimeException('Invalid or empty news selection; automatic deletion cancelled');
    }
    $keep=[];
    foreach ($latestFiles as $file) {
        $id=(string)($file['id']??'');
        if (!preg_match('/^[A-Za-z0-9_-]{10,180}$/D',$id) || isset($keep[$id])) {
            throw new RuntimeException('Invalid news selection; automatic deletion cancelled');
        }
        $keep[$id]=true;
    }
    $dir=izb_video_storage_dir(); // Validated private path, outside the public site.
    $rows=$pdo->query('SELECT id,drive_file_id,local_filename,thumbnail_filename,r2_key FROM subscriber_videos')->fetchAll(PDO::FETCH_ASSOC);
    $deleted=0;$freed=0;$failures=[];
    $remove=$pdo->prepare('DELETE FROM subscriber_videos WHERE id=? AND drive_file_id=?');
    foreach ($rows as $row) {
        if (isset($keep[(string)$row['drive_file_id']])) continue;
        $id=(int)$row['id'];
        $mp4=izb_video_local_basename($row);
        $thumb=izb_video_thumbnail_basename($row);
        // Only files with their exact ID/hash-derived name can be removed.
        if ((!empty($row['local_filename']) && $row['local_filename']!==$mp4) ||
            (!empty($row['thumbnail_filename']) && $row['thumbnail_filename']!==$thumb)) {
            $failures[]='#'.$id.' has unexpected file names';
            continue;
        }
        try {
            $bytes=0;
            foreach ([$mp4,$mp4.'.part',$mp4.'.compress',$thumb,'preview-'.$id.'.jpg'] as $name) {
                $path=$dir.DIRECTORY_SEPARATOR.$name;
                if (is_link($path)) throw new RuntimeException('Unexpected symbolic link');
                if (!file_exists($path)) continue;
                if (!is_file($path)) throw new RuntimeException('Unexpected non-file entry');
                $size=filesize($path);
                if (!@unlink($path)) throw new RuntimeException('Cannot remove private file');
                $bytes+=($size===false?0:(int)$size);
            }
            // Bucket copy first: if Cloudflare can't be reached, keep the row and retry next run.
            if (!izb_r2_forget($row)) throw new RuntimeException('Cannot delete the Cloudflare R2 copy');
            $remove->execute([$id,(string)$row['drive_file_id']]);
            $deleted++;$freed+=$bytes;
            error_log('Izbiratel news retention: pruned video #'.$id.'; freed '.round($bytes/1048576,1).' MiB');
        } catch (Throwable $e) {
            $failures[]='#'.$id.' '.$e->getMessage();
            error_log('Izbiratel news retention: failed to prune video #'.$id.': '.$e->getMessage());
        }
    }
    if ($failures) throw new RuntimeException('News retention cleanup incomplete: '.implode('; ',array_slice($failures,0,8)));
    return [$deleted,$freed];
}
function izb_video_file_path(array $record): ?string {
    $name=(string)($record['local_filename']??'');
    if (!preg_match('/^video-[0-9]+-[a-f0-9]{16}\.mp4$/',$name)) return null;
    $dir=izb_video_storage_dir();
    $file=$dir.DIRECTORY_SEPARATOR.$name;
    $real=realpath($file);
    if (!$real || dirname($real)!==$dir || !is_file($real) || !is_readable($real)) return null;
    return $real;
}
/** Reads ONE partial chunk; rejects servers ignoring Range to avoid writing an entire video by accident. */
function izb_video_download_chunk(string $token,string $fileId,string $destination,int $offset,int $length,int $total): int {
    if ($length < 1 || $offset < 0 || $offset+$length>$total) throw new RuntimeException('Invalid download range');
    $fp=fopen($destination,'c+b');
    if (!$fp || !flock($fp,LOCK_EX)) throw new RuntimeException('Cannot lock partial MP4 file');
    $actual=fstat($fp)['size']??-1;
    if ($actual!==$offset || fseek($fp,$offset)!==0) { flock($fp,LOCK_UN);fclose($fp);throw new RuntimeException('Partial MP4 length changed unexpectedly'); }
    $received=0; $headerRange=''; $status=0;
    $ch=curl_init('https://www.googleapis.com/drive/v3/files/'.rawurlencode($fileId).'?alt=media');
    curl_setopt_array($ch,[
      CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$token,'Range: bytes='.$offset.'-'.($offset+$length-1)],
      CURLOPT_FOLLOWLOCATION=>false, CURLOPT_SSL_VERIFYPEER=>true, CURLOPT_SSL_VERIFYHOST=>2,
      CURLOPT_CONNECTTIMEOUT=>15, CURLOPT_TIMEOUT=>90, CURLOPT_LOW_SPEED_LIMIT=>1024, CURLOPT_LOW_SPEED_TIME=>20,
      CURLOPT_HEADERFUNCTION=>static function($curl,$line) use (&$headerRange,&$status) {
          if (preg_match('#^HTTP/\S+\s+(\d+)#i',$line,$m)) { $status=(int)$m[1]; $headerRange=''; }
          if (stripos($line,'Content-Range:')===0) $headerRange=trim(substr($line,14));
          return strlen($line);
      },
      CURLOPT_WRITEFUNCTION=>static function($curl,$data) use ($fp,&$received,&$status,&$headerRange,$offset,$length,$total) {
          $expected='bytes '.$offset.'-'.($offset+$length-1).'/'.$total;
          if ($status!==206 || $headerRange!==$expected || strlen($data)>$length-$received) return 0;
          $written=fwrite($fp,$data);
          if ($written===false || $written!==strlen($data)) return 0;
          $received+=$written;
          return $written;
      }
    ]);
    $success=curl_exec($ch);$code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
    $complete=$success!==false && $code===206 && $received===$length;
    if (!$complete) ftruncate($fp,$offset);
    fflush($fp);flock($fp,LOCK_UN);fclose($fp);
    clearstatcache(true,$destination);
    if (!$complete || filesize($destination)!==$offset+$length) {
        throw new RuntimeException('Google Drive ranged download incomplete or rejected (HTTP '.$code.')');
    }
    return $received;
}
function izb_video_validate_mp4(string $file,?string $driveMd5): void {
    $fp=fopen($file,'rb');
    if (!$fp) throw new RuntimeException('Cannot inspect downloaded MP4');
    $header=fread($fp,12);fclose($fp);
    if (strlen($header)<12 || substr($header,4,4)!=='ftyp') throw new RuntimeException('Downloaded file is not an MP4 ISO-BMFF file');
    if ($driveMd5 && !hash_equals(strtolower($driveMd5),md5_file($file))) throw new RuntimeException('Downloaded MP4 checksum differs from Google Drive');
}
function izb_video_next_pending(PDO $pdo): ?array {
    $stmt=$pdo->query("SELECT * FROM subscriber_videos WHERE
      status IN ('pending','downloading') OR
      (status='error' AND next_attempt_at <= UTC_TIMESTAMP()) OR
      (status='paused' AND last_error LIKE 'Insufficient space:%')
      ORDER BY CASE WHEN status='downloading' THEN 0 WHEN status='paused' THEN 2 ELSE 1 END ASC,
               COALESCE(drive_created,drive_modified,created_at) DESC, id DESC LIMIT 1");
    // Once old files are pruned or the hosting cap is raised, paused downloads can recover.
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}
function izb_video_mark_error(PDO $pdo,int $id,Throwable $e): void {
    $message=mb_substr($e->getMessage(),0,680);
    if (str_starts_with($message,'Insufficient space:')) {
        $pdo->prepare("UPDATE subscriber_videos SET status='paused',last_error=?,next_attempt_at=NULL WHERE id=?")->execute([$message,$id]);
        error_log('Izbiratel video sync paused #'.$id.': '.$message);
        return;
    }
    $pdo->prepare("UPDATE subscriber_videos SET status=IF(attempt_count+1>=8,'failed','error'),
      attempt_count=attempt_count+1,
      next_attempt_at=IF(attempt_count+1>=8,NULL,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 60 MINUTE)),
      last_error=? WHERE id=?")->execute([$message,$id]);
    error_log('Izbiratel video sync #'.$id.': '.$message);
}
function izb_video_download_one(PDO $pdo,string $token): ?string {
    $v=izb_video_next_pending($pdo);
    if (!$v) return null;
    $id=(int)$v['id'];
    try {
        $dir=izb_video_storage_dir();
        $base=izb_video_local_basename($v);
        $partial=$dir.DIRECTORY_SEPARATOR.$base.'.part';
        $final=$dir.DIRECTORY_SEPARATOR.$base;
        $expected=(int)$v['drive_size'];
        if ($expected<=0) throw new RuntimeException('Invalid source size');
        if (is_file($final)) {
            // Previous run may have completed a rename immediately before a DB interruption.
            $compressedOk=($v['compress_state']??'')==='done' && (int)($v['compressed_size']??0)===filesize($final);
            if (!$compressedOk && filesize($final)!==$expected) throw new RuntimeException('Existing final file has incorrect size');
            izb_video_validate_mp4($final,$compressedOk ? null : ($v['drive_md5'] ?: null));
            $pdo->prepare("UPDATE subscriber_videos SET status='published',local_filename=?,published_at=COALESCE(published_at,UTC_TIMESTAMP()),last_error=NULL,attempt_count=0,next_attempt_at=NULL WHERE id=?")
                ->execute([$base,$id]);
            return 'Recovered completed video #'.$id;
        }
        $existing=is_file($partial) ? filesize($partial) : 0;
        if ($existing===false || $existing>$expected) throw new RuntimeException('Partial MP4 exceeds source file size');
        $free=disk_free_space($dir);
        if ($free===false) throw new RuntimeException('Cannot measure hosting free space');
        $reserve=max(0,(float)izb_video_config('VIDEO_MIN_FREE_GB','3'))*1000000000;
        $remaining=$expected-$existing;
        $maxLibraryGB=max(0.1,(float)izb_video_config('VIDEO_LOCAL_MAX_GB','6'));
        $maxLibraryBytes=$maxLibraryGB*1000000000;
        if (izb_video_local_usage_bytes($dir)+$remaining>$maxLibraryBytes) {
            throw new RuntimeException('Insufficient space: private video library would exceed configured VIDEO_LOCAL_MAX_GB');
        }
        if ($free-$remaining<$reserve) throw new RuntimeException('Insufficient space: download would exceed the configured free-space reserve');
        if ($existing===0 && !file_exists($partial) && @file_put_contents($partial,'')===false) throw new RuntimeException('Cannot create a partial video file');
        $pdo->prepare("UPDATE subscriber_videos SET status='downloading',last_error=NULL,next_attempt_at=NULL WHERE id=?")->execute([$id]);
        $chunkMB=max(1,min(32,(int)izb_video_config('VIDEO_SYNC_CHUNK_MB','8')));
        $maxMB=max($chunkMB,min(512,(int)izb_video_config('VIDEO_SYNC_MAX_MB_PER_RUN','128')));
        $budget=$maxMB*1048576;
        $start=microtime(true);
        $bytes=0;
        while ($existing<$expected && $bytes<$budget && microtime(true)-$start<90) {
            $length=min($chunkMB*1048576,$expected-$existing,$budget-$bytes);
            $received=izb_video_download_chunk($token,(string)$v['drive_file_id'],$partial,$existing,$length,$expected);
            $existing+=$received;$bytes+=$received;
        }
        if ($existing<$expected) return 'Downloading #'.$id.': '.round(100*$existing/$expected,1).'%';
        if (filesize($partial)!==$expected) throw new RuntimeException('Downloaded file size mismatch');
        izb_video_validate_mp4($partial,$v['drive_md5'] ?: null);
        @chmod($partial,0600);
        if (!rename($partial,$final)) throw new RuntimeException('Cannot finalize downloaded MP4');
        @chmod($final,0600);
        $pdo->prepare("UPDATE subscriber_videos SET status='published',local_filename=?,
             published_at=COALESCE(published_at,UTC_TIMESTAMP()),next_attempt_at=NULL,
             attempt_count=0,last_error=NULL,
             compress_state='pending',compress_attempts=0,compress_error=NULL,
             original_size=?,compressed_size=NULL,compressed_at=NULL,
             r2_key=NULL,r2_size=NULL,r2_uploaded_at=NULL,local_removed=0 WHERE id=?")->execute([$base,$expected,$id]);
        return 'Published #'.$id;
    } catch (Throwable $e) { izb_video_mark_error($pdo,$id,$e);return 'ERROR #'.$id.': '.$e->getMessage(); }
}


/** Thumbnail names, like MP4 names, must be deterministic and private. */
function izb_video_thumbnail_basename(array $record): string {
    return 'thumb-'.(int)$record['id'].'-'.substr(hash('sha256',(string)$record['drive_file_id']),0,16).'.jpg';
}
function izb_video_thumbnail_file_path(array $record): ?string {
    $name=(string)($record['thumbnail_filename']??'');
    if (!preg_match('/^thumb-[0-9]+-[a-f0-9]{16}\.jpg$/D',$name)) return null;
    $dir=izb_video_storage_dir();
    $full=realpath($dir.DIRECTORY_SEPARATOR.$name);
    if ($full===false || dirname($full)!==$dir || !is_file($full) || !is_readable($full)) return null;
    return $full;
}
/** Preserve original image orientation; NEVER crop portraits into 16:9.
 * No upscaling: small Drive previews should not become huge blurry JPEGs.
 * $minPreview=true rejects low-resolution previews from Google Drive.
 */
function izb_video_write_thumbnail_jpeg(string $data,string $target,bool $minPreview=false): bool {
    if (!function_exists('imagecreatefromstring') || strlen($data)<200 || strlen($data)>7000000) return false;
    $info=@getimagesizefromstring($data);
    if (!$info || !in_array($info['mime']??'', ['image/jpeg','image/png','image/webp'],true)) return false;
    [$sw,$sh]=$info;
    if ($sw<80 || $sh<80 || $sw*$sh>16000000) return false;
    // For Google's temporary previews, require enough detail for a proper card.
    if ($minPreview && (($sw >= $sh && $sw<960) || ($sh>$sw && ($sh<960 || $sw<480)))) return false;
    $source=@imagecreatefromstring($data);
    if (!$source) return false;
    $scale=min(1.0,($sw>=$sh?1280:720)/$sw,($sw>=$sh?720:1280)/$sh);
    $dw=max(1,(int)round($sw*$scale));
    $dh=max(1,(int)round($sh*$scale));
    $dest=imagecreatetruecolor($dw,$dh);
    $ok=imagecopyresampled($dest,$source,0,0,0,0,$dw,$dh,$sw,$sh);
    $ok=$ok && imagejpeg($dest,$target,89);
    imagedestroy($source); imagedestroy($dest);
    return $ok && is_file($target) && filesize($target)>3000;
}
/** Fetch the PRIVATE temporary Google thumbnail server-to-server, never in the visitor's browser. */
function izb_video_google_thumbnail(string $url,string $token,string $target): bool {
    $parts=parse_url($url);
    $host=strtolower((string)($parts['host']??''));
    $allowed=false;
    foreach (['googleusercontent.com','google.com','ggpht.com'] as $root) {
        if ($host===$root || str_ends_with($host,'.'.$root)) $allowed=true;
    }
    if (!$allowed || ($parts['scheme']??'')!=='https' || isset($parts['user']) || isset($parts['pass']) || (isset($parts['port']) && (int)$parts['port']!==443)) return false;
    if (!function_exists('curl_init')) return false;
    $body=''; $ch=curl_init($url);
    curl_setopt_array($ch,[
        CURLOPT_FOLLOWLOCATION=>false, CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>20,
        CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
        CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$token],
        CURLOPT_WRITEFUNCTION=>static function($ch,$chunk) use (&$body): int {
            if (strlen($body)+strlen($chunk)>5000000) return 0;
            $body.=$chunk;
            return strlen($chunk);
        }
    ]);
    $ok=curl_exec($ch);
    $status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);
    curl_close($ch);
    return $ok!==false && $status===200 && izb_video_write_thumbnail_jpeg($body,$target,true);
}
/** Resolve FFmpeg from an optional private config path or usual host locations.
 * Works in both CLI cron and the admin's synchronous web request.
 */
function izb_video_ffmpeg_binary(): ?string {
    static $cache=false;
    if ($cache!==false) return $cache;
    $configured=izb_video_config('VIDEO_FFMPEG_BIN');
    $home=(string)(getenv('HOME') ?: '');
    $candidates=$configured!==''?[$configured]:array_filter(['/usr/bin/ffmpeg','/usr/local/bin/ffmpeg','/opt/ffmpeg/bin/ffmpeg',$home!==''?$home.'/bin/ffmpeg':'']);
    foreach ($candidates as $option) {
        if (!str_starts_with($option,'/')) continue;
        $path=@realpath($option);
        if ($path!==false && @is_file($path) && @is_executable($path)) return $cache=$path;
    }
    // Shared hosting (open_basedir) can hide /usr/bin from PHP file checks while still allowing
    // the program to run: try running it directly before giving up.
    foreach (array_merge($candidates,['ffmpeg']) as $option) {
        if (izb_video_tool_runs($option)) return $cache=$option;
    }
    return $cache=null;
}
/** Does "<tool> -version" run successfully? (no shell; PATH lookup for bare names) */
function izb_video_tool_runs(string $tool): bool {
    if (!function_exists('proc_open') || ($tool!=='ffmpeg' && $tool!=='ffprobe' && !str_starts_with($tool,'/'))) return false;
    [$ok,$out,$err]=izb_video_process([$tool,'-hide_banner','-version'],8);
    return $ok && stripos($out.$err,'version')!==false;
}
/** Run a local FFmpeg/FFprobe command with a hard timeout and bounded output.
 * Use argument arrays: no shell interpolation or user-controlled command strings.
 * @return array{0:bool,1:string,2:string}
 */
function izb_video_process(array $command,int $timeout=12): array {
    if (!function_exists('proc_open')) return [false,'','proc_open unavailable'];
    $proc=@proc_open($command,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if (!is_resource($proc)) return [false,'','Unable to run media tool'];
    fclose($pipes[0]);
    stream_set_blocking($pipes[1],false);
    stream_set_blocking($pipes[2],false);
    $out='';$err='';$timedOut=false;$exit=null;
    $started=microtime(true);
    do {
        $out.=substr((string)stream_get_contents($pipes[1]),0,max(0,65536-strlen($out)));
        $err.=substr((string)stream_get_contents($pipes[2]),0,max(0,65536-strlen($err)));
        $status=proc_get_status($proc);
        if (!$status['running']) { $exit=$status['exitcode']; break; }
        if (microtime(true)-$started>$timeout) {
            $timedOut=true;
            @proc_terminate($proc);
            usleep(200000);
            $status=proc_get_status($proc);
            if ($status['running']) @proc_terminate($proc,9);
            break;
        }
        usleep(100000);
    } while (true);
    $out.=substr((string)stream_get_contents($pipes[1]),0,max(0,65536-strlen($out)));
    $err.=substr((string)stream_get_contents($pipes[2]),0,max(0,65536-strlen($err)));
    fclose($pipes[1]);fclose($pipes[2]);
    $closed=proc_close($proc);
    if ($exit===null || $exit===-1) $exit=$closed;
    return [!$timedOut && $exit===0,$out,$err];
}
/** Duration is optional: FFmpeg still tries safe fixed times if ffprobe is absent. */
function izb_video_media_duration(string $file): ?float {
    $configured=izb_video_config('VIDEO_FFPROBE_BIN');
    $ffmpeg=izb_video_ffmpeg_binary();
    $candidates=$configured!==''?[$configured]:[
        $ffmpeg!==null?dirname($ffmpeg).'/ffprobe':'',
        '/usr/bin/ffprobe','/usr/local/bin/ffprobe','/opt/ffmpeg/bin/ffprobe'
    ];
    foreach ($candidates as $candidate) {
        if ($candidate==='' || !str_starts_with($candidate,'/')) continue;
        $real=realpath($candidate);
        if ($real===false || !is_file($real) || !is_executable($real)) continue;
        [$ok,$output]=izb_video_process([$real,'-v','error','-show_entries','format=duration',
            '-of','default=noprint_wrappers=1:nokey=1',$file],6);
        $seconds=(float)trim($output);
        if ($ok && is_finite($seconds) && $seconds>0.05) return $seconds;
        break;
    }
    return null;
}
/** Early and later moments are sampled, avoiding fades and black introductions.
 * For long recordings, only inspect the first 90 seconds (no full-video scan).
 */
function izb_video_thumbnail_times(?float $duration): array {
    $seconds=[3,7,14,26,48,90];
    if ($duration!==null) {
        $fractions=[.12,.22,.35,.50,.68,.82];
        foreach ($seconds as $i=>$s) $seconds[$i]=min($s,max(.05,$duration*$fractions[$i]));
    } else {
        $seconds[] = .5; // fallback for clips without usable duration metadata
    }
    $unique=[];
    foreach ($seconds as $s) {
        if ($duration!==null) $s=min($s,max(.05,$duration-.12));
        $s=round($s,2);
        $unique[(string)$s]=$s;
    }
    return array_values($unique);
}
/** Estimate how visible a frame is; black fades get close to zero.
 * Samples a grid instead of decoding/resizing the full image in PHP.
 */
function izb_video_thumbnail_quality(string $path): float {
    $size=(int)(@filesize($path) ?: 0);
    if (!function_exists('imagecreatefromjpeg')) {
        // Compression size is a weaker but useful detail proxy without PHP GD.
        return (float)$size / 1000.0;
    }
    $image=@imagecreatefromjpeg($path);
    if (!$image) return -1.0;
    try {
        $w=imagesx($image);$h=imagesy($image);
        if ($w<4 || $h<4) return -1.0;
        $count=0;$sum=0.0;$squares=0.0;$visible=0;$bright=0;
        // Avoid black letterboxing around the image, without cropping portraits.
        for ($y=0;$y<12;$y++) {
            $py=(int)floor(($y+.5)/12*$h);
            for ($x=0;$x<20;$x++) {
                $px=(int)floor(($x+.5)/20*$w);
                $color=imagecolorat($image,min($w-1,$px),min($h-1,$py));
                $r=($color>>16)&255;$g=($color>>8)&255;$b=$color&255;
                $luma=.2126*$r+.7152*$g+.0722*$b;
                $sum+=$luma;$squares+=$luma*$luma;$count++;
                if ($luma>35) $visible++;
                if ($luma>246) $bright++;
            }
        }
        $avg=$sum/$count;
        $stdev=sqrt(max(0,$squares/$count-$avg*$avg));
        // Contrast, real visible coverage and exposure matter; black video fades lose.
        return $visible/$count*75 + min(45,$stdev)*.7 + min(200,$avg)*.12 - $bright/$count*7;
    } finally { imagedestroy($image); }
}
/** Check several representative frames, then atomically use the most legible one.
 * Preserves portrait orientation and never re-encodes the video itself.
 */
function izb_video_ffmpeg_thumbnail(string $file,string $target): bool {
    $binary=izb_video_ffmpeg_binary();
    if ($binary===null || !function_exists('proc_open')) return false;
    $duration=izb_video_media_duration($file);
    $bestPath=null;$bestScore=-INF;
    $candidates=[];
    try {
        foreach (izb_video_thumbnail_times($duration) as $i=>$time) {
            $candidate=$target.'.sample-'.$i.'.jpg';
            $candidates[]=$candidate;
            // The FFmpeg scale uses no upscaling, maintains portrait/landscape,
            // and makes dimensions even for broad encoder compatibility.
            $command=[$binary,'-hide_banner','-loglevel','error','-nostdin',
                '-ss',number_format($time,2,'.',''),'-i',$file,
                '-frames:v','1',
                '-vf','scale=w=min(1280\\,iw):h=min(1280\\,ih):force_original_aspect_ratio=decrease:force_divisible_by=2:flags=lanczos',
                '-q:v','3','-update','1','-y',$candidate];
            [$ok]=izb_video_process($command,15);
            if (!$ok || !is_file($candidate)) continue;
            $size=(int)(@filesize($candidate) ?: 0);
            if ($size<3000 || $size>5000000) continue;
            $fp=@fopen($candidate,'rb');
            $magic=$fp?fread($fp,3):'';
            if ($fp) fclose($fp);
            if ($magic!=="\xFF\xD8\xFF") continue;
            $quality=izb_video_thumbnail_quality($candidate);
            if ($quality>$bestScore) { $bestScore=$quality;$bestPath=$candidate; }
        }
        if ($bestPath===null || $bestScore<0) return false;
        // Reject almost entirely black images when GD was available to assess them.
        if (function_exists('imagecreatefromjpeg') && $bestScore<8) return false;
        return @rename($bestPath,$target);
    } finally {
        foreach ($candidates as $candidate) if (is_file($candidate)) @unlink($candidate);
    }
}
/** An obsolete low-resolution teaser must never mask the newly selected frame. */
function izb_video_purge_preview_cache(array $v,string $dir): void {
    $id=(int)($v['id']??0);
    if ($id<1) return;
    $cache=$dir.DIRECTORY_SEPARATOR.'preview-'.$id.'.jpg';
    if (!is_link($cache) && is_file($cache)) @unlink($cache);
}
/** Atomic thumbnail save; also used for admin-selected cover images. */
function izb_video_save_thumbnail(PDO $pdo,array $v,string $bytes,string $origin='manual'): bool {
    $dir=izb_video_storage_dir();
    $name=izb_video_thumbnail_basename($v);
    $temp=$dir.DIRECTORY_SEPARATOR.'.thumb-'.bin2hex(random_bytes(8)).'.jpg';
    try {
        if (!izb_video_write_thumbnail_jpeg($bytes,$temp)) return false;
        @chmod($temp,0600);
        if (!rename($temp,$dir.DIRECTORY_SEPARATOR.$name)) return false;
        $pdo->prepare('UPDATE subscriber_videos SET thumbnail_filename=?,thumbnail_checked_at=UTC_TIMESTAMP(),thumbnail_origin=?,thumbnail_refresh_requested=0 WHERE id=?')->execute([$name,$origin,(int)$v['id']]);
        izb_video_purge_preview_cache($v,$dir);
        return true;
    } finally { if (is_file($temp)) @unlink($temp); }
}
/** Rebuild one private thumbnail from the original local MP4, preserving portrait ratio.
 * Called by admin for legacy covers and by cron for new videos.
 */
function izb_video_regenerate_hd_thumbnail(PDO $pdo,array $v): bool {
    // Server copy, or (after it moved to Cloudflare) a short private R2 link FFmpeg reads directly.
    $path=izb_video_file_path($v) ?? izb_r2_video_url($v);
    if ($path===null) return false;
    $dir=izb_video_storage_dir();
    $temp=$dir.DIRECTORY_SEPARATOR.'.thumb-'.bin2hex(random_bytes(8)).'.jpg';
    try {
        if (!izb_video_ffmpeg_thumbnail($path,$temp)) return false;
        $name=izb_video_thumbnail_basename($v);
        @chmod($temp,0600);
        if (!rename($temp,$dir.DIRECTORY_SEPARATOR.$name)) return false;
        $pdo->prepare('UPDATE subscriber_videos SET thumbnail_filename=?,thumbnail_checked_at=UTC_TIMESTAMP(),thumbnail_origin=\'auto\',thumbnail_refresh_requested=0 WHERE id=?')->execute([$name,(int)$v['id']]);
        izb_video_purge_preview_cache($v,$dir);
        return true;
    } finally { if (is_file($temp)) @unlink($temp); }
}
/** Existing legacy covers are preserved until an admin explicitly regenerates them.
 * New covers prioritize a full-resolution frame from the original MP4.
 * We reject tiny Google previews rather than blowing them up to card size.
 */
function izb_video_sync_thumbnails(PDO $pdo,string $token,array $files,int $limit=2): array {
    $apiFiles=[];
    foreach ($files as $file) if (is_array($file) && !empty($file['id'])) $apiFiles[(string)$file['id']]=$file;
    $rows=$pdo->query("SELECT * FROM subscriber_videos WHERE status='published' AND local_filename IS NOT NULL ORDER BY id DESC LIMIT 200")->fetchAll(PDO::FETCH_ASSOC);
    $done=0;$fail=0;
    foreach ($rows as $v) {
        if ($done+$fail>=$limit) break;
        $force=!empty($v['thumbnail_refresh_requested']);
        // Forced bulk retries can wait an hour after failure so two broken videos
        // cannot starve the rest of the seven-video queue.
        $retrySeconds=$force?3600:86400;
        if (!empty($v['thumbnail_checked_at']) && strtotime((string)$v['thumbnail_checked_at'].' UTC')>time()-$retrySeconds) continue;
        try { if (!$force && izb_video_thumbnail_file_path($v)!==null) continue; }
        catch (Throwable $e) { $fail++;continue; }
        $success=false;
        $dir=izb_video_storage_dir();
        $temporary=$dir.DIRECTORY_SEPARATOR.'.thumb-'.bin2hex(random_bytes(8)).'.jpg';
        try {
            // Prefer the original on-server MP4, NOT Google's typically blurry thumbnail.
            $success=izb_video_regenerate_hd_thumbnail($pdo,$v);
            if (!$success && !$force) {
                $source=(string)($apiFiles[(string)$v['drive_file_id']]['thumbnailLink']??'');
                if ($source!=='') $success=izb_video_google_thumbnail($source,$token,$temporary);
                if ($success) {
                    $bytes=file_get_contents($temporary);
                    $success=$bytes!==false && izb_video_save_thumbnail($pdo,$v,$bytes,'auto');
                }
            }
            if ($success) $done++;
            else $fail++;
        } catch (Throwable $e) { $fail++;error_log('Video thumbnail #'.(int)$v['id'].': '.$e->getMessage()); }
        finally {
            if (is_file($temporary)) @unlink($temporary);
            if (!$success) $pdo->prepare('UPDATE subscriber_videos SET thumbnail_checked_at=UTC_TIMESTAMP() WHERE id=?')->execute([(int)$v['id']]);
        }
    }
    return [$done,$fail];
}
