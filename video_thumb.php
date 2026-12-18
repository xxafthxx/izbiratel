<?php
/** Serve full private thumbnail to subscribers; tiny blurred teaser to others. */
require_once __DIR__.'/app/bootstrap.php';
require_once __DIR__.'/app/premium_access.php';
require_once __DIR__.'/app/video_sync.php';
require_once __DIR__.'/backend/db_connection.php';
if (!in_array($_SERVER['REQUEST_METHOD']??'GET',['GET','HEAD'],true)) {http_response_code(405);header('Allow: GET, HEAD');exit;}
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store, max-age=0');
header('Vary: Cookie');
header('Referrer-Policy: no-referrer');
$id=filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT) ?: 0;
$userId=izb_current_user_id();
if ($id<=0) {http_response_code(404);exit;}
$isAdmin=izb_is_admin();
$canViewOriginal=$isAdmin || ($userId>0 && izb_user_has_premium($pdo,$userId));
izb_video_schema($pdo);
$stmt=$pdo->prepare("SELECT * FROM subscriber_videos WHERE id=? AND status='published' ".($isAdmin ? "" : "AND is_published=1 ")."AND local_filename IS NOT NULL LIMIT 1");
$stmt->execute([$id]);$video=$stmt->fetch(PDO::FETCH_ASSOC);
if (!$video) {http_response_code(404);exit;}
try {$file=izb_video_thumbnail_file_path($video);}catch(Throwable $e){http_response_code(503);exit;}
if (!$file) {http_response_code(404);exit;}
$size=filesize($file);
if (!$size) {http_response_code(404);exit;}
if (!$canViewOriginal) {
    // The preview is intentionally LOW resolution and blurred on the server:
    // viewers cannot remove CSS blur to recover the original HD thumbnail.
    if (session_status()===PHP_SESSION_ACTIVE) session_write_close();
    $cache=dirname($file).DIRECTORY_SEPARATOR.'preview-'.$id.'.jpg';
    $sourceMtime=@filemtime($file) ?: 0;
    if (is_file($cache) && is_readable($cache) && (@filemtime($cache) ?: 0) >= $sourceMtime) {
        header('Content-Type: image/jpeg');
        header('Cache-Control: private, max-age=1800');
        header('Content-Length: '.filesize($cache));
        if (($_SERVER['REQUEST_METHOD']??'GET')!=='HEAD') readfile($cache);
        exit;
    }
    if (!function_exists('imagecreatefromjpeg') || !function_exists('imagecopyresampled')) {
        http_response_code(404);exit;
    }
    $source=@imagecreatefromjpeg($file);
    if (!$source) {http_response_code(404);exit;}
    $w=imagesx($source);$h=imagesy($source);
    if ($w<1 || $h<1) {imagedestroy($source);http_response_code(404);exit;}
    // Intentionally tiny source (at most ~52px), not a full-size JPEG.
    $tw=max(8,min(52,(int)round($w/max(1,$h)*44)));
    $th=44;
    $tiny=imagecreatetruecolor($tw,$th);
    imagecopyresampled($tiny,$source,0,0,0,0,$tw,$th,$w,$h);
    imagedestroy($source);
    if (function_exists('imagefilter')) for($i=0;$i<3;$i++) @imagefilter($tiny,IMG_FILTER_GAUSSIAN_BLUR);
    ob_start();
    imagejpeg($tiny,null,65);
    $bytes=ob_get_clean();
    imagedestroy($tiny);
    if (!is_string($bytes) || $bytes==='') {http_response_code(404);exit;}
    // Cache the tiny image privately, with atomic replacement. If writing is
    // disallowed, continue serving the bytes without persistent caching.
    try {
        $tmp=$cache.'.'.bin2hex(random_bytes(4)).'.tmp';
        if (@file_put_contents($tmp,$bytes,LOCK_EX)!==false) {
            @chmod($tmp,0600);
            if (!@rename($tmp,$cache)) @unlink($tmp);
        }
    } catch (Throwable $e) { /* Caching is optional. */ }
    header('Content-Type: image/jpeg');
    header('Cache-Control: private, max-age=1800');
    header('Content-Length: '.strlen($bytes));
    if (($_SERVER['REQUEST_METHOD']??'GET')!=='HEAD') echo $bytes;
    exit;
}
header('Content-Type: image/jpeg');
header('Content-Length: '.$size);
header('Content-Disposition: inline');
if (session_status()===PHP_SESSION_ACTIVE) session_write_close();
$stmt=null;$pdo=null;
if (($_SERVER['REQUEST_METHOD']??'GET')==='HEAD') exit;
readfile($file);
