<?php
if (defined('IZBIRAI_UPLOAD_HELPERS_LOADED')) {
    return;
}
define('IZBIRAI_UPLOAD_HELPERS_LOADED', true);

function izb_upload_json_error(string $message, int $code = 400): void {
    if (!headers_sent()) {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode(['success' => false, 'message' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

function izb_require_csrf_json(?string $token): void {
    izb_start_session();
    $sessionToken = $_SESSION['csrf_token'] ?? '';
    if (!$token || !$sessionToken || !hash_equals($sessionToken, $token)) {
        izb_upload_json_error('Невалиден CSRF токен. Презаредете страницата и опитайте отново.', 419);
    }
}

function izb_poll_upload_dir(int $pollId): string {
    return dirname(__DIR__) . '/uploads/poll_' . $pollId;
}

function izb_ensure_poll_upload_dir(int $pollId): string {
    $dir = izb_poll_upload_dir($pollId);
    if (!is_dir($dir) && !mkdir($dir, 0775, true)) {
        throw new RuntimeException('Неуспешно създаване на папка за изображения.');
    }
    if (!is_writable($dir)) {
        throw new RuntimeException('Папката за изображения не е достъпна за запис.');
    }
    return $dir;
}

function izb_safe_upload_basename(string $originalName): string {
    $name = basename($originalName);
    $name = preg_replace('/[^a-zA-Z0-9._-]+/', '-', $name) ?: 'image';
    $name = trim($name, '.-_');
    if ($name === '') $name = 'image';
    return mb_substr($name, 0, 90);
}

function izb_store_uploaded_poll_image(array $file, int $pollId, string $prefix = 'image'): string {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Файлът не беше качен успешно.');
    }

    $tmp = (string)($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        throw new RuntimeException('Невалиден качен файл.');
    }

    $maxBytes = 5 * 1024 * 1024;
    $size = (int)($file['size'] ?? 0);
    if ($size <= 0 || $size > $maxBytes) {
        throw new RuntimeException('Изображението трябва да е до 5 MB.');
    }

    $imageInfo = @getimagesize($tmp);
    if ($imageInfo === false) {
        throw new RuntimeException('Файлът не е валидно изображение.');
    }

    $allowedMimeToExt = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/gif'  => 'gif',
        'image/webp' => 'webp',
    ];

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($tmp) ?: '';
    if (!isset($allowedMimeToExt[$mime])) {
        throw new RuntimeException('Позволени са само JPG, PNG, GIF или WEBP изображения.');
    }

    if (($imageInfo['mime'] ?? '') !== $mime) {
        throw new RuntimeException('Типът на изображението не съвпада със съдържанието на файла.');
    }

    $dir = izb_ensure_poll_upload_dir($pollId);
    $safeOriginal = izb_safe_upload_basename((string)($file['name'] ?? 'image'));
    $ext = $allowedMimeToExt[$mime];
    $filename = sprintf(
        '%s-%s-%s.%s',
        preg_replace('/[^a-zA-Z0-9_-]+/', '-', $prefix) ?: 'image',
        bin2hex(random_bytes(8)),
        pathinfo($safeOriginal, PATHINFO_FILENAME) ?: 'image',
        $ext
    );

    $dest = $dir . '/' . $filename;
    if (!move_uploaded_file($tmp, $dest)) {
        throw new RuntimeException('Неуспешно записване на изображението.');
    }

    @chmod($dest, 0644);
    return '/uploads/poll_' . $pollId . '/' . $filename;
}
