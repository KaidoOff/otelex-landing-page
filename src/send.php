<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Используйте метод POST'], JSON_UNESCAPED_UNICODE);
    exit;
}


$to = getenv('MAIL_TO') ?: 'reloadanta@yandex.ru';

function cleanText($value): string
{
    if (!is_scalar($value)) {
        return '';
    }

    $value = trim((string) $value);
    $value = str_replace(["\r", "\n", "\0"], ' ', $value);
    return mb_substr($value, 0, 5000);
}

function fieldLabel(string $field): string
{
    $labels = [
        'name' => 'Имя',
        'fullname' => 'ФИО',
        'phone' => 'Телефон',
        'tel' => 'Телефон',
        'email' => 'E-mail',
        'contact' => 'Предпочитаемый способ связи',
        'message' => 'Сообщение',
        'comment' => 'Комментарий',
        'company' => 'Компания',
        'hotel' => 'Название отеля',
        'city' => 'Город',
        'privacy' => 'Согласие на обработку данных',
        'agreement' => 'Согласие',
        'form_name' => 'Форма',
        'form_title' => 'Форма',
        'form' => 'Форма',
        'page' => 'Страница',
        'source' => 'Источник заявки',
        'utm_source' => 'UTM source',
        'utm_medium' => 'UTM medium',
        'utm_campaign' => 'UTM campaign',
    ];

    $field = strtolower(trim($field));
    if (isset($labels[$field])) {
        return $labels[$field];
    }

    $field = str_replace(['-', '_'], ' ', $field);
    $field = preg_replace('/\s+/', ' ', $field);
    return mb_convert_case(trim($field), MB_CASE_TITLE, 'UTF-8');
}

function formatValue(string $field, $value): string
{
    if (is_array($value)) {
        $values = [];
        foreach ($value as $item) {
            $item = cleanText($item);
            if ($item !== '') {
                $values[] = $item;
            }
        }
        $value = implode(', ', $values);
    } else {
        $value = cleanText($value);
    }

    $field = strtolower($field);
    if ($field === 'privacy' || $field === 'agreement') {
        return in_array(strtolower($value), ['1', 'on', 'yes', 'true', 'да'], true) ? 'Да' : 'Нет';
    }

    if ($field === 'contact') {
        $contacts = [
            'whatsapp' => 'WhatsApp',
            'telegram' => 'Telegram',
            'phone' => 'По телефону',
        ];
        $key = strtolower($value);
        return $contacts[$key] ?? $value;
    }

    return $value;
}

function encodeSubject(string $subject): string
{
    $subject = str_replace(["\r", "\n", "\0"], ' ', trim($subject));
    return '=?UTF-8?B?' . base64_encode($subject) . '?=';
}

// Простая защита от ботов для будущих форм.
foreach (['honeypot', 'website', 'url'] as $honeypotField) {
    if (array_key_exists($honeypotField, $_POST) && cleanText($_POST[$honeypotField]) !== '') {
        echo json_encode(['success' => false, 'message' => 'Заявка отклонена'], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

$formName = '';
foreach (['form_name', 'form_title', 'form', 'subject'] as $field) {
    if (!empty($_POST[$field])) {
        $formName = cleanText($_POST[$field]);
        break;
    }
}

$formTitles = [
    'modal-form' => 'Бесплатная консультация',
    'consultation' => 'Бесплатная консультация',
    'callback' => 'Заказ обратного звонка',
    'contact' => 'Контактная форма',
    'booking' => 'Расчёт бронирований',
    'forecast' => 'Прогноз бронирований',
];

if ($formName !== '' && isset($formTitles[strtolower($formName)])) {
    $formName = $formTitles[strtolower($formName)];
}

if ($formName === '' && array_key_exists('phone', $_POST)) {
    $formName = 'Бесплатная консультация';
}

$subjectText = $formName !== ''
    ? 'Новая заявка — ' . $formName
    : 'Новая заявка с сайта';

if (array_key_exists('privacy', $_POST)) {
    $privacy = formatValue('privacy', $_POST['privacy']);
    if ($privacy !== 'Да') {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'Необходимо согласие на обработку данных'], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

if (array_key_exists('agreement', $_POST)) {
    $agreement = formatValue('agreement', $_POST['agreement']);
    if ($agreement !== 'Да') {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'Необходимо подтвердить согласие'], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

$formRows = [];
$excludedFields = ['_token', 'csrf', 'csrf_token', 'honeypot', 'website', 'url'];

foreach ($_POST as $field => $value) {
    $field = cleanText((string) $field);
    if ($field === '' || in_array(strtolower($field), $excludedFields, true)) {
        continue;
    }

    $formatted = formatValue($field, $value);
    if ($formatted === '') {
        continue;
    }

    $formRows[] = fieldLabel($field) . ': ' . $formatted;
}

if (!empty($_FILES) && is_array($_FILES)) {
    foreach ($_FILES as $field => $fileInfo) {
        if (!isset($fileInfo['name']) || $fileInfo['name'] === '') {
            continue;
        }

        $names = is_array($fileInfo['name']) ? $fileInfo['name'] : [$fileInfo['name']];
        foreach ($names as $name) {
            $name = cleanText((string) $name);
            if ($name !== '') {
                $formRows[] = fieldLabel(cleanText((string) $field)) . ': ' . $name;
            }
        }
    }
}

if (empty($formRows)) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Форма не содержит заполненных данных'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    date_default_timezone_set('Europe/Moscow');
} catch (Throwable $exception) {
    // Используется системный часовой пояс.
}

$messageLines = [
    'НОВАЯ ЗАЯВКА С САЙТА',
    '=====================',
    '',
    'Форма: ' . ($formName !== '' ? $formName : 'Не указана'),
    'Дата: ' . date('d.m.Y H:i:s'),
];

if (!empty($_SERVER['HTTP_REFERER'])) {
    $messageLines[] = 'Страница отправки: ' . cleanText((string) $_SERVER['HTTP_REFERER']);
}

$messageLines[] = '';
$messageLines = array_merge($messageLines, $formRows);
$message = implode("\r\n", $messageLines) . "\r\n";

$host = preg_replace('/[^a-z0-9.-]/i', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
if ($host === '') {
    $host = 'localhost';
}

$headers = [];
$headers[] = 'MIME-Version: 1.0';
$headers[] = 'Content-Type: text/plain; charset=UTF-8';
$headers[] = 'Content-Transfer-Encoding: 8bit';
$headers[] = 'From: Сайт Otelex <noreply@' . $host . '>';

foreach (['email', 'mail'] as $emailField) {
    if (!empty($_POST[$emailField])) {
        $replyTo = cleanText($_POST[$emailField]);
        if (filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
            $headers[] = 'Reply-To: ' . $replyTo;
        }
        break;
    }
}

$sent = @mail($to, encodeSubject($subjectText), $message, implode("\r\n", $headers));

if ($sent) {
    echo json_encode(['success' => true, 'message' => 'Заявка успешно отправлена'], JSON_UNESCAPED_UNICODE);
} else {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Не удалось отправить письмо'], JSON_UNESCAPED_UNICODE);
}
