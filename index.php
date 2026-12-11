<?php
session_start();
require_once 'config.php';
require_once 'includes/db_queries.php';



// ===== ОБРАБОТКА ВХОДА =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login_user'])) {
    $loginId = (int) $_POST['login_user'];
    // Проверяем, что такой пользователь существует
    $stmt = $pdo->prepare("SELECT id FROM users WHERE id = :id");
    $stmt->execute(['id' => $loginId]);
    if ($stmt->fetch()) {
        $_SESSION['user_id'] = $loginId;
    }
    header('Location: index.php');
    exit;
}

// ===== ОБРАБОТКА ВЫХОДА =====
if (isset($_GET['action']) && $_GET['action'] === 'logout') {
    // Перед уничтожением сессии — ставим offline
    if (isset($_SESSION['user_id'])) {
        $stmt = $pdo->prepare("UPDATE users SET is_online = 0 WHERE id = :id");
        $stmt->execute(['id' => (int) $_SESSION['user_id']]);
    }
    session_destroy();
    header('Location: index.php');
    exit;
}

// ===== ПОЛУЧАЕМ ТЕКУЩЕГО ПОЛЬЗОВАТЕЛЯ =====
$currentUser = null;
if (isset($_SESSION['user_id'])) {
    // Пока сессия активна — пользователь "в сети"
    $stmt = $pdo->prepare("UPDATE users SET is_online = 1 WHERE id = :id");
    $stmt->execute(['id' => (int) $_SESSION['user_id']]);

    // Теперь читаем уже обновлённые данные
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = :id");
    $stmt->execute(['id' => (int) $_SESSION['user_id']]);
    $currentUser = $stmt->fetch();

    if (!$currentUser) {
        session_destroy();
        header('Location: index.php');
        exit;
    }
}

// ===== СПИСОК ВСЕХ ПОЛЬЗОВАТЕЛЕЙ (для экрана логина) =====
$allUsers = $pdo->query("SELECT id, username FROM users ORDER BY id")->fetchAll();

// ===== КАРТА АВАТАРОВ (image-пути соответствуют файлам в /images) =====
$userAvatarMap = [
    1 => 'images/томас.jpg',
    2 => 'images/кира.jpg',
    3 => 'images/андре.jpg',
    4 => 'images/кенни.jpg',
    5 => 'images/ролан.jpg',
    6 => 'images/сандра.jpg',
];

// ===== СПИСОК ЧАТОВ И АКТИВНЫЙ ЧАТ =====
$chats = [];
$activeChatId = null;
$messages = [];
$last_media = [];
$last_audio = [];
$all_media = [];
$all_audio = [];
$attachmentsByMessage = [];
$peerName = 'Выберите чат';
$peerAvatar = 'images/андре.jpg';

if ($currentUser) {
    $chats = get_user_chats($pdo, (int) $currentUser['id']);
    // Активный чат — ТОЛЬКО если явно передан ?chat_id
    $activeChatId = isset($_GET['chat_id']) ? (int) $_GET['chat_id'] : null;
    // Мобильная версия показывает чат, только если пользователь явно выбрал собеседника
    $showChatOnMobile = isset($_GET['chat_id']);
    // Если пользователь открыл чат — помечаем его прочитанным
    if ($activeChatId && $currentUser) {
        mark_conversation_as_read($pdo, $activeChatId, (int)$currentUser['id']);
    }
    // Считаем общее количество непрочитанных (ПОСЛЕ пометки прочитанным!)
    $totalUnread = $currentUser ? count_total_unread($pdo, (int)$currentUser['id']) : 0;

    if ($activeChatId) {
        $messages     = get_chat_messages($pdo, $activeChatId, null, 50);
        // Реакции ко всем сообщениям одним запросом
        $reactionsByMessage = [];
        if (!empty($messages)) {
            $reactionsByMessage = get_reactions_for_messages(
                $pdo,
                array_column($messages, 'id'),
                (int)$currentUser['id']
            );
        }
        $last_media   = get_chat_media($pdo, $activeChatId, 9);
        $last_audio   = get_chat_audio($pdo, $activeChatId, 4);
        $all_media    = get_chat_media($pdo, $activeChatId, 9999);
        $all_audio    = get_chat_audio($pdo, $activeChatId, 9999);

        // Вложения ко всем сообщениям одним запросом
        if (!empty($messages)) {
            $msgIds = array_column($messages, 'id');
            $allAttachments = get_attachments_for_messages($pdo, $msgIds);
            foreach ($allAttachments as $att) {
                $attachmentsByMessage[$att['message_id']][] = $att;
            }
        }

        // Имя собеседника для шапки
        foreach ($chats as $chat) {
            if ($chat['conversation_id'] == $activeChatId) {
                $peerName = $chat['peer_name'];
                $peerAvatar = $userAvatarMap[$chat['peer_id'] ?? 0] ?? 'images/андре.jpg';
                break;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ru">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" type="text/css" href="style.css">
    <title>Мессенджер</title>
</head>

<body data-theme="default">

    <!-- ===== ЭКРАН ВХОДА ===== -->
    <?php if (!isset($_SESSION['user_id'])): ?>
        <div class="login-overlay">
            <div class="login-box">
                <h2>Выберите аккаунт</h2>
                <form method="POST" action="index.php">
                    <select name="login_user" required>
                        <option value="" disabled selected>-- Выберите имя --</option>
                        <?php foreach ($allUsers as $user): ?>
                            <option value="<?= $user['id'] ?>"><?= htmlspecialchars($user['username']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit">Войти</button>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <!-- ===== ГЛАВНЫЙ КОНТЕЙНЕР ===== -->
    <div class="messenger-app <?= $showChatOnMobile ? 'show-chat' : '' ?>">

        <!-- ЛЕВАЯ КОЛОНКА -->
        <aside class="sidebar-left" aria-label="Боковая панель навигации">
            <nav class="icon-bar" aria-label="Главное меню">
                <div class="icon-menu">
                    <a href="#">
                        <a href="#">
                            <?php if ($totalUnread > 0): ?>
                                <p class="badge"><?= $totalUnread > 99 ? '99+' : $totalUnread ?></p>
                            <?php endif; ?>
                            <img src="images/Chat.png" alt="чат">
                        </a>
                    </a>
                    <a href="#"><img src="images/Unread messages.png" alt="папки"></a>
                    <a href="#"><img src="images/PS Controller.png" alt="игры"></a>
                    <a href="#"><img src="images/Portable Speaker.png" alt="динамик"></a>
                    <a href="#"><img src="images/Documents.png" alt="файлы"></a>
                </div>
                <div class="dropdown">
                    <button id="dropdownBtn" class="dropdown-btn"><img src="images/More.png" alt="троеточие"></button>
                    <div id="dropdownMenu" class="dropdown-menu">
                        <a href="#" class="dropdown-item" data-value="action1">Детали чата</a>
                        <a href="index.php?action=logout" class="dropdown-item" data-value="action2">Выход</a>
                    </div>
                </div>
            </nav>

            <div class="chat-sidebar-content">
                <div class="user-profile">
                    <?php if ($currentUser): ?>
                        <img src="<?= $userAvatarMap[$currentUser['id']] ?? 'images/томас.jpg' ?>" alt="Аватар" class="avatar-h">
                        <div class="user-profile-info">
                            <h2><?= htmlspecialchars($currentUser['username']) ?></h2>
                            <span class="status-h <?= $currentUser['is_online'] ? 'status-online' : '' ?>"></span>
                            <span><?= $currentUser['is_online'] ? 'online' : 'offline' ?></span>
                        </div>
                    <?php endif; ?>
                </div>

                <nav class="list" aria-label="Список диалогов">
                    <ul class="chat-list">
                        <?php foreach ($chats as $chat): ?>
                            <li class="chat-item <?= $chat['conversation_id'] == $activeChatId ? 'active' : '' ?>">
                                <a href="?chat_id=<?= $chat['conversation_id'] ?>" style="display:flex; align-items:center; gap:12px; width:100%; text-decoration:none; color:inherit;">
                                    <img src="<?= $userAvatarMap[$chat['peer_id'] ?? 0] ?? 'images/андре.jpg' ?>" alt="<?= htmlspecialchars($chat['peer_name']) ?>" class="avatar">
                                    <span class="status <?= $chat['peer_is_online'] ? 'status-online' : '' ?>"></span>
                                    <div class="chat-info">
                                        <h3><?= htmlspecialchars($chat['peer_name']) ?></h3>
                                        <p>
                                            <?php
                                            // Превью последнего сообщения
                                            if (empty($chat['last_message_text']) && empty($chat['last_message_sender_id'])) {
                                                echo 'Нет сообщений';
                                            } elseif ($chat['last_message_is_deleted']) {
                                                echo '<i>Сообщение удалено</i>';
                                            } else {
                                                echo htmlspecialchars($chat['last_message_text'] ?? '');
                                            }
                                            ?>
                                        </p>
                                    </div>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </nav>
            </div>
        </aside>

        <!-- ЦЕНТРАЛЬНАЯ КОЛОНКА -->
        <main class="chat-main">
            <header class="chat-header">
                <button class="back-btn" id="backBtn">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M15 18l-6-6 6-6" />
                    </svg>
                </button>

                <div class="chat-header-avatar">
                    <?php if ($activeChatId): ?>
                        <img src="<?= $peerAvatar ?>" alt="<?= htmlspecialchars($peerName) ?>">
                        <h1><?= htmlspecialchars($peerName) ?></h1>
                    <?php endif; ?>
                </div>
                <div class="chat-controls">
                    <img src="images/Video Call.png" alt="Видио">
                    <img src="images/Ringer Volume.png" alt="Звонок">
                    <img src="images/Gallery.png" alt="Галерея">
                    <img src="images/Files.png" alt="Файл">
                </div>
                <div class="group-avatars">
                    <img src="images/кенни.jpg" alt="аватар участника">
                    <img src="images/андре.jpg" alt="аватар участника">
                    <span>+8</span>
                </div>
            </header>

            <div class="message-feed" aria-live="polite" id="messageFeed">
                <?php foreach ($messages as $msg): ?>
                    <div class="message <?= $msg['sender_id'] == $currentUser['id'] ? 'outgoing' : 'incoming' ?>" data-id="<?= $msg['id'] ?>">
                        <img src="<?= $userAvatarMap[$msg['sender_id']] ?? 'images/андре.jpg' ?>" alt="аватар">
                        <p><?= $msg['is_deleted'] ? '<i>Сообщение удалено</i>' : htmlspecialchars($msg['text_content']) ?></p>

                        <?php if (!empty($attachmentsByMessage[$msg['id']])): ?>
                            <?php foreach ($attachmentsByMessage[$msg['id']] as $att): ?>
                                <?php if ($att['file_type'] === 'image'): ?>
                                    <img src="<?= htmlspecialchars($att['storage_key']) ?>" alt="медиа" style="position:static; display:block; max-width:200px; margin-top:8px; border-radius:10px;">
                                <?php elseif ($att['file_type'] === 'audio'): ?>
                                    <audio controls src="<?= htmlspecialchars($att['storage_key']) ?>" style="display:block; margin-top:8px; max-width:250px;"></audio>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        <?php endif; ?>

                        <div class="message-reaction">
                            <?php foreach ($reactionsByMessage[$msg['id']] ?? [] as $emoji => $data): ?>
                                <span class="reaction <?= $data['is_own'] ? 'own' : '' ?>"
                                    data-emoji="<?= htmlspecialchars($emoji) ?>">
                                    <?= htmlspecialchars($emoji) ?><?= $data['count'] > 1 ? ' ' . $data['count'] : '' ?>
                                </span>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>

                <?php if (empty($messages)): ?>
                    <p style="text-align:center; color:#999;">Здесь пока нет сообщений</p>
                <?php endif; ?>
            </div>

            <footer class="message-input-area">
                <?php if ($activeChatId): ?>
                    <form id="messageForm" class="input-form" method="post" onsubmit="return false;">
                        <input type="hidden" name="conversation_id" value="<?= $activeChatId ?>">
                        <input type="text" name="text" placeholder="Написать..." aria-label="Текст сообщения" required autocomplete="off">
                        <button type="submit" aria-label="Отправить"><img src="images/Sent.png" alt="отправить"></button>
                    </form>

                    <div class="attach-wrapper">
                        <button class="Paperclip" type="button" id="attachBtn" aria-label="Прикрепить файл">
                            <img src="images/Paperclip.png" alt="скрепка">
                        </button>
                        <div class="attach-menu" id="attachMenu">
                            <button type="button" class="attach-item" data-type="image">
                                <span class="attach-icon">📷</span> Фото
                            </button>
                            <button type="button" class="attach-item" data-type="audio">
                                <span class="attach-icon">🎵</span> Аудио
                            </button>
                        </div>
                        <input type="file" id="fileInput" hidden>
                    </div>
                <?php endif; ?>
            </footer>
        </main>

        <!-- ПРАВАЯ КОЛОНКА (Детали чата) - скрыта по умолчанию -->
        <aside class="sidebar-right" id="chatDetails">
            <header class="details-header">
                <h2>Детали чата</h2>
                <button id="closeDetailsBtn" aria-label="Закрыть панель">X</button>
            </header>

            <?php if (!empty($last_media)): ?>
                <section class="chat-media">
                    <a href="#" id="media-title">Медиа</a>
                    <div class="media-grid">
                        <?php foreach ($last_media as $m): ?>
                            <img src="<?= htmlspecialchars($m['storage_key']) ?>" alt="медиа">
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>

            <?php if (!empty($last_audio)): ?>
                <section class="chat-audio">
                    <a href="#" id="audio-title">Аудио</a>
                    <ul class="audio-list">
                        <?php foreach ($last_audio as $a): ?>
                            <li>
                                <button type="button" class="audio-play-btn"></button>
                                <span class="audio-name" title="<?= htmlspecialchars(basename($a['storage_key'])) ?>">
                                    <?= htmlspecialchars(basename($a['storage_key'], '.mp3')) ?>
                                </span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php endif; ?>

            <section class="setting-group">
                <h3 id="settings-title">Настройки чата</h3>
                <div class="theme-selector">
                    <p>Сменить тему:</p>
                    <div class="theme-buttons">
                        <button class="color-circle default-theme" data-theme="default" type="button" aria-label="Стандартная тема"></button>
                        <button class="color-circle dark" data-theme="dark" type="button" aria-label="Тёмная тема"></button>
                        <button class="color-circle blue" data-theme="blue" type="button" aria-label="Голубая тема"></button>
                        <button class="color-circle peach" data-theme="peach" type="button" aria-label="Персиковая тема"></button>
                    </div>
                </div>

                <div class="notification">
                    <p>Убрать уведомления:</p>
                    <div class="notification-buttons">
                        <div>
                            <button type="button">1 час</button>
                            <button type="button">1 неделя</button>
                        </div>
                        <div>
                            <button type="button">1 год</button>
                            <button type="button">Навсегда</button>
                        </div>
                    </div>
                </div>
            </section>
        </aside>
    </div>

    <!-- Всплывающее окно с реакциями -->
    <div id="reaction-picker" class="reaction-picker">
        <span class="emoji" data-emoji="👍">👍</span>
        <span class="emoji" data-emoji="❤️">❤️</span>
        <span class="emoji" data-emoji="😂">😂</span>
        <span class="emoji" data-emoji="🔥">🔥</span>
        <span class="emoji" data-emoji="👌">👌</span>
    </div>

    <!-- МОДАЛЬНОЕ ОКНО: ВСЕ МЕДИА -->
    <div id="media-modal" class="modal">
        <div class="modal-content">
            <span class="close-modal" id="closeMediaModal">&times;</span>
            <h2>Все медиафайлы</h2>
            <div class="modal-media-grid">
                <?php foreach ($all_media as $m): ?>
                    <img src="<?= htmlspecialchars($m['storage_key']) ?>" alt="медиа">
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- МОДАЛЬНОЕ ОКНО: ВСЕ АУДИО -->
    <div id="audio-modal" class="modal">
        <div class="modal-content">
            <span class="close-modal" id="closeAudioModal">&times;</span>
            <h2>Все аудиофайлы</h2>
            <ul class="modal-audio-list">
                <?php foreach ($all_audio as $a): ?>
                    <li><button></button><?= htmlspecialchars(basename($a['storage_key'], '.mp3')) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
    <script>
        const CURRENT_USER_ID = <?= (int)($currentUser['id'] ?? 0) ?>;
        const CURRENT_USER_AVATAR = '<?= $userAvatarMap[$currentUser['id'] ?? 0] ?? 'images/томас.jpg' ?>';
    </script>
    <script src="script.js" defer></script>
</body>

</html>