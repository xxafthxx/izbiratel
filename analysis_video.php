<?php
/** „Анализи“ video streamer: subscribers (and admins) only; Cloudflare R2 link or local HTTP Range. */
require_once __DIR__.'/app/bootstrap.php';
require_once __DIR__.'/app/premium_access.php';
require_once __DIR__.'/app/analysis_helpers.php';
require_once __DIR__.'/app/analysis_video.php';
require_once __DIR__.'/backend/db_connection.php';
if (!in_array($_SERVER['REQUEST_METHOD']??'GET',['GET','HEAD'],true)) { http_response_code(405);header('Allow: GET, HEAD');exit; }
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Content-Disposition: inline');
header('Referrer-Policy: no-referrer');
header('Vary: Cookie');
$id=filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT) ?: 0;
$userId=izb_current_user_id();
$isAdmin=izb_is_admin();
if ($id<=0 || $userId<=0) { http_response_code(403);exit; }
// Only the site's own video player may load this. Opening the link in a tab / address bar
// ("Open video in new tab", pasting the URL) goes to the analysis page instead of the file,
// and other websites can't embed it.
$dest=strtolower((string)($_SERVER['HTTP_SEC_FETCH_DEST']??''));
$site=strtolower((string)($_SERVER['HTTP_SEC_FETCH_SITE']??''));
if (in_array($dest,['document','iframe','embed','object'],true)) { header('Location: /analysis?id='.$id,true,302);exit; }
if ($site!=='' && !in_array($site,['same-origin','none'],true)) { http_response_code(403);exit; }
if (!$isAdmin && !izb_user_has_premium($pdo,$userId)) { http_response_code(403);exit; }
izb_ensure_analyses_schema($pdo);
izb_analysis_video_schema($pdo);
$stmt=$pdo->prepare('SELECT * FROM analyses WHERE id=? '.($isAdmin?'':'AND is_published=1 ').'LIMIT 1');
$stmt->execute([$id]);$a=$stmt->fetch(PDO::FETCH_ASSOC);
if (!$a) { http_response_code(404);exit; }
if (session_status()===PHP_SESSION_ACTIVE) session_write_close();
try {
    $r2=izb_analysis_r2_url($a);
    if ($r2!==null) { header('Location: '.$r2,true,302);exit; }
    $file=izb_analysis_video_path($a);
} catch (Throwable $e) { error_log('Analysis video error: '.$e->getMessage());http_response_code(503);exit; }
if (!$file) { http_response_code(404);exit; }
$types=['mp4'=>'video/mp4','webm'=>'video/webm','ogv'=>'video/ogg','mov'=>'video/quicktime'];
$type=$types[strtolower(pathinfo($file,PATHINFO_EXTENSION))]??'application/octet-stream';
$size=filesize($file);
if ($size===false || $size<1) { http_response_code(404);exit; }
$start=0;$end=$size-1;$partial=false;
$range=(string)($_SERVER['HTTP_RANGE']??'');
if ($range!=='') {
    if (!preg_match('/^bytes=(\d*)-(\d*)$/',$range,$m) || ($m[1]==='' && $m[2]==='')) { header('Content-Range: bytes */'.$size);http_response_code(416);exit; }
    if ($m[1]==='') { $suffix=(int)$m[2]; if ($suffix<1) { header('Content-Range: bytes */'.$size);http_response_code(416);exit; } $start=max(0,$size-$suffix); }
    else { $start=(int)$m[1]; if ($m[2]!=='') $end=min($end,(int)$m[2]); }
    if ($start>=$size || $end<$start) { header('Content-Range: bytes */'.$size);http_response_code(416);exit; }
    $partial=true;
}
$length=$end-$start+1;
header('Content-Type: '.$type);
header('Accept-Ranges: bytes');
header('Content-Length: '.$length);
if ($partial) { http_response_code(206);header('Content-Range: bytes '.$start.'-'.$end.'/'.$size); } else http_response_code(200);
$stmt=null;$pdo=null;
if (($_SERVER['REQUEST_METHOD']??'GET')==='HEAD') exit;
$fp=fopen($file,'rb');
if (!$fp) exit;
@set_time_limit(0);
while (ob_get_level()>0) @ob_end_clean();
if (fseek($fp,$start)!==0) { fclose($fp);exit; }
$remaining=$length;
while ($remaining>0 && !connection_aborted()) {
    $buf=fread($fp,min(262144,$remaining));
    if ($buf===false || $buf==='') break;
    echo $buf;$remaining-=strlen($buf);flush();
}
fclose($fp);
