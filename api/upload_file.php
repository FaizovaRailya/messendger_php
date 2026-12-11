<?php
session_start();
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db_queries.php';

header('Content-Type: application/json; charset=utf-8');

// --- Авторизация ---
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Не авторизован']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Метод не разрешён']);
    exit;
}

// --- Входные данные ---
$conversationId = (int)($_POST['conversation_id'] ?? 0);
$type           = $_POST['type'] ?? '';  // 'image' или 'audio'

if (!$conversationId) {
    http_response_code(400);
    echo json_encode(['error' => 'Не передан conversation_id']);
    exit;
}

if (!in_array($type, ['image', 'audio'], true)) {
    http_response_code(400);
    echo json_encode(['error' => 'Неверный тип файла']);
    exit;
}

if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
    http_response_code(400);
    echo json_encode(['error' => 'Файл не загружен или ошибка загрузки']);
    exit;
}

$file = $_FILES['file'];

// --- Проверка размера (макс. 10 МБ) ---
$maxSize = 10 * 1024 * 1024;
if ($file['size'] > $maxSize) {
    http_response_code(400);
    echo json_encode(['error' => 'Файл слишком большой (макс. 10 МБ)']);
    exit;
}

// --- Проверка MIME ---
$mime = mime_content_type($file['tmp_name']);
$allowedImage = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
$allowedAudio = ['audio/mpeg', 'audio/wav', 'audio/ogg', 'audio/mp4', 'audio/x-wav'];

if ($type === 'image' && !in_array($mime, $allowedImage, true)) {
    http_response_code(400);
    echo json_encode(['error' => "Недопустимый MIME для изображения: $mime"]);
    exit;
}
if ($type === 'audio' && !in_array($mime, $allowedAudio, true)) {
    http_response_code(400);
    echo json_encode(['error' => "Недопустимый MIME для аудио: $mime"]);
    exit;
}

// --- Сохраняем файл ---
$uploadDir = __DIR__ . '/../uploads/';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

$ext         = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
$safeExt     = preg_replace('/[^a-z0-9]/', '', $ext) ?: 'bin';
$uniqueName  = uniqid('file_', true) . '.' . $safeExt;
$destination = $uploadDir . $uniqueName;

if (!move_uploaded_file($file['tmp_name'], $destination)) {
    http_response_code(500);
    echo json_encode(['error' => 'Не удалось сохранить файл на диск']);
    exit;
}

// --- Пишем в БД ---
$storageKey  = 'uploads/' . $uniqueName;
$messageType = $type === 'image' ? 'media' : 'audio';
$clientMsgId = uniqid('file_', true);

try {
    $msgId = send_file_message(
        $pdo,
        $conversationId,
        (int)$_SESSION['user_id'],
        $messageType,
        $storageKey,
        $mime,
        (int)$file['size'],
        $clientMsgId
    );

    echo json_encode([
        'success'     => true,
        'message_id'  => $msgId,
        'type'        => $type,
        'storage_key' => $storageKey,
        'mime_type'   => $mime,
    ]);
} catch (Exception $e) {
    // Если БД упала — удалим уже сохранённый файл
    @unlink($destination);
    http_response_code(500);
    echo json_encode(['error' => 'Ошибка БД: ' . $e->getMessage()]);
}
