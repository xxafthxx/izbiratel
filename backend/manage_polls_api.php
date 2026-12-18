<?php
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/upload_helpers.php';
require_once __DIR__ . '/db_connection.php';

if (!izb_is_admin()) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Нямате права.'], JSON_UNESCAPED_UNICODE);
    exit();
}

function json_out($arr, $code = 200) {
    if (!headers_sent()) {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    }
    echo json_encode($arr, JSON_UNESCAPED_UNICODE);
    exit();
}

function sanitize_text($v) { return trim((string)$v); }
function normalize_db_text($text) {
    $s = (string)$text;
    for ($i=0; $i<3; $i++) {
        $decoded = html_entity_decode($s, ENT_QUOTES, 'UTF-8');
        if ($decoded === $s) break;
        $s = $decoded;
    }
    return $s;
}
function is_yes_label($label) { return mb_strtolower(trim((string)$label)) === 'да'; }
function is_no_label($label)  { return mb_strtolower(trim((string)$label)) === 'не'; }
function answerColorForLabel(string $label, array $usedColors = []): string {
    if (is_yes_label($label)) return '#28a745';
    if (is_no_label($label)) return '#dc3545';
    return pickRandomColorHex($usedColors);
}
function is_yes_no_color($color): bool {
    $c = strtoupper(trim((string)$color));
    return $c === '#28A745' || $c === '#DC3545';
}

function hexToRgb($hex) {
    $hex = ltrim((string)$hex, '#');
    if (strlen($hex) === 3) $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
    $int = hexdec($hex);
    return [($int >> 16) & 255, ($int >> 8) & 255, $int & 255];
}
function luminance($hex) {
    [$r,$g,$b] = hexToRgb($hex);
    return (0.299*$r + 0.587*$g + 0.114*$b);
}
function pickRandomColorHex(array $used = []) {
    $palette = [
        "#0D6EFD", "#6610F2", "#6F42C1", "#D63384", "#FD7E14",
        "#0DCAF0", "#20C997", "#FFC107", "#42A5F5", "#AB47BC",
        "#EC407A", "#FFCA28", "#29B6F6", "#7E57C2", "#FF7043",
        "#26A69A", "#7CB342", "#00ACC1", "#5C6BC0", "#9C27B0"
    ];
    $used = array_map('strtoupper', array_filter($used));

    for ($i=0; $i<120; $i++) {
        $c = $palette[random_int(0, count($palette)-1)];
        if (!in_array(strtoupper($c), $used, true) && luminance($c) >= 90) return $c;
    }
    for ($i=0; $i<200; $i++) {
        $r = random_int(90,235); $g = random_int(90,235); $b = random_int(90,235);
        $hex = sprintf("#%02X%02X%02X",$r,$g,$b);
        if (!in_array(strtoupper($hex), $used, true) && luminance($hex) >= 90) return $hex;
    }
    return "#4DA3FF";
}

function poll_upload_dir($poll_id) { return dirname(__DIR__) . "/uploads/poll_" . (int)$poll_id; }
function ensure_dir($dir) { if (!file_exists($dir)) @mkdir($dir, 0775, true); }
function remove_dir_recursive($dir) {
    if (!is_dir($dir)) return;
    foreach (scandir($dir) as $item) {
        if ($item === '.' || $item === '..') continue;
        $path = $dir . DIRECTORY_SEPARATOR . $item;
        if (is_dir($path)) remove_dir_recursive($path);
        else @unlink($path);
    }
    @rmdir($dir);
}

function ensure_poll_answers_table(PDO $pdo) {
    try { $pdo->query("SELECT 1 FROM poll_answers LIMIT 1"); }
    catch (Exception $e) { throw new Exception("Липсва таблица poll_answers или няма достъп до нея."); }
}

function recalc_total_votes(PDO $pdo, int $poll_id) {
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(votes),0) FROM poll_answers WHERE poll_id = ?");
    $stmt->execute([$poll_id]);
    $sum = (int)$stmt->fetchColumn();

    // if you don't have polls.total_votes, comment this out
    $upd = $pdo->prepare("UPDATE polls SET total_votes = ? WHERE id = ?");
    $upd->execute([$sum, $poll_id]);

    return $sum;
}

function fetch_answers(PDO $pdo, int $poll_id) {
    ensure_poll_answers_table($pdo);

    $stmt = $pdo->prepare("
        SELECT id, poll_id, label, color_hex, votes, sort_order
        FROM poll_answers
        WHERE poll_id = ?
        ORDER BY sort_order ASC, id ASC
    ");
    $stmt->execute([$poll_id]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $yes=null; $no=null; $custom=[];
    foreach ($rows as $r) {
        if (is_yes_label($r['label'])) $yes = $r;
        else if (is_no_label($r['label'])) $no = $r;
        else $custom[] = $r;
    }

    $out=[];
    if ($yes) $out[]=$yes;
    if ($no) $out[]=$no;
    foreach ($custom as $c) $out[]=$c;
    return $out;
}

$action = $_GET['action'] ?? '';

if ($action === 'fetch' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $poll_id = (int)($_GET['id'] ?? 0);
    if ($poll_id <= 0) json_out(['success'=>false,'message'=>'Невалидно ID.'], 400);

    try {
        $stmt = $pdo->prepare("SELECT * FROM polls WHERE id = ?");
        $stmt->execute([$poll_id]);
        $poll = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$poll) json_out(['success'=>false,'message'=>'Няма такъв въпрос.'], 404);

        // Normalize legacy double-escaped text for the admin UI.
        $poll['question'] = normalize_db_text($poll['question'] ?? '');
        $poll['description'] = normalize_db_text($poll['description'] ?? '');

        $answers = fetch_answers($pdo, $poll_id);
        foreach ($answers as &$a) {
            $a['label'] = normalize_db_text($a['label'] ?? '');
        }
        unset($a);
        json_out(['success'=>true,'poll'=>$poll,'answers'=>$answers]);
    } catch (Exception $e) {
        json_out(['success'=>false,'message'=>$e->getMessage()], 500);
    }
}

if ($action === 'update' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    izb_require_csrf_json($_POST['csrf_token'] ?? null);
    $poll_id = (int)($_GET['id'] ?? 0);
    if ($poll_id <= 0) json_out(['success'=>false,'message'=>'Невалидно ID.'], 400);

    try {
        ensure_poll_answers_table($pdo);

        $question = sanitize_text($_POST['question'] ?? '');
        $description = sanitize_text($_POST['description'] ?? '');

        if ($question === '') json_out(['success'=>false,'message'=>'Полето за въпрос е задължително.'], 400);

        $stmt = $pdo->prepare("SELECT * FROM polls WHERE id = ?");
        $stmt->execute([$poll_id]);
        $poll = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$poll) json_out(['success'=>false,'message'=>'Няма такъв въпрос.'], 404);

        $answer_id = $_POST['answer_id'] ?? [];
        $answer_label = $_POST['answer_label'] ?? [];
        if (!is_array($answer_id)) $answer_id = [];
        if (!is_array($answer_label)) $answer_label = [];

        $pdo->beginTransaction();

        // Update poll text
        // IMPORTANT: Store raw text in DB. Escape on output (when rendering HTML), not on input.
        $up = $pdo->prepare("UPDATE polls SET question = ?, description = ? WHERE id = ?");
        $up->execute([$question, $description, $poll_id]);

        // Optional image. Validate content, MIME, size and store under a generated filename.
        if (isset($_FILES['image']) && ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $image_url = izb_store_uploaded_poll_image($_FILES['image'], $poll_id, 'main');
            $pdo->prepare("UPDATE polls SET image_url = ? WHERE id = ?")->execute([$image_url, $poll_id]);
        }

        // Existing answer ids and colors
        $stmt = $pdo->prepare("SELECT id, label, color_hex FROM poll_answers WHERE poll_id = ?");
        $stmt->execute([$poll_id]);
        $existing = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $existingById = [];
        $existingIds = [];
        foreach ($existing as $ex) {
            $eid = (int)$ex['id'];
            $existingById[$eid] = $ex;
            $existingIds[] = $eid;
        }

        // Incoming answers (ordered). Да/Не are normal admin-entered answers, not forced defaults.
        $incomingAnswers = [];
        $n = max(count($answer_id), count($answer_label));
        for ($i=0; $i<$n; $i++) {
            $id = (int)($answer_id[$i] ?? 0);
            $lab = sanitize_text($answer_label[$i] ?? '');
            if ($lab === '') continue;
            $incomingAnswers[] = ['id'=>$id, 'label'=>mb_substr($lab, 0, 255)];
        }

        if (count($incomingAnswers) < 1) {
            json_out(['success'=>false,'message'=>'Добавете поне един отговор.'], 400);
        }
        if (count($incomingAnswers) > 30) {
            json_out(['success'=>false,'message'=>'Твърде много отговори (макс. 30).'], 400);
        }

        $incomingExistingIds = [];
        foreach ($incomingAnswers as $row) {
            if ($row['id'] > 0) $incomingExistingIds[] = (int)$row['id'];
        }

        // Delete removed answers
        foreach ($existingIds as $eid) {
            if (!in_array($eid, $incomingExistingIds, true)) {
                $pdo->prepare("DELETE FROM poll_answers WHERE id=? AND poll_id=?")->execute([$eid, $poll_id]);
            }
        }

        // Used colors
        $stmt = $pdo->prepare("SELECT color_hex FROM poll_answers WHERE poll_id = ?");
        $stmt->execute([$poll_id]);
        $usedColors = $stmt->fetchAll(PDO::FETCH_COLUMN);
        $usedColors = array_values(array_filter(array_map('strtoupper', $usedColors)));

        // Update existing / insert new answers. Да is green, Не is red whenever the admin types them.
        $upd = $pdo->prepare("UPDATE poll_answers SET label=?, color_hex=?, sort_order=? WHERE id=? AND poll_id=?");
        $ins = $pdo->prepare("INSERT INTO poll_answers (poll_id, label, color_hex, votes, sort_order) VALUES (?, ?, ?, 0, ?)");

        $sort = 1;
        foreach ($incomingAnswers as $row) {
            $label = $row['label'];
            if ($row['id'] > 0 && isset($existingById[(int)$row['id']])) {
                $oldColor = (string)($existingById[(int)$row['id']]['color_hex'] ?? '');
                if (is_yes_label($label) || is_no_label($label)) {
                    $color = answerColorForLabel($label, $usedColors);
                } elseif ($oldColor !== '' && !is_yes_no_color($oldColor)) {
                    $color = $oldColor;
                } else {
                    $color = pickRandomColorHex($usedColors);
                }
                $usedColors[] = strtoupper($color);
                $upd->execute([$label, $color, $sort, (int)$row['id'], $poll_id]);
            } else {
                $color = answerColorForLabel($label, $usedColors);
                $usedColors[] = strtoupper($color);
                $ins->execute([$poll_id, $label, $color, $sort]);
            }
            $sort++;
        }

        recalc_total_votes($pdo, $poll_id);

        $pdo->commit();
        json_out(['success'=>true,'message'=>'Въпросът беше успешно обновен!']);
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        json_out(['success'=>false,'message'=>$e->getMessage()], 500);
    }
}

if ($action === 'delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    izb_require_csrf_json($_POST['csrf_token'] ?? null);
    $poll_id = (int)($_GET['id'] ?? 0);
    if ($poll_id <= 0) json_out(['success'=>false,'message'=>'Невалидно ID.'], 400);

    try {
        $pdo->beginTransaction();

        try {
            ensure_poll_answers_table($pdo);
            $pdo->prepare("DELETE FROM poll_answers WHERE poll_id=?")->execute([$poll_id]);
        } catch (Exception $e) {}

        $pdo->prepare("DELETE FROM polls WHERE id=?")->execute([$poll_id]);

        $pdo->commit();

        remove_dir_recursive(poll_upload_dir($poll_id));
        json_out(['success'=>true,'message'=>'Въпросът беше успешно изтрит!']);
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        json_out(['success'=>false,'message'=>$e->getMessage()], 500);
    }
}

json_out(['success'=>false,'message'=>'Невалидно действие.'], 400);
