<?php
require_once __DIR__ . '/bootstrap.php';
require_once dirname(__DIR__) . '/backend/db_connection.php';

function izb_google_client_id(): string { return (string)izb_env('GOOGLE_CLIENT_ID', ''); }
function izb_google_client_secret(): string { return (string)izb_env('GOOGLE_CLIENT_SECRET', ''); }
function izb_google_redirect_uri(): string { return izb_url('/backend/google_callback.php'); }
function izb_google_is_configured(): bool { return izb_google_client_id() !== '' && izb_google_client_secret() !== ''; }

function izb_google_authorize_url(string $returnTo): string {
    $state = bin2hex(random_bytes(24));
    $_SESSION['google_oauth_state'] = $state;
    $_SESSION['google_oauth_return_to'] = izb_safe_return_path($returnTo, '/');

    return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
        'client_id' => izb_google_client_id(),
        'redirect_uri' => izb_google_redirect_uri(),
        'response_type' => 'code',
        'scope' => 'openid email profile',
        'state' => $state,
        'prompt' => 'select_account',
    ]);
}

function izb_google_http_request(string $method, string $url, array $data = [], array $headers = []): array {
    $method = strtoupper($method);

    if (function_exists('curl_init')) {
        $ch = curl_init();
        $finalUrl = $url;

        if ($method === 'GET' && $data) {
            $finalUrl .= (str_contains($finalUrl, '?') ? '&' : '?') . http_build_query($data);
        }

        $curlHeaders = $headers;
        if ($method !== 'GET') {
            $curlHeaders[] = 'Content-Type: application/x-www-form-urlencoded';
        }

        curl_setopt_array($ch, [
            CURLOPT_URL => $finalUrl,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $curlHeaders,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);

        if ($method !== 'GET') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
        }

        $response = curl_exec($ch);
        if ($response === false) {
            $err = curl_error($ch);
            curl_close($ch);
            throw new RuntimeException('Неуспешна връзка с Google: ' . $err);
        }

        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $json = json_decode($response, true);
        if (!is_array($json)) {
            throw new RuntimeException('Невалиден отговор от Google.');
        }

        if ($code >= 400 || !empty($json['error'])) {
            $msg = 'Google грешка.';
            if (is_array($json['error'] ?? null)) {
                $msg = $json['error']['message'] ?? $msg;
            } elseif (!empty($json['error_description'])) {
                $msg = (string)$json['error_description'];
            } elseif (!empty($json['error'])) {
                $msg = (string)$json['error'];
            }
            throw new RuntimeException($msg);
        }

        return $json;
    }

    $opts = [
        'http' => [
            'method' => $method,
            'timeout' => 30,
            'ignore_errors' => true,
        ]
    ];
    $finalUrl = $url;

    if ($method === 'GET' && $data) {
        $finalUrl .= (str_contains($finalUrl, '?') ? '&' : '?') . http_build_query($data);
    } elseif ($method !== 'GET') {
        $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        $opts['http']['content'] = http_build_query($data);
    }

    if ($headers) {
        $opts['http']['header'] = implode("\r\n", $headers) . "\r\n";
    }

    $context = stream_context_create($opts);
    $response = @file_get_contents($finalUrl, false, $context);
    if ($response === false) {
        throw new RuntimeException('Неуспешна връзка с Google.');
    }

    $json = json_decode($response, true);
    if (!is_array($json)) {
        throw new RuntimeException('Невалиден отговор от Google.');
    }

    if (!empty($json['error'])) {
        $msg = is_array($json['error']) ? ($json['error']['message'] ?? 'Google грешка.') : (string)$json['error'];
        if (!empty($json['error_description'])) {
            $msg = (string)$json['error_description'];
        }
        throw new RuntimeException($msg);
    }

    return $json;
}

function izb_google_exchange_code(string $code): array {
    return izb_google_http_request('POST', 'https://oauth2.googleapis.com/token', [
        'code' => $code,
        'client_id' => izb_google_client_id(),
        'client_secret' => izb_google_client_secret(),
        'redirect_uri' => izb_google_redirect_uri(),
        'grant_type' => 'authorization_code',
    ]);
}

function izb_google_userinfo(string $accessToken): array {
    return izb_google_http_request('GET', 'https://www.googleapis.com/oauth2/v3/userinfo', [], [
        'Authorization: Bearer ' . $accessToken,
    ]);
}

if (!function_exists('izb_column_exists')) {
function izb_column_exists(PDO $pdo, string $table, string $column): bool {
    $dbName = (string)$pdo->query('SELECT DATABASE()')->fetchColumn();
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?');
    $stmt->execute([$dbName, $table, $column]);
    return (int)$stmt->fetchColumn() > 0;
}
}

function izb_ensure_google_columns(PDO $pdo): void {
    static $done = false;
    if ($done) return;
    $done = true;

    if (!izb_column_exists($pdo, 'users', 'google_id')) {
        try {
            $pdo->exec("ALTER TABLE users ADD COLUMN google_id VARCHAR(191) NULL DEFAULT NULL");
        } catch (Throwable $e) {
            if (stripos($e->getMessage(), 'Duplicate column name') === false) {
                throw new RuntimeException('Неуспешно добавяне на колоната google_id: ' . $e->getMessage());
            }
        }
    }

    if (!izb_column_exists($pdo, 'users', 'avatar_url')) {
        try {
            $pdo->exec("ALTER TABLE users ADD COLUMN avatar_url TEXT NULL DEFAULT NULL");
        } catch (Throwable $e) {
            if (stripos($e->getMessage(), 'Duplicate column name') === false) {
                throw new RuntimeException('Неуспешно добавяне на колоната avatar_url: ' . $e->getMessage());
            }
        }
    }

    try {
        $pdo->exec("ALTER TABLE users MODIFY avatar_url TEXT NULL DEFAULT NULL");
    } catch (Throwable $e) {
        // Some shared hosts restrict ALTER MODIFY. Existing avatar URLs will still be used.
    }

}

function izb_generate_unique_username(PDO $pdo, string $base): string {
    $base = preg_replace('/\s+/u', ' ', trim($base));
    if ($base === '') $base = 'Потребител';
    if (mb_strlen($base) > 60) $base = mb_substr($base, 0, 60);
    $candidate = $base;
    $suffix = 1;

    $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
    while (true) {
        $stmt->execute([$candidate]);
        if (!$stmt->fetch()) return $candidate;
        $suffix++;
        $candidate = mb_substr($base, 0, max(1, 60 - mb_strlen((string)$suffix) - 1)) . ' ' . $suffix;
    }
}

function izb_login_session_from_user(array $user): void {
    izb_set_login_session_from_user($user);
}

function izb_find_or_create_google_user(PDO $pdo, array $profile): array {
    izb_ensure_google_columns($pdo);

    $googleId = trim((string)($profile['sub'] ?? ''));
    $email = trim((string)($profile['email'] ?? ''));
    $name = trim((string)($profile['name'] ?? ''));
    $picture = trim((string)($profile['picture'] ?? ''));

    if ($googleId === '' || $email === '') {
        throw new RuntimeException('Google профилът не съдържа достатъчно данни.');
    }

    $stmt = $pdo->prepare('SELECT * FROM users WHERE google_id = ? LIMIT 1');
    $stmt->execute([$googleId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($user) {
        if (function_exists('izb_ensure_email_verification_columns')) {
            izb_ensure_email_verification_columns($pdo);
            $pdo->prepare('UPDATE users SET avatar_url = ?, email = ?, email_verified_at = COALESCE(email_verified_at, NOW()) WHERE id = ?')->execute([$picture ?: null, $email, $user['id']]);
        } else {
            $pdo->prepare('UPDATE users SET avatar_url = ?, email = ? WHERE id = ?')->execute([$picture ?: null, $email, $user['id']]);
        }
        $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$user['id']]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: $user;
    }

    $stmt = $pdo->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($existing) {
        if (function_exists('izb_ensure_email_verification_columns')) {
            izb_ensure_email_verification_columns($pdo);
            $pdo->prepare('UPDATE users SET google_id = ?, avatar_url = ?, email_verified_at = COALESCE(email_verified_at, NOW()) WHERE id = ?')->execute([$googleId, $picture ?: null, $existing['id']]);
        } else {
            $pdo->prepare('UPDATE users SET google_id = ?, avatar_url = ? WHERE id = ?')->execute([$googleId, $picture ?: null, $existing['id']]);
        }
        $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$existing['id']]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: $existing;
    }

    $baseUsername = $name !== '' ? $name : (strstr($email, '@', true) ?: 'Потребител');
    $username = izb_generate_unique_username($pdo, (string)$baseUsername);
    $randomPasswordHash = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);

    if (function_exists('izb_ensure_email_verification_columns')) {
        izb_ensure_email_verification_columns($pdo);
        $insert = $pdo->prepare('INSERT INTO users (username, email, password, user_type, google_id, avatar_url, email_verified_at) VALUES (?, ?, ?, ?, ?, ?, NOW())');
        $insert->execute([$username, $email, $randomPasswordHash, 'user', $googleId, $picture ?: null]);
    } else {
        $insert = $pdo->prepare('INSERT INTO users (username, email, password, user_type, google_id, avatar_url) VALUES (?, ?, ?, ?, ?, ?)');
        $insert->execute([$username, $email, $randomPasswordHash, 'user', $googleId, $picture ?: null]);
    }

    $userId = (int)$pdo->lastInsertId();
    $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $created = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$created) {
        throw new RuntimeException('Неуспешно създаване на профила.');
    }
    return $created;
}
