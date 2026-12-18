<?php
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once 'db_connection.php';
header('Content-Type: application/json; charset=utf-8');

// Fetch polls from the past 7 days that are not archived
try {
    $stmt = $pdo->prepare("
        SELECT * FROM polls
        WHERE archived = 'yes'
        ORDER BY created_at DESC
    ");
    $stmt->execute();
    $polls = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode($polls);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Failed to fetch polls.']);
}
?>