<?php
require_once __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/app/nav_helpers.php';
require_once __DIR__ . '/app/premium_access.php';
require_once __DIR__ . '/app/analysis_helpers.php';

$indexUserId = izb_current_user_id();
$indexUserHasSubscription = false;
if ($indexUserId > 0) {
    try {
        $indexUserHasSubscription = izb_subscription_has_active_access(izb_get_subscription($pdo, $indexUserId));
    } catch (Throwable $e) {
        error_log('Index subscription status error: ' . $e->getMessage());
        $indexUserHasSubscription = false;
    }
}

$indexUserHasAnalysisAccess = false;
if ($indexUserId > 0) {
    try {
        $indexUserHasAnalysisAccess = izb_user_has_premium($pdo, $indexUserId);
    } catch (Throwable $e) {
        error_log('Index analysis access error: ' . $e->getMessage());
    }
}

$indexLatestAnalyses = [];
try {
    izb_ensure_analyses_schema($pdo);
    $indexAnalysesStmt = $pdo->query("SELECT id, title, description, video_url, thumbnail_url, created_at FROM analyses WHERE is_published = 1 ORDER BY created_at DESC, id DESC LIMIT 5");
    $indexLatestAnalyses = $indexAnalysesStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    error_log('Index latest analyses error: ' . $e->getMessage());
}

$indexAnalysesListTarget = '/analyses'; // Listing is public; video access is still premium-only.

$heroCta = [
    'href' => getAbsoluteUrl('/register.php'),
    'label' => 'Регистрация',
    'icon' => 'fa-solid fa-user-plus',
    'aria' => 'Регистрация в ИзбирателБГ',
    'track_label' => 'Hero Registration',
    'track_action' => 'click_register_hero',
];

if ($indexUserId > 0 && !$indexUserHasSubscription) {
    $heroCta = [
        'href' => '/subscribe?return_to=' . urlencode('/#features'),
        'label' => 'Абонирай се',
        'icon' => 'fa-solid fa-credit-card',
        'aria' => 'Абонирай се за ИзбирателБГ',
        'track_label' => 'Hero Subscribe',
        'track_action' => 'click_subscribe_hero',
    ];
} elseif ($indexUserId > 0 && $indexUserHasSubscription) {
    $heroCta = [
        'href' => '#features',
        'label' => 'Виж въпросите',
        'icon' => 'fa-solid fa-angles-down',
        'aria' => 'Към седмичните въпроси',
        'track_label' => 'Hero Questions',
        'track_action' => 'click_questions_hero',
    ];
}

// Function to generate dynamic meta description (optional, based on site content)
function getMetaDescription() {
    // Ideally, this should be dynamic or based on site content.
    return "ИзбирателБГ предоставя платформа за изразяване на обществено мнение чрез седмични въпроси. Гласувайте и вижте резултатите.";
}

// Function to generate dynamic page title (optional)
function getPageTitle() {
    // You can make this dynamic based on page content or sections
    return "ИзбирателБГ - Платформа за Обществено Мнение";
}

// Modified function that returns a relative URL instead of an absolute one.
function getAbsoluteUrl($path) {
    return $path;
}
?>
<!DOCTYPE html>
<html lang="bg">
<head>
    <!-- Google Analytics 4 -->
    <script async src="https://www.googletagmanager.com/gtag/js?id=GT-PBGXVPDL"></script>
    <script>
        function loadGoogleAnalytics() {
            window.dataLayer = window.dataLayer || [];
            function gtag() {
                dataLayer.push(arguments);
            }
            gtag('js', new Date());
            gtag('config', 'GT-PBGXVPDL', {
                send_page_view: true
            });
        }

        function trackButtonClick(label, action) {
            if (window.gtag) {
                gtag('event', action, {
                    event_category: 'Button Click',
                    event_label: label,
                });
            }
        }

        function trackPageView(url) {
            if (window.gtag) {
                gtag('config', 'GT-PBGXVPDL', {
                    page_path: url
                });
            }
        }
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
    <meta name="keywords" content="обществено мнение, анкети, гласуване, ИзбирателБГ, социални въпроси">

    <!-- Canonical URL -->
    <link rel="canonical" href="<?= htmlspecialchars($_SERVER['REQUEST_URI']) ?>">

    <!-- Open Graph Meta Tags -->
    <meta property="og:title" content="<?= htmlspecialchars(getPageTitle()) ?>">
    <meta property="og:description" content="<?= htmlspecialchars(getMetaDescription()) ?>">
    <meta property="og:type" content="website">
    <meta property="og:url" content="<?= htmlspecialchars($_SERVER['REQUEST_URI']) ?>">
    <meta property="og:image" content="<?= htmlspecialchars(getAbsoluteUrl('/assets/images/og_image.jpg')) ?>">
    <meta property="og:site_name" content="ИзбирателБГ">
    <meta property="og:locale" content="bg_BG">

    <!-- Twitter Card Meta Tags -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?= htmlspecialchars(getPageTitle()) ?>">
    <meta name="twitter:description" content="<?= htmlspecialchars(getMetaDescription()) ?>">
    <meta name="twitter:image" content="<?= htmlspecialchars(getAbsoluteUrl('/assets/images/og_image.jpg')) ?>">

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
      "url": "<?= htmlspecialchars(getAbsoluteUrl('/')) ?>",
      "logo": "<?= htmlspecialchars(getAbsoluteUrl('/assets/images/logo.png')) ?>",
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
      html {
          scroll-behavior: smooth;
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



      /* Mobile navigation layout fixes */
      .izb-mobile-account-nav {
          margin-left: auto;
          margin-right: .45rem;
          min-height: 42px;
          flex-direction: row;
          align-items: center;
      }
      .izb-mobile-account-nav .dropdown-menu {
          position: absolute;
          right: 0;
          left: auto;
      }
      @media (max-width: 991.98px) {
          #navbarNav .navbar-nav {
              align-items: flex-start !important;
              text-align: left;
              margin-left: 0 !important;
              padding-top: .65rem;
              padding-bottom: .65rem;
          }
          #navbarNav .nav-item,
          #navbarNav .nav-link {
              width: 100%;
              justify-content: flex-start;
              text-align: left;
          }
          #navbarNav .izb-account-nav-item {
              display: none !important;
          }
          .navbar .container { position: relative; }
          .lottie-toggler { margin-left: 0; }
      }
      @media (min-width: 992px) {
          .izb-mobile-account-nav { display: none !important; }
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
          background-color: rgba(255, 255, 255, 0.8);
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
          height: 100vh;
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

      .hero .slideshow img:nth-child(1) { animation-delay: 0s; }
      .hero .slideshow img:nth-child(2) { animation-delay: 6s; }
      .hero .slideshow img:nth-child(3) { animation-delay: 12s; }
      .hero .slideshow img:nth-child(4) { animation-delay: 18s; }
      .hero .slideshow img:nth-child(5) { animation-delay: 24s; }
      .hero .slideshow img:nth-child(6) { animation-delay: 30s; }
      .hero .slideshow img:nth-child(7) { animation-delay: 36s; }
      .hero .slideshow img:nth-child(8) { animation-delay: 42s; }
      .hero .slideshow img:nth-child(9) { animation-delay: 48s; }

      @keyframes fadeInOut {
          0% { opacity: 0; }
          5% { opacity: 1; }
          85% { opacity: 1; }
          90% { opacity: 0; }
          100% { opacity: 0; }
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
      .hero p,
      .hero .hero-cta {
          position: relative;
          z-index: 2;
      }

      .hero .hero-cta {
          margin-top: 1.75rem;
          display: flex;
          justify-content: center;
          align-items: center;
          gap: 0.75rem;
          flex-wrap: wrap;
      }

      .hero .hero-register-btn {
          display: inline-flex;
          align-items: center;
          justify-content: center;
          min-width: 190px;
          padding: 0.95rem 1.65rem;
          border-radius: 999px;
          font-weight: 700;
          letter-spacing: 0.01em;
          box-shadow: 0 14px 34px rgba(0, 0, 0, 0.28);
          text-shadow: none;
      }

      .hero .hero-register-btn:hover,
      .hero .hero-register-btn:focus {
          transform: translateY(-1px);
          box-shadow: 0 18px 40px rgba(0, 0, 0, 0.34);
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

      /* Dynamic Polls (Light) */
      #features {
          min-height: 100vh;
          padding: 65px 0;
          background-color: #F3F5F7;
          color: #333;
      }
      .polls-wrapper{ margin-top:20px; }

      .home-analyses {
          margin-top: 3.5rem;
          padding-top: 3rem;
          border-top: 1px solid rgba(46, 64, 87, 0.12);
      }
      .home-analyses__header {
          display: flex;
          align-items: flex-end;
          justify-content: space-between;
          gap: 1.25rem;
          margin-bottom: 1.5rem;
      }
      .home-analyses__header h2 {
          margin: 0;
          font-weight: 800;
          letter-spacing: -0.03em;
      }
      .home-analyses__header p {
          margin: 0.45rem 0 0;
          color: #64748b;
          max-width: 42rem;
      }
      .home-analyses__grid {
          display: grid;
          grid-template-columns: repeat(3, minmax(0, 1fr));
          gap: 1.25rem;
      }
      .home-analysis-card {
          position: relative;
          min-width: 0;
          overflow: hidden;
          border-radius: 22px;
          border: 1px solid rgba(15, 23, 42, 0.1);
          background: #fff;
          box-shadow: 0 17px 42px rgba(15, 23, 42, 0.08);
          color: #172033;
          transition: transform 0.2s ease, box-shadow 0.2s ease, border-color 0.2s ease;
      }
      .home-analysis-card:hover,
      .home-analysis-card:focus-visible {
          color: #172033;
          transform: translateY(-4px);
          border-color: rgba(37, 99, 235, 0.25);
          box-shadow: 0 25px 58px rgba(15, 23, 42, 0.14);
      }
      .home-analysis-card:nth-child(1),
      .home-analysis-card:nth-child(2) {
          grid-column: span 1;
      }
      .home-analysis-card__content {
          height: 100%;
          display: flex;
          flex-direction: column;
          transition: filter 0.2s ease, transform 0.2s ease;
      }
      .home-analysis-card.is-locked .home-analysis-card__content {
          filter: blur(5px);
          transform: scale(1.015);
          user-select: none;
          pointer-events: none;
      }
      .home-analysis-card__media {
          position: relative;
          aspect-ratio: 16 / 9;
          overflow: hidden;
          background: linear-gradient(140deg, #172033 0%, #29466e 55%, #2563eb 100%);
      }
      .home-analysis-card__media::after {
          content: '';
          position: absolute;
          inset: 0;
          background: linear-gradient(180deg, transparent 42%, rgba(3, 8, 20, 0.68) 100%);
          pointer-events: none;
      }
      .home-analysis-card__media img {
          width: 100%;
          height: 100%;
          object-fit: cover;
          display: block;
          transition: transform 0.45s ease;
      }
      .home-analysis-card:hover .home-analysis-card__media img {
          transform: scale(1.04);
      }
      .home-analysis-card__fallback {
          position: absolute;
          inset: 0;
          display: grid;
          place-items: center;
          color: rgba(255, 255, 255, 0.88);
          font-size: 3rem;
      }
      .home-analysis-card__type {
          position: absolute;
          z-index: 2;
          top: 0.8rem;
          right: 0.8rem;
          display: inline-flex;
          align-items: center;
          gap: 0.4rem;
          padding: 0.42rem 0.7rem;
          border-radius: 999px;
          color: #fff;
          background: rgba(15, 23, 42, 0.76);
          backdrop-filter: blur(8px);
          font-size: 0.72rem;
          font-weight: 800;
      }
      .home-analysis-card__body {
          display: flex;
          flex-direction: column;
          flex: 1;
          gap: 0.7rem;
          padding: 1.15rem 1.2rem 1.25rem;
      }
      .home-analysis-card__title {
          margin: 0;
          font-size: 1.08rem;
          line-height: 1.3;
          font-weight: 800;
          letter-spacing: -0.02em;
      }
      .home-analysis-card__description {
          margin: 0;
          display: -webkit-box;
          -webkit-box-orient: vertical;
          -webkit-line-clamp: 3;
          overflow: hidden;
          color: #64748b;
          font-size: 0.9rem;
          line-height: 1.55;
      }
      .home-analysis-card__meta {
          display: flex;
          align-items: center;
          justify-content: space-between;
          gap: 0.75rem;
          margin-top: auto;
          padding-top: 0.35rem;
          color: #64748b;
          font-size: 0.78rem;
          font-weight: 700;
      }
      .home-analysis-card__meta i {
          color: #2563eb;
      }
      .home-analysis-card__lock {
          position: absolute;
          z-index: 5;
          inset: 0;
          display: flex;
          align-items: center;
          justify-content: center;
          padding: 1.1rem;
          background: rgba(15, 23, 42, 0.2);
          backdrop-filter: saturate(0.75);
      }
      .home-analysis-card__lock-panel {
          max-width: 250px;
          padding: 1.1rem 1.15rem;
          border: 1px solid rgba(255, 255, 255, 0.58);
          border-radius: 18px;
          background: rgba(255, 255, 255, 0.94);
          box-shadow: 0 18px 45px rgba(15, 23, 42, 0.28);
          text-align: center;
      }
      .home-analysis-card__lock-icon {
          width: 3rem;
          height: 3rem;
          margin: 0 auto 0.7rem;
          display: inline-flex;
          align-items: center;
          justify-content: center;
          border-radius: 50%;
          background: #172033;
          color: #fff;
          font-size: 1.2rem;
      }
      .home-analysis-card__lock-title {
          display: block;
          font-weight: 800;
          line-height: 1.2;
      }
      .home-analysis-card__lock-text {
          display: block;
          margin-top: 0.38rem;
          color: #64748b;
          font-size: 0.78rem;
          line-height: 1.4;
      }
      .home-analyses__empty {
          padding: 2.5rem 1.25rem;
          border: 1px dashed rgba(46, 64, 87, 0.25);
          border-radius: 22px;
          background: rgba(255, 255, 255, 0.72);
          color: #64748b;
          text-align: center;
      }

      /* Banner (Dark with Vignette) */
      #archive-banner {
          background: url('assets/images/archive_hero_2.webp') no-repeat center center/cover;
          color: #fff;
          text-shadow: 0 2px 4px rgba(0, 0, 0, 0.8);
          min-height: 80vh;
          height: 80vh;
          display: flex;
          align-items: center;
          position: relative;
          overflow: hidden;
          padding: 60px 0;
      }

      #archive-banner::before {
          content: '';
          position: absolute;
          top: 0;
          left: 0;
          width: 100%;
          height: 100%;
          background: radial-gradient(circle, rgba(0, 0, 0, 0.5) 60%, rgba(0, 0, 0, 0.9) 100%);
          z-index: 1;
          pointer-events: none;
      }

      #archive-banner h2,
      #archive-banner p,
      #archive-banner a {
          position: relative;
          z-index: 2;
      }
      .btn-cstm{
          font-size:1.75rem;
          padding: 1.25rem 1.75rem;
      }
      .display-5{ max-width: 50rem; }
      .display-6{ font-size: calc(2.275rem + 1.5vw); }
      .lead{
          font-size:1.5rem;
          line-height: 110%;
          opacity: 0.85;
          font-style: italic;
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
      #footer a { text-decoration: none; transition: color 0.3s; }
      #footer a:hover { color: #0197F6; }
      #footer ul { padding: 0; margin: 0; list-style: none; }
      #footer hr { border: none; height: 1px; background: #fff; opacity: 0.25; }
      #footer .row > div { padding: 0 15px; }

      /* Cards */
      .card {
          transition: transform 0.2s;
          border: none;
          position: relative;
          height: 100%;
          background-color: transparent;
          filter: drop-shadow(0px 0px 5px rgba(0,0,0,0.3));
      }
      .zindex-3{
          display: flex;
          flex-direction: column;
          position: relative;
          z-index: 3;
          flex-grow: 1;
          height: 100%;
      }
      .img-wrap {
          position: relative;
          width: 100%;
          aspect-ratio: 16 / 9;
          padding-top: 56.25%;
          overflow: hidden;
          border-top-right-radius: var(--bs-border-radius);
          border-top-left-radius: var(--bs-border-radius);
      }
      .img-wrap img {
          position: absolute;
          top: 0;
          left: 0;
          width: 100%;
          height: 100%;
          object-fit: cover;
          transition: transform 0.5s ease-out;
      }
      .img-wrap img:hover { transform: scale(1.05); }

      /* Lottie toggler for mobile menu */
      .lottie-toggler {
          cursor: pointer;
          display: none;
          align-items: center;
          justify-content: center;
          width: 25px;
          height: 25px;
      }
      .card-body {
          position: relative;
          display: flex;
          flex-direction: column;
          justify-content: space-between;
          min-height: 10rem;
          margin-top:0.65rem;
          background-color: white;
          border-radius: 0;
          border-bottom-left-radius: 6px;
      }
      .card-corner-style-psudo-r {
          position: absolute;
          bottom: -4px;
          right: -4px;
          height: 4rem;
          width: 6rem;
          border-right: solid 12px rgb(102, 161, 130);
          border-bottom: solid 12px rgb(102, 161, 130);
          border-radius: 0 5px 7px 15px;
          background-color: rgb(102, 161, 130);
          overflow: hidden;
          z-index: 1;
      }
      .card-corner-style-psudo-in-r {
          position: absolute;
          bottom: 0px;
          right: 0px;
          height: 5rem;
          width: 6rem;
          border-radius: 0 0 4px 0;
          background-color: white;
          overflow: hidden;
          z-index: 2;
      }
      .card-corner-style-psudo-l {
          position: absolute;
          top: -4px;
          left: -4px;
          height: 4rem;
          width: 6rem;
          border-left: solid 12px rgb(219, 84, 97);
          border-top: solid 12px rgb(219, 84, 97);
          border-radius: 7px 5px 0 5px;
          background-color: rgb(219, 84, 97);
          overflow: hidden;
          z-index: 1;
      }
      .card-corner-style-psudo-in-l {
          position: absolute;
          top: 0px;
          left: 0px;
          height: 5rem;
          width: 6rem;
          border-radius: 4px 0 0 0;
          background-color: white;
          overflow: hidden;
          z-index: 2;
      }
      .card-title { display: flex; margin-bottom: 0.6rem; }
      .card-lower-s {
          display: flex;
          margin-top: auto;
          padding-top: 0.5rem;
      }
      .btn-primary{
          background-color: rgb(46, 64, 87);
          color: white;
          transition: all 0.25s ease;
      }
      .btn-primary:hover{
          background-color: #0197F6;
          border-color: #0197F6;
      }
      .card-text-wrap { flex-grow: 1; display: flex; padding-bottom: 0.75rem; }
      .card-text {
          display: -webkit-box;
          -webkit-box-orient: vertical;
          -webkit-line-clamp: 3;
          overflow: hidden;
          text-overflow: ellipsis;
      }
      /* Responsive Adjustments */
      @media (max-width: 991.98px) {
          .home-analyses__grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
          .lottie-toggler { display: flex; }
          .btn-cstm{ font-size:1.25rem; padding: 1rem 1.5rem; }
          .display-5{ text-align: center; }
          .lead{ font-size:1.1rem; line-height: 110%; text-align: center; }
      }

      @media (max-width: 767.98px) {
          .home-analyses { margin-top: 2.5rem; padding-top: 2.35rem; }
          .home-analyses__header { align-items: flex-start; flex-direction: column; }
          .home-analyses__header .btn { width: 100%; }
          .home-analyses__grid { grid-template-columns: 1fr; gap: 1rem; }
          .home-analysis-card__lock-panel { max-width: 230px; padding: 0.95rem 1rem; }
          .hero .hero-cta {
              position: absolute;
              left: 50%;
              bottom: max(2rem, env(safe-area-inset-bottom));
              transform: translateX(-50%);
              margin-top: 0;
              width: 100%;
              padding: 0 1rem;
          }
          .hero .hero-register-btn {
              width: 100%;
              max-width: 320px;
              min-width: 0;
              padding: 0.9rem 1.25rem;
          }
      }

      /* Lazy Loading Images */
      img.lazy { opacity: 0; transition: opacity 0.3s ease-in; }
      img.lazy.loaded { opacity: 1; }

      /* Chevrons Lottie Animation */
      .chevrons-animation {
          cursor: pointer;
          margin-left: auto;
          margin-right: auto;
          transform: rotate(90deg);
          width: 100px;
          height: 100px;
          filter: invert(1);
          z-index: 2;
      }
    </style>
</head>
<body class="izb-rd">

<?= izb_render_main_nav(['mode' => 'dark']); ?>

<section id="hero" class="hero izb-hero dark-section" aria-labelledby="hero-heading">
  <div class="slideshow">
    <img src="<?= htmlspecialchars(getAbsoluteUrl('/assets/images/hero_1.webp')) ?>" alt="Слайд 1" class="lazy" data-src="<?= htmlspecialchars(getAbsoluteUrl('/assets/images/hero_1.webp')) ?>">
    <img src="<?= htmlspecialchars(getAbsoluteUrl('/assets/images/hero_2.webp')) ?>" alt="Слайд 2" class="lazy" data-src="<?= htmlspecialchars(getAbsoluteUrl('/assets/images/hero_2.webp')) ?>">
    <img src="<?= htmlspecialchars(getAbsoluteUrl('/assets/images/hero_3.webp')) ?>" alt="Слайд 3" class="lazy" data-src="<?= htmlspecialchars(getAbsoluteUrl('/assets/images/hero_3.webp')) ?>">
    <img src="<?= htmlspecialchars(getAbsoluteUrl('/assets/images/hero_4.webp')) ?>" alt="Слайд 4" class="lazy" data-src="<?= htmlspecialchars(getAbsoluteUrl('/assets/images/hero_4.webp')) ?>">
    <img src="<?= htmlspecialchars(getAbsoluteUrl('/assets/images/hero_5.webp')) ?>" alt="Слайд 5" class="lazy" data-src="<?= htmlspecialchars(getAbsoluteUrl('/assets/images/hero_5.webp')) ?>">
    <img src="<?= htmlspecialchars(getAbsoluteUrl('/assets/images/hero_7.webp')) ?>" alt="Слайд 7" class="lazy" data-src="<?= htmlspecialchars(getAbsoluteUrl('/assets/images/hero_7.webp')) ?>">
    <img src="<?= htmlspecialchars(getAbsoluteUrl('/assets/images/hero_8.webp')) ?>" alt="Слайд 8" class="lazy" data-src="<?= htmlspecialchars(getAbsoluteUrl('/assets/images/hero_8.webp')) ?>">
    <img src="<?= htmlspecialchars(getAbsoluteUrl('/assets/images/hero_9.webp')) ?>" alt="Слайд 9" class="lazy" data-src="<?= htmlspecialchars(getAbsoluteUrl('/assets/images/hero_9.webp')) ?>">
  </div>
  <div class="izb-wrap">
    <span class="izb-kicker"><span class="izb-dot"></span>Платформа за обществено мнение</span>
    <h1 id="hero-heading">Истинска социология</h1>
    <p class="izb-sub">Ние питаме – ти отговаряш! <strong>Без цензура. Това е!</strong></p>
    <div class="hero-cta izb-hero-cta">
      <a href="<?= htmlspecialchars($heroCta['href'], ENT_QUOTES, 'UTF-8') ?>" class="btn btn-primary btn-lg hero-register-btn" aria-label="<?= htmlspecialchars($heroCta['aria'], ENT_QUOTES, 'UTF-8') ?>" onclick="trackButtonClick('<?= htmlspecialchars($heroCta['track_label'], ENT_QUOTES, 'UTF-8') ?>', '<?= htmlspecialchars($heroCta['track_action'], ENT_QUOTES, 'UTF-8') ?>')">
        <i class="<?= htmlspecialchars($heroCta['icon'], ENT_QUOTES, 'UTF-8') ?> me-2"></i> <?= htmlspecialchars($heroCta['label'], ENT_QUOTES, 'UTF-8') ?>
      </a>
      <?php if ($heroCta['href'] !== '#features'): ?>
        <a class="izb-link-arrow" href="#features">Виж седмичните въпроси <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
      <?php endif; ?>
    </div>
    <div id="chevronsLottie" class="chevrons-animation" aria-hidden="true"></div>
  </div>
</section>

<div class="izb-trust">
  <ul>
    <li><i class="fa-solid fa-square-poll-vertical" aria-hidden="true"></i>Нов въпрос всяка седмица</li>
    <li><i class="fa-solid fa-circle-play" aria-hidden="true"></i>Видео анализи на резултатите</li>
    <li><i class="fa-regular fa-folder-open" aria-hidden="true"></i>Архив на предишните въпроси</li>
    <li><i class="fa-solid fa-location-dot" aria-hidden="true"></i>Независима платформа от София</li>
  </ul>
</div>

<section id="features" class="light-section scrolling-up-paralax izb-section" aria-labelledby="weekly-title">
  <div class="izb-wrap">
    <div class="izb-split">
      <div class="izb-photo r-4-3">
        <img id="izbWeeklyPhoto" src="/assets/images/hero_poll.webp" alt="Илюстрация към седмичния въпрос" loading="lazy">
      </div>
      <div>
        <div class="izb-eyebrow">Гласувай</div>
        <h2 id="weekly-title" class="izb-h2">Седмични въпроси</h2>
        <p class="izb-lead">Всяка седмица задаваме нов въпрос. Ти отговаряш с глас и виждаш как мисли обществото.</p>
        <div id="izbWeeklyVote"></div>
      </div>
    </div>
    <div class="izb-qgrid" id="pollsContainer" aria-label="Други активни въпроси">
      <!-- More active polls are added here by the page script -->
    </div>
  </div>
</section>

<section class="izb-section izb-section--light light-section" aria-labelledby="home-analyses-title">
  <div class="izb-wrap">
    <div class="izb-an-head">
      <div>
        <div class="izb-eyebrow">Анализи</div>
        <h2 id="home-analyses-title" class="izb-h2">Последни анализи</h2>
        <p class="izb-lead">Вижте последните 5 видео анализа и контекста зад резултатите от анкетите.</p>
      </div>
      <a class="btn btn-primary btn-lg" href="<?= htmlspecialchars($indexAnalysesListTarget, ENT_QUOTES, 'UTF-8') ?>">
        <i class="fa-solid fa-layer-group me-2"></i>Всички анализи
      </a>
    </div>

    <?php if (!$indexLatestAnalyses): ?>
      <div class="izb-empty">
        <span class="izb-empty-ico"><i class="fa-regular fa-chart-bar"></i></span>
        <h3>Все още няма публикувани анализи.</h3>
        <p>Последните анализи ще се появят тук след публикуването им.</p>
      </div>
    <?php else: ?>
      <div class="izb-han-grid">
        <?php foreach ($indexLatestAnalyses as $indexAnalysisIndex => $indexAnalysis):
          $indexAnalysisId = (int)$indexAnalysis['id'];
          $indexAnalysisPath = '/analysis?id=' . $indexAnalysisId;
          $indexSubscribePath = '/subscribe?return_to=' . rawurlencode($indexAnalysisPath);
          if ($indexUserHasAnalysisAccess) {
              $indexAnalysisHref = $indexAnalysisPath;
          } elseif ($indexUserId > 0) {
              $indexAnalysisHref = $indexSubscribePath;
          } else {
              $indexAnalysisHref = '/register.php?return_to=' . rawurlencode($indexSubscribePath);
          }
          $indexAnalysisDescription = trim(strip_tags(izb_analysis_normalize_text($indexAnalysis['description'] ?? '')));
          if ($indexAnalysisDescription === '') {
              $indexAnalysisDescription = 'Видео анализ и допълнителен контекст към актуалните обществени теми.';
          }
          if (mb_strlen($indexAnalysisDescription) > 145) {
              $indexAnalysisDescription = mb_substr($indexAnalysisDescription, 0, 145) . '…';
          }
          $indexAnalysisDate = !empty($indexAnalysis['created_at']) ? date('d.m.Y', strtotime((string)$indexAnalysis['created_at'])) : '';
          $indexAnalysisIso = !empty($indexAnalysis['created_at']) ? date('Y-m-d', strtotime((string)$indexAnalysis['created_at'])) : '';
          $indexLocked = !$indexUserHasAnalysisAccess;
        ?>
          <a class="izb-han<?= $indexAnalysisIndex === 0 ? ' feat' : '' ?><?= $indexLocked ? ' is-locked' : '' ?>" href="<?= htmlspecialchars($indexAnalysisHref, ENT_QUOTES, 'UTF-8') ?>" aria-label="<?= $indexLocked ? 'Регистрация и абонамент за достъп до анализа: ' . izb_analysis_h($indexAnalysis['title']) : 'Отвори анализа: ' . izb_analysis_h($indexAnalysis['title']) ?>">
            <div class="izb-han-media">
              <?php if (!empty($indexAnalysis['thumbnail_url'])): ?>
                <img src="<?= izb_analysis_h($indexAnalysis['thumbnail_url']) ?>" alt="" loading="lazy">
              <?php else: ?>
                <span class="izb-an-fallback" aria-hidden="true"><i class="fa-solid fa-chart-line"></i></span>
              <?php endif; ?>
            </div>
            <div class="izb-han-body">
              <div class="izb-tags"><span class="izb-tag">Анализ</span><?php if ($indexAnalysisDate !== ''): ?><time datetime="<?= $indexAnalysisIso ?>"><?= htmlspecialchars($indexAnalysisDate, ENT_QUOTES, 'UTF-8') ?></time><?php endif; ?></div>
              <h3><?= izb_analysis_h($indexAnalysis['title']) ?></h3>
              <p><?= htmlspecialchars($indexAnalysisDescription, ENT_QUOTES, 'UTF-8') ?></p>
              <?php if ($indexLocked): ?>
                <div class="izb-lockbox"><i class="fa-solid fa-lock" aria-hidden="true"></i><span><b>Заключен</b><?= $indexUserId > 0 ? 'Натиснете, за да активирате достъп за 6 € месечно.' : 'Натиснете за регистрация, след което ще продължите към плащането.' ?></span></div>
              <?php else: ?>
                <span class="izb-an-go">Гледай анализа <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></span>
              <?php endif; ?>
            </div>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>

<section class="izb-cta-band dark-section" aria-labelledby="archive-teaser-title">
  <img class="izb-band-bg" src="/assets/images/archive_hero_2.webp" alt="" loading="lazy">
  <div class="izb-wrap">
    <div class="izb-eyebrow">Архив</div>
    <h2 id="archive-teaser-title" class="izb-h2">Разгледайте как е гласувало обществото по стари въпроси</h2>
    <p>Открийте архив от предишни теми и вижте какви са били техните отговори.</p>
    <a href="/archive" class="btn btn-light btn-lg"><i class="fa-regular fa-folder me-2"></i>Архив</a>
  </div>
</section>

<section class="izb-section light-section" aria-labelledby="home-about-title">
  <div class="izb-wrap">
    <div class="row gx-3 gx-lg-5 gy-5 align-items-center">
      <div class="col-lg-6">
        <div class="izb-photo">
          <img src="/assets/images/hero_1.webp" alt="Нощна панорама на София" loading="lazy">
          <span class="izb-chip"><i class="fa-solid fa-location-dot" aria-hidden="true"></i>София, България</span>
        </div>
      </div>
      <div class="col-lg-6">
        <div class="izb-eyebrow">За нас</div>
        <h2 id="home-about-title" class="izb-h2">Обществено мнение без цензура</h2>
        <p class="izb-lead">ИзбирателБГ предоставя платформа за изразяване на обществено мнение без цензура. Ние питаме – ти отговаряш!</p>
        <a class="btn btn-primary btn-lg mt-4" href="/about_us.php">Научи повече</a>
      </div>
    </div>
  </div>
</section>

<?php if ($indexUserId <= 0): ?>
<section class="izb-cta-band izb-cta-band--blue izb-cta-band--center light-section" aria-labelledby="home-register-title">
  <div class="izb-wrap">
    <h2 id="home-register-title" class="izb-h2">Регистрация</h2>
    <p>Създайте профил, за да гласувате в активните анкети и да следите текущите резултати.</p>
    <a class="btn btn-light btn-lg" href="/register.php?return_to=%2F" onclick="trackButtonClick('Bottom Registration', 'click_register_bottom')"><i class="fa-solid fa-user-plus me-2"></i>Регистрация</a>
  </div>
</section>
<?php endif; ?>

<?= izb_render_site_footer() ?>

<!-- Scripts -->
<script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="/assets/js/izb-cards.js?v=20261115"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/bodymovin/5.9.6/lottie.min.js"></script>

<script>
    document.addEventListener("DOMContentLoaded", () => {
        const slideshowContainer = document.querySelector(".hero .slideshow");
        const images = [
            "<?= htmlspecialchars(getAbsoluteUrl('/assets/images/hero_1.webp')) ?>",
            "<?= htmlspecialchars(getAbsoluteUrl('/assets/images/hero_2.webp')) ?>",
            "<?= htmlspecialchars(getAbsoluteUrl('/assets/images/hero_3.webp')) ?>",
            "<?= htmlspecialchars(getAbsoluteUrl('/assets/images/hero_4.webp')) ?>",
            "<?= htmlspecialchars(getAbsoluteUrl('/assets/images/hero_5.webp')) ?>",
            "<?= htmlspecialchars(getAbsoluteUrl('/assets/images/hero_7.webp')) ?>",
            "<?= htmlspecialchars(getAbsoluteUrl('/assets/images/hero_8.webp')) ?>",
            "<?= htmlspecialchars(getAbsoluteUrl('/assets/images/hero_9.webp')) ?>"
        ];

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

    function escapePollHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, char => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[char]));
    }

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

        // ✅ Load polls dynamically
        $.ajax({
            url: '/backend/fetch_polls_7.php',
            method: 'GET',
            dataType: 'json',
            success: function (data) {
                IzbCards.renderWeekly(data, { voteId: 'izbWeeklyVote', photoId: 'izbWeeklyPhoto', gridId: 'pollsContainer' });
                lazyLoadImages();
            },
            error: function () {
                const vote = document.getElementById('izbWeeklyVote');
                if (vote) vote.innerHTML = '<div class="izb-vote izb-empty izb-tricolor"><span class="izb-empty-ico"><i class="fa-solid fa-triangle-exclamation"></i></span><h3>Неуспешно зареждане</h3><p>Моля, опитай отново след малко.</p></div>';
            }
        });
    });

    // Lazy Loading Images
    function lazyLoadImages() {
        const lazyImages = document.querySelectorAll('img.lazy');

        if ('IntersectionObserver' in window) {
            const imageObserver = new IntersectionObserver((entries) => {
                entries.forEach(entry => {
                    if (entry.isIntersecting) {
                        const img = entry.target;
                        img.src = img.dataset.src;
                        img.onload = () => img.classList.add('loaded');
                        img.classList.remove('lazy');
                        imageObserver.unobserve(img);
                    }
                });
            });

            lazyImages.forEach(img => imageObserver.observe(img));
        } else {
            lazyImages.forEach(img => {
                img.src = img.dataset.src;
                img.onload = () => img.classList.add('loaded');
                img.classList.remove('lazy');
            });
        }
    }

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

<script>
    // Chevrons Lottie Animation
    const chevronsContainer = document.getElementById('chevronsLottie');
    const chevronsAnimation = lottie.loadAnimation({
        container: chevronsContainer,
        renderer: 'svg',
        loop: true,
        autoplay: true,
        path: '/assets/lottie/chevrons.json'
    });
    chevronsAnimation.setSpeed(1);
    document.addEventListener("DOMContentLoaded", () => {
        const chevronsLottie = document.getElementById('chevronsLottie');
        const nextSection = document.querySelector('#features');
        const offset = 1;

        chevronsLottie.addEventListener('click', () => {
            if (nextSection) {
                const sectionPosition = nextSection.getBoundingClientRect().top + window.pageYOffset;
                window.scrollTo({
                    top: sectionPosition + offset,
                    behavior: 'smooth'
                });
            }
        });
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

    const existingPreferences = JSON.parse(localStorage.getItem('cookiePreferences'));

    if (!existingPreferences) {
        cookieDisclaimer.style.display = 'block';
    } else {
        loadCookies(existingPreferences);
        cookieDisclaimer.style.display = 'none';
    }

    manageCookiesButton.addEventListener('click', () => {
        cookieSettingsModal.style.display = 'block';
    });

    saveEssentialOnlyButton.addEventListener('click', () => {
        const preferences = { analytics: false };
        savePreferences(preferences);
    });

    saveWithSelectedButton.addEventListener('click', () => {
        const preferences = { analytics: analyticsCookiesCheckbox.checked };
        savePreferences(preferences);
    });

    function savePreferences(preferences) {
        localStorage.setItem('cookiePreferences', JSON.stringify(preferences));
        cookieDisclaimer.style.display = 'none';
        cookieSettingsModal.style.display = 'none';
        loadCookies(preferences);
    }

    function loadCookies(preferences) {
        if (preferences.analytics) {
            loadGoogleAnalytics();
        }
    }
});

function loadGoogleAnalytics() {
    window.dataLayer = window.dataLayer || [];
    function gtag() { dataLayer.push(arguments); }
    gtag('js', new Date());
    gtag('config', 'GT-PBGXVPDL');
}
</script>

<script>
  document.getElementById("current-year").textContent = new Date().getFullYear();
</script>

</body>
</html>
