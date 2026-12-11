document.addEventListener("DOMContentLoaded", () => {
    // --- 1. Мобильная навигация ---
    
    const messengerApp = document.querySelector('.messenger-app');
    const backBtn = document.getElementById('backBtn');

    if (backBtn) {
    backBtn.addEventListener('click', () => {
        // Возвращаемся к чистому URL без ?chat_id
        window.location.href = 'index.php';
    });
    // ===== СОЗДАНИЕ ГРУППЫ =====
    const createGroupLink  = document.getElementById('createGroupLink');
    const createGroupModal = document.getElementById('createGroupModal');
    const closeCreateModal = document.getElementById('closeCreateGroupModal');
    const createGroupForm  = document.getElementById('createGroupForm');
    const avatarInput      = document.getElementById('groupAvatarInput');
    const avatarPreview    = document.getElementById('groupAvatarPreview');

    if (createGroupLink && createGroupModal) {
        // Открытие
        createGroupLink.addEventListener('click', (e) => {
            e.preventDefault();
            // Закрываем dropdown
            document.getElementById('dropdownMenu')?.classList.remove('show');
            createGroupModal.classList.add('show');
        });
        
        // Закрытие
        closeCreateModal?.addEventListener('click', () => {
            createGroupModal.classList.remove('show');
        });
        window.addEventListener('click', (e) => {
            if (e.target === createGroupModal) {
                createGroupModal.classList.remove('show');
            }
        });
    }

    // Превью аватара
    if (avatarInput && avatarPreview) {
        avatarInput.addEventListener('change', () => {
            const file = avatarInput.files[0];
            if (!file) return;
            
            if (file.size > 5 * 1024 * 1024) {
                alert('Аватар больше 5 МБ');
                avatarInput.value = '';
                return;
            }
            
            const reader = new FileReader();
            reader.onload = (e) => {
                avatarPreview.innerHTML = `<img src="${e.target.result}" alt="Аватар">`;
            };
            reader.readAsDataURL(file);
        });
    }

    // Отправка формы
    if (createGroupForm) {
        createGroupForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            
            const title = document.getElementById('groupTitleInput').value.trim();
            const checked = Array.from(
                createGroupForm.querySelectorAll('input[name="members[]"]:checked')
            ).map(i => i.value);
            
            if (!title) { alert('Укажите название'); return; }
            if (checked.length === 0) { alert('Выберите хотя бы одного участника'); return; }
            
            const formData = new FormData();
            formData.append('title', title);
            checked.forEach(id => formData.append('members[]', id));
            if (avatarInput?.files[0]) {
                formData.append('avatar', avatarInput.files[0]);
            }
            
            const submitBtn = createGroupForm.querySelector('button[type="submit"]');
            submitBtn.disabled = true;
            submitBtn.textContent = 'Создание...';
            
            try {
                const r = await fetch('api/create_group.php', {
                    method: 'POST',
                    body: formData
                });
                const result = await r.json();
                
                if (result.success) {
                    // Переходим в новую группу
                    window.location.href = `index.php?chat_id=${result.conversation_id}`;
                } else {
                    alert('Ошибка: ' + (result.error || 'неизвестно'));
                    submitBtn.disabled = false;
                    submitBtn.textContent = 'Создать';
                }
            } catch (err) {
                alert('Ошибка сети: ' + err.message);
                submitBtn.disabled = false;
                submitBtn.textContent = 'Создать';
            }
        });
    }
    // ===== ДОБАВЛЕНИЕ УЧАСТНИКА =====
    const addBtn        = document.getElementById('addParticipantBtn');
    const addModal      = document.getElementById('addParticipantModal');
    const closeAddModal = document.getElementById('closeAddParticipantModal');
    const submitAdd     = document.getElementById('addParticipantSubmit');

    if (addBtn && addModal) {
        addBtn.addEventListener('click', () => {
            addModal.classList.add('show');
        });
    }
    if (closeAddModal) {
        closeAddModal.addEventListener('click', () => {
            addModal.classList.remove('show');
        });
    }
    window.addEventListener('click', (e) => {
        if (e.target === addModal) addModal.classList.remove('show');
    });

    if (submitAdd) {
        submitAdd.addEventListener('click', async () => {
            const checked = Array.from(
                addModal.querySelectorAll('input[name="participant[]"]:checked')
            ).map(i => parseInt(i.value));

            if (checked.length === 0) {
                alert('Выберите хотя бы одного участника');
                return;
            }

            const convId = document.querySelector('input[name="conversation_id"]')?.value;
            if (!convId) return;

            try {
                const r = await fetch('api/add_participant.php', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({
                        conversation_id: parseInt(convId),
                        user_ids: checked
                    })
                });
                const result = await r.json();
                
                if (result.success) {
                    addModal.classList.remove('show');
                    // Перезагрузка, чтобы обновить состав участников и системное сообщение
                    window.location.reload();
                } else {
                    alert('Ошибка: ' + (result.error || 'неизвестно'));
                }
            } catch (err) {
                alert('Ошибка сети: ' + err.message);
            }
        });
    }
    // ===== МОДАЛКА: СПИСОК УЧАСТНИКОВ =====
    const showParticipantsBtn  = document.getElementById('showParticipantsBtn');
    const participantsModal    = document.getElementById('participantsModal');
    const closeParticipantsBtn = document.getElementById('closeParticipantsModal');

    if (showParticipantsBtn && participantsModal) {
        showParticipantsBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            participantsModal.classList.add('show');
        });
    }

    if (closeParticipantsBtn) {
        closeParticipantsBtn.addEventListener('click', () => {
            participantsModal.classList.remove('show');
        });
    }

    window.addEventListener('click', (e) => {
        if (e.target === participantsModal) {
            participantsModal.classList.remove('show');
        }
    });
    // ===== ДОБАВЛЕНИЕ УЧАСТНИКОВ В ГРУППУ =====
    const addParticipantBtn  = document.getElementById('addParticipantBtn');
    const addParticipantsModal = document.getElementById('addParticipantsModal');
    const closeAddParticipantsBtn = document.getElementById('closeAddParticipantsModal');
    const submitAddParticipantsBtn = document.getElementById('submitAddParticipants');

    if (addParticipantBtn && addParticipantsModal) {
        addParticipantBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            addParticipantsModal.classList.add('show');
        });
    }

    if (closeAddParticipantsBtn) {
        closeAddParticipantsBtn.addEventListener('click', () => {
            addParticipantsModal.classList.remove('show');
        });
    }

    window.addEventListener('click', (e) => {
        if (e.target === addParticipantsModal) {
            addParticipantsModal.classList.remove('show');
        }
    });

    if (submitAddParticipantsBtn) {
        submitAddParticipantsBtn.addEventListener('click', async () => {
            const checked = Array.from(
                addParticipantsModal.querySelectorAll('input[name="new_member[]"]:checked')
            ).map(i => parseInt(i.value));

            if (checked.length === 0) {
                alert('Выберите хотя бы одного участника');
                return;
            }

            const convId = document.querySelector('input[name="conversation_id"]')?.value;
            if (!convId) return;

            submitAddParticipantsBtn.disabled = true;
            submitAddParticipantsBtn.textContent = 'Добавление...';

            try {
                const r = await fetch('api/add_participants.php', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({
                        conversation_id: parseInt(convId),
                        user_ids: checked
                    })
                });
                const result = await r.json();

                if (result.success) {
                    addParticipantsModal.classList.remove('show');
                    window.location.reload();
                } else {
                    alert('Ошибка: ' + (result.error || 'неизвестно'));
                    submitAddParticipantsBtn.disabled = false;
                    submitAddParticipantsBtn.textContent = 'Добавить выбранных';
                }
            } catch (err) {
                alert('Ошибка сети: ' + err.message);
                submitAddParticipantsBtn.disabled = false;
                submitAddParticipantsBtn.textContent = 'Добавить выбранных';
            }
        });
    }
}

    // --- 2. Выпадающее меню и Панель деталей ---
    const dropdownBtn = document.getElementById('dropdownBtn');
    const dropdownMenu = document.getElementById('dropdownMenu');
    const chatDetails = document.getElementById('chatDetails');
    const closeDetailsBtn = document.getElementById('closeDetailsBtn');
    const action1 = document.querySelector('[data-value="action1"]');

    dropdownBtn.addEventListener('click', (e) => {
        e.stopPropagation();
        dropdownMenu.classList.toggle('show');
    });

    // Открытие деталей чата
    if (action1) {
        action1.addEventListener('click', (e) => {
            e.preventDefault();
            chatDetails.classList.add('active'); // Для планшетов/мобильных (выезжает справа)
            dropdownMenu.classList.remove('show');
        });
    }

    // Закрытие деталей чата
    if (closeDetailsBtn) {
        closeDetailsBtn.addEventListener('click', () => {
            chatDetails.classList.remove('active');
        });
    }

    // Закрываем меню при клике вне его
    document.addEventListener('click', (e) => {
        if (!dropdownMenu.contains(e.target) && e.target !== dropdownBtn) {
            dropdownMenu.classList.remove('show');
        }
    });

    // --- 3. Смена тем ---
    const themeButtons = document.querySelectorAll('.color-circle');
    themeButtons.forEach(btn => {
        btn.addEventListener('click', () => {
            const theme = btn.getAttribute('data-theme');
            document.body.setAttribute('data-theme', theme);
            localStorage.setItem('messenger-theme', theme);
        });
    });

    // Восстановление темы при загрузке
    const savedTheme = localStorage.getItem('messenger-theme') || 'default';
    document.body.setAttribute('data-theme', savedTheme);

    // --- 4. Модальные окна (Медиа и Аудио) ---
    const mediaTitle = document.getElementById('media-title');
    const mediaModal = document.getElementById('media-modal');
    const closeMediaModal = document.getElementById('closeMediaModal');

    const audioTitle = document.getElementById('audio-title');
    const audioModal = document.getElementById('audio-modal');
    const closeAudioModal = document.getElementById('closeAudioModal');

    if (mediaTitle) {
        mediaTitle.addEventListener('click', (e) => {
            e.preventDefault();
            mediaModal.classList.add('show');
        });
    }

    if (audioTitle) {
        audioTitle.addEventListener('click', (e) => {
            e.preventDefault();
            audioModal.classList.add('show');
        });
    }

    closeMediaModal.addEventListener('click', () => mediaModal.classList.remove('show'));
    closeAudioModal.addEventListener('click', () => audioModal.classList.remove('show'));

    // Закрытие модалок по клику вне контента
    window.addEventListener('click', (e) => {
        if (e.target === mediaModal) mediaModal.classList.remove('show');
        if (e.target === audioModal) audioModal.classList.remove('show');
    });

    // --- 5. Реакции на сообщения (из предыдущего кода) ---
    const picker = document.getElementById("reaction-picker");
    const allMessages = document.querySelectorAll(".message"); 
    const allEmojis = picker.querySelectorAll(".emoji");
    let currentTargetMessage = null;

    allMessages.forEach((msg) => {
        msg.addEventListener("click", (e) => {
            if (e.target.closest('.message-reaction')) return;
            currentTargetMessage = msg;
            const rect = msg.getBoundingClientRect();
            picker.style.top = `${rect.top - 50 + window.scrollY}px`; 
            let leftPos = rect.left + 20;
            if (leftPos < 10) leftPos = 10; 
            picker.style.left = `${leftPos}px`;
            picker.classList.add("active");
        });
    });

    allEmojis.forEach((emojiSpan) => {
        emojiSpan.addEventListener("click", async (e) => {
            e.stopPropagation();
            
            if (!currentTargetMessage) {
                picker.classList.remove("active");
                return;
            }
            
            const emoji = emojiSpan.dataset.emoji;
            const messageId = currentTargetMessage.dataset.id;
            
            picker.classList.remove("active");
            
            // Оптимистичное обновление: сразу показываем, что юзер выбрал
            // (потом перерисуем из ответа сервера)
            const reactionContainer = currentTargetMessage.querySelector(".message-reaction");
            const oldHtml = reactionContainer.innerHTML;
            reactionContainer.innerHTML = `<span class="reaction own">${emoji}</span>`;
            
            try {
                const r = await fetch('api/add_reaction.php', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({ 
                        message_id: messageId, 
                        reaction: emoji 
                    })
                });
                const result = await r.json();
                
                if (result.success) {
                    renderReactions(messageId, result.reactions);
                } else {
                    // Откат при ошибке
                    reactionContainer.innerHTML = oldHtml;
                    alert('Ошибка: ' + (result.error || 'неизвестно'));
                }
            } catch (err) {
                reactionContainer.innerHTML = oldHtml;
                alert('Ошибка сети: ' + err.message);
            }
            
            currentTargetMessage = null;
        });
    });

    // Рендер реакций из ответа сервера
    function renderReactions(messageId, reactions) {
        const msg = document.querySelector(`.message[data-id="${messageId}"]`);
        if (!msg) return;
        const container = msg.querySelector('.message-reaction');
        if (!container) return;
        
        const entries = Object.entries(reactions);
        if (entries.length === 0) {
            container.innerHTML = '';
            return;
        }
        
        container.innerHTML = entries.map(([emoji, data]) => {
            const countStr = data.count > 1 ? ' ' + data.count : '';
            const ownClass = data.is_own ? ' own' : '';
            return `<span class="reaction${ownClass}" data-emoji="${emoji}">${emoji}${countStr}</span>`;
        }).join('');
    }

    document.addEventListener("click", (e) => {
        if (!picker.contains(e.target) && !e.target.closest(".message")) {
            picker.classList.remove("active");
            currentTargetMessage = null;
        }
    });
});

document.getElementById('messageForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const form = e.target;
    const convId = form.conversation_id.value;
    const text = form.text.value.trim();
    if (!text) return;
    
    const clientMsgId = 'msg_' + Date.now() + '_' + Math.random().toString(36).slice(2, 8);
    
    const response = await fetch('api/send_message.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({
            conversation_id: convId,
            text: text,
            client_msg_id: clientMsgId
        })
    });
    const result = await response.json();
    
    if (result.success) {
        // Добавляем сообщение в ленту без перезагрузки
        const feed = document.getElementById('messageFeed');
        const div = document.createElement('div');
        div.className = 'message outgoing';
        div.dataset.id = result.message_id;
        div.innerHTML = `<p>${text}</p><div class="message-reaction"></div>`;
        feed.appendChild(div);
        feed.scrollTop = feed.scrollHeight;
        
        form.text.value = '';
    }
});

// Обновление счётчика непрочитанных каждые 10 секунд
setInterval(async () => {
    try {
        const r = await fetch('api/count_unread.php');
        const data = await r.json();
        const badge = document.querySelector('.badge');
        if (data.total > 0) {
            if (badge) {
                badge.textContent = data.total > 99 ? '99+' : data.total;
            } else {
                // Если бейджа нет — можно создать его на лету
                const chatLink = document.querySelector('.icon-menu a');
                if (chatLink) {
                    const p = document.createElement('p');
                    p.className = 'badge';
                    p.textContent = data.total > 99 ? '99+' : data.total;
                    chatLink.prepend(p);
                }
            }
        } else if (badge) {
            badge.remove();
        }
    } catch (e) {
        console.error('Не удалось обновить счётчик', e);
    }
}, 10000);

// ===== ЗАГРУЗКА ФАЙЛОВ =====
const attachBtn  = document.getElementById('attachBtn');
const attachMenu = document.getElementById('attachMenu');
const fileInput  = document.getElementById('fileInput');
const attachItems = document.querySelectorAll('.attach-item');
const convInput   = document.querySelector('input[name="conversation_id"]');

if (attachBtn && attachMenu) {
    // Открытие/закрытие меню
    attachBtn.addEventListener('click', (e) => {
        e.stopPropagation();
        attachMenu.classList.toggle('show');
    });
    
    // Закрытие при клике вне меню
    document.addEventListener('click', (e) => {
        if (!attachMenu.contains(e.target) && e.target !== attachBtn) {
            attachMenu.classList.remove('show');
        }
    });
    
    // Выбор типа (фото / аудио)
    attachItems.forEach(item => {
        item.addEventListener('click', () => {
            const type = item.dataset.type;
            fileInput.accept = type === 'image' ? 'image/*' : 'audio/*';
            fileInput.dataset.type = type;
            attachMenu.classList.remove('show');
            fileInput.click();
        });
    });
    
    // Отправка файла
    fileInput.addEventListener('change', async () => {
        const file = fileInput.files[0];
        if (!file) return;
        
        const type = fileInput.dataset.type;
        const convId = convInput?.value;
        
        if (!convId) {
            alert('Сначала выберите чат');
            fileInput.value = '';
            return;
        }
        
        // Простейший индикатор загрузки
        const feed = document.getElementById('messageFeed');
        const loader = document.createElement('div');
        loader.className = 'message outgoing';
        loader.innerHTML = '<p style="color:#999;">⏳ Загрузка файла...</p>';
        feed.appendChild(loader);
        feed.scrollTop = feed.scrollHeight;
        
        const formData = new FormData();
        formData.append('file', file);
        formData.append('conversation_id', convId);
        formData.append('type', type);
        
        try {
            const r = await fetch('api/upload_file.php', {
                method: 'POST',
                body: formData
            });
            const result = await r.json();
            
            loader.remove();
            
            if (!result.success) {
                alert('Ошибка: ' + (result.error || 'неизвестная'));
                fileInput.value = '';
                return;
            }
            
            addFileMessageToFeed(result);
            fileInput.value = '';
            fileInput.dataset.type = '';
        } catch (err) {
            loader.remove();
            alert('Ошибка сети: ' + err.message);
            fileInput.value = '';
        }
    });
}

// Добавление сообщения с файлом в ленту
function addFileMessageToFeed(data) {
    const feed = document.getElementById('messageFeed');
    if (!feed) return;
    
    const div = document.createElement('div');
    div.className = 'message outgoing';
    div.dataset.id = data.message_id;
    
    let html = `<img src="${CURRENT_USER_AVATAR}" alt="аватар">`;
    
    if (data.type === 'image') {
        html += `<img src="${data.storage_key}" alt="фото" style="position:static; display:block; max-width:200px; margin-top:8px; border-radius:10px;">`;
    } else if (data.type === 'audio') {
        html += `<audio controls src="${data.storage_key}" style="display:block; margin-top:8px; max-width:250px;"></audio>`;
    }
    
    html += '<div class="message-reaction"></div>';
    div.innerHTML = html;
    feed.appendChild(div);
    feed.scrollTop = feed.scrollHeight;
}

