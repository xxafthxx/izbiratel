<?php
if (defined('IZBIRAI_BOOTSTRAP_LOADED')) {
    return;
}
define('IZBIRAI_BOOTSTRAP_LOADED', true);

function izb_env_load(string $path): void {
    static $loaded = false;
    if ($loaded) return;
    $loaded = true;
    if (!is_file($path)) return;
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') continue;
        $pos = strpos($line, '=');
        if ($pos === false) continue;
        $key = trim(substr($line, 0, $pos));
        $value = trim(substr($line, $pos + 1));
        if ($value !== '' && ((str_starts_with($value, '"') && str_ends_with($value, '"')) || (str_starts_with($value, "'") && str_ends_with($value, "'")))) {
            $value = substr($value, 1, -1);
        }
        if (getenv($key) === false) {
            putenv($key . '=' . $value);
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }
    }
}

function izb_env(string $key, ?string $default = null): ?string {
    $v = getenv($key);
    if ($v !== false) return $v;
    return $default;
}

function izb_is_https(): bool {
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? null) == 443);
}

function izb_base_url(): string {
    $env = izb_env('APP_URL');
    if ($env) return rtrim($env, '/');
    $scheme = izb_is_https() ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return $scheme . '://' . $host;
}

function izb_url(string $path = '/'): string {
    return izb_base_url() . '/' . ltrim($path, '/');
}

function izb_remember_me_lifetime(): int {
    return 60 * 60 * 24 * 30;
}

function izb_start_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    session_name('izbirai_session');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => izb_is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_secure', izb_is_https() ? '1' : '0');
    ini_set('session.cookie_samesite', 'Lax');
    session_start();
}

function izb_set_app_cookie(string $name, string $value, int $expires): void {
    setcookie($name, $value, [
        'expires' => $expires,
        'path' => '/',
        'domain' => '',
        'secure' => izb_is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function izb_clear_remember_me_cookie(): void {
    unset($_COOKIE['izbirai_remember']);
    izb_set_app_cookie('izbirai_remember', '', time() - 42000);
}

function izb_set_login_session_from_user(array $user): void {
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int)$user['id'];
    $_SESSION['user_type'] = (string)($user['user_type'] ?? 'user');
    $_SESSION['username'] = (string)($user['username'] ?? '');
    $_SESSION['user_email'] = (string)($user['email'] ?? '');
    if (!empty($user['avatar_url'])) {
        $_SESSION['avatar_url'] = (string)$user['avatar_url'];
    } else {
        unset($_SESSION['avatar_url']);
    }
}

function izb_remember_user(PDO $pdo, int $userId, bool $remember): void {
    if (!function_exists('izb_ensure_remember_me_columns')) {
        require_once __DIR__ . '/user_schema.php';
    }
    izb_ensure_remember_me_columns($pdo);

    if (!$remember) {
        izb_clear_remember_me_cookie();
        try {
            $stmt = $pdo->prepare('UPDATE users SET remember_token_hash = NULL, remember_expires_at = NULL WHERE id = ?');
            $stmt->execute([$userId]);
        } catch (Throwable $e) {
            error_log('Remember me clear error: ' . $e->getMessage());
        }
        return;
    }

    $token = bin2hex(random_bytes(32));
    $hash = hash('sha256', $token);
    $expiresAt = time() + izb_remember_me_lifetime();
    $expiresSql = date('Y-m-d H:i:s', $expiresAt);

    $stmt = $pdo->prepare('UPDATE users SET remember_token_hash = ?, remember_expires_at = ? WHERE id = ?');
    $stmt->execute([$hash, $expiresSql, $userId]);

    $_COOKIE['izbirai_remember'] = $token;
    izb_set_app_cookie('izbirai_remember', $token, $expiresAt);
}

function izb_try_remember_me_login(): bool {
    izb_start_session();
    if (!empty($_SESSION['user_id'])) return true;

    $token = (string)($_COOKIE['izbirai_remember'] ?? '');
    if ($token === '' || !preg_match('/^[a-f0-9]{64}$/i', $token)) {
        if ($token !== '') izb_clear_remember_me_cookie();
        return false;
    }

    try {
        require_once dirname(__DIR__) . '/backend/db_connection.php';
        require_once __DIR__ . '/user_schema.php';
        izb_ensure_remember_me_columns($pdo);

        $hash = hash('sha256', $token);
        $stmt = $pdo->prepare('SELECT id, username, email, user_type, avatar_url, remember_expires_at FROM users WHERE remember_token_hash = ? LIMIT 1');
        $stmt->execute([$hash]);
        $user = $stmt->fetch();

        if (!$user || empty($user['remember_expires_at']) || strtotime((string)$user['remember_expires_at']) < time()) {
            izb_clear_remember_me_cookie();
            if ($user) {
                $clear = $pdo->prepare('UPDATE users SET remember_token_hash = NULL, remember_expires_at = NULL WHERE id = ?');
                $clear->execute([(int)$user['id']]);
            }
            return false;
        }

        izb_set_login_session_from_user($user);
        izb_remember_user($pdo, (int)$user['id'], true);
        return true;
    } catch (Throwable $e) {
        error_log('Remember me login error: ' . $e->getMessage());
        izb_clear_remember_me_cookie();
        return false;
    }
}
function izb_csrf_token(): string {
    izb_start_session();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function izb_require_csrf(?string $token): void {
    izb_start_session();
    $sessionToken = $_SESSION['csrf_token'] ?? '';
    if (!$token || !$sessionToken || !hash_equals($sessionToken, $token)) {
        http_response_code(419);
        exit('Невалиден CSRF токен.');
    }
}

function izb_current_user_id(): int {
    izb_start_session();
    if (empty($_SESSION['user_id'])) {
        izb_try_remember_me_login();
    }
    return (int)($_SESSION['user_id'] ?? 0);
}

function izb_current_user_type(): string {
    izb_start_session();
    if (empty($_SESSION['user_id'])) {
        izb_try_remember_me_login();
    }
    return (string)($_SESSION['user_type'] ?? 'guest');
}

function izb_is_admin(): bool {
    return izb_current_user_type() === 'admin';
}

function izb_clean_frontend_path(string $path): string {
    $path = trim($path);
    if ($path === '') return '/';

    // Never touch external URLs such as Stripe Checkout or Google OAuth.
    if (preg_match('#^https?://#i', $path)) return $path;

    $hash = '';
    $hashPos = strpos($path, '#');
    if ($hashPos !== false) {
        $hash = substr($path, $hashPos);
        $path = substr($path, 0, $hashPos);
    }

    $query = '';
    $queryPos = strpos($path, '?');
    if ($queryPos !== false) {
        $query = substr($path, $queryPos);
        $path = substr($path, 0, $queryPos);
    }

    if ($path === '' || $path === '/index.php' || $path === '/index') {
        return '/' . $query . $hash;
    }

    // Backend endpoints must stay as real PHP files. Clean URLs are only for frontend pages.
    if (!str_starts_with($path, '/backend/') && preg_match('#^/(.+)\.php$#i', $path, $m)) {
        $path = '/' . $m[1];
    }

    return $path . $query . $hash;
}

function izb_require_login(string $redirectTo = '/login'): void {
    if (izb_current_user_id() > 0) return;
    header('Location: ' . izb_clean_frontend_path($redirectTo));
    exit;
}

function izb_redirect(string $path): void {
    header('Location: ' . izb_clean_frontend_path($path));
    exit;
}

function izb_safe_return_path(?string $candidate, string $fallback = '/'): string {
    if (!$candidate) return izb_clean_frontend_path($fallback);
    $candidate = trim($candidate);
    if ($candidate === '') return izb_clean_frontend_path($fallback);
    if (preg_match('#^https?://#i', $candidate)) {
        $base = parse_url(izb_base_url(), PHP_URL_HOST);
        $host = parse_url($candidate, PHP_URL_HOST);
        if (!$host || !$base || strcasecmp($host, $base) !== 0) return izb_clean_frontend_path($fallback);
        $path = (string)(parse_url($candidate, PHP_URL_PATH) ?? '/');
        $query = parse_url($candidate, PHP_URL_QUERY);
        return izb_clean_frontend_path($path . ($query ? ('?' . $query) : ''));
    }
    if ($candidate[0] !== '/') return izb_clean_frontend_path($fallback);
    if (str_starts_with($candidate, '//')) return izb_clean_frontend_path($fallback);
    return izb_clean_frontend_path($candidate);
}

izb_env_load(dirname(__DIR__) . '/.env');
izb_start_session();
