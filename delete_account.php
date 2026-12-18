<?php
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
$pageUrl = $baseUrl . '/delete_account.php';
$pageTitle = 'Изтриване на потребителски данни - ИзбирателБГ';
$metaDescription = 'Инструкции как да поискате изтриване на профил и лични данни в ИзбирателБГ, включително за потребители, влезли чрез Facebook или Google, и при активен абонамент със Stripe.';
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
  <meta property="og:image:alt" content="ИзбирателБГ - Изтриване на потребителски данни">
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
</head>
<body>
<header>
  <div class="wrap">
    <div class="hero-kicker">ИзбирателБГ</div>
    <h1>Изтриване на потребителски данни</h1>
    <p class="lead">Тази страница обяснява как можете да поискате изтриване на профила и личните си данни от ИзбирателБГ, включително ако използвате вход чрез Facebook или Google.</p>
  </div>
</header>

<main>
  <div class="wrap card">

    <p class="small-muted">Последна актуализация: 4 май 2026 г.</p>

    <h2>Как да поискате изтриване</h2>
    <ol>
      <li>Влезте в профила си в ИзбирателБГ.</li>
      <li>Отворете страницата <strong>Профил</strong>.</li>
      <li>Изберете функцията <strong>„Изтриване на профил“</strong> и потвърдете заявката.</li>
    </ol>

    <div class="note">
      Ако имате активен платен абонамент, той се маркира за прекратяване в Stripe в края на текущия платен период. Профилът и свързаните лични данни се премахват след края на абонамента. Ако нямате активен абонамент, профилът може да бъде изтрит незабавно.
    </div>

    <h3>Ако нямате достъп до профила си</h3>
    <p>Можете да изпратите заявка за изтриване на <a href="mailto:support@example.com">support@example.com</a>. Посочете имейл адреса, свързан с профила ви, за да можем да обработим заявката.</p>

    <h3>Потребители с Facebook Login</h3>
    <p>Ако сте използвали Facebook Login, можете също да премахнете достъпа на приложението от настройките на Facebook:</p>
    <ol>
      <li>Отворете Facebook и влезте в профила си.</li>
      <li>Отидете в <strong>Settings &amp; privacy</strong> → <strong>Settings</strong>.</li>
      <li>Изберете <strong>Apps and websites</strong>.</li>
      <li>Намерете <strong>Izbiratel.bg</strong> и изберете <strong>Remove</strong>.</li>
    </ol>

    <div class="warn">
      Премахването на приложението от Facebook прекратява достъпа му до вашия Facebook профил, но не винаги изтрива автоматично вашия профил в ИзбирателБГ. За пълно изтриване използвайте стъпките по-горе или ни пишете на support@example.com.
    </div>

    <h3>Какво се изтрива</h3>
    <p>При изтриване премахваме или анонимизираме личните данни, свързани с профила ви, като име, имейл адрес, идентификатори за социален вход, профилна снимка и други данни, които не сме задължени да пазим по закон.</p>
    <p>Възможно е да съхраним ограничена информация, когато това е необходимо за законови, счетоводни, платежни, защитни или технически цели.</p>

    <h3>Контакт</h3>
    <p>За въпроси относно изтриването на данни или поверителността се свържете с нас на <a href="mailto:support@example.com">support@example.com</a>.</p>
    <p>Вижте и нашата <a href="/privacy_policy.php">Политика за поверителност</a>.</p>

  </div>
</main>

<footer>
  <div class="footer-box">© <span id="year"></span> ИзбирателБГ · <a href="/privacy_policy.php">Политика за поверителност</a> · <a href="/delete_account.php">Изтриване на данни</a></div>
</footer>
<script>document.getElementById('year').textContent = new Date().getFullYear();</script>
</body>
</html>
