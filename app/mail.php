<?php
/**
 * Centralised mail delivery helper.
 *
 * Sends through authenticated SMTP when configured. The helper is intentionally
 * dependency-free because this project is deployed on shared hosting without
 * Composer/vendor packages.
 */

if (!function_exists('izb_mail_env')) {
function izb_mail_env(string $key, ?string $default = null): ?string {
    if (function_exists('izb_env')) {
        return izb_env($key, $default);
    }
    $value = getenv($key);
    return $value === false ? $default : $value;
}
}

if (!function_exists('izb_mail_bool_env')) {
function izb_mail_bool_env(string $key, bool $default = false): bool {
    $value = izb_mail_env($key, $default ? '1' : '0');
    if ($value === null) return $default;
    return in_array(strtolower(trim((string)$value)), ['1', 'true', 'yes', 'on'], true);
}
}

if (!function_exists('izb_mail_log')) {
function izb_mail_log(string $message): void {
    error_log('[IZB_MAIL] ' . $message);
}
}

if (!function_exists('izb_mail_clean_header')) {
function izb_mail_clean_header(string $value): string {
    return trim(str_replace(["\r", "\n"], '', $value));
}
}

if (!function_exists('izb_mail_encode_header')) {
function izb_mail_encode_header(string $value): string {
    $value = izb_mail_clean_header($value);
    if ($value === '') return '';
    return preg_match('/[^\x20-\x7E]/', $value) ? '=?UTF-8?B?' . base64_encode($value) . '?=' : $value;
}
}

if (!function_exists('izb_mail_format_address')) {
function izb_mail_format_address(string $email, string $name = ''): string {
    $email = izb_mail_clean_header($email);
    $name = izb_mail_clean_header($name);
    if ($name === '') return '<' . $email . '>';
    return izb_mail_encode_header($name) . ' <' . $email . '>';
}
}

if (!function_exists('izb_mail_extract_email')) {
function izb_mail_extract_email(string $address): string {
    $address = izb_mail_clean_header($address);
    if (preg_match('/<([^>]+)>/', $address, $m)) {
        return trim($m[1]);
    }
    return trim($address);
}
}

if (!function_exists('izb_mail_recipient_list')) {
function izb_mail_recipient_list($to): array {
    $items = is_array($to) ? $to : preg_split('/,/', (string)$to);
    $emails = [];
    foreach ($items as $item) {
        $email = izb_mail_extract_email((string)$item);
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $emails[] = strtolower($email);
        }
    }
    return array_values(array_unique($emails));
}
}

if (!function_exists('izb_mail_normalize_body')) {
function izb_mail_normalize_body(string $body): string {
    return str_replace(["\r\n", "\r"], "\n", $body);
}
}

if (!function_exists('izb_mail_build_message')) {
function izb_mail_build_message(array $recipients, string $subject, string $body, array $options): string {
    $fromEmail = izb_mail_clean_header((string)($options['from_email'] ?? izb_mail_env('MAIL_FROM', 'no-reply@example.com')));
    $fromName = izb_mail_clean_header((string)($options['from_name'] ?? izb_mail_env('MAIL_FROM_NAME', 'Избирател')));
    $replyTo = izb_mail_clean_header((string)($options['reply_to'] ?? $fromEmail));
    $contentType = (string)($options['content_type'] ?? 'text/plain');

    $host = parse_url((string)izb_mail_env('APP_URL', 'https://izbiratel.bg'), PHP_URL_HOST) ?: ($_SERVER['HTTP_HOST'] ?? 'izbiratel.bg');
    $headers = [
        'Date: ' . date('r'),
        'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . $host . '>',
        'MIME-Version: 1.0',
        'Content-Type: ' . $contentType . '; charset=UTF-8',
        'Content-Transfer-Encoding: 8bit',
        'From: ' . izb_mail_format_address($fromEmail, $fromName),
        'Reply-To: ' . izb_mail_format_address($replyTo),
        'To: ' . implode(', ', array_map(static fn($email) => '<' . $email . '>', $recipients)),
        'Subject: ' . izb_mail_encode_header($subject),
        'Auto-Submitted: auto-generated',
        'X-Auto-Response-Suppress: All',
        'X-Mailer: Izbiratel SMTP Mailer',
    ];

    return implode("\r\n", $headers) . "\r\n\r\n" . izb_mail_normalize_body($body);
}
}

if (!function_exists('izb_mail_smtp_read')) {
function izb_mail_smtp_read($socket): string {
    $response = '';
    while (($line = fgets($socket, 515)) !== false) {
        $response .= $line;
        if (strlen($line) >= 4 && $line[3] === ' ') break;
    }
    return $response;
}
}

if (!function_exists('izb_mail_smtp_code')) {
function izb_mail_smtp_code(string $response): int {
    return (int)substr($response, 0, 3);
}
}

if (!function_exists('izb_mail_smtp_expect')) {
function izb_mail_smtp_expect($socket, array $codes, string $context): string {
    $response = izb_mail_smtp_read($socket);
    $code = izb_mail_smtp_code($response);
    if (!in_array($code, $codes, true)) {
        throw new RuntimeException($context . ' failed with SMTP code ' . $code . ': ' . trim($response));
    }
    return $response;
}
}

if (!function_exists('izb_mail_smtp_cmd')) {
function izb_mail_smtp_cmd($socket, string $command, array $codes, string $context): string {
    if (fwrite($socket, $command . "\r\n") === false) {
        throw new RuntimeException($context . ' failed: could not write to SMTP socket');
    }
    return izb_mail_smtp_expect($socket, $codes, $context);
}
}

if (!function_exists('izb_mail_parse_ehlo_capabilities')) {
function izb_mail_parse_ehlo_capabilities(string $response): array {
    $caps = [];
    foreach (preg_split('/\r?\n/', trim($response)) as $line) {
        if (!preg_match('/^250[\- ](.+)$/', $line, $m)) continue;
        $parts = preg_split('/\s+/', trim($m[1]));
        if (!$parts || $parts[0] === '') continue;
        $key = strtoupper($parts[0]);
        $caps[$key] = array_slice($parts, 1);
    }
    return $caps;
}
}

if (!function_exists('izb_mail_smtp_auth')) {
function izb_mail_smtp_auth($socket, array $caps, string $username, string $password): void {
    if ($username === '' && $password === '') return;
    if ($username === '' || $password === '') {
        throw new RuntimeException('SMTP username or password is missing');
    }

    $authMethods = array_map('strtoupper', $caps['AUTH'] ?? []);
    $preferred = strtolower(trim((string)izb_mail_env('SMTP_AUTH', 'auto')));

    if (($preferred === 'plain' || $preferred === 'auto') && (empty($authMethods) || in_array('PLAIN', $authMethods, true))) {
        $payload = base64_encode("\0" . $username . "\0" . $password);
        izb_mail_smtp_cmd($socket, 'AUTH PLAIN ' . $payload, [235], 'SMTP AUTH PLAIN');
        return;
    }

    if ($preferred === 'login' || $preferred === 'auto' || in_array('LOGIN', $authMethods, true)) {
        izb_mail_smtp_cmd($socket, 'AUTH LOGIN', [334], 'SMTP AUTH LOGIN');
        izb_mail_smtp_cmd($socket, base64_encode($username), [334], 'SMTP AUTH username');
        izb_mail_smtp_cmd($socket, base64_encode($password), [235], 'SMTP AUTH password');
        return;
    }

    throw new RuntimeException('SMTP server did not advertise a supported AUTH method');
}
}

if (!function_exists('izb_mail_open_smtp_socket')) {
function izb_mail_open_smtp_socket(string $host, int $port, string $encryption, int $timeout) {
    $secure = ($encryption === 'ssl' || $encryption === 'smtps');
    $remote = ($secure ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $contextOptions = [
        'ssl' => [
            'peer_name' => $host,
            'SNI_enabled' => true,
            'verify_peer' => !izb_mail_bool_env('SMTP_ALLOW_SELF_SIGNED', false),
            'verify_peer_name' => !izb_mail_bool_env('SMTP_ALLOW_SELF_SIGNED', false),
            'allow_self_signed' => izb_mail_bool_env('SMTP_ALLOW_SELF_SIGNED', false),
        ],
    ];
    $context = stream_context_create($contextOptions);
    $errno = 0;
    $errstr = '';
    $socket = @stream_socket_client($remote, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $context);
    if (!$socket) {
        throw new RuntimeException('SMTP connection failed to ' . $host . ':' . $port . ': ' . $errstr . ' (' . $errno . ')');
    }
    stream_set_timeout($socket, $timeout);
    return $socket;
}
}

if (!function_exists('izb_mail_send_smtp')) {
function izb_mail_send_smtp(array $recipients, string $subject, string $body, array $options = []): bool {
    $host = trim((string)izb_mail_env('SMTP_HOST', ''));
    if ($host === '') return false;

    $encryption = strtolower(trim((string)izb_mail_env('SMTP_ENCRYPTION', 'tls')));
    if ($encryption === 'none' || $encryption === 'off') $encryption = '';
    $port = (int)izb_mail_env('SMTP_PORT', ($encryption === 'ssl' || $encryption === 'smtps') ? '465' : '587');
    $timeout = max(5, (int)izb_mail_env('SMTP_TIMEOUT', '20'));
    $username = (string)izb_mail_env('SMTP_USERNAME', '');
    $password = (string)izb_mail_env('SMTP_PASSWORD', '');
    $fromEmail = izb_mail_clean_header((string)($options['from_email'] ?? izb_mail_env('MAIL_FROM', 'no-reply@example.com')));
    $envelopeFrom = izb_mail_clean_header((string)izb_mail_env('MAIL_RETURN_PATH', $fromEmail));
    if (!filter_var($envelopeFrom, FILTER_VALIDATE_EMAIL)) $envelopeFrom = $fromEmail;

    $socket = izb_mail_open_smtp_socket($host, $port, $encryption, $timeout);

    try {
        izb_mail_smtp_expect($socket, [220], 'SMTP greeting');

        $ehloHost = parse_url((string)izb_mail_env('APP_URL', 'https://izbiratel.bg'), PHP_URL_HOST) ?: 'izbiratel.bg';
        $ehlo = izb_mail_smtp_cmd($socket, 'EHLO ' . $ehloHost, [250], 'SMTP EHLO');
        $caps = izb_mail_parse_ehlo_capabilities($ehlo);

        if ($encryption === 'tls' || $encryption === 'starttls') {
            if (!array_key_exists('STARTTLS', $caps)) {
                throw new RuntimeException('SMTP server does not advertise STARTTLS');
            }
            izb_mail_smtp_cmd($socket, 'STARTTLS', [220], 'SMTP STARTTLS');
            $cryptoOk = @stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
            if ($cryptoOk !== true) {
                throw new RuntimeException('SMTP STARTTLS negotiation failed');
            }
            $ehlo = izb_mail_smtp_cmd($socket, 'EHLO ' . $ehloHost, [250], 'SMTP EHLO after STARTTLS');
            $caps = izb_mail_parse_ehlo_capabilities($ehlo);
        }

        izb_mail_smtp_auth($socket, $caps, $username, $password);

        izb_mail_smtp_cmd($socket, 'MAIL FROM:<' . $envelopeFrom . '>', [250], 'SMTP MAIL FROM');
        foreach ($recipients as $recipient) {
            izb_mail_smtp_cmd($socket, 'RCPT TO:<' . $recipient . '>', [250, 251], 'SMTP RCPT TO');
        }
        izb_mail_smtp_cmd($socket, 'DATA', [354], 'SMTP DATA');

        $message = izb_mail_build_message($recipients, $subject, $body, $options);
        $message = preg_replace('/^\./m', '..', $message);
        $message = str_replace("\n", "\r\n", str_replace("\r\n", "\n", $message));
        fwrite($socket, $message . "\r\n.\r\n");
        izb_mail_smtp_expect($socket, [250], 'SMTP message delivery');
        @fwrite($socket, "QUIT\r\n");
        fclose($socket);
        izb_mail_log('SMTP accepted message to ' . implode(',', $recipients) . ' via ' . $host . ':' . $port);
        return true;
    } catch (Throwable $e) {
        @fwrite($socket, "QUIT\r\n");
        fclose($socket);
        throw $e;
    }
}
}

if (!function_exists('izb_mail_send_php_mail')) {
function izb_mail_send_php_mail(array $recipients, string $subject, string $body, array $options = []): bool {
    $fromEmail = izb_mail_clean_header((string)($options['from_email'] ?? izb_mail_env('MAIL_FROM', 'no-reply@example.com')));
    $fromName = izb_mail_clean_header((string)($options['from_name'] ?? izb_mail_env('MAIL_FROM_NAME', 'Избирател')));
    $replyTo = izb_mail_clean_header((string)($options['reply_to'] ?? $fromEmail));
    $contentType = (string)($options['content_type'] ?? 'text/plain');
    $envelopeFrom = izb_mail_clean_header((string)izb_mail_env('MAIL_RETURN_PATH', $fromEmail));
    if (!filter_var($envelopeFrom, FILTER_VALIDATE_EMAIL)) $envelopeFrom = $fromEmail;

    $headers = [
        'MIME-Version: 1.0',
        'Content-Type: ' . $contentType . '; charset=UTF-8',
        'Content-Transfer-Encoding: 8bit',
        'From: ' . izb_mail_format_address($fromEmail, $fromName),
        'Reply-To: ' . izb_mail_format_address($replyTo),
        'Auto-Submitted: auto-generated',
        'X-Auto-Response-Suppress: All',
        'X-Mailer: PHP/' . phpversion(),
    ];

    $encodedSubject = izb_mail_encode_header($subject);
    $extra = filter_var($envelopeFrom, FILTER_VALIDATE_EMAIL) ? '-f ' . escapeshellarg($envelopeFrom) : '';
    $ok = true;
    foreach ($recipients as $recipient) {
        $sent = $extra !== ''
            ? mail($recipient, $encodedSubject, $body, implode("\r\n", $headers), $extra)
            : mail($recipient, $encodedSubject, $body, implode("\r\n", $headers));
        $ok = $ok && $sent;
    }
    return $ok;
}
}

if (!function_exists('izb_send_mail')) {
function izb_send_mail($to, string $subject, string $body, array $options = []): bool {
    $recipients = izb_mail_recipient_list($to);
    if (!$recipients) {
        izb_mail_log('send skipped: no valid recipients');
        return false;
    }

    $driver = strtolower(trim((string)izb_mail_env('MAIL_DRIVER', 'auto')));
    $smtpConfigured = trim((string)izb_mail_env('SMTP_HOST', '')) !== '';

    if (($driver === 'smtp' || ($driver === 'auto' && $smtpConfigured))) {
        try {
            return izb_mail_send_smtp($recipients, $subject, $body, $options);
        } catch (Throwable $e) {
            izb_mail_log('SMTP send failed for ' . implode(',', $recipients) . ': ' . $e->getMessage());
            if (!izb_mail_bool_env('MAIL_FALLBACK_TO_PHP_MAIL', false)) {
                return false;
            }
        }
    }

    try {
        $ok = izb_mail_send_php_mail($recipients, $subject, $body, $options);
        izb_mail_log(($ok ? 'PHP mail accepted' : 'PHP mail failed') . ' for ' . implode(',', $recipients));
        return $ok;
    } catch (Throwable $e) {
        izb_mail_log('PHP mail send failed: ' . $e->getMessage());
        return false;
    }
}
}

if (!function_exists('izb_mail_smtp_diagnostics')) {
function izb_mail_smtp_diagnostics(): array {
    $result = [
        'ok' => false,
        'stage' => 'start',
        'host' => trim((string)izb_mail_env('SMTP_HOST', '')),
        'port' => (int)izb_mail_env('SMTP_PORT', '0'),
        'encryption' => strtolower(trim((string)izb_mail_env('SMTP_ENCRYPTION', ''))),
        'username_set' => trim((string)izb_mail_env('SMTP_USERNAME', '')) !== '',
        'password_set' => (string)izb_mail_env('SMTP_PASSWORD', '') !== '',
        'message' => '',
    ];

    try {
        $host = $result['host'];
        if ($host === '') throw new RuntimeException('SMTP_HOST is empty');
        $encryption = $result['encryption'];
        if ($encryption === 'none' || $encryption === 'off') $encryption = '';
        $port = $result['port'] > 0 ? $result['port'] : (($encryption === 'ssl' || $encryption === 'smtps') ? 465 : 587);
        $timeout = max(5, (int)izb_mail_env('SMTP_TIMEOUT', '20'));
        $username = (string)izb_mail_env('SMTP_USERNAME', '');
        $password = (string)izb_mail_env('SMTP_PASSWORD', '');

        $result['stage'] = 'connect';
        $socket = izb_mail_open_smtp_socket($host, $port, $encryption, $timeout);
        $result['stage'] = 'greeting';
        izb_mail_smtp_expect($socket, [220], 'SMTP greeting');
        $ehloHost = parse_url((string)izb_mail_env('APP_URL', 'https://izbiratel.bg'), PHP_URL_HOST) ?: 'izbiratel.bg';
        $result['stage'] = 'ehlo';
        $ehlo = izb_mail_smtp_cmd($socket, 'EHLO ' . $ehloHost, [250], 'SMTP EHLO');
        $caps = izb_mail_parse_ehlo_capabilities($ehlo);
        if ($encryption === 'tls' || $encryption === 'starttls') {
            $result['stage'] = 'starttls';
            if (!array_key_exists('STARTTLS', $caps)) throw new RuntimeException('SMTP server does not advertise STARTTLS');
            izb_mail_smtp_cmd($socket, 'STARTTLS', [220], 'SMTP STARTTLS');
            $cryptoOk = @stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
            if ($cryptoOk !== true) throw new RuntimeException('SMTP STARTTLS negotiation failed');
            $ehlo = izb_mail_smtp_cmd($socket, 'EHLO ' . $ehloHost, [250], 'SMTP EHLO after STARTTLS');
            $caps = izb_mail_parse_ehlo_capabilities($ehlo);
        }
        $result['stage'] = 'auth';
        izb_mail_smtp_auth($socket, $caps, $username, $password);
        @fwrite($socket, "QUIT\r\n");
        fclose($socket);
        $result['ok'] = true;
        $result['stage'] = 'done';
        $result['message'] = 'SMTP connection and authentication succeeded.';
    } catch (Throwable $e) {
        $result['ok'] = false;
        $result['message'] = $e->getMessage();
        izb_mail_log('SMTP diagnostics failed at ' . $result['stage'] . ': ' . $e->getMessage());
    }

    return $result;
}
}
