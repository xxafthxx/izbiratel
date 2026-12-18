<?php
require_once __DIR__.'/app/bootstrap.php';
require_once __DIR__.'/app/nav_helpers.php';
require_once __DIR__.'/app/analysis_helpers.php';
require_once __DIR__.'/app/video_sync.php';
require_once __DIR__.'/app/video_views.php';
require_once __DIR__.'/backend/db_connection.php';
if (!izb_is_admin()) { http_response_code(403); exit('Forbidden'); }
izb_ensure_analyses_schema($pdo);
izb_video_schema($pdo);
$byType = ['analysis'=>izb_video_views_counts($pdo,'analysis'), 'news'=>izb_video_views_counts($pdo,'news')];
$rows = [];
foreach ($pdo->query('SELECT id, title, is_published FROM analyses ORDER BY id DESC')->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $stats = izb_video_views_for($byType['analysis'], (int)$r['id']);
    $rows[] = ['type'=>'analysis', 'id'=>(int)$r['id'], 'title'=>$r['title'], 'is_published'=>(bool)$r['is_published'], 'status'=>'', 'stats'=>$stats];
}
foreach ($pdo->query('SELECT id, title, is_published, status FROM subscriber_videos ORDER BY id DESC LIMIT 1000')->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $stats = izb_video_views_for($byType['news'], (int)$r['id']);
    $rows[] = ['type'=>'news', 'id'=>(int)$r['id'], 'title'=>$r['title'], 'is_published'=>(bool)$r['is_published'], 'status'=>$r['status'], 'stats'=>$stats];
}
usort($rows, static function ($a, $b): int {
    $diff = $b['stats']['viewers'] <=> $a['stats']['viewers'];
    return $diff ?: (($b['stats']['views'] <=> $a['stats']['views']) ?: ($b['id'] <=> $a['id']));
});
$overallViews = (int)$pdo->query('SELECT COUNT(*) FROM video_play_views')->fetchColumn();
$overallViewers = (int)$pdo->query('SELECT COUNT(DISTINCT user_id) FROM video_play_views')->fetchColumn();
?>
<!DOCTYPE html><html lang="bg"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title>Статистика гледания | Избирател</title>
<link rel="stylesheet" href="/assets/vendor/fontawesome/css/all.min.css">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="/assets/css/common.css" rel="stylesheet"><?= izb_render_redesign_head() ?>
<style>
body{background:#f4f6fa}.views-wrap{padding:105px 0 65px}.views-box{background:#fff;border:1px solid #e2e8f0;border-radius:16px;padding:22px;margin-bottom:18px}.views-muted{font-size:.85rem;color:#64748b}.views-num{font-size:1.9rem;font-weight:800}.views-table{width:100%;min-width:680px}.views-table th,.views-table td{padding:12px 14px;border-bottom:1px solid #e2e8f0;vertical-align:middle}.views-table th{font-size:.8rem;color:#475569}.views-table td:nth-child(3),.views-table td:nth-child(4){font-weight:750;font-variant-numeric:tabular-nums}.views-tag{font-size:.75rem;font-weight:700;border-radius:999px;padding:5px 8px;background:#eef2ff;color:#1e40af}.views-type-filters{display:flex;gap:8px;flex-wrap:wrap}.views-type-filters button{border:1px solid #cbd5e1;background:#fff;border-radius:10px;padding:8px 14px;font-weight:700}.views-type-filters button[aria-pressed="true"]{background:#172b50;color:#fff;border-color:#172b50}
</style></head><body><?= izb_render_main_nav(['mode'=>'light']); ?>
<main class="container views-wrap">
<h1 class="h3 fw-bold mb-2">Статистика на гледанията</h1>
<p class="views-muted mb-4">Броят се реални възпроизвеждания след 10 секунди гледане (или поне половината от кратко видео). Едно гледане на потребител за всеки 30-минутен период. Администраторите не се броят. Данните започват от инсталирането на модула.</p>
<div class="row g-3 mb-4">
<div class="col-md-6"><div class="views-box h-100"><div class="views-muted">Уникални зрители (общо)</div><div class="views-num"><?= number_format($overallViewers, 0, '.', ' ') ?></div><div class="views-muted">Един човек се брои веднъж за сайта</div></div></div>
<div class="col-md-6"><div class="views-box h-100"><div class="views-muted">Гледания (общо)</div><div class="views-num"><?= number_format($overallViews, 0, '.', ' ') ?></div><div class="views-muted">Дедупликация по 30-минутни периоди</div></div></div>
</div>
<div class="views-box"><div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3"><div class="views-type-filters" role="group" aria-label="Филтър по вид"><button type="button" aria-pressed="true" data-filter="all">Всички</button><button type="button" aria-pressed="false" data-filter="analysis">Анализи</button><button type="button" aria-pressed="false" data-filter="news">Новини</button></div><div class="d-flex flex-wrap gap-2"><a href="/upload_analysis" class="btn btn-outline-primary btn-sm">Управление на анализи</a><a href="/admin_videos" class="btn btn-outline-primary btn-sm">Управление на новини</a></div></div>
<div class="table-responsive"><table class="views-table"><thead><tr><th>Съдържание</th><th>Вид</th><th>Уникални зрители</th><th>Гледания</th><th>Последно гледане</th></tr></thead><tbody>
<?php foreach ($rows as $r): $stats=$r['stats']; ?>
<tr data-type="<?= htmlspecialchars($r['type'],ENT_QUOTES,'UTF-8') ?>"><td><div class="fw-semibold">#<?= $r['id'] ?> — <?= htmlspecialchars(izb_analysis_normalize_text($r['title']),ENT_QUOTES,'UTF-8') ?></div><a class="views-muted" href="<?= $r['type']==='analysis' ? '/analysis?id=' : '/watch?id=' ?><?= $r['id'] ?>" target="_blank" rel="noopener">Преглед</a><?php if (!$r['is_published'] || $r['status']==='archived'): ?><span class="views-muted"> · Скрито/архивирано</span><?php endif; ?></td>
<td><span class="views-tag"><?= $r['type']==='analysis' ? 'Анализ' : 'Новини' ?></span></td>
<td><?= number_format($stats['viewers'],0,'.',' ') ?></td><td><?= number_format($stats['views'],0,'.',' ') ?></td><td class="views-muted"><?= $stats['last_watched'] ? htmlspecialchars(date('d.m.Y H:i',strtotime($stats['last_watched'])),ENT_QUOTES,'UTF-8') : '—' ?></td></tr>
<?php endforeach; ?></tbody></table></div>
<?php if (!$rows): ?><div class="views-muted py-3">Няма публикувано съдържание.</div><?php endif; ?>
</div></main>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>document.querySelectorAll('[data-filter]').forEach(function(button){button.addEventListener('click',function(){var value=button.getAttribute('data-filter');document.querySelectorAll('[data-filter]').forEach(function(b){b.setAttribute('aria-pressed',b===button?'true':'false')});document.querySelectorAll('tr[data-type]').forEach(function(r){r.hidden=value!=='all'&&r.getAttribute('data-type')!==value})})});</script>
</body></html>
