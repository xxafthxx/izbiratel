<?php
require_once __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/app/nav_helpers.php';

// Function to generate dynamic meta description
function getMetaDescription() {
    return "Научете повече за ИзбирателБГ - вашата платформа за изразяване на обществено мнение и участие в актуални анкети. Нашата мисия е да предоставим прозрачно и достъпно пространство за всеки.";
}

// Function to generate page title
function getPageTitle() {
    return "За Нас - ИзбирателБГ";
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
<link href="/assets/css/common.css?v=20260425-nav5" rel="stylesheet">
<?= izb_render_redesign_head() ?>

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

      /* About Us Section */
      #about-us {
          padding: 100px 0; 
          background-color: #F9FAFB;
          color: #333;
      }
      #about-us .section-title {
          text-align: center;
          margin-bottom: 50px;
      }
      #about-us .section-title h2 {
          font-size: 2.5rem;
          margin-bottom: 20px;
      }
      #about-us .section-title p {
          font-size: 1.2rem;
          color: #666;
      }
      #about-us .content {
          max-width: 800px;
          margin: 0 auto;
          line-height: 1.6;
          font-size: 1.1rem;
      }

      /* Footer (Dark) */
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
    'title' => 'За нас',
    'kicker' => 'Мисия и екип',
    'sub' => 'Научете повече за нашата мисия и екип.',
    'image' => '/assets/images/hero_1.webp',
    'image_alt' => 'Нощна панорама на София',
    'heading_id' => 'hero-heading',
]) ?>

<?php
  $aboutLoggedIn = izb_is_logged_in();
  $aboutHasAccess = $aboutLoggedIn && izb_nav_can_show_analyses();
  if (!$aboutLoggedIn) { $aboutCtaHref = '/register.php?return_to=%2Fabout_us'; $aboutCtaLabel = 'Регистрация'; }
  elseif (!$aboutHasAccess) { $aboutCtaHref = '/subscribe?return_to=%2Fabout_us'; $aboutCtaLabel = 'Абонирай се – 6 €'; }
  else { $aboutCtaHref = '/questions'; $aboutCtaLabel = 'Към въпросите'; }
?>
<!-- About Us Content -->
<section id="about-us" class="light-section izb-section" aria-labelledby="about-us-heading">
  <div class="izb-wrap" style="text-align:center">
    <h2 id="about-us-heading" class="izb-h2" style="max-width:22ch;margin:0 auto">Кои сме ние и какво правим?</h2>
  </div>
</section>

<section class="light-section izb-section" style="padding-top:0">
  <div class="izb-read">
    <div class="izb-eyebrow">Проблемът</div>
    <p class="izb-lede">В днешно време голяма част от социологическите проучвания не отразяват реалните нагласи на хората в България.</p>
    <p>Често резултатите са изкривени, поднесени избирателно или повлияни от външни фактори, което води до разминаване между това, което се показва, и това, което обществото действително мисли.</p>
  </div>
</section>

<section class="light-section izb-section izb-section--light">
  <div class="izb-read">
    <div class="izb-eyebrow">Промяната</div>
    <p class="izb-lede">Време е това да се промени. Време е ние – хората – да определяме какво е общественото мнение.</p>
    <p class="izb-pull">Без лъжи, без изкривяване на данните, без скрити интереси.</p>
    <p>Само реални въпроси и реални отговори, които показват истинската картина.</p>
  </div>
</section>

<section class="light-section izb-section">
  <div class="izb-how">
    <div class="izb-read">
      <div class="izb-eyebrow">Как работи</div>
      <h2 class="izb-h2">Абонаментът е нашият филтър</h2>
      <p>Платформата работи с абонамент от 6 евро на месец, който дава достъп до всички анкети и седмични обобщения с крайните резултати.</p>
      <p>Този модел не е случаен – той създава филтър, който ограничава ботове, фалшиви профили и спам, за да останат само реални хора с истинско мнение.</p>
    </div>
    <aside class="izb-price" aria-label="Абонамент">
      <div class="izb-price-amount">6 € <small>/ месец</small></div>
      <p>Достъп до всички анкети и седмични обобщения с крайните резултати.</p>
      <ul>
        <li><i class="fa-solid fa-robot" aria-hidden="true"></i>Ограничава ботове</li>
        <li><i class="fa-solid fa-user-slash" aria-hidden="true"></i>Ограничава фалшиви профили</li>
        <li><i class="fa-solid fa-ban" aria-hidden="true"></i>Ограничава спам</li>
      </ul>
      <a class="btn btn-primary" href="<?= htmlspecialchars($aboutCtaHref, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($aboutCtaLabel, ENT_QUOTES, 'UTF-8') ?></a>
    </aside>
  </div>
</section>

<section class="izb-section izb-principles dark-section" aria-label="Нашите принципи">
  <div class="izb-wrap">
    <div class="izb-eyebrow">Нашите принципи</div>
    <div class="izb-principles-grid">
      <div class="izb-stmt"><i class="fa-regular fa-eye" aria-hidden="true"></i><h2>Без лъжи. Без манипулации.</h2></div>
      <div class="izb-stmt"><i class="fa-regular fa-comments" aria-hidden="true"></i><h2>Ние питаме, ти отговаряш.</h2></div>
    </div>
  </div>
</section>

<section class="izb-cta-band izb-cta-band--blue izb-cta-band--center light-section" aria-labelledby="about-cta-title">
  <div class="izb-wrap">
    <h2 id="about-cta-title" class="izb-h2">Ние питаме – ти отговаряш!</h2>
    <p>Гласувайте по седмичните въпроси и вижте как мисли обществото.</p>
    <a class="btn btn-light btn-lg" href="/questions"><i class="fa-solid fa-square-poll-vertical me-2"></i>Към въпросите</a>
  </div>
</section>

<?= izb_render_site_footer() ?>
<!-- Scripts -->
<script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/bodymovin/5.9.6/lottie.min.js"></script>

<!-- SEO and Performance Enhancements -->
<script>
    document.addEventListener("DOMContentLoaded", () => {
        const slideshowContainer = document.querySelector(".hero .slideshow");
        if (!slideshowContainer) return; // title band uses a single image
        const images = [
            "<?= htmlspecialchars(getAbsoluteUrl('/assets/images/hero_1.webp')) ?>",
            "<?= htmlspecialchars(getAbsoluteUrl('/assets/images/hero_2.webp')) ?>",
            "<?= htmlspecialchars(getAbsoluteUrl('/assets/images/hero_3.webp')) ?>",
            "<?= htmlspecialchars(getAbsoluteUrl('/assets/images/hero_4.webp')) ?>",
            "<?= htmlspecialchars(getAbsoluteUrl('/assets/images/hero_5.webp')) ?>",
            "<?= htmlspecialchars(getAbsoluteUrl('/assets/images/hero_7.webp')) ?>",
            "<?= htmlspecialchars(getAbsoluteUrl('/assets/images/hero_8.webp')) ?>",
            "<?= htmlspecialchars(getAbsoluteUrl('/assets/images/hero_9.webp')) ?>",
        ];

        let loadedImages = 0;

        const preloadImage = (src) => {
            return new Promise((resolve) => {
                const img = new Image();
                img.src = src;
                img.onload = () => resolve(src);
                img.onerror = () => resolve(src);
            });
        };

        Promise.all(images.map(preloadImage)).then(() => {
            slideshowContainer.style.visibility = "visible";
        });
    });
</script>
<script>
    // Lottie Hamburger Animation
    const hamburgerAnimation = lottie.loadAnimation({
        container: document.getElementById('hamburgerLottie'),
        renderer: 'svg',
        loop: false,
        autoplay: false,
        path: '/assets/lottie/hamburger.json'
    });
    hamburgerAnimation.setSpeed(2);

    let isMenuOpen = false;

    $(document).ready(function () {
        $(".lottie-toggler").on("click", function () {
            if (isMenuOpen) {
                hamburgerAnimation.setDirection(-1);
                hamburgerAnimation.play();
            } else {
                hamburgerAnimation.setDirection(1);
                hamburgerAnimation.play();
            }
            isMenuOpen = !isMenuOpen;
            $("#navbarNav").collapse("toggle");
        });
    });

    // Navbar Color Toggling
    document.addEventListener('DOMContentLoaded', () => {
        const navbar = document.getElementById('mainNav');
        const hamburgerIcon = document.getElementById('hamburgerLottie');
        const sections = document.querySelectorAll('.dark-section, .light-section');
        const navbarHeight = 60;

        function updateNavbarAndIconColor() {
            let currentType = 'dark';

            for (let i = 0; i < sections.length; i++) {
                const rect = sections[i].getBoundingClientRect();
                if (rect.top <= navbarHeight && rect.bottom >= 0) {
                    currentType = sections[i].classList.contains('dark-section') ? 'dark' : 'light';
                    break;
                }
            }

            if (currentType === 'dark') {
                navbar.classList.add('navbar-dark-mode');
                navbar.classList.remove('navbar-light-mode');
                hamburgerIcon.style.filter = 'invert(0)';
            } else {
                navbar.classList.add('navbar-light-mode');
                navbar.classList.remove('navbar-dark-mode');
                hamburgerIcon.style.filter = 'invert(1)';
            }
        }

        window.addEventListener('scroll', updateNavbarAndIconColor, { passive: true });
        updateNavbarAndIconColor();
    });
</script>
<!-- Cookie Settings Modal -->
<div id="cookieSettingsModal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0, 0, 0, 0.7); z-index: 1000; color: #333;">
    <div style="max-width: 500px; margin: 100px auto; background: #fff; padding: 20px; border-radius: 8px;">
        <h2>Настройки за бисквитките</h2>
        <p>Моля, изберете кои категории бисквитки желаете да разрешите. Основните бисквитки са винаги активирани за правилната работа на сайта.</p>
        <form id="cookieSettingsForm">
            <div style="margin-bottom: 15px;">
                <input type="checkbox" id="essentialCookies" checked disabled>
                <label for="essentialCookies">Основни бисквитки (винаги активни)</label>
            </div>
            <div style="margin-bottom: 15px;">
                <input type="checkbox" id="analyticsCookies" checked>
                <label for="analyticsCookies">Аналитични бисквитки (Google Analytics)</label>
            </div>
            <div style="text-align: right;">
                <button type="button" id="saveEssentialOnly" style="background: transparent; color: #333; border: 1px solid #333; padding: 10px 20px; cursor: pointer; border-radius: 4px; margin-right: 10px;">
                    Само основни
                </button>
                <button type="button" id="saveWithSelected" style="background: rgb(102, 161, 130); color: #fff; border: none; padding: 10px 20px; cursor: pointer; border-radius: 4px;">
                    Запази настройки
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Cookie Disclaimer -->
<div id="cookieDisclaimer" style="position: fixed; bottom: 0; left: 0; width: 100%; background: rgba(0, 0, 0, 0.8); color: #fff; padding: 15px; text-align: center; font-size: 14px; z-index: 1000;">
    Нашият уебсайт използва "бисквитки" за подобряване на вашето изживяване. 
    <button id="manageCookies" style="margin-left: 10px; background: #0197F6; border: none; color: white; padding: 5px 10px; cursor: pointer; border-radius: 4px;">
        Настройки
    </button>
</div>


<script>
document.addEventListener('DOMContentLoaded', () => {
    const cookieDisclaimer = document.getElementById('cookieDisclaimer');
    const cookieSettingsModal = document.getElementById('cookieSettingsModal');
    const manageCookiesButton = document.getElementById('manageCookies');
    const saveEssentialOnlyButton = document.getElementById('saveEssentialOnly');
    const saveWithSelectedButton = document.getElementById('saveWithSelected');
    const analyticsCookiesCheckbox = document.getElementById('analyticsCookies');

    // Check if preferences exist in localStorage
    const existingPreferences = JSON.parse(localStorage.getItem('cookiePreferences'));

    if (!existingPreferences) {
        // Show the disclaimer if no preferences are saved
        cookieDisclaimer.style.display = 'block';
    } else {
        // Load and apply preferences
        loadCookies(existingPreferences);
        cookieDisclaimer.style.display = 'none'; // Hide disclaimer on load
    }

    // Open cookie settings modal
    manageCookiesButton.addEventListener('click', () => {
        cookieSettingsModal.style.display = 'block';
    });

    // Save only essential cookies
    saveEssentialOnlyButton.addEventListener('click', () => {
        const preferences = { analytics: false };
        savePreferences(preferences);
    });

    // Save selected cookie preferences
    saveWithSelectedButton.addEventListener('click', () => {
        const preferences = {
            analytics: analyticsCookiesCheckbox.checked,
        };
        savePreferences(preferences);
    });

    // Function to save preferences
    function savePreferences(preferences) {
        localStorage.setItem('cookiePreferences', JSON.stringify(preferences));
        cookieDisclaimer.style.display = 'none';
        cookieSettingsModal.style.display = 'none';
        loadCookies(preferences);
    }

    // Function to load cookies based on preferences
    function loadCookies(preferences) {
        if (preferences.analytics) {
            loadGoogleAnalytics();
        } else {
            // Optionally clear analytics cookies if needed
        }
    }
});

// Google Analytics loader function
function loadGoogleAnalytics() {
    window.dataLayer = window.dataLayer || [];
    function gtag() {
        dataLayer.push(arguments);
    }
    gtag('js', new Date());
    gtag('config', 'GT-PBGXVPDL'); // Replace with your Google Analytics ID
}

</script>
<script>
  // Dynamically set the current year in the footer
  document.getElementById("current-year").textContent = new Date().getFullYear();
</script>
</body>
</html>
