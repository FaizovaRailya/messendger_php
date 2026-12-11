<?php
session_start();
require_once '../config.php';
require_once '../includes/db_queries.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Не авторизован']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);

$convId     = (int) ($data['conversation_id'] ?? 0);
$text       = trim($data['text'] ?? '');
$clientMsgId = $data['client_msg_id'] ?? uniqid('msg_', true);

if (!$convId || $text === '') {
    http_response_code(400);
    echo json_encode(['error' => 'Нет данных']);
    exit;
}

try {
    $msgId = send_message($pdo, $convId, (int)$_SESSION['user_id'], 'text', $text, $clientMsgId);
    echo json_encode(['success' => true, 'message_id' => $msgId, 'client_msg_id' => $clientMsgId]);
} catch (PDOException $e) {
    // Ловим ошибку дубликата (идемпотентность)
    if ($e->getCode() == 23000) {
        echo json_encode(['success' => true, 'duplicate' => true]);
    } else {
        http_response_code(500);
        echo json_encode(['error' => $e->getMessage()]);
    }
}

// После проверки авторизации добавьте:
$stmt = $pdo->prepare("
    SELECT 1 FROM conversation_participants 
    WHERE conversation_id = :conv AND user_id = :user
");
$stmt->execute(['conv' => $convId, 'user' => (int)$_SESSION['user_id']]);
if (!$stmt->fetch()) {
    http_response_code(403);
    echo json_encode(['error' => 'Вы не участник этого чата']);
    exit;
}
