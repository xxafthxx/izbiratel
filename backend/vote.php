<?php
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once 'db_connection.php';
require_once dirname(__DIR__) . '/app/premium_access.php';

date_default_timezone_set('Europe/Sofia');

header('Content-Type: application/json; charset=utf-8');

function vote_json(array $data, int $status = 200): void {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    vote_json(['success' => false, 'message' => 'Невалидна заявка.'], 405);
}

izb_require_csrf($_POST['csrf_token'] ?? null);

$pollId = (int)($_POST['poll_id'] ?? 0);
$answerId = (int)($_POST['answer_id'] ?? 0);
$userId = izb_current_user_id();
$allowsGuestVoting = izb_poll_allows_guest_voting($pollId);
$isPermanentlyPublicPoll = izb_poll_is_permanently_public($pollId);
$guestVoterHash = '';

if ($userId <= 0 && !$allowsGuestVoting) {
    vote_json(['success' => false, 'message' => 'Трябва да влезете в профила си.', 'redirect' => '/login?return_to=' . urlencode('/poll?id=' . $pollId)], 403);
}
if ($pollId <= 0 || $answerId <= 0) {
    vote_json(['success' => false, 'message' => 'Невалиден вот.'], 422);
}

if ($userId <= 0) {
    $guestVoterHash = izb_guest_voter_hash(true);
}

try {
    izb_ensure_subscription_schema($pdo);
    $stmt = $pdo->prepare('SELECT id, created_at FROM polls WHERE id = ? LIMIT 1');
    $stmt->execute([$pollId]);
    $poll = $stmt->fetch();
    if (!$poll) {
        vote_json(['success' => false, 'message' => 'Анкетата не е намерена.'], 404);
    }

    $createdAtRaw = (string)($poll['created_at'] ?? '');
    $createdAt = $createdAtRaw !== ''
        ? new DateTimeImmutable($createdAtRaw, new DateTimeZone('Europe/Sofia'))
        : new DateTimeImmutable('now', new DateTimeZone('Europe/Sofia'));
    $pollEndsAt = $createdAt->setTime(20, 0, 0)->modify('+7 days');
    $isPollActive = $isPermanentlyPublicPoll || ((new DateTimeImmutable('now', new DateTimeZone('Europe/Sofia'))) < $pollEndsAt);
    if (!$isPollActive) {
        vote_json(['success' => false, 'message' => 'Гласуването по тази анкета е приключило.'], 403);
    }

    $stmt = $pdo->prepare('SELECT id FROM poll_answers WHERE id = ? AND poll_id = ? LIMIT 1');
    $stmt->execute([$answerId, $pollId]);
    if (!$stmt->fetch()) {
        vote_json(['success' => false, 'message' => 'Невалиден отговор.'], 422);
    }

    if ($userId > 0) {
        $stmt = $pdo->prepare('SELECT answer_id FROM poll_votes WHERE poll_id = ? AND user_id = ? LIMIT 1');
        $stmt->execute([$pollId, $userId]);
    } else {
        $stmt = $pdo->prepare('SELECT answer_id FROM poll_votes WHERE poll_id = ? AND user_id IS NULL AND voter_token_hash = ? LIMIT 1');
        $stmt->execute([$pollId, $guestVoterHash]);
    }
    $existingAnswerId = (int)($stmt->fetchColumn() ?: 0);
    $doUnvote = ($existingAnswerId > 0 && $existingAnswerId === $answerId);

    $pdo->beginTransaction();
    if ($userId > 0) {
        if ($doUnvote) {
            $stmt = $pdo->prepare('DELETE FROM poll_votes WHERE poll_id = ? AND user_id = ? LIMIT 1');
            $stmt->execute([$pollId, $userId]);
        } elseif ($existingAnswerId > 0) {
            $stmt = $pdo->prepare('UPDATE poll_votes SET answer_id = ?, updated_at = CURRENT_TIMESTAMP WHERE poll_id = ? AND user_id = ?');
            $stmt->execute([$answerId, $pollId, $userId]);
        } else {
            $stmt = $pdo->prepare('INSERT INTO poll_votes (poll_id, user_id, voter_token_hash, answer_id) VALUES (?, ?, NULL, ?)');
            $stmt->execute([$pollId, $userId, $answerId]);
        }
    } else {
        if ($doUnvote) {
            $stmt = $pdo->prepare('DELETE FROM poll_votes WHERE poll_id = ? AND user_id IS NULL AND voter_token_hash = ? LIMIT 1');
            $stmt->execute([$pollId, $guestVoterHash]);
        } elseif ($existingAnswerId > 0) {
            $stmt = $pdo->prepare('UPDATE poll_votes SET answer_id = ?, updated_at = CURRENT_TIMESTAMP WHERE poll_id = ? AND user_id IS NULL AND voter_token_hash = ?');
            $stmt->execute([$answerId, $pollId, $guestVoterHash]);
        } else {
            $stmt = $pdo->prepare('INSERT INTO poll_votes (poll_id, user_id, voter_token_hash, answer_id) VALUES (?, NULL, ?, ?)');
            $stmt->execute([$pollId, $guestVoterHash, $answerId]);
        }
    }

    $stmt = $pdo->prepare('SELECT pa.id, pa.label, pa.color_hex, pa.sort_order, COUNT(pv.id) AS votes
        FROM poll_answers pa
        LEFT JOIN poll_votes pv ON pv.answer_id = pa.id AND pv.poll_id = pa.poll_id
        WHERE pa.poll_id = ?
        GROUP BY pa.id, pa.label, pa.color_hex, pa.sort_order
        ORDER BY votes DESC, pa.sort_order ASC, pa.id ASC');
    $stmt->execute([$pollId]);
    $answers = $stmt->fetchAll();

    $total = 0;
    foreach ($answers as $row) { $total += (int)$row['votes']; }

    foreach ($answers as $row) {
        $u = $pdo->prepare('UPDATE poll_answers SET votes = ? WHERE id = ? AND poll_id = ?');
        $u->execute([(int)$row['votes'], (int)$row['id'], $pollId]);
    }
    $stmt = $pdo->prepare('UPDATE polls SET total_votes = ? WHERE id = ?');
    $stmt->execute([$total, $pollId]);

    $pdo->commit();

    vote_json([
        'success' => true,
        'did_unvote' => $doUnvote,
        'total_votes' => $total,
        'answers' => $answers,
        'current_user_vote_id' => $doUnvote ? 0 : $answerId,
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('Vote error: ' . $e->getMessage());
    vote_json(['success' => false, 'message' => 'Гласът не можа да бъде записан.'], 500);
}
