<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/premium_access.php';
require_once __DIR__ . '/layout_helpers.php';

function izb_current_username(): string { return trim((string)($_SESSION['username'] ?? '')); }
function izb_current_user_email(): string { return trim((string)($_SESSION['user_email'] ?? '')); }
function izb_current_avatar_url(): string { return trim((string)($_SESSION['avatar_url'] ?? '')); }
function izb_is_logged_in(): bool { return izb_current_user_id() > 0; }


function izb_nav_can_show_analyses(): bool {
    if (!izb_is_logged_in()) return false;
    if (izb_is_admin()) return true;
    global $pdo;
    if (!isset($pdo) || !($pdo instanceof PDO)) return false;
    try {
        return izb_user_has_premium($pdo, izb_current_user_id());
    } catch (Throwable $e) {
        error_log('Nav analyses access check failed: ' . $e->getMessage());
        return false;
    }
}

function izb_user_initials(): string {
    $name = izb_current_username();
    if ($name === '') return 'П';
    $parts = preg_split('/\s+/u', $name) ?: [];
    $initials = '';
    foreach ($parts as $part) {
        if ($part === '') continue;
        $initials .= mb_strtoupper(mb_substr($part, 0, 1));
        if (mb_strlen($initials) >= 2) break;
    }
    return $initials !== '' ? $initials : mb_strtoupper(mb_substr($name, 0, 1));
}

function izb_profile_href(string $returnTo = ''): string {
    $returnTo = $returnTo !== '' ? $returnTo : izb_safe_return_path($_SERVER['REQUEST_URI'] ?? '/', '/');
    $profilePath = dirname(__DIR__) . '/profile.php';
    if (is_file($profilePath)) {
        return '/profile.php';
    }
    return '/subscribe?return_to=' . urlencode($returnTo);
}

function izb_render_user_icon(): string {
    $avatarUrl = izb_current_avatar_url();
    $activeClass = izb_is_logged_in() ? ' izb-user-logged-in' : '';
    $ringStyle = izb_is_logged_in() ? ' style="border-color:#22c55e;box-shadow:0 0 0 3px rgba(34,197,94,.14);"' : '';
    if ($avatarUrl !== '' && preg_match('~^https?://~i', $avatarUrl)) {
        $safeUrl = htmlspecialchars($avatarUrl, ENT_QUOTES, 'UTF-8');
        return '<span class="izb-user-icon-wrap' . $activeClass . ' izb-user-has-avatar" aria-hidden="true"><span class="izb-user-icon-ring"' . $ringStyle . '><img class="izb-user-avatar-img" style="width:100%;height:100%;display:block;border-radius:50%;object-fit:cover;" src="' . $safeUrl . '" alt="" referrerpolicy="no-referrer" loading="lazy"></span></span>';
    }
    return '<span class="izb-user-icon-wrap' . $activeClass . '" aria-hidden="true"><span class="izb-user-icon-ring"' . $ringStyle . '><span class="izb-user-icon-svg"></span></span></span>';
}

function izb_render_mobile_nav_auth_items(): string {
    $returnTo = izb_safe_return_path($_SERVER['REQUEST_URI'] ?? '/', '/');
    $isLoggedIn = izb_is_logged_in();
    $profileUrl = $isLoggedIn ? izb_profile_href($returnTo) : '/login?return_to=' . urlencode($returnTo);
    ob_start(); ?>
        <li class="nav-item izb-mobile-profile-item d-lg-none order-first w-100">
            <a class="nav-link izb-mobile-profile-link w-100" href="<?= htmlspecialchars($profileUrl, ENT_QUOTES, 'UTF-8') ?>">
                <?php if ($isLoggedIn): ?>
                    <?= izb_render_user_icon() ?>
                    <span class="izb-mobile-profile-name"><?= htmlspecialchars(izb_current_username() ?: 'Профил', ENT_QUOTES, 'UTF-8') ?></span>
                <?php else: ?>
                    <span class="izb-mobile-login-label">Вход</span>
                <?php endif; ?>
            </a>
        </li>
        <?php if ($isLoggedIn && izb_is_admin()): ?>
            <li class="nav-item d-lg-none"><a class="nav-link" href="/upload_poll.php">Качи въпрос</a></li>
            <li class="nav-item d-lg-none"><a class="nav-link" href="/manage_polls.php">Управлявай въпроси</a></li>
            <li class="nav-item d-lg-none"><a class="nav-link" href="/upload_analysis.php">Качи анализ</a></li>
            <li class="nav-item d-lg-none"><a class="nav-link" href="/admin_videos.php">Видео синхронизация</a></li>
            <li class="nav-item d-lg-none"><a class="nav-link" href="/admin_video_stats.php">Статистика гледания</a></li>
            <li class="nav-item d-lg-none"><a class="nav-link" href="/admin_analysis_emails.php">Имейли за анализи</a></li>
            <li class="nav-item d-lg-none"><a class="nav-link" href="/admin_users.php">Admin users</a></li><li class="nav-item d-lg-none"><a class="nav-link" href="/admin_mail_test.php">Mail test</a></li>
        <?php endif; ?>
    <?php return ob_get_clean();
}

function izb_render_mobile_profile_link(): string {
    if (!izb_is_logged_in()) return '';
    $returnTo = izb_safe_return_path($_SERVER['REQUEST_URI'] ?? '/', '/');
    ob_start(); ?>
        <li class="nav-item d-lg-none"><a class="nav-link" href="<?= htmlspecialchars(izb_profile_href($returnTo), ENT_QUOTES, 'UTF-8') ?>">Профил</a></li>
    <?php return ob_get_clean();
}

function izb_render_mobile_cta_item(): string {
    $returnTo = izb_safe_return_path($_SERVER['REQUEST_URI'] ?? '/', '/');
    if (!izb_is_logged_in()) {
        $href = '/register.php?return_to=' . urlencode($returnTo);
        $label = 'Регистрация';
    } elseif (!izb_nav_can_show_analyses()) {
        $href = '/subscribe?return_to=' . urlencode($returnTo);
        $label = 'Абонирай се';
    } else {
        return '';
    }
    return '<li class="nav-item izb-nav-mobile-cta d-lg-none w-100"><a class="btn btn-primary izb-nav-cta" href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '">' . $label . '</a></li>';
}

function izb_render_mobile_logout_item(): string {
    if (!izb_is_logged_in()) return '';
    ob_start(); ?>
        <li class="nav-item izb-mobile-logout-item d-lg-none w-100 mt-2 pt-2">
            <a class="nav-link w-100" href="/logout.php">Изход</a>
        </li>
    <?php return ob_get_clean();
}

function izb_render_nav_auth_items(): string {
    static $izbAccountDropdownCounter = 0;
    $izbAccountDropdownCounter++;
    $accountDropdownId = 'accountDropdown' . $izbAccountDropdownCounter;
    $returnTo = izb_safe_return_path($_SERVER['REQUEST_URI'] ?? '/', '/');
    ob_start();
    if (!izb_is_logged_in()) { ?>
        <li class="nav-item izb-nav-actions-item d-none d-lg-flex">
            <div class="izb-nav-actions">
                <a class="izb-nav-login" href="/login?return_to=<?= urlencode($returnTo) ?>"><i class="fa-regular fa-user" aria-hidden="true"></i>Вход</a>
                <a class="btn btn-primary izb-nav-cta" href="/register.php?return_to=<?= urlencode($returnTo) ?>">Регистрация</a>
            </div>
        </li>
        <?php return ob_get_clean();
    }
    $username = htmlspecialchars(izb_current_username() ?: 'Профил', ENT_QUOTES, 'UTF-8');
    $email = htmlspecialchars(izb_current_user_email(), ENT_QUOTES, 'UTF-8');
    $isAdmin = izb_is_admin(); ?>
    <?php if (!izb_nav_can_show_analyses()): ?>
    <li class="nav-item izb-nav-actions-item d-none d-lg-flex">
        <div class="izb-nav-actions"><a class="btn btn-primary izb-nav-cta" href="/subscribe?return_to=<?= urlencode($returnTo) ?>">Абонирай се</a></div>
    </li>
    <?php endif; ?>
    <li class="nav-item dropdown izb-account-nav-item d-none d-lg-flex">
        <a class="nav-link d-flex align-items-center gap-2" href="#" id="<?= $accountDropdownId ?>" role="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Профил">
            <?= izb_render_user_icon() ?>
            <span class="d-none d-lg-inline-flex flex-column lh-1 align-items-start izb-desktop-profile-name" style="margin-left:.45rem;"><span style="font-size:.92rem;"><?= $username ?></span><span class="d-inline-flex align-items-center gap-1" style="font-size:.70rem;opacity:.75;"><span style="display:inline-block;width:7px;height:7px;border-radius:50%;background:#22c55e;"></span> Влязъл</span></span>
        </a>
        <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="<?= $accountDropdownId ?>">
            <li class="px-3 py-2"><div class="fw-semibold small"><?= $username ?></div><?php if ($email !== ''): ?><div class="text-muted" style="font-size:.8rem;"><?= $email ?></div><?php endif; ?></li>
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item" href="<?= htmlspecialchars(izb_profile_href($returnTo), ENT_QUOTES, 'UTF-8') ?>">Профил</a></li>
            <li><a class="dropdown-item" href="/subscribe?return_to=<?= urlencode($returnTo) ?>">Абонамент</a></li>
            <?php if ($isAdmin): ?><li><a class="dropdown-item" href="/upload_poll.php">Качи въпрос</a></li><li><a class="dropdown-item" href="/manage_polls.php">Управлявай въпроси</a></li><li><a class="dropdown-item" href="/upload_analysis.php">Качи анализ</a></li><li><a class="dropdown-item" href="/admin_videos.php">Видео синхронизация</a></li><li><a class="dropdown-item" href="/admin_video_stats.php">Статистика гледания</a></li><li><a class="dropdown-item" href="/admin_analysis_emails.php">Имейли за анализи</a></li><li><a class="dropdown-item" href="/admin_users.php">Admin users</a></li><li><a class="dropdown-item" href="/admin_mail_test.php">Mail test</a></li><?php endif; ?>
            <li><a class="dropdown-item" href="/logout.php">Изход</a></li>
        </ul>
    </li>
    <?php return ob_get_clean();
}


if (!function_exists('izb_render_main_nav')) {
    function izb_render_main_nav(array $options = []): string {
        $mode = (string)($options['mode'] ?? 'dark');
        $position = (string)($options['position'] ?? 'fixed');
        $modeClass = $mode === 'light' ? 'navbar-light-mode' : 'navbar-dark-mode';
        $positionClass = $position === 'sticky' ? 'sticky-top' : '';
        $positionStyle = $position === 'sticky' ? ' style="position:sticky;top:0;"' : '';
        $currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

        $links = [
            ['/', 'Начало'],
            ['/questions', 'Въпроси'],
        ];
        // Public catalogues; individual video playback remains premium-only.
        $links[] = ['/analyses', 'Анализи'];
        $links[] = ['/videos', 'Видеа'];
        $links[] = ['/archive', 'Архив'];
        $links[] = ['/about_us.php', 'За нас'];

        ob_start(); ?>
<nav id="mainNav" class="navbar navbar-expand-lg navbar-light <?= htmlspecialchars($modeClass . ' ' . $positionClass, ENT_QUOTES, 'UTF-8') ?>" aria-label="Основна навигация"<?= $positionStyle ?>>
  <div class="container">
    <a class="navbar-brand d-flex align-items-center" href="/">
      <img src="/assets/images/logo.svg" alt="Лого" width="36" height="36">
      <span>Избирател</span>
    </a>

    <button class="navbar-toggler lottie-toggler d-lg-none" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" aria-controls="navbarNav" aria-expanded="false" aria-label="Отвори менюто">
      <span class="navbar-toggler-icon" aria-hidden="true"></span>
      <div id="hamburgerLottie" style="width:25px;height:25px;display:block;"></div>
    </button>

    <div class="collapse navbar-collapse" id="navbarNav">
      <ul class="navbar-nav ms-auto align-items-lg-center izb-nav-list">
        <?= izb_render_mobile_nav_auth_items() ?>
        <?php foreach ($links as [$href, $label]):
            $isActive = izb_layout_current_path() === (rtrim(preg_replace('~\.php$~', '', $href), '/') ?: '/');
            $active = $isActive ? ' active' : '';
        ?>
          <li class="nav-item"><a class="nav-link<?= $active ?>" href="<?= htmlspecialchars($href, ENT_QUOTES, 'UTF-8') ?>"<?= $isActive ? ' aria-current="page"' : '' ?>><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></a></li>
        <?php endforeach; ?>
        <?= izb_render_mobile_profile_link() ?>
        <?= izb_render_mobile_logout_item() ?>
        <?= izb_render_mobile_cta_item() ?>
        <?= izb_render_nav_auth_items() ?>
      </ul>
    </div>
  </div>
</nav>
<?php return ob_get_clean();
    }
}
