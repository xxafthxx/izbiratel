/*
  ИзбирателБГ — poll card templates for the 2026 redesign.
  Used by index.php, questions.php and archive.php. Only builds HTML strings from the
  existing JSON feeds (fetch_polls_7 / fetch_polls_all / fetch_polls_archive); it does not
  fetch, vote or change any data. All text is escaped before it is inserted.
*/
(function (window) {
  'use strict';

  function esc(value) {
    return String(value == null ? '' : value).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function id(value) { return Math.max(0, parseInt(value, 10) || 0); }
  function date(value) {
    if (!value) return '';
    var m = String(value).match(/^(\d{4})-(\d{2})-(\d{2})/);
    return m ? m[3] + '.' + m[2] + '.' + m[1] : '';
  }
  function votes(n) {
    n = parseInt(n, 10) || 0;
    return n.toLocaleString('bg-BG') + (n === 1 ? ' глас' : ' гласа');
  }
  function clip(text, max) {
    text = String(text || '').trim();
    return text.length > max ? text.slice(0, max).replace(/\s+\S*$/, '') + '…' : text;
  }

  /* Featured weekly question (vote card). Steps link to the poll and, when there is one,
     to the analysis linked to it. */
  function voteCard(poll) {
    var pid = id(poll.id);
    var href = '/poll.php?id=' + pid;
    var aid = id(poll.analysis_id);
    var analysisStep = aid
      ? '<li><i class="fa-regular fa-circle-play" aria-hidden="true"></i><a href="/analysis?id=' + aid + '">Разбери контекста във видео анализа</a></li>'
      : '<li><i class="fa-regular fa-circle-play" aria-hidden="true"></i><a href="/analyses">Разбери контекста във видео анализите</a></li>';
    return '' +
      '<div class="izb-vote izb-tricolor">' +
        '<span class="izb-live"><span class="izb-dot"></span>Актуален въпрос</span>' +
        '<h3><a href="' + href + '">' + esc(poll.question) + '</a></h3>' +
        (poll.description ? '<p>' + esc(clip(poll.description, 220)) + '</p>' : '') +
        '<ol class="izb-steps">' +
          '<li><i class="fa-solid fa-check-to-slot" aria-hidden="true"></i><a href="' + href + '">Отговори на седмичния въпрос</a></li>' +
          '<li><i class="fa-solid fa-chart-column" aria-hidden="true"></i><a href="' + href + '">Виж резултатите от анкетата</a></li>' +
          analysisStep +
        '</ol>' +
        '<div class="izb-vote-actions">' +
          '<a class="btn btn-primary btn-lg" href="' + href + '" aria-label="Гласувай: ' + esc(poll.question) + '">Гласувай</a>' +
          '<a class="izb-arrow-link" href="/questions">Всички въпроси <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>' +
        '</div>' +
      '</div>';
  }

  /* Card shown when there are no active questions. */
  function emptyVoteCard() {
    return '' +
      '<div class="izb-vote izb-empty izb-tricolor" style="box-shadow:var(--izb-shadow-2)">' +
        '<span class="izb-empty-ico"><i class="fa-solid fa-box-archive" aria-hidden="true"></i></span>' +
        '<h3>Няма активни въпроси</h3>' +
        '<p>Скоро ще добавим нов седмичен въпрос. Провери пак!</p>' +
        '<a class="btn btn-primary btn-lg" href="/archive"><i class="fa-regular fa-folder-open me-2" aria-hidden="true"></i>Към архива</a>' +
      '</div>';
  }

  /* Compact card for the other active questions. */
  function questionCard(poll) {
    var pid = id(poll.id);
    var href = '/poll.php?id=' + pid;
    var img = esc(poll.image_url);
    return '' +
      '<article class="izb-qcard izb-tricolor">' +
        '<a class="izb-qcard-media" href="' + href + '" tabindex="-1" aria-hidden="true">' +
          (img ? '<img src="' + img + '" data-src="' + img + '" alt="" class="lazy" loading="lazy">' : '') +
        '</a>' +
        '<div class="izb-qcard-body">' +
          '<span class="izb-live"><span class="izb-dot"></span>Актуален въпрос</span>' +
          '<h3><a href="' + href + '">' + esc(poll.question) + '</a></h3>' +
          (poll.description ? '<p>' + esc(clip(poll.description, 140)) + '</p>' : '') +
          '<div class="izb-qcard-foot">' +
            '<a class="btn btn-primary" href="' + href + '">Гласувай</a>' +
            '<span class="izb-votes"><i class="fa-regular fa-user" aria-hidden="true"></i>' + votes(poll.total_votes) + '</span>' +
          '</div>' +
        '</div>' +
      '</article>';
  }

  /* Finished question in the archive: date, question, vote count, link to the results page.
     Per-answer results are not shown here, so the subscription gate on poll.php still applies. */
  function archiveCard(poll) {
    var pid = id(poll.id);
    var href = '/poll.php?id=' + pid;
    var d = date(poll.ends_at || poll.end_date || poll.created_at);
    var img = esc(poll.image_url);
    return '' +
      '<article class="izb-acard izb-tricolor">' +
        '<div class="izb-acard-media" aria-hidden="true">' +
          (img ? '<img src="' + img + '" data-src="' + img + '" alt="" class="lazy" loading="lazy">' : '') +
        '</div>' +
        '<div class="izb-acard-body">' +
        '<div class="izb-tags"><span class="izb-tag grey">Приключила</span>' + (d ? '<time>' + d + '</time>' : '') + '</div>' +
        '<h3><a class="focusable" href="' + href + '">' + esc(poll.question) + '</a></h3>' +
        (poll.description ? '<p>' + esc(poll.description) + '</p>' : '') +
        '<div class="izb-acard-foot">' +
          '<span class="izb-votes"><i class="fa-regular fa-user" aria-hidden="true"></i>' + votes(poll.total_votes) + '</span>' +
          '<span class="izb-arrow-link">Виж резултатите <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></span>' +
        '</div>' +
        '</div>' +
      '</article>';
  }

  function emptyArchive() {
    return '' +
      '<div class="izb-empty izb-empty--art">' +
        '<div>' +
          '<h3>Няма архивирани въпроси.</h3>' +
          '<p>Тук ще се подреждат приключилите въпроси – с дата, формулировка и връзка „Виж резултатите“. Дотогава можете да гласувате по текущите.</p>' +
          '<div class="izb-acts">' +
            '<a class="btn btn-primary" href="/questions">Към текущите въпроси <i class="fa-solid fa-arrow-right ms-2" aria-hidden="true"></i></a>' +
            '<a class="btn btn-ghost-dark" href="/">Начало</a>' +
          '</div>' +
        '</div>' +
        '<svg viewBox="0 0 440 320" role="img" aria-label="Илюстрация: подредени карти с резултати от гласуване">' +
          '<rect x="70" y="10" width="300" height="190" rx="14" fill="#E8EEFC"/>' +
          '<rect x="40" y="46" width="340" height="190" rx="14" fill="#fff" stroke="#E1E6EE" stroke-width="2"/>' +
          '<rect x="10" y="86" width="380" height="214" rx="14" fill="#fff" stroke="#E1E6EE" stroke-width="2"/>' +
          '<rect x="34" y="112" width="70" height="10" rx="5" fill="#E1E6EE"/>' +
          '<rect x="34" y="136" width="250" height="14" rx="7" fill="#0F1623"/>' +
          '<rect x="34" y="160" width="180" height="14" rx="7" fill="#0F1623" opacity=".75"/>' +
          '<rect x="34" y="198" width="320" height="12" rx="6" fill="#E1E6EE"/><rect x="34" y="198" width="200" height="12" rx="6" fill="#1E8F5A"/>' +
          '<rect x="34" y="220" width="320" height="12" rx="6" fill="#E1E6EE"/><rect x="34" y="220" width="96" height="12" rx="6" fill="#1F4FD8"/>' +
          '<rect x="34" y="242" width="320" height="12" rx="6" fill="#E1E6EE"/><rect x="34" y="242" width="52" height="12" rx="6" fill="#D9363E"/>' +
          '<rect x="34" y="270" width="110" height="10" rx="5" fill="#1F4FD8" opacity=".35"/>' +
          '<circle cx="360" cy="292" r="26" fill="#1F4FD8"/>' +
          '<path d="M350 292h20m-8-8 8 8-8 8" fill="none" stroke="#fff" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>' +
          '<rect x="10" y="296" width="127" height="4" fill="#E9EDF3"/><rect x="137" y="296" width="127" height="4" fill="#1E8F5A"/><rect x="264" y="296" width="126" height="4" fill="#D9363E"/>' +
        '</svg>' +
      '</div>';
  }

  /* Weekly question block: first poll goes into the featured vote card (and its image into
     the photo), the rest become compact cards in the grid. */
  function renderWeekly(polls, opts) {
    var vote = document.getElementById(opts.voteId);
    var photo = document.getElementById(opts.photoId);
    var grid = document.getElementById(opts.gridId);
    if (!vote || !grid) return;
    polls = Array.isArray(polls) ? polls : [];
    grid.innerHTML = '';
    if (!polls.length) { vote.innerHTML = emptyVoteCard(); return; }
    vote.innerHTML = voteCard(polls[0]);
    if (photo && polls[0].image_url) {
      photo.src = polls[0].image_url;
      photo.alt = 'Илюстрация към въпроса: ' + String(polls[0].question || '');
    }
    grid.innerHTML = polls.slice(1).map(questionCard).join('');
  }

  window.IzbCards = {
    esc: esc, voteCard: voteCard, emptyVoteCard: emptyVoteCard, questionCard: questionCard,
    archiveCard: archiveCard, emptyArchive: emptyArchive, renderWeekly: renderWeekly
  };
})(window);
