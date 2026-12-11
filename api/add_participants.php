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
$conversationId = (int)($data['conversation_id'] ?? 0);
$userIds = array_map('intval', (array)($data['user_ids'] ?? []));

if (!$conversationId || empty($userIds)) {
    http_response_code(400);
    echo json_encode(['error' => 'Не переданы conversation_id или user_ids']);
    exit;
}

try {
    $added = add_participants_to_conversation(
        $pdo,
        $conversationId,
        $userIds,
        (int)$_SESSION['user_id']
    );

    if (empty($added)) {
        echo json_encode([
            'success' => false,
            'error'   => 'Выбранные пользователи уже в группе',
        ]);
        exit;
    }

    echo json_encode([
        'success' => true,
        'added'   => $added,
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
