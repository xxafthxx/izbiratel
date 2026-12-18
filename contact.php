<?php

declare(strict_types=1);

require_once __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/app/mail.php';

header('Content-Type: application/json; charset=UTF-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'ok' => false,
        'message' => 'Невалиден метод за заявка.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

function clean_input(?string $value, int $maxLength = 5000): string
{
    $value = trim((string)$value);
    $value = str_replace(["\r\n", "\r"], "\n", $value);
    $value = strip_tags($value);

    if (mb_strlen($value) > $maxLength) {
        $value = mb_substr($value, 0, $maxLength);
    }

    return $value;
}

$name = clean_input($_POST['name'] ?? '', 150);
$company = clean_input($_POST['company'] ?? '', 150);
$email = trim((string)($_POST['email'] ?? ''));
$focus = clean_input($_POST['focus'] ?? '', 200);
$message = clean_input($_POST['message'] ?? '', 5000);

if ($name === '' || $email === '' || $focus === '' || $message === '') {
    http_response_code(422);
    echo json_encode([
        'ok' => false,
        'message' => 'Моля, попълнете всички задължителни полета.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(422);
    echo json_encode([
        'ok' => false,
        'message' => 'Моля, въведете валиден имейл адрес.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$to = trim((string)izb_env('CONTACT_EMAIL', 'info@example.com'));
$subject = 'Ново запитване от izbiratel.bg';


$bodyLines = [
    "Ново запитване от контакт формата на izbiratel.bg",
    '',
    'Име: ' . $name,
    'Компания: ' . ($company !== '' ? $company : 'Не е посочена'),
    'Имейл: ' . $email,
    'С какво можем да помогнем: ' . $focus,
    '',
    'Съобщение:',
    $message,
    '',
    'Изпратено на: ' . date('Y-m-d H:i:s'),
    'IP: ' . ($_SERVER['REMOTE_ADDR'] ?? 'неизвестен'),
];

$body = implode("\n", $bodyLines);

$sent = izb_send_mail($to, $subject, $body, [
    'from_email' => trim((string)izb_env('MAIL_FROM', 'no-reply@example.com')),
    'from_name' => trim((string)izb_env('MAIL_FROM_NAME', 'Izbiratel Website')),
    'reply_to' => $email,
    'content_type' => 'text/plain',
]);

if (!$sent) {
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'message' => 'Възникна проблем при изпращането. Моля, опитайте отново.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

echo json_encode([
    'ok' => true,
    'message' => 'Благодарим! Запитването беше изпратено успешно.'
], JSON_UNESCAPED_UNICODE);
