<?php
/**
 * Poll-results email builder, queue and sender.
 *
 * Weekly results include only archived polls whose voting window closed in the
 * past 7 days. Upcoming/current polls are intentionally excluded.
 */

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/mail.php';
require_once __DIR__ . '/analysis_helpers.php';

date_default_timezone_set('Europe/Sofia');

if (!function_exists('izb_poll_results_h')) {
function izb_poll_results_h($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
}
}

if (!function_exists('izb_poll_results_column_exists')) {
function izb_poll_results_column_exists(PDO $pdo, string $table, string $column): bool {
    if (!preg_match('/^[A-Za-z0-9_]+$/', $table) || !preg_match('/^[A-Za-z0-9_]+$/', $column)) return false;
    try {
        $dbName = (string)$pdo->query('SELECT DATABASE()')->fetchColumn();
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?');
        $stmt->execute([$dbName, $table, $column]);
        return (int)$stmt->fetchColumn() > 0;
    } catch (Throwable $e) {
        return false;
    }
}
}

if (!function_exists('izb_poll_results_add_column_if_missing')) {
function izb_poll_results_add_column_if_missing(PDO $pdo, string $table, string $column, string $definition): void {
    if (izb_poll_results_column_exists($pdo, $table, $column)) return;
    if (!preg_match('/^[A-Za-z0-9_]+$/', $table) || !preg_match('/^[A-Za-z0-9_]+$/', $column)) return;
    try { $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition"); } catch (Throwable $e) { /* best effort */ }
}
}

if (!function_exists('izb_poll_results_close_expr')) {
function izb_poll_results_close_expr(int $days = 7): string {
    $days = max(1, min(90, $days));
    return 'DATE_ADD(DATE_ADD(DATE(created_at), INTERVAL ' . $days . ' DAY), INTERVAL 20 HOUR)';
}
}

if (!function_exists('izb_fetch_latest_published_analysis_url')) {
function izb_fetch_latest_published_analysis_url(PDO $pdo): string {
    try {
        izb_ensure_analyses_schema($pdo);
        $stmt = $pdo->query("SELECT id FROM analyses WHERE is_published = 1 ORDER BY created_at DESC, id DESC LIMIT 1");
        $analysisId = (int)($stmt->fetchColumn() ?: 0);
        if ($analysisId > 0) {
            return izb_url('/analysis?id=' . $analysisId);
        }
    } catch (Throwable $e) {
        error_log('[IZB_POLL_RESULTS_ANALYSIS_URL] ' . $e->getMessage());
    }
    return izb_url('/analyses');
}
}

if (!function_exists('izb_archive_due_polls_for_results')) {
function izb_archive_due_polls_for_results(PDO $pdo, int $days = 7): int {
    if (!izb_poll_results_column_exists($pdo, 'polls', 'archived')) return 0;
    $nowSofia = (new DateTimeImmutable('now', new DateTimeZone('Europe/Sofia')))->format('Y-m-d H:i:s');
    $closeExpr = izb_poll_results_close_expr($days);
    $stmt = $pdo->prepare("\n        UPDATE polls\n        SET archived = 'yes'\n        WHERE archived = 'no'\n          AND ? >= $closeExpr\n    ");
    $stmt->execute([$nowSofia]);
    return (int)$stmt->rowCount();
}
}

if (!function_exists('izb_fetch_poll_results_for_email')) {
function izb_fetch_poll_results_for_email(PDO $pdo, int $days = 7, int $limit = 50, ?DateTimeInterface $periodEnd = null): array {
    $days = max(1, min(90, $days));
    $limit = max(1, min(100, $limit));

    $tz = new DateTimeZone('Europe/Sofia');
    $end = $periodEnd ? DateTimeImmutable::createFromInterface($periodEnd)->setTimezone($tz) : new DateTimeImmutable('now', $tz);
    $start = $end->sub(new DateInterval('P7D'));
    $periodStart = $start->format('Y-m-d H:i:s');
    $periodEndSql = $end->format('Y-m-d H:i:s');

    $hasArchived = izb_poll_results_column_exists($pdo, 'polls', 'archived');
    $archivedSelect = $hasArchived ? 'archived' : "'yes' AS archived";
    $archiveWhere = $hasArchived ? "AND archived = 'yes'" : '';
    $closeExpr = izb_poll_results_close_expr($days);

    $stmt = $pdo->prepare("\n        SELECT id, question, description, total_votes, image_url, created_at, $archivedSelect, $closeExpr AS closed_at\n        FROM polls\n        WHERE $closeExpr > ?\n          AND $closeExpr <= ?\n          $archiveWhere\n        ORDER BY $closeExpr DESC, created_at DESC\n        LIMIT $limit\n    ");
    $stmt->execute([$periodStart, $periodEndSql]);
    $polls = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    foreach ($polls as &$poll) {
        $pollId = (int)($poll['id'] ?? 0);
        $answers = [];
        if ($pollId > 0) {
            try {
                $answerStmt = $pdo->prepare("\n                    SELECT\n                        pa.id, pa.label, pa.color_hex, pa.sort_order,\n                        CASE\n                            WHEN COALESCE(pvt.total_votes, 0) > 0 THEN COALESCE(COUNT(pv.id), 0)\n                            ELSE COALESCE(pa.votes, 0)\n                        END AS votes\n                    FROM poll_answers pa\n                    LEFT JOIN poll_votes pv\n                        ON pv.answer_id = pa.id\n                       AND pv.poll_id = pa.poll_id\n                    LEFT JOIN (\n                        SELECT poll_id, COUNT(*) AS total_votes\n                        FROM poll_votes\n                        WHERE poll_id = ?\n                        GROUP BY poll_id\n                    ) pvt ON pvt.poll_id = pa.poll_id\n                    WHERE pa.poll_id = ?\n                    GROUP BY pa.id, pa.label, pa.color_hex, pa.votes, pa.sort_order, pvt.total_votes\n                    ORDER BY votes DESC, pa.sort_order ASC, pa.id ASC\n                ");
                $answerStmt->execute([$pollId, $pollId]);
                $answers = $answerStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            } catch (Throwable $e) {
                $answerStmt = $pdo->prepare('SELECT id, label, color_hex, votes, sort_order FROM poll_answers WHERE poll_id = ? ORDER BY votes DESC, sort_order ASC, id ASC');
                $answerStmt->execute([$pollId]);
                $answers = $answerStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            }
        }

        $totalVotes = 0;
        foreach ($answers as $answer) $totalVotes += (int)($answer['votes'] ?? 0);
        if ($totalVotes <= 0) $totalVotes = (int)($poll['total_votes'] ?? 0);
        $poll['computed_total_votes'] = $totalVotes;
        $poll['answers'] = $answers;
    }
    unset($poll);

    return $polls;
}
}

if (!function_exists('izb_build_poll_results_email_html')) {
function izb_build_poll_results_email_html(array $polls, array $options = []): string {
    $subject = (string)($options['subject'] ?? 'Седмични резултати от анкетите в Избирател БГ');
    $appUrl = rtrim(izb_base_url(), '/');
    $pollsUrl = izb_url('/archive');
    $analysisUrl = (string)($options['analysis_url'] ?? izb_url('/analyses'));

    $cards = '';
    foreach ($polls as $poll) {
        $pollId = (int)($poll['id'] ?? 0);
        $question = izb_poll_results_h($poll['question'] ?? '');
        $description = trim((string)($poll['description'] ?? ''));
        $totalVotes = max(0, (int)($poll['computed_total_votes'] ?? $poll['total_votes'] ?? 0));
        $pollUrl = izb_url('/poll?id=' . $pollId);
        $closed = trim((string)($poll['closed_at'] ?? $poll['created_at'] ?? ''));
        $closedLabel = $closed !== '' ? date('d.m.Y', strtotime($closed) ?: time()) : '';

        $answerRows = '';
        foreach (($poll['answers'] ?? []) as $answer) {
            $votes = (int)($answer['votes'] ?? 0);
            $percent = $totalVotes > 0 ? (int)round(($votes / $totalVotes) * 100) : 0;
            $color = trim((string)($answer['color_hex'] ?? '#0d6efd'));
            if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) $color = '#0d6efd';
            $label = izb_poll_results_h($answer['label'] ?? '');
            $filledWidth = max(0, min(100, $percent));
            $emptyWidth = 100 - $filledWidth;
            $answerRows .= '<tr>'
                . '<td colspan="2" style="padding:12px 0;border-bottom:1px solid #eef2f7;">'
                . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border-collapse:collapse;table-layout:fixed;">'
                . '<tr>'
                . '<td style="font-size:15px;font-weight:800;color:#111827;line-height:1.35;padding:0 10px 8px 0;">' . $label . '</td>'
                . '<td width="118" style="font-size:14px;color:#475467;font-weight:800;text-align:right;white-space:nowrap;padding:0 0 8px 8px;">' . $votes . ' гласа · ' . $percent . '%</td>'
                . '</tr><tr><td colspan="2" style="padding:0;">'
                . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border-collapse:collapse;table-layout:fixed;background:#eef2f7;border-radius:10px;"><tr>'
                . ($filledWidth > 0 ? '<td width="' . $filledWidth . '%" style="height:18px;line-height:18px;font-size:1px;background:' . $color . ';border-radius:10px;">&nbsp;</td>' : '')
                . ($emptyWidth > 0 ? '<td width="' . $emptyWidth . '%" style="height:18px;line-height:18px;font-size:1px;background:#eef2f7;">&nbsp;</td>' : '')
                . '</tr></table></td></tr></table></td></tr>';
        }
        if ($answerRows === '') {
            $answerRows = '<tr><td style="padding:12px 0;color:#667085;">Няма публикувани отговори за тази анкета.</td></tr>';
        }

        $descHtml = $description !== ''
            ? '<p style="font-size:14px;line-height:1.55;color:#475467;margin:8px 0 0;">' . nl2br(izb_poll_results_h(mb_substr($description, 0, 260))) . (mb_strlen($description) > 260 ? '…' : '') . '</p>'
            : '';

        $totalVotesBadge = '<table role="presentation" cellspacing="0" cellpadding="0" align="right" style="border-collapse:separate;"><tr><td style="background:#f3f7ff;border:1px solid #cfe0ff;border-radius:999px;padding:9px 14px;white-space:nowrap;"><span style="display:inline-block;vertical-align:middle;font-size:18px;line-height:1;margin-right:8px;">&#128101;</span><span style="display:inline-block;vertical-align:middle;font-size:16px;line-height:1;color:#101828;font-weight:800;">' . $totalVotes . '</span><span style="display:inline-block;vertical-align:middle;font-size:14px;line-height:1;color:#475467;font-weight:700;margin-left:6px;">гласа</span></td></tr></table>';

        $cards .= '<div style="background:#ffffff;border:1px solid #e5e7eb;border-radius:18px;padding:22px;margin:0 0 18px;box-shadow:0 8px 24px rgba(16,24,40,.06);">'
            . '<div style="font-size:12px;letter-spacing:.05em;text-transform:uppercase;color:#667085;font-weight:800;margin-bottom:8px;">Приключила на ' . izb_poll_results_h($closedLabel) . ' · ' . $totalVotes . ' гласа</div>'
            . '<h2 style="font-size:20px;line-height:1.3;color:#101828;margin:0;"><a href="' . izb_poll_results_h($pollUrl) . '" style="color:#101828;text-decoration:none;">' . $question . '</a></h2>'
            . $descHtml
            . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin-top:14px;border-collapse:collapse;">' . $answerRows . '</table>'
            . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin-top:18px;border-collapse:collapse;"><tr><td style="vertical-align:middle;padding-right:12px;"><a href="' . izb_poll_results_h($pollUrl) . '" style="display:inline-block;background:#0d6efd;color:#ffffff;text-decoration:none;font-weight:800;border-radius:12px;padding:11px 16px;margin:0 8px 8px 0;">Виж резултатите</a></td><td style="vertical-align:middle;text-align:right;">' . $totalVotesBadge . '</td></tr></table>'
            . '</div>';
    }

    if ($cards === '') {
        $cards = '<div style="background:#ffffff;border:1px solid #e5e7eb;border-radius:18px;padding:24px;margin:0 0 18px;"><p style="font-size:16px;line-height:1.6;color:#475467;margin:0;">Няма архивирани анкети с приключило гласуване за изминалата седмица.</p></div>';
    }

    return '<!doctype html><html lang="bg"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>' . izb_poll_results_h($subject) . '</title></head>'
        . '<body style="margin:0;padding:0;background:#f4f7fb;font-family:Arial,Helvetica,sans-serif;color:#101828;">'
        . '<div style="max-width:760px;margin:0 auto;padding:28px 16px;">'
        . '<div style="background:linear-gradient(135deg,#0d6efd,#6610f2);border-radius:22px;padding:30px 24px;margin-bottom:18px;color:#ffffff;">'
        . '<div style="font-size:13px;font-weight:800;letter-spacing:.08em;text-transform:uppercase;opacity:.86;">Избирател БГ</div>'
        . '<h1 style="font-size:28px;line-height:1.2;margin:10px 0 8px;">Седмични резултати от анкетите</h1>'
        . '<p style="font-size:16px;line-height:1.6;margin:0;opacity:.94;">Ето обобщение на обществените нагласи от приключилите анкети през изминалата седмица.</p>'
        . '</div>'
        . '<div style="background:#ffffff;border:1px solid #e5e7eb;border-radius:18px;padding:22px;margin:0 0 18px;box-shadow:0 8px 24px rgba(16,24,40,.06);">'
        . '<p style="font-size:17px;line-height:1.6;color:#101828;margin:0 0 14px;font-weight:800;">&#128075;Привет приятелю,</p>'
        . '<p style="font-size:16px;line-height:1.65;color:#475467;margin:0 0 12px;">&#128202;Това са седмичните резултати от анкетите, в които гласува ти и всички наши съмишленици.</p>'
        . '<p style="font-size:16px;line-height:1.65;color:#475467;margin:0 0 12px;">&#128204;Изпращаме ти тези резултати, за да може да се ориентираш, какво е общественото мнение по ключови въпроси. Надяваме се, да са ти полезни.</p>'
        . '<p style="font-size:16px;line-height:1.65;color:#475467;margin:0 0 18px;">&#128591;Благодаря ти, че ни подкрепяш и си част от семейството на Избирател.</p>'
        . '<div style="text-align:left;margin:0;"><a href="' . izb_poll_results_h($analysisUrl) . '" style="display:inline-block;background:#111827;color:#ffffff;text-decoration:none;font-weight:800;border-radius:14px;padding:13px 18px;">Виж анализа към приключилите анкети</a></div>'
        . '</div>'
        . $cards
        . '<div style="text-align:center;margin:24px 0 8px;"><a href="' . izb_poll_results_h($analysisUrl) . '" style="display:inline-block;background:#0d6efd;color:#ffffff;text-decoration:none;font-weight:800;border-radius:14px;padding:13px 20px;margin:0 6px 10px;">Виж анализа</a></div>'
        . '<p style="font-size:12px;line-height:1.5;color:#667085;text-align:center;margin:20px 0 0;">Получавате този имейл като активен абонат или администратор на Избирател БГ. Основен сайт: <a href="' . izb_poll_results_h($appUrl) . '" style="color:#0d6efd;">' . izb_poll_results_h($appUrl) . '</a></p>'
        . '</div></body></html>';
}
}

if (!function_exists('izb_ensure_poll_results_email_log_schema')) {
function izb_ensure_poll_results_email_log_schema(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS poll_results_email_batches (
        period_key VARCHAR(64) NOT NULL PRIMARY KEY,
        subject VARCHAR(255) NOT NULL,
        body_html MEDIUMTEXT NOT NULL,
        poll_count INT NOT NULL DEFAULT 0,
        period_start_at DATETIME NULL,
        period_end_at DATETIME NULL,
        status VARCHAR(32) NOT NULL DEFAULT 'queued',
        total_recipients INT NOT NULL DEFAULT 0,
        sent_count INT NOT NULL DEFAULT 0,
        failed_count INT NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        KEY idx_poll_results_batches_status (status),
        KEY idx_poll_results_batches_period_end (period_end_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS poll_results_email_sends (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        period_key VARCHAR(64) NOT NULL,
        user_id INT NULL,
        email VARCHAR(255) NOT NULL,
        recipient_type VARCHAR(32) NOT NULL DEFAULT 'subscriber',
        status VARCHAR(32) NOT NULL DEFAULT 'pending',
        attempts INT NOT NULL DEFAULT 0,
        locked_at DATETIME NULL,
        error TEXT NULL,
        poll_count INT NOT NULL DEFAULT 0,
        sent_at DATETIME NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_poll_results_period_email (period_key, email),
        KEY idx_poll_results_period_status (period_key, status),
        KEY idx_poll_results_user (user_id),
        KEY idx_poll_results_queue (status, attempts, locked_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    izb_poll_results_add_column_if_missing($pdo, 'poll_results_email_sends', 'recipient_type', "VARCHAR(32) NOT NULL DEFAULT 'subscriber' AFTER email");
    izb_poll_results_add_column_if_missing($pdo, 'poll_results_email_sends', 'attempts', "INT NOT NULL DEFAULT 0 AFTER status");
    izb_poll_results_add_column_if_missing($pdo, 'poll_results_email_sends', 'locked_at', "DATETIME NULL AFTER attempts");
}
}

if (!function_exists('izb_fetch_active_poll_result_subscribers')) {
function izb_fetch_active_poll_result_subscribers(PDO $pdo, int $batchSize = 500, int $afterUserId = 0): array {
    $batchSize = max(1, min(1000, $batchSize));
    $afterUserId = max(0, $afterUserId);
    $stmt = $pdo->prepare("\n        SELECT u.id, u.email, u.username\n        FROM users u\n        INNER JOIN user_subscriptions s ON s.user_id = u.id\n        WHERE u.id > ?\n          AND u.email IS NOT NULL\n          AND u.email <> ''\n          AND s.status IN ('active', 'trialing')\n          AND (s.access_revoked_reason IS NULL OR s.access_revoked_reason = '')\n        ORDER BY u.id ASC\n        LIMIT $batchSize\n    ");
    $stmt->execute([$afterUserId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    foreach ($rows as &$row) $row['email'] = strtolower(trim((string)($row['email'] ?? '')));
    unset($row);
    return $rows;
}
}

if (!function_exists('izb_fetch_poll_result_admins')) {
function izb_fetch_poll_result_admins(PDO $pdo): array {
    $stmt = $pdo->query("\n        SELECT id, email, username\n        FROM users\n        WHERE user_type = 'admin'\n          AND email IS NOT NULL\n          AND email <> ''\n        ORDER BY id ASC\n    ");
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    foreach ($rows as &$row) $row['email'] = strtolower(trim((string)($row['email'] ?? '')));
    unset($row);
    return $rows;
}
}

if (!function_exists('izb_poll_results_period_key')) {
function izb_poll_results_period_key(?DateTimeInterface $periodEnd = null): string {
    $tz = new DateTimeZone('Europe/Sofia');
    $end = $periodEnd ? DateTimeImmutable::createFromInterface($periodEnd)->setTimezone($tz) : new DateTimeImmutable('now', $tz);
    return 'weekly-' . $end->format('o-\WW');
}
}

if (!function_exists('izb_enqueue_weekly_poll_results')) {
function izb_enqueue_weekly_poll_results(PDO $pdo, array $options = []): array {
    $days = max(1, min(90, (int)($options['days'] ?? 7)));
    $pollLimit = max(1, min(100, (int)($options['poll_limit'] ?? 50)));
    $recipientBatchSize = max(1, min(1000, (int)($options['recipient_batch_size'] ?? 500)));
    $tz = new DateTimeZone('Europe/Sofia');
    $end = !empty($options['period_end']) && $options['period_end'] instanceof DateTimeInterface ? DateTimeImmutable::createFromInterface($options['period_end'])->setTimezone($tz) : new DateTimeImmutable('now', $tz);
    $start = $end->sub(new DateInterval('P7D'));
    $periodKey = (string)($options['period_key'] ?? izb_poll_results_period_key($end));

    izb_ensure_poll_results_email_log_schema($pdo);
    $archivedNow = izb_archive_due_polls_for_results($pdo, $days);
    $polls = izb_fetch_poll_results_for_email($pdo, $days, $pollLimit, $end);

    if (!$polls) {
        return ['ok' => true, 'message' => 'No archived polls ended in the past week; no queue was created.', 'period_key' => $periodKey, 'poll_count' => 0, 'archived_now' => $archivedNow, 'queued' => 0];
    }

    $subject = 'Седмични резултати от анкетите — ' . $end->format('d.m.Y');
    $analysisUrl = izb_fetch_latest_published_analysis_url($pdo);
    $body = izb_build_poll_results_email_html($polls, ['subject' => $subject, 'analysis_url' => $analysisUrl]);

    $batchStmt = $pdo->prepare("\n        INSERT INTO poll_results_email_batches (period_key, subject, body_html, poll_count, period_start_at, period_end_at, status)\n        VALUES (?, ?, ?, ?, ?, ?, 'queued')\n        ON DUPLICATE KEY UPDATE\n            subject = VALUES(subject),\n            body_html = VALUES(body_html),\n            poll_count = VALUES(poll_count),\n            period_start_at = VALUES(period_start_at),\n            period_end_at = VALUES(period_end_at),\n            status = IF(status = 'done', status, 'queued')\n    ");
    $batchStmt->execute([$periodKey, $subject, $body, count($polls), $start->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s')]);

    $insert = $pdo->prepare("\n        INSERT INTO poll_results_email_sends (period_key, user_id, email, recipient_type, status, poll_count)\n        VALUES (?, ?, ?, ?, 'pending', ?)\n        ON DUPLICATE KEY UPDATE\n            user_id = IF(user_id IS NULL OR user_id = 0, VALUES(user_id), user_id),\n            recipient_type = IF(recipient_type = 'admin' OR VALUES(recipient_type) = 'admin', 'admin', recipient_type),\n            poll_count = VALUES(poll_count)\n    ");

    $queued = 0;
    $skippedInvalid = 0;
    $afterUserId = 0;
    while (true) {
        $subscribers = izb_fetch_active_poll_result_subscribers($pdo, $recipientBatchSize, $afterUserId);
        if (!$subscribers) break;
        foreach ($subscribers as $subscriber) {
            $afterUserId = max($afterUserId, (int)($subscriber['id'] ?? 0));
            $email = strtolower(trim((string)($subscriber['email'] ?? '')));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { $skippedInvalid++; continue; }
            $insert->execute([$periodKey, (int)$subscriber['id'], $email, 'subscriber', count($polls)]);
            $queued++;
        }
    }

    foreach (izb_fetch_poll_result_admins($pdo) as $admin) {
        $email = strtolower(trim((string)($admin['email'] ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { $skippedInvalid++; continue; }
        $insert->execute([$periodKey, (int)$admin['id'], $email, 'admin', count($polls)]);
        $queued++;
    }

    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM poll_results_email_sends WHERE period_key = ?');
    $countStmt->execute([$periodKey]);
    $totalRecipients = (int)$countStmt->fetchColumn();
    $updateBatch = $pdo->prepare('UPDATE poll_results_email_batches SET total_recipients = ?, status = ? WHERE period_key = ?');
    $updateBatch->execute([$totalRecipients, $totalRecipients > 0 ? 'queued' : 'empty', $periodKey]);

    return ['ok' => true, 'message' => 'Weekly poll-results queue created/updated.', 'period_key' => $periodKey, 'poll_count' => count($polls), 'archived_now' => $archivedNow, 'queued' => $queued, 'total_recipients' => $totalRecipients, 'skipped_invalid' => $skippedInvalid];
}
}

if (!function_exists('izb_process_poll_results_email_queue')) {
function izb_process_poll_results_email_queue(PDO $pdo, array $options = []): array {
    $batchSize = max(1, min(1000, (int)($options['batch_size'] ?? (int)izb_env('POLL_RESULTS_QUEUE_BATCH_SIZE', '200'))));
    $maxAttempts = max(1, min(10, (int)($options['max_attempts'] ?? (int)izb_env('POLL_RESULTS_MAX_ATTEMPTS', '3'))));
    $sleepSeconds = max(0, min(10, (int)($options['sleep_seconds'] ?? (int)izb_env('POLL_RESULTS_BATCH_SLEEP', '0'))));

    izb_ensure_poll_results_email_log_schema($pdo);

    $pdo->exec("UPDATE poll_results_email_sends SET status = 'pending', locked_at = NULL WHERE status = 'sending' AND locked_at < DATE_SUB(NOW(), INTERVAL 30 MINUTE)");

    $batchFind = $pdo->prepare("\n        SELECT b.*\n        FROM poll_results_email_batches b\n        INNER JOIN poll_results_email_sends s ON s.period_key = b.period_key\n        WHERE s.status = 'pending' OR (s.status = 'failed' AND s.attempts < ?)\n        GROUP BY b.period_key\n        ORDER BY b.period_end_at DESC, b.created_at DESC\n        LIMIT 1\n    ");
    $batchFind->execute([$maxAttempts]);
    $batch = $batchFind->fetch(PDO::FETCH_ASSOC);
    if (!$batch) {
        return ['ok' => true, 'message' => 'No pending poll-results emails in the queue.', 'processed' => 0, 'sent' => 0, 'failed' => 0, 'remaining' => 0];
    }

    $periodKey = (string)$batch['period_key'];
    $subject = (string)$batch['subject'];
    $body = (string)$batch['body_html'];
    $pollCount = (int)$batch['poll_count'];
    $fromEmail = trim((string)izb_env('MAIL_FROM', 'no-reply@example.com'));
    $fromName = trim((string)izb_env('MAIL_FROM_NAME', 'Избирател БГ'));

    $select = $pdo->prepare("\n        SELECT id, email\n        FROM poll_results_email_sends\n        WHERE period_key = ?\n          AND (status = 'pending' OR (status = 'failed' AND attempts < ?))\n        ORDER BY id ASC\n        LIMIT $batchSize\n    ");
    $select->execute([$periodKey, $maxAttempts]);
    $rows = $select->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $sent = 0; $failed = 0; $processed = 0;
    $markSending = $pdo->prepare("UPDATE poll_results_email_sends SET status = 'sending', attempts = attempts + 1, locked_at = NOW(), error = NULL WHERE id = ?");
    $markSent = $pdo->prepare("UPDATE poll_results_email_sends SET status = 'sent', error = NULL, sent_at = NOW(), locked_at = NULL, poll_count = ? WHERE id = ?");
    $markFailed = $pdo->prepare("UPDATE poll_results_email_sends SET status = 'failed', error = ?, locked_at = NULL, poll_count = ? WHERE id = ?");

    foreach ($rows as $row) {
        $id = (int)$row['id'];
        $email = strtolower(trim((string)$row['email']));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $processed++; $failed++;
            $markFailed->execute(['Invalid email address.', $pollCount, $id]);
            continue;
        }
        $markSending->execute([$id]);
        $processed++;
        $ok = izb_send_mail($email, $subject, $body, [
            'from_email' => $fromEmail,
            'from_name' => $fromName,
            'reply_to' => $fromEmail,
            'content_type' => 'text/html',
        ]);
        if ($ok) { $sent++; $markSent->execute([$pollCount, $id]); }
        else { $failed++; $markFailed->execute(['Mail helper returned false; check PHP error_log for [IZB_MAIL] details.', $pollCount, $id]); }
        if ($sleepSeconds > 0) sleep($sleepSeconds);
    }

    $remainingStmt = $pdo->prepare("SELECT COUNT(*) FROM poll_results_email_sends WHERE period_key = ? AND (status = 'pending' OR status = 'sending' OR (status = 'failed' AND attempts < ?))");
    $remainingStmt->execute([$periodKey, $maxAttempts]);
    $remaining = (int)$remainingStmt->fetchColumn();
    $sentStmt = $pdo->prepare("SELECT COUNT(*) FROM poll_results_email_sends WHERE period_key = ? AND status = 'sent'");
    $sentStmt->execute([$periodKey]);
    $totalSent = (int)$sentStmt->fetchColumn();
    $hardFailedStmt = $pdo->prepare("SELECT COUNT(*) FROM poll_results_email_sends WHERE period_key = ? AND status = 'failed' AND attempts >= ?");
    $hardFailedStmt->execute([$periodKey, $maxAttempts]);
    $hardFailed = (int)$hardFailedStmt->fetchColumn();

    $newStatus = $remaining > 0 ? 'sending' : ($hardFailed > 0 ? 'done_with_failures' : 'done');
    $updateBatch = $pdo->prepare('UPDATE poll_results_email_batches SET status = ?, sent_count = ?, failed_count = ? WHERE period_key = ?');
    $updateBatch->execute([$newStatus, $totalSent, $hardFailed, $periodKey]);

    return ['ok' => $failed === 0, 'message' => 'Poll-results queue batch processed.', 'period_key' => $periodKey, 'processed' => $processed, 'sent' => $sent, 'failed' => $failed, 'remaining' => $remaining, 'total_sent' => $totalSent, 'hard_failed' => $hardFailed, 'batch_status' => $newStatus];
}
}

if (!function_exists('izb_send_weekly_poll_results_to_active_subscribers')) {
function izb_send_weekly_poll_results_to_active_subscribers(PDO $pdo, array $options = []): array {
    $enqueue = izb_enqueue_weekly_poll_results($pdo, $options);
    if (empty($enqueue['ok']) || empty($enqueue['poll_count'])) return $enqueue;
    $process = izb_process_poll_results_email_queue($pdo, $options);
    return array_merge($enqueue, [
        'message' => 'Weekly poll-results queued and first queue batch processed.',
        'processed' => $process['processed'] ?? 0,
        'sent' => $process['sent'] ?? 0,
        'failed' => $process['failed'] ?? 0,
        'remaining' => $process['remaining'] ?? 0,
    ]);
}
}
