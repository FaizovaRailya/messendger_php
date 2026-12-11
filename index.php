<?php
session_start();
require_once 'config.php';
require_once 'includes/db_queries.php';

// ===== ОБРАБОТКА ВХОДА =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login_user'])) {
    $loginId = (int) $_POST['login_user'];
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
    // Пока сессия активна — "в сети"
    $stmt = $pdo->prepare("UPDATE users SET is_online = 1 WHERE id = :id");
    $stmt->execute(['id' => (int) $_SESSION['user_id']]);

    // Читаем уже обновлённые данные
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = :id");
    $stmt->execute(['id' => (int) $_SESSION['user_id']]);
    $currentUser = $stmt->fetch();

    if (!$currentUser) {
        session_destroy();
        header('Location: index.php');
        exit;
    }
}

// ===== СПИСОК ВСЕХ ПОЛЬЗОВАТЕЛЕЙ =====
$allUsers = $pdo->query("SELECT id, username FROM users ORDER BY id")->fetchAll();

// ===== КАРТА АВАТАРОВ =====
$userAvatarMap = [
    1 => 'images/томас.jpg',
    2 => 'images/кира.jpg',
    3 => 'images/андре.jpg',
    4 => 'images/кенни.jpg',
    5 => 'images/ролан.jpg',
    6 => 'images/сандра.jpg',
];

// ===== ИНИЦИАЛИЗАЦИЯ ВСЕХ ПЕРЕМЕННЫХ (для HTML ниже) =====
$chats                    = [];
$activeChatId             = null;
$activeChat               = null;
$showChatOnMobile         = false;
$messages                 = [];
$last_media               = [];
$last_audio               = [];
$all_media                = [];
$all_audio                = [];
$attachmentsByMessage     = [];
$reactionsByMessage       = [];
$conversationParticipants = [];
$availableUsersForAdd     = [];       // ← кого можно добавить в группу
$totalUnread              = 0;
$headerTitle              = 'Выберите чат';
$headerAvatar             = 'images/андре.jpg';
$isGroupChat              = false;
$peerName                 = 'Выберите чат';
$peerAvatar               = 'images/андре.jpg';

if ($currentUser) {
    // ===== СПИСОК ЧАТОВ =====
    $chats = get_user_chats($pdo, (int) $currentUser['id']);

    // ===== АКТИВНЫЙ ЧАТ =====
    $activeChatId     = isset($_GET['chat_id']) ? (int) $_GET['chat_id'] : null;
    $showChatOnMobile = isset($_GET['chat_id']);

    // ===== ПОДГОТОВКА МАССИВА ЧАТОВ ДЛЯ HTML =====
    foreach ($chats as &$chat) {
        if ($chat['type'] === 'group') {
            $chat['display_name']   = $chat['group_title'] ?: 'Без названия';
            $chat['display_avatar'] = $chat['group_avatar']; // может быть null
            $chat['is_group']       = true;
        } else {
            $chat['display_name']   = $chat['peer_name'];
            $chat['display_avatar'] = $userAvatarMap[$chat['peer_id']] ?? 'images/андре.jpg';
            $chat['is_group']       = false;
        }
    }
    unset($chat);

    // ===== НАХОДИМ АКТИВНЫЙ ЧАТ =====
    if ($activeChatId) {
        foreach ($chats as $c) {
            if ($c['conversation_id'] == $activeChatId) {
                $activeChat = $c;
                break;
            }
        }
    }

    if ($activeChat) {
        $headerTitle  = $activeChat['display_name'];
        $headerAvatar = $activeChat['display_avatar'] ?? 'images/андре.jpg';
        $isGroupChat  = $activeChat['is_group'];
        $peerName     = $activeChat['display_name'];
        $peerAvatar   = $activeChat['display_avatar'] ?? 'images/андре.jpg';
    }

    // ===== ПОМЕЧАЕМ ЧАТ ПРОЧИТАННЫМ =====
    if ($activeChatId) {
        mark_conversation_as_read($pdo, $activeChatId, (int) $currentUser['id']);
    }

    // ===== НЕПРОЧИТАННЫЕ =====
    $totalUnread = count_total_unread($pdo, (int) $currentUser['id']);

    // ===== ДАННЫЕ АКТИВНОГО ЧАТА =====
    if ($activeChatId) {
        // Участники
        $conversationParticipants = get_conversation_participants($pdo, $activeChatId);

        // Кого можно добавить в группу (всех, кого ещё нет в чате)
        if ($isGroupChat) {
            $existingIds = array_column($conversationParticipants, 'id');
            $availableUsersForAdd = array_values(array_filter(
                $allUsers,
                fn($u) => !in_array($u['id'], $existingIds)
            ));
        }

        // Сообщения
        $messages = get_chat_messages($pdo, $activeChatId, null, 50);

        // Реакции ко всем сообщениям
        if (!empty($messages)) {
            $reactionsByMessage = get_reactions_for_messages(
                $pdo,
                array_column($messages, 'id'),
                (int) $currentUser['id']
            );
        }

        // Медиа и аудио
        $last_media = get_chat_media($pdo, $activeChatId, 9);
        $last_audio = get_chat_audio($pdo, $activeChatId, 4);
        $all_media  = get_chat_media($pdo, $activeChatId, 9999);
        $all_audio  = get_chat_audio($pdo, $activeChatId, 9999);

        // Вложения
        if (!empty($messages)) {
            $msgIds = array_column($messages, 'id');
            $allAttachments = get_attachments_for_messages($pdo, $msgIds);
            foreach ($allAttachments as $att) {
                $attachmentsByMessage[$att['message_id']][] = $att;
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
                        <a href="#" class="dropdown-item" data-value="create-group" id="createGroupLink">Создать группу</a>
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
                                    <?php if ($chat['is_group']): ?>
                                        <?php if ($chat['display_avatar']): ?>
                                            <img src="<?= htmlspecialchars($chat['display_avatar']) ?>" alt="" class="avatar">
                                        <?php else: ?>
                                            <div class="avatar group-avatar-placeholder">👥</div>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <img src="<?= $chat['display_avatar'] ?>" alt="<?= htmlspecialchars($chat['display_name']) ?>" class="avatar">
                                        <span class="status <?= $chat['peer_is_online'] ? 'status-online' : '' ?>"></span>
                                    <?php endif; ?>

                                    <div class="chat-info">
                                        <h3><?= htmlspecialchars($chat['display_name']) ?></h3>
                                        <p>
                                            <?php
                                            if (empty($chat['last_message_text']) && empty($chat['last_message_sender_id'])) {
                                                echo 'Нет сообщений';
                                            } elseif ($chat['last_message_is_deleted']) {
                                                echo '<i>Сообщение удалено</i>';
                                            } else {
                                                // Для групп — префикс "Имя: "
                                                if ($chat['is_group'] && $chat['last_message_sender_name']) {
                                                    $prefix = ($chat['last_message_sender_id'] == $currentUser['id'])
                                                        ? 'Вы'
                                                        : htmlspecialchars($chat['last_message_sender_name']);
                                                    echo $prefix . ': ';
                                                } elseif ($chat['last_message_sender_id'] == $currentUser['id']) {
                                                    echo 'Вы: ';
                                                }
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
                <?php if ($activeChatId && $activeChat): ?>
                    <div class="chat-header-avatar">
                        <?php
                        $activeChat = null;
                        foreach ($chats as $c) {
                            if ($c['conversation_id'] == $activeChatId) {
                                $activeChat = $c;
                                break;
                            }
                        }
                        $headerTitle  = $activeChat ? $activeChat['display_name'] : $peerName;
                        $headerAvatar = $activeChat ? $activeChat['display_avatar'] : $peerAvatar;
                        $isGroupChat  = $activeChat ? $activeChat['is_group'] : false;
                        ?>

                        <?php if ($isGroupChat): ?>
                            <?php if ($headerAvatar): ?>
                                <img src="<?= htmlspecialchars($headerAvatar) ?>" alt="<?= htmlspecialchars($headerTitle) ?>">
                            <?php else: ?>
                                <div class="group-avatar-icon">👥</div>
                            <?php endif; ?>
                            <h1><?= htmlspecialchars($headerTitle) ?></h1>
                        <?php else: ?>
                            <img src="<?= $headerAvatar ?>" alt="<?= htmlspecialchars($headerTitle) ?>">
                            <h1><?= htmlspecialchars($headerTitle) ?></h1>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <div class="chat-controls">
                    <img src="images/Video Call.png" alt="Видио">
                    <img src="images/Ringer Volume.png" alt="Звонок">
                    <img src="images/Gallery.png" alt="Галерея">
                    <img src="images/Files.png" alt="Файл">
                </div>

                <div class="group-avatars">
                    <?php if ($isGroupChat): ?>
                        <button type="button"
                            class="add-participant-btn"
                            id="addParticipantBtn"
                            title="Добавить участника">
                            +
                        </button>
                    <?php endif; ?>
                    <?php if ($isGroupChat):
                        $others = array_filter($conversationParticipants, fn($p) => $p['id'] != $currentUser['id']);
                        $others = array_values($others);
                        $totalOthers = count($others);
                        $show = array_slice($others, 0, 2); // максимум 2 аватара
                        $remaining = $totalOthers - count($show);

                        foreach ($show as $p): ?>
                            <img src="<?= $userAvatarMap[$p['id']] ?? 'images/андре.jpg' ?>"
                                alt="<?= htmlspecialchars($p['username']) ?>"
                                title="<?= htmlspecialchars($p['username']) ?>">
                        <?php endforeach; ?>

                        <?php if ($remaining > 0): ?>
                            <button type="button"
                                class="group-avatars-more"
                                id="showParticipantsBtn"
                                title="Показать всех участников">
                                +<?= $remaining ?>
                            </button>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </header>

            <div class="message-feed" aria-live="polite" id="messageFeed">
                <?php foreach ($messages as $msg): ?>
                    <?php if ($msg['type'] === 'system'): ?>
                        <div class="message system-message" data-id="<?= $msg['id'] ?>">
                            <p><?= htmlspecialchars($msg['text_content']) ?></p>
                        </div>
                    <?php else: ?>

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
                    <?php endif; ?>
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
    <div id="addParticipantModal" class="modal">
        <div class="modal-content">
            <span class="close-modal" id="closeAddParticipantModal">&times;</span>
            <h2>Добавить участника</h2>

            <?php
            $existingIds = array_column($conversationParticipants, 'id');
            $available = array_filter($allUsers, fn($u) => !in_array($u['id'], $existingIds));
            ?>

            <?php if (empty($available)): ?>
                <p style="color:#999;">Все пользователи уже в чате</p>
            <?php else: ?>
                <div class="participants-list">
                    <?php foreach ($available as $u): ?>
                        <label class="participant-item">
                            <input type="checkbox" name="participant[]" value="<?= $u['id'] ?>">
                            <img src="<?= $userAvatarMap[$u['id']] ?? 'images/андре.jpg' ?>"
                                alt="<?= htmlspecialchars($u['username']) ?>" class="participant-avatar">
                            <span><?= htmlspecialchars($u['username']) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
                <button id="addParticipantSubmit" class="btn-primary">Добавить</button>
            <?php endif; ?>
        </div>
    </div>

    <!-- МОДАЛЬНОЕ ОКНО: СОЗДАНИЕ ГРУППЫ -->
    <div id="createGroupModal" class="modal">
        <div class="modal-content">
            <span class="close-modal" id="closeCreateGroupModal">&times;</span>
            <h2>Создать группу</h2>

            <form id="createGroupForm" enctype="multipart/form-data">
                <!-- Аватар -->
                <div class="form-row avatar-upload-row">
                    <div class="group-avatar-preview" id="groupAvatarPreview">
                        👥
                    </div>
                    <label class="file-upload-btn">
                        Загрузить аватар
                        <input type="file" id="groupAvatarInput" name="avatar" accept="image/*" hidden>
                    </label>
                </div>

                <!-- Название -->
                <div class="form-row">
                    <label for="groupTitleInput">Название группы</label>
                    <input type="text" id="groupTitleInput" name="title" placeholder="Например, Друзья" required maxlength="100">
                </div>

                <!-- Участники -->
                <div class="form-row">
                    <label>Участники</label>
                    <div class="participants-list">
                        <?php foreach ($allUsers as $u):
                            if ($u['id'] == $currentUser['id']) continue; ?>
                            <label class="participant-item">
                                <input type="checkbox" name="members[]" value="<?= $u['id'] ?>">
                                <img src="<?= $userAvatarMap[$u['id']] ?? 'images/андре.jpg' ?>"
                                    alt="<?= htmlspecialchars($u['username']) ?>" class="participant-avatar">
                                <span><?= htmlspecialchars($u['username']) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <button type="submit" class="btn-primary" style="width:100%; margin-top:10px;">Создать</button>
            </form>
        </div>
    </div>
    <!-- МОДАЛЬНОЕ ОКНО: СПИСОК УЧАСТНИКОВ -->
    <div id="participantsModal" class="modal">
        <div class="modal-content">
            <span class="close-modal" id="closeParticipantsModal">&times;</span>
            <h2>Участники группы</h2>

            <div class="participants-list-full">
                <?php if (!empty($conversationParticipants)): ?>
                    <?php foreach ($conversationParticipants as $p): ?>
                        <div class="participant-row">
                            <img src="<?= $userAvatarMap[$p['id']] ?? 'images/андре.jpg' ?>"
                                alt="<?= htmlspecialchars($p['username']) ?>"
                                class="participant-avatar-lg">
                            <div class="participant-info">
                                <strong>
                                    <?= htmlspecialchars($p['username']) ?>
                                    <?php if ($p['id'] == $currentUser['id']): ?>
                                        <small>(вы)</small>
                                    <?php endif; ?>
                                </strong>
                                <span class="participant-status <?= $p['is_online'] ? 'online' : 'offline' ?>">
                                    <?= $p['is_online'] ? 'в сети' : 'не в сети' ?>
                                </span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p style="color:#999;">Участники не найдены</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <!-- МОДАЛЬНОЕ ОКНО: ДОБАВИТЬ УЧАСТНИКА -->
    <div id="addParticipantsModal" class="modal">
        <div class="modal-content">
            <span class="close-modal" id="closeAddParticipantsModal">&times;</span>
            <h2>Добавить участников</h2>

            <?php if (empty($availableUsersForAdd)): ?>
                <p style="color:#999; padding:20px 0;">Все пользователи уже в группе</p>
            <?php else: ?>
                <div class="participants-list-full" style="max-height:350px;">
                    <?php foreach ($availableUsersForAdd as $u): ?>
                        <label class="participant-row" style="cursor:pointer;">
                            <input type="checkbox" name="new_member[]" value="<?= $u['id'] ?>" style="width:18px; height:18px; accent-color:#0ea5e9;">
                            <img src="<?= $userAvatarMap[$u['id']] ?? 'images/андре.jpg' ?>"
                                alt="<?= htmlspecialchars($u['username']) ?>"
                                class="participant-avatar-lg">
                            <div class="participant-info">
                                <strong><?= htmlspecialchars($u['username']) ?></strong>
                            </div>
                        </label>
                    <?php endforeach; ?>
                </div>

                <button type="button"
                    id="submitAddParticipants"
                    class="btn-primary"
                    style="width:100%; margin-top:15px;">
                    Добавить выбранных
                </button>
            <?php endif; ?>
        </div>
    </div>
    <script>
        const CURRENT_USER_ID = <?= (int)($currentUser['id'] ?? 0) ?>;
        const CURRENT_USER_AVATAR = '<?= $userAvatarMap[$currentUser['id'] ?? 0] ?? 'images/томас.jpg' ?>';
    </script>
    <script src="script.js" defer></script>
</body>

</html>