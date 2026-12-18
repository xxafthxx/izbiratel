<?php
require_once __DIR__ . '/bootstrap.php';
require_once dirname(__DIR__) . '/backend/db_connection.php';

function izb_facebook_app_id(): string { return (string)izb_env('FACEBOOK_APP_ID', ''); }
function izb_facebook_app_secret(): string { return (string)izb_env('FACEBOOK_APP_SECRET', ''); }
function izb_facebook_redirect_uri(): string { return izb_url('/backend/facebook_callback.php'); }
function izb_facebook_is_configured(): bool { return izb_facebook_app_id() !== '' && izb_facebook_app_secret() !== ''; }

function izb_facebook_authorize_url(string $returnTo): string {
    $state = bin2hex(random_bytes(24));
    $_SESSION['facebook_oauth_state'] = $state;
    $_SESSION['facebook_oauth_return_to'] = izb_safe_return_path($returnTo, '/');

    return 'https://www.facebook.com/v19.0/dialog/oauth?' . http_build_query([
        'client_id' => izb_facebook_app_id(),
        'redirect_uri' => izb_facebook_redirect_uri(),
        'response_type' => 'code',
        'scope' => 'email,public_profile',
        'state' => $state,
    ]);
}

function izb_facebook_http_request(string $method, string $url, array $data = [], array $headers = []): array {
    $method = strtoupper($method);

    if (function_exists('curl_init')) {
        $ch = curl_init();
        $finalUrl = $url;

        if ($data) {
            $finalUrl .= (str_contains($finalUrl, '?') ? '&' : '?') . http_build_query($data);
        }

        curl_setopt_array($ch, [
            CURLOPT_URL => $finalUrl,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);

        $response = curl_exec($ch);
        if ($response === false) {
            $err = curl_error($ch);
            curl_close($ch);
            throw new RuntimeException('Неуспешна връзка с Facebook: ' . $err);
        }

        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $json = json_decode($response, true);
        if (!is_array($json)) {
            throw new RuntimeException('Невалиден отговор от Facebook.');
        }

        if ($code >= 400 || !empty($json['error'])) {
            $msg = 'Facebook грешка.';
            if (is_array($json['error'] ?? null)) {
                $msg = $json['error']['message'] ?? $msg;
            } elseif (!empty($json['error_description'])) {
                $msg = (string)$json['error_description'];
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

    if ($data) {
        $finalUrl .= (str_contains($finalUrl, '?') ? '&' : '?') . http_build_query($data);
    }
    if ($headers) {
        $opts['http']['header'] = implode("\r\n", $headers) . "\r\n";
    }

    $response = @file_get_contents($finalUrl, false, stream_context_create($opts));
    if ($response === false) {
        throw new RuntimeException('Неуспешна връзка с Facebook.');
    }

    $json = json_decode($response, true);
    if (!is_array($json)) {
        throw new RuntimeException('Невалиден отговор от Facebook.');
    }

    if (!empty($json['error'])) {
        $msg = is_array($json['error']) ? ($json['error']['message'] ?? 'Facebook грешка.') : (string)$json['error'];
        if (!empty($json['error_description'])) {
            $msg = (string)$json['error_description'];
        }
        throw new RuntimeException($msg);
    }

    return $json;
}

function izb_facebook_exchange_code(string $code): array {
    return izb_facebook_http_request('GET', 'https://graph.facebook.com/v19.0/oauth/access_token', [
        'client_id' => izb_facebook_app_id(),
        'client_secret' => izb_facebook_app_secret(),
        'redirect_uri' => izb_facebook_redirect_uri(),
        'code' => $code,
    ]);
}

function izb_facebook_userinfo(string $accessToken): array {
    return izb_facebook_http_request('GET', 'https://graph.facebook.com/me', [
        'fields' => 'id,name,email,picture.type(large)',
        'access_token' => $accessToken,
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

if (!function_exists('izb_ensure_avatar_column')) {
function izb_ensure_avatar_column(PDO $pdo): void {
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
}

function izb_ensure_facebook_columns(PDO $pdo): void {
    static $done = false;
    if ($done) return;
    $done = true;

    if (!izb_column_exists($pdo, 'users', 'facebook_id')) {
        try {
            $pdo->exec("ALTER TABLE users ADD COLUMN facebook_id VARCHAR(191) NULL DEFAULT NULL");
        } catch (Throwable $e) {
            if (stripos($e->getMessage(), 'Duplicate column name') === false) {
                throw new RuntimeException('Неуспешно добавяне на колоната facebook_id: ' . $e->getMessage());
            }
        }
    }

    izb_ensure_avatar_column($pdo);
}

if (!function_exists('izb_generate_unique_username')) {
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
}

if (!function_exists('izb_login_session_from_user')) {
function izb_login_session_from_user(array $user): void {
    izb_set_login_session_from_user($user);
}
}

function izb_find_or_create_facebook_user(PDO $pdo, array $profile): array {
    izb_ensure_facebook_columns($pdo);

    $facebookId = trim((string)($profile['id'] ?? ''));
    $email = trim((string)($profile['email'] ?? ''));
    $name = trim((string)($profile['name'] ?? ''));
    $picture = trim((string)($profile['picture']['data']['url'] ?? ''));

    if ($facebookId === '' || $email === '') {
        throw new RuntimeException('Facebook профилът не съдържа имейл. Моля, разрешете достъп до имейла си или използвайте вход с имейл и парола.');
    }

    $stmt = $pdo->prepare('SELECT * FROM users WHERE facebook_id = ? LIMIT 1');
    $stmt->execute([$facebookId]);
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
            $pdo->prepare('UPDATE users SET facebook_id = ?, avatar_url = ?, email_verified_at = COALESCE(email_verified_at, NOW()) WHERE id = ?')->execute([$facebookId, $picture ?: null, $existing['id']]);
        } else {
            $pdo->prepare('UPDATE users SET facebook_id = ?, avatar_url = ? WHERE id = ?')->execute([$facebookId, $picture ?: null, $existing['id']]);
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
        $insert = $pdo->prepare('INSERT INTO users (username, email, password, user_type, facebook_id, avatar_url, email_verified_at) VALUES (?, ?, ?, ?, ?, ?, NOW())');
        $insert->execute([$username, $email, $randomPasswordHash, 'user', $facebookId, $picture ?: null]);
    } else {
        $insert = $pdo->prepare('INSERT INTO users (username, email, password, user_type, facebook_id, avatar_url) VALUES (?, ?, ?, ?, ?, ?)');
        $insert->execute([$username, $email, $randomPasswordHash, 'user', $facebookId, $picture ?: null]);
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
