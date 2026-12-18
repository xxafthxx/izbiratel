<?php
/** Authenticated HTTP Range streamer: the original MP4 is never exposed as a public URL. */
require_once __DIR__.'/app/bootstrap.php';
require_once __DIR__.'/app/premium_access.php';
require_once __DIR__.'/app/video_sync.php';
require_once __DIR__.'/backend/db_connection.php';
if (!in_array($_SERVER['REQUEST_METHOD']??'GET',['GET','HEAD'],true)) { http_response_code(405);header('Allow: GET, HEAD');exit; }
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Content-Disposition: inline');
header('Referrer-Policy: no-referrer');
header('Vary: Cookie');
$videoId=filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT) ?: 0;
$userId=izb_current_user_id();
if ($userId<=0 || $videoId<=0) { http_response_code(403);exit; }
if (!izb_user_has_premium($pdo,$userId)) { http_response_code(403);exit; }
izb_video_schema($pdo);
$stmt=$pdo->prepare("SELECT * FROM subscriber_videos WHERE id=? AND status='published' AND is_published=1 AND local_filename IS NOT NULL LIMIT 1");
$stmt->execute([$videoId]);$video=$stmt->fetch(PDO::FETCH_ASSOC);
if (!$video) { http_response_code(404);exit; }
// Stored on Cloudflare R2: hand the player a private, expiring link and let Cloudflare
// stream it (fast seeking, no PHP time limits). The subscription check above still applies.
$r2Url=null;
try { $r2Url=izb_r2_video_url($video); } catch (Throwable $e) { error_log('R2 link error: '.$e->getMessage()); }
if ($r2Url!==null) {
    if (session_status()===PHP_SESSION_ACTIVE) session_write_close();
    header('Location: '.$r2Url,true,302);
    exit;
}
try { $file=izb_video_file_path($video); }
catch (Throwable $e) { error_log('Video storage error: '.$e->getMessage());http_response_code(503);exit; }
if (!$file) { http_response_code(404);exit; }
$size=filesize($file);
if ($size===false || $size<1) { http_response_code(404);exit; }
$start=0;$end=$size-1;$partial=false;
$range=(string)($_SERVER['HTTP_RANGE']??'');
if ($range!=='') {
    // Single range only; reject multi-range rather than accidentally sending entire media.
    if (!preg_match('/^bytes=(\d*)-(\d*)$/',$range,$m) || ($m[1]==='' && $m[2]==='')) {
        header('Content-Range: bytes */'.$size); http_response_code(416);exit;
    }
    if ($m[1]==='') {
        $suffix=(int)$m[2];
        if ($suffix<1) { header('Content-Range: bytes */'.$size);http_response_code(416);exit; }
        $start=max(0,$size-$suffix);
    } else {
        $start=(int)$m[1];
        if ($m[2]!=='') $end=min($end,(int)$m[2]);
    }
    if ($start>=$size || $end<$start) { header('Content-Range: bytes */'.$size);http_response_code(416);exit; }
    $partial=true;
}
$length=$end-$start+1;
header('Content-Type: video/mp4');
header('Accept-Ranges: bytes');
header('Content-Length: '.$length);
if ($partial) { http_response_code(206);header('Content-Range: bytes '.$start.'-'.$end.'/'.$size); }
else http_response_code(200);
// Don't hold the session lock or a database connection while serving a large video.
if (session_status()===PHP_SESSION_ACTIVE) session_write_close();
$stmt=null;$pdo=null;
if (($_SERVER['REQUEST_METHOD']??'GET')==='HEAD') exit;
$fp=fopen($file,'rb');
if (!$fp) exit;
@set_time_limit(0);
while (ob_get_level()>0) @ob_end_clean();
if (fseek($fp,$start)!==0) { fclose($fp);exit; }
$remaining=$length;
while ($remaining>0 && !connection_aborted()) {
    $buffer=fread($fp,min(262144,$remaining));
    if ($buffer===false || $buffer==='') break;
    echo $buffer;
    $remaining-=strlen($buffer);
    flush();
}
fclose($fp);
