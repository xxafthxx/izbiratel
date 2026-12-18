<?php
require_once __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/app/nav_helpers.php';
require_once __DIR__ . '/backend/db_connection.php';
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

// Function to generate absolute URL (replace with your actual domain)
function getAbsoluteUrl($path) {
    // Ensure to replace 'izbiratel.bg' with your actual domain
    return "https://izbiratel.bg" . $path;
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

    <!-- Slick Carousel CSS -->
    <link rel="stylesheet" type="text/css" href="https://cdn.jsdelivr.net/npm/slick-carousel@1.8.1/slick/slick.css"/>
    <link rel="stylesheet" type="text/css" href="https://cdn.jsdelivr.net/npm/slick-carousel@1.8.1/slick/slick-theme.css"/>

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
        body {
            font-family: 'Inter', sans-serif;
            margin: 0;
            padding: 0;
            color: rgb(46, 64, 87);
            background-color: rgb(243, 245, 247);
        }
        a {
            text-decoration: none;
            color: inherit;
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
            .navbar .container {
                position: relative;
            }
            .lottie-toggler {
                margin-left: 0;
            }
        }
        @media (min-width: 992px) {
            .izb-mobile-account-nav {
                display: none !important;
            }
        }



        /* Navbar Color Modes */
        .navbar-dark-mode,
        .navbar-light-mode {
            backdrop-filter: blur(5px);      /* BLUR effect */
            -webkit-backdrop-filter: blur(5px); /* Safari support */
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
            border-bottom: 1px solid rgba(255, 255, 255, 0.1); /* Subtle bottom border */
        }
        .navbar-light-mode {
            background-color: rgba(255, 255, 255, 0.6);
            border-bottom: 1px solid rgba(0, 0, 0, 0.1); /* Subtle bottom border */
        }
        .dropdown-menu{
            backdrop-filter: blur(5px);      /* BLUR effect */
            -webkit-backdrop-filter: blur(5px); /* Safari support */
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
        .green-l { color: #6ee298; }
        .red-l { color: #E6193B; }

        /* Hero Section */
        .hero {
            position: relative;
            height: 50vh;
            display: flex;
            justify-content: center;
            align-items: center;
            text-align: center;
            overflow: hidden;
            color: #fff;
            text-shadow: 0 2px 4px rgba(0, 0, 0, 0.8);
            background: #000 url('assets/images/archive_hero_2.webp') no-repeat center center/cover; /* Default placeholder */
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

        .hero h1 {
            font-size: 3rem;
            font-weight: bold;
        }

        .hero p {
            font-size: 1.5rem;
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
        .h1-seperator-red{
            background-color: rgb(219, 84, 97);
            height:0.25rem;
            width:100%;
            border-bottom-left-radius: 20px;
            border-bottom-right-radius: 20px;
        }

        /* Banner (Dark) */
        #archive-banner {
            background: url('assets/images/banner.png') no-repeat center center/cover;
            color: #fff;
            text-shadow: 0 2px 4px rgba(0, 0, 0, 0.8);
            min-height: 80vh;
            height: 80vh; /* Ensure consistent height */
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

        /* Footer Styles */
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

        /* Cards */
        .card {
            transition: transform 0.2s;
            border: none;
            position: relative;
            background-color: transparent;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            height: 100%;
            padding-bottom: 20px;
            padding-top:20px;
            filter: drop-shadow(0px 0px 5px rgba(0,0,0,0.3));
        }
        .zindex-3{
            display: flex;
            flex-direction: column;
            position: relative;
            z-index: 3;
            flex-grow: 1; /* Ensures all titles have the same height */
            height: 100%;
            justify-content: space-between;
        }
        .img-wrap {
            overflow: hidden;
            border-top-right-radius: var(--bs-border-radius);
            border-top-left-radius: var(--bs-border-radius);
            height: 240px; /* Consistent height */
        }
        /* Keep long URLs/text inside poll cards */
        .card-body,
        .card-text-wrap,
        .card-title,
        .card-text {
            min-width: 0;
            max-width: 100%;
        }
        .card-title,
        .card-text {
            overflow-wrap: anywhere;
            word-break: break-word;
            hyphens: auto;
        }

        @media (max-width: 768px) { /* Mobile devices */
            .img-wrap{
                overflow: hidden;
                border-top-right-radius: var(--bs-border-radius);
                border-top-left-radius: var(--bs-border-radius);
                height:50vh;
            }
        }
        .img-wrap img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform 0.5s ease-out;
        }

        .img-wrap img:hover {
            transform: scale(1.05); /* Subtle hover effect */
        }

        /* Lottie toggler for mobile menu */
        .lottie-toggler {
            cursor: pointer;
            display: none;
            align-items: center;
            justify-content: center;
            width: 25px;
            height: 25px;
        }
        #mobileSlider{
            height: 100%;
        }
        #desktopGrid{
            padding-top:20px;
        }
        #desktopGrid .row {
            display: flex;
            flex-wrap: wrap;
        }
        #desktopGrid .col-md-4 {
            display: flex;
            flex-direction: column;
            margin-bottom: 1.5rem; /* Consistent spacing */
        }

        /* Equal-height desktop poll cards */
        #desktopGrid .row { align-items: stretch; }
        #desktopGrid .col-md-4,
        #desktopGrid .poll-card,
        #desktopGrid .card {
            display: flex;
            flex-direction: column;
        }
        #desktopGrid .poll-card {
            width: 100%;
            height: 100%;
            flex: 1 1 auto;
        }
        #desktopGrid .card {
            width: 100%;
            min-height: 100%;
        }
        #desktopGrid .card-body {
            flex: 1 1 auto;
            display: flex;
            flex-direction: column;
        }
        #desktopGrid .zindex-3 {
            flex: 1 1 auto;
            display: flex;
            flex-direction: column;
        }
        #desktopGrid .card-lower-s { margin-top: auto; }

        .card-body {
            position: relative;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            flex-grow: 1;
            margin-top: 1.25rem;
            background-color: white;
            border-radius: 0;
            border-bottom-left-radius: 6px;
            padding: 20px; /* Consistent padding */
        }

        /* Corner Styles */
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

        .card-title {
            margin-bottom: 0;
            display: flex;
            font-size: 1.25rem; /* Consistent font size */
            font-weight: bold;
            color: rgb(46, 64, 87); /* Matching color */
        }

        .card-lower-s {
            display: flex;
            flex-direction: row;
            justify-content: space-between;
            align-items: center;
            margin-top: auto;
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
        .vote-icon{
            margin-right:0.5rem;
            opacity: 0.5;
            transition: all 0.25s ease;
        }
        .btn-primary:hover .vote-icon{
            opacity: 0.8;
        }
        .btn-cstm{
            font-size:1.75rem;
            padding: 1.25rem 1.75rem;
        }
        .lead{
            font-size:1.5rem;
            line-height: 110%;
            opacity: 0.85;
        }
        .card-text-wrap {
            padding-bottom: 1rem;
            display: flex;
            flex-grow: 1;
        }

        .card-text {
            display: -webkit-box;
            overflow: hidden;
            text-overflow: ellipsis;
            -webkit-line-clamp: 3; /* Limit text to 3 lines */
            -webkit-box-orient: vertical;
            font-size: 1rem; /* Consistent font size */
            color: rgb(46, 64, 87);
        }
        .user-icon{
            font-size:1.5rem;
        }
        @media (max-width: 991.98px) {
            .lottie-toggler {
                display: flex;
            }

            .display-5{
                text-align: center;
            }
            .btn-cstm{
                font-size:1.25rem;
                padding: 1rem 1.5rem;
            }
            .lead{
                font-size:1.1rem;
                line-height: 110%;
                text-align: center;
            }
        }
        .poll-section{
            position: relative;
            min-height:100vh;
            padding-top:4.5rem;
            display: flex;
            flex-direction: column;
            flex-grow: 1;
        }
        /* Hide slider on desktop and display polls as a grid layout */
        @media (min-width: 992px) {
            #pollsContainer {
                display: none; /* Hide slider on desktop */
            }
            .poll-section{
                height:auto;
                padding-bottom:3rem;
            }
            #desktopGrid .col-md-4 {
                display: flex;
                flex-direction: column;
            }
            .card{
                padding-bottom: 30px;
                padding-top:0;
            }
            .card-body{
                margin-top:0.65rem;
                padding-bottom:1rem;
            }
            .card-lower-s{
                padding-top:1rem;
                margin-top: auto;
            }
            .slick-initialized {
                display: none !important;
            }
        }
        @media (min-width: 768px) {
            .poll-section{
                height:auto;
                padding-bottom:3rem;
            }
        }
        #pollsContainer {
            display: flex;
            overflow: hidden;
            margin-left:-20px;
            height: 100%;
        }
        .slick-slide {
            display: flex !important; 
            margin-right: 0.75rem;
        }
        .slick-track {
            height: 99%;
        }
        .slick-prev, .slick-next {
            color: #333;
        }
        .slick-prev::before, .slick-next::before {
            font-size: 24px;
        }
        .slick-list{
            padding-left:33px;
        }

        /* Archive Banner Button Icon */
        #archive-banner .btn i {
            margin-right: 0.15rem;
        }

        .archive-paywall {
            max-width: 760px;
            margin: 0 auto;
            padding: 34px 24px;
            border-radius: 28px;
            background: rgba(255,255,255,.94);
            border: 1px solid rgba(148,163,184,.22);
            box-shadow: 0 24px 70px rgba(15,23,42,.1);
            text-align: center;
        }
        .archive-paywall-icon {
            width: 58px;
            height: 58px;
            margin: 0 auto 16px;
            border-radius: 20px;
            display: grid;
            place-items: center;
            background: #eef4ff;
            color: #2563eb;
            font-size: 1.45rem;
        }
        .archive-paywall h2 {
            font-weight: 800;
            color: rgb(46, 64, 87);
            margin-bottom: 10px;
        }
        .archive-paywall p {
            color: #64748b;
            max-width: 560px;
            margin: 0 auto 20px;
        }

        /* Additional Styles if needed */
    </style>
</head>
<body class="izb-rd">

<!-- Navbar starts in DARK mode (hero is dark) -->
<?= izb_render_main_nav(['mode' => 'dark']); ?>

<?= izb_render_page_band([
    'title' => 'Архив',
    'kicker' => 'Резултати от анкети',
    'sub' => 'Архив от предишни въпроси и техните отговори.',
    'image' => '/assets/images/archive_hero_2.webp',
]) ?>

<!-- Polls Section -->
<section id="pollsSection" class="poll-section light-section izb-section izb-section--light izb-polls">
    <div class="izb-wrap">
        <div class="izb-list-head">
            <div>
                <div class="izb-eyebrow">Минали въпроси</div>
                <h2 class="izb-h2">Как отговори обществото</h2>
            </div>
            <div class="dropdown izb-sort">
                <button class="izb-sort-btn" type="button" id="archiveSortBtn" data-bs-toggle="dropdown" data-bs-offset="0,8" aria-expanded="false" aria-label="Подреди архива">
                    <i class="fa-solid fa-arrow-down-wide-short" aria-hidden="true"></i>
                    <span id="archiveSortLabel">Първо най-новите</span>
                    <i class="fa-solid fa-chevron-down izb-sort-caret" aria-hidden="true"></i>
                </button>
                <ul class="dropdown-menu dropdown-menu-end izb-sort-menu" aria-labelledby="archiveSortBtn">
                    <li><button class="dropdown-item" type="button" data-sort="newest"><i class="fa-solid fa-check" aria-hidden="true"></i>Първо най-новите</button></li>
                    <li><button class="dropdown-item" type="button" data-sort="oldest"><i class="fa-solid fa-check" aria-hidden="true"></i>Първо най-старите</button></li>
                    <li><button class="dropdown-item" type="button" data-sort="votes"><i class="fa-solid fa-check" aria-hidden="true"></i>Най-много гласове</button></li>
                </ul>
            </div>
        </div>
    </div>
    
    <!-- Mobile Slider -->
    <div id="mobileSlider" class="d-md-none">
        <div id="pollsContainer" class="slick-slider">
            <!-- Slider content loaded dynamically -->
        </div>
    </div>

    <!-- Desktop Grid Layout -->
    <div id="desktopGrid" class="d-none d-md-block izb-wrap">
        <div class="row">
            <!-- Grid content loaded dynamically -->
        </div>
    </div>
</section>



<?= izb_render_site_footer() ?>


<!-- Scripts -->
<script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="/assets/js/izb-cards.js?v=20261115"></script>
<script src="https://cdn.jsdelivr.net/npm/slick-carousel/slick/slick.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/bodymovin/5.9.6/lottie.min.js"></script>
<script>
    $(document).ready(function () {
        let pollsData = [];
        let isSliderInitialized = false;

        // Function to generate a poll card
        function generatePollCard(poll) {
            return IzbCards.archiveCard(poll);
        }

        // Function to load polls
        function loadPolls() {
            $.ajax({
                url: '/backend/fetch_polls_archive.php',
                method: 'GET',
                dataType: 'json',
                success: function (data) {
                    pollsData = Array.isArray(data) ? data : []; // Store data for reuse
                    sortPolls(currentSort);
                    renderPolls();
                },
                error: function () {
                    alert('Грешка при зареждане на въпросите.');
                }
            });
        }

        // Function to render polls based on viewport size
        // Sorting (archive sort control). Works on the already loaded data; no extra requests.
        const ARCHIVE_SORTS = ['newest', 'oldest', 'votes'];
        let currentSort = (function () {
            const fromUrl = new URLSearchParams(window.location.search).get('sort');
            return ARCHIVE_SORTS.indexOf(fromUrl) !== -1 ? fromUrl : 'newest';
        })();

        function pollTime(poll) {
            const value = String(poll.ends_at || poll.end_date || poll.created_at || '').replace(' ', 'T');
            const t = Date.parse(value);
            return isNaN(t) ? 0 : t;
        }

        function sortPolls(mode) {
            if (!Array.isArray(pollsData)) return;
            pollsData.sort(function (a, b) {
                if (mode === 'votes') {
                    return (parseInt(b.total_votes, 10) || 0) - (parseInt(a.total_votes, 10) || 0) || pollTime(b) - pollTime(a);
                }
                return mode === 'oldest' ? pollTime(a) - pollTime(b) : pollTime(b) - pollTime(a);
            });
        }

        function applySort(mode) {
            if (ARCHIVE_SORTS.indexOf(mode) === -1) mode = 'newest';
            currentSort = mode;
            sortPolls(mode);
            // Rebuild the mobile slider from scratch with the new order
            if (isSliderInitialized) {
                $('#pollsContainer').slick('unslick');
                isSliderInitialized = false;
            }
            renderPolls();
            if (typeof lazyLoadImages === 'function') lazyLoadImages();
            try {
                const url = new URL(window.location.href);
                if (mode === 'newest') url.searchParams.delete('sort'); else url.searchParams.set('sort', mode);
                window.history.replaceState(null, '', url.pathname + url.search + url.hash);
            } catch (e) { /* older browsers: sorting still works, URL just isn't updated */ }
        }

        function syncSortMenu() {
            const items = document.querySelectorAll('.izb-sort-menu [data-sort]');
            items.forEach(function (item) {
                const active = item.getAttribute('data-sort') === currentSort;
                item.classList.toggle('active', active);
                item.setAttribute('aria-current', active ? 'true' : 'false');
                if (active) {
                    const label = document.getElementById('archiveSortLabel');
                    if (label) label.textContent = item.textContent.trim();
                }
            });
        }

        $(function () {
            syncSortMenu();
            document.querySelectorAll('.izb-sort-menu [data-sort]').forEach(function (item) {
                item.addEventListener('click', function () {
                    const mode = this.getAttribute('data-sort');
                    if (mode !== currentSort) applySort(mode);
                    syncSortMenu();
                    const btn = document.getElementById('archiveSortBtn');
                    if (btn) btn.focus();
                });
            });
        });

        function renderPolls() {
            if (!Array.isArray(pollsData) || pollsData.length === 0) {
                $('#desktopGrid .row').html('<div class="col-12">' + IzbCards.emptyArchive() + '</div>');
                $('#desktopGrid').removeClass('d-none').show();
                $('#mobileSlider').hide();
                return;
            }
            const windowWidth = $(window).width();
            const isMobile = windowWidth < 992; // Bootstrap's lg breakpoint is 992px
            const sliderContainer = $('#pollsContainer');
            const gridContainer = $('#desktopGrid .row');

            if (isMobile) {
                // Initialize slider if not already initialized
                if (!isSliderInitialized) {
                    sliderContainer.empty(); // Clear existing content
                    pollsData.forEach(poll => {
                        sliderContainer.append(generatePollCard(poll));
                    });
                    sliderContainer.slick({
                        infinite: false,
                        slidesToShow: 1.2,
                        slidesToScroll: 1,
                        arrows: true, // Enable arrows for better navigation on mobile
                        dots: false,   // Enable dots for navigation
                        responsive: [
                            {
                                breakpoint: 768,
                                settings: {
                                    slidesToShow: 1.1,
                                    slidesToScroll: 1
                                }
                            }
                        ],
                        accessibility: true // Ensure accessibility is enabled
                    });
                    isSliderInitialized = true;

                    // After initializing Slick, manage tabindex
                    manageFocusableElements();
                }
                // Show slider and hide grid
                $('#mobileSlider').show();
                $('#desktopGrid').hide();
            } else {
                // Destroy slider if initialized
                if (isSliderInitialized) {
                    sliderContainer.slick('unslick');
                    isSliderInitialized = false;
                }
                // Populate grid
                gridContainer.empty(); // Clear existing content
                pollsData.forEach(poll => {
                    // Wrap each poll card in a Bootstrap column
                    gridContainer.append('<div class="col-md-4 mb-4">' + generatePollCard(poll) + '</div>');
                });

                // Optionally, add spacer divs if the number of polls isn't a multiple of 3
                const remainingCards = pollsData.length % 3;
                if (remainingCards === 1) {
                    gridContainer.append('<div class="col-md-4"></div><div class="col-md-4"></div>');
                } else if (remainingCards === 2) {
                    gridContainer.append('<div class="col-md-4"></div>');
                }

                // Show grid and hide slider
                $('#desktopGrid').show();
                $('#mobileSlider').hide();
            }

            // Initialize lazy loading after rendering
            lazyLoadImages();
        }

        // Function to manage tabindex of focusable elements based on slide visibility
        function manageFocusableElements() {
            // Iterate over each slide
            $('.slick-slide').each(function () {
                const isHidden = $(this).attr('aria-hidden') === 'true';
                if (isHidden) {
                    // Disable focus for all focusable elements within hidden slides
                    $(this).find('.focusable').attr('tabindex', '-1');
                } else {
                    // Enable focus for all focusable elements within active slides
                    $(this).find('.focusable').removeAttr('tabindex');
                }
            });
        }

        // Event listener after slide change to manage tabindex
        $('#pollsContainer').on('afterChange', function (event, slick, currentSlide) {
            manageFocusableElements();
        });

        // Initial load
        loadPolls();

        // Handle window resize with debounce
        let resizeTimer;
        $(window).on('resize', function () {
            clearTimeout(resizeTimer);
            resizeTimer = setTimeout(function () {
                renderPolls();
            }, 250); // Adjust the debounce delay as needed
        });

        // ========================
        // Lazy Loading Images
        // ========================
        function lazyLoadImages() {
            const lazyImages = document.querySelectorAll('img.lazy');

            if ('IntersectionObserver' in window) {
                const imageObserver = new IntersectionObserver((entries, observer) => {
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

                lazyImages.forEach(img => {
                    imageObserver.observe(img);
                });
            } else {
                // Fallback for older browsers
                lazyImages.forEach(img => {
                    img.src = img.dataset.src;
                    img.onload = () => img.classList.add('loaded');
                    img.classList.remove('lazy');
                });
            }
        }
    });
</script>
<script>
    // ========================
    // Lottie Hamburger Animation
    // ========================
    const hamburgerAnimation = lottie.loadAnimation({
        container: document.getElementById('hamburgerLottie'),
        renderer: 'svg',
        loop: false,
        autoplay: false,
        path: '/assets/lottie/hamburger.json' // Ensure this path is correct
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
</script>

<script>
    // ======================================
    // Detect Section and Update Navbar Color
    // ======================================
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
                hamburgerIcon.style.filter = 'invert(0)'; // Black icon for dark background
            } else {
                navbar.classList.add('navbar-light-mode');
                navbar.classList.remove('navbar-dark-mode');
                hamburgerIcon.style.filter = 'invert(1)'; // White icon for light background
            }
        }

        window.addEventListener('scroll', updateNavbarAndIconColor, { passive: true });
        updateNavbarAndIconColor(); // Run once on page load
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
