<?php
// includes/db_queries.php

/**
 * А. Список чатов пользователя
 */
function get_user_chats(PDO $pdo, int $userId): array
{
    $sql = "
        SELECT 
            c.id AS conversation_id,
            c.type,
            c.last_message_at,
            cp.last_read_message_id,
            peer_u.id AS peer_id,
            peer_u.username AS peer_name,
            peer_u.is_online AS peer_is_online,
            lm.text_content   AS last_message_text,
            lm.sender_id      AS last_message_sender_id,
            lm.is_deleted     AS last_message_is_deleted
        FROM conversations c
        JOIN conversation_participants cp 
            ON c.id = cp.conversation_id AND cp.user_id = :user_id_1
        JOIN conversation_participants peer_cp 
            ON c.id = peer_cp.conversation_id AND peer_cp.user_id != :user_id_2
        JOIN users peer_u 
            ON peer_cp.user_id = peer_u.id
        LEFT JOIN messages lm ON lm.id = (
            SELECT m.id FROM messages m
            WHERE m.conversation_id = c.id
            ORDER BY m.created_at DESC
            LIMIT 1
        )
        ORDER BY c.last_message_at DESC
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        'user_id_1' => $userId,
        'user_id_2' => $userId,
    ]);
    return $stmt->fetchAll();
}

/**
 * Б. История сообщений чата (пагинация: последние 50)
 */
function get_chat_messages(PDO $pdo, int $conversationId, ?int $beforeMessageId = null, int $limit = 50): array
{
    $sql = "
        SELECT 
            m.id, m.sender_id, m.type, m.text_content, 
            m.reply_to_message_id, m.is_deleted, m.created_at, m.client_msg_id,
            u.username AS sender_name
        FROM messages m
        JOIN users u ON m.sender_id = u.id
        WHERE m.conversation_id = :conv_id
    ";

    $params = ['conv_id' => $conversationId];

    if ($beforeMessageId !== null) {
        $sql .= " AND m.id < :before_id";
        $params['before_id'] = $beforeMessageId;
    }

    $sql .= " ORDER BY m.created_at DESC LIMIT :limit";

    $stmt = $pdo->prepare($sql);
    // LIMIT нельзя биндить как строку, поэтому приводим к int
    $stmt->bindValue(':conv_id', $conversationId, PDO::PARAM_INT);
    if ($beforeMessageId !== null) {
        $stmt->bindValue(':before_id', $beforeMessageId, PDO::PARAM_INT);
    }
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->execute();

    return array_reverse($stmt->fetchAll()); // Возвращаем в хронологическом порядке
}

/**
 * Б2. Вложения к пачке сообщений (по ID)
 */
function get_attachments_for_messages(PDO $pdo, array $messageIds): array
{
    if (empty($messageIds)) return [];

    // Создаем плейсхолдеры ?,?,?,...
    $placeholders = implode(',', array_fill(0, count($messageIds), '?'));

    $sql = "SELECT id, message_id, file_type, storage_key, mime_type, file_size 
            FROM attachments 
            WHERE message_id IN ($placeholders)";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($messageIds);
    return $stmt->fetchAll();
}

/**
 * В. Медиа по чату (все изображения и видео)
 */
function get_chat_media(PDO $pdo, int $conversationId, int $limit = 9): array
{
    $sql = "
        SELECT a.id, a.storage_key, a.mime_type, a.created_at
        FROM attachments a
        JOIN messages m ON a.message_id = m.id
        WHERE m.conversation_id = :conv_id 
          AND m.is_deleted = 0
          AND a.file_type IN ('image', 'video')
        ORDER BY a.created_at DESC
        LIMIT :limit
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(':conv_id', $conversationId, PDO::PARAM_INT);
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

/**
 * Г. Аудио по чату (последние 4)
 */
function get_chat_audio(PDO $pdo, int $conversationId, int $limit = 4): array
{
    $sql = "
        SELECT a.id, a.storage_key, a.mime_type, a.created_at
        FROM attachments a
        JOIN messages m ON a.message_id = m.id
        WHERE m.conversation_id = :conv_id 
          AND m.is_deleted = 0
          AND a.file_type = 'audio'
        ORDER BY a.created_at DESC
        LIMIT :limit
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(':conv_id', $conversationId, PDO::PARAM_INT);
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

/**
 * Д. Подсчет непрочитанных сообщений
 */
function count_unread_messages(PDO $pdo, int $conversationId, int $userId): int
{
    $sql = "
        SELECT COUNT(m.id) AS unread_count
        FROM messages m
        JOIN conversation_participants cp ON m.conversation_id = cp.conversation_id
        WHERE m.conversation_id = :conv_id 
          AND cp.user_id = :user_id_1
          AND m.sender_id != :user_id_2
          AND m.is_deleted = 0
          AND (cp.last_read_message_id IS NULL OR m.id > cp.last_read_message_id)
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        'conv_id'   => $conversationId,
        'user_id_1' => $userId,
        'user_id_2' => $userId,
    ]);
    return (int) $stmt->fetchColumn();
}

/**
 * Отправка сообщения (INSERT)
 */
function send_message(PDO $pdo, int $conversationId, int $senderId, string $type, ?string $text, string $clientMsgId): int
{
    $sql = "
        INSERT INTO messages (conversation_id, sender_id, type, text_content, client_msg_id)
        VALUES (:conv_id, :sender_id, :type, :text, :client_msg_id)
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        'conv_id'      => $conversationId,
        'sender_id'    => $senderId,
        'type'         => $type,
        'text'         => $text,
        'client_msg_id' => $clientMsgId,
    ]);
    return (int) $pdo->lastInsertId();
}

/**
 * Считает ВСЕ непрочитанные сообщения пользователя
 * (по всем его чатам сразу)
 */
function count_total_unread(PDO $pdo, int $userId): int
{
    $sql = "
        SELECT COUNT(m.id) AS total_unread
        FROM messages m
        JOIN conversation_participants cp 
            ON m.conversation_id = cp.conversation_id 
            AND cp.user_id = :user_id_1
        WHERE m.sender_id != :user_id_2
          AND m.is_deleted = 0
          AND (cp.last_read_message_id IS NULL OR m.id > cp.last_read_message_id)
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        'user_id_1' => $userId,
        'user_id_2' => $userId,
    ]);
    return (int) $stmt->fetchColumn();
}

/**
 * Помечает чат прочитанным: ставит last_read_message_id = MAX(id) в чате
 */
function mark_conversation_as_read(PDO $pdo, int $conversationId, int $userId): void
{
    $sql = "
        UPDATE conversation_participants
        SET last_read_message_id = (
            SELECT MAX(id) FROM messages WHERE conversation_id = :conv_id_sub
        )
        WHERE conversation_id = :conv_id
          AND user_id = :user_id
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        'conv_id_sub' => $conversationId,
        'conv_id'     => $conversationId,
        'user_id'     => $userId,
    ]);
}

/**
 * Отправка сообщения с файлом (транзакционно: сообщение + вложение)
 */
function send_file_message(
    PDO $pdo,
    int $conversationId,
    int $senderId,
    string $messageType,        // 'media' или 'audio'
    string $storageKey,
    string $mimeType,
    int $fileSize,
    string $clientMsgId
): int {
    $pdo->beginTransaction();
    try {
        // 1. Создаём само сообщение
        $msgId = send_message($pdo, $conversationId, $senderId, $messageType, null, $clientMsgId);

        // 2. Определяем file_type для таблицы attachments
        if (str_starts_with($mimeType, 'image/')) {
            $fileType = 'image';
        } elseif (str_starts_with($mimeType, 'audio/')) {
            $fileType = 'audio';
        } elseif (str_starts_with($mimeType, 'video/')) {
            $fileType = 'video';
        } else {
            $fileType = 'image'; // fallback
        }

        // 3. Создаём вложение
        $stmt = $pdo->prepare("
            INSERT INTO attachments (message_id, file_type, storage_key, mime_type, file_size)
            VALUES (:msg_id, :file_type, :storage_key, :mime_type, :file_size)
        ");
        $stmt->execute([
            'msg_id'      => $msgId,
            'file_type'   => $fileType,
            'storage_key' => $storageKey,
            'mime_type'   => $mimeType,
            'file_size'   => $fileSize,
        ]);

        $pdo->commit();
        return $msgId;
    } catch (Exception $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/**
 * Ставит/меняет/убирает реакцию пользователя на сообщение.
 * Возвращает финальное состояние реакций у сообщения.
 */
function toggle_reaction(PDO $pdo, int $messageId, int $userId, string $reaction): array
{
    // Проверим, есть ли уже реакция этого юзера
    $stmt = $pdo->prepare("
        SELECT reaction FROM message_reactions 
        WHERE message_id = :msg AND user_id = :user
    ");
    $stmt->execute(['msg' => $messageId, 'user' => $userId]);
    $existing = $stmt->fetchColumn();

    if ($existing === $reaction) {
        // Та же реакция → удаляем (toggle off)
        $stmt = $pdo->prepare("
            DELETE FROM message_reactions 
            WHERE message_id = :msg AND user_id = :user
        ");
        $stmt->execute(['msg' => $messageId, 'user' => $userId]);
    } else {
        // Новая или замена → INSERT ... ON DUPLICATE KEY UPDATE
        $stmt = $pdo->prepare("
            INSERT INTO message_reactions (message_id, user_id, reaction)
            VALUES (:msg, :user, :reaction)
            ON DUPLICATE KEY UPDATE reaction = VALUES(reaction), created_at = NOW()
        ");
        $stmt->execute([
            'msg'      => $messageId,
            'user'     => $userId,
            'reaction' => $reaction,
        ]);
    }

    return get_reactions_for_message($pdo, $messageId, $userId);
}

/**
 * Возвращает реакции одного сообщения:
 * ['👍' => ['count' => 2, 'is_own' => true], '❤️' => ['count' => 1, 'is_own' => false]]
 */
function get_reactions_for_message(PDO $pdo, int $messageId, int $currentUserId): array
{
    $stmt = $pdo->prepare("
        SELECT reaction, user_id 
        FROM message_reactions 
        WHERE message_id = :msg
    ");
    $stmt->execute(['msg' => $messageId]);
    $rows = $stmt->fetchAll();

    $result = [];
    foreach ($rows as $r) {
        $emoji = $r['reaction'];
        if (!isset($result[$emoji])) {
            $result[$emoji] = ['count' => 0, 'is_own' => false];
        }
        $result[$emoji]['count']++;
        if ((int)$r['user_id'] === $currentUserId) {
            $result[$emoji]['is_own'] = true;
        }
    }
    return $result;
}

/**
 * Реакции сразу для пачки сообщений (для загрузки чата).
 * Возвращает: [message_id => ['👍' => [...], ...]]
 */
function get_reactions_for_messages(PDO $pdo, array $messageIds, int $currentUserId): array
{
    if (empty($messageIds)) return [];

    $placeholders = implode(',', array_fill(0, count($messageIds), '?'));
    $sql = "SELECT message_id, reaction, user_id 
            FROM message_reactions 
            WHERE message_id IN ($placeholders)";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($messageIds);
    $rows = $stmt->fetchAll();

    $result = [];
    foreach ($rows as $r) {
        $mid   = (int)$r['message_id'];
        $emoji = $r['reaction'];
        if (!isset($result[$mid][$emoji])) {
            $result[$mid][$emoji] = ['count' => 0, 'is_own' => false];
        }
        $result[$mid][$emoji]['count']++;
        if ((int)$r['user_id'] === $currentUserId) {
            $result[$mid][$emoji]['is_own'] = true;
        }
    }
    return $result;
}
