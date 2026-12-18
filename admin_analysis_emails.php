<?php
require_once __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/app/nav_helpers.php';
require_once __DIR__ . '/backend/db_connection.php';
require_once __DIR__ . '/app/analysis_helpers.php';
require_once __DIR__ . '/app/analysis_mail.php';

if (!izb_is_admin()) {
    izb_redirect('/');
}

izb_ensure_analyses_schema($pdo);
izb_ensure_analysis_email_schema($pdo);

$activeSubscriberCount = izb_count_active_analysis_subscribers($pdo);
$stmt = $pdo->query("\n    SELECT a.id, a.title, a.description, a.thumbnail_url, a.video_url, a.is_published, a.created_at,\n           eb.status AS email_status, eb.total_recipients, eb.sent_count, eb.failed_count, eb.updated_at AS email_updated_at\n    FROM analyses a\n    LEFT JOIN analysis_email_batches eb ON eb.analysis_id = a.id\n    ORDER BY a.id DESC\n");
$analyses = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

function izb_analysis_email_status_label(?string $status): string {
    switch ((string)$status) {
        case 'queued': return 'Подготвено';
        case 'sending': return 'Изпраща се';
        case 'done': return 'Изпратено';
        case 'done_with_failures': return 'Приключило с грешки';
        case 'empty': return 'Няма получатели';
        default: return 'Не е изпращано';
    }
}

function izb_analysis_email_status_class(?string $status): string {
    switch ((string)$status) {
        case 'done': return 'status-success';
        case 'done_with_failures': return 'status-warning';
        case 'queued':
        case 'sending': return 'status-info';
        case 'empty': return 'status-muted';
        default: return 'status-neutral';
    }
}
?>
<!DOCTYPE html>
<html lang="bg">
<head>
  <meta charset="UTF-8">
  <title>Имейли за анализи | Избирател</title>
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
  <link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
  <link rel="icon" type="image/png" sizes="16x16" href="/favicon-16x16.png">
  <link rel="manifest" href="/site.webmanifest">
  <link rel="stylesheet" href="/assets/vendor/fontawesome/css/all.min.css">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="/assets/css/common.css?v=20260425-nav5" rel="stylesheet">
  <?= izb_render_redesign_head() ?>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&display=swap" rel="stylesheet">
  <style>
    body{font-family:'Inter',sans-serif;background:#0f0f10;color:#f2f2f2;padding-top:72px;}
    .navbar{position:fixed;top:0;width:100%;z-index:10;}
    .nav-link{opacity:.92;transition:all .15s ease;color:#fff!important}.nav-link:hover{opacity:1}
    .panel{background:#161616;border:1px solid rgba(255,255,255,.10);border-radius:18px;padding:22px;}
    .muted{color:rgba(255,255,255,.68)}
    .summary-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;}
    .summary-card{background:#1b1b1b;border:1px solid rgba(255,255,255,.10);border-radius:14px;padding:16px;}
    .summary-card span{display:block;color:rgba(255,255,255,.64);font-size:.82rem;font-weight:700;text-transform:uppercase;letter-spacing:.04em;}
    .summary-card strong{display:block;font-size:1.8rem;margin-top:4px;}
    .analysis-mail-card{background:#151515;border:1px solid rgba(255,255,255,.10);border-radius:18px;overflow:hidden;}
    .analysis-mail-body{display:grid;grid-template-columns:126px minmax(0,1fr) auto;gap:18px;align-items:center;padding:18px;}
    .media-preview{width:126px;height:78px;border-radius:12px;overflow:hidden;background:#0b0b0c;border:1px solid rgba(255,255,255,.12);}
    .media-preview img,.media-preview video{width:100%;height:100%;object-fit:cover;display:block;}
    .media-placeholder{width:100%;height:100%;display:grid;place-items:center;color:rgba(255,255,255,.42);font-size:1.35rem;}
    .status-pill{display:inline-flex;align-items:center;gap:6px;border-radius:999px;padding:.38rem .68rem;font-size:.78rem;font-weight:800;border:1px solid rgba(255,255,255,.14);}
    .status-success{color:#bbf7d0;background:rgba(34,197,94,.14);border-color:rgba(34,197,94,.28)}
    .status-warning{color:#fde68a;background:rgba(245,158,11,.14);border-color:rgba(245,158,11,.28)}
    .status-info{color:#bfdbfe;background:rgba(59,130,246,.14);border-color:rgba(59,130,246,.28)}
    .status-muted,.status-neutral{color:rgba(255,255,255,.76);background:rgba(255,255,255,.06)}
    .mail-stats{display:flex;gap:8px;flex-wrap:wrap;margin-top:10px;}
    .mail-stat{font-size:.78rem;color:rgba(255,255,255,.72);background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.09);border-radius:999px;padding:.3rem .55rem;}
    .action-stack{display:flex;flex-direction:column;gap:8px;min-width:180px;}
    .btn-soft{border:1px solid rgba(255,255,255,.14);background:rgba(255,255,255,.08);color:#fff;}.btn-soft:hover{background:rgba(255,255,255,.13);color:#fff;}
    .mail-progress-wrap{display:none;border-top:1px solid rgba(255,255,255,.09);padding:14px 18px;background:rgba(255,255,255,.025);}
    .mail-progress{height:10px;background:rgba(255,255,255,.10);border-radius:999px;overflow:hidden;margin-top:8px;}
    .mail-progress-bar{height:100%;width:0;background:#0d6efd;transition:width .2s ease;}
    .notice{border-left:4px solid #0d6efd;background:rgba(13,110,253,.10);padding:14px 16px;border-radius:0 12px 12px 0;}
    @media(max-width:900px){.summary-grid{grid-template-columns:1fr}.analysis-mail-body{grid-template-columns:96px minmax(0,1fr)}.media-preview{width:96px;height:68px}.action-stack{grid-column:1/-1;display:grid;grid-template-columns:1fr 1fr;min-width:0}}
    @media(max-width:560px){.analysis-mail-body{display:block}.media-preview{width:100%;height:170px;margin-bottom:14px}.action-stack{display:flex;margin-top:16px}.summary-card strong{font-size:1.5rem}}
  </style>
</head>
<body>
<?= izb_render_main_nav(['mode' => 'dark']); ?>

<main class="container my-4">
  <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap mb-4">
    <div>
      <h1 class="h3 mb-2">Имейли за анализи</h1>
      <p class="muted mb-0">Изпращането е изцяло ръчно. Публикуването или редактирането на анализ не изпраща имейл.</p>
    </div>
    <a class="btn btn-soft" href="/upload_analysis.php"><i class="fa-solid fa-arrow-left me-2"></i>Управление на анализи</a>
  </div>

  <section class="panel mb-4">
    <div class="notice mb-4"><strong>Как работи:</strong> изберете публикуван анализ и натиснете „Изпрати“. Получателите се запазват към момента на стартиране, а вече изпратените адреси не получават дубликат при продължаване.</div>
    <div class="summary-grid">
      <div class="summary-card"><span>Активни абонати</span><strong><?= (int)$activeSubscriberCount ?></strong></div>
      <div class="summary-card"><span>Всички анализи</span><strong><?= count($analyses) ?></strong></div>
      <div class="summary-card"><span>Публикувани</span><strong><?= count(array_filter($analyses, static fn($a) => (int)($a['is_published'] ?? 0) === 1)) ?></strong></div>
    </div>
  </section>

  <?php if (!$analyses): ?>
    <div class="panel">Все още няма качени анализи.</div>
  <?php else: ?>
    <div class="d-flex flex-column gap-3">
      <?php foreach ($analyses as $analysis):
        $id = (int)$analysis['id'];
        $published = (int)$analysis['is_published'] === 1;
        $status = $analysis['email_status'] !== null ? (string)$analysis['email_status'] : null;
        $total = (int)($analysis['total_recipients'] ?? 0);
        $sent = (int)($analysis['sent_count'] ?? 0);
        $failed = (int)($analysis['failed_count'] ?? 0);
        $description = trim(strip_tags(izb_analysis_normalize_text($analysis['description'] ?? '')));
        if (mb_strlen($description) > 190) $description = mb_substr($description, 0, 190) . '…';
        $canStart = $published && !in_array($status, ['done'], true);
        $retryFailed = $status === 'done_with_failures';
        $buttonLabel = $retryFailed ? 'Повтори неуспешните' : (in_array($status, ['queued','sending'], true) ? 'Продължи изпращането' : 'Изпрати до абонатите');
      ?>
        <article class="analysis-mail-card" data-mail-card="<?= $id ?>">
          <div class="analysis-mail-body">
            <div class="media-preview">
              <?php if (!empty($analysis['thumbnail_url'])): ?>
                <img src="<?= izb_analysis_h($analysis['thumbnail_url']) ?>" alt="">
              <?php elseif (!empty($analysis['video_url'])): ?>
                <video src="<?= izb_analysis_h($analysis['video_url']) ?>" muted preload="metadata" playsinline></video>
              <?php else: ?>
                <div class="media-placeholder"><i class="fa-solid fa-chart-line"></i></div>
              <?php endif; ?>
            </div>
            <div>
              <div class="d-flex align-items-center gap-2 flex-wrap mb-2">
                <span class="status-pill <?= htmlspecialchars(izb_analysis_email_status_class($status), ENT_QUOTES, 'UTF-8') ?>" data-status-pill><?= htmlspecialchars(izb_analysis_email_status_label($status), ENT_QUOTES, 'UTF-8') ?></span>
                <span class="status-pill <?= $published ? 'status-success' : 'status-muted' ?>"><?= $published ? 'Публикуван' : 'Скрит' ?></span>
              </div>
              <h2 class="h5 mb-1">#<?= $id ?> — <?= izb_analysis_h($analysis['title']) ?></h2>
              <?php if ($description !== ''): ?><p class="muted small mb-0"><?= htmlspecialchars($description, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
              <div class="mail-stats">
                <span class="mail-stat">Получатели: <strong data-total><?= $total ?></strong></span>
                <span class="mail-stat">Изпратени: <strong data-sent><?= $sent ?></strong></span>
                <span class="mail-stat">Неуспешни: <strong data-failed><?= $failed ?></strong></span>
              </div>
            </div>
            <div class="action-stack">
              <a class="btn btn-soft" href="/analysis?id=<?= $id ?>" target="_blank"><i class="fa-solid fa-eye me-2"></i>Преглед</a>
              <?php if (!$published): ?>
                <button class="btn btn-secondary" type="button" disabled title="Първо публикувайте анализа"><i class="fa-solid fa-lock me-2"></i>Анализът е скрит</button>
              <?php elseif ($status === 'done'): ?>
                <button class="btn btn-success" type="button" disabled><i class="fa-solid fa-check me-2"></i>Изпратено</button>
              <?php else: ?>
                <button class="btn btn-primary" type="button" data-send-analysis-email="<?= $id ?>" data-retry-failed="<?= $retryFailed ? '1' : '0' ?>"><i class="fa-solid fa-paper-plane me-2"></i><?= htmlspecialchars($buttonLabel, ENT_QUOTES, 'UTF-8') ?></button>
              <?php endif; ?>
            </div>
          </div>
          <div class="mail-progress-wrap" data-progress-wrap>
            <div class="d-flex justify-content-between gap-3 small"><strong data-progress-label>Подготвяне…</strong><span data-progress-numbers></span></div>
            <div class="mail-progress"><div class="mail-progress-bar" data-progress-bar></div></div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
const csrfToken = <?= json_encode(izb_csrf_token(), JSON_UNESCAPED_UNICODE) ?>;
const activeSubscriberCount = <?= (int)$activeSubscriberCount ?>;

async function parseJson(response) {
  const text = await response.text();
  try { return JSON.parse(text); } catch (error) { throw new Error('Сървърът върна невалиден отговор.'); }
}

function setProgress(card, mail) {
  const wrap = card.querySelector('[data-progress-wrap]');
  const label = card.querySelector('[data-progress-label]');
  const numbers = card.querySelector('[data-progress-numbers]');
  const bar = card.querySelector('[data-progress-bar]');
  const total = Number(mail.total_recipients || 0);
  const sent = Number(mail.total_sent ?? mail.sent ?? 0);
  const failed = Number(mail.hard_failed ?? mail.failed ?? 0);
  const remaining = Number(mail.remaining || 0);
  const processed = Math.max(0, total - remaining);
  const percent = total > 0 ? Math.min(100, Math.round((processed / total) * 100)) : 0;

  wrap.style.display = 'block';
  label.textContent = remaining > 0 ? 'Изпращане към активните абонати…' : (total > 0 ? 'Изпращането приключи.' : 'Няма активни абонати за уведомяване.');
  numbers.textContent = total > 0 ? `${sent} от ${total} изпратени${failed ? ` · ${failed} неуспешни` : ''}` : '';
  bar.style.width = `${percent}%`;
  card.querySelector('[data-total]').textContent = total;
  card.querySelector('[data-sent]').textContent = sent;
  card.querySelector('[data-failed]').textContent = failed;
}

async function processAnalysisEmails(button) {
  const analysisId = button.getAttribute('data-send-analysis-email');
  const retryFailed = button.getAttribute('data-retry-failed') === '1';
  const card = button.closest('[data-mail-card]');
  const originalHtml = button.innerHTML;
  const confirmation = retryFailed
    ? 'Да бъдат ли повторени само неуспешните имейли за този анализ?'
    : `Да бъде ли изпратен този анализ до активните абонати (${activeSubscriberCount} в момента)?`;
  if (!window.confirm(confirmation)) return;

  button.disabled = true;
  button.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-2"></i>Изпращане…';
  let firstRequest = true;

  try {
    while (true) {
      const formData = new FormData();
      formData.append('csrf_token', csrfToken);
      formData.append('analysis_id', analysisId);
      if (firstRequest && retryFailed) formData.append('retry_failed', '1');

      const response = await fetch('/backend/process_analysis_emails.php', {method: 'POST', body: formData});
      const payload = await parseJson(response);
      if (!response.ok || !payload.success) throw new Error(payload.message || 'Грешка при изпращането.');

      const mail = payload.mail || {};
      setProgress(card, mail);
      firstRequest = false;
      if (Number(mail.remaining || 0) <= 0) break;
      await new Promise(resolve => setTimeout(resolve, 140));
    }

    button.innerHTML = '<i class="fa-solid fa-check me-2"></i>Приключено';
    setTimeout(() => window.location.reload(), 900);
  } catch (error) {
    button.disabled = false;
    button.innerHTML = originalHtml;
    const wrap = card.querySelector('[data-progress-wrap]');
    const label = card.querySelector('[data-progress-label]');
    wrap.style.display = 'block';
    label.textContent = error.message || 'Изпращането беше прекъснато. Можете да го продължите от същия бутон.';
  }
}

document.querySelectorAll('[data-send-analysis-email]').forEach(button => {
  button.addEventListener('click', () => processAnalysisEmails(button));
});
</script>
</body>
</html>
