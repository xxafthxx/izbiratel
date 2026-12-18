<?php
require_once __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/app/nav_helpers.php';
require_once __DIR__ . '/app/premium_access.php';
require_once __DIR__ . '/app/video_sync.php';
require_once __DIR__ . '/backend/db_connection.php';
izb_video_schema($pdo);
$userId = izb_current_user_id();
$canWatch = $userId > 0 && izb_user_has_premium($pdo, $userId);
$videos = $pdo->query("SELECT id, title, thumbnail_filename, drive_created, drive_modified, published_at
  FROM subscriber_videos WHERE status='published' AND is_published=1 AND local_filename IS NOT NULL
  ORDER BY COALESCE(drive_created, drive_modified, published_at) DESC, id DESC LIMIT 7")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="bg">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="robots" content="noindex,nofollow">
  <title>Видеа | Избирател</title>
  <meta name="description" content="Новини и видео коментари за абонатите на Избирател.">
  <link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
  <link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
  <link rel="stylesheet" href="/assets/vendor/fontawesome/css/all.min.css">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="/assets/css/common.css?v=20260425-nav5" rel="stylesheet"><?= izb_render_redesign_head() ?>
  <link href="/assets/css/premium-catalogue-lock.css?v=1" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&display=swap" rel="stylesheet">
  <style>
    :root{--ink:#172033;--muted:#64748b;--blue:#2563eb;--line:rgba(15,23,42,.10)}
    *{box-sizing:border-box}
    body{font-family:'Inter',sans-serif;background:#f3f5f7;color:var(--ink);padding-top:0}
    a{text-decoration:none;color:inherit}
    .hero{position:relative;overflow:hidden;padding:132px 0 74px;background:#0f172a url('/assets/images/archive_hero_2.webp') no-repeat center center/cover;color:#fff;min-height:390px;display:flex;align-items:center}
    .hero:before{content:"";position:absolute;inset:0;background:linear-gradient(90deg,rgba(8,15,28,.92) 0%,rgba(8,15,28,.68) 52%,rgba(8,15,28,.34) 100%),radial-gradient(circle at 18% 24%,rgba(37,99,235,.18),rgba(0,0,0,.68) 76%);z-index:0;pointer-events:none}
    .hero .container{position:relative;z-index:1}
    .hero-layout{display:flex;align-items:flex-end;justify-content:space-between;gap:26px}
    .eyebrow{display:inline-flex;align-items:center;gap:.5rem;border:1px solid rgba(255,255,255,.2);background:rgba(255,255,255,.09);border-radius:999px;padding:.46rem .82rem;font-size:.84rem;font-weight:800}
    .hero h1{font-weight:800;letter-spacing:-.05em;font-size:clamp(2.4rem,6vw,5rem);line-height:.98;margin:1rem 0}
    .hero p{max-width:760px;color:rgba(255,255,255,.78);font-size:clamp(1rem,1.5vw,1.18rem);line-height:1.65;margin:0}
    .hero-stat{min-width:170px;padding:20px;border:1px solid rgba(255,255,255,.16);background:rgba(255,255,255,.09);backdrop-filter:blur(10px);border-radius:20px;text-align:center}
    .hero-stat strong{display:block;font-size:2.2rem;line-height:1;font-weight:800}
    .hero-stat span{display:block;margin-top:7px;color:rgba(255,255,255,.72);font-size:.82rem;font-weight:700}
    .section{padding:52px 0 76px;background:linear-gradient(180deg,#eef3f8 0,#f7f9fc 180px,#f3f5f7 100%)}
    .section-head{display:flex;justify-content:space-between;align-items:center;gap:16px;margin-bottom:24px}
    .section-head h2{font-size:1.1rem;font-weight:800;margin:0}
    .section-head p{color:#64748b;margin:3px 0 0;font-size:.9rem}
    .video-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:22px}
    .video-card{position:relative;background:#fff;border:1px solid var(--line);border-radius:24px;overflow:hidden;box-shadow:0 18px 45px rgba(17,24,39,.08);height:100%;display:flex;flex-direction:column;transition:transform .2s ease,box-shadow .2s ease,border-color .2s ease}
    .video-card:hover{transform:translateY(-5px);box-shadow:0 28px 68px rgba(17,24,39,.14);border-color:rgba(37,99,235,.22);color:inherit}
    .video-card:first-child{grid-column:span 2}
    .video-card:first-child .video-thumb{aspect-ratio:2/1}
    .video-thumb{position:relative;isolation:isolate;aspect-ratio:16/9;background:#0b172b;overflow:hidden;display:flex;align-items:center;justify-content:center}
    .video-thumb:before{content:"";position:absolute;inset:0;background:linear-gradient(135deg,rgba(8,16,32,.43),rgba(16,39,86,.14));z-index:0}
    .video-thumb:after{content:"";position:absolute;inset:0;background:linear-gradient(180deg,transparent 50%,rgba(2,6,23,.64) 100%);pointer-events:none;z-index:2}
    .video-thumb img{position:absolute;display:block;inset:0;width:100%;height:100%;transition:transform .35s ease}
    /* Wide cards keep a blurred mood background, but show the ORIGINAL portrait in full. */
    .video-thumb .thumb-ambient{object-fit:cover;filter:blur(26px) brightness(.42) saturate(.72);transform:scale(1.16);opacity:.85;z-index:0}
    .video-thumb .thumb-sharp{object-fit:contain;object-position:center;z-index:1;filter:drop-shadow(0 10px 22px rgba(0,0,0,.48))}
    .video-card:hover .video-thumb .thumb-sharp{transform:scale(1.015)}
    .video-fallback{position:relative;z-index:2;display:flex;flex-direction:column;gap:8px;align-items:center;color:rgba(255,255,255,.94);font-weight:800;text-shadow:0 2px 16px #0008}
    .video-fallback i{font-size:2.8rem;opacity:.9}
    .play-badge{position:absolute;z-index:3;left:16px;bottom:16px;display:inline-flex;align-items:center;gap:.5rem;background:#fff;color:#172033;border-radius:999px;padding:.55rem .84rem;font-weight:800;font-size:.84rem;box-shadow:0 12px 26px rgba(0,0,0,.2)}
    .type-badge{position:absolute;z-index:3;right:14px;top:14px;display:inline-flex;align-items:center;gap:.4rem;padding:.42rem .66rem;border-radius:999px;background:rgba(15,23,42,.74);backdrop-filter:blur(8px);color:#fff;font-size:.72rem;font-weight:800}
    .video-body{padding:21px 21px 23px;display:flex;flex-direction:column;gap:11px;flex:1}
    .video-title{font-weight:800;font-size:1.16rem;line-height:1.25;margin:0;letter-spacing:-.02em}
    .video-card:first-child .video-title{font-size:1.42rem}
    .meta{display:flex;align-items:center;justify-content:space-between;gap:.5rem;color:#64748b;font-weight:700;font-size:.8rem;margin-top:auto;padding-top:6px}
    .meta-arrow{color:#2563eb}
    .empty{background:#fff;border:1px dashed rgba(46,64,87,.22);border-radius:24px;padding:42px;text-align:center;color:#64748b;box-shadow:0 18px 45px rgba(17,24,39,.05)}
    .lock-banner{background:#fff;border:1px solid rgba(37,99,235,.14);border-radius:20px;padding:24px;margin-bottom:26px;box-shadow:0 10px 34px rgba(17,24,39,.05)}
    @media(max-width:991.98px){.video-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.video-card:first-child{grid-column:span 2}.hero{padding-top:112px;min-height:350px}}
    @media(max-width:700px){.hero-layout{align-items:flex-start;flex-direction:column}.hero-stat{min-width:0;width:100%;text-align:left}.video-grid{grid-template-columns:1fr;gap:17px}.video-card:first-child{grid-column:auto}.video-card:first-child .video-thumb{aspect-ratio:16/9}.video-thumb{aspect-ratio:16/9}.video-card:first-child .video-title{font-size:1.18rem}.section{padding:34px 0 54px}.hero{padding:104px 0 46px;min-height:330px;background-position:center top}.video-body{padding:18px}.hero h1{font-size:2.7rem}.section-head{align-items:flex-start;flex-direction:column}}
  </style>
</head>
<body class="izb-rd">
<?= izb_render_main_nav(['mode'=>'dark']); ?>
<?= izb_render_page_band([
  'title' => 'Видеа',
  'kicker' => 'Новини и видео коментари',
  'sub' => 'Последните новини и коментари, достъпни без реклами за абонатите на Избирател.',
  'image' => '/assets/images/archive_hero_2.webp',
  'stat' => [count($videos), 'публикувани видеа'],
  'overlap' => !$canWatch,
]) ?>
<section class="izb-catalog"><div class="izb-wrap">
  <?php if (!$canWatch): ?>
    <?= izb_render_subscriber_notice('Само за абонати', 'За гледане на видеата е необходим активен абонамент в Избирател.', '/videos', $userId > 0) ?>
  <?php endif; ?>
  <div class="izb-head"<?= $canWatch ? ' style="padding-top:64px"' : '' ?>>
    <div>
      <div class="izb-eyebrow">Видео бюлетини</div>
      <h2 class="izb-h2">Последни видеа</h2>
      <p class="izb-lead">Подредени от най-новото към най-старото.</p>
    </div>
    <?php if (izb_is_admin()): ?><a class="btn btn-primary" href="/admin_videos"><i class="fa-solid fa-gear me-2"></i>Управление на видеа</a><?php endif; ?>
  </div>
  <?php if (!$videos): ?>
    <div class="izb-empty">
      <span class="izb-empty-ico"><i class="fa-regular fa-circle-play" aria-hidden="true"></i></span>
      <h3>Все още няма публикувани видеа.</h3>
      <p>Когато се синхронизират от Google Drive, ще се появят тук.</p>
    </div>
  <?php else: ?><div class="izb-vgrid">
  <?php foreach ($videos as $videoIndex => $v):
    $watchPath='/watch?id='.(int)$v['id'];
    $url=$canWatch?$watchPath:'/subscribe?return_to='.rawurlencode($watchPath);
    $date='';
    $utc=(string)($v['drive_created'] ?: $v['drive_modified'] ?: $v['published_at'] ?: '');
    if ($utc!=='') { try {$date=izb_video_bulgarian_day($utc);}catch(Throwable $e){} }
    $thumb=!empty($v['thumbnail_filename']);
    $thumbUrl='/video_thumb?id='.(int)$v['id'].($canWatch?'':'&amp;preview=1');
    $isFeat = $videoIndex === 0;
  ?>
    <a class="izb-v<?= $isFeat ? ' feat' : '' ?><?= $canWatch ? '' : ' is-locked' ?>" href="<?= izb_video_h($url) ?>" aria-label="<?= $canWatch ? 'Гледай: '.izb_video_h($v['title']) : 'Абонирай се за достъп до видеото: '.izb_video_h($v['title']) ?>">
      <div class="izb-v-thumb">
        <?php if ($thumb): ?>
          <img class="thumb-ambient" src="<?= $thumbUrl ?>" onerror="this.style.display='none'" alt="" aria-hidden="true" loading="lazy" decoding="async">
          <img class="thumb-sharp" src="<?= $thumbUrl ?>" onerror="this.style.display='none'" alt="" loading="lazy" decoding="async">
        <?php else: ?><span class="izb-v-fallback"><i class="fa-solid fa-circle-play" aria-hidden="true"></i>Избирател</span><?php endif; ?>
        <?php if ($canWatch): ?>
          <span class="izb-v-play" aria-hidden="true"><i class="fa-solid fa-play"></i></span>
        <?php else: ?>
          <span class="lock-badge"><i class="fa-solid fa-lock" aria-hidden="true"></i>Премиум</span>
          <span class="izb-v-lock"><span class="ring"><i class="fa-solid fa-lock" aria-hidden="true"></i></span><strong><?= $userId > 0 ? 'Изисква абонамент' : 'Заключено видео' ?></strong><small><?= $userId > 0 ? 'Натиснете, за да активирате достъп.' : 'Натиснете за регистрация и абонамент.' ?></small></span>
        <?php endif; ?>
      </div>
      <div class="izb-v-body">
        <?php if ($isFeat): ?><div class="izb-eyebrow">Най-ново</div><?php endif; ?>
        <?php if ($date !== ''): ?><span class="izb-date"><i class="fa-regular fa-calendar" aria-hidden="true"></i><?= izb_video_h($date) ?></span><?php endif; ?>
        <h3><?= izb_video_h($v['title']) ?></h3>
        <?php if ($canWatch): ?>
          <span class="izb-only is-open"><i class="fa-solid fa-play" aria-hidden="true"></i>Гледай видеото</span>
        <?php else: ?>
          <span class="izb-only"><i class="fa-solid fa-lock" aria-hidden="true"></i>Само за абонати</span>
        <?php endif; ?>
      </div>
    </a>
  <?php endforeach; ?>
  </div><?php endif; ?>
</div></section>
<?= izb_render_site_footer() ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/bodymovin/5.9.6/lottie.min.js"></script>
<script>
(function(){const box=document.getElementById('hamburgerLottie');const nav=document.getElementById('navbarNav');if(!box||!nav||typeof lottie==='undefined')return;const anim=lottie.loadAnimation({container:box,renderer:'svg',loop:false,autoplay:false,path:'/assets/lottie/hamburger.json'});anim.setSpeed(2);nav.addEventListener('show.bs.collapse',()=>{anim.setDirection(1);anim.play()});nav.addEventListener('hide.bs.collapse',()=>{anim.setDirection(-1);anim.play()});})();
</script>
</body></html>
