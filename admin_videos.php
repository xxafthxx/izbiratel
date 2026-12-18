<?php
require_once __DIR__.'/app/bootstrap.php';
require_once __DIR__.'/app/nav_helpers.php';
require_once __DIR__.'/app/video_sync.php';
require_once __DIR__.'/app/video_compress.php';
require_once __DIR__.'/app/video_views.php';
require_once __DIR__.'/backend/db_connection.php';
if (!izb_is_admin()) {http_response_code(403);exit('Forbidden');}
izb_video_schema($pdo);
$message='';$error='';
if (($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
    izb_require_csrf($_POST['csrf_token']??null);
    $id=filter_input(INPUT_POST,'id',FILTER_VALIDATE_INT) ?: 0;
    $action=(string)($_POST['action']??'');
    if ($action==='thumbnail_queue_all') {
        try {
            // Non-JS fallback: existing cron will rebuild requested posters in small batches.
            $count=(int)$pdo->exec("UPDATE subscriber_videos SET thumbnail_refresh_requested=1,thumbnail_checked_at=NULL WHERE status='published' AND local_filename IS NOT NULL");
            $message='Заявено е автоматично обновяване за '.$count.' видео миниатюри. Cron ги обработва последователно.';
        } catch (Throwable $e) { $error=$e->getMessage(); }
    } elseif ($id>0) {
        try {
            if ($action==='thumbnail_upload') {
                $upload=$_FILES['thumbnail']??null;
                if (!is_array($upload) || (int)($upload['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK) throw new RuntimeException('Изберете JPG, PNG или WebP изображение (до 5 MB).');
                $temp=(string)($upload['tmp_name']??'');
                $size=(int)($upload['size']??0);
                if (!$temp || !is_uploaded_file($temp) || $size<200 || $size>5000000) throw new RuntimeException('Изображението е невалидно или прекалено голямо.');
                $stmt=$pdo->prepare('SELECT * FROM subscriber_videos WHERE id=? LIMIT 1');$stmt->execute([$id]);
                $video=$stmt->fetch(PDO::FETCH_ASSOC);
                if (!$video || $video['status']!=='published') throw new RuntimeException('Миниатюра може да се задава за изтеглено видео.');
                $image=file_get_contents($temp);
                if ($image===false || !izb_video_save_thumbnail($pdo,$video,$image)) throw new RuntimeException('Неуспешно обработване на изображението. Проверете дали PHP GD е включен.');
                $message='Миниатюрата е обновена.';
            } elseif ($action==='thumbnail_regenerate') {
                $stmt=$pdo->prepare('SELECT * FROM subscriber_videos WHERE id=? LIMIT 1');$stmt->execute([$id]);
                $video=$stmt->fetch(PDO::FETCH_ASSOC);
                if (!$video || $video['status']!=='published' || empty($video['local_filename'])) throw new RuntimeException('Видеото трябва да бъде изтеглено преди генериране на миниатюра.');
                // Generate synchronously from the existing PRIVATE on-server MP4.
                if (function_exists('set_time_limit')) @set_time_limit(150);
                // Do not queue a cron refresh: show the new cover in this response.
                if (!function_exists('proc_open')) throw new RuntimeException('Хостингът не разрешава proc_open в уеб PHP. Нужен е достъп до FFmpeg за незабавно генериране.');
                if (izb_video_ffmpeg_binary()===null) throw new RuntimeException('FFmpeg не е открит за уеб PHP. Проверете пътя му или задайте VIDEO_FFMPEG_BIN в .env.');
                if (izb_video_file_path($video)===null && izb_r2_video_url($video)===null) throw new RuntimeException('MP4 файлът не е наличен нито на сървъра, нито в Cloudflare R2.');
                if (!izb_video_regenerate_hd_thumbnail($pdo,$video)) throw new RuntimeException('FFmpeg не успя да извлече HD кадър от локалното видео. Проверете error_log и правата за файловете.');
                $message='Готово! Избран е най-ясният кадър от няколко момента във видеото.';
            } elseif ($action==='save') {
                $stmt=$pdo->prepare('SELECT title, title_is_custom FROM subscriber_videos WHERE id=? LIMIT 1');
                $stmt->execute([$id]);
                $previous=$stmt->fetch(PDO::FETCH_ASSOC);
                if (!$previous) throw new RuntimeException('Видеото не съществува.');
                $title=preg_replace('/[\x00-\x1F\x7F]/u', ' ', (string)($_POST['title']??$previous['title']));
                if ($title===null) throw new RuntimeException('Заглавието съдържа невалидни символи.');
                $title=trim(preg_replace('/[ \t]+/u', ' ', $title));
                if ($title==='' || mb_strlen($title,'UTF-8')>500) throw new RuntimeException('Въведете заглавие между 1 и 500 символа.');
                // Preserve auto-generated titles until an administrator actually edits them.
                // After the first edit, cron will not overwrite the saved title.
                $custom=((int)$previous['title_is_custom']===1 || $title!==(string)$previous['title']) ? 1 : 0;
                $pdo->prepare('UPDATE subscriber_videos SET title=?, title_is_custom=?, is_published=? WHERE id=?')
                    ->execute([$title,$custom,empty($_POST['is_published'])?0:1,$id]);
                $message='Промените са запазени.'.($custom ? ' Заглавието няма да се презаписва от синхронизацията.' : '');
            } elseif ($action==='title_reset') {
                $pdo->prepare('UPDATE subscriber_videos SET title_is_custom=0 WHERE id=?')->execute([$id]);
                izb_video_refresh_titles($pdo);
                $message='Върнато е автоматичното заглавие според датата в Google Drive.';
            } elseif ($action==='retry' || $action==='restore') {
                $pdo->prepare("UPDATE subscriber_videos SET status='pending',attempt_count=0,next_attempt_at=UTC_TIMESTAMP(),last_error=NULL WHERE id=? AND status IN ('failed','error','paused','archived')")
                    ->execute([$id]);
                $message='Видеото е добавено към опашката.';
            } elseif ($action==='compress_retry') {
                $pdo->prepare("UPDATE subscriber_videos SET compress_state='pending',compress_attempts=0,compress_error=NULL WHERE id=? AND status='published' AND compress_state IN ('failed','skipped')")->execute([$id]);
                $message='Видеото ще бъде компресирано при следващото пускане на cron.';
            } elseif ($action==='archive') {
                $stmt=$pdo->prepare('SELECT * FROM subscriber_videos WHERE id=? LIMIT 1');$stmt->execute([$id]);
                $item=$stmt->fetch(PDO::FETCH_ASSOC);
                if (!$item) throw new RuntimeException('Видеото не съществува.');
                if ($item['status']==='downloading') throw new RuntimeException('Изчакайте изтеглянето да приключи.');
                $path=izb_video_file_path($item);
                if ($path!==null && !unlink($path)) throw new RuntimeException('Файлът не може да бъде изтрит от сървъра.');
                if (!izb_r2_forget($item)) throw new RuntimeException('Копието в Cloudflare R2 не може да бъде изтрито. Опитайте отново.');
                $pdo->prepare("UPDATE subscriber_videos SET status='archived',local_filename=NULL,is_published=0,next_attempt_at=NULL,r2_key=NULL,r2_size=NULL,r2_uploaded_at=NULL,local_removed=0 WHERE id=?")->execute([$id]);
                $message='Локалното копие е изтрито. Оригиналът остава в Google Drive.';
            }
        } catch (Throwable $e) { $error=$e->getMessage(); }
    }
    // Optional fetch request: return a small JSON result so the preview can update
    // immediately, without reloading the whole admin dashboard. Normal form POST
    // remains functional when JavaScript is disabled.
    if (in_array($action, ['thumbnail_regenerate','thumbnail_upload'], true) && strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH']??''))==='xmlhttprequest') {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, private');
        if ($error!=='') http_response_code(422);
        echo json_encode([
            'ok'=>$error==='',
            'message'=>$error!==''?$error:$message,
            'thumbnail_url'=>$error==='' ? '/video_thumb?id='.$id.'&v='.rawurlencode((string)microtime(true)) : null
        ], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        exit;
    }
}
$rows=$pdo->query('SELECT * FROM subscriber_videos ORDER BY id DESC LIMIT 150')->fetchAll(PDO::FETCH_ASSOC);
$newsViewCounts = izb_video_views_counts($pdo, 'news');
$readyCount=count(array_filter($rows, static fn(array $v): bool => $v['status']==='published' && !empty($v['local_filename'])));
try {$dir=izb_video_storage_dir();$usage=izb_video_local_usage_bytes($dir);$saved=(int)$pdo->query("SELECT COALESCE(SUM(original_size-compressed_size),0) FROM subscriber_videos WHERE compress_state='done' AND local_filename IS NOT NULL")->fetchColumn();
$r2Bytes=(int)$pdo->query("SELECT COALESCE(SUM(r2_size),0) FROM subscriber_videos WHERE r2_key IS NOT NULL AND local_filename IS NOT NULL")->fetchColumn();
$storage=(izb_r2_enabled()?'Cloudflare R2: '.number_format($r2Bytes/1000000000,2).' GB (безплатно до 10 GB). ':'').'На сървъра: '.number_format($usage/1000000000,2).' GB / '.izb_video_h(izb_video_config('VIDEO_LOCAL_MAX_GB','6')).' GB лимит.'.($saved>0?' Спестени чрез компресия: '.number_format($saved/1000000000,2).' GB.':'').' Общата квота се проверява в cPanel.';}
catch(Throwable $e){$storage='Папката за видеа не е конфигурирана.';}
?><!doctype html><html lang="bg"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Видео синхронизация | Избирател</title><link href="/assets/css/common.css" rel="stylesheet"><?= izb_render_redesign_head() ?><link rel="stylesheet" href="/assets/vendor/fontawesome/css/all.min.css"><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"><style>body{background:#f4f6fa}.wrap{padding:105px 0 60px}.tile{background:#fff;border-radius:16px;border:1px solid #e2e8f0;padding:21px;margin:0 0 18px}.smallmeta{font-size:.82rem;color:#64748b;overflow-wrap:anywhere}.form-label{font-weight:650}.thumb-preview{aspect-ratio:16/9;max-width:360px;display:flex;align-items:center;justify-content:center;overflow:hidden;background:#132b51;color:#fff;border-radius:12px;font-size:.82rem;font-weight:650}.thumb-preview img{width:100%;height:100%;object-fit:contain;display:block}</style></head><body>
<?= izb_render_main_nav(['mode'=>'light']) ?>
<main class="container wrap"><h1 class="fw-bold mb-2">Автоматични видеа</h1><p class="text-secondary mb-4">Google Drive → частна папка на SuperHosting. Автоматично се пазят само последните <strong>7 видеа „Новини“</strong>; по-старите локални файлове и миниатюри се изтриват от cron. Оригиналите в Google Drive и видеата „Анализи“ не се засягат. <?= izb_video_h($storage) ?></p>
<div class="mb-3"><a class="btn btn-outline-primary" href="/admin_video_stats"><i class="fa-solid fa-chart-column me-2"></i>Статистика гледания</a></div>
<?php if ($message): ?><div class="alert alert-success"><?= izb_video_h($message) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger"><?= izb_video_h($error) ?></div><?php endif; ?>
<?php if (!$rows): ?><div class="tile">Няма открити видеа. Проверете настройките и стартирайте CLI синхронизацията.</div><?php endif; ?>
<div class="tile">
  <h2 class="h5 fw-bold mb-2">Автоматични миниатюри</h2>
  <p class="text-secondary small mb-3">Намира ясен кадър от няколко различни момента във видеото, вместо да използва черния начален екран. Подходящо за вертикални и хоризонтални видеа. Вече зададените ръчно миниатюри също ще бъдат заменени при пълно обновяване.</p>
  <div class="d-flex flex-wrap align-items-center gap-2">
    <form method="post" id="bulk-thumbnail-form" class="m-0">
      <input type="hidden" name="csrf_token" value="<?= izb_video_h(izb_csrf_token()) ?>">
      <button type="submit" name="action" value="thumbnail_queue_all" class="btn btn-primary" data-bulk-thumbnails <?= $readyCount===0?'disabled':'' ?>><i class="fa-solid fa-images me-2"></i>Генерирай миниатюри за всички (<?= $readyCount ?>)</button>
    </form>
    <button type="button" class="btn btn-outline-secondary" data-bulk-stop hidden>Спри след текущото видео</button>
  </div>
  <div class="smallmeta mt-2" id="bulk-thumbnail-progress" role="status" aria-live="polite">При включен JavaScript миниатюрите се обновяват една по една и се показва напредък. Без JavaScript обновяването се заявява към съществуващия cron.</div>
</div>
<?php foreach ($rows as $v): ?><form method="post" enctype="multipart/form-data" class="tile" data-video-row><input type="hidden" name="csrf_token" value="<?= izb_video_h(izb_csrf_token()) ?>"><input type="hidden" name="id" value="<?= (int)$v['id'] ?>">
<div class="d-flex flex-wrap justify-content-between gap-2 mb-2"><div class="fw-bold">Видео #<?= (int)$v['id'] ?> — <?= izb_video_h($v['source_name']) ?></div><span class="badge bg-<?= $v['status']==='published'?'success':(in_array($v['status'],['failed','error','paused'])?'danger':'secondary') ?>"><?= izb_video_h($v['status']) ?></span></div>
<?php $viewStats = izb_video_views_for($newsViewCounts, (int)$v['id']); ?>
<div class="smallmeta mb-3"><i class="fa-regular fa-eye me-1"></i><strong><?= number_format($viewStats['viewers'], 0, '.', ' ') ?> уникални зрители</strong> · <?= number_format($viewStats['views'], 0, '.', ' ') ?> гледания</div>
<div class="row g-3"><div class="col-md-6"><label class="form-label" for="title-<?= (int)$v['id'] ?>">Заглавие</label><input class="form-control" type="text" id="title-<?= (int)$v['id'] ?>" name="title" maxlength="500" required value="<?= izb_video_h($v['title']) ?>"><div class="smallmeta mt-1"><?= !empty($v['title_is_custom']) ? 'Редактирано ръчно — автоматичната синхронизация няма да променя заглавието.' : 'Автоматично от датата в Google Drive. Редактирайте и натиснете „Запази“, за да го направите ръчно.' ?></div><?php if (!empty($v['title_is_custom'])): ?><button type="submit" class="btn btn-sm btn-outline-secondary mt-2" name="action" value="title_reset" formnovalidate>Върни автоматичното заглавие</button><?php endif; ?></div><div class="col-md-6"><label class="form-label">Публикуване</label><div class="form-check"><input class="form-check-input" type="checkbox" name="is_published" value="1" id="pub-<?= (int)$v['id'] ?>" <?= $v['is_published']?'checked':'' ?>><label class="form-check-label" for="pub-<?= (int)$v['id'] ?>">Видимо за абонати след изтегляне</label></div></div></div>
<?php if ($v['status']==='published'): ?>
  <div class="row g-3 mt-1 align-items-end">
    <div class="col-md-4">
      <label class="form-label">Миниатюра на видеото</label>
      <div class="thumb-preview" data-thumb-preview>
        <?php if (!empty($v['thumbnail_filename'])): ?>
          <img src="/video_thumb?id=<?= (int)$v['id'] ?>&amp;v=<?= (int)strtotime((string)$v['updated_at']) ?>" alt="Миниатюра" loading="lazy">
        <?php else: ?><span><i class="fa-solid fa-video me-2"></i>Очаква автоматична миниатюра</span><?php endif; ?>
      </div>
    </div>
    <div class="col-md-8">
      <label class="form-label" for="thumb-<?= (int)$v['id'] ?>">Смени миниатюрата (по желание)</label>
      <input class="form-control" type="file" name="thumbnail" id="thumb-<?= (int)$v['id'] ?>" accept="image/jpeg,image/png,image/webp">
      <div class="d-flex gap-2 flex-wrap mt-2">
        <button type="submit" class="btn btn-outline-primary" name="action" value="thumbnail_upload">Качи миниатюра</button>
        <button type="submit" class="btn btn-outline-secondary" name="action" value="thumbnail_regenerate" formnovalidate data-regenerate-hd>Пресъздай HD миниатюра от видеото</button>
      </div>
      <div class="smallmeta mt-1">Генерирането проверява няколко кадъра и избира по-ясен и светъл кадър без черен екран. При недостъпен FFmpeg браузърът прави същата проверка. Новите видеа получават миниатюра автоматично чрез cron.</div>
      <div class="smallmeta mt-2" data-thumb-status role="status" aria-live="polite"></div>
    </div>
  </div>
<?php endif; ?>
<div class="smallmeta mt-3">Drive файл: <?= izb_video_h($v['drive_file_id']) ?> · Размер: <?= number_format((int)$v['drive_size']/1048576,1) ?> MiB · Опити: <?= (int)$v['attempt_count'] ?></div>
<?php if ($v['status']==='published' && !empty($v['r2_key'])): ?><div class="smallmeta mt-1 text-success">Cloudflare R2: <?= number_format((int)$v['r2_size']/1048576,1) ?> MiB<?= !empty($v['local_removed'])?' · сървърното копие е изтрито, видеото се стриймва от Cloudflare':' · стриймва се от Cloudflare' ?></div><?php endif; ?>
<?php if ($v['status']==='published' && ($compressLabel=izb_video_compress_label($v))!==''): ?><div class="smallmeta mt-1<?= ($v['compress_state']??'')==='done'?' text-success':'' ?>"><?= izb_video_h($compressLabel) ?><?php if (!empty($v['compress_error'])): ?> — <span class="text-danger"><?= izb_video_h($v['compress_error']) ?></span><?php endif; ?></div><?php endif; ?>
<?php if ($v['status']==='downloading'):
    $partialPath=isset($dir)?$dir.DIRECTORY_SEPARATOR.izb_video_local_basename($v).'.part':'';
    $loaded=$partialPath && is_file($partialPath) ? (int)filesize($partialPath) : 0;
    $percent=(int)$v['drive_size']>0 ? min(100,round($loaded*100/(int)$v['drive_size'],1)) : 0;
?><div class="smallmeta mt-2">Изтеглено: <?= $percent ?>% (<?= number_format($loaded/1048576,1) ?> MiB)</div><?php endif; ?>
<?php if ($v['last_error']): ?><div class="text-danger small mt-2"><?= izb_video_h($v['last_error']) ?></div><?php endif; ?>
<div class="d-flex flex-wrap gap-2 mt-3"><button class="btn btn-primary" name="action" value="save">Запази</button><?php if (in_array($v['status'],['failed','error','paused','archived'],true)): ?><button class="btn btn-outline-secondary" name="action" value="retry" formnovalidate>Възстанови / Опитай отново</button><?php endif; ?><?php if ($v['status']==='published' && $v['is_published']): ?><a class="btn btn-outline-secondary" href="/watch?id=<?= (int)$v['id'] ?>">Преглед</a><?php endif; ?><?php if ($v['status']==='published' && in_array($v['compress_state']??'',['failed','skipped'],true)): ?><button class="btn btn-outline-secondary" name="action" value="compress_retry" formnovalidate>Компресирай отново</button><?php endif; ?><?php if ($v['status']==='published'): ?><button class="btn btn-outline-danger" name="action" value="archive" formnovalidate onclick="return confirm('Да изтрием ли локалното копие? Оригиналът остава в Google Drive.');">Изтрий локалното копие</button><?php endif; ?></div></form><?php endforeach; ?></main>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Prefer direct server FFmpeg when available. If inaccessible from web PHP,
// extract a full-resolution frame in the administrator's own browser from the
// existing PRIVATE local video. No need to download the MP4 from Google again.
async function izbJsonPost(formData) {
  const response = await fetch(window.location.pathname, {
    method: 'POST', body: formData, credentials: 'same-origin',
    headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}
  });
  const type = response.headers.get('Content-Type') || '';
  if (!type.includes('application/json')) throw new Error('Сървърът не върна JSON. Проверете PHP журнала.');
  const result = await response.json();
  if (!response.ok || !result.ok) throw new Error(result.message || 'Неуспешна операция.');
  return result;
}
function izbWaitVideo(video, eventName, ms=45000) {
  return new Promise((resolve,reject)=>{
    let timer;
    function cleanup(){ clearTimeout(timer);video.removeEventListener(eventName,ok);video.removeEventListener('error',fail); }
    function ok(){cleanup();resolve();}
    function fail(){cleanup();reject(new Error('Видео файлът не може да се прочете в браузъра.'));}
    video.addEventListener(eventName,ok,{once:true});
    video.addEventListener('error',fail,{once:true});
    timer=setTimeout(()=>{cleanup();reject(new Error('Зареждането на видео кадър отне твърде дълго.'));},ms);
  });
}
function izbThumbnailTimes(duration) {
  const base=[3,7,14,26,48,90];
  const fractions=[.12,.22,.35,.5,.68,.82];
  const finite=Number.isFinite(duration)&&duration>.05;
  const times=base.map((t,i)=>finite?Math.min(t,Math.max(.05,duration*fractions[i]),Math.max(.05,duration-.12)):t);
  if (!finite) times.push(.5);
  return Array.from(new Set(times.map(t=>Math.round(t*100)/100)));
}
function izbThumbnailQuality(video,canvas,ctx) {
  ctx.clearRect(0,0,canvas.width,canvas.height);
  ctx.drawImage(video,0,0,canvas.width,canvas.height);
  const data=ctx.getImageData(0,0,canvas.width,canvas.height).data;
  let sum=0,squares=0,visible=0,bright=0,count=0;
  for (let i=0;i<data.length;i+=4) {
    const luma=.2126*data[i]+.7152*data[i+1]+.0722*data[i+2];
    sum+=luma;squares+=luma*luma;count++;
    if(luma>35)visible++;
    if(luma>246)bright++;
  }
  const average=sum/count;
  const stdev=Math.sqrt(Math.max(0,squares/count-average*average));
  return visible/count*75 + Math.min(45,stdev)*.7 + Math.min(200,average)*.12 - bright/count*7;
}
async function izbSeekVideo(video,time) {
  if(Math.abs(video.currentTime-time)>.045) {
    const done=izbWaitVideo(video,'seeked');
    video.currentTime=time;
    await done;
  }
  if(video.readyState<2)await izbWaitVideo(video,'loadeddata');
}
async function izbGenerateThumbnailInBrowser(form,status) {
  const id=Number(form.querySelector('input[name="id"]').value);
  const video=document.createElement('video');
  video.muted=true;video.playsInline=true;video.preload='metadata';
  video.crossOrigin='anonymous'; // lets the canvas read frames when the source redirects to Cloudflare R2
  video.style.display='none';
  document.body.appendChild(video);
  try {
    const ready=izbWaitVideo(video,'loadedmetadata');
    video.src='/admin_video_source?id='+encodeURIComponent(String(id));
    await ready;
    if(!video.videoWidth||!video.videoHeight)throw new Error('Няма видео кадри за миниатюра.');
    const times=izbThumbnailTimes(video.duration);
    const sample=document.createElement('canvas');sample.width=80;sample.height=45;
    const ctx=sample.getContext('2d',{willReadFrequently:true});
    if(!ctx)throw new Error('Браузърът не позволява проверка на кадри (Canvas).');
    let bestTime=null,bestScore=-Infinity;
    for(let i=0;i<times.length;i++) {
      const time=times[i];
      status.textContent='Проверка на кадър '+(i+1)+'/'+times.length+' ('+time.toFixed(1)+' сек)…';
      try {
        await izbSeekVideo(video,time);
        const score=izbThumbnailQuality(video,sample,ctx);
        if(score>bestScore){bestScore=score;bestTime=time;}
      } catch(error) {
        // Skip a seek past the end when the MP4 has no duration metadata.
        if(Number.isFinite(video.duration) && video.duration>time+.2)throw error;
      }
    }
    if(bestTime===null || bestScore<8) throw new Error('Не е намерен достатъчно видим кадър. Видеото може да е изцяло тъмно.');
    status.textContent='Избран е кадър от '+bestTime.toFixed(1)+'-та секунда. Създаване на JPEG…';
    await izbSeekVideo(video,bestTime);
    const w=video.videoWidth,h=video.videoHeight;
    const maxW=w>=h?1280:720,maxH=w>=h?720:1280;
    const ratio=Math.min(1,maxW/w,maxH/h);
    const canvas=document.createElement('canvas');
    canvas.width=Math.max(1,Math.round(w*ratio));canvas.height=Math.max(1,Math.round(h*ratio));
    const out=canvas.getContext('2d');
    if(!out)throw new Error('Canvas не е наличен.');
    out.drawImage(video,0,0,canvas.width,canvas.height);
    const blob=await new Promise(resolve=>canvas.toBlob(resolve,'image/jpeg',.88));
    if(!blob || blob.size<200 || blob.size>5000000)throw new Error('Не може да се създаде валиден JPEG кадър.');
    status.textContent='Записване на избраната миниатюра на сървъра…';
    const upload=new FormData();
    upload.set('csrf_token',form.querySelector('input[name="csrf_token"]').value);
    upload.set('id',String(id));upload.set('action','thumbnail_upload');
    upload.set('thumbnail',blob,'thumbnail.jpg');
    return await izbJsonPost(upload);
  } finally {
    video.pause();video.removeAttribute('src');video.load();video.remove();
  }
}
async function izbRegenerateOne(form) {
  const button=form.querySelector('[data-regenerate-hd]');
  if(!button)throw new Error('Това видео не е изтеглено.');
  const status=form.querySelector('[data-thumb-status]');
  const preview=form.querySelector('[data-thumb-preview]');
  const id=form.querySelector('input[name="id"]').value;
  const oldText=button.textContent;
  const payload=new FormData();
  payload.set('csrf_token',form.querySelector('input[name="csrf_token"]').value);
  payload.set('id',id);payload.set('action','thumbnail_regenerate');
  button.disabled=true;button.textContent='Проверка на видео кадри…';
  status.className='smallmeta mt-2 text-secondary';
  status.textContent='Избиране на ясен кадър чрез FFmpeg…';
  try {
    let result;
    try { result=await izbJsonPost(payload); }
    catch(serverError) {
      status.textContent='Сървърният FFmpeg е недостъпен. Избиране на кадър през браузъра…';
      try {result=await izbGenerateThumbnailInBrowser(form,status);}
      catch(browserError) {throw new Error('FFmpeg: '+serverError.message+' Браузър: '+browserError.message);}
    }
    const img=new Image();
    img.alt='Обновена миниатюра';img.loading='eager';
    img.style.width='100%';img.style.height='100%';img.style.objectFit='contain';
    img.onload=()=>{preview.replaceChildren(img);};
    img.onerror=()=>{status.className='smallmeta mt-2 text-warning';status.textContent='Записано е, но визуализацията изисква презареждане.';};
    img.src=result.thumbnail_url;
    status.className='smallmeta mt-2 text-success';
    status.textContent='Готово! Миниатюрата е избрана от няколко кадъра.';
    return result;
  } catch(error) {
    status.className='smallmeta mt-2 text-danger';
    status.textContent=error.message||'Неуспешно генериране.';
    throw error;
  } finally {button.disabled=false;button.textContent=oldText;}
}
let izbBulkRunning=false;
for(const button of document.querySelectorAll('[data-regenerate-hd]')) {
  button.addEventListener('click', async event=>{
    event.preventDefault();
    if(izbBulkRunning || button.disabled)return;
    try {await izbRegenerateOne(button.closest('form'));}catch(error) { /* status shown beside video */ }
  });
}
const izbBulkButton=document.querySelector('[data-bulk-thumbnails]');
const izbBulkStop=document.querySelector('[data-bulk-stop]');
const izbBulkProgress=document.getElementById('bulk-thumbnail-progress');
let izbStopAfterCurrent=false;
if(izbBulkButton) {
  izbBulkButton.addEventListener('click',async event=>{
    event.preventDefault(); // Without JavaScript, the form queues work for cron instead.
    if(izbBulkRunning)return;
    const forms=Array.from(document.querySelectorAll('[data-regenerate-hd]')).map(b=>b.closest('form'));
    if(!forms.length)return;
    if(!window.confirm('Да пресъздадем миниатюрите за всички '+forms.length+' видеа? Ръчно качените миниатюри също ще бъдат заменени.'))return;
    izbBulkRunning=true;izbStopAfterCurrent=false;
    izbBulkButton.disabled=true;izbBulkStop.hidden=false;
    let successes=0,failures=0,processed=0;
    const errors=[];
    try {
      for(const form of forms) {
        if(izbStopAfterCurrent)break;
        const id=form.querySelector('input[name="id"]').value;
        izbBulkProgress.className='smallmeta mt-2 text-secondary';
        izbBulkProgress.textContent='Обработка '+(processed+1)+'/'+forms.length+' — видео #'+id+' · успешни '+successes+' · неуспешни '+failures;
        try {await izbRegenerateOne(form);successes++;}
        catch(error) {failures++;errors.push('#'+id+': '+(error.message||'Грешка'));}
        processed++;
      }
      izbBulkProgress.className='smallmeta mt-2 '+(failures?'text-warning':'text-success');
      izbBulkProgress.textContent=(izbStopAfterCurrent?'Спряно. ':'Готово. ')+
        'Обработени '+processed+'/'+forms.length+'; успешно '+successes+'; грешки '+failures+'.'+
        (errors.length?' '+errors.slice(0,3).join(' | '):'');
    } finally {
      izbBulkRunning=false;izbBulkButton.disabled=false;izbBulkStop.hidden=true;
    }
  });
  izbBulkStop.addEventListener('click',()=>{
    izbStopAfterCurrent=true;
    izbBulkProgress.textContent='Спиране след текущото видео…';
  });
}
</script></body></html>
