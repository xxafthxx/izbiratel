<?php
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/upload_helpers.php';
require_once __DIR__ . '/db_connection.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

function poll_json_out(array $payload, int $code = 200): void {
    if (!headers_sent()) {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function pickRandomColorHex(array $used = []) {
    $palette = [
        "#0D6EFD", "#6610F2", "#6F42C1", "#D63384", "#FD7E14",
        "#0DCAF0", "#20C997", "#FFC107", "#795548", "#607D8B",
        "#3F51B5", "#9C27B0", "#00ACC1", "#8E24AA", "#5C6BC0",
        "#FF7043", "#26A69A", "#7CB342", "#8D6E63", "#42A5F5",
        "#AB47BC", "#EC407A", "#FFCA28", "#29B6F6", "#7E57C2"
    ];

    $candidates = array_values(array_diff($palette, $used));
    if (!empty($candidates)) {
        return $candidates[random_int(0, count($candidates) - 1)];
    }

    for ($i = 0; $i < 30; $i++) {
        $r = random_int(40, 200);
        $g = random_int(40, 200);
        $b = random_int(40, 200);
        $hex = sprintf("#%02X%02X%02X", $r, $g, $b);
        if (!in_array($hex, $used, true)) return $hex;
    }
    return "#6c757d";
}

function is_yes_label($label) { return mb_strtolower(trim((string)$label)) === 'да'; }
function is_no_label($label)  { return mb_strtolower(trim((string)$label)) === 'не'; }
function answerColorForLabel(string $label, array $usedColors = []): string {
    if (is_yes_label($label)) return "#28a745";
    if (is_no_label($label)) return "#dc3545";
    return pickRandomColorHex($usedColors);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    poll_json_out(['success' => false, 'message' => 'Невалидна заявка.'], 405);
}

if (!izb_is_admin()) {
    poll_json_out(['success' => false, 'message' => 'Нямате права.'], 403);
}

izb_require_csrf_json($_POST['csrf_token'] ?? null);

$question = trim((string)($_POST['question'] ?? ''));
$description = trim((string)($_POST['description'] ?? ''));

if ($question === '') {
    poll_json_out(['success' => false, 'message' => 'Въпросът е задължителен.'], 400);
}

$question = mb_substr($question, 0, 255);
$description = mb_substr($description, 0, 5000);

$answers = $_POST['answers'] ?? [];
if (!is_array($answers)) $answers = [];

$cleanAnswers = [];
foreach ($answers as $a) {
    $t = trim((string)$a);
    if ($t !== '') $cleanAnswers[] = mb_substr($t, 0, 255);
}

if (count($cleanAnswers) < 1) {
    poll_json_out(['success' => false, 'message' => 'Добавете поне един отговор.'], 400);
}

if (count($cleanAnswers) > 30) {
    poll_json_out(['success' => false, 'message' => 'Твърде много отговори (макс. 30).'], 400);
}

$createdFolder = null;

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("INSERT INTO polls (question, description, total_votes) VALUES (?, ?, 0)");
    $stmt->execute([$question, $description]);
    $poll_id = (int)$pdo->lastInsertId();

    $createdFolder = izb_ensure_poll_upload_dir($poll_id);

    $image_url = null;

    if (isset($_FILES['image']) && ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $image_url = izb_store_uploaded_poll_image($_FILES['image'], $poll_id, 'main');
    }

    if (isset($_FILES['additional_images']) && is_array($_FILES['additional_images']['name'] ?? null)) {
        $count = count($_FILES['additional_images']['name']);
        if ($count > 10) {
            throw new RuntimeException('Можете да качите максимум 10 допълнителни изображения.');
        }

        for ($i = 0; $i < $count; $i++) {
            $err = $_FILES['additional_images']['error'][$i] ?? UPLOAD_ERR_NO_FILE;
            if ($err === UPLOAD_ERR_NO_FILE) continue;

            $file = [
                'name' => $_FILES['additional_images']['name'][$i] ?? '',
                'type' => $_FILES['additional_images']['type'][$i] ?? '',
                'tmp_name' => $_FILES['additional_images']['tmp_name'][$i] ?? '',
                'error' => $err,
                'size' => $_FILES['additional_images']['size'][$i] ?? 0,
            ];
            izb_store_uploaded_poll_image($file, $poll_id, 'extra');
        }
    }

    if ($image_url) {
        $stmt = $pdo->prepare("UPDATE polls SET image_url = ? WHERE id = ?");
        $stmt->execute([$image_url, $poll_id]);
    }

    $ins = $pdo->prepare("INSERT INTO poll_answers (poll_id, label, color_hex, votes, sort_order) VALUES (?, ?, ?, 0, ?)");

    $usedColors = [];
    $order = 1;
    foreach ($cleanAnswers as $label) {
        $color = answerColorForLabel($label, $usedColors);
        $usedColors[] = strtoupper($color);
        $ins->execute([$poll_id, $label, $color, $order]);
        $order++;
    }

    $pdo->commit();

    poll_json_out(['success' => true, 'message' => 'Въпросът беше качен успешно.']);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if ($createdFolder && is_dir($createdFolder)) {
        foreach (glob($createdFolder . '/*') ?: [] as $f) {
            if (is_file($f)) @unlink($f);
        }
        @rmdir($createdFolder);
    }
    poll_json_out(['success' => false, 'message' => $e->getMessage()], 500);
}
