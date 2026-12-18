<?php
require_once __DIR__ . '/app/nav_helpers.php';
require_once __DIR__ . '/backend/db_connection.php';

if (!izb_is_admin()) {
    izb_redirect('/');
}

$stmt = $pdo->query("SELECT id, question, description, image_url, created_at, total_votes FROM polls ORDER BY id DESC");
$polls = $stmt->fetchAll(PDO::FETCH_ASSOC);


// Helper: decode legacy double-encoded entities from old rows (e.g. &amp;#039;) then escape for safe HTML output
function esc_poll_text($s): string {
    $s = $s ?? '';
    $decoded = html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return htmlspecialchars($decoded, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

?>
<!DOCTYPE html>
<html lang="bg">
<head>
  <meta charset="UTF-8" />
  <title>Управлявай Въпроси | ИзбирателБГ</title>
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
<link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
<link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
<link rel="icon" type="image/png" sizes="16x16" href="/favicon-16x16.png">
<link rel="manifest" href="/site.webmanifest">

  <link rel="stylesheet" href="assets/vendor/fontawesome/css/all.min.css">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
<link href="/assets/css/common.css?v=20260425-nav5" rel="stylesheet"><?= izb_render_redesign_head() ?>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;700&display=swap" rel="stylesheet" />

  <style>
    body { font-family:'Inter',sans-serif; background:#0f0f10; color:#f2f2f2; padding-top:72px; }
    .navbar{ position:fixed; top:0; width:100%; z-index:10; }
    .navbar-dark-mode{ backdrop-filter: blur(5px); -webkit-backdrop-filter: blur(5px);
      background-color: rgba(0,0,0,0.4); border-bottom:1px solid rgba(255,255,255,0.1); }
    .nav-link{ opacity:0.92; transition:all .15s ease; color:#fff !important; }
    .nav-link:hover{ opacity:1; }
      .navbar .navbar-nav,
      .navbar .navbar-nav .nav-item,
      .navbar .navbar-nav .nav-link{
          display:flex;
          align-items:center;
      }
      .navbar .navbar-nav{
          min-height: 42px;
      }
      .navbar .navbar-nav .nav-link{
          min-height: 42px;
          padding-top: .5rem;
          padding-bottom: .5rem;
      }
      .izb-account-nav-item .nav-link::after{
          margin-top: 1px;
      }
      .izb-user-icon-wrap{
          display:inline-flex;
          align-items:center;
          justify-content:center;
      }
      .izb-user-icon-ring{
          width: 36px;
          height: 36px;
          border-radius: 50%;
          border: 1px solid currentColor;
          background: color-mix(in srgb, currentColor 12%, transparent);
          color: inherit;
          display:inline-flex;
          align-items:center;
          justify-content:center;
          transition: background-color .2s ease, border-color .2s ease, color .2s ease, opacity .2s ease;
      }
      
      .izb-user-avatar-img{
          width:100%;
          height:100%;
          border-radius:50%;
          object-fit:cover;
          display:block;
      }
.izb-user-icon-svg{
          width: 16px;
          height: 16px;
          display:block;
          background-color: currentColor;
          -webkit-mask: url('/assets/images/user-icon.svg') center / contain no-repeat;
          mask: url('/assets/images/user-icon.svg') center / contain no-repeat;
      }
      @supports not (background: color-mix(in srgb, currentColor 12%, transparent)) {
          .izb-user-icon-ring{
              background: rgba(255,255,255,.12);
          }
          .navbar-light-mode .izb-user-icon-ring{
              background: rgba(0,0,0,.06);
          }
      }


    .panel{ background:#161616; border:1px solid rgba(255,255,255,0.10); border-radius:16px; padding:20px; }
    .form-label{ color: rgba(255,255,255,0.92); }
    .muted{ color: rgba(255,255,255,0.72); }
    .form-control, textarea{
      background:#1f1f1f !important; border:1px solid rgba(255,255,255,0.12) !important;
      color: rgba(255,255,255,0.94) !important;
    }
    .form-control::placeholder, textarea::placeholder{ color: rgba(255,255,255,0.72) !important; opacity:1; }

    .btn-soft{ border:1px solid rgba(255,255,255,0.14); background: rgba(255,255,255,0.08);
      color: rgba(255,255,255,0.94); }
    .btn-soft:hover{ border-color: rgba(255,255,255,0.24); background: rgba(255,255,255,0.12); color:#fff; }

    .poll-card{ background:#151515; border:1px solid rgba(255,255,255,0.10); border-radius:16px; overflow:hidden;color: seashell}
    .poll-card .card-header{ background:transparent; border-bottom:1px solid rgba(255,255,255,0.10); }

    .thumb{ width:88px; height:56px; border-radius:10px; overflow:hidden;
      border:1px solid rgba(255,255,255,0.16); background:#0f0f10; flex:0 0 auto; }
    .thumb img{ width:100%; height:100%; object-fit:cover; display:block; }

    .answers-wrap{ display:flex; flex-direction:column; gap:10px; margin-top:10px; }
    .answer-row{
      display:grid; grid-template-columns: 1fr 190px; gap:10px; align-items:center;
      padding:10px; border-radius:12px; border:1px solid rgba(255,255,255,0.10);
      background: rgba(255,255,255,0.04);
    }
    .answer-actions{ display:flex; gap:8px; justify-content:flex-end; flex-wrap:wrap; margin-top:26px; }
    @media (max-width: 991.98px){
      .answer-row{ grid-template-columns: 1fr; }
      .answer-actions{ justify-content:flex-start; margin-top:0; }
    }

    .toast-box{ position:fixed; right:20px; bottom:20px; z-index:2000; min-width:280px; max-width:360px; }

    .badge-fixed{
      font-size:.85rem; padding:7px 12px; border-radius:999px;
      border:1px solid rgba(255,255,255,0.18); background: rgba(255,255,255,0.08);
      color: rgba(255,255,255,0.92);
      display:inline-flex; align-items:center; gap:8px;
    }
    .color-chip{
      width:18px; height:18px; border-radius:999px; border:1px solid rgba(255,255,255,0.26);
      display:inline-block; flex:0 0 auto;
    }
  </style>
</head>
<body>

<?= izb_render_main_nav(['mode' => 'dark']); ?>

<div class="container my-4">
  <div class="panel mb-4">
    <h1 class="h4 mb-1">Управлявай въпроси</h1>
    <div class="muted">Редакция на въпрос/описание/снимка и отговори.</div>

    <hr style="border-color: rgba(255,255,255,0.12);">

    <h2 class="h5 mb-3">Създай нов въпрос</h2>
    <form id="createPollForm" enctype="multipart/form-data">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(izb_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
      <div class="row g-3">
        <div class="col-12">
          <label class="form-label">Въпрос</label>
          <input type="text" class="form-control" name="question" placeholder="Напиши въпроса..." required>
        </div>
        <div class="col-12">
          <label class="form-label">Описание (по желание)</label>
          <textarea class="form-control" name="description" rows="3" placeholder="Описание..."></textarea>
        </div>
        <div class="col-12">
          <label class="form-label">Снимка (по желание)</label>
          <input type="file" class="form-control" name="image" accept="image/*">
        </div>
        <div class="col-12">
          <label class="form-label">Отговори</label>
          <div id="createAnswersWrap" class="answers-wrap"></div>
          <button type="button" class="btn btn-soft mt-2" id="btnAddCreateAnswer">
            <i class="fa-solid fa-plus me-2"></i>Добави отговор
          </button>
          <div class="muted small mt-2">Добавете отговорите ръчно. Ако напишете „Да“, ще е зелено; ако напишете „Не“, ще е червено; останалите са с автоматични цветове.</div>
        </div>
        <div class="col-12">
          <button type="submit" class="btn btn-success">
            <i class="fa-solid fa-cloud-arrow-up me-2"></i>Качи
          </button>
        </div>
      </div>
    </form>
  </div>

  <h2 class="h5 mb-3">Качени въпроси</h2>

  <?php if (!$polls): ?>
    <div class="panel">Няма въпроси.</div>
  <?php else: ?>
    <div class="d-flex flex-column gap-3">
      <?php foreach ($polls as $p): ?>
        <div class="card poll-card" data-poll-card="<?= (int)$p['id'] ?>">
          <div class="card-header py-3 px-3 d-flex justify-content-between align-items-start gap-3 flex-wrap">
            <div class="d-flex align-items-start gap-3">
              <div class="thumb">
                <?php if (!empty($p['image_url'])): ?>
                  <img src="<?= esc_poll_text($p['image_url']) ?>" alt="poll image">
                <?php endif; ?>
              </div>
              <div>
                <div class="h6 mb-1">#<?= (int)$p['id'] ?> — <?= esc_poll_text($p['question']) ?></div>
                <div class="muted small">
                  Създаден: <?= htmlspecialchars($p['created_at'] ?? '') ?> · Общо гласове: <?= (int)($p['total_votes'] ?? 0) ?>
                </div>
              </div>
            </div>

            <div class="d-flex gap-2">
              <a class="btn btn-soft" href="poll.php?id=<?= (int)$p['id'] ?>" target="_blank">
                <i class="fa-solid fa-arrow-up-right-from-square me-2"></i>Преглед
              </a>

              <button class="btn btn-soft" type="button"
                      data-bs-toggle="collapse"
                      data-bs-target="#editWrap-<?= (int)$p['id'] ?>"
                      aria-expanded="false">
                <i class="fa-solid fa-pen-to-square me-2"></i>Редакция
              </button>

              <button class="btn btn-danger" type="button" data-delete-poll="<?= (int)$p['id'] ?>">
                <i class="fa-solid fa-trash me-2"></i>Изтрий
              </button>
            </div>
          </div>

          <div class="collapse" id="editWrap-<?= (int)$p['id'] ?>">
            <div class="card-body p-3">
              <form class="editPollForm" data-edit-form="<?= (int)$p['id'] ?>" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(izb_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                <div class="row g-3">
                  <div class="col-12">
                    <label class="form-label">Въпрос</label>
                    <input type="text" name="question" class="form-control" value="<?= esc_poll_text($p['question']) ?>" required>
                  </div>

                  <div class="col-12">
                    <label class="form-label">Описание</label>
                    <textarea name="description" class="form-control" rows="3" placeholder="Описание..."><?= htmlspecialchars($p['description'] ?? '') ?></textarea>
                  </div>

                  <div class="col-12">
                    <label class="form-label">Смени снимката (по желание)</label>
                    <input type="file" name="image" class="form-control" accept="image/*">
                  </div>

                  <div class="col-12">
                    <label class="form-label">Отговори</label>
                    <div class="muted small mb-2">Цветовете се показват, но не се редактират.</div>

                    <div class="answers-wrap" data-answers-wrap="<?= (int)$p['id'] ?>">
                      <div class="muted small">Зареждане...</div>
                    </div>

                    <button type="button" class="btn btn-soft mt-2" data-add-answer="<?= (int)$p['id'] ?>">
                      <i class="fa-solid fa-plus me-2"></i>Добави допълнителен отговор
                    </button>
                  </div>

                  <div class="col-12 d-flex gap-2 flex-wrap">
                    <button type="submit" class="btn btn-success">
                      <i class="fa-solid fa-floppy-disk me-2"></i>Запази
                    </button>

                    <button type="button" class="btn btn-soft" data-bs-toggle="collapse" data-bs-target="#editWrap-<?= (int)$p['id'] ?>">
                      Затвори
                    </button>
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

<script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<script>
  // IMPORTANT: Always hit the JSON-only endpoint
  const API = '/backend/manage_polls_api.php';
  const CSRF_TOKEN = <?= json_encode(izb_csrf_token()) ?>;

  function escapeHtml(str) {
    return String(str).replace(/[&<>"']/g, s => ({
      '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'
    }[s]));
  }

  function toast(message, type = 'success') {
    const box = document.getElementById('toastBox');
    const id = 't' + Math.random().toString(16).slice(2);
    const bg = type === 'success' ? 'rgba(40,167,69,0.95)'
             : type === 'error'   ? 'rgba(220,53,69,0.95)'
             : 'rgba(13,110,253,0.95)';

    const el = document.createElement('div');
    el.id = id;
    el.style.background = bg;
    el.style.border = '1px solid rgba(255,255,255,0.12)';
    el.style.borderRadius = '14px';
    el.style.padding = '12px 14px';
    el.style.marginTop = '10px';
    el.style.boxShadow = '0 10px 30px rgba(0,0,0,0.35)';
    el.innerHTML = `<div style="display:flex;justify-content:space-between;gap:10px;align-items:flex-start;">
      <div style="font-weight:700;">${escapeHtml(message)}</div>
      <button type="button" aria-label="Close" style="background:transparent;border:none;color:#fff;font-size:18px;line-height:1;" onclick="document.getElementById('${id}')?.remove()">×</button>
    </div>`;
    box.appendChild(el);

    setTimeout(() => document.getElementById(id)?.remove(), 5200);
  }

  async function safeJson(res) {
    const txt = await res.text();
    try { return { ok: true, data: JSON.parse(txt), raw: txt }; }
    catch (e) { return { ok: false, data: null, raw: txt }; }
  }

  // CREATE poll uses your existing backend/upload_poll.php
  const createAnswersWrap = document.getElementById('createAnswersWrap');
  document.getElementById('btnAddCreateAnswer')?.addEventListener('click', () => {
    const row = document.createElement('div');
    row.className = 'answer-row';
    row.innerHTML = `
      <div>
        <label class="form-label mb-1">Текст</label>
        <input type="text" class="form-control" name="answers[]" placeholder="Отговор...">
      </div>
      <div class="answer-actions">
        <button type="button" class="btn btn-soft" title="Премахни"><i class="fa-solid fa-xmark"></i></button>
      </div>
    `;
    row.querySelector('button').addEventListener('click', () => row.remove());
    createAnswersWrap.appendChild(row);
  });

  document.getElementById('createPollForm')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const fd = new FormData(e.target);

    try {
      const res = await fetch('/backend/upload_poll.php', { method: 'POST', body: fd });
      const parsed = await safeJson(res);

      if (!parsed.ok) return toast('Сървърът върна невалиден отговор: ' + parsed.raw.slice(0, 200), 'error');
      if (!parsed.data.success) return toast(parsed.data.message || 'Грешка', 'error');

      toast(parsed.data.message || 'Качено!', 'success');
      setTimeout(() => location.reload(), 700);
    } catch (err) {
      toast('Грешка при заявката.', 'error');
    }
  });

  async function loadPollAnswers(pollId) {
    const wrap = document.querySelector(`[data-answers-wrap="${pollId}"]`);
    if (!wrap) return;
    wrap.innerHTML = `<div class="muted small">Зареждане...</div>`;

    try {
      const res = await fetch(`${API}?action=fetch&id=${pollId}`, { cache: 'no-store' });
      const parsed = await safeJson(res);

      if (!parsed.ok) {
        wrap.innerHTML = `<div class="text-danger small">Невалиден отговор от сървъра.</div>`;
        return;
      }
      if (!parsed.data.success) {
        wrap.innerHTML = `<div class="text-danger small">${escapeHtml(parsed.data.message || 'Грешка')}</div>`;
        return;
      }

      wrap.innerHTML = '';
      (parsed.data.answers || []).forEach(a => {
        const id = parseInt(a.id, 10);
        const label = a.label || '';
        const color = a.color_hex || '#888';
        const votes = parseInt(a.votes || 0, 10);

        const fixedYes = label.trim().toLowerCase() === 'да';
        const fixedNo = label.trim().toLowerCase() === 'не';
        const fixed = fixedYes || fixedNo;

        const chipColor = fixedYes ? '#28a745' : fixedNo ? '#dc3545' : color;

        const row = document.createElement('div');
        row.className = 'answer-row';
        row.innerHTML = `
          <div>
            <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap">
              <span class="badge-fixed">
                <span class="color-chip" style="background:${chipColor}"></span>
                ${fixedYes ? 'Да (зелено)' : fixedNo ? 'Не (червено)' : 'Автоматичен цвят'}
              </span>
              <div class="muted small">Гласове: ${votes}</div>
            </div>

            <input type="hidden" name="answer_id[]" value="${id}">
            <label class="form-label mt-2 mb-1">Текст</label>
            <input type="text" name="answer_label[]" class="form-control" value="${escapeHtml(label)}">
          </div>

          <div class="answer-actions">
            <button type="button" class="btn btn-danger" data-remove><i class="fa-solid fa-trash"></i></button>
          </div>
        `;
        row.querySelector('[data-remove]')?.addEventListener('click', () => row.remove());
        wrap.appendChild(row);
      });
    } catch (e) {
      wrap.innerHTML = `<div class="text-danger small">Грешка при зареждане.</div>`;
    }
  }

  document.querySelectorAll('.collapse[id^="editWrap-"]').forEach(c => {
    c.addEventListener('show.bs.collapse', () => {
      const pollId = parseInt(c.id.replace('editWrap-', ''), 10);
      if (pollId) loadPollAnswers(pollId);
    });
  });

  document.querySelectorAll('[data-add-answer]').forEach(btn => {
    btn.addEventListener('click', () => {
      const pollId = parseInt(btn.getAttribute('data-add-answer'), 10);
      const wrap = document.querySelector(`[data-answers-wrap="${pollId}"]`);
      if (!wrap) return;

      const row = document.createElement('div');
      row.className = 'answer-row';
      row.innerHTML = `
        <div>
          <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap">
            <span class="badge-fixed">
              <span class="color-chip" style="background:#777"></span>
              Нов отговор (автоматичен цвят при запис)
            </span>
            <div class="muted small">NEW</div>
          </div>

          <input type="hidden" name="answer_id[]" value="0">
          <label class="form-label mt-2 mb-1">Текст</label>
          <input type="text" name="answer_label[]" class="form-control" placeholder="Отговор...">
        </div>

        <div class="answer-actions">
          <button type="button" class="btn btn-danger" data-remove><i class="fa-solid fa-trash"></i></button>
        </div>
      `;
      row.querySelector('[data-remove]')?.addEventListener('click', () => row.remove());
      wrap.appendChild(row);
    });
  });

  document.querySelectorAll('.editPollForm').forEach(form => {
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      const pollId = parseInt(form.getAttribute('data-edit-form'), 10);
      if (!pollId) return;

      const fd = new FormData(form);

      try {
        const res = await fetch(`${API}?action=update&id=${pollId}`, { method: 'POST', body: fd });
        const parsed = await safeJson(res);

        if (!parsed.ok) return toast('Сървърът върна невалиден отговор: ' + parsed.raw.slice(0, 250), 'error');
        if (!parsed.data.success) return toast(parsed.data.message || 'Грешка', 'error');

        toast(parsed.data.message || 'Запазено!', 'success');
        setTimeout(() => location.reload(), 700);
      } catch (err) {
        toast('Грешка при заявката.', 'error');
      }
    });
  });

  document.querySelectorAll('[data-delete-poll]').forEach(btn => {
    btn.addEventListener('click', async () => {
      const pollId = parseInt(btn.getAttribute('data-delete-poll'), 10);
      if (!pollId) return;
      if (!confirm(`Сигурен ли си, че искаш да изтриеш въпрос #${pollId}?`)) return;

      try {
        const fd = new FormData();
        fd.append('csrf_token', CSRF_TOKEN);
        const res = await fetch(`${API}?action=delete&id=${pollId}`, { method: 'POST', body: fd });
        const parsed = await safeJson(res);

        if (!parsed.ok) return toast('Невалиден отговор от сървъра: ' + parsed.raw.slice(0, 250), 'error');
        if (!parsed.data.success) return toast(parsed.data.message || 'Грешка', 'error');

        toast(parsed.data.message || 'Изтрито!', 'success');
        document.querySelector(`[data-poll-card="${pollId}"]`)?.remove();
      } catch (err) {
        toast('Грешка при заявката.', 'error');
      }
    });
  });
</script>

</body>
</html>
