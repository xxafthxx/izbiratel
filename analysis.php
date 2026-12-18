<?php
require_once __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/backend/db_connection.php';
require_once __DIR__ . '/app/nav_helpers.php';
require_once __DIR__ . '/app/analysis_helpers.php';
require_once __DIR__ . '/app/premium_access.php';

define('BASE_URL', 'https://izbiratel.bg');

izb_ensure_analyses_schema($pdo);

$analysisId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$returnTo = '/analysis?id=' . $analysisId;
$userId = izb_current_user_id();
if ($userId <= 0) {
    izb_redirect('/login?return_to=' . urlencode($returnTo));
}
if (!izb_user_has_premium($pdo, $userId)) {
    izb_redirect('/subscribe?return_to=' . urlencode($returnTo));
}

$stmt = $pdo->prepare("SELECT a.* FROM analyses a WHERE a.id = ? AND a.is_published = 1 LIMIT 1");
$stmt->execute([$analysisId]);
$analysis = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$analysis) {
    header('Location: /404.php');
    exit();
}

$analysisPolls = izb_fetch_analysis_polls($pdo, $analysisId);

$titlePlain = izb_analysis_normalize_text($analysis['title'] ?? 'Анализ');
$descPlain = trim(strip_tags(izb_analysis_normalize_text($analysis['description'] ?? '')));
$metaDescription = $descPlain !== '' ? mb_substr($descPlain, 0, 160) : 'Видео анализ от Избирател.';
$pageTitle = $titlePlain . ' | Анализи | Избирател';
$canonical = BASE_URL . '/analysis?id=' . $analysisId;
$ogImage = !empty($analysis['thumbnail_url']) ? BASE_URL . $analysis['thumbnail_url'] : BASE_URL . '/assets/images/og_image.jpg';
$formattedDate = !empty($analysis['created_at']) ? date('d.m.Y', strtotime((string)$analysis['created_at'])) : '';
?>
<!DOCTYPE html>
<html lang="bg">
<head>
  <meta charset="UTF-8">
  <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="description" content="<?= htmlspecialchars($metaDescription, ENT_QUOTES, 'UTF-8') ?>">
  <link rel="canonical" href="<?= htmlspecialchars($canonical, ENT_QUOTES, 'UTF-8') ?>">
  <meta name="izb-video-view-csrf" content="<?= htmlspecialchars(izb_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
  <meta property="og:title" content="<?= htmlspecialchars($titlePlain, ENT_QUOTES, 'UTF-8') ?>">
  <meta property="og:description" content="<?= htmlspecialchars($metaDescription, ENT_QUOTES, 'UTF-8') ?>">
  <meta property="og:image" content="<?= htmlspecialchars($ogImage, ENT_QUOTES, 'UTF-8') ?>">
  <meta property="og:url" content="<?= htmlspecialchars($canonical, ENT_QUOTES, 'UTF-8') ?>">
  <meta property="og:type" content="article">
  <meta property="og:locale" content="bg_BG">
  <meta property="og:site_name" content="ИзбирателБГ">
  <link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
  <link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
  <link rel="icon" type="image/png" sizes="16x16" href="/favicon-16x16.png">
  <link rel="manifest" href="/site.webmanifest">
  <link rel="stylesheet" href="assets/vendor/fontawesome/css/all.min.css">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="/assets/css/common.css?v=20260425-nav5" rel="stylesheet"><?= izb_render_redesign_head() ?>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&display=swap" rel="stylesheet">
  <style>
    :root{--ink:#172033;--muted:#64748b;--blue:#2563eb;--surface:#fff;--line:rgba(15,23,42,.10)}
    *{box-sizing:border-box}
    body{font-family:'Inter',sans-serif;margin:0;color:var(--ink);background:linear-gradient(180deg,#edf3f9 0,#f7f9fc 380px,#f3f5f7 100%)}
    a{text-decoration:none;color:inherit}
    .analysis-page{padding:92px 0 72px;position:relative;overflow:hidden}
    .analysis-page:before{content:"";position:absolute;inset:0 0 auto;height:430px;background:radial-gradient(circle at 18% 8%,rgba(37,99,235,.19),transparent 38%),radial-gradient(circle at 83% 15%,rgba(16,185,129,.10),transparent 32%);pointer-events:none}
    .page-inner{position:relative;z-index:1}
    .breadcrumbs-section{padding:0 0 18px}
    .bread-crumbs-wrap{display:flex;align-items:center;gap:12px}
    .back-arrow{width:42px;height:42px;display:inline-flex;align-items:center;justify-content:center;border-radius:14px;background:#fff;border:1px solid var(--line);box-shadow:0 8px 22px rgba(15,23,42,.06)}
    .breadcrumb{margin:0;background:transparent}
    .breadcrumb-item{font-size:.75rem;font-weight:700;color:#64748b}
    .analysis-layout{display:grid;grid-template-columns:minmax(0,1fr) 320px;gap:24px;align-items:start}
    .analysis-main{background:rgba(255,255,255,.94);border:1px solid rgba(255,255,255,.95);border-radius:28px;box-shadow:0 24px 70px rgba(15,23,42,.10);overflow:hidden}
    .analysis-heading{padding:clamp(24px,4vw,42px) clamp(22px,4vw,46px) 26px}
    .meta-row{display:flex;flex-wrap:wrap;gap:.65rem;margin-bottom:1rem}
    .summary-pill{display:inline-flex;align-items:center;gap:.45rem;border:1px solid rgba(37,99,235,.14);background:rgba(37,99,235,.07);border-radius:999px;padding:.48rem .76rem;font-size:.82rem;font-weight:800;color:#1d4ed8}
    h1{font-weight:800;letter-spacing:-.045em;line-height:1.04;font-size:clamp(2.15rem,5vw,4.25rem);margin:0;max-width:980px}
    .lead-text{margin:1rem 0 0;max-width:820px;color:#64748b;font-size:1.02rem;line-height:1.65}
    .video-stage{position:relative;margin:0 clamp(14px,2vw,22px);border-radius:22px;overflow:hidden;background:#080f1c;box-shadow:0 22px 48px rgba(15,23,42,.22);isolation:isolate}
    .video-backdrop,.video-overlay{position:absolute;inset:0;pointer-events:none}
    .video-backdrop{background-position:center;background-repeat:no-repeat;background-size:cover;transform:scale(1.12);filter:blur(30px);opacity:.72}
    .video-overlay{background:linear-gradient(180deg,rgba(2,6,23,.24),rgba(2,6,23,.58))}
    .video-stage video{position:relative;z-index:1;display:block;width:100%;aspect-ratio:16/9;max-height:72vh;object-fit:contain;background:transparent}
    .analysis-copy{padding:32px clamp(22px,4vw,46px) 42px}
    .copy-label{display:flex;align-items:center;gap:.55rem;margin-bottom:14px;color:#334155;font-size:.8rem;font-weight:800;text-transform:uppercase;letter-spacing:.06em}
    .description{font-size:1.04rem;line-height:1.82;color:#475569;white-space:normal}
    .description p:last-child{margin-bottom:0}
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
    @media(max-width:991.98px){.analysis-layout{grid-template-columns:1fr}.side-stack{position:static;grid-template-columns:repeat(2,minmax(0,1fr))}.analysis-page{padding-top:82px}}
    @media(max-width:640px){.analysis-page{padding:74px 0 48px}.analysis-main{border-radius:20px}.analysis-heading{padding:22px 18px 20px}.video-stage{margin:0 8px;border-radius:15px}.analysis-copy{padding:24px 19px 30px}.side-stack{grid-template-columns:1fr}.side-card{border-radius:18px}.breadcrumb-item.active{display:none}h1{font-size:2.25rem}}
  </style>
</head>
<body>
<?= izb_render_main_nav(['mode' => 'light']); ?>

<section class="analysis-page">
  <div class="container page-inner">
    <div class="breadcrumbs-section">
      <div class="bread-crumbs-wrap">
        <a href="/analyses" class="back-arrow" aria-label="Назад към анализи"><i class="fas fa-arrow-left"></i></a>
        <nav aria-label="breadcrumb">
          <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="/">Начало</a></li>
            <li class="breadcrumb-item"><a href="/analyses">Анализи</a></li>
            <li class="breadcrumb-item active" aria-current="page"><?= htmlspecialchars(mb_substr($titlePlain, 0, 44), ENT_QUOTES, 'UTF-8') ?><?= mb_strlen($titlePlain) > 44 ? '…' : '' ?></li>
          </ol>
        </nav>
      </div>
    </div>

    <div class="analysis-layout">
      <main class="analysis-main">
        <header class="analysis-heading">
          <div class="meta-row">
            <span class="summary-pill"><i class="fa-solid fa-chart-line"></i> Видео анализ</span>
            <?php if ($formattedDate !== ''): ?><span class="summary-pill"><i class="fa-regular fa-calendar"></i> <?= htmlspecialchars($formattedDate, ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?>
          </div>
          <h1><?= izb_analysis_h($analysis['title']) ?></h1>
          <?php if ($descPlain !== ''): ?><p class="lead-text"><?= htmlspecialchars(mb_substr($descPlain, 0, 220), ENT_QUOTES, 'UTF-8') ?><?= mb_strlen($descPlain) > 220 ? '…' : '' ?></p><?php endif; ?>
        </header>

        <div class="video-stage">
          <?php if (!empty($analysis['thumbnail_url'])): ?>
            <div class="video-backdrop" style="background-image:url('<?= izb_analysis_h($analysis['thumbnail_url']) ?>');"></div>
            <div class="video-overlay" aria-hidden="true"></div>
          <?php endif; ?>
          <video id="analysis-player" data-track-view="analysis" data-content-id="<?= (int)$analysisId ?>" controls playsinline preload="metadata" controlslist="nodownload noplaybackrate" disablepictureinpicture disableremoteplayback oncontextmenu="return false;" <?php if (!empty($analysis['thumbnail_url'])): ?>poster="<?= izb_analysis_h($analysis['thumbnail_url']) ?>"<?php endif; ?>>
            <source src="<?= izb_analysis_h($analysis['video_url']) ?>" type="video/mp4">
            Вашият браузър не поддържа видео възпроизвеждане.
          </video>
        </div>

        <?php if ($descPlain !== ''): ?>
          <div class="analysis-copy">
            <div class="copy-label"><i class="fa-regular fa-file-lines"></i> За анализа</div>
            <div class="description"><?= nl2br(izb_analysis_h($analysis['description'])) ?></div>
          </div>
        <?php endif; ?>
      </main>

      <aside class="side-stack">
        <div class="side-card">
          <span class="side-kicker">Информация</span>
          <h2>Контекст към анализа</h2>
          <p>Видео съдържанието е достъпно за активни абонати на ИзбирателБГ.</p>
          <div class="info-list">
            <div class="info-item"><i class="fa-regular fa-calendar"></i><div><span>Публикуван</span><strong><?= htmlspecialchars($formattedDate ?: '—', ENT_QUOTES, 'UTF-8') ?></strong></div></div>
            <?php foreach ($analysisPolls as $linkedPoll): ?>
              <div class="info-item"><i class="fa-solid fa-square-poll-vertical"></i><div><span>Свързана анкета #<?= (int)$linkedPoll['id'] ?></span><strong><?= izb_analysis_h(mb_substr($linkedPoll['question'], 0, 100)) ?></strong></div></div>
            <?php endforeach; ?>
          </div>
          <div class="side-actions">
            <?php foreach ($analysisPolls as $linkedPoll): ?><a class="btn btn-primary" href="/poll.php?id=<?= (int)$linkedPoll['id'] ?>"><i class="fa-solid fa-square-poll-vertical me-2"></i>Анкета #<?= (int)$linkedPoll['id'] ?></a><?php endforeach; ?>
            <a class="btn btn-outline-primary" href="/analyses"><i class="fa-solid fa-layer-group me-2"></i>Всички анализи</a>
          </div>
        </div>

        <div class="side-card">
          <span class="side-kicker">Споделяне</span>
          <h2>Изпратете анализа</h2>
          <p>Копирайте адреса и го споделете. Новите потребители ще бъдат насочени към регистрация и абонамент.</p>
          <div class="side-actions">
            <button class="btn btn-outline-primary" type="button" id="copyAnalysisLink"><i class="fa-regular fa-copy me-2"></i>Копирай линка</button>
            <?php if (izb_is_admin()): ?><a class="btn btn-outline-secondary" href="/upload_analysis.php"><i class="fa-solid fa-pen-to-square me-2"></i>Управлявай</a><?php endif; ?>
          </div>
          <p class="share-note mt-3" id="copyAnalysisStatus" aria-live="polite"></p>
        </div>
      </aside>
    </div>
  </div>
</section>

<script src="/assets/js/izb-video-view-tracker.js?v=1" defer></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/bodymovin/5.9.6/lottie.min.js"></script>
<script>
document.getElementById('copyAnalysisLink')?.addEventListener('click', async function(){
  const status = document.getElementById('copyAnalysisStatus');
  try {
    await navigator.clipboard.writeText(window.location.href);
    if (status) status.textContent = 'Линкът е копиран.';
  } catch (error) {
    if (status) status.textContent = 'Копирайте адреса от браузъра.';
  }
});
</script>
<script>
(function(){
  const box = document.getElementById("hamburgerLottie");
  const nav = document.getElementById("navbarNav");
  if (!box || !nav || typeof lottie === "undefined") return;

  const anim = lottie.loadAnimation({
    container: box,
    renderer: "svg",
    loop: false,
    autoplay: false,
    path: "/assets/lottie/hamburger.json"
  });
  anim.setSpeed(2);

  nav.addEventListener("show.bs.collapse", function(){
    anim.setDirection(1);
    anim.play();
  });
  nav.addEventListener("hide.bs.collapse", function(){
    anim.setDirection(-1);
    anim.play();
  });
})();
</script>
<script>
// No download button / right-click save. Video links expire after a few minutes, so when one
// expires mid-video the player quietly asks the site for a fresh link and continues where it was.
(function () {
  var v = document.getElementById('analysis-player');
  if (!v) return;
  var source = v.querySelector('source'), base = source ? source.getAttribute('src') : '', retries = 0;
  v.addEventListener('contextmenu', function (e) { e.preventDefault(); });
  v.addEventListener('error', function () {
    if (!base || retries >= 5) return;
    retries++;
    var t = v.currentTime || 0, playing = !v.paused;
    source.setAttribute('src', base + (base.indexOf('?') < 0 ? '?' : '&') + 'r=' + Date.now());
    v.load();
    v.addEventListener('loadedmetadata', function once() {
      v.removeEventListener('loadedmetadata', once);
      if (t > 0) v.currentTime = t;
      if (playing) v.play().catch(function () {});
    });
  }, true);
  v.addEventListener('playing', function () { retries = 0; });
})();
</script>
</body>
</html>
