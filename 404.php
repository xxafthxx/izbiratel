<?php
require_once __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/app/nav_helpers.php';
?>
<!DOCTYPE html>
<html lang="bg">
<head>
  <meta charset="UTF-8">
  <title>404 - Страница не е намерена | ИзбирателБГ</title>
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
<link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
<link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
<link rel="icon" type="image/png" sizes="16x16" href="/favicon-16x16.png">
<link rel="manifest" href="/site.webmanifest">
  
  <!-- Bootstrap & FontAwesome -->
  <link rel="stylesheet" href="assets/vendor/fontawesome/css/all.min.css">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="/assets/css/common.css?v=20260425-nav5" rel="stylesheet">
<?= izb_render_redesign_head() ?>
  
  <!-- Google Font -->
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;700&display=swap" rel="stylesheet">

  <!-- Favicon -->
  <link rel="icon" href="/assets/images/favicon.ico" type="image/x-icon">

  <style>
    body {
      font-family: 'Inter', sans-serif;
      margin: 0;
      padding: 0;
      color: rgb(46, 64, 87);
      background-color: #F3F5F7;
    }
    a {
      text-decoration: none;
      color: inherit;
    }

    /* Navbar Styles */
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

    /* Hero Section */
    .hero {
      position: relative;
      height: 60vh;
      display: flex;
      justify-content: center;
      align-items: center;
      text-align: center;
      overflow: hidden;
      color: #fff;
      background: #000 url('assets/images/404_hero.webp') no-repeat center center/cover;
      text-shadow: 0 2px 4px rgba(0, 0, 0, 0.8);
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

    /* Footer Styles */
    #footer{
      background-color: #1a1a1a;
      color: #fff;
      padding: 60px 0;
    }

    /* Button Styles */
    .btn-primary{
      background-color: rgb(46, 64, 87);
      color: white;
      transition: all 0.25s ease;
    }
    .btn-primary:hover{
      background-color: #0197F6;
      border-color: #0197F6;
    }

    /* Responsive Adjustments */
    @media (max-width: 991.98px) {
      .lottie-toggler {
        display: flex;
      }
    }

    /* Accessibility Enhancements */
    a:focus, button:focus {
      outline: 2px dashed #28a745;
      outline-offset: 2px;
    }
  </style>
</head>
<body>

<!-- Navbar -->
<?= izb_render_main_nav(['mode' => 'dark']); ?>

<!-- Hero Section -->
<section class="hero dark-section" aria-labelledby="error-heading">
  <div class="container">
    <h1 id="error-heading" class="display-4">404</h1>
    <p class="lead">Съжаляваме, но страницата, която търсите, не беше намерена.</p>
    <a href="index.php" class="btn btn-primary mt-4"><i class="fas fa-home me-2"></i> Върнете се към Началната Страница</a>
  </div>
</section>

<!-- Footer -->
<?= izb_render_site_footer() ?>

<!-- Scripts -->
<script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/bodymovin/5.9.6/lottie.min.js"></script>

<script>
  // ========================
  // Lottie Hamburger Animation
  // ========================
  const hamburgerAnimation = lottie.loadAnimation({
    container: document.getElementById('hamburgerLottie'),
    renderer: 'svg',
    loop: false,
    autoplay: false,
    path: '/assets/lottie/hamburger.json' // Replace with your Lottie JSON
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

  // ========================
  // Navbar Color Toggling
  // ========================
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

</body>
</html>
