<?php
require_once __DIR__ . '/app/layout_helpers.php'; // presentation only: no session, no database

function izb_public_env_value($key) {
    $envPath = __DIR__ . '/.env';
    if (!is_readable($envPath)) {
        return '';
    }

    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') {
            continue;
        }

        $parts = explode('=', $line, 2);
        if (count($parts) !== 2) {
            continue;
        }

        if (trim($parts[0]) !== $key) {
            continue;
        }

        return trim(trim($parts[1]), "\"'");
    }

    return '';
}

$baseUrl = 'https://izbiratel.bg';
$pageUrl = $baseUrl . '/privacy_policy.php';
$pageTitle = 'Политика за поверителност - ИзбирателБГ';
$metaDescription = 'Политика за поверителност на ИзбирателБГ: какви лични данни събираме, как използваме Google Login, Facebook Login и Stripe, и как можете да поискате изтриване на данните си.';
$ogImage = $baseUrl . '/og_image.jpg';
$facebookAppId = izb_public_env_value('FACEBOOK_APP_ID');
?>
<!DOCTYPE html>
<html lang="bg">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>
  <meta name="description" content="<?= htmlspecialchars($metaDescription, ENT_QUOTES, 'UTF-8') ?>">
  <meta name="robots" content="index,follow">
  <link rel="canonical" href="<?= htmlspecialchars($pageUrl, ENT_QUOTES, 'UTF-8') ?>">

  <meta property="og:title" content="<?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?>">
  <meta property="og:description" content="<?= htmlspecialchars($metaDescription, ENT_QUOTES, 'UTF-8') ?>">
  <meta property="og:type" content="website">
  <meta property="og:url" content="<?= htmlspecialchars($pageUrl, ENT_QUOTES, 'UTF-8') ?>">
  <meta property="og:image" content="<?= htmlspecialchars($ogImage, ENT_QUOTES, 'UTF-8') ?>">
  <meta property="og:image:secure_url" content="<?= htmlspecialchars($ogImage, ENT_QUOTES, 'UTF-8') ?>">
  <meta property="og:image:type" content="image/jpeg">
  <meta property="og:image:width" content="2560">
  <meta property="og:image:height" content="1707">
  <meta property="og:image:alt" content="ИзбирателБГ - Политика за поверителност">
  <meta property="og:site_name" content="ИзбирателБГ">
  <meta property="og:locale" content="bg_BG">
  <?php if ($facebookAppId !== ''): ?>
  <meta property="fb:app_id" content="<?= htmlspecialchars($facebookAppId, ENT_QUOTES, 'UTF-8') ?>">
  <?php endif; ?>

  <meta name="twitter:card" content="summary_large_image">
  <meta name="twitter:title" content="<?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?>">
  <meta name="twitter:description" content="<?= htmlspecialchars($metaDescription, ENT_QUOTES, 'UTF-8') ?>">
  <meta name="twitter:image" content="<?= htmlspecialchars($ogImage, ENT_QUOTES, 'UTF-8') ?>">

  <link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
  <link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
  <link rel="icon" type="image/png" sizes="16x16" href="/favicon-16x16.png">
  <link rel="manifest" href="/site.webmanifest">
  <link rel="stylesheet" href="/assets/vendor/fontawesome/css/all.min.css">
  <style>
    :root {
      --bg: #f5f7fb;
      --card: #ffffff;
      --text: #243447;
      --muted: #5d7186;
      --accent: #2e5bff;
      --border: #dbe4f0;
    }
    * { box-sizing: border-box; }
    body {
      margin: 0;
      font-family: Inter, Arial, Helvetica, sans-serif;
      background: var(--bg);
      color: var(--text);
      line-height: 1.65;
    }
    header {
      background: linear-gradient(135deg, #1b2740, #304a75);
      color: #fff;
      padding: 56px 20px;
    }
    .wrap { max-width: 920px; margin: 0 auto; }
    .hero-kicker {
      display: inline-block;
      background: rgba(255,255,255,.14);
      border: 1px solid rgba(255,255,255,.2);
      border-radius: 999px;
      padding: 6px 12px;
      font-size: 14px;
      margin-bottom: 16px;
    }
    h1 { margin: 0 0 10px; font-size: 36px; line-height: 1.15; }
    .lead { margin: 0; max-width: 760px; color: rgba(255,255,255,.92); }
    main { padding: 28px 20px 48px; }
    .card {
      background: var(--card);
      border: 1px solid var(--border);
      border-radius: 20px;
      box-shadow: 0 12px 34px rgba(16, 33, 62, 0.08);
      padding: 28px;
    }
    h2 { margin-top: 0; font-size: 24px; }
    h3 { margin-top: 28px; font-size: 18px; }
    ol, ul { padding-left: 22px; }
    .note {
      background: #eef4ff;
      border: 1px solid #cfe0ff;
      padding: 16px 18px;
      border-radius: 14px;
      margin: 16px 0;
    }
    .warn {
      background: #fff6eb;
      border: 1px solid #ffd8a8;
      padding: 16px 18px;
      border-radius: 14px;
      margin-top: 16px;
    }
    .small-muted { color: var(--muted); font-size: 14px; }
    a { color: var(--accent); }
    footer { padding: 0 20px 36px; }
    .footer-box {
      max-width: 920px;
      margin: 0 auto;
      color: var(--muted);
      font-size: 14px;
    }
  </style>
<?= izb_render_redesign_head() ?>
</head>
<body class="izb-rd">
<?= izb_render_static_header('/privacy_policy.php') ?>

<?= izb_render_page_band([
    'title' => 'Политика за поверителност',
    'kicker' => 'Защита на данните',
    'sub' => 'Тази страница обяснява как ИзбирателБГ събира, използва и защитава личните данни на потребителите, включително при вход чрез Google и Facebook и при плащания и абонаменти чрез Stripe.',
    'image' => '/assets/images/hero_1.webp',
    'extra_html' => '<div class="izb-band-row"><a class="izb-link-arrow" href="/delete_account.php">Изтриване на данни <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a></div>',
]) ?>

<main class="izb-doc-sec">
  <div class="izb-wrap"><article class="izb-doc">

    <p class="small-muted">Последна актуализация: 4 май 2026 г.</p>

    <h2>1. Кой администрира данните</h2>
    <p>ИзбирателБГ („ние“, „нашата платформа“) е онлайн платформа за публикуване на анкети, гласуване и преглед на резултати. За въпроси относно личните ви данни можете да се свържете с нас на <a href="mailto:support@example.com">support@example.com</a>.</p>

    <h3>2. Какви данни можем да събираме</h3>
    <ul>
      <li>Име, имейл адрес и данни за профила, които предоставяте при регистрация или вход.</li>
      <li>Данни от социален вход чрез Google или Facebook, когато сте разрешили това, например име, имейл адрес, уникален идентификатор и профилна снимка.</li>
      <li>Данни, свързани с вашия абонамент и плащанията ви, като Stripe customer ID, Stripe subscription ID, статус на абонамента и платежни събития.</li>
      <li>Технически данни като IP адрес, браузър, устройство, логове за сигурност и бисквитки, когато това е необходимо за работата и защитата на услугата.</li>
    </ul>

    <h3>3. За какво използваме данните</h3>
    <ul>
      <li>За създаване и управление на потребителски профили.</li>
      <li>За вход чрез имейл и парола, Google Login и Facebook Login.</li>
      <li>За обработка и управление на платени абонаменти чрез Stripe.</li>
      <li>За изпращане на служебни съобщения, свързани с профила, абонамента или сигурността.</li>
      <li>За предотвратяване на злоупотреби, измами и технически проблеми.</li>
    </ul>

    <h3>4. Google Login и Facebook Login</h3>
    <p>Когато влизате чрез Google или Facebook, получаваме само основните данни, които съответният доставчик ви позволява да споделите с нашето приложение. Използваме тези данни, за да създадем или свържем вашия профил и да ви позволим да влизате без отделна регистрация.</p>
    <p>Профилите, създадени чрез социален вход, не изискват допълнително потвърждение на имейла, когато имейл адресът е получен от Google или Facebook като част от успешния вход.</p>

    <h3>5. Stripe и абонаменти</h3>
    <p>Плащанията и абонаментите се обработват от Stripe. Ние не съхраняваме пълни данни за банкови карти на нашия сървър. Съхраняваме ограничени данни, необходими за управлението на абонамента, като Stripe идентификатори, статус на плащането и свързани събития от Stripe.</p>

    <div class="note">
      Ако поискате изтриване на профила си и имате активен абонамент, абонаментът се маркира за прекратяване в края на текущия платен период. Профилът и личните ви данни се премахват след края на абонамента. Ако нямате активен абонамент, профилът може да бъде изтрит незабавно.
    </div>

    <h3>6. С кого споделяме данни</h3>
    <p>Можем да споделяме данни само с доставчици, които са необходими за предоставянето на услугата, като Google, Meta/Facebook и Stripe, както и когато това се изисква по закон.</p>

    <h3>7. Колко дълго пазим данните</h3>
    <p>Пазим данните, докато профилът ви е активен или докато това е необходимо за предоставянето на услугата, изпълнение на законови задължения, разрешаване на спорове, защита от злоупотреби и счетоводни или платежни цели.</p>

    <h3>8. Как да поискате изтриване</h3>
    <p>Можете да поискате изтриване на профила и личните си данни по следните начини:</p>
    <ul>
      <li>като влезете в профила си и използвате функцията „Изтриване на профил“;</li>
      <li>като следвате инструкциите на страницата <a href="/delete_account.php">Изтриване на потребителски данни</a>;</li>
      <li>като ни пишете на <a href="mailto:support@example.com">support@example.com</a>.</li>
    </ul>

    <h3>9. Вашите права</h3>
    <p>Имате право да поискате достъп, коригиране, ограничаване или изтриване на личните ви данни, както и да възразите срещу определени форми на обработване, когато това е приложимо съгласно действащото законодателство.</p>

    <h3>10. Контакт</h3>
    <p>За въпроси относно поверителността, данните или абонаментите се свържете с нас на <a href="mailto:support@example.com">support@example.com</a>.</p>

  </article></div>
</main>

<?= izb_render_site_footer() ?>
</body>
</html>
