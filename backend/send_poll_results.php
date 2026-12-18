<?php
/**
 * Cron entry point for weekly poll-results email queue.
 *
 * Recommended crons:
 *   Enqueue weekly results every Monday at 20:05 Bulgaria time and send first batch:
 *     5 20 * * 1 /usr/local/bin/php /path/to/izbiratel/backend/send_poll_results.php enqueue
 *
 *   Process the queue in small batches every 5 minutes:
 *     Every 5 minutes: /usr/local/bin/php /path/to/izbiratel/backend/send_poll_results.php process
 */

require_once __DIR__ . '/db_connection.php';
require_once dirname(__DIR__) . '/app/poll_results_mail.php';

date_default_timezone_set('Europe/Sofia');

$mode = strtolower(trim((string)($argv[1] ?? 'enqueue')));
if (!in_array($mode, ['enqueue', 'process', 'enqueue-and-process'], true)) {
    $mode = 'enqueue';
}

$lockPath = sys_get_temp_dir() . '/izbiratel_poll_results_email_' . $mode . '.lock';
$lock = @fopen($lockPath, 'c');
if (!$lock) {
    http_response_code(500);
    echo "Could not open lock file.\n";
    exit(1);
}

if (!flock($lock, LOCK_EX | LOCK_NB)) {
    echo "Another poll-results email job is already running for mode: $mode\n";
    exit(0);
}

try {
    $options = [
        'days' => 7,
        'poll_limit' => (int)izb_env('POLL_RESULTS_LIMIT', '50'),
        'recipient_batch_size' => (int)izb_env('POLL_RESULTS_RECIPIENT_BATCH_SIZE', '500'),
        'batch_size' => (int)izb_env('POLL_RESULTS_QUEUE_BATCH_SIZE', '200'),
        'max_attempts' => (int)izb_env('POLL_RESULTS_MAX_ATTEMPTS', '3'),
        'sleep_seconds' => (int)izb_env('POLL_RESULTS_BATCH_SLEEP', '0'),
    ];

    if ($mode === 'process') {
        $result = izb_process_poll_results_email_queue($pdo, $options);
    } elseif ($mode === 'enqueue-and-process') {
        $result = izb_send_weekly_poll_results_to_active_subscribers($pdo, $options);
    } else {
        $enqueue = izb_enqueue_weekly_poll_results($pdo, $options);
        $process = (!empty($enqueue['ok']) && !empty($enqueue['poll_count']))
            ? izb_process_poll_results_email_queue($pdo, $options)
            : ['processed' => 0, 'sent' => 0, 'failed' => 0, 'remaining' => 0];
        $result = array_merge($enqueue, [
            'message' => ($enqueue['message'] ?? 'Queue created.') . ' First queue batch processed.',
            'processed' => $process['processed'] ?? 0,
            'sent' => $process['sent'] ?? 0,
            'failed' => $process['failed'] ?? 0,
            'remaining' => $process['remaining'] ?? 0,
            'batch_status' => $process['batch_status'] ?? null,
        ]);
    }

    echo ($result['message'] ?? 'Done.') . "\n";
    foreach (['period_key', 'poll_count', 'archived_now', 'queued', 'total_recipients', 'processed', 'sent', 'failed', 'remaining', 'total_sent', 'hard_failed', 'batch_status'] as $key) {
        if (array_key_exists($key, $result) && $result[$key] !== null) {
            echo $key . ': ' . $result[$key] . "\n";
        }
    }

    exit(!empty($result['ok']) ? 0 : 1);
} catch (Throwable $e) {
    http_response_code(500);
    error_log('[IZB_POLL_RESULTS_CRON] ' . $e->getMessage());
    echo 'Error: ' . $e->getMessage() . "\n";
    exit(1);
} finally {
    flock($lock, LOCK_UN);
    fclose($lock);
}
