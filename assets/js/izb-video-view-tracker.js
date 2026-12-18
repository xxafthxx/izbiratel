/* Playback-qualified view tracking. Does not count page loads, posters, seeks or admins. */
(function () {
  'use strict';
  var node = document.querySelector('video[data-track-view]');
  if (!node) return;
  var type = node.getAttribute('data-track-view');
  var id = node.getAttribute('data-content-id');
  var csrfNode = document.querySelector('meta[name="izb-video-view-csrf"]');
  var csrf = csrfNode && csrfNode.getAttribute('content');
  if (!csrf || !id || (type !== 'analysis' && type !== 'news')) return;

  var played = 0, lastPlayhead = null, sending = false, done = false;
  var lastAttempt = 0;
  function reset() { lastPlayhead = null; }
  node.addEventListener('pause', reset);
  node.addEventListener('seeking', reset);
  node.addEventListener('seeked', reset);
  node.addEventListener('ended', reset);
  node.addEventListener('playing', reset);

  function report() {
    if (sending || done || Date.now() - lastAttempt < 5000) return;
    sending = true;
    lastAttempt = Date.now();
    var data = new URLSearchParams({content_type: type, content_id: id, csrf_token: csrf});
    fetch('/backend/track_video_view.php', {
      method: 'POST', credentials: 'same-origin', cache: 'no-store',
      headers: {'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8', 'Accept': 'application/json'},
      body: data.toString(), keepalive: true
    }).then(function (response) {
      if (!response.ok) throw new Error('Tracking unavailable');
      return response.json();
    }).then(function (result) {
      if (result && result.ok) done = true;
    }).catch(function () { /* Playback must continue even when analytics is unavailable. */ })
      .finally(function () { sending = false; });
  }

  node.addEventListener('timeupdate', function () {
    if (node.paused || node.seeking || node.ended || done) { reset(); return; }
    var current = Number(node.currentTime);
    if (!Number.isFinite(current)) return;
    if (lastPlayhead !== null) {
      var step = current - lastPlayhead;
      // Reject seeks and large time jumps; count only measured, forward playback.
      if (step > 0 && step <= 2.5) played += step;
    }
    lastPlayhead = current;
    var duration = Number(node.duration);
    var threshold = Number.isFinite(duration) && duration > 0
      ? Math.min(10, Math.max(3, duration * 0.5)) : 10;
    if (played >= threshold) report();
  });
})();
