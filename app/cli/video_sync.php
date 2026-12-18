<?php
/** cPanel CRON only; never run via browser. */
if (PHP_SAPI !== 'cli') { http_response_code(403);exit('Forbidden'); }
umask(0077);
require_once dirname(__DIR__) . '/video_sync.php';
require_once dirname(__DIR__) . '/video_compress.php';
require_once dirname(__DIR__) . '/analysis_video.php';
require_once dirname(__DIR__,2) . '/backend/db_connection.php';
@set_time_limit(0);
try {
    $dir=izb_video_storage_dir();
    $lock=fopen($dir.DIRECTORY_SEPARATOR.'.video-sync.lock','c');
    if (!$lock || !flock($lock,LOCK_EX|LOCK_NB)) { echo "Video sync already running\n";exit(0); }
    try {
        $folder=izb_video_config('VIDEO_DRIVE_FOLDER_ID');
        if (!preg_match('/^[A-Za-z0-9_-]{10,180}$/',$folder)) throw new RuntimeException('VIDEO_DRIVE_FOLDER_ID missing or invalid');
        $token=izb_video_drive_token();
        $files=izb_video_drive_list($token,$folder);
        $latest=izb_video_latest_news_files($files);
        if (in_array('--dry-run',$argv,true)) {
            echo "Drive access OK; ".count($files)." direct children found; ".count($latest)." latest eligible MP4 videos selected (limit 7). No downloads or deletions.\n";
        } else {
            izb_video_schema($pdo);
            // A suddenly empty/invalid Drive folder must not wipe existing videos.
            if (!$latest) throw new RuntimeException('No eligible settled MP4 videos in Drive; cleanup cancelled');
            // Import the seven newest only; old Drive files will not be queued again.
            $new=izb_video_discover($pdo,$latest);
            // Free local space before starting the next video download.
            [$pruned,$freed]=izb_video_prune_old_news($pdo,$latest);
            // Numbering of default titles reflects only the seven retained videos.
            izb_video_refresh_titles($pdo);
            $transfer=izb_video_download_one($pdo,$token);
            [$thumbnails,$thumbnailFails]=izb_video_sync_thumbnails($pdo,$token,$latest);
            echo gmdate('c').' news_retained='.count($latest).' new='.$new.' removed='.$pruned.
                ' freed_mib='.round($freed/1048576,1).' transfer='.($transfer??'none').
                ' thumbnails='.$thumbnails.' thumbnail_retries='.$thumbnailFails."\n";
        }
    } finally { flock($lock,LOCK_UN);fclose($lock); }
} catch (Throwable $e) {
    error_log('Izbiratel Drive sync error: '.$e->getMessage());
    fwrite(STDERR,'Video sync failed: '.$e->getMessage()."\n");
    $syncFailed=true;
}
// Compression, Cloudflare R2 and „Анализи“ run even if the Google Drive step failed,
// after the sync lock is released (they have their own lock, so long encodes never block the sync).
if (!in_array('--dry-run',$argv,true) && !in_array('--no-compress',$argv,true) && isset($pdo)) {
    try {
        izb_video_schema($pdo);
        foreach (izb_video_compress_run($pdo,1) as $line) echo gmdate('c').' '.$line."\n";
        foreach (izb_video_r2_run($pdo,2) as $line) echo gmdate('c').' '.$line."\n";
        foreach (izb_analysis_video_run($pdo) as $line) echo gmdate('c').' '.$line."\n";
    } catch (Throwable $e) {
        error_log('Izbiratel video processing error: '.$e->getMessage());
        fwrite(STDERR,'Video processing failed: '.$e->getMessage()."\n");
        exit(1);
    }
}
exit(empty($syncFailed)?0:1);
