<?php
if (defined('IZBIRAI_ANALYSIS_MAIL_LOADED')) {
    return;
}
define('IZBIRAI_ANALYSIS_MAIL_LOADED', true);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/mail.php';
require_once __DIR__ . '/premium_access.php';
require_once __DIR__ . '/analysis_helpers.php';

function izb_ensure_analysis_email_schema(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS analysis_email_batches (
        analysis_id INT UNSIGNED NOT NULL,
        subject VARCHAR(255) NOT NULL,
        body_html MEDIUMTEXT NOT NULL,
        status VARCHAR(32) NOT NULL DEFAULT 'queued',
        total_recipients INT UNSIGNED NOT NULL DEFAULT 0,
        sent_count INT UNSIGNED NOT NULL DEFAULT 0,
        failed_count INT UNSIGNED NOT NULL DEFAULT 0,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (analysis_id),
        KEY idx_analysis_email_batches_status (status, updated_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS analysis_email_sends (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        analysis_id INT UNSIGNED NOT NULL,
        user_id INT UNSIGNED NULL,
        email VARCHAR(255) NOT NULL,
        status VARCHAR(32) NOT NULL DEFAULT 'pending',
        attempts INT UNSIGNED NOT NULL DEFAULT 0,
        error TEXT NULL,
        locked_at DATETIME NULL,
        sent_at DATETIME NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uniq_analysis_email_recipient (analysis_id, email),
        KEY idx_analysis_email_queue (analysis_id, status, attempts, locked_at),
        KEY idx_analysis_email_user (user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

function izb_analysis_mail_escape($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

function izb_build_analysis_published_email_html(array $analysis): string {
    $title = trim(izb_analysis_normalize_text($analysis['title'] ?? 'Нов анализ'));
    $description = trim(strip_tags(izb_analysis_normalize_text($analysis['description'] ?? '')));
    if (mb_strlen($description) > 360) {
        $description = mb_substr($description, 0, 360) . '…';
    }

    $analysisUrl = izb_url('/analysis?id=' . (int)$analysis['id']);
    $analysesUrl = izb_url('/analyses');
    $thumbnail = trim((string)($analysis['thumbnail_url'] ?? ''));
    $thumbnailUrl = $thumbnail !== '' ? izb_url($thumbnail) : '';
    $date = !empty($analysis['created_at']) ? date('d.m.Y', strtotime((string)$analysis['created_at'])) : date('d.m.Y');

    $image = $thumbnailUrl !== ''
        ? '<img src="' . izb_analysis_mail_escape($thumbnailUrl) . '" alt="" style="display:block;width:100%;max-height:360px;object-fit:cover;border-radius:18px 18px 0 0;">'
        : '';
    $descriptionHtml = $description !== ''
        ? '<p style="margin:0 0 24px;color:#475569;font-size:16px;line-height:1.65;">' . nl2br(izb_analysis_mail_escape($description)) . '</p>'
        : '';

    return '<!doctype html><html lang="bg"><head><meta charset="utf-8"></head>'
        . '<body style="margin:0;padding:0;background:#eef2f7;font-family:Arial,Helvetica,sans-serif;color:#172033;">'
        . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#eef2f7;padding:28px 12px;"><tr><td align="center">'
        . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:660px;background:#ffffff;border-radius:22px;overflow:hidden;box-shadow:0 18px 50px rgba(15,23,42,.10);">'
        . '<tr><td>' . $image . '</td></tr>'
        . '<tr><td style="padding:32px;">'
        . '<div style="display:inline-block;padding:7px 11px;border-radius:999px;background:#e8f1ff;color:#1d4ed8;font-size:12px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;">Нов анализ</div>'
        . '<h1 style="margin:16px 0 10px;font-size:30px;line-height:1.16;color:#172033;">' . izb_analysis_mail_escape($title) . '</h1>'
        . '<p style="margin:0 0 18px;color:#64748b;font-size:14px;">Публикуван на ' . izb_analysis_mail_escape($date) . '</p>'
        . $descriptionHtml
        . '<a href="' . izb_analysis_mail_escape($analysisUrl) . '" style="display:inline-block;background:#2563eb;color:#ffffff;text-decoration:none;font-weight:700;padding:14px 22px;border-radius:12px;">Гледай анализа</a>'
        . '<p style="margin:24px 0 0;color:#94a3b8;font-size:12px;line-height:1.55;">Получавате този имейл, защото имате активен абонамент в ИзбирателБГ. Всички анализи: <a href="' . izb_analysis_mail_escape($analysesUrl) . '" style="color:#2563eb;">' . izb_analysis_mail_escape($analysesUrl) . '</a></p>'
        . '</td></tr></table></td></tr></table></body></html>';
}

function izb_count_active_analysis_subscribers(PDO $pdo): int {
    izb_ensure_subscription_schema($pdo);
    $stmt = $pdo->query("
        SELECT COUNT(DISTINCT LOWER(TRIM(u.email)))
        FROM users u
        INNER JOIN user_subscriptions s ON s.user_id = u.id
        WHERE u.email IS NOT NULL
          AND TRIM(u.email) <> ''
          AND s.status IN ('active', 'trialing')
          AND (s.access_revoked_reason IS NULL OR s.access_revoked_reason = '')
    ");
    return (int)$stmt->fetchColumn();
}

function izb_fetch_active_analysis_subscribers(PDO $pdo, int $batchSize = 500, int $afterUserId = 0): array {
    izb_ensure_subscription_schema($pdo);
    $batchSize = max(1, min(1000, $batchSize));
    $afterUserId = max(0, $afterUserId);
    $stmt = $pdo->prepare("\n        SELECT u.id, u.email, u.username\n        FROM users u\n        INNER JOIN user_subscriptions s ON s.user_id = u.id\n        WHERE u.id > ?\n          AND u.email IS NOT NULL\n          AND u.email <> ''\n          AND s.status IN ('active', 'trialing')\n          AND (s.access_revoked_reason IS NULL OR s.access_revoked_reason = '')\n        ORDER BY u.id ASC\n        LIMIT $batchSize\n    ");
    $stmt->execute([$afterUserId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

function izb_enqueue_analysis_published_email(PDO $pdo, int $analysisId): array {
    izb_ensure_analyses_schema($pdo);
    izb_ensure_analysis_email_schema($pdo);

    $stmt = $pdo->prepare('SELECT id, title, description, thumbnail_url, created_at, is_published FROM analyses WHERE id = ? LIMIT 1');
    $stmt->execute([$analysisId]);
    $analysis = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$analysis || (int)$analysis['is_published'] !== 1) {
        return ['ok' => true, 'queued' => 0, 'total_recipients' => 0, 'remaining' => 0, 'message' => 'Анализът не е публикуван; не са добавени имейли.'];
    }

    $subject = 'Нов анализ в ИзбирателБГ: ' . trim(izb_analysis_normalize_text($analysis['title'] ?? 'Анализ'));
    $body = izb_build_analysis_published_email_html($analysis);

    $batchStmt = $pdo->prepare("\n        INSERT INTO analysis_email_batches (analysis_id, subject, body_html, status)\n        VALUES (?, ?, ?, 'queued')\n        ON DUPLICATE KEY UPDATE\n            subject = IF(status IN ('done','done_with_failures'), subject, VALUES(subject)),\n            body_html = IF(status IN ('done','done_with_failures'), body_html, VALUES(body_html)),\n            status = IF(status IN ('done','done_with_failures'), status, 'queued')\n    ");
    $batchStmt->execute([$analysisId, $subject, $body]);

    $insert = $pdo->prepare("\n        INSERT IGNORE INTO analysis_email_sends (analysis_id, user_id, email, status)\n        VALUES (?, ?, ?, 'pending')\n    ");

    $queued = 0;
    $invalid = 0;
    $afterUserId = 0;
    while (true) {
        $rows = izb_fetch_active_analysis_subscribers($pdo, 500, $afterUserId);
        if (!$rows) break;
        foreach ($rows as $row) {
            $afterUserId = max($afterUserId, (int)($row['id'] ?? 0));
            $email = strtolower(trim((string)($row['email'] ?? '')));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $invalid++;
                continue;
            }
            $insert->execute([$analysisId, (int)$row['id'], $email]);
            if ($insert->rowCount() > 0) $queued++;
        }
    }

    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM analysis_email_sends WHERE analysis_id = ?');
    $countStmt->execute([$analysisId]);
    $total = (int)$countStmt->fetchColumn();
    $status = $total > 0 ? 'queued' : 'empty';
    $pdo->prepare('UPDATE analysis_email_batches SET total_recipients = ?, status = ? WHERE analysis_id = ?')->execute([$total, $status, $analysisId]);

    return [
        'ok' => true,
        'queued' => $queued,
        'total_recipients' => $total,
        'remaining' => $total,
        'skipped_invalid' => $invalid,
        'message' => $total > 0 ? 'Имейлите са добавени в опашката.' : 'Няма активни абонати за уведомяване.',
    ];
}

function izb_process_analysis_email_queue(PDO $pdo, int $analysisId, array $options = []): array {
    izb_ensure_analysis_email_schema($pdo);
    $batchSize = max(1, min(250, (int)($options['batch_size'] ?? (int)izb_env('ANALYSIS_EMAIL_BATCH_SIZE', '25'))));
    $maxAttempts = max(1, min(5, (int)($options['max_attempts'] ?? (int)izb_env('ANALYSIS_EMAIL_MAX_ATTEMPTS', '3'))));

    $pdo->prepare("UPDATE analysis_email_sends SET status = 'pending', locked_at = NULL WHERE analysis_id = ? AND status = 'sending' AND locked_at < DATE_SUB(NOW(), INTERVAL 30 MINUTE)")->execute([$analysisId]);

    $batchStmt = $pdo->prepare('SELECT subject, body_html FROM analysis_email_batches WHERE analysis_id = ? LIMIT 1');
    $batchStmt->execute([$analysisId]);
    $batch = $batchStmt->fetch(PDO::FETCH_ASSOC);
    if (!$batch) {
        return ['ok' => false, 'processed' => 0, 'sent' => 0, 'failed' => 0, 'remaining' => 0, 'message' => 'Няма създадена имейл опашка за този анализ.'];
    }

    $select = $pdo->prepare("\n        SELECT id, email\n        FROM analysis_email_sends\n        WHERE analysis_id = ?\n          AND (status = 'pending' OR (status = 'failed' AND attempts < ?))\n        ORDER BY id ASC\n        LIMIT $batchSize\n    ");
    $select->execute([$analysisId, $maxAttempts]);
    $rows = $select->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $markSending = $pdo->prepare("UPDATE analysis_email_sends SET status = 'sending', attempts = attempts + 1, locked_at = NOW(), error = NULL WHERE id = ?");
    $markSent = $pdo->prepare("UPDATE analysis_email_sends SET status = 'sent', sent_at = NOW(), locked_at = NULL, error = NULL WHERE id = ?");
    $markFailed = $pdo->prepare("UPDATE analysis_email_sends SET status = 'failed', locked_at = NULL, error = ? WHERE id = ?");

    $sent = 0;
    $failed = 0;
    foreach ($rows as $row) {
        $id = (int)$row['id'];
        $email = strtolower(trim((string)$row['email']));
        $markSending->execute([$id]);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $failed++;
            $markFailed->execute(['Невалиден имейл адрес.', $id]);
            continue;
        }
        $ok = izb_send_mail($email, (string)$batch['subject'], (string)$batch['body_html'], [
            'from_email' => trim((string)izb_env('MAIL_FROM', 'no-reply@example.com')),
            'from_name' => trim((string)izb_env('MAIL_FROM_NAME', 'Избирател БГ')),
            'content_type' => 'text/html',
        ]);
        if ($ok) {
            $sent++;
            $markSent->execute([$id]);
        } else {
            $failed++;
            $markFailed->execute(['Изпращането не беше успешно. Проверете PHP error_log за [IZB_MAIL].', $id]);
        }
    }

    $remainingStmt = $pdo->prepare("SELECT COUNT(*) FROM analysis_email_sends WHERE analysis_id = ? AND (status = 'pending' OR status = 'sending' OR (status = 'failed' AND attempts < ?))");
    $remainingStmt->execute([$analysisId, $maxAttempts]);
    $remaining = (int)$remainingStmt->fetchColumn();

    $sentTotalStmt = $pdo->prepare("SELECT COUNT(*) FROM analysis_email_sends WHERE analysis_id = ? AND status = 'sent'");
    $sentTotalStmt->execute([$analysisId]);
    $sentTotal = (int)$sentTotalStmt->fetchColumn();

    $totalRecipientsStmt = $pdo->prepare("SELECT COUNT(*) FROM analysis_email_sends WHERE analysis_id = ?");
    $totalRecipientsStmt->execute([$analysisId]);
    $totalRecipients = (int)$totalRecipientsStmt->fetchColumn();

    $hardFailedStmt = $pdo->prepare("SELECT COUNT(*) FROM analysis_email_sends WHERE analysis_id = ? AND status = 'failed' AND attempts >= ?");
    $hardFailedStmt->execute([$analysisId, $maxAttempts]);
    $hardFailed = (int)$hardFailedStmt->fetchColumn();

    $status = $remaining > 0 ? 'sending' : ($hardFailed > 0 ? 'done_with_failures' : 'done');
    $pdo->prepare('UPDATE analysis_email_batches SET status = ?, sent_count = ?, failed_count = ? WHERE analysis_id = ?')->execute([$status, $sentTotal, $hardFailed, $analysisId]);

    return [
        'ok' => $failed === 0,
        'processed' => count($rows),
        'sent' => $sent,
        'failed' => $failed,
        'total_sent' => $sentTotal,
        'total_recipients' => $totalRecipients,
        'hard_failed' => $hardFailed,
        'remaining' => $remaining,
        'status' => $status,
        'message' => $remaining > 0 ? 'Изпращането продължава.' : 'Изпращането приключи.',
    ];
}

function izb_retry_failed_analysis_emails(PDO $pdo, int $analysisId): int {
    izb_ensure_analysis_email_schema($pdo);
    $stmt = $pdo->prepare("
        UPDATE analysis_email_sends
        SET status = 'pending', attempts = 0, error = NULL, locked_at = NULL
        WHERE analysis_id = ? AND status = 'failed'
    ");
    $stmt->execute([$analysisId]);
    $reset = $stmt->rowCount();
    if ($reset > 0) {
        $pdo->prepare("UPDATE analysis_email_batches SET status = 'queued', failed_count = 0 WHERE analysis_id = ?")->execute([$analysisId]);
    }
    return $reset;
}

function izb_prepare_and_process_analysis_email(PDO $pdo, int $analysisId, array $options = []): array {
    izb_ensure_analysis_email_schema($pdo);

    $batchStmt = $pdo->prepare('SELECT status, total_recipients FROM analysis_email_batches WHERE analysis_id = ? LIMIT 1');
    $batchStmt->execute([$analysisId]);
    $existingBatch = $batchStmt->fetch(PDO::FETCH_ASSOC) ?: null;

    // Build the recipient snapshot once. Repeated AJAX batches only continue the
    // existing queue, so subscribers are not rescanned and already-sent mail is
    // never duplicated. A zero-recipient non-empty batch indicates an interrupted
    // initial build and is safe to rebuild.
    $shouldEnqueue = !$existingBatch
        || (int)($existingBatch['total_recipients'] ?? 0) === 0;

    $enqueue = $shouldEnqueue
        ? izb_enqueue_analysis_published_email($pdo, $analysisId)
        : [
            'ok' => true,
            'queued' => 0,
            'total_recipients' => (int)($existingBatch['total_recipients'] ?? 0),
            'status' => (string)($existingBatch['status'] ?? 'queued'),
        ];

    if (($enqueue['total_recipients'] ?? 0) <= 0) {
        return array_merge([
            'ok' => true,
            'queued' => 0,
            'total_recipients' => 0,
            'remaining' => 0,
            'message' => 'Няма активни абонати за уведомяване.',
        ], $enqueue);
    }

    $process = izb_process_analysis_email_queue($pdo, $analysisId, $options);
    return array_merge($enqueue, $process, [
        'queued' => $enqueue['queued'] ?? 0,
        'total_recipients' => $process['total_recipients'] ?? ($enqueue['total_recipients'] ?? 0),
    ]);
}
