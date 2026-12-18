<?php
require_once 'db_connection.php';
require_once dirname(__DIR__) . '/app/analysis_helpers.php';
require_once dirname(__DIR__) . '/app/premium_access.php';

header('Content-Type: application/json; charset=utf-8');
date_default_timezone_set('Europe/Sofia');
$nowSofia = date('Y-m-d H:i:s');

try {
    izb_ensure_analyses_schema($pdo);
    $sql = "
        SELECT p.*,
               a.id AS analysis_id,
               a.title AS analysis_title,
               a.thumbnail_url AS analysis_thumbnail_url
        FROM polls p
        " . izb_analysis_poll_join_sql('p', 'a') . "
        WHERE p.archived = 'no'
          AND ? < DATE_ADD(DATE_ADD(DATE(p.created_at), INTERVAL 7 DAY), INTERVAL 20 HOUR)
        ORDER BY p.created_at DESC
        LIMIT 7
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$nowSofia]);
    $polls = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $userId = izb_current_user_id();
    $canAccessAnalyses = $userId > 0 && izb_user_has_premium($pdo, $userId);
    if (!$canAccessAnalyses) {
        foreach ($polls as &$poll) {
            $poll['analysis_title'] = null;
            $poll['analysis_thumbnail_url'] = null;
        }
        unset($poll);
    }

    echo json_encode($polls, JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('[IZB_FETCH_POLLS] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Failed to fetch polls.'], JSON_UNESCAPED_UNICODE);
}
