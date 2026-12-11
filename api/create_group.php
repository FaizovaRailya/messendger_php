<?php
ob_start();
session_start();
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db_queries.php';

error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

header('Content-Type: application/json; charset=utf-8');

try {
    if (!isset($_SESSION['user_id'])) {
        throw new Exception('Не авторизован', 401);
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Метод не разрешён', 405);
    }

    // === 1. Название ===
    $title = trim($_POST['title'] ?? '');
    if ($title === '') {
        throw new Exception('Укажите название группы', 400);
    }

    // === 2. Участники ===
    $memberIds = array_map('intval', (array)($_POST['members'] ?? []));
    if (count($memberIds) < 1) {
        throw new Exception('Выберите хотя бы одного участника', 400);
    }

    // === 3. Аватар ===
    $avatarKey = null;

    if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
        $file    = $_FILES['avatar'];
        $maxSize = 5 * 1024 * 1024; // 5 МБ

        if ($file['size'] > $maxSize) {
            throw new Exception('Аватар больше 5 МБ', 400);
        }

        $mime    = mime_content_type($file['tmp_name']);
        $allowed = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

        if (!in_array($mime, $allowed, true)) {
            throw new Exception("Аватар должен быть JPEG/PNG/GIF/WEBP (получено: $mime)", 400);
        }

        $extMap = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/gif'  => 'gif',
            'image/webp' => 'webp',
        ];
        $ext = $extMap[$mime] ?? 'jpg';

        $uploadDir = __DIR__ . '/../uploads/groups/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        // Чистое имя без точки (uniqid('', true) даёт точку — убираем её)
        $uniqueName  = str_replace('.', '', uniqid('', true));
        $filename    = 'grp_' . $uniqueName . '.' . $ext;
        $destination = $uploadDir . $filename;

        if (!move_uploaded_file($file['tmp_name'], $destination)) {
            throw new Exception('Не удалось сохранить аватар на диск', 500);
        }

        $avatarKey = 'uploads/groups/' . $filename;
    }

    // === 4. Создаём группу (ваш блок) ===
    $convId = create_group_conversation(
        $pdo,
        (int)$_SESSION['user_id'],
        $title,
        $memberIds,
        $avatarKey
    );

    // === 5. Проверка: сохранился ли avatar_key ===
    $check = $pdo->prepare("SELECT avatar_key FROM conversations WHERE id = :id");
    $check->execute(['id' => $convId]);
    $savedAvatar = $check->fetchColumn();

    ob_end_clean();
    echo json_encode([
        'success'         => true,
        'conversation_id' => $convId,
        'debug' => [
            'avatar_sent'    => $avatarKey,
            'avatar_in_db'   => $savedAvatar,
            'avatar_matches' => ($avatarKey === $savedAvatar),
        ],
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    ob_end_clean();
    if (isset($destination) && file_exists($destination)) {
        @unlink($destination);
    }
    http_response_code($e->getCode() >= 400 ? $e->getCode() : 500);
    echo json_encode([
        'success' => false,
        'error'   => $e->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
}
