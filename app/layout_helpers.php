<?php
/*
 * Shared layout pieces for the 2026 redesign: head assets, page title band, footer,
 * and a static header for standalone pages (privacy policy).
 *
 * Pure presentation helpers: no database, no session, no other includes.
 * Safe to require from any page, including privacy_policy.php.
 */

if (defined('IZB_LAYOUT_HELPERS_LOADED')) {
    return;
}
define('IZB_LAYOUT_HELPERS_LOADED', true);

const IZB_REDESIGN_CSS_VERSION = '20261115';

function izb_layout_h($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/** Fonts + redesign stylesheet. Print in <head> AFTER Bootstrap and common.css. */
function izb_render_redesign_head(): string {
    $v = IZB_REDESIGN_CSS_VERSION;
    return <<<HTML
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Manrope:wght@600;700;800&display=swap&subset=cyrillic,cyrillic-ext,latin" rel="stylesheet">
<link href="/assets/css/redesign.css?v={$v}" rel="stylesheet">

HTML;
}

/** Normalised current path: "/about_us.php" and "/about_us" both become "/about_us". */
function izb_layout_current_path(): string {
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $path = preg_replace('~\.php$~', '', $path);
    if ($path === '/index' || $path === '') $path = '/';
    return rtrim($path, '/') ?: '/';
}

/**
 * Page title band.
 * Options: title (required), crumb, kicker, sub, image, image_alt, stat => [number, label],
 *          extra_html (trusted HTML under the subtitle), overlap (bool), heading_id.
 */
function izb_render_page_band(array $o): string {
    $title = (string)($o['title'] ?? '');
    $crumb = (string)($o['crumb'] ?? $title);
    $image = (string)($o['image'] ?? '/assets/images/hero_1.webp');
    $headingId = (string)($o['heading_id'] ?? 'page-heading');
    $classes = 'izb-band dark-section' . (!empty($o['overlap']) ? ' izb-band--overlap' : '');
    ob_start(); ?>
<section class="<?= izb_layout_h($classes) ?>" aria-labelledby="<?= izb_layout_h($headingId) ?>">
  <img class="izb-band-bg" src="<?= izb_layout_h($image) ?>" alt="<?= izb_layout_h($o['image_alt'] ?? '') ?>" fetchpriority="high">
  <div class="izb-wrap izb-band-in">
    <div>
      <ol class="izb-crumbs" aria-label="Път до страницата">
        <li><a href="/">Начало</a></li>
        <li aria-current="page"><?= izb_layout_h($crumb) ?></li>
      </ol>
      <?php if (!empty($o['kicker'])): ?><span class="izb-kicker"><span class="izb-dot"></span><?= izb_layout_h($o['kicker']) ?></span><?php endif; ?>
      <h1 id="<?= izb_layout_h($headingId) ?>"><?= izb_layout_h($title) ?></h1>
      <?php if (!empty($o['sub'])): ?><p class="izb-sub"><?= izb_layout_h($o['sub']) ?></p><?php endif; ?>
      <?= $o['extra_html'] ?? '' ?>
    </div>
    <?php if (!empty($o['stat'])): ?>
      <div class="izb-stat"><strong><?= izb_layout_h($o['stat'][0]) ?></strong><span><?= izb_layout_h($o['stat'][1]) ?></span></div>
    <?php endif; ?>
  </div>
</section>
<?php
    return ob_get_clean();
}

/** Subscriber notice used on /analyses and /videos for visitors without access. */
function izb_render_subscriber_notice(string $title, string $text, string $returnTo, bool $isLoggedIn): string {
    $subscribe = '/subscribe?return_to=' . rawurlencode($returnTo);
    $login = '/login?return_to=' . rawurlencode($returnTo);
    ob_start(); ?>
<div class="izb-notice">
  <div class="izb-notice-ico"><i class="fa-solid fa-lock" aria-hidden="true"></i></div>
  <div>
    <h2><?= izb_layout_h($title) ?></h2>
    <p><?= izb_layout_h($text) ?></p>
  </div>
  <div class="izb-notice-act">
    <a class="btn btn-primary" href="<?= izb_layout_h($subscribe) ?>">Абонирай се</a>
    <?php if (!$isLoggedIn): ?><span class="izb-already">Вече сте абонат? <a href="<?= izb_layout_h($login) ?>">Вход</a></span><?php endif; ?>
  </div>
</div>
<?php
    return ob_get_clean();
}

/**
 * Site footer. Keeps id="footer" and the <span id="current-year"> that existing page
 * scripts fill in (the year is also printed server-side so it is never empty).
 */
function izb_render_site_footer(): string {
    $year = date('Y');
    $links = [['/', 'Начало'], ['/questions', 'Въпроси'], ['/analyses', 'Анализи'], ['/videos', 'Видеа'], ['/archive', 'Архив'], ['/about_us.php', 'За нас']];
    ob_start(); ?>
<footer id="footer" class="izb-ftr dark-section" aria-labelledby="footer-heading">
  <div class="container">
    <div class="izb-ftr-grid">
      <div>
        <a class="izb-ftr-brand" href="/"><img src="/assets/images/logo.svg" alt="" width="36" height="36"><span>Избирател</span></a>
        <h2 id="footer-heading" class="visually-hidden">За ИзбирателБГ</h2>
        <p class="izb-ftr-about">ИзбирателБГ предоставя платформа за изразяване на обществено мнение без цензура. Ние питаме – ти отговаряш!</p>
      </div>
      <nav aria-label="Навигация във футъра">
        <h2>Навигация</h2>
        <ul>
          <?php foreach ($links as [$href, $label]): ?>
            <li><a href="<?= izb_layout_h($href) ?>"><?= izb_layout_h($label) ?></a></li>
          <?php endforeach; ?>
        </ul>
      </nav>
      <div>
        <h2>Контакти</h2>
        <div class="izb-ftr-contact">
          <address><i class="fas fa-map-marker-alt" aria-hidden="true"></i>София, България</address>
          <a href="tel:+359000000000"><i class="fas fa-phone" aria-hidden="true"></i>+359 000 000 000</a>
          <a href="mailto:support@example.com"><i class="fas fa-envelope" aria-hidden="true"></i>support@example.com</a>
          <a class="izb-ftr-map" href="https://www.google.com/maps/search/?api=1&amp;query=%D0%A1%D0%BE%D1%84%D0%B8%D1%8F%2C%20%D0%91%D1%8A%D0%BB%D0%B3%D0%B0%D1%80%D0%B8%D1%8F" target="_blank" rel="noopener">Отвори в Google Maps <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
        </div>
      </div>
    </div>
    <div class="izb-ftr-legal">
      <p>&copy; <span id="current-year"><?= $year ?></span> ИзбирателБГ. Всички права запазени.</p>
      <ul>
        <li><a href="/terms_and_conditions.php">Условия за ползване</a></li>
        <li><a href="/privacy_policy.php">Политика за поверителност</a></li>
        <li><a href="/delete_account.php">Изтриване на данни</a></li>
      </ul>
    </div>
  </div>
</footer>
<?php
    return ob_get_clean();
}

/**
 * Static guest header for standalone pages that must not load sessions, the database or
 * Bootstrap (privacy_policy.php). Same look as the main navigation; the mobile menu works
 * with CSS only.
 */
function izb_render_static_header(string $currentPath = ''): string {
    $links = [['/', 'Начало'], ['/questions', 'Въпроси'], ['/analyses', 'Анализи'], ['/videos', 'Видеа'], ['/archive', 'Архив'], ['/about_us.php', 'За нас']];
    $ret = rawurlencode($currentPath !== '' ? $currentPath : '/');
    ob_start(); ?>
<header class="izb-snav">
  <div class="izb-snav-bar">
    <a class="izb-snav-brand" href="/"><img src="/assets/images/logo.svg" alt="Лого" width="36" height="36"><span>Избирател</span></a>
    <input type="checkbox" id="izbSnavToggle" class="izb-snav-state">
    <label class="izb-snav-burger" for="izbSnavToggle" aria-label="Отвори менюто"><span></span><span></span><span></span></label>
    <nav class="izb-snav-nav" aria-label="Основна навигация">
      <ul>
        <?php foreach ($links as [$href, $label]): ?>
          <li><a href="<?= izb_layout_h($href) ?>"><?= izb_layout_h($label) ?></a></li>
        <?php endforeach; ?>
      </ul>
    </nav>
    <a class="izb-snav-login" href="/login?return_to=<?= $ret ?>">Вход</a>
    <a class="izb-snav-cta" href="/register.php?return_to=<?= $ret ?>">Регистрация</a>
  </div>
</header>
<?php
    return ob_get_clean();
}
