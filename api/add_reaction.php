<?php
session_start();
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db_queries.php';

header('Content-Type: application/json; charset=utf-8');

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

$data = json_decode(file_get_contents('php://input'), true);
$messageId = (int)($data['message_id'] ?? 0);
$reaction  = trim($data['reaction'] ?? '');

if (!$messageId || $reaction === '') {
    http_response_code(400);
    echo json_encode(['error' => 'Не переданы message_id или reaction']);
    exit;
}

// Проверим, что сообщение существует
$stmt = $pdo->prepare("SELECT id FROM messages WHERE id = :id");
$stmt->execute(['id' => $messageId]);
if (!$stmt->fetch()) {
    http_response_code(404);
    echo json_encode(['error' => 'Сообщение не найдено']);
    exit;
}

try {
    $reactions = toggle_reaction($pdo, $messageId, (int)$_SESSION['user_id'], $reaction);
    echo json_encode([
        'success'     => true,
        'message_id'  => $messageId,
        'reactions'   => $reactions,
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Ошибка БД: ' . $e->getMessage()]);
}
