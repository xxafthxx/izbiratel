<?php
require_once __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/app/nav_helpers.php';
$returnTo = izb_safe_return_path($_GET['return_to'] ?? '/', '/');
?>
<!DOCTYPE html>
<html lang="bg"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
<link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
<link rel="icon" type="image/png" sizes="16x16" href="/favicon-16x16.png">
<link rel="manifest" href="/site.webmanifest"><title>Плащането е отменено</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="/assets/css/common.css?v=20260425-nav5" rel="stylesheet"><?= izb_render_redesign_head() ?></head>
<body class="bg-light"><?= izb_render_main_nav(['mode' => 'dark']); ?><div class="container py-5" style="padding-top:7rem!important;"><div class="card p-4"><h1 class="h3">Плащането е отменено</h1><p>Абонаментът не беше активиран. Можете да опитате отново, когато сте готови.</p><a class="btn btn-outline-primary" href="/subscribe.php?return_to=<?= urlencode($returnTo) ?>">Опитай отново</a></div></div><script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body></html>
