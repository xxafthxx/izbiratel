<?php
require_once __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/backend/db_connection.php';
require_once __DIR__ . '/app/nav_helpers.php';
require_once __DIR__ . '/app/analysis_helpers.php';
require_once __DIR__ . '/app/premium_access.php';

$userId = izb_current_user_id();
$canWatch = $userId > 0 && izb_user_has_premium($pdo, $userId);

izb_ensure_analyses_schema($pdo);

$stmt = $pdo->prepare("SELECT a.id, a.poll_id, a.title, a.description, a.thumbnail_url, a.created_at FROM analyses a WHERE a.is_published = 1 ORDER BY a.created_at DESC, a.id DESC");
$stmt->execute();
$analyses = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
$analysisPollsMap = izb_fetch_analysis_polls_map($pdo, array_column($analyses, 'id'));

$pageTitle = 'Анализи | Избирател';
$pageDescription = 'Видео анализи и коментари по актуални обществени теми от Избирател.';
?>
<!DOCTYPE html>
<html lang="bg">
<head>
  <meta charset="UTF-8">
  <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="description" content="<?= htmlspecialchars($pageDescription, ENT_QUOTES, 'UTF-8') ?>">
  <link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
  <link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
  <link rel="icon" type="image/png" sizes="16x16" href="/favicon-16x16.png">
  <link rel="manifest" href="/site.webmanifest">
  <link rel="stylesheet" href="assets/vendor/fontawesome/css/all.min.css">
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
    .analysis-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:22px}
    .analysis-card{position:relative;background:#fff;border:1px solid var(--line);border-radius:24px;overflow:hidden;box-shadow:0 18px 45px rgba(17,24,39,.08);height:100%;display:flex;flex-direction:column;transition:transform .2s ease,box-shadow .2s ease,border-color .2s ease}
    .analysis-card:hover{transform:translateY(-5px);box-shadow:0 28px 68px rgba(17,24,39,.14);border-color:rgba(37,99,235,.22)}
    .premium-analysis-fallback{position:absolute;inset:0;display:grid;place-items:center;color:#fff;background:linear-gradient(135deg,#101f39,#23559a);font-size:3rem}
    .analysis-card:first-child{grid-column:span 2}
    .analysis-card:first-child .video-thumb{aspect-ratio:2/1}
    .video-thumb{position:relative;aspect-ratio:16/9;background:#111827;overflow:hidden}
    .video-thumb:after{content:"";position:absolute;inset:0;background:linear-gradient(180deg,transparent 44%,rgba(2,6,23,.64) 100%);pointer-events:none}
    .video-thumb img,.video-thumb video{width:100%;height:100%;object-fit:cover;display:block;transition:transform .45s ease}
    .analysis-card:hover .video-thumb img,.analysis-card:hover .video-thumb video{transform:scale(1.035)}
    .play-badge{position:absolute;z-index:2;left:16px;bottom:16px;display:inline-flex;align-items:center;gap:.5rem;background:#fff;color:#172033;border-radius:999px;padding:.55rem .84rem;font-weight:800;font-size:.84rem;box-shadow:0 12px 26px rgba(0,0,0,.2)}
    .type-badge{position:absolute;z-index:2;right:14px;top:14px;display:inline-flex;align-items:center;gap:.4rem;padding:.42rem .66rem;border-radius:999px;background:rgba(15,23,42,.74);backdrop-filter:blur(8px);color:#fff;font-size:.72rem;font-weight:800}
    .analysis-body{padding:21px 21px 23px;display:flex;flex-direction:column;gap:11px;flex:1}
    .analysis-title{font-weight:800;font-size:1.16rem;line-height:1.25;margin:0;letter-spacing:-.02em}
    .analysis-card:first-child .analysis-title{font-size:1.42rem}
    .analysis-desc{color:#64748b;font-size:.94rem;line-height:1.6;margin:0}
    .poll-link{display:flex;align-items:flex-start;gap:.5rem;padding:10px 11px;border-radius:12px;background:#f5f8fc;color:#475569;font-size:.78rem;font-weight:700;line-height:1.35}
    .poll-link i{color:#2563eb;margin-top:2px}
    .meta{display:flex;align-items:center;justify-content:space-between;gap:.5rem;color:#64748b;font-weight:700;font-size:.8rem;margin-top:auto;padding-top:6px}
    .meta-arrow{color:#2563eb}
    .empty{background:#fff;border:1px dashed rgba(46,64,87,.22);border-radius:24px;padding:42px;text-align:center;color:#64748b;box-shadow:0 18px 45px rgba(17,24,39,.05)}
    @media(max-width:991.98px){.analysis-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.analysis-card:first-child{grid-column:span 2}.hero{padding-top:112px;min-height:350px}}
    @media(max-width:700px){.hero-layout{align-items:flex-start;flex-direction:column}.hero-stat{min-width:0;width:100%;text-align:left}.analysis-grid{grid-template-columns:1fr;gap:17px}.analysis-card:first-child{grid-column:auto}.analysis-card:first-child .video-thumb{aspect-ratio:16/9}.analysis-card:first-child .analysis-title{font-size:1.18rem}.section{padding:34px 0 54px}.hero{padding:104px 0 46px;min-height:330px;background-position:center top}.analysis-body{padding:18px}.hero h1{font-size:2.7rem}.section-head{align-items:flex-start;flex-direction:column}}
  </style>
</head>
<body class="izb-rd">
<?= izb_render_main_nav(['mode' => 'dark']); ?>

<?= izb_render_page_band([
  'title' => 'Анализи',
  'kicker' => 'Видео коментари и контекст',
  'sub' => 'По-задълбочен поглед към актуалните въпроси, резултатите от обществените анкети и контекста зад тях.',
  'image' => '/assets/images/archive_hero_2.webp',
  'stat' => [count($analyses), 'публикувани анализа'],
  'overlap' => !$canWatch,
]) ?>

<section class="izb-catalog">
  <div class="izb-wrap">
    <?php if (!$canWatch): ?>
      <?= izb_render_subscriber_notice('Анализите са достъпни с абонамент', 'Разгледайте съдържанието и отключете всички анализи с активен абонамент.', '/analyses', $userId > 0) ?>
    <?php endif; ?>
    <div class="izb-head"<?= $canWatch ? ' style="padding-top:64px"' : '' ?>>
      <div>
        <div class="izb-eyebrow">Видео анализи</div>
        <h2 class="izb-h2">Последни видео анализи</h2>
        <p class="izb-lead">Подредени от най-новия към най-стария.</p>
      </div>
      <?php if (izb_is_admin()): ?><a class="btn btn-primary" href="/upload_analysis.php"><i class="fa-solid fa-plus me-2"></i>Качи анализ</a><?php endif; ?>
    </div>
    <?php if (!$analyses): ?>
      <div class="izb-empty">
        <span class="izb-empty-ico"><i class="fa-regular fa-chart-bar" aria-hidden="true"></i></span>
        <h3>Все още няма публикувани анализи.</h3>
        <p>Когато бъдат качени от администратора, ще се появят тук.</p>
      </div>
    <?php else: ?>
      <div class="izb-an-grid">
        <?php foreach ($analyses as $analysisIndex => $item):
          $analysisPath = '/analysis?id=' . (int)$item['id'];
          $url = $canWatch ? $analysisPath : '/subscribe?return_to=' . rawurlencode($analysisPath);
          $date = !empty($item['created_at']) ? date('d.m.Y', strtotime((string)$item['created_at'])) : '';
          $desc = trim(strip_tags(izb_analysis_normalize_text($item['description'] ?? '')));
          if (mb_strlen($desc) > 145) $desc = mb_substr($desc, 0, 145) . '…';
          $itemPolls = $analysisPollsMap[(int)$item['id']] ?? [];
        ?>
          <a class="izb-an<?= $analysisIndex === 0 ? ' feat' : '' ?><?= $canWatch ? '' : ' is-locked' ?>" href="<?= htmlspecialchars($url, ENT_QUOTES, 'UTF-8') ?>" aria-label="<?= $canWatch ? 'Гледай анализа: ' . izb_analysis_h($item['title']) : 'Абонирай се за достъп до анализа: ' . izb_analysis_h($item['title']) ?>">
            <div class="izb-an-thumb">
              <?php if (!$canWatch): ?><span class="lock-badge"><i class="fa-solid fa-lock" aria-hidden="true"></i>Премиум</span><?php endif; ?>
              <?php if (!empty($item['thumbnail_url'])): ?>
                <img src="<?= izb_analysis_h($item['thumbnail_url']) ?>" alt=""<?= $analysisIndex > 0 ? ' loading="lazy"' : '' ?>>
              <?php else: ?>
                <span class="izb-an-fallback" aria-hidden="true"><i class="fa-solid fa-chart-line"></i></span>
              <?php endif; ?>
            </div>
            <div class="izb-an-body">
              <div class="izb-tags"><span class="izb-tag">Анализ</span><?php if (!$canWatch): ?><span class="izb-tag red">Само за абонати</span><?php endif; ?></div>
              <h3><?= izb_analysis_h($item['title']) ?></h3>
              <?php if ($desc !== ''): ?><p><?= htmlspecialchars($desc, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
              <?php foreach ($itemPolls as $itemPoll): ?>
                <div class="izb-an-poll"><i class="fa-solid fa-square-poll-vertical" aria-hidden="true"></i><span><b>#<?= (int)$itemPoll['id'] ?></b> — <?= izb_analysis_h(mb_substr($itemPoll['question'], 0, 95)) ?></span></div>
              <?php endforeach; ?>
              <div class="izb-an-foot">
                <?php if ($date !== ''): ?><span class="izb-date"><i class="fa-regular fa-calendar" aria-hidden="true"></i><?= htmlspecialchars($date, ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?>
                <?php if ($canWatch): ?>
                  <span class="izb-an-go">Гледай анализа <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></span>
                <?php else: ?>
                  <span class="izb-an-lock"><i class="fa-solid fa-lock" aria-hidden="true"></i><span><b><?= $userId > 0 ? 'Изисква абонамент' : 'Заключен анализ' ?></b> – <?= $userId > 0 ? 'Натиснете, за да активирате достъп.' : 'Натиснете за регистрация и абонамент.' ?></span></span>
                <?php endif; ?>
              </div>
            </div>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>

<?= izb_render_site_footer() ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/bodymovin/5.9.6/lottie.min.js"></script>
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
</body>
</html>
