<?php
// Database connection
require_once 'db_connection.php';

date_default_timezone_set('Europe/Sofia');
$nowSofia = date('Y-m-d H:i:s');

try {
    // Voting closes at 20:00 Bulgaria time on the poll's 7th calendar day.
    // Run the cron at/after 20:00 Europe/Sofia to move that day's expired polls into the archive.
    $stmt = $pdo->prepare("
        UPDATE polls
        SET archived = 'yes'
        WHERE archived = 'no'
        AND ? >= DATE_ADD(DATE_ADD(DATE(created_at), INTERVAL 7 DAY), INTERVAL 20 HOUR)
    ");

    $stmt->execute([$nowSofia]);

    echo "Polls successfully archived. Rows affected: " . $stmt->rowCount();
} catch (Exception $e) {
    http_response_code(500);
    echo "Error: " . $e->getMessage();
}
?>