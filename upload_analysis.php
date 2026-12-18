<?php
require_once __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/app/nav_helpers.php';
require_once __DIR__ . '/backend/db_connection.php';
require_once __DIR__ . '/app/analysis_helpers.php';
require_once __DIR__ . '/app/analysis_video.php';
require_once __DIR__ . '/app/video_views.php';

if (!izb_is_admin()) {
    izb_redirect('/');
}

izb_ensure_analyses_schema($pdo);
izb_analysis_video_schema($pdo);
$stmt = $pdo->query("SELECT * FROM analyses ORDER BY id DESC");
$analyses = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
$analysisViewCounts = izb_video_views_counts($pdo, 'analysis');
$analysisPollsMap = izb_fetch_analysis_polls_map($pdo, array_column($analyses, 'id'));
$pollStmt = $pdo->query("SELECT id, question, created_at, archived FROM polls ORDER BY created_at DESC, id DESC LIMIT 250");
$pollOptions = $pollStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

function izb_render_poll_picker(array $pollOptions, array $selectedPollIds = [], string $pickerId = 'poll-picker'): string {
    $selectedLookup = array_fill_keys(array_map('intval', $selectedPollIds), true);
    ob_start();
    ?>
    <div class="poll-picker" data-poll-picker>
      <div class="poll-picker-head">
        <label class="visually-hidden" for="<?= htmlspecialchars($pickerId, ENT_QUOTES, 'UTF-8') ?>-search">Търсене на анкета</label>
        <div class="poll-search-wrap">
          <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
          <input type="search" class="form-control poll-picker-search" id="<?= htmlspecialchars($pickerId, ENT_QUOTES, 'UTF-8') ?>-search" placeholder="Търсене по номер или въпрос…" autocomplete="off" data-poll-search>
        </div>
        <div class="poll-picker-actions">
          <button type="button" class="btn btn-soft btn-sm" data-poll-select-visible><i class="fa-solid fa-check-double me-1"></i>Избери видимите</button>
          <button type="button" class="btn btn-soft btn-sm" data-poll-clear><i class="fa-solid fa-xmark me-1"></i>Изчисти</button>
          <span class="poll-selected-count" aria-live="polite" data-poll-count>Избрани: 0</span>
        </div>
      </div>
      <div class="poll-option-list" role="group" aria-label="Избор на свързани анкети">
        <?php foreach ($pollOptions as $pollOption):
          $pollId = (int)($pollOption['id'] ?? 0);
          $question = izb_analysis_normalize_text($pollOption['question'] ?? '');
          $isArchived = (string)($pollOption['archived'] ?? 'no') === 'yes';
          $checkboxId = $pickerId . '-poll-' . $pollId;
        ?>
          <label class="poll-option" for="<?= htmlspecialchars($checkboxId, ENT_QUOTES, 'UTF-8') ?>" data-poll-option>
            <input class="form-check-input" type="checkbox" id="<?= htmlspecialchars($checkboxId, ENT_QUOTES, 'UTF-8') ?>" name="poll_ids[]" value="<?= $pollId ?>" <?= isset($selectedLookup[$pollId]) ? 'checked' : '' ?>>
            <span class="poll-option-copy">
              <span class="poll-option-title"><strong>#<?= $pollId ?></strong> — <?= htmlspecialchars(mb_substr($question, 0, 180), ENT_QUOTES, 'UTF-8') ?></span>
              <?php if ($isArchived): ?><span class="poll-archived-badge">Архивирана</span><?php endif; ?>
            </span>
          </label>
        <?php endforeach; ?>
        <div class="poll-empty muted" data-poll-empty hidden>Няма анкети, които отговарят на търсенето.</div>
      </div>
    </div>
    <?php
    return (string)ob_get_clean();
}
?>
<!DOCTYPE html>
<html lang="bg">
<head>
  <meta charset="UTF-8">
  <title>Качи Анализ | Избирател</title>
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
  <link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
  <link rel="icon" type="image/png" sizes="16x16" href="/favicon-16x16.png">
  <link rel="manifest" href="/site.webmanifest">
  <link rel="stylesheet" href="assets/vendor/fontawesome/css/all.min.css">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="/assets/css/common.css?v=20260425-nav5" rel="stylesheet"><?= izb_render_redesign_head() ?>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&display=swap" rel="stylesheet">
  <style>
    body{font-family:'Inter',sans-serif;background:#0f0f10;color:#f2f2f2;padding-top:72px;}
    .navbar{position:fixed;top:0;width:100%;z-index:10;}
    .nav-link{opacity:.92;transition:all .15s ease;color:#fff!important}.nav-link:hover{opacity:1}
    .panel{background:#161616;border:1px solid rgba(255,255,255,.10);border-radius:16px;padding:20px;}
    .muted{color:rgba(255,255,255,.72)}
    .form-label{color:rgba(255,255,255,.92);font-weight:700;}
    .form-control,textarea{background:#1f1f1f!important;border:1px solid rgba(255,255,255,.12)!important;color:rgba(255,255,255,.94)!important;}
    .form-control::placeholder,textarea::placeholder{color:rgba(255,255,255,.62)!important;opacity:1;}
    .btn-soft{border:1px solid rgba(255,255,255,.14);background:rgba(255,255,255,.08);color:rgba(255,255,255,.94);}
    .btn-soft:hover{border-color:rgba(255,255,255,.24);background:rgba(255,255,255,.12);color:#fff;}
    .progress{height:14px;border-radius:999px;overflow:hidden;background:rgba(255,255,255,.10)}
    .analysis-card{background:#151515;border:1px solid rgba(255,255,255,.10);border-radius:16px;overflow:hidden;color:seashell;}
    .analysis-card .card-header{background:transparent;border-bottom:1px solid rgba(255,255,255,.10)}
    .thumb{width:112px;height:64px;border-radius:10px;overflow:hidden;border:1px solid rgba(255,255,255,.16);background:#0f0f10;flex:0 0 auto;}
    .thumb img,.thumb video{width:100%;height:100%;object-fit:cover;display:block;}
    .toast-box{position:fixed;right:20px;bottom:20px;z-index:2000;min-width:280px;max-width:360px;}
    .badge-state{font-size:.78rem;border-radius:999px;padding:.34rem .58rem;border:1px solid rgba(255,255,255,.16);background:rgba(255,255,255,.08)}
    .poll-picker{border:1px solid rgba(255,255,255,.14);border-radius:14px;background:#1b1b1b;overflow:hidden;}
    .poll-picker-head{padding:12px;border-bottom:1px solid rgba(255,255,255,.10);background:#181818;}
    .poll-search-wrap{position:relative;}
    .poll-search-wrap>i{position:absolute;left:14px;top:50%;transform:translateY(-50%);color:rgba(255,255,255,.58);pointer-events:none;z-index:1;}
    .poll-picker-search{padding-left:40px!important;min-height:46px;font-size:16px;}
    .poll-picker-actions{display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-top:10px;}
    .poll-selected-count{margin-left:auto;font-size:.86rem;font-weight:800;color:#d9f99d;background:rgba(101,163,13,.14);border:1px solid rgba(163,230,53,.24);border-radius:999px;padding:.38rem .68rem;white-space:nowrap;}
    .poll-option-list{max-height:360px;overflow-y:auto;overscroll-behavior:contain;scrollbar-width:thin;}
    .poll-option{display:flex;align-items:flex-start;gap:12px;min-height:54px;padding:12px 14px;margin:0;border-bottom:1px solid rgba(255,255,255,.08);cursor:pointer;touch-action:manipulation;transition:background .15s ease,border-color .15s ease;}
    .poll-option:last-of-type{border-bottom:0;}
    .poll-option:hover{background:rgba(255,255,255,.05);}
    .poll-option:has(input:checked){background:rgba(25,135,84,.16);box-shadow:inset 4px 0 0 #36c275;}
    .poll-option input{width:22px;height:22px;min-width:22px;margin:1px 0 0;cursor:pointer;}
    .poll-option-copy{display:flex;align-items:flex-start;justify-content:space-between;gap:10px;width:100%;min-width:0;}
    .poll-option-title{font-size:.94rem;line-height:1.42;color:rgba(255,255,255,.93);overflow-wrap:anywhere;}
    .poll-archived-badge{flex:0 0 auto;font-size:.72rem;font-weight:800;color:#fef3c7;background:rgba(217,119,6,.18);border:1px solid rgba(245,158,11,.28);border-radius:999px;padding:.25rem .48rem;}
    .poll-empty{padding:20px;text-align:center;}
    @media(max-width:768px){
      .card-header .actions{width:100%;}.card-header .actions .btn{flex:1 1 auto}.thumb{width:96px;height:58px}
      .poll-option-list{max-height:52vh;}
      .poll-picker-actions .btn{flex:1 1 calc(50% - 4px);min-height:42px;}
      .poll-selected-count{width:100%;margin-left:0;text-align:center;}
      .poll-option{padding:13px 12px;min-height:58px;}
      .poll-option-copy{display:block;}
      .poll-archived-badge{display:inline-block;margin-top:6px;}
    }
  </style>
</head>
<body>
<?= izb_render_main_nav(['mode' => 'dark']); ?>

<div class="container my-4">
  <div class="panel mb-4">
    <h1 class="h4 mb-1">Качи анализ</h1>
    <div class="muted">Създава и управлява видео анализите. Имейл уведомяванията се изпращат ръчно от отделния администраторски панел.</div>
    <div class="mt-3 d-flex flex-wrap gap-2"><a class="btn btn-soft btn-sm" href="/admin_analysis_emails.php"><i class="fa-solid fa-envelope me-2"></i>Имейли за анализи</a><a class="btn btn-soft btn-sm" href="/admin_video_stats"><i class="fa-solid fa-chart-column me-2"></i>Статистика гледания</a></div>
    <hr style="border-color:rgba(255,255,255,.12)">

    <form id="analysisForm" enctype="multipart/form-data">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(izb_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
      <div class="row g-3">
        <div class="col-12">
          <label class="form-label" for="title">Заглавие</label>
          <input type="text" class="form-control" id="title" name="title" maxlength="255" placeholder="Напр. Анализ на резултатите от..." required>
        </div>
        <div class="col-12">
          <label class="form-label" for="description">Текст/описание</label>
          <textarea class="form-control" id="description" name="description" rows="5" placeholder="Кратко описание, контекст или бележки към анализа..."></textarea>
        </div>
        <div class="col-12">
          <label class="form-label">Свързани анкети</label>
          <?= izb_render_poll_picker($pollOptions, [], 'create-analysis') ?>
          <div class="muted small mt-2">Докоснете всяка анкета, която искате да свържете. Анализът ще се показва под всяка избрана активна анкета.</div>
        </div>
        <div class="col-md-6">
          <label class="form-label" for="video">Видео файл</label>
          <input type="file" class="form-control" id="video" name="video" accept="video/mp4,video/webm,video/ogg,video/quicktime" required>
          <div class="muted small mt-1">MP4/WEBM/OGV/MOV до 250 MB. Хостингът трябва да позволява големи upload-и.</div>
        </div>
        <div class="col-md-6">
          <label class="form-label" for="thumbnail">Thumbnail изображение (по избор)</label>
          <input type="file" class="form-control" id="thumbnail" name="thumbnail" accept="image/*">
          <div class="muted small mt-1">Ако не качите thumbnail, картата ще използва самото видео като preview.</div>
        </div>
        <div class="col-12">
          <label class="d-inline-flex align-items-center gap-2">
            <input type="checkbox" name="is_published" value="1" checked>
            <span class="fw-semibold">Публикуван</span>
          </label>
        </div>
        <div class="col-12" id="uploadBox" style="display:none;">
          <div class="d-flex justify-content-between mb-2"><div class="fw-semibold">Качване…</div><div id="progressText">0%</div></div>
          <div class="progress"><div class="progress-bar" id="progressBar" role="progressbar" style="width:0%"></div></div>
        </div>
        <div class="col-12 d-flex gap-2 flex-wrap">
          <button type="submit" class="btn btn-success fw-semibold"><i class="fa-solid fa-cloud-arrow-up me-2"></i>Публикувай анализ</button>
          <button type="reset" class="btn btn-soft fw-semibold">Изчисти</button>
        </div>
        <div class="col-12"><div id="result" style="display:none;"></div></div>
      </div>
    </form>
  </div>

  <?php $pendingVideos = count(array_filter($analyses, static fn($a) => !empty($a['video_file']) && in_array($a['video_state'] ?? '', ['failed', 'processing'], true))); ?>
  <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap mb-3">
    <h2 class="h5 mb-0">Качени анализи</h2>
    <?php if ($pendingVideos > 0): ?>
      <button class="btn btn-warning fw-semibold" type="button" data-reconvert-all title="Пуска отново конвертирането на всички видеа с неуспешна или чакаща компресия">
        <i class="fa-solid fa-rotate me-2"></i>Конвертирай чакащите видеа (<?= $pendingVideos ?>)
      </button>
    <?php endif; ?>
  </div>
  <?php if (!$analyses): ?>
    <div class="panel">Няма качени анализи.</div>
  <?php else: ?>
    <div class="d-flex flex-column gap-3">
      <?php foreach ($analyses as $item):
        $desc = izb_analysis_normalize_text($item['description'] ?? '');
        $itemPolls = $analysisPollsMap[(int)$item['id']] ?? [];
        $selectedPollIds = array_map(static fn($poll) => (int)$poll['id'], $itemPolls);
        $viewStats = izb_video_views_for($analysisViewCounts, (int)$item['id']);
      ?>
        <div class="card analysis-card" data-analysis-card="<?= (int)$item['id'] ?>">
          <div class="card-header py-3 px-3 d-flex justify-content-between align-items-start gap-3 flex-wrap">
            <div class="d-flex align-items-start gap-3">
              <div class="thumb">
                <?php if (!empty($item['thumbnail_url'])): ?>
                  <img src="<?= izb_analysis_h($item['thumbnail_url']) ?>" alt="">
                <?php elseif (!empty($item['video_url'])): ?>
                  <video src="<?= izb_analysis_h($item['video_url']) ?>" muted preload="metadata" playsinline></video>
                <?php endif; ?>
              </div>
              <div>
                <div class="h6 mb-1">#<?= (int)$item['id'] ?> — <?= izb_analysis_h($item['title']) ?></div>
                <div class="muted small">Създаден: <?= htmlspecialchars($item['created_at'] ?? '', ENT_QUOTES, 'UTF-8') ?></div>
                <div class="muted small mt-1"><i class="fa-regular fa-eye me-1"></i><strong><?= number_format($viewStats['viewers'], 0, '.', ' ') ?> уникални зрители</strong> · <?= number_format($viewStats['views'], 0, '.', ' ') ?> гледания</div>
                <div class="muted small"><?= izb_analysis_h(izb_analysis_video_label($item)) ?><?php if (!empty($item['video_error'])): ?> — <span class="text-danger"><?= izb_analysis_h($item['video_error']) ?></span><?php endif; ?></div>
                <div class="mt-2 d-flex gap-2 flex-wrap"><span class="badge-state"><?= (int)$item['is_published'] === 1 ? 'Публикуван' : 'Скрит' ?></span><?php foreach ($itemPolls as $itemPoll): ?><span class="badge-state">Анкета #<?= (int)$itemPoll['id'] ?></span><?php endforeach; ?></div>
                <?php if ($itemPolls): ?><div class="muted small mt-2"><?php foreach ($itemPolls as $index => $itemPoll): ?><?= $index > 0 ? '<br>' : '' ?><?= izb_analysis_h($itemPoll['question']) ?><?php endforeach; ?></div><?php endif; ?>
              </div>
            </div>
            <div class="actions d-flex gap-2 flex-wrap">
              <a class="btn btn-soft" href="/analysis?id=<?= (int)$item['id'] ?>" target="_blank"><i class="fa-solid fa-arrow-up-right-from-square me-2"></i>Преглед</a>
              <button class="btn btn-soft" type="button" data-bs-toggle="collapse" data-bs-target="#editAnalysis-<?= (int)$item['id'] ?>"><i class="fa-solid fa-pen-to-square me-2"></i>Редакция</button>
              <?php if (!empty($item['video_file'])): ?>
                <button class="btn <?= in_array($item['video_state'] ?? '', ['failed', 'processing'], true) ? 'btn-warning' : 'btn-soft' ?>" type="button" data-reconvert-analysis="<?= (int)$item['id'] ?>" title="Конвертира видеото отново (H.264 720p)"><i class="fa-solid fa-rotate me-2"></i>Конвертирай</button>
              <?php endif; ?>
              <button class="btn btn-danger" type="button" data-delete-analysis="<?= (int)$item['id'] ?>"><i class="fa-solid fa-trash me-2"></i>Изтрий</button>
            </div>
          </div>
          <div class="collapse" id="editAnalysis-<?= (int)$item['id'] ?>">
            <div class="card-body p-3">
              <form class="editAnalysisForm" data-edit-analysis="<?= (int)$item['id'] ?>" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(izb_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                <div class="row g-3">
                  <div class="col-12">
                    <label class="form-label">Заглавие</label>
                    <input type="text" name="title" class="form-control" value="<?= izb_analysis_h($item['title']) ?>" required>
                  </div>
                  <div class="col-12">
                    <label class="form-label">Описание</label>
                    <textarea name="description" class="form-control" rows="4"><?= htmlspecialchars($desc, ENT_QUOTES, 'UTF-8') ?></textarea>
                  </div>
                  <div class="col-12">
                    <label class="form-label">Свързани анкети</label>
                    <?= izb_render_poll_picker($pollOptions, $selectedPollIds, 'edit-analysis-' . (int)$item['id']) ?>
                    <div class="muted small mt-2">Докоснете анкета, за да я добавите или премахнете от анализа.</div>
                  </div>
                  <div class="col-md-6">
                    <label class="form-label">Смени видео (по избор)</label>
                    <input type="file" name="video" class="form-control" accept="video/mp4,video/webm,video/ogg,video/quicktime">
                  </div>
                  <div class="col-md-6">
                    <label class="form-label">Смени thumbnail (по избор)</label>
                    <input type="file" name="thumbnail" class="form-control" accept="image/*">
                  </div>
                  <div class="col-12">
                    <label class="d-inline-flex align-items-center gap-2">
                      <input type="checkbox" name="is_published" value="1" <?= (int)$item['is_published'] === 1 ? 'checked' : '' ?>>
                      <span class="fw-semibold">Публикуван</span>
                    </label>
                  </div>
                  <div class="col-12 d-flex gap-2 flex-wrap">
                    <button type="submit" class="btn btn-success"><i class="fa-solid fa-floppy-disk me-2"></i>Запази</button>
                    <button type="button" class="btn btn-soft" data-bs-toggle="collapse" data-bs-target="#editAnalysis-<?= (int)$item['id'] ?>">Затвори</button>
                  </div>
                </div>
              </form>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<div class="toast-box" id="toastBox"></div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
const API = '/backend/manage_analyses_api.php';
function escapeHtml(str){return String(str).replace(/[&<>"']/g,s=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[s]));}
function toast(message,type='success'){
  const box=document.getElementById('toastBox');
  const id='t'+Math.random().toString(16).slice(2);
  const bg=type==='success'?'rgba(40,167,69,.95)':type==='error'?'rgba(220,53,69,.95)':'rgba(13,110,253,.95)';
  const el=document.createElement('div');
  el.id=id; el.style.background=bg; el.style.border='1px solid rgba(255,255,255,.12)'; el.style.borderRadius='14px'; el.style.padding='12px 14px'; el.style.marginTop='10px'; el.style.boxShadow='0 10px 30px rgba(0,0,0,.35)';
  el.innerHTML=`<div style="display:flex;justify-content:space-between;gap:10px;align-items:flex-start;"><div style="font-weight:700;">${escapeHtml(message)}</div><button type="button" style="background:transparent;border:none;color:#fff;font-size:18px;line-height:1;" onclick="document.getElementById('${id}')?.remove()">×</button></div>`;
  box.appendChild(el); setTimeout(()=>document.getElementById(id)?.remove(),5200);
}
async function safeJson(res){const txt=await res.text();try{return{ok:true,data:JSON.parse(txt),raw:txt};}catch(e){return{ok:false,data:null,raw:txt};}}

function initializePollPicker(picker){
  const search=picker.querySelector('[data-poll-search]');
  const options=[...picker.querySelectorAll('[data-poll-option]')];
  const checkboxes=options.map(option=>option.querySelector('input[type="checkbox"][name="poll_ids[]"]')).filter(Boolean);
  const count=picker.querySelector('[data-poll-count]');
  const empty=picker.querySelector('[data-poll-empty]');
  const updateCount=()=>{const selected=checkboxes.filter(box=>box.checked).length;if(count)count.textContent=`Избрани: ${selected}`;};
  const applySearch=()=>{
    const query=(search?.value||'').trim().toLocaleLowerCase('bg-BG');
    let visible=0;
    for(const option of options){
      const matches=!query||option.textContent.toLocaleLowerCase('bg-BG').includes(query);
      option.hidden=!matches;
      if(matches)visible++;
    }
    if(empty)empty.hidden=visible!==0;
  };
  search?.addEventListener('input',applySearch);
  for(const checkbox of checkboxes)checkbox.addEventListener('change',updateCount);
  picker.querySelector('[data-poll-select-visible]')?.addEventListener('click',()=>{
    for(const option of options){
      const checkbox=option.querySelector('input[type="checkbox"]');
      if(!option.hidden&&checkbox&&!checkbox.disabled)checkbox.checked=true;
    }
    updateCount();
  });
  picker.querySelector('[data-poll-clear]')?.addEventListener('click',()=>{
    for(const checkbox of checkboxes)checkbox.checked=false;
    updateCount();
  });
  const form=picker.closest('form');
  form?.addEventListener('reset',()=>setTimeout(()=>{if(search)search.value='';applySearch();updateCount();},0));
  applySearch();
  updateCount();
}
for(const picker of document.querySelectorAll('[data-poll-picker]'))initializePollPicker(picker);

const form=document.getElementById('analysisForm');
const uploadBox=document.getElementById('uploadBox');
const progressBar=document.getElementById('progressBar');
const progressText=document.getElementById('progressText');
const result=document.getElementById('result');

form?.addEventListener('submit', function(e){
  e.preventDefault();
  result.style.display='none'; uploadBox.style.display='block'; progressBar.style.width='0%'; progressText.textContent='0%';
  const xhr=new XMLHttpRequest();
  xhr.open('POST','/backend/upload_analysis.php',true);
  xhr.upload.onprogress=function(evt){ if(evt.lengthComputable){ const percent=Math.round((evt.loaded/evt.total)*100); progressBar.style.width=percent+'%'; progressText.textContent=percent+'%'; } };
  xhr.onreadystatechange=function(){
    if(xhr.readyState!==4)return; uploadBox.style.display='none';
    let res=null; try{res=JSON.parse(xhr.responseText);}catch(e){}
    if(xhr.status>=200&&xhr.status<300&&res&&res.success){
      result.style.display='block'; result.className='alert alert-success'; result.innerHTML=escapeHtml(res.message||'Успешно качено.')+(res.url?` <a href="${escapeHtml(res.url)}" class="alert-link" target="_blank">Преглед</a>`:'');
      setTimeout(()=>location.reload(),900);
    }else{
      result.style.display='block'; result.className='alert alert-danger'; result.textContent=(res&&res.message)?res.message:'Грешка при качване.';
    }
  };
  xhr.send(new FormData(form));
});

for (const editForm of document.querySelectorAll('.editAnalysisForm')) {
  editForm.addEventListener('submit', async (e) => {
    e.preventDefault();
    const id = editForm.getAttribute('data-edit-analysis');
    try {
      const res = await fetch(`${API}?action=update&id=${encodeURIComponent(id)}`, { method:'POST', body:new FormData(editForm) });
      const parsed = await safeJson(res);
      if (!parsed.ok) return toast('Сървърът върна невалиден отговор: ' + parsed.raw.slice(0,180), 'error');
      if (!parsed.data.success) return toast(parsed.data.message || 'Грешка', 'error');
      toast(parsed.data.message || 'Запазено.', 'success');
      setTimeout(()=>location.reload(),700);
    } catch(err) { toast('Грешка при заявката.', 'error'); }
  });
}

async function reconvert(btn, id){
  const fd = new FormData();
  fd.append('csrf_token', <?= json_encode(izb_csrf_token()) ?>);
  const label = btn.innerHTML;
  btn.disabled = true;
  btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Пускане…';
  try {
    const res = await fetch(`${API}?action=reconvert${id ? '&id=' + encodeURIComponent(id) : ''}`, { method:'POST', body:fd });
    const parsed = await safeJson(res);
    if (!parsed.ok) { toast('Сървърът върна невалиден отговор: ' + parsed.raw.slice(0,180), 'error'); }
    else if (!parsed.data.success) { toast(parsed.data.message || 'Грешка', 'error'); }
    else { toast(parsed.data.message || 'Пуснато.', 'success'); setTimeout(()=>location.reload(), 3500); return; }
  } catch(err) { toast('Грешка при заявката.', 'error'); }
  btn.disabled = false; btn.innerHTML = label;
}
document.querySelector('[data-reconvert-all]')?.addEventListener('click', (e) => {
  if (!confirm('Да се пусне ли конвертирането на всички видеа с неуспешна или чакаща компресия?')) return;
  reconvert(e.currentTarget, null);
});
for (const btn of document.querySelectorAll('[data-reconvert-analysis]')) {
  btn.addEventListener('click', () => {
    if (!confirm('Да се конвертира ли видеото на този анализ отново?')) return;
    reconvert(btn, btn.getAttribute('data-reconvert-analysis'));
  });
}

for (const btn of document.querySelectorAll('[data-delete-analysis]')) {
  btn.addEventListener('click', async () => {
    const id = btn.getAttribute('data-delete-analysis');
    if (!confirm('Сигурни ли сте, че искате да изтриете този анализ?')) return;
    const fd = new FormData();
    fd.append('csrf_token', <?= json_encode(izb_csrf_token()) ?>);
    try {
      const res = await fetch(`${API}?action=delete&id=${encodeURIComponent(id)}`, { method:'POST', body:fd });
      const parsed = await safeJson(res);
      if (!parsed.ok) return toast('Сървърът върна невалиден отговор: ' + parsed.raw.slice(0,180), 'error');
      if (!parsed.data.success) return toast(parsed.data.message || 'Грешка', 'error');
      document.querySelector(`[data-analysis-card="${id}"]`)?.remove();
      toast(parsed.data.message || 'Изтрито.', 'success');
    } catch(err) { toast('Грешка при заявката.', 'error'); }
  });
}
</script>
</body>
</html>
