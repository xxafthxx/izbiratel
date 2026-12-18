<?php
require_once __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/app/nav_helpers.php';

// Function to generate dynamic meta description
function getMetaDescription() {
    return "Условия за ползване на ИзбирателБГ - правила за достъп, регистрация, плащания и използване на платформата.";
}

// Function to generate page title
function getPageTitle() {
    return "Условия за ползване - ИзбирателБГ";
}

// Function to generate absolute URL
function getAbsoluteUrl($path) {
    return "https://izbiratel.bg" . $path;
}
?>
<!DOCTYPE html>
<html lang="bg">
<head>
    <!-- Google Tag Manager -->
    <script async src="https://www.googletagmanager.com/gtag/js?id=GT-PBGXVPDL"></script>
    <script>
      window.dataLayer = window.dataLayer || [];
      function gtag(){dataLayer.push(arguments);}
      gtag('js', new Date());

      gtag('config', 'GT-PBGXVPDL');
    </script>
    <!-- End Google Tag Manager -->

    <meta charset="UTF-8">
    <title><?= htmlspecialchars(getPageTitle()) ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
<link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
<link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
<link rel="icon" type="image/png" sizes="16x16" href="/favicon-16x16.png">
<link rel="manifest" href="/site.webmanifest">

    <!-- Meta Description -->
    <meta name="description" content="<?= htmlspecialchars(getMetaDescription()) ?>">

    <!-- Meta Keywords (Optional) -->
    <meta name="keywords" content="за нас, ИзбирателБГ, обществено мнение, анкети, гласуване, социални въпроси">

    <!-- Canonical URL -->
    <link rel="canonical" href="<?= htmlspecialchars(getAbsoluteUrl($_SERVER['REQUEST_URI'])) ?>">

    <!-- Open Graph Meta Tags -->
    <meta property="og:title" content="<?= htmlspecialchars(getPageTitle()) ?>">
    <meta property="og:description" content="<?= htmlspecialchars(getMetaDescription()) ?>">
    <meta property="og:type" content="website">
    <meta property="og:url" content="<?= htmlspecialchars(getAbsoluteUrl($_SERVER['REQUEST_URI'])) ?>">
    <meta property="og:image" content="<?= htmlspecialchars(getAbsoluteUrl('/assets/images/og-image.jpg')) ?>">
    <meta property="og:site_name" content="ИзбирателБГ">
    <meta property="og:locale" content="bg_BG">

    <!-- Twitter Card Meta Tags -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?= htmlspecialchars(getPageTitle()) ?>">
    <meta name="twitter:description" content="<?= htmlspecialchars(getMetaDescription()) ?>">
    <meta name="twitter:image" content="<?= htmlspecialchars(getAbsoluteUrl('/assets/images/twitter-image.jpg')) ?>">

    <!-- Robots Meta Tag -->
    <meta name="robots" content="index, follow">

    <!-- Structured Data (JSON-LD) -->
    <script type="application/ld+json">
    {
      "@context": "https://schema.org",
      "@type": "WebSite",
      "name": "ИзбирателБГ",
      "url": "<?= htmlspecialchars(getAbsoluteUrl('/')) ?>",
      "potentialAction": {
        "@type": "SearchAction",
        "target": "<?= htmlspecialchars(getAbsoluteUrl('/search.php?q={search_term_string}')) ?>",
        "query-input": "required name=search_term_string"
      },
      "description": "ИзбирателБГ предоставя платформа за изразяване на обществено мнение чрез седмични въпроси. Гласувайте и вижте резултатите."
    }
    </script>

    <!-- Additional Structured Data for Organization -->
    <script type="application/ld+json">
    {
      "@context": "https://schema.org",
      "@type": "Organization",
      "name": "ИзбирателБГ",
      "url": "https://izbiratel.bg",
      "logo": "https://izbiratel.bg/assets/images/logo.png",
      "contactPoint": [{
        "@type": "ContactPoint",
        "telephone": "+359123456789",
        "contactType": "customer service",
        "email": "support@example.com"
      }],
      "sameAs": [
        "https://www.facebook.com/yourprofile",
        "https://twitter.com/yourprofile",
        "https://www.instagram.com/yourprofile"
      ]
    }
    </script>

    <!-- Bootstrap & FontAwesome -->
    <link rel="stylesheet" href="assets/vendor/fontawesome/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="/assets/css/common.css?v=20260425-nav5" rel="stylesheet"><?= izb_render_redesign_head() ?>

    <!-- Google Font -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;700&display=swap" rel="stylesheet">

    <!-- Favicon -->
    <link rel="icon" href="/assets/images/favicon.ico" type="image/x-icon">

    <!-- SEO Optimized Styles -->
    <style>
      /* Existing CSS Styles */

      body {
          font-family: 'Inter', sans-serif;
          margin: 0;
          padding: 0;
          color: rgb(46, 64, 87);
      }
      a {
          text-decoration: none;
          color:inherit;
      }

      /* Fixed navbar with transitions */
      .navbar {
          position: fixed;
          top: 0;
          width: 100%;
          z-index: 10;
          transition: background-color 0.3s;
      }
      .nav-link{
          opacity: 0.86;
          transition: all 0.15s ease;
      }
      .nav-link:hover{
          opacity: 1;
      }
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


      /* Color modes for the navbar: dark mode & light mode */
      .navbar-dark-mode,
      .navbar-light-mode {
          backdrop-filter: blur(5px);      
          -webkit-backdrop-filter: blur(5px); 
      }

      .navbar-dark-mode .navbar-brand,
      .navbar-dark-mode .navbar-nav .nav-link {
          color: #fff !important;
      }
      .navbar-light-mode .navbar-brand,
      .navbar-light-mode .navbar-nav .nav-link {
          color: #333 !important;
      }

      .navbar-dark-mode {
          background-color: rgba(0, 0, 0, 0.4);
          border-bottom: 1px solid rgba(255, 255, 255, 0.1); 
      }
      .navbar-light-mode {
          background-color: rgba(255, 255, 255, 0.6);
          border-bottom: 1px solid rgba(0, 0, 0, 0.1); 
      }
      .dropdown-menu{
          backdrop-filter: blur(5px);      
          -webkit-backdrop-filter: blur(5px); 
          background-color:rgba(255,255,255,0.8);
          padding-bottom: 0;
          padding-top:0;
          overflow: hidden;
      }
      .dropdown-item{
          padding-bottom: 0.5rem;
          padding-top:0.5rem;
      }
      .dropdown-divider{
          margin:0;
          padding: 0;
      }

      /* Hero Section Slideshow */
      .hero {
          position: relative;
          height: 50vh;
          display: flex;
          justify-content: center;
          align-items: center;
          text-align: center;
          overflow: hidden;
          color: #fff;
          background: #000 url('assets/images/hero_1.webp') no-repeat center center/cover; 
          text-shadow: 0 2px 4px rgba(0, 0, 0, 0.8);
      }

      .hero .slideshow {
          position: absolute;
          top: 0;
          left: 0;
          width: 100%;
          height: 100%;
          z-index: 0;
          overflow: hidden;
          visibility: hidden; 
      }

      .hero .slideshow img {
          position: absolute;
          top: 0;
          left: 0;
          width: 100%;
          height: 100%;
          object-fit: cover;
          opacity: 0;
          animation: fadeInOut 54s infinite; 
      }

      .hero .slideshow img:nth-child(1) {
          animation-delay: 0s; 
      }
      .hero .slideshow img:nth-child(2) {
          animation-delay: 6s; 
      }
      .hero .slideshow img:nth-child(3) {
          animation-delay: 12s;
      }
      .hero .slideshow img:nth-child(4) {
          animation-delay: 18s;
      }
      .hero .slideshow img:nth-child(5) {
          animation-delay: 24s;
      }
      .hero .slideshow img:nth-child(6) {
          animation-delay: 30s;
      }
      .hero .slideshow img:nth-child(7) {
          animation-delay: 36s;
      }
      .hero .slideshow img:nth-child(8) {
          animation-delay: 42s;
      }
      .hero .slideshow img:nth-child(9) {
          animation-delay: 48s;
      }

      @keyframes fadeInOut {
          0% {
              opacity: 0;
          }
          5% {
              opacity: 1;
          }
          85% {
              opacity: 1;
          }
          90% {
              opacity: 0;
          }
          100% {
              opacity: 0;
          }
      }

      .hero::before {
          content: '';
          position: absolute;
          top: 0;
          left: 0;
          width: 100%;
          height: 100%;
          background: radial-gradient(circle, rgba(0, 0, 0, 0.4) 60%, rgba(0, 0, 0, 0.8) 100%);
          z-index: 1;
          pointer-events: none;
      }

      .hero h1,
      .hero p {
          position: relative;
          z-index: 2;
      }

      .heading-group{
          display: flex;
          flex-direction: column;
          align-items: center;
          width: 100%;
      }
      .heading-dark{
          color: rgb(46, 64, 87);
          width: auto;
      }
      .h1-seperator{
          background-color: rgba(46, 64, 87,0.86);
          height:0.25rem;
          width:100%;
          border-bottom-left-radius: 20px;
          border-bottom-right-radius: 20px;
      }

         #privacy {
            padding: 100px 15px;
            background-color: #F9FAFB;
            color: #333;
        }
        #privacy .section-title {
            text-align: center;
            margin-bottom: 50px;
        }
        #privacy .section-title h2 {
            font-size: 2.5rem;
            margin-bottom: 20px;
        }
        #privacy .section-title p {
            font-size: 1.2rem;
            color: #666;
        }
        #privacy .content {
            max-width: 800px;
            margin: 0 auto;
            line-height: 1.6;
            font-size: 1.1rem;
        }
  #footer {
  background-color: #1a1a1a;
  color: #fff;
  padding: 60px 0;
}

#footer h5 {
  font-size: 1.1rem;
  border-bottom: 2px solid #fff;
  padding-bottom: 5px;
  margin-bottom: 15px;
}

#footer a {
  text-decoration: none;
  transition: color 0.3s;
}

#footer a:hover {
  color: #0197F6;
}

#footer ul {
  padding: 0;
  margin: 0;
  list-style: none;
}

#footer hr {
  border: none;
  height: 1px;
  background: #fff;
  opacity: 0.25;
}

#footer .row > div {
  padding: 0 15px; /* Equal horizontal padding for consistency */
}

      /* Responsive Adjustments */
      @media (max-width: 991.98px) {
          .btn-cstm{
              font-size:1.25rem;
              padding: 1rem 1.5rem;
          }
          .display-5{
              text-align: center;
          }
          .lead{
              font-size:1.1rem;
              line-height: 110%;
              text-align: center;
          }
      }

      /* Accessibility Enhancements */
      /* Removed any outline styles to prevent new dashed borders */

      /* Lazy Loading Images */
      img.lazy {
          opacity: 0;
          transition: opacity 0.3s ease-in;
      }
      img.lazy.loaded {
          opacity: 1;
      }
.content-container {
          max-width: 800px;
          margin: 0 auto;
          padding: 50px 15px;
          background: white;
          border-radius: 8px;
          box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
      }
      /* Lottie Toggler Visibility */
      .lottie-toggler {
          cursor: pointer;
          display: none;
          align-items: center;
          justify-content: center;
          width: 25px;
          height: 25px;
      }

      @media (max-width: 991.98px) {
          .lottie-toggler {
              display: flex;
          }
      }
    </style>
</head>
<body class="izb-rd">

<!-- Navbar starts in DARK mode -->
<?= izb_render_main_nav(['mode' => 'dark']); ?>

<!-- Title band -->
<?= izb_render_page_band([
    'title' => 'Условия за ползване',
    'kicker' => 'Правила на платформата',
    'sub' => 'Моля, прочетете тези условия внимателно преди да използвате ИзбирателБГ.',
    'image' => '/assets/images/hero_1.webp',
    'image_alt' => 'Нощна панорама на София',
    'heading_id' => 'hero-heading',
]) ?>

<section id="terms" class="izb-doc-sec light-section">
    <div class="izb-wrap">
        <article class="izb-doc content">
            <h3 class="izb-doc-first">1. Въведение</h3>
            <p>Тези условия уреждат използването на уебсайта и услугите на ИзбирателБГ („платформата“, „ние“, „нас“). С достъпа до платформата или използването на нейните услуги вие се съгласявате с настоящите условия.</p>

            <h3>2. Описание на услугата</h3>
            <p>ИзбирателБГ предоставя онлайн платформа за участие в анкети, преглед на резултати и изразяване на обществено мнение. Част от функциите могат да бъдат достъпни без регистрация, а други могат да изискват вход в профил или заплащане.</p>

            <h3>3. Регистрация и вход чрез Google</h3>
            <p>За достъп до определени функции може да е необходимо да влезете или да се регистрирате чрез Google. При вход чрез Google вие потвърждавате, че информацията, предоставена чрез вашия Google профил, е актуална и че имате право да използвате съответния профил.</p>
            <p>Обработването на информация от Google профил, включително име, имейл адрес, уникален Google идентификатор и профилна снимка, е описано подробно в нашата <a href="<?= htmlspecialchars(getAbsoluteUrl('/privacy_policy.php')) ?>">Политика за поверителност</a>.</p>

            <h3>4. Платени функции и цена</h3>
            <p>Някои функции или услуги в платформата могат да бъдат платени. Когато е приложимо, цената на месечния абонамент за нови абонати е 6 евро общо, освен ако на страницата за плащане изрично не е посочено друго.</p>
            <p>Преди извършване на плащане ще имате възможност да прегледате приложимата цена и основните условия за достъп. С потвърждаване на плащането вие се съгласявате да заплатите посочената сума.</p>

            <h3>5. Плащания</h3>
            <p>Плащанията се обработват чрез външен платежен доставчик. Ние не съхраняваме пълни данни за банкови карти или други платежни инструменти, освен ако изрично не е посочено друго. Можем да получаваме и съхраняваме информация, необходима за потвърждаване на плащането, като статус на плащането, дата, сума, валута и идентификатор на транзакцията.</p>
            <p>Достъпът до платена функция може да бъде предоставен след успешно потвърждение на плащането.</p>

            <h3>6. Възстановяване на суми</h3>
            <p>Поради естеството на дигиталните услуги, платените суми обикновено не подлежат на възстановяване след предоставяне на достъп до съответната функция или услуга, освен ако приложимото законодателство не изисква друго или ако ние изрично одобрим възстановяване.</p>
            <p>Ако считате, че е възникнала грешка при плащане, свържете се с нас на <a href="mailto:support@example.com">support@example.com</a>.</p>

            <h3>7. Правила за използване</h3>
            <p>При използване на платформата се съгласявате да не:</p>
            <ul>
                <li>използвате платформата по незаконен, измамен или злоупотребяващ начин;</li>
                <li>опитвате неоторизиран достъп до профили, системи или данни;</li>
                <li>публикувате или изпращате съдържание, което нарушава права на трети лица или приложими закони;</li>
                <li>пречите на нормалната работа, сигурността или достъпността на платформата.</li>
            </ul>

            <h3>8. Съдържание и резултати</h3>
            <p>Резултатите от анкети и друго съдържание в платформата са с информационна цел. Ние можем да променяме, ограничаваме или премахваме функционалности, съдържание или резултати, когато това е необходимо за сигурността, коректността или нормалната работа на платформата.</p>

            <h3>9. Прекратяване или ограничаване на достъпа</h3>
            <p>Можем временно или постоянно да ограничим достъпа до платформата или до определени функции, ако установим нарушение на тези условия, злоупотреба, технически риск или законово изискване.</p>

            <h3>10. Поверителност</h3>
            <p>Обработването на лични данни се извършва съгласно нашата <a href="<?= htmlspecialchars(getAbsoluteUrl('/privacy_policy.php')) ?>">Политика за поверителност</a>, която описва какви данни събираме, как ги използваме и какви права имате.</p>

            <h3>11. Ограничение на отговорността</h3>
            <p>Стремим се платформата да бъде достъпна, точна и сигурна, но не гарантираме, че тя ще работи без прекъсване, грешки или технически проблеми. Доколкото е позволено от закона, не носим отговорност за непреки вреди, пропуснати ползи или загуби, произтичащи от използването или невъзможността за използване на платформата.</p>

            <h3>12. Промени в условията</h3>
            <p>Запазваме правото да актуализираме тези условия. Промените ще бъдат публикувани на тази страница и ще влязат в сила от датата на публикуване, освен ако не е посочено друго.</p>

            <h3>13. Контакти</h3>
            <p>Ако имате въпроси относно тези условия, свържете се с нас на:</p>
            <ul>
                <li>Имейл: <a href="mailto:support@example.com">support@example.com</a></li>
                <li>Телефон: +359 000 000 000</li>
            </ul>
        </article>
    </div>
</section>

<!-- Footer (Dark) -->
<?= izb_render_site_footer() ?>


<!-- Scripts -->
<script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/bodymovin/5.9.6/lottie.min.js"></script>
<script>
  document.addEventListener("DOMContentLoaded", () => {
    const slideshow = document.querySelector(".hero .slideshow");
    if (!slideshow) return; // title band uses a single image
    const images = slideshow.querySelectorAll("img");

    let currentImageIndex = 0;
    setInterval(() => {
      images[currentImageIndex].classList.remove("loaded");
      currentImageIndex = (currentImageIndex + 1) % images.length;
      images[currentImageIndex].classList.add("loaded");
    }, 6000);
  });
</script>
    <script>
  // Dynamically set the current year in the footer
  document.getElementById("current-year").textContent = new Date().getFullYear();
</script>
</body>
</html>

