<?php
require_once __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/app/nav_helpers.php';

if (!izb_is_admin()) {
    izb_redirect('/');
}
?>
<!DOCTYPE html>
<html lang="bg">
<head>
  <meta charset="UTF-8" />
<link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
<link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
<link rel="icon" type="image/png" sizes="16x16" href="/favicon-16x16.png">
<link rel="manifest" href="/site.webmanifest">
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Качи Въпрос</title>

  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"
        integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
  <link href="/assets/css/common.css?v=20260425-nav5" rel="stylesheet"><?= izb_render_redesign_head() ?>

  <style>
    body { background:#f5f7fa; padding: 96px 0 28px; }
    .wrap { max-width: 900px; margin: 0 auto; }
    .card { border:0; border-radius: 18px; box-shadow: 0 12px 30px rgba(0,0,0,0.08); }
    .card-header { background:#fff; border-bottom:1px solid #eef1f4; border-radius:18px 18px 0 0; }
    .help { color:#6b7280; font-size: 0.92rem; }
    .mono { font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", "Courier New", monospace; }
    .progress { height: 14px; border-radius: 999px; overflow:hidden; }
    .answer-row { display:flex; gap:10px; align-items:center; }
    .answer-row input { flex: 1 1 auto; }
    .answer-row button { flex: 0 0 auto; }
  </style>
</head>
<body>
<?= izb_render_main_nav(['mode' => 'dark']); ?>
<div class="wrap">
  <div class="card">
    <div class="card-header p-4">
      <h1 class="h4 mb-1">Качи Въпрос</h1>
      <div class="help">
        “Да” (зелено) и “Не” (червено) се добавят автоматично.  
        Допълнителните отговори получават случаен цвят и се показват след тях.
      </div>
    </div>

    <div class="card-body p-4">
      <form id="pollForm" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(izb_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
        <div class="mb-3">
          <label class="form-label fw-semibold" for="question">Въпрос *</label>
          <input class="form-control" id="question" name="question" required maxlength="255"
                 placeholder="Напр. „Подкрепяте ли …?“">
        </div>

        <div class="mb-3">
          <label class="form-label fw-semibold" for="description">Описание</label>
          <textarea class="form-control" id="description" name="description" rows="4"
                    placeholder="Допълнителен контекст (линковете стават кликаеми)"></textarea>
        </div>

        <div class="mb-3">
          <label class="form-label fw-semibold">Допълнителни отговори (по избор)</label>
          <div class="help mb-2">Можеш да добавиш колкото искаш. Остави празни полета — няма да се запишат.</div>

          <div id="answersWrap" class="d-flex flex-column gap-2">
            <!-- rows inserted by JS -->
          </div>

          <div class="mt-3 d-flex gap-2 flex-wrap">
            <button type="button" class="btn btn-outline-primary" id="addAnswerBtn">+ Добави отговор</button>
            <button type="button" class="btn btn-outline-secondary" id="add3Btn">+ Добави 3</button>
          </div>
        </div>

        <div class="mb-3">
          <label class="form-label fw-semibold" for="image">Основно изображение (по избор)</label>
          <input class="form-control" type="file" id="image" name="image" accept="image/*">
        </div>

        <div class="mb-3">
          <label class="form-label fw-semibold" for="additional_images">Допълнителни изображения (по избор)</label>
          <input class="form-control" type="file" id="additional_images" name="additional_images[]" accept="image/*" multiple>
        </div>

        <div class="mb-3" id="uploadBox" style="display:none;">
          <div class="d-flex justify-content-between mb-2">
            <div class="fw-semibold">Качване…</div>
            <div class="mono" id="progressText">0%</div>
          </div>
          <div class="progress">
            <div class="progress-bar" id="progressBar" role="progressbar" style="width:0%"></div>
          </div>
        </div>

        <div class="d-flex gap-2 flex-wrap">
          <button class="btn btn-primary fw-semibold" type="submit">Публикувай</button>
          <button class="btn btn-outline-secondary fw-semibold" type="button" id="resetBtn">Изчисти</button>
        </div>

        <div class="mt-3" id="result" style="display:none;"></div>
      </form>
    </div>
  </div>
</div>

<script>
(function() {
  const answersWrap = document.getElementById('answersWrap');
  const addAnswerBtn = document.getElementById('addAnswerBtn');
  const add3Btn = document.getElementById('add3Btn');
  const resetBtn = document.getElementById('resetBtn');
  const form = document.getElementById('pollForm');

  const uploadBox = document.getElementById('uploadBox');
  const progressBar = document.getElementById('progressBar');
  const progressText = document.getElementById('progressText');
  const result = document.getElementById('result');

  function createAnswerRow(value = '') {
    const row = document.createElement('div');
    row.className = 'answer-row';

    const input = document.createElement('input');
    input.type = 'text';
    input.className = 'form-control';
    input.name = 'answers[]';
    input.maxLength = 255;
    input.placeholder = 'Напр. „Въздържал се“ / „Не съм сигурен“ / „Друго“';
    input.value = value;

    const del = document.createElement('button');
    del.type = 'button';
    del.className = 'btn btn-outline-danger';
    del.textContent = 'Премахни';
    del.addEventListener('click', () => row.remove());

    row.appendChild(input);
    row.appendChild(del);
    return row;
  }

  function addRow() {
    answersWrap.appendChild(createAnswerRow());
  }

  // Start with 1 row
  addRow();

  addAnswerBtn.addEventListener('click', addRow);
  add3Btn.addEventListener('click', () => { addRow(); addRow(); addRow(); });

  resetBtn.addEventListener('click', () => {
    form.reset();
    answersWrap.innerHTML = '';
    addRow();
    result.style.display = 'none';
    uploadBox.style.display = 'none';
    progressBar.style.width = '0%';
    progressText.textContent = '0%';
  });

  form.addEventListener('submit', function(e) {
    e.preventDefault();

    result.style.display = 'none';
    result.className = '';
    result.textContent = '';

    uploadBox.style.display = 'block';
    progressBar.style.width = '0%';
    progressText.textContent = '0%';

    const formData = new FormData(form);

    const xhr = new XMLHttpRequest();
    xhr.open('POST', 'backend/upload_poll.php', true);

    xhr.upload.onprogress = function(evt) {
      if (evt.lengthComputable) {
        const percent = Math.round((evt.loaded / evt.total) * 100);
        progressBar.style.width = percent + '%';
        progressText.textContent = percent + '%';
      }
    };

    xhr.onreadystatechange = function() {
      if (xhr.readyState !== 4) return;

      uploadBox.style.display = 'none';

      let res;
      try { res = JSON.parse(xhr.responseText); } catch (e) { res = null; }

      if (xhr.status >= 200 && xhr.status < 300 && res && res.success) {
        result.style.display = 'block';
        result.className = 'alert alert-success';
        result.textContent = res.message || 'Успешно качено.';
        form.reset();
        answersWrap.innerHTML = '';
        addRow();
      } else {
        result.style.display = 'block';
        result.className = 'alert alert-danger';
        result.textContent = (res && res.message) ? res.message : 'Грешка при качване.';
      }
    };

    xhr.send(formData);
  });
})();
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
