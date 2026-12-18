<?php
require_once __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/backend/db_connection.php';
require_once __DIR__ . '/app/premium_access.php';
require_once __DIR__ . '/app/nav_helpers.php';
require_once __DIR__ . '/app/analysis_helpers.php';

/**
 * Convert legacy double-escaped entities stored in DB back to plain text.
 * Example: "&amp;#039;" -> "'".
 *
 * NOTE: We still escape on output with htmlspecialchars, so this stays XSS-safe.
 */
function normalize_db_text($text) {
    $s = (string)$text;
    for ($i = 0; $i < 3; $i++) {
        $decoded = html_entity_decode($s, ENT_QUOTES, 'UTF-8');
        if ($decoded === $s) break;
        $s = $decoded;
    }
    return $s;
}

function makeLinksClickable($text) {
    $text = normalize_db_text($text);
    $escapedText = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    $regex = '/(https?:\/\/[\w\-\.!~?&+\*\'"(),\/=%#]+)/i';
    return preg_replace(
        $regex,
        '<a href="$1" target="_blank" rel="noopener noreferrer" class="auto-link">$1</a>',
        $escapedText
    );
}

define("BASE_URL", "https://izbiratel.bg");

function getAbsoluteUrl($path) {
    $base = rtrim(BASE_URL, '/');
    $path = (string)$path;
    if (preg_match('#^https?://#i', $path)) {
        return $path;
    }
    if ($path === '') {
        return $base . '/';
    }
    return $base . '/' . ltrim($path, '/');
}


// 1) Get poll ID
$pollId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$allowsGuestVoting = izb_poll_allows_guest_voting($pollId);
$isPermanentlyPublicPoll = izb_poll_is_permanently_public($pollId);

// 2) Fetch poll (including created_at)
$stmt = $pdo->prepare("SELECT *, created_at FROM polls WHERE id = ?");
$stmt->execute([$pollId]);
$poll = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$poll) {
    header("Location: /404.php");
    exit();
}

// Normalize legacy double-escaped content coming from older inserts/updates.
$poll['question'] = normalize_db_text($poll['question'] ?? '');
$poll['description'] = normalize_db_text($poll['description'] ?? '');

// 3) Check if poll is older than 7 days
if (!empty($poll['created_at'])) {
    $pollCreationTime = strtotime($poll['created_at']);
    $daysSinceCreated = (time() - $pollCreationTime) / 86400;
    $isPollActive = $isPermanentlyPublicPoll || ($daysSinceCreated <= 7);
} else {
    $pollCreationTime = time();
    $isPollActive = true;
}

$formattedDate = !empty($poll['created_at']) ? date('d.m.Y', $pollCreationTime) : 'Няма дата';
$pollEndTime = !empty($poll['end_date']) ? strtotime((string)$poll['end_date']) : (!empty($poll['ends_at']) ? strtotime((string)$poll['ends_at']) : ($pollCreationTime + 7 * 86400));
$formattedEndDate = $pollEndTime ? date('d.m.Y', $pollEndTime) : 'Няма дата';

$ogImage = !empty($poll['image_url'])
    ? BASE_URL . $poll['image_url']
    : BASE_URL . '/assets/images/default-og-image.jpg';

$ogDescription = !empty($poll['description']) ? $poll['description'] : 'Участвайте в нашата анкета!';
$ogUrl = BASE_URL . '/poll?id=' . $pollId;

$metaDescription = !empty($poll['description'])
    ? mb_substr(strip_tags($poll['description']), 0, 160)
    : 'Вземете участие в нашата анкета и изразете мнението си.';
$pageTitle = htmlspecialchars($poll['question']) . ' | ИзбирателБГ';

/**
 * MULTI-ANSWERS SUPPORT
 * poll_answers table recommended: (poll_id, label, color_hex, votes, sort_order)
 * fallback: legacy polls table upvotes/downvotes
 */
$answers = [];
$yesAnswerId = 0;
$noAnswerId = 0;

try {
    // Always build the initial answer order from the real vote table.
    // If this is an older poll without rows in poll_votes, fall back to poll_answers.votes.
    $stmt = $pdo->prepare("
        SELECT
            pa.id,
            pa.label,
            pa.color_hex,
            CASE
                WHEN COALESCE(pvt.total_votes, 0) > 0 THEN COALESCE(COUNT(pv.id), 0)
                ELSE COALESCE(pa.votes, 0)
            END AS votes,
            pa.sort_order
        FROM poll_answers pa
        LEFT JOIN poll_votes pv
            ON pv.answer_id = pa.id
           AND pv.poll_id = pa.poll_id
        LEFT JOIN (
            SELECT poll_id, COUNT(*) AS total_votes
            FROM poll_votes
            WHERE poll_id = ?
            GROUP BY poll_id
        ) pvt ON pvt.poll_id = pa.poll_id
        WHERE pa.poll_id = ?
        GROUP BY pa.id, pa.label, pa.color_hex, pa.votes, pa.sort_order, pvt.total_votes
        ORDER BY votes DESC, pa.sort_order ASC, pa.id ASC
    ");
    $stmt->execute([$pollId, $pollId]);
    $answers = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    // Fallback for older installs where poll_votes may not exist yet.
    try {
        $stmt = $pdo->prepare("SELECT id, label, color_hex, votes, sort_order FROM poll_answers WHERE poll_id = ? ORDER BY votes DESC, sort_order ASC, id ASC");
        $stmt->execute([$pollId]);
        $answers = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $ignored) {
        $answers = [];
    }
}

// Legacy polls created before poll_answers used the upvotes/downvotes columns only.
// Keep the previous no-default behavior for newer custom-answer polls, but render
// the old Да/Не answers in-memory when no poll_answers rows exist.
if (empty($answers) && (array_key_exists('upvotes', $poll) || array_key_exists('downvotes', $poll))) {
    $legacyUpvotes = (int)($poll['upvotes'] ?? 0);
    $legacyDownvotes = (int)($poll['downvotes'] ?? 0);
    $legacyTotal = $legacyUpvotes + $legacyDownvotes;

    // If old rows only have total_votes populated, still show the Да/Не choices
    // so archived pages do not appear answerless.
    if ($legacyTotal > 0 || (int)($poll['total_votes'] ?? 0) > 0 || !$isPollActive) {
        $answers = [
            [
                'id' => -1,
                'label' => 'Да',
                'color_hex' => '#28a745',
                'votes' => $legacyUpvotes,
                'sort_order' => 1,
            ],
            [
                'id' => -2,
                'label' => 'Не',
                'color_hex' => '#dc3545',
                'votes' => $legacyDownvotes,
                'sort_order' => 2,
            ],
        ];
    }
}

// Normalize answer labels (legacy double-escaped entities).
foreach ($answers as &$ans) {
    $ans['label'] = normalize_db_text($ans['label'] ?? '');
}
unset($ans);

foreach ($answers as $a) {
    $labelNorm = mb_strtolower(trim((string)$a['label']));
    if ($labelNorm === 'да' && $yesAnswerId === 0) $yesAnswerId = (int)$a['id'];
    if ($labelNorm === 'не' && $noAnswerId === 0) $noAnswerId = (int)$a['id'];
}

$totalVotes = 0;
foreach ($answers as $a) $totalVotes += (int)$a['votes'];
if ($totalVotes < 0) $totalVotes = 0;

$initialPercents = [];
if ($totalVotes > 0) {
    foreach ($answers as $a) {
        $aid = (int)$a['id'];
        $votes = (int)$a['votes'];
        $initialPercents[$aid] = (int)round(($votes / $totalVotes) * 100);
    }
    $sum = 0;
    foreach ($answers as $a) $sum += $initialPercents[(int)$a['id']];
    $diff = 100 - $sum;
    if (!empty($answers)) {
        $lastId = (int)$answers[count($answers) - 1]['id'];
        $initialPercents[$lastId] = max(0, (int)$initialPercents[$lastId] + $diff);
    }
} else {
    foreach ($answers as $a) $initialPercents[(int)$a['id']] = 0;
}


$currentUserId = izb_current_user_id();
$hasPremiumAccess = ($currentUserId > 0) ? izb_user_has_premium($pdo, $currentUserId) : false;
$isRegisteredUser = ($currentUserId > 0);
$relatedAnalysis = null;
try {
    $relatedAnalysis = izb_fetch_latest_published_analysis_for_poll($pdo, $pollId);
} catch (Throwable $e) {
    error_log('[IZB_ANALYSIS] Failed to load poll analysis: ' . $e->getMessage());
}
$relatedAnalysisTarget = $relatedAnalysis ? '/analysis?id=' . (int)$relatedAnalysis['id'] : '/poll.php?id=' . $pollId;
$canVote = $isPollActive && ($isRegisteredUser || $allowsGuestVoting);
$canViewFullResults = false;
$currentUserVoteId = 0;
if ($currentUserId > 0 || $allowsGuestVoting) {
    try {
        izb_ensure_subscription_schema($pdo);
        if ($currentUserId > 0) {
            $stmt = $pdo->prepare('SELECT answer_id FROM poll_votes WHERE poll_id = ? AND user_id = ? LIMIT 1');
            $stmt->execute([$pollId, $currentUserId]);
        } else {
            $guestVoterHash = izb_guest_voter_hash(true);
            $stmt = $pdo->prepare('SELECT answer_id FROM poll_votes WHERE poll_id = ? AND user_id IS NULL AND voter_token_hash = ? LIMIT 1');
            $stmt->execute([$pollId, $guestVoterHash]);
        }
        $currentUserVoteId = (int)($stmt->fetchColumn() ?: 0);
    } catch (Throwable $e) {
        $currentUserVoteId = 0;
    }
}
$loginRedirect = '/login.php?return_to=' . urlencode('/poll.php?id=' . $pollId);
$subscribeRedirect = '/subscribe.php?return_to=' . urlencode('/poll.php?id=' . $pollId);
$registerRedirect = '/register.php?return_to=' . urlencode('/poll.php?id=' . $pollId);

// Active/current polls can be voted on by everyone. Registered users keep the
// existing immediate-results access; anonymous visitors see detailed results after
// they have voted. Archived/final polls remain a paid feature, except the legacy
// permanently-public poll 116.
if ($isPermanentlyPublicPoll) {
    $canViewFullResults = true;
} elseif ($isPollActive) {
    $canViewFullResults = $isRegisteredUser || (!$isRegisteredUser && $currentUserVoteId > 0);
} else {
    $canViewFullResults = $hasPremiumAccess;
}
$hasExistingVoteServer = ($currentUserVoteId > 0);
$frontendAnswers = $answers;
// Total votes are public even when per-answer results are locked.
$frontendTotalVotes = $totalVotes;
if (!$canViewFullResults) {
    foreach ($frontendAnswers as &$fa) {
        $fa['votes'] = 0;
    }
    unset($fa);
    $initialPercents = [];
    foreach ($frontendAnswers as $fa) {
        $initialPercents[(int)$fa['id']] = 0;
    }
}

// Structured Data (kept same logic)
$computedUp = 0;
$computedDown = 0;
foreach ($answers as $a) {
    $labelNorm = mb_strtolower(trim((string)$a['label']));
    if ($labelNorm === 'да') $computedUp = (int)$a['votes'];
    if ($labelNorm === 'не') $computedDown = (int)$a['votes'];
}
if ($computedUp === 0 && isset($poll['upvotes'])) $computedUp = (int)$poll['upvotes'];
if ($computedDown === 0 && isset($poll['downvotes'])) $computedDown = (int)$poll['downvotes'];

$structuredData = [
    "@context" => "https://schema.org",
    "@type" => "Question",
    "name" => $poll['question'],
    "text" => $poll['description'] ?? '',
    "dateCreated" => $poll['created_at'],
    "upvoteCount" => $computedUp,
    "downvoteCount" => $computedDown,
    "url" => $ogUrl,
    "image" => $ogImage
];
?>
<!DOCTYPE html>
<html lang="bg">
<head>
    <!-- Google tag (gtag.js) -->
    <script async src="https://www.googletagmanager.com/gtag/js?id=GT-PBGXVPDL"></script>
    <script>
      window.dataLayer = window.dataLayer || [];
      function gtag(){dataLayer.push(arguments);}
      gtag('js', new Date());
      gtag('config', 'GT-PBGXVPDL');
    </script>

    <meta charset="UTF-8">
    <title><?= $pageTitle ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
<link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
<link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
<link rel="icon" type="image/png" sizes="16x16" href="/favicon-16x16.png">
<link rel="manifest" href="/site.webmanifest">

    <meta name="description" content="<?= htmlspecialchars($metaDescription) ?>">

    <meta property="og:title" content="<?= htmlspecialchars($poll['question']) ?>" />
    <meta property="og:description" content="" />
    <meta property="og:image" content="<?= htmlspecialchars($ogImage) ?>" />
    <meta property="og:image:width" content="1200" />
    <meta property="og:image:height" content="630" />
    <meta property="og:url" content="<?= htmlspecialchars($ogUrl) ?>" />
    <meta property="og:type" content="website" />
    <meta property="og:locale" content="bg_BG" />
    <meta property="og:site_name" content="ИзбирателБГ" />
    <meta property="og:updated_time" content="<?= htmlspecialchars($poll['created_at']) ?>" />
    <meta property="fb:app_id" content="<?= htmlspecialchars((string)izb_env('FACEBOOK_APP_ID', '')) ?>" />

    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?= htmlspecialchars($poll['question']) ?>">
    <meta name="twitter:description" content="">
    <meta name="twitter:image" content="<?= htmlspecialchars($ogImage) ?>">

    <link rel="canonical" href="<?= htmlspecialchars($ogUrl) ?>" />

    <script type="application/ld+json">
        <?= json_encode($structuredData, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) ?>
    </script>

    <link rel="stylesheet" href="assets/vendor/fontawesome/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
    <link href="/assets/css/common.css?v=20260425-nav5" rel="stylesheet" /><?= izb_render_redesign_head() ?>

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;700&display=swap" rel="stylesheet" />

    <script src="https://cdnjs.cloudflare.com/ajax/libs/js-cookie/3.0.1/js.cookie.min.js"></script>


    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <style>
      :root {
        --upvote-color: #28a745;
        --downvote-color: #dc3545;
        --card-border: rgba(46, 64, 87, 0.12);
        --card-muted: rgba(46, 64, 87, 0.62);
        --card-soft: rgba(46, 64, 87, 0.05);
        --shadow-soft: 0 18px 45px rgba(17, 24, 39, 0.08);
      }

      body {
        font-family: 'Inter', sans-serif;
        margin: 0;
        padding: 0;
        color: rgb(46, 64, 87);
        background-color: #F3F5F7;
      }
      a { text-decoration: none; color: inherit; }

      .navbar {
        position: fixed;
        top: 0;
        width: 100%;
        z-index: 10;
        transition: background-color 0.3s;
      }
      .nav-link { opacity: 0.86; transition: all 0.15s ease; }
      .nav-link:hover { opacity: 1; }
      .navbar .navbar-nav,
      .navbar .navbar-nav .nav-item,
      .navbar .navbar-nav .nav-link{
          display:flex;
          align-items:center;
      }
      .navbar .navbar-nav{ min-height: 44px; }
      .navbar .navbar-nav .nav-link{
          min-height: 44px;
          padding-top: .55rem;
          padding-bottom: .55rem;
      }
      .izb-account-nav-item .nav-link::after{ margin-top: 1px; }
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
      .izb-user-icon-svg{
          width: 16px;
          height: 16px;
          display:block;
          background-color: currentColor;
          -webkit-mask: url('/assets/images/user-icon.svg') center / contain no-repeat;
          mask: url('/assets/images/user-icon.svg') center / contain no-repeat;
      }
      @supports not (background: color-mix(in srgb, currentColor 12%, transparent)) {
          .izb-user-icon-ring{ background: rgba(255,255,255,.12); }
          .navbar-light-mode .izb-user-icon-ring{ background: rgba(0,0,0,.06); }
      }

      .navbar-dark-mode,
      .navbar-light-mode {
        backdrop-filter: blur(5px);
        -webkit-backdrop-filter: blur(5px);
      }
      .navbar-dark-mode .navbar-brand,
      .navbar-dark-mode .navbar-nav .nav-link { color: #fff !important; }
      .navbar-light-mode .navbar-brand,
      .navbar-light-mode .navbar-nav .nav-link { color: #333 !important; }
      .navbar-dark-mode {
        background-color: rgba(0, 0, 0, 0.4);
        border-bottom: 1px solid rgba(255, 255, 255, 0.1);
      }
      .navbar-light-mode {
        background-color: rgba(255, 255, 255, 0.8);
        border-bottom: 1px solid rgba(0, 0, 0, 0.1);
      }

      .lottie-toggler {
        cursor: pointer;
        display: none;
        align-items: center;
        justify-content: center;
        width: 25px;
        height: 25px;
        border: none;
        background: none;
        padding: 0;
      }
      @media (max-width: 991.98px) { .lottie-toggler { display: flex; } }
      .lottie-toggler:focus { outline: none; }

      .breadcrumb { margin-top: auto; margin-bottom: auto; }
      .breadcrumbs-section {
        padding: 5px 0 3px;
        background-color: transparent;
        border-bottom: 1px solid #dee2e6;
      }
      .breadcrumbs-section > .container {
        padding-left: clamp(1rem, 3vw, 1.5rem);
        padding-right: clamp(1rem, 3vw, 1.5rem);
      }
      .breadcrumbs-section .back-arrow {
        font-size: 1.5rem;
        color: rgb(46, 64, 87);
        opacity: 0.7;
      }
      .breadcrumbs-section .breadcrumb { background-color: transparent; }
      .breadcrumb-item {
        font-size: 0.68rem;
        color: rgb(46, 64, 87);
        font-style: italic;
        opacity: 0.7;
      }
      .breadcrumbs-section .breadcrumb-item + .breadcrumb-item::before {
        content: "/";
        color: #6c757d;
      }
      .crumbs-container-wrap {
        display: flex;
        flex-direction: row;
        width: 100%;
        justify-content: space-between;
        align-items: center;
      }
      .bread-crumbs-wrap { display: flex; align-items: center; }

      /* Desktop: the shared navbar is fixed, so reserve vertical space before breadcrumbs. */
      .poll-results.light-section { padding: calc(56px + 1.35rem) 0 46px; }
      .poll-card { position: relative; border: none; background-color: transparent; }
      .poll-results { position: relative; overflow: hidden; }
      .poll-card { position: relative; z-index: 1; filter: drop-shadow(0px 0px 5px rgba(0,0,0,0.3)); }
      .card-body {
        position: relative;
        background-color: #fff;
        margin-top: 1.35rem;
        padding: 2rem;
        padding-bottom: 1rem;
        border-radius: var(--bs-border-radius);
      }
      .zindex-3 {
        display: flex;
        flex-direction: column;
        position: relative;
        z-index: 3;
        flex-grow: 1;
        height: 100%;
      }

      .card-corner-style-psudo-r {
        position: absolute;
        bottom: -4px;
        right: -4px;
        height: 7rem;
        width: 9rem;
        border-right: solid 12px rgb(102, 161, 130);
        border-bottom: solid 12px rgb(102, 161, 130);
        border-radius: 0 5px 7px 15px;
        background-color: rgb(102, 161, 130);
        overflow: hidden;
        z-index: 1;
      }
      .card-corner-style-psudo-in-r {
        position: absolute;
        bottom: 0;
        right: 0;
        height: 7rem;
        width: 9rem;
        border-radius: 0 0 4px 0;
        background-color: #fff;
        overflow: hidden;
        z-index: 2;
      }
      .card-corner-style-psudo-l {
        position: absolute;
        top: -4px;
        left: -4px;
        height: 7rem;
        width: 9rem;
        border-left: solid 12px rgb(219, 84, 97);
        border-top: solid 12px rgb(219, 84, 97);
        border-radius: 7px 5px 0 5px;
        background-color: rgb(219, 84, 97);
        overflow: hidden;
        z-index: 1;
      }
      .card-corner-style-psudo-in-l {
        position: absolute;
        top: 0;
        left: 0;
        height: 7rem;
        width: 9rem;
        border-radius: 4px 0 0 0;
        background-color: #fff;
        overflow: hidden;
        z-index: 2;
      }

      .poll-header { margin-bottom: 1.5rem; text-align: center; }
      .poll-header h2 {
        font-size: 1.85rem;
        margin-bottom: 0.6rem;
        color: rgb(46, 64, 87);
        font-weight: 800;
        white-space: normal;
      }
      .poll-header p {
        font-size: 0.88rem;
        color: #667085;
        white-space: normal;
        word-wrap: break-word;
        max-width: 42rem;
        margin: 0 auto;
      }
      @media (max-width: 768px) {
        .card-body {
          position: relative;
          background-color: #fff;
          margin-top: 1.35rem;
          padding: 1rem;
          padding-bottom: 0.5rem;
          border-radius: 0;
        }
        .poll-header h2 { font-size: 1.45rem; }
        .img-wrap {
          margin: -1rem -1rem 1.25rem -1rem;
          border-radius: 0;
        }
      }

      .img-wrap {
        overflow: hidden;
        border-radius: var(--bs-border-radius) var(--bs-border-radius) 0 0;
        margin: -2rem -2rem 1.5rem -2rem;
        position: relative;
        z-index: 0;
      }
      .img-wrap img {
        display: block;
        width: 100%;
        height: auto;
        object-fit: cover;
        transition: transform 0.5s ease-out;
      }
      .img-wrap + .poll-header { padding-top: 0.15rem; }

      .results-hidden {
        visibility: hidden;
        opacity: 0;
        height: 0 !important;
        max-height: 0 !important;
        min-height: 0 !important;
        margin: 0 !important;
        padding: 0 !important;
        border: 0 !important;
        overflow: hidden !important;
        pointer-events: none;
        transition:
          opacity 300ms ease,
          max-height 760ms cubic-bezier(.22,.74,.2,1),
          visibility 0s linear 760ms;
      }
      .results-wrapper:not(.results-hidden) {
        visibility: visible;
        opacity: 1;
        height: auto;
        max-height: 1600px;
        min-height: 0;
        
        padding: 0;
        border: 0;
        overflow: hidden;
        pointer-events: auto;
        transition:
          opacity 340ms ease,
          max-height 760ms cubic-bezier(.22,.74,.2,1),
          visibility 0s linear 0s;
      }
      .results-placeholder-hidden {
        max-height: 0 !important;
        opacity: 0 !important;
        transform: translateY(-8px) !important;
        margin-top: 0 !important;
        margin-bottom: 0 !important;
        padding-top: 0 !important;
        padding-bottom: 0 !important;
        border-width: 0 !important;
        overflow: hidden !important;
        pointer-events: none;
      }
      .js-init-hidden { opacity: 0; visibility: hidden; }

      .results-wrapper.results-hidden {
        visibility: visible !important;
        opacity: 1 !important;
        max-height: 1600px !important;
        margin: 0 0 1.25rem 0 !important;
        overflow: hidden !important;
        pointer-events: auto !important;
      }

      .results-wrapper {
        overflow: hidden;
        margin: 0 0 1.25rem 0;
        padding: 0;
        border: 0;
      }
      .results-panel {
        transform-origin: top center;
      }
      .results-panel.is-collapsed {
        max-height: 0;
        opacity: 0;
        transform: translateY(-6px) scaleY(0.985);
        pointer-events: none;
      }
      .results-panel.is-expanded {
        max-height: 1400px;
        opacity: 1;
        transform: translateY(0) scaleY(1);
        pointer-events: auto;
      }
      .results-panel {
        border: 1px solid var(--card-border);
        border-radius: 22px;
        background: linear-gradient(180deg, rgba(255,255,255,0.98), rgba(248,250,252,0.98));
        
        padding: 0.8rem;
        transition:
          max-height 980ms cubic-bezier(.2,.8,.2,1),
          opacity 460ms ease,
          transform 980ms cubic-bezier(.2,.8,.2,1);
      }
      .results-panel-head {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 0.75rem;
        margin-bottom: 0.55rem;
      }
      .results-eyebrow {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
        padding: 0.24rem 0.52rem;
        border-radius: 999px;
        background: rgba(46,64,87,0.085);
        color: rgba(46,64,87,0.78);
        font-size: 0.66rem;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.055em;
        margin-bottom: 0;
        white-space: nowrap;
      }
      .results-count-pill {
        display: inline-flex;
        align-items: center;
        gap: 0.38rem;
        padding: 0.24rem 0.52rem;
        border-radius: 999px;
        background: rgba(46,64,87,0.085);
        color: rgba(46,64,87,0.78);
        font-size: 0.66rem;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.055em;
        white-space: nowrap;
      }
      .results-count-pill i,
      .results-eyebrow i {
        font-size: 0.78rem;
      }
      @media (max-width: 420px) {
        .results-count-pill, .results-eyebrow { font-size: 0.58rem; padding: 0.22rem 0.42rem; }
        .results-panel-head { gap: 0.45rem; }
      }
      .results-title {
        margin: 0;
        font-size: 1.15rem;
        font-weight: 800;
        color: rgb(46,64,87);
      }
      .results-summary {
        display: flex;
        flex-wrap: wrap;
        gap: 0.75rem;
        justify-content: flex-end;
      }
      .summary-pill {
        min-width: 112px;
        border-radius: 13px;
        border: 1px solid rgba(46,64,87,0.13);
        background: rgba(46,64,87,0.055);
        padding: 0.52rem 0.65rem;
        display: flex;
        flex-direction: column;
        gap: 0.08rem;
      }
      .summary-pill > span,
      .summary-pill-label {
        font-size: 0.64rem;
        text-transform: uppercase;
        letter-spacing: 0.08em;
        color: var(--card-muted);
        font-weight: 700;
        line-height: 1.15;
      }
      .summary-pill strong,
      .summary-pill-value {
        display: inline-flex;
        align-items: center;
        gap: 0.48rem;
        font-size: 0.84rem;
        color: rgb(46,64,87);
        font-weight: 800;
        line-height: 1.2;
      }
      .summary-pill-value i {
        flex: 0 0 auto;
        width: 1.05em;
        text-align: center;
        color: var(--accent, #2e4057);
        opacity: 0.86;
      }
      .summary-pill-value span {
        font-size: inherit;
        text-transform: none;
        letter-spacing: normal;
        color: inherit;
        font-weight: inherit;
        line-height: inherit;
      }
      .summary-pill-secondary {
        background: rgba(46,64,87,0.055);
      }
      .results-summary-bottom {
        justify-content: flex-start;
        margin-top: 0.62rem;
        gap: 0.45rem;
      }

      .results-list {
        display: grid;
        gap: 0.45rem;
      }
      .result-row {
        position: relative;
        border: 1px solid rgba(46,64,87,0.1);
        background: #fff;
        border-radius: 14px;
        padding: 0.54rem 0.72rem 0.54rem 1.2rem;
        will-change: transform, padding, min-height;
        transition:
          border-color 240ms ease,
          box-shadow 240ms ease,
          transform 420ms cubic-bezier(.22,.74,.2,1),
          background-color 420ms ease,
          padding 520ms cubic-bezier(.22,.74,.2,1),
          min-height 520ms cubic-bezier(.22,.74,.2,1);
      }
      .result-row::before {
        content: '';
        position: absolute;
        inset: 8px auto 8px 8px;
        width: 4px;
        border-radius: 999px;
        background: var(--result-color, #60708a);
        opacity: 0;
        transform: scaleY(0.45);
        transition: opacity 0.24s ease, transform 0.24s ease;
      }
      .result-row.is-leading {
        border-color: rgba(46,64,87,0.22);
        box-shadow: 0 10px 24px rgba(17,24,39,0.07);
      }
      .result-row.is-interactive {
        cursor: pointer;
      }
      .result-row.is-interactive:hover {
        transform: translateY(-1px);
        border-color: rgba(46,64,87,0.24);
        box-shadow: 0 16px 34px rgba(17,24,39,0.08);
      }
      .result-row.is-interactive:active {
        transform: scale(0.995);
      }
      .result-row.is-selected {
        border-color: color-mix(in srgb, var(--result-color, #60708a) 42%, rgba(46,64,87,0.14));
        background: color-mix(in srgb, var(--result-color, #60708a) 8%, white);
        box-shadow: 0 16px 34px rgba(17,24,39,0.08);
      }
      .result-row.is-selected::before {
        opacity: 1;
        transform: scaleY(1);
      }
      .result-row-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.55rem;
        margin-bottom: 0.36rem;
        transition: margin-bottom 520ms cubic-bezier(.22,.74,.2,1), gap 420ms cubic-bezier(.22,.74,.2,1);
      }
      .result-row-label-wrap {
        display: flex;
        align-items: center;
        gap: 0.56rem;
        min-width: 0;
      }
      .result-dot {
        width: 10px;
        height: 10px;
        border-radius: 50%;
        flex: 0 0 auto;
        background: var(--result-color, #556);
        box-shadow: 0 0 0 5px color-mix(in srgb, var(--result-color, #556) 16%, white);
      }
      .result-row-label-block {
        min-width: 0;
        display: flex;
        flex-direction: column;
        justify-content: flex-start;
      }
      .result-row-label {
        font-size: 1rem;
        font-weight: 800;
        color: rgb(46,64,87);
        line-height: 1.2;
        word-break: break-word;
      }
      .result-row-sub {
        display: inline-flex;
        align-items: center;
        gap: 0.25rem;
        margin-top: 0.16rem;
        color: var(--card-muted);
        font-size: 0.72rem;
        font-weight: 600;
        max-height: 24px;
        opacity: 1;
        overflow: hidden;
        transform: translateY(0);
        transition:
          max-height 520ms cubic-bezier(.22,.74,.2,1),
          opacity 260ms ease,
          margin-top 520ms cubic-bezier(.22,.74,.2,1),
          transform 520ms cubic-bezier(.22,.74,.2,1);
      }
      .result-pick-inline {
        max-height: 0;
        opacity: 0;
        overflow: hidden;
        margin-top: 0;
        color: rgba(46,64,87,0.62);
        font-size: 0.72rem;
        font-weight: 800;
        line-height: 1.15;
        letter-spacing: 0.01em;
        transform: translateY(-4px);
        transition:
          max-height 520ms cubic-bezier(.22,.74,.2,1),
          opacity 240ms ease,
          margin-top 520ms cubic-bezier(.22,.74,.2,1),
          transform 520ms cubic-bezier(.22,.74,.2,1);
      }

      .result-row-meta {
        display: inline-flex;
        align-items: center;
        gap: 0.55rem;
        flex: 0 0 auto;
        max-width: 190px;
        opacity: 1;
        transform: translateY(0);
        overflow: hidden;
        transition:
          opacity 260ms ease,
          transform 420ms cubic-bezier(.22,.74,.2,1),
          max-width 420ms cubic-bezier(.22,.74,.2,1);
      }
      .result-badge {
        display: inline-flex;
        align-items: center;
        padding: 0.3rem 0.55rem;
        border-radius: 999px;
        background: rgba(46,64,87,0.08);
        color: rgba(46,64,87,0.82);
        font-size: 0.75rem;
        font-weight: 800;
      }
      .result-percent {
        font-size: 0.9rem;
        font-weight: 800;
        color: rgb(46,64,87);
      }
      .result-bar-track {
        width: 100%;
        height: 7px;
        max-height: 7px;
        border-radius: 999px;
        background: rgba(46,64,87,0.08);
        overflow: hidden;
        position: relative;
        opacity: 1;
        transform: translateY(0);
        transition:
          max-height 520ms cubic-bezier(.22,.74,.2,1),
          opacity 260ms ease,
          transform 520ms cubic-bezier(.22,.74,.2,1);
      }
      .result-bar-fill {
        width: 0%;
        height: 100%;
        border-radius: inherit;
        background: linear-gradient(90deg, var(--result-color, #556), var(--result-color, #556));
        box-shadow: inset 0 0 0 1px rgba(255,255,255,0.18);
        transition: width 820ms cubic-bezier(.22,.74,.2,1), opacity 260ms ease;
      }
      .result-bar-lock {
        position: absolute;
        top: 50%;
        left: 50%;
        z-index: 2;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 22px;
        height: 22px;
        border-radius: 50%;
        background: rgba(255,255,255,0.92);
        border: 1px solid rgba(46,64,87,0.16);
        color: rgba(46,64,87,0.72);
        font-size: 0.78rem;
        opacity: 0;
        pointer-events: none;
        transform: translate(-50%, -50%) scale(0.82);
        box-shadow: 0 8px 20px rgba(17,24,39,0.08);
        transition: opacity 260ms ease, transform 420ms cubic-bezier(.22,.74,.2,1);
      }
      @keyframes lockedBarStripes {
        from { background-position: 0 0; }
        to { background-position: 46px 0; }
      }

      .results-panel.results-locked .result-row {
        min-height: 58px;
        background:
          linear-gradient(135deg, color-mix(in srgb, var(--result-color, #60708a) 9%, white), #fff 58%),
          #fff;
      }
      .results-panel.results-locked .result-row::before {
        opacity: 0.65;
        transform: scaleY(1);
      }
      .results-panel.results-locked .result-row-meta {
        opacity: 0;
        transform: translateY(-3px);
        max-width: 0;
        overflow: hidden;
        transition:
          opacity 260ms ease,
          transform 420ms cubic-bezier(.22,.74,.2,1),
          max-width 420ms cubic-bezier(.22,.74,.2,1);
      }
      .results-panel.results-locked .result-bar-track {
        height: 8px;
        max-height: 8px;
        opacity: 1;
        margin-top: 0;
        transform: translateY(0);
        overflow: hidden;
        background:
          repeating-linear-gradient(
            135deg,
            rgba(46,64,87,0.16) 0,
            rgba(46,64,87,0.16) 8px,
            rgba(46,64,87,0.07) 8px,
            rgba(46,64,87,0.07) 16px
          );
        background-size: 46px 46px;
        animation: lockedBarStripes 1.1s linear infinite;
      }
      .results-panel.results-locked .result-bar-fill {
        width: 100% !important;
        opacity: 0;
        transition: opacity 260ms ease, width 0ms linear;
      }
      .results-panel.results-locked .result-bar-lock {
        opacity: 1;
        transform: translate(-50%, -50%) scale(1);
      }
      .results-panel.results-locked .result-row-sub {
        max-height: 18px;
        opacity: 1;
        margin-top: 0.12rem;
        transform: translateY(0);
        color: rgba(46,64,87,0.62);
        font-size: 0.76rem;
        font-weight: 800;
      }
      /* Before a visitor votes, show the answer cards as clean choices rather
         than making them look like locked/disabled results. Keep the same
         vertical rhythm, but leave the result-detail and bar areas visually empty. */
      .results-panel.results-awaiting-vote .result-row-sub {
        max-height: 18px;
        opacity: 0;
        margin-top: 0.12rem;
        transform: translateY(0);
        visibility: hidden;
      }
      .results-panel.results-awaiting-vote .result-pick-inline {
        max-height: 0;
        opacity: 0;
        margin-top: 0;
        transform: translateY(0);
      }
      .results-panel.results-locked .result-row-sub > * {
        display: none;
      }
      .results-panel.results-locked .result-row-sub::before {
        content: "Заключено";
        display: inline-block;
      }
      .results-panel.results-locked .result-row-label-block,
      .results-panel.results-awaiting-vote .result-row-label-block {
        justify-content: flex-start;
      }
      .results-panel.results-locked .result-bar-track {
        overflow: visible;
      }
      .results-panel.results-awaiting-vote .result-row {
        min-height: 54px;
        background:
          linear-gradient(135deg, color-mix(in srgb, var(--result-color, #60708a) 9%, white), #fff 58%),
          #fff;
      }
      .results-panel.results-awaiting-vote .result-row::before {
        opacity: 0.65;
        transform: scaleY(1);
      }
      .results-panel.results-awaiting-vote .result-row-meta {
        opacity: 0;
        transform: translateY(-3px);
        max-width: 0;
        overflow: hidden;
        transition:
          opacity 260ms ease,
          transform 420ms cubic-bezier(.22,.74,.2,1),
          max-width 420ms cubic-bezier(.22,.74,.2,1);
      }
      .results-panel.results-awaiting-vote .result-bar-track {
        height: 8px;
        max-height: 8px;
        opacity: 0;
        margin-top: 0;
        transform: translateY(0);
        background: transparent;
      }
      .results-panel.results-awaiting-vote .result-row {
        min-height: 58px;
      }
      .results-panel.results-awaiting-vote .result-row-head {
        align-items: center;
      }
      .results-panel.results-awaiting-vote .result-row-meta {
        pointer-events: none;
      }
      .results-panel.results-awaiting-vote .result-row-label {
        line-height: 1.16;
      }
      .results-panel.results-awaiting-vote .result-bar-fill,
      .results-panel.results-awaiting-vote .result-bar-lock {
        opacity: 0;
      }

      .results-locked-notice {
        display: none;
        gap: .75rem;
        align-items: flex-start;
        margin: 0 0 1rem;
        padding: .9rem 1rem;
        border: 1px solid rgba(46,64,87,.12);
        border-radius: 18px;
        background: rgba(255,255,255,.72);
        color: rgba(46,64,87,.78);
        box-shadow: inset 0 1px 0 rgba(255,255,255,.65);
      }
      .results-panel.results-locked .results-locked-notice,
      .results-panel.results-awaiting-vote .results-locked-notice {
        display: flex;
      }

      .results-locked-notice i {
        margin-top: .1rem;
        color: #11986F;
      }
      .results-locked-notice strong {
        display: block;
        color: rgb(46,64,87);
        font-size: .94rem;
        margin-bottom: .15rem;
      }
      .results-locked-notice p {
        margin: 0;
        font-size: .88rem;
        line-height: 1.45;
      }
      .results-locked-notice a {
        font-weight: 900;
        color: rgb(102, 161, 130);
      }
      .results-locked-notice.is-clickable {
        cursor: pointer;
        transition: transform 0.16s ease, border-color 0.2s ease, box-shadow 0.2s ease;
      }
      .results-locked-notice.is-clickable:hover {
        transform: translateY(-1px);
        border-color: rgba(46,64,87,.2);
        box-shadow: 0 12px 26px rgba(17,24,39,.07);
      }

      .results-placeholder {
        display: flex;
        align-items: center;
        gap: 1rem;
        padding: 1.1rem 1.2rem;
        margin: 0 0 1.15rem 0;
        border-radius: 20px;
        background: rgba(46,64,87,0.05);
        border: 1px dashed rgba(46,64,87,0.18);
        max-height: 180px;
        opacity: 1;
        transform: translateY(0);
        overflow: hidden;
        transition:
          max-height 620ms cubic-bezier(.22,.74,.2,1),
          opacity 260ms ease,
          transform 620ms cubic-bezier(.22,.74,.2,1),
          margin 620ms cubic-bezier(.22,.74,.2,1),
          padding 620ms cubic-bezier(.22,.74,.2,1),
          border-width 620ms cubic-bezier(.22,.74,.2,1);
      }
      .results-placeholder-icon {
        width: 52px;
        height: 52px;
        border-radius: 16px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        background: #fff;
        border: 1px solid rgba(46,64,87,0.12);
        color: rgb(46,64,87);
        font-size: 1.2rem;
        flex: 0 0 auto;
      }
      .results-placeholder-title {
        font-size: 1rem;
        font-weight: 800;
        color: rgb(46,64,87);
        margin-bottom: 0.2rem;
      }
      .results-placeholder-text {
        margin: 0;
        color: var(--card-muted);
        font-size: 0.95rem;
        line-height: 1.45;
      }

      .vote-buttons {
        display: none !important;
        flex-direction: column;
        gap: 1rem;
        margin: 1.25rem 0 0;
        overflow: hidden;
        max-height: 1200px;
        opacity: 1;
        visibility: visible;
        transform: translateY(0);
        transition:
          max-height 620ms cubic-bezier(.22,.74,.2,1),
          opacity 280ms ease,
          transform 620ms cubic-bezier(.22,.74,.2,1),
          margin-top 620ms cubic-bezier(.22,.74,.2,1),
          visibility 0s linear 0s;
      }
      .vote-buttons.vote-buttons-hidden {
        max-height: 0;
        opacity: 0;
        visibility: hidden;
        transform: translateY(-6px);
        margin-top: 0;
        pointer-events: none;
        transition:
          max-height 620ms cubic-bezier(.22,.74,.2,1),
          opacity 240ms ease,
          transform 620ms cubic-bezier(.22,.74,.2,1),
          margin-top 620ms cubic-bezier(.22,.74,.2,1),
          visibility 0s linear 620ms;
      }
      .vote-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 0.9rem;
      }
      .vote-option {
        --option-color: rgba(46,64,87,0.65);
        position: relative;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.9rem;
        width: 100%;
        min-height: 92px;
        padding: 1rem 1rem 1rem 1.1rem;
        border-radius: 20px;
        border: 1px solid rgba(46,64,87,0.14);
        background: #fff;
        box-shadow: 0 10px 30px rgba(17,24,39,0.04);
        cursor: pointer;
        text-align: left;
        transition: transform 0.14s ease, border-color 0.2s ease, box-shadow 0.2s ease, background 0.2s ease;
      }
      .vote-option:hover {
        transform: translateY(-1px);
        border-color: rgba(46,64,87,0.24);
        box-shadow: 0 16px 34px rgba(17,24,39,0.08);
      }
      .vote-option:active { transform: scale(0.99); }
      .vote-option-accent {
        position: absolute;
        inset: 10px auto 10px 10px;
        width: 4px;
        border-radius: 999px;
        background: var(--option-color);
      }
      .vote-option-main {
        display: flex;
        align-items: center;
        gap: 0.95rem;
        min-width: 0;
        padding-left: 0.5rem;
      }
      .vote-option-icon {
        width: 46px;
        height: 46px;
        border-radius: 14px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        background: color-mix(in srgb, var(--option-color) 13%, white);
        color: var(--option-color);
        font-size: 1.15rem;
        flex: 0 0 auto;
      }
      .vote-option-copy {
        display: flex;
        flex-direction: column;
        gap: 0.2rem;
        min-width: 0;
      }
      .vote-option-label {
        font-weight: 800;
        font-size: 1rem;
        color: rgb(46,64,87);
        line-height: 1.25;
        word-break: break-word;
      }
      .vote-option-hint {
        font-size: 0.9rem;
        color: var(--card-muted);
        line-height: 1.35;
      }
      .vote-option-side {
        display: flex;
        flex-direction: column;
        align-items: flex-end;
        gap: 0.55rem;
        flex: 0 0 auto;
      }
      .vote-count-pill {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 74px;
        min-height: 30px;
        padding: 0.35rem 0.65rem;
        border-radius: 999px;
        background: rgba(46,64,87,0.06);
        border: 1px solid rgba(46,64,87,0.1);
        color: rgba(46,64,87,0.86);
        font-size: 0.82rem;
        font-weight: 700;
        opacity: 0;
        transform: translateY(-2px);
        transition: opacity 0.2s ease, transform 0.2s ease;
      }
      .vote-check {
        width: 28px;
        height: 28px;
        border-radius: 50%;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        background: rgba(46,64,87,0.08);
        color: rgba(46,64,87,0.45);
        border: 1px solid transparent;
        transition: all 0.2s ease;
      }
      #voteButtons.show-stats .vote-count-pill {
        opacity: 1;
        transform: translateY(0);
      }
      .vote-option.is-selected {
        border-color: color-mix(in srgb, var(--option-color) 36%, rgba(46,64,87,0.14));
        background: color-mix(in srgb, var(--option-color) 8%, white);
        box-shadow: 0 18px 36px rgba(17,24,39,0.08);
      }
      .vote-option.is-selected .vote-check {
        color: #fff;
        background: var(--option-color);
        border-color: var(--option-color);
      }
      .vote-option.kind-yes { --option-color: var(--upvote-color); }
      .vote-option.kind-no { --option-color: var(--downvote-color); }

      .poll-status-note {
        text-align:center;
        font-weight:700;
        color:#dc3545;
        margin:1.5rem 0;
      }

      .poll-footer {
        margin-top: 2rem;
        font-size: 1rem;
        display: flex;
        justify-content: center;
      }
      .poll-share-socials {
        display: flex;
        justify-content: center;
        flex-wrap: wrap;
        gap: 15px;
        margin-top: 1rem;
      }
      .poll-share-socials a {
        color: rgba(46, 64, 87,0.5);
        font-size: 1.5rem;
        transition: color 0.3s ease;
      }
      .poll-share-socials a:hover { color: #007bff; }

      @media (max-width: 576px) {
        .poll-share-socials { width: 100%; }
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

      a:focus, button:not(.lottie-toggler):focus { outline: none; }
      .lottie-toggler:focus { outline: none; }
      img { max-width: 100%; }
      img.lazy { opacity: 0; transition: opacity 0.3s ease-in; }
      img.lazy.loaded { opacity: 1; }
      .auto-link { color: #3498db; text-decoration: underline; }
      .auto-link:hover { text-decoration: none; }

      @media (max-width: 991.98px) {
        .results-panel-head {
          flex-direction: row;
          align-items: center;
        }
        .results-summary { justify-content: flex-start; }
        .vote-grid { grid-template-columns: 1fr; }
      }
      @media (max-width: 767.98px) {
        .results-panel { padding: 1rem; border-radius: 18px; }
        .summary-pill { min-width: 132px; flex: 0 1 auto; }
        .result-row {
          padding: 0.5rem 0.68rem 0.5rem 1rem;
          border-radius: 16px;
        }
        .result-row-head {
          flex-direction: row;
          align-items: center;
          gap: 0.45rem;
        }
        .result-row-label-wrap {
          flex: 1 1 auto;
          min-width: 0;
        }
        .result-row-meta {
          justify-content: flex-end;
          align-items: center;
          gap: 0.45rem;
          flex: 0 0 auto;
          max-width: none;
          margin-left: auto;
          white-space: nowrap;
        }
        .result-row-label {
          line-height: 1.16;
        }
        .results-panel.results-awaiting-vote .result-row-head {
          flex-direction: row;
          align-items: center;
          gap: 0.45rem;
        }
        .results-panel.results-awaiting-vote .result-row {
          padding-top: 0.56rem;
          padding-bottom: 0.56rem;
          border-radius: 14px;
        }
        .results-panel.results-awaiting-vote .result-dot {
          width: 9px;
          height: 9px;
        }
        .results-placeholder {
          align-items: flex-start;
          border-radius: 18px;
        }
        .vote-option {
          min-height: 84px;
          padding: 0.95rem;
          border-radius: 18px;
        }
      }
      @media (max-width: 575.98px) {
        .result-row {
          padding: 0.46rem 0.62rem 0.46rem 0.92rem;
        }
        .result-row-head {
          gap: 0.4rem;
        }
        .result-row-label-wrap {
          gap: 0.48rem;
        }
        .result-row-sub {
          margin-top: 0.1rem;
        }
        .result-badge {
          padding: 0.24rem 0.48rem;
          font-size: 0.72rem;
        }
        .result-percent {
          font-size: 0.88rem;
          text-align: right;
        }
        .vote-option {
          min-height: 78px;
          padding: 0.9rem;
        }
        .vote-option-main { gap: 0.8rem; }
        .vote-option-icon {
          width: 42px;
          height: 42px;
        }
        .vote-option-side {
          gap: 0.4rem;
        }
        .vote-count-pill {
          min-width: 68px;
          padding: 0.3rem 0.55rem;
          font-size: 0.78rem;
        }
      }


      /* Mobile card spacing: make the card itself edge-to-edge, then give the content its own padding. */
      @media (max-width: 768px) {
        .poll-results.light-section {
          padding-top: 3.5rem;
          padding-left: 0;
          padding-right: 0;
        }

        .poll-results .container,
        .poll-results .row,
        .poll-results [class*="col-"] {
          padding-left: 0;
          padding-right: 0;
          margin-left: 0;
          margin-right: 0;
          max-width: 100%;
        }

        .breadcrumbs-section {
          margin-left: 1rem;
          margin-right: 1rem;
          padding-left: 0;
          padding-right: 0;
          
        }

        .card-body {
          padding: 0 !important;
          padding-bottom: 0.75rem !important;
          border-radius: 0;
        }

        .img-wrap {
          margin: 0 0 1.15rem 0 !important;
          border-radius: 0 !important;
        }

        .poll-header,
        .results-wrapper,
        .results-placeholder,
        .vote-buttons,
        .poll-status-note,
        .poll-footer {
          margin-left: 1rem;
          margin-right: 1rem;
        }

        .poll-header {
          padding-top: 0;
        }

        .card-corner-style-psudo-l,
        .card-corner-style-psudo-in-l {
          top: 0;
          left: 0;
        }

        .card-corner-style-psudo-r,
        .card-corner-style-psudo-in-r {
          right: 0;
        }
      }


      /* Responsive animated summary pills override */
      .results-panel-head {
        flex-wrap: nowrap;
        transition: gap 520ms cubic-bezier(.2,.8,.2,1), margin 520ms cubic-bezier(.2,.8,.2,1), transform 520ms cubic-bezier(.2,.8,.2,1) !important;
      }
      .results-summary {
        display: flex !important;
        flex-wrap: wrap !important;
        align-items: flex-start !important;
        align-content: flex-start !important;
        gap: 0.45rem !important;
        justify-content: flex-start;
        min-width: 0;
        transition: gap 520ms cubic-bezier(.2,.8,.2,1), margin 520ms cubic-bezier(.2,.8,.2,1), transform 520ms cubic-bezier(.2,.8,.2,1), opacity 360ms ease !important;
      }
      .summary-pill {
        flex: 0 1 auto !important;
        width: auto !important;
        min-width: 112px !important;
        max-width: 100% !important;
        align-self: flex-start !important;
        overflow-wrap: anywhere !important;
        word-break: normal;
        transition: transform 620ms cubic-bezier(.2,.8,.2,1), opacity 360ms ease, max-width 620ms cubic-bezier(.2,.8,.2,1), box-shadow 280ms ease, border-color 280ms ease, background-color 280ms ease !important;
        will-change: transform, opacity;
      }
      .summary-pill strong,
      .summary-pill > span,
      .summary-pill-value,
      .summary-pill-value span {
        white-space: normal;
      }
      .results-summary-bottom {
        justify-content: flex-start !important;
        min-width: 0;
        width: auto;
      }
      @media (max-width: 991.98px) {
        .results-summary { justify-content: flex-start !important; width: 100%; }
      }
      @media (max-width: 576px) {
        .summary-pill {
          flex: 0 1 auto !important;
          min-width: min(112px, 100%) !important;
          max-width: 100% !important;
        }
      }
    </style>
</head>
<body>

<script type="application/ld+json">
{
  "@context": "https://schema.org",
  "@type": "BreadcrumbList",
  "itemListElement": [
    {
      "@type": "ListItem",
      "position": 1,
      "name": "Начало",
      "item": "index.php"
    },
    {
      "@type": "ListItem",
      "position": 2,
      "name": <?= $isPollActive ? '"Въпроси"' : '"Архив"' ?>,
      "item": <?= $isPollActive ? '"questions.php"' : '"archive.php"' ?>
    },
    {
      "@type": "ListItem",
      "position": 3,
      "name": "Въпрос <?= htmlspecialchars($pollId) ?>",
      "item": "<?= htmlspecialchars($ogUrl) ?>"
    }
  ]
}
</script>

<!-- NAVBAR -->
<?= izb_render_main_nav(["mode" => "dark"]); ?>

<section class="poll-results light-section" aria-labelledby="poll-results-heading">
  <div class="container">
    <div class="row justify-content-center">
      <div class="col-md-8">

        <div class="breadcrumbs-section" aria-label="Път за навигация">
          <div class="crumbs-container-wrap">
            <div class="arrow-back">
              <?php
                if ($isPollActive) {
                  $backLink = 'questions.php';
                  $backText = 'Въпроси';
                } else {
                  $backLink = 'archive.php';
                  $backText = 'Архив';
                }
              ?>
              <a href="<?= htmlspecialchars($backLink) ?>" aria-label="Назад към <?= htmlspecialchars($backText) ?>" class="back-arrow text-decoration-none text-dark">
                <i class="fas fa-arrow-left me-2" aria-hidden="true"></i>
              </a>
            </div>
            <div class="bread-crumbs-wrap">
              <nav aria-label="Breadcrumb">
                <ol class="breadcrumb">
                  <li class="breadcrumb-item"><a href="index.php">Начало</a></li>
                  <?php if ($isPollActive): ?>
                    <li class="breadcrumb-item"><a href="questions.php">Въпроси</a></li>
                  <?php else: ?>
                    <li class="breadcrumb-item"><a href="archive.php">Архив</a></li>
                  <?php endif; ?>
                  <li class="breadcrumb-item active" aria-current="page">Въпрос <?= htmlspecialchars($pollId) ?></li>
                </ol>
              </nav>
            </div>
          </div>
        </div>

        <div class="card poll-card" id="pollBarContainer">
          <div class="card-body">
            <div class="card-corner-style-psudo-in-l"></div>
            <div class="card-corner-style-psudo-l"></div>
            <div class="card-corner-style-psudo-in-r"></div>
            <div class="card-corner-style-psudo-r"></div>

            <div class="zindex-3">
              <?php if (!empty($poll['image_url'])): ?>
                <div class="img-wrap">
                  <img src="<?= htmlspecialchars($poll['image_url']) ?>" alt="<?= htmlspecialchars($poll['question']) ?> - Изображение на анкетата" loading="lazy" class="lazy loaded" />
                </div>
              <?php endif; ?>

              <div class="poll-header">
                <h2><?= htmlspecialchars($poll['question']) ?></h2>
                <?php if (!empty($poll['description'])): ?>
                  <p><?= makeLinksClickable($poll['description']) ?></p>
                <?php endif; ?>
              </div>

              <?php if ($isPollActive): ?>
                <div class="results-placeholder js-init-hidden" id="resultsPlaceholder">
                  <div class="results-placeholder-icon"><i class="fa-solid fa-chart-column" aria-hidden="true"></i></div>
                  <div>
                    <div class="results-placeholder-title" id="resultsPlaceholderTitle"></div>
                    <p class="results-placeholder-text" id="resultsPlaceholderText"></p>
                  </div>
                </div>
              <?php endif; ?>
              <div class="js-init-hidden results-wrapper results-hidden" id="resultsWrapper">
                <div class="results-panel is-collapsed<?= !$canViewFullResults ? (($isPollActive && $canVote) ? ' results-awaiting-vote' : ' results-locked') : '' ?>" id="resultsPanel" aria-live="polite" aria-label="Резултати на анкетата">
                  <div class="results-panel-head">
                    <span class="results-count-pill">
                      <i class="fa-solid fa-users" aria-hidden="true"></i>
                      <span id="resultsTotalVotes"><?= (int)$frontendTotalVotes ?></span> гласа
                    </span>
                    <span class="results-eyebrow" id="resultsEyebrow">
                      <i class="fa-solid fa-chart-simple" aria-hidden="true"></i>
                      <?= $isPollActive ? 'Текущи резултати' : 'Финални резултати' ?>
                    </span>
                  </div>

                  <?php if (!$canViewFullResults): ?>
                    <div class="results-locked-notice is-clickable" id="resultsLockedNotice" role="button" tabindex="0" aria-label="Активирайте достъп до резултатите">
                      <i class="fa-solid fa-lock" aria-hidden="true"></i>
                      <div>
                        <strong><?= $isPollActive ? 'Гласувайте, за да видите текущите резултати' : 'Архивните резултати са само за абонати' ?></strong>
                        <p>
                          <?php if ($isPollActive): ?>
                            Не е необходима регистрация. Изберете отговор и след гласа си ще видите подробните текущи резултати.
                          <?php else: ?>
                            Общият брой гласове е публичен. За да видите процентите и гласовете по отговори, активирайте абонамент.
                            <a href="<?= htmlspecialchars($subscribeRedirect) ?>">Вижте абонамента</a>.
                          <?php endif; ?>
                        </p>
                      </div>
                    </div>
                  <?php endif; ?>

                  <div class="results-list" id="resultsList">
                    <?php foreach ($frontendAnswers as $a):
                      $aid = (int)$a['id'];
                      $label = (string)$a['label'];
                      $color = (string)($a['color_hex'] ?: '#60708a');
                      $labelNorm = mb_strtolower(trim($label));
                      if ($labelNorm === 'да') {
                        $color = '#28a745';
                      } elseif ($labelNorm === 'не') {
                        $color = '#dc3545';
                      }
                      $votes = (int)($a['votes'] ?? 0);
                      $pct = (int)($initialPercents[$aid] ?? 0);
                    ?>
                      <div class="result-row" id="resultRow-<?= htmlspecialchars((string)$aid) ?>" data-answer-id="<?= htmlspecialchars((string)$aid) ?>" data-answer-label="<?= htmlspecialchars($label) ?>" data-sort-order="<?= htmlspecialchars((string)($a['sort_order'] ?? 0)) ?>" style="--result-color: <?= htmlspecialchars($color) ?>;">
                        <div class="result-row-head">
                          <div class="result-row-label-wrap">
                            <span class="result-dot"></span>
                            <div class="result-row-label-block">
                              <div class="result-row-label"><?= htmlspecialchars($label) ?></div>
                              <div class="result-row-sub">
                                <span class="result-row-votes" id="votes-<?= htmlspecialchars((string)$aid) ?>"><?= $votes ?></span>
                                <span id="votesWord-<?= htmlspecialchars((string)$aid) ?>"><?= $votes === 1 ? 'глас' : 'гласа' ?></span>
                              </div>
                              <div class="result-pick-inline">Избери отговор</div>
                            </div>
                          </div>
                          <div class="result-row-meta">
                            <span class="result-badge" id="leaderBadge-<?= htmlspecialchars((string)$aid) ?>" hidden>Води</span>
                            <span class="result-percent" id="percent-<?= htmlspecialchars((string)$aid) ?>"><?= $pct ?>%</span>
                          </div>
                        </div>
                        <div class="result-bar-track">
                          <div class="result-bar-fill" id="fill-<?= htmlspecialchars((string)$aid) ?>" style="width: <?= $pct ?>%;"></div>
                          <i class="fa-solid fa-lock result-bar-lock" aria-hidden="true"></i>
                        </div>
                      </div>
                    <?php endforeach; ?>
                  </div>


                  <div class="results-summary results-summary-bottom">
                      <div class="summary-pill summary-pill-secondary">
                        <span class="summary-pill-label">Начална дата</span>
                        <strong class="summary-pill-value">
                          <i class="fa-solid fa-calendar-days" aria-hidden="true"></i>
                          <span><?= htmlspecialchars($formattedDate) ?></span>
                        </strong>
                      </div>
                      <div class="summary-pill summary-pill-secondary">
                        <span class="summary-pill-label">Крайна дата</span>
                        <strong class="summary-pill-value">
                          <i class="fa-solid fa-calendar-check" aria-hidden="true"></i>
                          <span><?= htmlspecialchars($formattedEndDate) ?></span>
                        </strong>
                      </div>
                      <div class="summary-pill summary-pill-secondary" id="userChoicePill" hidden>
                        <span class="summary-pill-label">Посочен отговор</span>
                        <strong class="summary-pill-value">
                          <i class="fa-solid fa-check-to-slot" aria-hidden="true"></i>
                          <span id="userChoiceLabel">—</span>
                        </strong>
                      </div>
                    </div>

                </div>
              </div>

              <?php if ($isPollActive): ?>
                <div class="vote-buttons<?= $hasExistingVoteServer ? ' vote-buttons-hidden' : '' ?>" role="group" aria-label="Възможност за гласуване" id="voteButtons">
                  <div class="vote-grid" aria-label="Отговори">
                    <?php foreach ($answers as $a):
                      $aid = (int)$a['id'];
                      $label = (string)$a['label'];
                      $labelNorm = mb_strtolower(trim($label));
                      $color = (string)($a['color_hex'] ?: '#60708a');
                      $kindClass = 'kind-custom';
                      $iconClass = 'fa-solid fa-circle';
                      $hint = 'Изберете този отговор';
                      if ($labelNorm === 'да') {
                        $kindClass = 'kind-yes';
                        $iconClass = 'fa-solid fa-circle-check';
                        $hint = 'Подкрепяте това мнение';
                        $color = '#28a745';
                      } elseif ($labelNorm === 'не') {
                        $kindClass = 'kind-no';
                        $iconClass = 'fa-solid fa-circle-xmark';
                        $hint = 'Не подкрепяте това мнение';
                        $color = '#dc3545';
                      }
                    ?>
                      <button class="vote-option <?= htmlspecialchars($kindClass) ?>" data-answer-id="<?= htmlspecialchars((string)$aid) ?>" aria-label="<?= htmlspecialchars($label) ?>" aria-pressed="false" type="button" style="--option-color: <?= htmlspecialchars($color) ?>;">
                        <span class="vote-option-accent" aria-hidden="true"></span>
                        <span class="vote-option-main">
                          <span class="vote-option-icon" aria-hidden="true"><i class="<?= htmlspecialchars($iconClass) ?>"></i></span>
                          <span class="vote-option-copy">
                            <span class="vote-option-label"><?= htmlspecialchars($label) ?></span>
                            <span class="vote-option-hint"><?= htmlspecialchars($hint) ?></span>
                          </span>
                        </span>
                        <span class="vote-option-side">
                          <span class="vote-count-pill" id="btnCount-<?= htmlspecialchars((string)$aid) ?>">0 гласа</span>
                          <span class="vote-check" aria-hidden="true"><i class="fa-solid fa-check"></i></span>
                        </span>
                      </button>
                    <?php endforeach; ?>
                  </div>
                </div>
              <?php else: ?>
                <div class="poll-status-note" role="status">
                  Гласуването по този въпрос е приключило.
                </div>
              <?php endif; ?>


            </div>
          </div>
        </div>

        <?php if ($isPollActive): ?>
          <div class="izb-poll-analysis izb-poll-analysis--large" aria-label="Анализ към анкетата">
            <div class="izb-poll-analysis__copy">
              <span class="izb-poll-analysis__icon"><i class="fa-solid fa-chart-line" aria-hidden="true"></i></span>
              <span>
                <span class="izb-poll-analysis__eyebrow">Анализ</span>
                <span class="izb-poll-analysis__title">
                  <?php if ($relatedAnalysis && $hasPremiumAccess): ?>
                    <?= izb_analysis_h($relatedAnalysis['title']) ?>
                  <?php elseif ($relatedAnalysis): ?>
                    Публикуван анализ към анкетата
                  <?php else: ?>
                    Анализ към анкетата
                  <?php endif; ?>
                </span>
                <span class="izb-poll-analysis__text">
                  <?php if ($relatedAnalysis && $hasPremiumAccess): ?>
                    Гледайте видео анализа и допълнителния контекст към резултатите.
                  <?php elseif ($relatedAnalysis): ?>
                    Регистрирайте се и активирайте достъп, за да гледате анализа.
                  <?php else: ?>
                    Анализът ще се появи тук след публикуването му.
                  <?php endif; ?>
                </span>
              </span>
            </div>
            <div class="izb-poll-analysis__actions">
              <?php if ($relatedAnalysis && $hasPremiumAccess): ?>
                <a class="btn btn-primary" href="<?= htmlspecialchars($relatedAnalysisTarget, ENT_QUOTES, 'UTF-8') ?>"><i class="fa-solid fa-play me-1"></i> Виж анализа</a>
              <?php elseif (!$isRegisteredUser): ?>
                <a class="btn btn-primary" href="/register.php?return_to=<?= urlencode($relatedAnalysisTarget) ?>"><i class="fa-solid fa-user-plus me-1"></i> Регистрация</a>
              <?php elseif (!$hasPremiumAccess): ?>
                <a class="btn btn-primary" href="/subscribe?return_to=<?= urlencode($relatedAnalysisTarget) ?>"><i class="fa-solid fa-credit-card me-1"></i> Абонамент - 6 €</a>
              <?php else: ?>
                <a class="btn btn-outline-primary" href="/analyses">Всички анализи</a>
              <?php endif; ?>
            </div>
          </div>
        <?php endif; ?>

      </div>
    </div>
  </div>
</section>

<?= izb_render_site_footer() ?>

<script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/bodymovin/5.9.6/lottie.min.js"></script>

<script>
  // ===========================
  // Lottie Hamburger Animation
  // ===========================
  const hamburgerContainer = document.getElementById('hamburgerLottie');
  const hamburgerAnimation = lottie.loadAnimation({
    container: hamburgerContainer,
    renderer: 'svg',
    loop: false,
    autoplay: false,
    path: '/assets/lottie/hamburger.json'
  });
  hamburgerAnimation.setSpeed(2);

  let isMenuOpen = false;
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

  // ===========================
  // Animate Value Function
  // ===========================
  function animateValue(el, start, end, duration, formatter = null) {
    if (!el) return;
    const from = Number.isFinite(start) ? start : 0;
    const to = Number.isFinite(end) ? end : 0;
    if (duration <= 0 || from === to) {
      el.textContent = typeof formatter === 'function' ? formatter(to) : String(to);
      return;
    }

    let startTs = null;
    const ease = (t) => (t < 0.5)
      ? 4 * t * t * t
      : 1 - Math.pow(-2 * t + 2, 3) / 2;

    const step = (ts) => {
      if (!startTs) startTs = ts;
      const progress = Math.min((ts - startTs) / duration, 1);
      const value = Math.round(from + (to - from) * ease(progress));
      el.textContent = typeof formatter === 'function' ? formatter(value) : String(value);
      if (progress < 1) window.requestAnimationFrame(step);
    };

    window.requestAnimationFrame(step);
  }

  function voteWord(count) {
    return Number(count) === 1 ? 'глас' : 'гласа';
  }

  function animateLayoutChange(container, mutate) {
    if (!container || typeof mutate !== 'function' || !container.children.length) {
      if (typeof mutate === 'function') mutate();
      return;
    }

    const before = new Map();
    Array.from(container.children).forEach(child => {
      if (!child.hidden) before.set(child, child.getBoundingClientRect());
    });

    mutate();

    requestAnimationFrame(() => {
      Array.from(container.children).forEach(child => {
        const first = before.get(child);
        if (!first || child.hidden) return;
        const last = child.getBoundingClientRect();
        const dx = first.left - last.left;
        const dy = first.top - last.top;
        if (Math.abs(dx) < 0.5 && Math.abs(dy) < 0.5) return;

        child.style.transition = 'none';
        child.style.transform = `translate(${dx}px, ${dy}px)`;
        child.getBoundingClientRect();

        requestAnimationFrame(() => {
          child.style.transition = '';
          child.style.transform = '';
        });
      });
    });
  }

  function animateSummaryLayout(mutate) {
    const resultSummary = document.querySelector('.results-summary');
    animateLayoutChange(resultSummary, mutate);
  }

  // ===========================
  // MULTI ANSWER: State / Helpers
  // ===========================
  const pollId = <?= json_encode($pollId) ?>;
  const isPollActive = <?= json_encode($isPollActive) ?>;

  const ANSWERS = <?= json_encode($frontendAnswers, JSON_UNESCAPED_UNICODE) ?>;
  const CAN_VIEW_RESULTS = <?= json_encode($canViewFullResults) ?>;
  const HAS_PREMIUM_ACCESS = <?= json_encode($hasPremiumAccess) ?>;
  const CAN_VOTE = <?= json_encode($canVote) ?>;
  const ALLOWS_GUEST_VOTING = <?= json_encode($allowsGuestVoting) ?>;
  const USER_IS_LOGGED_IN = <?= json_encode($currentUserId > 0) ?>;
  const CURRENT_USER_VOTE_ID = <?= json_encode($currentUserVoteId) ?>;
  // Keep the current user's vote mutable on the client.
  // The PHP-rendered CURRENT_USER_VOTE_ID is only the initial value; after an
  // unvote/re-vote, relying on that stale constant can make the UI treat a
  // valid re-vote for the same option as another unvote.
  let currentUserVoteId = parseInt(CURRENT_USER_VOTE_ID || 0, 10) || 0;
  const LOGIN_REDIRECT_URL = <?= json_encode($loginRedirect) ?>;
  const SUBSCRIBE_REDIRECT_URL = <?= json_encode($subscribeRedirect) ?>;
  const REGISTER_REDIRECT_URL = <?= json_encode($registerRedirect) ?>;
  const CSRF_TOKEN = <?= json_encode(izb_csrf_token()) ?>;
  const INITIAL_PERCENTS = <?= json_encode($initialPercents, JSON_UNESCAPED_UNICODE) ?>;
  const INITIAL_TOTAL_VOTES = <?= json_encode($frontendTotalVotes) ?>;

  const YES_ID = <?= json_encode($yesAnswerId) ?>;
  const NO_ID  = <?= json_encode($noAnswerId) ?>;

  const totalVotesEl = document.getElementById('totalVotes');
  const resultsTotalVotesEl = document.getElementById('resultsTotalVotes');
  const voteButtonsEl = document.getElementById('voteButtons');
  const resultsWrapperEl = document.getElementById('resultsWrapper');
  const resultsPanelEl = document.getElementById('resultsPanel');
  const resultsPlaceholderEl = document.getElementById('resultsPlaceholder');
  const resultsPlaceholderTitleEl = document.getElementById('resultsPlaceholderTitle');
  const resultsPlaceholderTextEl = document.getElementById('resultsPlaceholderText');
  const userChoicePillEl = document.getElementById('userChoicePill');
  const userChoiceLabelEl = document.getElementById('userChoiceLabel');
  const resultsEyebrowEl = document.getElementById('resultsEyebrow');
  const RESULTS_REVEAL_DURATION = 760;
  const FIRST_RESULTS_BAR_DELAY = 260;
  const VOTE_BUTTONS_HIDE_DURATION = 620;
  const HAS_EXISTING_VOTE_SERVER = <?= json_encode($hasExistingVoteServer) ?>;
  const voteButtonsWrapEl = document.getElementById('voteButtons');

  if (totalVotesEl) totalVotesEl.textContent = INITIAL_TOTAL_VOTES;
  if (resultsTotalVotesEl) resultsTotalVotesEl.textContent = INITIAL_TOTAL_VOTES;

  function computeTotalVotes(list) {
    let tot = 0;
    list.forEach(a => { tot += parseInt(a.votes || 0, 10) || 0; });
    return Math.max(0, tot);
  }

  function computePercents(list) {
    const total = computeTotalVotes(list);
    const percents = {};
    if (total <= 0) {
      list.forEach(a => { percents[parseInt(a.id, 10)] = 0; });
      return { total: 0, percents };
    }

    let sum = 0;
    list.forEach(a => {
      const id = parseInt(a.id, 10);
      const pct = Math.round(((parseInt(a.votes || 0, 10) || 0) / total) * 100);
      percents[id] = pct;
      sum += pct;
    });

    if (list.length > 0) {
      const lastId = parseInt(list[list.length - 1].id, 10);
      percents[lastId] = Math.max(0, (percents[lastId] || 0) + (100 - sum));
    }

    return { total, percents };
  }

  function getAnswerLabel(answerId, list = ANSWERS) {
    const found = list.find(a => parseInt(a.id, 10) === parseInt(answerId, 10));
    return found ? String(found.label || '') : '';
  }

  function getVotedAnswerId() {
    const keyNew = 'poll_' + pollId + '_answer_id';
    const keyOld = 'poll_' + pollId + '_vote_type';

    const newVal = Cookies.get(keyNew);
    if (newVal) {
      const n = parseInt(newVal, 10);
      return Number.isFinite(n) ? n : 0;
    }

    const oldVal = Cookies.get(keyOld);
    if (oldVal === 'upvote' && YES_ID) return YES_ID;
    if (oldVal === 'downvote' && NO_ID) return NO_ID;
    return 0;
  }

  function setVotedAnswerId(answerId) {
    Cookies.set('poll_' + pollId + '_answer_id', String(answerId), { expires: 365 });
  }

  function clearVotedAnswer() {
    Cookies.remove('poll_' + pollId + '_answer_id');
    Cookies.remove('poll_' + pollId + '_vote_type');
  }

  let resultsRevealTimer = null;
  let resultsHideTimer = null;

  function clearResultsTimers() {
    if (resultsRevealTimer) {
      clearTimeout(resultsRevealTimer);
      resultsRevealTimer = null;
    }
    if (resultsHideTimer) {
      clearTimeout(resultsHideTimer);
      resultsHideTimer = null;
    }
  }

  function expandResultsPanel() {
    if (!resultsPanelEl) return;
    resultsPanelEl.classList.remove('is-collapsed');
    resultsPanelEl.classList.add('is-expanded');
  }

  function collapseResultsPanel() {
    if (!resultsPanelEl) return;
    resultsPanelEl.classList.remove('is-expanded');
    resultsPanelEl.classList.add('is-collapsed');
  }

  function setResultsState(state) {
    if (!resultsPanelEl) return;
    const nextState = state || 'revealed';
    resultsPanelEl.classList.remove('results-locked', 'results-awaiting-vote');
    if (nextState === 'locked') {
      resultsPanelEl.classList.add('results-locked');
    } else if (nextState === 'awaiting-vote') {
      resultsPanelEl.classList.add('results-awaiting-vote');
    }
  }

  function showResultsWrapper(options = {}) {
    const instant = !!options.instant;
    const state = Object.prototype.hasOwnProperty.call(options, 'state')
      ? String(options.state || 'revealed')
      : (CAN_VIEW_RESULTS ? 'revealed' : 'locked');
    clearResultsTimers();
    if (resultsWrapperEl) {
      resultsWrapperEl.classList.remove('results-hidden', 'js-init-hidden');
      resultsWrapperEl.style.transition = instant ? 'none' : '';
    }
    if (resultsPlaceholderEl) {
      resultsPlaceholderEl.classList.add('results-placeholder-hidden');
      resultsPlaceholderEl.classList.remove('js-init-hidden');
    }
    setResultsState(state);
    requestAnimationFrame(() => {
      if (resultsPanelEl) {
        resultsPanelEl.style.transition = instant ? 'none' : '';
        expandResultsPanel();
      }
      if (instant) {
        requestAnimationFrame(() => {
          if (resultsWrapperEl) resultsWrapperEl.style.transition = '';
          if (resultsPanelEl) resultsPanelEl.style.transition = '';
        });
      }
    });
  }

  function hideResultsWrapper(options = {}) {
    const instant = !!options.instant;
    const state = Object.prototype.hasOwnProperty.call(options, 'state')
      ? String(options.state || 'locked')
      : 'locked';
    clearResultsTimers();
    if (resultsWrapperEl) {
      resultsWrapperEl.classList.remove('results-hidden', 'js-init-hidden');
      resultsWrapperEl.style.transition = instant ? 'none' : '';
    }
    if (resultsPanelEl) {
      resultsPanelEl.style.transition = instant ? 'none' : '';
      expandResultsPanel();
    }
    setResultsState(state);
    setPlaceholderCopy();
    if (resultsPlaceholderEl) {
      resultsPlaceholderEl.classList.add('results-placeholder-hidden');
      resultsPlaceholderEl.classList.remove('js-init-hidden');
    }
    if (instant) {
      requestAnimationFrame(() => {
        if (resultsWrapperEl) resultsWrapperEl.style.transition = '';
        if (resultsPanelEl) resultsPanelEl.style.transition = '';
      });
    }
  }

  function runResultsUpdateAfterReveal(list, options = {}) {
    const fromZero = !!options.fromZero;
    const delay = options.immediate ? 0 : FIRST_RESULTS_BAR_DELAY;
    clearResultsTimers();
    resultsRevealTimer = setTimeout(() => {
      updateResultsDisplay(list, { fromZero });
      resultsRevealTimer = null;
    }, delay);
  }

  function showButtonStats() {
    if (voteButtonsEl) voteButtonsEl.classList.add('show-stats');
  }

  function hideButtonStats() {
    if (voteButtonsEl) voteButtonsEl.classList.remove('show-stats');
  }

  function setPlaceholderCopy() {
    if (!resultsPlaceholderEl) return;

    let title = '';
    let text = '';

    if (!USER_IS_LOGGED_IN && CAN_VOTE) {
      title = 'Гласувайте без регистрация';
      text = 'Изберете един отговор. След гласа си веднага ще видите актуалното разпределение на гласовете.';
    } else if (!CAN_VOTE) {
      title = 'Гласуването по тази анкета е приключило';
      text = 'Активните анкети са отворени за гласуване без регистрация. Абонаментът отключва подробните архивни резултати.';
    } else {
      title = 'Резултатите се отключват след вашия глас';
      text = 'Изберете един отговор и веднага ще видите актуалното разпределение на гласовете.';
    }

    if (resultsPlaceholderTitleEl) resultsPlaceholderTitleEl.textContent = title;
    if (resultsPlaceholderTextEl) resultsPlaceholderTextEl.textContent = text;
    resultsPlaceholderEl.classList.remove('js-init-hidden');
  }

  function resetDisplayedResults(totalOverride = INITIAL_TOTAL_VOTES) {
    const safeTotal = Math.max(0, parseInt(totalOverride, 10) || 0);
    if (totalVotesEl) totalVotesEl.textContent = safeTotal;
    if (resultsTotalVotesEl) resultsTotalVotesEl.textContent = safeTotal;

    ANSWERS.forEach(a => {
      const id = parseInt(a.id, 10);
      const fillEl = document.getElementById('fill-' + id);
      const pctEl = document.getElementById('percent-' + id);
      const votesEl = document.getElementById('votes-' + id);
      const votesWordEl = document.getElementById('votesWord-' + id);
      const btnCountEl = document.getElementById('btnCount-' + id);
      const badgeEl = document.getElementById('leaderBadge-' + id);
      const rowEl = document.getElementById('resultRow-' + id);

      if (fillEl) fillEl.style.width = '0%';
      if (pctEl) pctEl.textContent = '0%';
      if (votesEl) votesEl.textContent = '0';
      if (votesWordEl) votesWordEl.textContent = voteWord(0);
      if (btnCountEl) btnCountEl.textContent = '0 ' + voteWord(0);
      if (badgeEl) badgeEl.hidden = true;
      if (rowEl) rowEl.classList.remove('is-leading');
    });
  }

  function updateUserChoice(answerId, list = ANSWERS) {
    if (!userChoicePillEl || !userChoiceLabelEl) return;
    const label = answerId ? getAnswerLabel(answerId, list) : '';
    animateSummaryLayout(() => {
      if (!label) {
        userChoicePillEl.hidden = true;
        userChoiceLabelEl.textContent = '—';
        return;
      }
      userChoicePillEl.hidden = false;
      userChoiceLabelEl.textContent = label;
    });
  }


  function showVotingButtons() {
    if (!voteButtonsWrapEl) return;
    voteButtonsWrapEl.classList.remove('vote-buttons-hidden');
  }

  function hideVotingButtons() {
    if (!voteButtonsWrapEl) return;
    voteButtonsWrapEl.classList.add('vote-buttons-hidden');
  }

  function updateAnswerButtons(selectedAnswerId) {
    const buttons = document.querySelectorAll('#voteButtons [data-answer-id]');
    buttons.forEach(btn => {
      const id = parseInt(btn.getAttribute('data-answer-id'), 10);
      const isSelected = !!selectedAnswerId && id === selectedAnswerId;
      btn.classList.toggle('is-selected', isSelected);
      btn.setAttribute('aria-pressed', isSelected ? 'true' : 'false');
    });

    const rows = document.querySelectorAll('#resultsList .result-row[data-answer-id]');
    rows.forEach(row => {
      const id = parseInt(row.getAttribute('data-answer-id'), 10);
      row.classList.toggle('is-selected', !!selectedAnswerId && id === selectedAnswerId);
    });
  }

  function getOriginalSortOrder(answer, fallbackIndex = 0) {
    const id = parseInt(answer?.id, 10);
    const row = Number.isFinite(id) ? document.getElementById('resultRow-' + id) : null;
    const fromAnswer = parseInt(answer?.sort_order ?? answer?.sortOrder ?? '', 10);
    if (Number.isFinite(fromAnswer)) return fromAnswer;
    const fromRow = parseInt(row?.getAttribute('data-sort-order') || '', 10);
    if (Number.isFinite(fromRow)) return fromRow;
    return fallbackIndex;
  }

  function getSortedAnswersByVotes(list) {
    return Array.isArray(list)
      ? [...list].sort((a, b) => {
          const votesA = parseInt(a?.votes || 0, 10) || 0;
          const votesB = parseInt(b?.votes || 0, 10) || 0;
          if (votesB !== votesA) return votesB - votesA;
          const orderA = getOriginalSortOrder(a, 0);
          const orderB = getOriginalSortOrder(b, 0);
          if (orderA !== orderB) return orderA - orderB;
          return (parseInt(a?.id || 0, 10) || 0) - (parseInt(b?.id || 0, 10) || 0);
        })
      : [];
  }

  function reorderResultRowsByVotes(list, { animate = true } = {}) {
    const resultsList = document.getElementById('resultsList');
    if (!resultsList || !Array.isArray(list) || list.length < 2) return;

    const rowsById = new Map();
    resultsList.querySelectorAll('.result-row[data-answer-id]').forEach(row => {
      rowsById.set(parseInt(row.getAttribute('data-answer-id'), 10), row);
    });

    const sortedRows = getSortedAnswersByVotes(list)
      .map(answer => rowsById.get(parseInt(answer.id, 10)))
      .filter(Boolean);

    if (sortedRows.length < 2) return;

    const currentRows = Array.from(resultsList.children).filter(row => row.matches?.('.result-row[data-answer-id]'));
    const alreadySorted = sortedRows.every((row, index) => currentRows[index] === row);
    if (alreadySorted) return;

    const shouldAnimate = animate && !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const firstRects = new Map();
    if (shouldAnimate) {
      currentRows.forEach(row => firstRects.set(row, row.getBoundingClientRect()));
    }

    const fragment = document.createDocumentFragment();
    sortedRows.forEach(row => fragment.appendChild(row));
    resultsList.appendChild(fragment);

    if (!shouldAnimate) return;

    sortedRows.forEach(row => {
      const first = firstRects.get(row);
      const last = row.getBoundingClientRect();
      const deltaY = first ? first.top - last.top : 0;
      if (!deltaY) return;
      row.style.transition = 'none';
      row.style.transform = `translateY(${deltaY}px)`;
      row.offsetHeight;
      requestAnimationFrame(() => {
        row.style.transition = 'transform 620ms cubic-bezier(.22,.74,.2,1), border-color 0.24s ease, box-shadow 0.24s ease, background-color 0.24s ease';
        row.style.transform = '';
      });
      window.setTimeout(() => {
        row.style.transition = '';
        row.style.transform = '';
      }, 700);
    });
  }

  function updateResultsDisplay(list, { fromZero = false } = {}) {
    const calc = computePercents(list);
    const total = calc.total;
    const percents = calc.percents;

    const currentFooterTotal = parseInt(totalVotesEl?.textContent || '0', 10) || 0;
    const currentPanelTotal = parseInt(resultsTotalVotesEl?.textContent || '0', 10) || 0;

    animateValue(totalVotesEl, fromZero ? 0 : currentFooterTotal, total, 760);
    animateValue(resultsTotalVotesEl, fromZero ? 0 : currentPanelTotal, total, 760);

    reorderResultRowsByVotes(list, { animate: !fromZero });

    let leaderId = 0;
    let leaderPct = -1;
    list.forEach(a => {
      const id = parseInt(a.id, 10);
      const pct = parseInt(percents[id] ?? 0, 10);
      if (pct > leaderPct) {
        leaderPct = pct;
        leaderId = id;
      }
    });

    list.forEach(a => {
      const id = parseInt(a.id, 10);
      const votes = parseInt(a.votes || 0, 10) || 0;
      const pct = parseInt(percents[id] ?? 0, 10);
      const fillEl = document.getElementById('fill-' + id);
      const pctEl = document.getElementById('percent-' + id);
      const votesEl = document.getElementById('votes-' + id);
      const votesWordEl = document.getElementById('votesWord-' + id);
      const btnCountEl = document.getElementById('btnCount-' + id);
      const badgeEl = document.getElementById('leaderBadge-' + id);
      const rowEl = document.getElementById('resultRow-' + id);

      if (fillEl) {
        if (fromZero) fillEl.style.width = '0%';
        requestAnimationFrame(() => {
          fillEl.style.width = pct + '%';
        });
      }

      const currentPct = parseInt((pctEl?.textContent || '0').replace('%', ''), 10) || 0;
      const currentVotes = parseInt(votesEl?.textContent || '0', 10) || 0;
      animateValue(pctEl, fromZero ? 0 : currentPct, pct, 760, value => value + '%');
      animateValue(votesEl, fromZero ? 0 : currentVotes, votes, 760, value => String(value));
      if (votesWordEl) votesWordEl.textContent = voteWord(votes);
      if (btnCountEl) btnCountEl.textContent = votes + ' ' + voteWord(votes);
      if (badgeEl) badgeEl.hidden = !(total > 0 && id === leaderId);
      if (rowEl) rowEl.classList.toggle('is-leading', total > 0 && id === leaderId);
    });
  }

  function initializeVotedState() {
    // За логнати потребители вярваме само на server-side вота от poll_votes.
    // Cookie не трябва да отключва резултатите на абонат, ако няма реален записан вот.
    const votedId = currentUserVoteId || (!USER_IS_LOGGED_IN ? getVotedAnswerId() : 0);
    if (votedId) updateAnswerButtons(votedId);
    return votedId || 0;
  }

  <?php if ($isPollActive): ?>
  function submitVote(answerId) {
    const prevAnswerId = currentUserVoteId || (!USER_IS_LOGGED_IN ? (getVotedAnswerId() || 0) : 0);

    $.ajax({
      url: '/backend/vote.php',
      type: 'POST',
      data: {
        poll_id: pollId,
        answer_id: answerId,
        prev_answer_id: prevAnswerId,
        csrf_token: CSRF_TOKEN
      },
      success: function(resp) {
        try {
          const res = (typeof resp === 'string') ? JSON.parse(resp) : resp;

          if (!res.success) {
            if (res.redirect) { window.location.href = res.redirect; return; }
            alert(res.message || 'Възникна грешка.');
            return;
          }

          const updatedAnswers = Array.isArray(res.answers) ? res.answers : ANSWERS;
          const wasHidden = !!resultsWrapperEl && resultsWrapperEl.classList.contains('results-hidden');
          const placeholderVisible = !!resultsPlaceholderEl && !resultsPlaceholderEl.classList.contains('results-placeholder-hidden');
          const inPreviewState = !!resultsPanelEl && (resultsPanelEl.classList.contains('results-locked') || resultsPanelEl.classList.contains('results-awaiting-vote'));
          const needsFirstRevealDelay = wasHidden || placeholderVisible || inPreviewState;
          const isChangingExistingVote = !!prevAnswerId && prevAnswerId !== answerId && !needsFirstRevealDelay;

          const nextUserVoteId = parseInt(res.current_user_vote_id || 0, 10) || 0;
          currentUserVoteId = nextUserVoteId;

          if (res.did_unvote) {
            clearVotedAnswer();
            updateAnswerButtons(0);
            updateUserChoice(0, updatedAnswers);
            if (ALLOWS_GUEST_VOTING) showVotingButtons();
            else hideVotingButtons();
            hideButtonStats();
            resetDisplayedResults(computeTotalVotes(updatedAnswers));
            if (CAN_VIEW_RESULTS && isPollActive) {
              showResultsWrapper({ instant: false, state: 'revealed' });
              showButtonStats();
              runResultsUpdateAfterReveal(updatedAnswers, { fromZero: false, immediate: true });
            } else {
              showResultsWrapper({ instant: false, state: isPollActive && CAN_VOTE ? 'awaiting-vote' : 'locked' });
            }
            return;
          }

          const selectedAnswerId = nextUserVoteId || answerId;
          setVotedAnswerId(selectedAnswerId);
          updateAnswerButtons(selectedAnswerId);
          updateUserChoice(selectedAnswerId, updatedAnswers);
          if (ALLOWS_GUEST_VOTING) showVotingButtons();
          else hideVotingButtons();
          showResultsWrapper({ instant: false, state: 'revealed' });
          showButtonStats();
          if (resultsEyebrowEl) resultsEyebrowEl.textContent = 'Текущи резултати';
          if (resultsWrapperEl) resultsWrapperEl.classList.remove('js-init-hidden');
          if (resultsPlaceholderEl) resultsPlaceholderEl.classList.remove('js-init-hidden');

          if (needsFirstRevealDelay) resetDisplayedResults();
          runResultsUpdateAfterReveal(updatedAnswers, {
            fromZero: needsFirstRevealDelay,
            immediate: isChangingExistingVote || !needsFirstRevealDelay
          });
        } catch (e) {
          alert('Невалиден отговор от сървъра.');
        }
      },
      error: function() {
        alert('Възникна грешка при изпращане на глас.');
      }
    });
  }
  <?php endif; ?>

  // ===========================
  // DOM Ready: Navbar / hamburger + voted state
  // ===========================
  document.addEventListener('DOMContentLoaded', () => {
    const navbar = document.getElementById('mainNav');
    const sections = document.querySelectorAll('.dark-section, .light-section');
    const navHeight = 60;

    function updateNavbarAndHamburger() {
      let currentType = 'dark';
      for (let i = 0; i < sections.length; i++) {
        const rect = sections[i].getBoundingClientRect();
        if (rect.top <= navHeight && rect.bottom >= 0) {
          currentType = sections[i].classList.contains('dark-section') ? 'dark' : 'light';
          break;
        }
      }
      if (currentType === 'dark') {
        navbar.classList.add('navbar-dark-mode');
        navbar.classList.remove('navbar-light-mode');
        hamburgerContainer.style.filter = 'invert(0)';
      } else {
        navbar.classList.add('navbar-light-mode');
        navbar.classList.remove('navbar-dark-mode');
        hamburgerContainer.style.filter = 'invert(1)';
      }
    }

    window.addEventListener('scroll', updateNavbarAndHamburger, { passive: true });
    updateNavbarAndHamburger();

    const votedId = initializeVotedState();
    const hasServerVote = !!(HAS_EXISTING_VOTE_SERVER || currentUserVoteId);
    let initialState = 'locked';

    if (!isPollActive) {
      initialState = CAN_VIEW_RESULTS ? 'revealed' : 'locked';
    } else if (CAN_VIEW_RESULTS) {
      // Public poll 116 and registered users can see the current results without payment.
      initialState = 'revealed';
    } else {
      // Active polls are open to everyone. Before an anonymous visitor votes,
      // present the rows as answer choices, not as visually "locked" results.
      initialState = CAN_VOTE ? 'awaiting-vote' : 'locked';
    }

    if (ALLOWS_GUEST_VOTING && CAN_VOTE) showVotingButtons();
    else hideVotingButtons();
    showResultsWrapper({ instant: true, state: initialState });
    if (initialState === 'revealed') {
      showButtonStats();
      updateUserChoice(votedId || 0, ANSWERS);
      updateAnswerButtons(votedId || 0);
      updateResultsDisplay(ANSWERS, { fromZero: false });
    } else {
      hideButtonStats();
      updateUserChoice(0, ANSWERS);
      updateAnswerButtons(0);
      resetDisplayedResults(INITIAL_TOTAL_VOTES);
    }
    if (resultsWrapperEl) resultsWrapperEl.classList.remove('js-init-hidden');
    if (resultsPlaceholderEl) {
      resultsPlaceholderEl.classList.add('results-placeholder-hidden');
      resultsPlaceholderEl.classList.remove('js-init-hidden');
    }
  });


  function startLockedAccessFlow() {
    if (isPollActive && CAN_VOTE) {
      // Active polls are open to guests. The voting buttons on this page are the
      // access path; do not redirect anonymous visitors to registration.
      if (voteButtonsEl) voteButtonsEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
      return;
    }
    window.location.href = USER_IS_LOGGED_IN ? SUBSCRIBE_REDIRECT_URL : REGISTER_REDIRECT_URL;
  }

  document.addEventListener('DOMContentLoaded', () => {
    const resultsLockedNotice = document.getElementById('resultsLockedNotice');
    if (!resultsLockedNotice) return;

    resultsLockedNotice.addEventListener('click', (e) => {
      if (e.target.closest('a')) return;
      startLockedAccessFlow();
    });

    resultsLockedNotice.addEventListener('keydown', (e) => {
      if (e.key !== 'Enter' && e.key !== ' ') return;
      e.preventDefault();
      startLockedAccessFlow();
    });
  });

  // ===========================
  // Click handlers for vote buttons
  // ===========================
  <?php if ($isPollActive): ?>
  document.addEventListener('DOMContentLoaded', () => {
    const voteWrap = document.getElementById('voteButtons');

    if (voteWrap) {
      voteWrap.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-answer-id]');
        if (!btn) return;

        const id = parseInt(btn.getAttribute('data-answer-id'), 10);
        if (!id) return;

        if (!CAN_VOTE) {
          window.location.href = LOGIN_REDIRECT_URL;
          return;
        }

        submitVote(id);
      });
    }

    const resultsList = document.getElementById('resultsList');
    if (resultsList) {
      const rows = resultsList.querySelectorAll('.result-row[data-answer-id]');
      rows.forEach(row => row.classList.add('is-interactive'));

      resultsList.addEventListener('click', (e) => {
        const row = e.target.closest('.result-row[data-answer-id]');
        if (!row) return;
        const id = parseInt(row.getAttribute('data-answer-id'), 10);
        if (!id) return;

        if (!CAN_VOTE) {
          window.location.href = LOGIN_REDIRECT_URL;
          return;
        }

        submitVote(id);
      });
    }
  });
  <?php endif; ?>

  // ===========================
  // Lazy loading images
  // ===========================
  document.addEventListener("DOMContentLoaded", function() {
    const lazyImages = document.querySelectorAll('img.lazy');

    if ('IntersectionObserver' in window) {
      const imageObserver = new IntersectionObserver(function(entries) {
        entries.forEach(function(entry) {
          if (entry.isIntersecting) {
            const img = entry.target;
            img.src = img.dataset.src || img.src;
            img.onload = () => img.classList.add('loaded');
            img.classList.remove('lazy');
            imageObserver.unobserve(img);
          }
        });
      });

      lazyImages.forEach(function(img) {
        imageObserver.observe(img);
      });
    } else {
      lazyImages.forEach(function(img) {
        img.src = img.dataset.src || img.src;
        img.onload = () => img.classList.add('loaded');
        img.classList.remove('lazy');
      });
    }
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
        const preferences = {
            analytics: analyticsCookiesCheckbox.checked,
        };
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
    function gtag(){dataLayer.push(arguments);}
    gtag('js', new Date());
    gtag('config', 'GT-PBGXVPDL');
}
</script>
<script>
  document.getElementById("current-year").textContent = new Date().getFullYear();
</script>
</body>
</html>
