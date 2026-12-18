<?php
require_once __DIR__.'/app/bootstrap.php';
require_once __DIR__.'/app/nav_helpers.php';
require_once __DIR__.'/app/premium_access.php';
require_once __DIR__.'/app/video_sync.php';
require_once __DIR__.'/backend/db_connection.php';
$id=filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT) ?: 0;
$userId=izb_current_user_id();
if (!$userId) izb_redirect('/login?return_to='.urlencode('/watch?id='.$id));
if (!izb_user_has_premium($pdo,$userId)) izb_redirect('/subscribe?return_to='.urlencode('/watch?id='.$id));
izb_video_schema($pdo);
$stmt=$pdo->prepare("SELECT id,title,thumbnail_filename,drive_created,drive_modified,published_at FROM subscriber_videos WHERE id=? AND status='published' AND is_published=1 AND local_filename IS NOT NULL LIMIT 1");
$stmt->execute([$id]);
$video=$stmt->fetch(PDO::FETCH_ASSOC);
// Older news are removed after the 7 newest; a shared old link opens the list instead of an error.
if (!$video) izb_redirect('/videos');
$date='';$utc=(string)($video['drive_created'] ?: $video['drive_modified'] ?: $video['published_at'] ?: '');
if ($utc!=='') {try {$date=izb_video_bulgarian_day($utc);}catch(Throwable $e){}}
$thumb=!empty($video['thumbnail_filename']) ? '/video_thumb?id='.(int)$video['id'] : '';
header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer');
?>
<!DOCTYPE html>
<html lang="bg">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="robots" content="noindex,nofollow">
  <meta name="izb-video-view-csrf" content="<?= htmlspecialchars(izb_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
  <title><?= izb_video_h($video['title']) ?> | Видеа | Избирател</title>
  <link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
  <link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
  <link rel="stylesheet" href="/assets/vendor/fontawesome/css/all.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="/assets/css/common.css?v=20260425-nav5"><?= izb_render_redesign_head() ?>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&display=swap" rel="stylesheet">
  <style>
    :root{--ink:#172033;--line:rgba(15,23,42,.10)}
    *{box-sizing:border-box}
    body{font-family:'Inter',sans-serif;margin:0;color:var(--ink);background:linear-gradient(180deg,#edf3f9 0,#f7f9fc 380px,#f3f5f7 100%)}
    a{text-decoration:none;color:inherit}
    .video-page{padding:92px 0 72px;position:relative;overflow:hidden}
    .video-page:before{content:"";position:absolute;inset:0 0 auto;height:430px;background:radial-gradient(circle at 18% 8%,rgba(37,99,235,.19),transparent 38%),radial-gradient(circle at 83% 15%,rgba(16,185,129,.10),transparent 32%);pointer-events:none}
    .page-inner{position:relative;z-index:1}
    .breadcrumbs-section{padding:0 0 18px}
    .bread-crumbs-wrap{display:flex;align-items:center;gap:12px}
    .back-arrow{width:42px;height:42px;display:inline-flex;align-items:center;justify-content:center;border-radius:14px;background:#fff;border:1px solid var(--line);box-shadow:0 8px 22px rgba(15,23,42,.06)}
    .breadcrumb{margin:0;background:transparent}
    .breadcrumb-item{font-size:.75rem;font-weight:700;color:#64748b}
    .video-layout{display:grid;grid-template-columns:minmax(0,1fr) 320px;gap:24px;align-items:start}
    .video-main{background:rgba(255,255,255,.94);border:1px solid rgba(255,255,255,.95);border-radius:28px;box-shadow:0 24px 70px rgba(15,23,42,.10);overflow:hidden;padding-bottom:22px}
    .video-heading{padding:clamp(24px,4vw,42px) clamp(22px,4vw,46px) 26px}
    .meta-row{display:flex;flex-wrap:wrap;gap:.65rem;margin-bottom:1rem}
    .summary-pill{display:inline-flex;align-items:center;gap:.45rem;border:1px solid rgba(37,99,235,.14);background:rgba(37,99,235,.07);border-radius:999px;padding:.48rem .76rem;font-size:.82rem;font-weight:800;color:#1d4ed8}
    h1{font-weight:800;letter-spacing:-.045em;line-height:1.04;font-size:clamp(2.15rem,5vw,4.25rem);margin:0;max-width:980px}
    .video-stage{position:relative;margin:0 clamp(14px,2vw,22px);border-radius:22px;overflow:hidden;background:#080f1c;box-shadow:0 22px 48px rgba(15,23,42,.22);isolation:isolate}
    .video-backdrop,.video-overlay{position:absolute;inset:0;pointer-events:none}
    .video-backdrop{background-position:center;background-repeat:no-repeat;background-size:cover;transform:scale(1.12);filter:blur(30px);opacity:.72}
    .video-overlay{background:linear-gradient(180deg,rgba(2,6,23,.24),rgba(2,6,23,.58))}
    .video-stage video{position:relative;z-index:1;display:block;width:100%;aspect-ratio:16/9;max-height:72vh;object-fit:contain;background:transparent}
    .side-stack{display:grid;gap:16px;position:sticky;top:88px}
    .side-card{background:rgba(255,255,255,.92);border:1px solid rgba(255,255,255,.95);border-radius:22px;padding:22px;box-shadow:0 18px 45px rgba(15,23,42,.08)}
    .side-kicker{display:block;color:#2563eb;font-size:.72rem;font-weight:800;text-transform:uppercase;letter-spacing:.07em;margin-bottom:8px}
    .side-card h2{font-size:1.12rem;font-weight:800;line-height:1.3;margin:0 0 10px}
    .side-card p{color:#64748b;font-size:.9rem;line-height:1.55;margin:0}
    .info-list{display:grid;gap:12px;margin-top:18px}
    .info-item{display:flex;gap:10px;align-items:flex-start;padding-top:12px;border-top:1px solid rgba(15,23,42,.08)}
    .info-item i{width:20px;color:#2563eb;margin-top:2px}
    .info-item span{display:block;color:#64748b;font-size:.75rem;font-weight:700}
    .info-item strong{display:block;color:#172033;font-size:.9rem;line-height:1.35}
    .side-actions{display:grid;gap:10px;margin-top:18px}
    .side-actions .btn{border-radius:13px;padding:.78rem .9rem;font-weight:800}
    .share-note{font-size:.75rem!important;text-align:center}
    @media(max-width:991.98px){.video-layout{grid-template-columns:1fr}.side-stack{position:static;grid-template-columns:repeat(2,minmax(0,1fr))}.video-page{padding-top:82px}}
    @media(max-width:640px){.video-page{padding:74px 0 48px}.video-main{border-radius:20px}.video-heading{padding:22px 18px 20px}.video-stage{margin:0 8px;border-radius:15px}.side-stack{grid-template-columns:1fr}.side-card{border-radius:18px}.breadcrumb-item.active{display:none}h1{font-size:2.25rem}}
  </style>
</head>
<body>
<?= izb_render_main_nav(['mode'=>'light']); ?>
<section class="video-page"><div class="container page-inner">
  <div class="breadcrumbs-section"><div class="bread-crumbs-wrap">
    <a href="/videos" class="back-arrow" aria-label="Назад към видеата"><i class="fas fa-arrow-left"></i></a>
    <nav aria-label="breadcrumb"><ol class="breadcrumb"><li class="breadcrumb-item"><a href="/">Начало</a></li><li class="breadcrumb-item"><a href="/videos">Видеа</a></li><li class="breadcrumb-item active" aria-current="page"><?= izb_video_h(mb_substr($video['title'],0,44)) ?></li></ol></nav>
  </div></div>
  <div class="video-layout">
    <main class="video-main">
      <header class="video-heading"><div class="meta-row"><span class="summary-pill"><i class="fa-solid fa-video"></i> Видео новини</span>
        <?php if ($date!==''): ?><span class="summary-pill"><i class="fa-regular fa-calendar"></i> <?= izb_video_h($date) ?></span><?php endif; ?>
      </div><h1><?= izb_video_h($video['title']) ?></h1></header>
      <div class="video-stage">
        <?php if ($thumb!==''): ?><div class="video-backdrop" style="background-image:url('<?= izb_video_h($thumb) ?>')"></div><div class="video-overlay" aria-hidden="true"></div><?php endif; ?>
        <video data-track-view="news" data-content-id="<?= (int)$video['id'] ?>" controls playsinline preload="metadata" <?= $thumb!==''?'poster="'.izb_video_h($thumb).'"':'' ?> controlsList="nodownload" title="<?= izb_video_h($video['title']) ?>">
          <source src="/video_file?id=<?= (int)$video['id'] ?>" type="video/mp4">Вашият браузър не поддържа видео възпроизвеждане.
        </video>
      </div>
    </main>
    <aside class="side-stack">
      <div class="side-card"><span class="side-kicker">Информация</span><h2>Видео за абонати</h2><p>Гледайте актуалните новини и коментари без реклами, с активен абонамент за Избирател.</p>
        <div class="info-list"><div class="info-item"><i class="fa-regular fa-calendar"></i><div><span>Дата на качване</span><strong><?= izb_video_h($date ?: '—') ?></strong></div></div><div class="info-item"><i class="fa-solid fa-lock"></i><div><span>Достъп</span><strong>Само за абонати</strong></div></div></div>
        <div class="side-actions"><a class="btn btn-outline-primary" href="/videos"><i class="fa-solid fa-layer-group me-2"></i>Всички видеа</a><?php if (izb_is_admin()): ?><a class="btn btn-outline-secondary" href="/admin_videos"><i class="fa-solid fa-gear me-2"></i>Управление</a><?php endif; ?></div>
      </div>
      <div class="side-card"><span class="side-kicker">Споделяне</span><h2>Изпратете видеото</h2><p>Копирайте адреса. За възпроизвеждане е необходим активен абонамент.</p>
        <div class="side-actions"><button class="btn btn-outline-primary" type="button" id="copyVideoLink"><i class="fa-regular fa-copy me-2"></i>Копирай линка</button></div><p class="share-note mt-3" id="copyVideoStatus" aria-live="polite"></p>
      </div>
    </aside>
  </div>
</div></section>
<script src="/assets/js/izb-video-view-tracker.js?v=1" defer></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/bodymovin/5.9.6/lottie.min.js"></script>
<script>
document.getElementById('copyVideoLink')?.addEventListener('click',async()=>{const node=document.getElementById('copyVideoStatus');try{await navigator.clipboard.writeText(location.href);if(node)node.textContent='Линкът е копиран.'}catch(e){if(node)node.textContent='Копирайте адреса от браузъра.'}});
(function(){const box=document.getElementById('hamburgerLottie');const nav=document.getElementById('navbarNav');if(!box||!nav||typeof lottie==='undefined')return;const anim=lottie.loadAnimation({container:box,renderer:'svg',loop:false,autoplay:false,path:'/assets/lottie/hamburger.json'});anim.setSpeed(2);nav.addEventListener('show.bs.collapse',()=>{anim.setDirection(1);anim.play()});nav.addEventListener('hide.bs.collapse',()=>{anim.setDirection(-1);anim.play()});})();
</script>
</body></html>
