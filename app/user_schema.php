<?php
require_once __DIR__ . '/mail.php';
/**
 * User table compatibility helpers.
 *
 * Older versions of the project treated `users.username` as unique. For this app it is a display name,
 * so multiple different accounts must be allowed to use the same name. Email remains the unique login identity.
 */

function izb_quote_mysql_identifier(string $identifier): string {
    return '`' . str_replace('`', '``', $identifier) . '`';
}

if (!function_exists('izb_column_exists')) {
function izb_column_exists(PDO $pdo, string $table, string $column): bool {
    $dbName = (string)$pdo->query('SELECT DATABASE()')->fetchColumn();
    if ($dbName === '') return false;
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?');
    $stmt->execute([$dbName, $table, $column]);
    return (int)$stmt->fetchColumn() > 0;
}
}

function izb_drop_unique_username_indexes(PDO $pdo): void {
    static $done = false;
    if ($done) return;
    $done = true;

    try {
        $dbName = (string)$pdo->query('SELECT DATABASE()')->fetchColumn();
        if ($dbName === '') return;

        $stmt = $pdo->prepare("\n            SELECT INDEX_NAME\n            FROM information_schema.STATISTICS\n            WHERE TABLE_SCHEMA = ?\n              AND TABLE_NAME = 'users'\n              AND NON_UNIQUE = 0\n              AND INDEX_NAME <> 'PRIMARY'\n            GROUP BY INDEX_NAME\n            HAVING GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',') = 'username'\n        ");
        $stmt->execute([$dbName]);
        $indexes = $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];

        foreach ($indexes as $indexName) {
            $indexName = (string)$indexName;
            if ($indexName === '') continue;
            $pdo->exec('ALTER TABLE ' . izb_quote_mysql_identifier('users') . ' DROP INDEX ' . izb_quote_mysql_identifier($indexName));
        }
    } catch (Throwable $e) {
        // Some shared hosts restrict ALTER privileges. Registration still checks uniqueness by email only;
        // if the old DB index remains, the insert error is handled by the caller.
    }
}

function izb_ensure_email_verification_columns(PDO $pdo): void {
    static $done = false;
    if ($done) return;
    $done = true;

    $columns = [
        'email_verified_at' => "ALTER TABLE users ADD COLUMN email_verified_at DATETIME NULL DEFAULT NULL",
        'email_verification_token_hash' => "ALTER TABLE users ADD COLUMN email_verification_token_hash CHAR(64) NULL DEFAULT NULL",
        'email_verification_sent_at' => "ALTER TABLE users ADD COLUMN email_verification_sent_at DATETIME NULL DEFAULT NULL",
    ];

    $createdAny = false;
    foreach ($columns as $column => $sql) {
        if (izb_column_exists($pdo, 'users', $column)) continue;
        try {
            $pdo->exec($sql);
            $createdAny = true;
        } catch (Throwable $e) {
            if (stripos($e->getMessage(), 'Duplicate column name') === false) {
                throw $e;
            }
        }
    }

    // Do not lock out users who existed before this verification feature was added.
    if ($createdAny) {
        try {
            $pdo->exec("UPDATE users SET email_verified_at = NOW() WHERE email_verified_at IS NULL AND email_verification_token_hash IS NULL AND email_verification_sent_at IS NULL");
        } catch (Throwable $e) {
            // If a shared host restricts this update, new registrations still receive verification tokens.
        }
    }
}

function izb_ensure_remember_me_columns(PDO $pdo): void {
    static $done = false;
    if ($done) return;
    $done = true;

    $columns = [
        'remember_token_hash' => "ALTER TABLE users ADD COLUMN remember_token_hash CHAR(64) NULL DEFAULT NULL",
        'remember_expires_at' => "ALTER TABLE users ADD COLUMN remember_expires_at DATETIME NULL DEFAULT NULL",
    ];

    foreach ($columns as $column => $sql) {
        if (izb_column_exists($pdo, 'users', $column)) continue;
        try {
            $pdo->exec($sql);
        } catch (Throwable $e) {
            if (stripos($e->getMessage(), 'Duplicate column name') === false) {
                throw $e;
            }
        }
    }
}
function izb_generate_email_verification_token(PDO $pdo, int $userId): string {
    izb_ensure_email_verification_columns($pdo);
    $token = bin2hex(random_bytes(32));
    $hash = hash('sha256', $token);
    $stmt = $pdo->prepare('UPDATE users SET email_verification_token_hash = ?, email_verification_sent_at = NOW() WHERE id = ?');
    $stmt->execute([$hash, $userId]);
    return $token;
}

function izb_send_email_verification(PDO $pdo, int $userId, string $email, string $name, string $returnTo = '/', bool $remember = false): bool {
    $token = izb_generate_email_verification_token($pdo, $userId);
    $returnTo = izb_safe_return_path($returnTo, '/');
    $verifyUrl = izb_url('/verify_email?token=' . urlencode($token) . '&return_to=' . urlencode($returnTo) . ($remember ? '&remember=1' : ''));

    $fromEmail = trim((string)izb_env('MAIL_FROM', 'no-reply@example.com'));
    $fromName = trim((string)izb_env('MAIL_FROM_NAME', 'Избирател'));

    $subject = 'Потвърдете имейла си в Избирател';
    $helloName = trim($name) !== '' ? trim($name) : 'потребител';
    $body = implode("\n", [
        'Здравейте, ' . $helloName . ',',
        '',
        'Моля, потвърдете имейл адреса си, като отворите този линк:',
        $verifyUrl,
        '',
        'След потвърждение ще бъдете прехвърлени обратно към сайта.',
        '',
        'Ако не сте създавали профил в Избирател, можете да игнорирате този имейл.',
    ]);

    return izb_send_mail($email, $subject, $body, [
        'from_email' => $fromEmail,
        'from_name' => $fromName,
        'reply_to' => $fromEmail,
        'content_type' => 'text/plain',
    ]);
}


function izb_send_subscription_confirmation_email(string $email, string $name, string $loginUrl): bool {
    $fromEmail = trim((string)izb_env('MAIL_FROM', 'no-reply@example.com'));
    $fromName = trim((string)izb_env('MAIL_FROM_NAME', 'Избирател БГ'));

    $subject = 'Вашият абонамент в Избирател БГ е активен';
    $safeLoginUrl = htmlspecialchars($loginUrl, ENT_QUOTES, 'UTF-8');

    $body = '<!doctype html><html lang="bg"><head><meta charset="UTF-8"><title>' . htmlspecialchars($subject, ENT_QUOTES, 'UTF-8') . '</title></head>'
        . '<body style="margin:0;padding:0;background:#f4f6f8;font-family:Arial,sans-serif;color:#1b2430;">'
        . '<div style="max-width:680px;margin:0 auto;padding:28px 16px;">'
        . '<div style="background:#ffffff;border-radius:18px;padding:32px;border:1px solid #e2e8f0;">'
        . '<p style="font-size:16px;line-height:1.6;margin:0 0 18px;">Здравейте,</p>'
        . '<p style="font-size:16px;line-height:1.6;margin:0 0 18px;">Благодарим Ви, че се абонирахте за социалната платформа Избирател БГ.</p>'
        . '<p style="font-size:16px;line-height:1.6;margin:0 0 18px;"><strong>Вашият абонамент е успешно завършен.</strong></p>'
        . '<p style="font-size:16px;line-height:1.6;margin:0 0 18px;">От този момент нататък ще имате достъп до всички активни анкети и ще можете да участвате в гласуванията по най-важните обществени въпроси в България. Можете да влезете в платформата чрез следния линк и да започнете участие веднага:</p>'
        . '<p style="text-align:center;margin:28px 0;"><a href="' . $safeLoginUrl . '" style="display:inline-block;background:#0d6efd;color:#ffffff;text-decoration:none;font-weight:700;border-radius:14px;padding:14px 22px;">ВЛЕЗ В ИЗБИРАТЕЛ БГ</a></p>'
        . '<p style="font-size:16px;line-height:1.6;margin:0 0 18px;">Веднъж седмично ще получавате обобщение с резултатите от всички проведени анкети, както и най-важните тенденции от общественото мнение.</p>'
        . '<p style="font-size:16px;line-height:1.6;margin:0 0 18px;">Благодарим Ви, че сте част от общността, която формира реалната картина на обществените нагласи.</p>'
        . '<p style="font-size:16px;line-height:1.6;margin:0;">Поздрави,<br>Екипът на Избирател БГ</p>'
        . '<p style="font-size:13px;line-height:1.5;color:#64748b;margin:24px 0 0;">Ако бутонът не се отваря, копирайте този линк в браузъра си:<br><a href="' . $safeLoginUrl . '" style="color:#0d6efd;">' . $safeLoginUrl . '</a></p>'
        . '</div></div></body></html>';

    return izb_send_mail($email, $subject, $body, [
        'from_email' => $fromEmail,
        'from_name' => $fromName,
        'reply_to' => $fromEmail,
        'content_type' => 'text/html',
    ]);
}
function izb_ensure_password_reset_columns(PDO $pdo): void {
    static $done = false;
    if ($done) return;
    $done = true;

    $columns = [
        'password_reset_token_hash' => "ALTER TABLE users ADD COLUMN password_reset_token_hash CHAR(64) NULL DEFAULT NULL",
        'password_reset_sent_at' => "ALTER TABLE users ADD COLUMN password_reset_sent_at DATETIME NULL DEFAULT NULL",
    ];

    foreach ($columns as $column => $sql) {
        if (izb_column_exists($pdo, 'users', $column)) continue;
        try {
            $pdo->exec($sql);
        } catch (Throwable $e) {
            if (stripos($e->getMessage(), 'Duplicate column name') === false) {
                throw $e;
            }
        }
    }
}

function izb_generate_password_reset_token(PDO $pdo, int $userId): string {
    izb_ensure_password_reset_columns($pdo);
    $token = bin2hex(random_bytes(32));
    $hash = hash('sha256', $token);
    $stmt = $pdo->prepare('UPDATE users SET password_reset_token_hash = ?, password_reset_sent_at = NOW() WHERE id = ?');
    $stmt->execute([$hash, $userId]);
    return $token;
}

function izb_send_password_reset_email(PDO $pdo, int $userId, string $email, string $name, string $returnTo = '/'): bool {
    $token = izb_generate_password_reset_token($pdo, $userId);
    $returnTo = izb_safe_return_path($returnTo, '/');
    $resetUrl = izb_url('/reset_password?token=' . urlencode($token) . '&return_to=' . urlencode($returnTo));

    $fromEmail = trim((string)izb_env('MAIL_FROM', 'no-reply@example.com'));
    $fromName = trim((string)izb_env('MAIL_FROM_NAME', 'Избирател'));

    $subject = 'Възстановяване на парола в Избирател';
    $helloName = trim($name) !== '' ? trim($name) : 'потребител';
    $body = implode("\n", [
        'Здравейте, ' . $helloName . ',',
        '',
        'Получихме заявка за възстановяване на паролата ви.',
        'Можете да зададете нова парола от този линк:',
        $resetUrl,
        '',
        'Линкът е валиден 2 часа.',
        '',
        'Ако не сте заявявали промяна на паролата, можете да игнорирате този имейл.',
    ]);

    return izb_send_mail($email, $subject, $body, [
        'from_email' => $fromEmail,
        'from_name' => $fromName,
        'reply_to' => $fromEmail,
        'content_type' => 'text/plain',
    ]);
}
