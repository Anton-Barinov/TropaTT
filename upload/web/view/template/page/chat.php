<?php declare(strict_types=1); ?>
<?php $title = $t('chat.title', 'TropaTT — Чаты'); ?>
<body data-page="chat" data-protected="1"><div class="crm-app"><aside class="crm-sidebar"><div class="crm-brand"><span class="crm-brand-mark"></span> <?= htmlspecialchars($t('app.name', 'TropaTT'), ENT_QUOTES, 'UTF-8') ?></div><nav class="nav flex-column crm-nav"></nav></aside>
<div class="crm-main-wrap"><header class="crm-topbar py-2"><div class="container-fluid"></div></header>
<main class="crm-content crm-chat-page">
  <div class="crm-chat-layout" id="chatRoot">
    <aside class="crm-chat-sidebar" aria-label="<?= htmlspecialchars($t('chat.sidebar_aria', 'Список чатов'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-aria-label="chat.sidebar_aria">
      <div class="crm-chat-sidebar-head">
        <div>
          <h1 class="crm-chat-title" data-i18n="chat.page_title"><?= htmlspecialchars($t('chat.page_title', 'Чаты'), ENT_QUOTES, 'UTF-8') ?></h1>
          <div class="crm-chat-subtitle" id="chatListSummary"><?= htmlspecialchars($t('page.loading', 'Загрузка...'), ENT_QUOTES, 'UTF-8') ?></div>
        </div>
        <button class="btn crm-btn-primary crm-chat-new-btn" type="button" id="newChatBtn" title="<?= htmlspecialchars($t('chat.btn_new_chat_title', 'Создать чат'), ENT_QUOTES, 'UTF-8') ?>" aria-label="<?= htmlspecialchars($t('chat.btn_new_chat_aria', 'Создать чат'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-title="chat.btn_new_chat_title" data-i18n-aria-label="chat.btn_new_chat_aria"><i class="fa-solid fa-plus" aria-hidden="true"></i><span data-i18n="chat.btn_new"><?= htmlspecialchars($t('chat.btn_new', 'Новый'), ENT_QUOTES, 'UTF-8') ?></span></button>
      </div>
      <div class="crm-chat-search">
        <span aria-hidden="true"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i></span>
          <label class="visually-hidden" for="chatSearchInput" data-i18n="chat.search_label"><?= htmlspecialchars($t('chat.search_label', 'Поиск по чатам'), ENT_QUOTES, 'UTF-8') ?></label>
          <input id="chatSearchInput" type="search" placeholder="<?= htmlspecialchars($t('chat.placeholder_search', 'Поиск по чатам'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-placeholder="chat.placeholder_search">
        </div>
        <button class="btn crm-btn-subtle crm-btn-compact w-100 mb-2" type="button" id="toggleArchivedBtn" aria-pressed="false" title="<?= htmlspecialchars($t('chat.btn_archived_title', 'Показать архивные чаты'), ENT_QUOTES, 'UTF-8') ?>" aria-label="<?= htmlspecialchars($t('chat.btn_archived_aria', 'Показать архивные чаты'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-title="chat.btn_archived_title" data-i18n-aria-label="chat.btn_archived_aria" data-i18n="chat.btn_archived"><?= htmlspecialchars($t('chat.btn_archived', 'Архив'), ENT_QUOTES, 'UTF-8') ?></button>
        <div id="chatList" class="crm-chat-list" role="list" aria-live="polite"><div class="crm-chat-list-state" data-i18n="chat.loading_chats"><?= htmlspecialchars($t('chat.loading_chats', 'Загрузка чатов...'), ENT_QUOTES, 'UTF-8') ?></div></div>
    </aside>

    <section class="crm-chat-conversation" id="chatArea" aria-live="polite">
      <div class="crm-chat-empty">
        <i class="fa-solid fa-comments" aria-hidden="true"></i>
        <strong data-i18n="chat.empty_title"><?= htmlspecialchars($t('chat.empty_title', 'Выберите чат'), ENT_QUOTES, 'UTF-8') ?></strong>
        <span data-i18n="chat.empty_text"><?= htmlspecialchars($t('chat.empty_text', 'Откройте существующий диалог или создайте новый.'), ENT_QUOTES, 'UTF-8') ?></span>
      </div>
    </section>
  </div>
</main></div></div>

<div id="newChatModal" class="crm-chat-modal" role="dialog" aria-modal="true" aria-labelledby="newChatModalTitle" aria-hidden="true">
  <div class="crm-chat-modal-panel crm-chat-modal-wide">
    <div class="crm-chat-modal-head">
      <h2 class="h5 mb-0" id="newChatModalTitle" data-i18n="chat.modal_new_chat_title"><?= htmlspecialchars($t('chat.modal_new_chat_title', 'Новый чат'), ENT_QUOTES, 'UTF-8') ?></h2>
      <button class="btn-close" type="button" id="closeChatModalIcon" aria-label="<?= htmlspecialchars($t('page.close_aria', 'Закрыть'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-aria-label="page.close_aria"></button>
    </div>
    <div class="row g-3">
      <div class="col-12"><label class="form-label" for="newChatTitle" data-i18n="chat.modal_field_title"><?= htmlspecialchars($t('chat.modal_field_title', 'Название чата'), ENT_QUOTES, 'UTF-8') ?></label><input type="text" class="form-control" id="newChatTitle" placeholder="<?= htmlspecialchars($t('chat.modal_placeholder_title', 'Введите название'), ENT_QUOTES, 'UTF-8') ?>" maxlength="160" data-i18n-placeholder="chat.modal_placeholder_title"></div>
      <div class="col-12">
        <div class="team-participant-panel">
          <div class="team-participant-toolbar"><h6 class="team-participant-title"><span data-i18n="chat.participant_title"><?= htmlspecialchars($t('chat.participant_title', 'Участники'), ENT_QUOTES, 'UTF-8') ?></span> <span class="team-participant-count" id="chatParticipantCount">0</span></h6></div>
          <div class="team-participant-search-wrap">
            <span class="crm-icon team-search-icon" aria-hidden="true"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i></span>
            <input type="text" class="team-search-input" id="chatParticipantSearch" placeholder="<?= htmlspecialchars($t('chat.placeholder_search_participant', 'Найти сотрудника...'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-placeholder="chat.placeholder_search_participant">
            <div class="team-search-dropdown" id="chatSearchResults" hidden></div>
          </div>
          <div class="team-participant-list" id="chatParticipantList" role="listbox"></div>
          <div class="team-empty-state" id="chatParticipantEmpty">
            <span class="crm-icon" aria-hidden="true"><i class="fa-solid fa-user-plus" aria-hidden="true"></i></span>
            <p data-i18n="chat.empty_add_participants"><?= htmlspecialchars($t('chat.empty_add_participants', 'Добавьте участников'), ENT_QUOTES, 'UTF-8') ?></p>
            <span class="team-empty-hint" data-i18n="chat.hint_search_add"><?= htmlspecialchars($t('chat.hint_search_add', 'Используйте поиск для добавления'), ENT_QUOTES, 'UTF-8') ?></span>
          </div>
        </div>
      </div>
    </div>
    <div class="text-danger small mb-2 d-none" id="newChatError" aria-live="polite"></div>
    <div class="crm-chat-modal-actions">
      <button class="btn crm-btn-muted" type="button" id="closeChatModal" data-i18n="page.cancel"><?= htmlspecialchars($t('page.cancel', 'Отмена'), ENT_QUOTES, 'UTF-8') ?></button>
      <button class="btn crm-btn-primary" type="button" id="createChatBtn" data-i18n="page.create"><?= htmlspecialchars($t('page.create', 'Создать'), ENT_QUOTES, 'UTF-8') ?></button>
    </div>
  </div>
</div>

<style nonce="<?= $csp_nonce ?>">
.crm-knowledge-picker-item:hover { background: var(--color-neutral-100); }
.crm-chat-quick-chips button {
  font-size: 0.8rem;
  border-radius: 12px;
  background: var(--color-neutral-100);
  border: 1px solid var(--color-neutral-200);
  color: var(--color-neutral-750, #333);
  cursor: pointer;
  transition: all 0.15s ease-in-out;
}
.crm-chat-quick-chips button:hover {
  background: var(--color-primary-50, rgba(13, 110, 253, 0.08));
  border-color: var(--color-primary-300, #9ec5fe);
  color: var(--color-primary-700, #0a58ca);
}
.crm-chat-message.is-optimistic {
  opacity: 0.72;
  transition: opacity 0.25s ease-out;
}
.crm-chat-message.is-send-failed {
  opacity: 1 !important;
  border-left: 3px solid var(--color-danger, #dc3545) !important;
  background: rgba(220, 53, 69, 0.05) !important;
}
.crm-chat-message.is-ai-typing {
  opacity: 1;
  background: var(--color-neutral-50, #f8f9fa);
  border-left: 3px solid var(--color-primary, #0d6efd);
  padding: 10px 14px;
  border-radius: 8px;
  margin: 8px 0;
  max-width: 85%;
  box-shadow: 0 1px 3px rgba(0, 0, 0, 0.04);
  animation: crmFadeInTyping 0.2s ease-out;
}
@keyframes crmFadeInTyping {
  from { opacity: 0; transform: translateY(4px); }
  to { opacity: 1; transform: translateY(0); }
}
.crm-chat-typing-dots {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 0.85rem;
  color: var(--color-neutral-600, #6c757d);
  margin-top: 4px;
}
.crm-chat-typing-bubble {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 3px 6px;
  background: var(--color-primary-50, rgba(13, 110, 253, 0.08));
  border-radius: 10px;
}
.crm-chat-typing-dot {
  width: 5px;
  height: 5px;
  border-radius: 50%;
  background: var(--color-primary, #0d6efd);
  animation: crmTypingBounce 1.4s infinite ease-in-out both;
}
.crm-chat-typing-dot:nth-child(1) { animation-delay: -0.32s; }
.crm-chat-typing-dot:nth-child(2) { animation-delay: -0.16s; }
.crm-chat-typing-dot:nth-child(3) { animation-delay: 0s; }
@keyframes crmTypingBounce {
  0%, 80%, 100% { transform: scale(0.6); opacity: 0.35; }
  40% { transform: scale(1.2); opacity: 1; }
}
.crm-chat-msg-status {
  font-size: 0.75rem;
  color: var(--color-neutral-500, #6c757d);
}
</style>
<script nonce="<?= $csp_nonce ?>">
(function () {
  var selectedChatId = new URLSearchParams(window.location.search).get('id') || '';
  var urlChatId = selectedChatId;
  var renderedChatId = '';
  var currentChat = null;
  var currentMessages = [];
  var replyToMessage = null;
  var editingMessage = null;
  var chats = [];
  var chatSearch = '';
  var chatParticipants = [];
  var chatSearchTimer = null;
  var showArchived = false;
  var allUsers = [];
  var pollTimer = null;
  var loadingMessages = false;
  var pollingMessages = false;
  var pollingChats = false;
  var lastMessageId = 0;
  var oldestMessageId = 0;
  var allOlderLoaded = false;
  var loadingOlder = false;
  var messageRevisionTick = 0;
  var chatListPollTick = 0;
  var emojiSet = ['👍','👌','🙏','🔥','✅','⚡','🙂','🤝','💡','📌','👀','🚀'];
  var stickerSet = [
    { label: window.CRM.i18n.t('chat.sticker_done', 'Сделано'), text: '[стикер: сделано ✅]' },
    { label: window.CRM.i18n.t('chat.sticker_accepted', 'Принято'), text: '[стикер: принято 🤝]' },
    { label: window.CRM.i18n.t('chat.sticker_attention', 'Внимание'), text: '[стикер: нужно внимание 📌]' },
    { label: window.CRM.i18n.t('chat.sticker_great', 'Отлично'), text: '[стикер: отлично 🚀]' },
    { label: window.CRM.i18n.t('chat.sticker_gif_applause', 'GIF: аплодисменты'), text: '[gif: аплодисменты 👏]' },
    { label: window.CRM.i18n.t('chat.sticker_gif_in_progress', 'GIF: в работе'), text: '[gif: в работе ⚙️]' }
  ];

  var esc = (window.CRM && window.CRM.chat) ? window.CRM.chat.esc : function (value) {
    if (window.CRM && window.CRM.text && typeof window.CRM.text.escapeHtml === 'function') return window.CRM.text.escapeHtml(value == null ? '' : String(value));
    return String(value == null ? '' : value).replace(/[&<>"']/g, function (char) { return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[char]; });
  };

  function request(route, options) { return window.CRM.api.request(route, options || {}); }

  var formatTime = (window.CRM && window.CRM.chat) ? window.CRM.chat.formatTime : function (value) {
    if (!value) return '';
    var date = new Date(String(value).replace(' ', 'T'));
    if (Number.isNaN(date.getTime())) return '';
    var rawLocale = String((window.CRM && (window.CRM.locale || window.CRM.currentLocale)) || document.documentElement.lang || 'en-GB').replace('_', '-');
    var locale = (window.CRM && typeof window.CRM.safeIntlLocale === 'function')
      ? window.CRM.safeIntlLocale(rawLocale, 'ru-RU')
      : (/^ru(-.*)?$/i.test(rawLocale) ? 'ru-RU' : rawLocale);
    try {
      return date.toDateString() === new Date().toDateString()
        ? date.toLocaleTimeString(locale, { hour: '2-digit', minute: '2-digit' })
        : date.toLocaleDateString(locale, { day: '2-digit', month: '2-digit' });
    } catch (e) {
      try {
        return date.toDateString() === new Date().toDateString()
          ? date.toLocaleTimeString('ru-RU', { hour: '2-digit', minute: '2-digit' })
          : date.toLocaleDateString('ru-RU', { day: '2-digit', month: '2-digit' });
      } catch (e2) {
        return date.toTimeString().slice(0, 5);
      }
    }
  };

  function plural(count, one, few, many) {
    var mod10 = count % 10, mod100 = count % 100;
    if (mod10 === 1 && mod100 !== 11) return one;
    if (mod10 >= 2 && mod10 <= 4 && (mod100 < 12 || mod100 > 14)) return few;
    return many;
  }

  function chatTitle(chat) {
    if (chat && chat.type === 'ai_agent') {
      var t = String(chat.title || '').trim();
      if (!t || t.toLowerCase().indexOf('copilot') !== -1) {
        return window.CRM.i18n.t('chat.ai_agent_title', 'AI Ассистент');
      }
      return t;
    }
    var title = String(chat.title || '').trim();
    var participants = String(chat.participant_names || '').split(',').map(function (item) { return item.trim(); }).filter(Boolean);
    if ((chat.type === 'project' || chat.type === 'team') && title) return title;
    if (title && title.toLowerCase() !== 'chat') return title;
    if (participants.length) return participants.join(', ');
    return title || (window.CRM.i18n.t('chat.chat_prefix', 'Чат #') + String(chat.public_id || '').slice(-6));
  }

  function chatTypeLabel(chat) {
    var type = String(chat && chat.type || 'direct');
    if (type === 'ai_agent') return window.CRM.i18n.t('chat.type_ai_agent', 'AI Чат');
    if (type === 'project') return window.CRM.i18n.t('chat.type_project', 'Проект');
    if (type === 'team') return window.CRM.i18n.t('chat.type_team', 'Команда');
    if (type === 'group') return window.CRM.i18n.t('chat.type_group', 'Группа');
    return window.CRM.i18n.t('chat.type_direct', 'Личный');
  }

  function isMuted(chat) {
    var raw = chat && chat.muted_until ? String(chat.muted_until) : '';
    if (!raw) return false;
    var date = new Date(raw.replace(' ', 'T'));
    return raw.indexOf('9999') === 0 || (!Number.isNaN(date.getTime()) && date > new Date());
  }

  function lastMessageText(chat) {
    if (String(chat.last_message_type || '') === 'attachment') return window.CRM.i18n.t('chat.last_msg_attachment', 'Файл или изображение');
    var raw = chat.last_message;
    if (!raw) return window.CRM.i18n.t('chat.last_msg_empty', 'Сообщений пока нет');
    if (window.CRM && window.CRM.chat && typeof window.CRM.chat.stripMarkdown === 'function') {
      return window.CRM.chat.stripMarkdown(raw);
    }
    return raw;
  }

  function updateListSummary() {
    var node = document.getElementById('chatListSummary');
    if (!node) return;
    var unread = chats.reduce(function (sum, chat) { return sum + (Number(chat.unread || 0) || 0); }, 0);
    node.textContent = chats.length ? chats.length + ' ' + plural(chats.length, window.CRM.i18n.t('chat.dialog_one', 'диалог'), window.CRM.i18n.t('chat.dialog_few', 'диалога'), window.CRM.i18n.t('chat.dialog_many', 'диалогов')) + (unread ? ' · ' + unread + ' ' + window.CRM.i18n.t('chat.unread_short', 'непрочит.') : '') : window.CRM.i18n.t('chat.no_dialogs', 'Нет диалогов');
  }

  function filteredChats() {
    var query = chatSearch.trim().toLowerCase();
    if (!query) return chats;
    return chats.filter(function (chat) {
      return [chatTitle(chat), lastMessageText(chat), chat.last_sender || '', chat.public_id || ''].join(' ').toLowerCase().indexOf(query) !== -1;
    });
  }

  function renderChatList() {
    var list = document.getElementById('chatList');
    if (!list) return;
    updateListSummary();
    var items = filteredChats();
    if (!chats.length) {
      list.innerHTML = '<div class="crm-chat-list-state"><strong>' + window.CRM.i18n.t('chat.list_empty_title', 'Чатов пока нет') + '</strong><span>' + window.CRM.i18n.t('chat.list_empty_text', 'Создайте первый диалог с коллегой.') + '</span></div>';
      return;
    }
    if (!items.length) {
      list.innerHTML = '<div class="crm-chat-list-state"><strong>' + window.CRM.i18n.t('chat.list_no_results_title', 'Ничего не найдено') + '</strong><span>' + window.CRM.i18n.t('chat.list_no_results_text', 'Измените поисковый запрос.') + '</span></div>';
      return;
    }
    list.innerHTML = items.map(function (chat) {
      var id = String(chat.public_id || '');
      var unread = Number(chat.unread || 0) || 0;
      var active = id && id === selectedChatId;
      var title = chatTitle(chat);
      var isAi = (chat.type === 'ai_agent');
      var icon = isAi ? '<i class="fa-solid fa-robot me-1 text-primary" aria-hidden="true"></i>' : '';
      return '<button type="button" class="crm-chat-item' + (active ? ' is-active' : '') + (unread ? ' has-unread' : '') + (Number(chat.is_favorite || 0) ? ' is-favorite' : '') + (isAi ? ' is-ai-agent' : '') + '" data-chat-id="' + esc(id) + '" role="listitem" aria-current="' + (active ? 'true' : 'false') + '" title="' + esc(window.CRM.i18n.t('chat.open_chat_title', 'Открыть чат: ') + title) + '" aria-label="' + esc(window.CRM.i18n.t('chat.open_chat_aria', 'Открыть чат: ') + title) + '">'
        + '<span class="crm-chat-item-main"><span class="crm-chat-item-kicker">' + icon + esc(chatTypeLabel(chat)) + (Number(chat.is_favorite || 0) ? ' · ' + window.CRM.i18n.t('chat.badge_favorite', 'избранный') : '') + (isMuted(chat) ? ' · ' + window.CRM.i18n.t('chat.badge_muted', 'без уведомлений') : '') + '</span><strong>' + esc(title) + '</strong><small>' + esc(lastMessageText(chat)) + '</small></span>'
        + '<span class="crm-chat-item-meta">' + (formatTime(chat.last_message_at) ? '<small>' + esc(formatTime(chat.last_message_at)) + '</small>' : '') + (unread ? '<b>' + unread + '</b>' : '') + (Number(chat.is_favorite || 0) ? '<i class="fa-solid fa-star" aria-hidden="true"></i>' : '') + '</span>'
        + '</button>';
    }).join('');
  }

  function setSelectedChatId(id, updateUrl) {
    selectedChatId = String(id || '');
    if (updateUrl !== false) {
      var url = new URL(window.location.href);
      if (selectedChatId) url.searchParams.set('id', selectedChatId); else url.searchParams.delete('id');
      window.history.replaceState({}, '', url.toString());
    }
    renderChatList();
  }

  async function loadChats(options) {
    options = options || {};
    if (!window.CRM || !window.CRM.api) { window.setTimeout(function () { loadChats(options); }, 200); return; }
    var list = document.getElementById('chatList');
    if (list && !options.silent) list.innerHTML = '<div class="crm-chat-list-state">' + window.CRM.i18n.t('chat.loading_chats', 'Загрузка чатов...') + '</div>';
    try {
      var env = await request('api/v1/chats', { method: 'GET' });
      chats = (env.data && env.data.items) || [];
      if (currentChat && env.data && env.data.ai_assistant) currentChat.ai_assistant = env.data.ai_assistant;
      if (selectedChatId && selectedChatId !== urlChatId && !chats.some(function (chat) { return String(chat.public_id) === selectedChatId; })) setSelectedChatId('', true);
      if (!selectedChatId && chats.length && !chatSearch) {
        setSelectedChatId(String(chats[0].public_id || ''), true);
        loadMessages(selectedChatId, { initial: true });
      }
      renderChatList();
      if (options.initial && selectedChatId) selectChat(selectedChatId, { updateUrl: false });
    } catch (error) {
      if (list) list.innerHTML = '<div class="crm-chat-list-state is-error"><strong>' + window.CRM.i18n.t('chat.load_error_title', 'Не удалось загрузить чаты') + '</strong><span>' + window.CRM.i18n.t('chat.load_error_text', 'Обновите страницу или повторите позже.') + '</span></div>';
    }
  }

  var aiDrivers = {};
  var aiRuns = {};
  var aiRunExpanded = {};
  var aiRunCooldownTimers = {};
  var chatDrafts = {};
  var pendingAiSends = {};
  function aiLabel(key, fallback) { return window.CRM.i18n.t('chat.ai_run_' + key, fallback); }

  function renderAiRun(chatId, run) {
    if (selectedChatId !== chatId) return;
    var box = document.getElementById('msgArea');
    var live = box && box.querySelector('[data-ai-live-progress]');
    var working = run && ['queued', 'running', 'cancelling'].indexOf(run.status) >= 0;
    if (!working && live) live.remove();
    if (working && box) {
      if (!live) {
        live = document.createElement('article');
        live.className = 'crm-chat-message is-ai-progress';
        live.setAttribute('data-ai-live-progress', '');
        live.setAttribute('aria-live', 'polite');
        box.appendChild(live);
      }
      live.innerHTML = '<div class="crm-chat-message-meta"><strong>' + esc(aiLabel('assistant', 'AI Ассистент'))
        + '</strong></div><p>' + esc(run.progress || aiLabel('working', 'Выполняю задачу')) + '</p>';
    }
    var panel = document.getElementById('aiRunPanel');
    if (!panel) return;
    if (!run) { panel.hidden = true; return; }
    if (run.status === 'completed' && (!run.reply_chat_public_id || run.reply_chat_public_id === chatId)) {
      panel.hidden = true;
      return;
    }
    panel.hidden = false;
    if (aiRunCooldownTimers[run.public_id]) {
      window.clearTimeout(aiRunCooldownTimers[run.public_id]);
      delete aiRunCooldownTimers[run.public_id];
    }
    var labels = {
      queued: aiLabel('working', 'Выполняю задачу'), running: aiLabel('working', 'Выполняю задачу'), cancelling: aiLabel('stopping', 'Останавливаю после текущего действия'),
      completed: aiLabel('completed', 'Задача выполнена'), waiting_input: aiLabel('waiting', 'Нужно уточнение'),
      cancelled: aiLabel('cancelled', 'Выполнение остановлено'),
      waiting_confirmation: aiLabel('confirmation', 'Нужно подтвердить изменения'),
      failed: aiLabel('saved', 'Прогресс сохранён'), paused: aiLabel('saved', 'Прогресс сохранён'),
      interrupted: aiLabel('interrupted', 'Выполнение прервалось — прогресс сохранён')
    };
    var confirmation = run.confirmation;
    var active = ['queued', 'running', 'cancelling'].indexOf(run.status) >= 0;
    var retryAfter = Math.max(0, (Number(run.retry_at || 0) * 1000 - Date.now()));
    var retrySeconds = Math.ceil(retryAfter / 1000);
    var runError = run.error || '';
    var budgetErrors = {
      AI_RATE_LIMITED: 'Превышен временный лимит запросов AI. Прогресс сохранён.',
      AI_COST_LIMIT_EXCEEDED: 'Достигнут дневной лимит использования AI. Прогресс сохранён.',
      AI_BUSY: 'AI сейчас занят другими запросами. Прогресс сохранён.',
      AI_BUDGET_UNAVAILABLE: 'Не удалось проверить лимит AI. Прогресс сохранён; попробуйте позже.',
      AI_BUDGET_INVALID_REQUEST: 'Контекст запроса слишком велик. Прогресс сохранён; отправьте более короткий запрос.'
    };
    if (budgetErrors[run.error_code]) runError = budgetErrors[run.error_code];
    if (retrySeconds > 0) runError += (runError ? ' ' : '') + 'Продолжение будет доступно через ' + retrySeconds + ' сек.';
    // Keep actionable failure and cooldown reasons visible on first render.
    // Otherwise the collapsed summary only says "Progress saved" and the user
    // cannot tell why the assistant stopped or when it can continue.
    if (run.status === 'waiting_confirmation') {
      aiRunExpanded[run.public_id] = true;
    } else if (typeof aiRunExpanded[run.public_id] === 'undefined' && runError) {
      aiRunExpanded[run.public_id] = true;
    }
    if (retryAfter > 0 && run.status === 'paused') {
      aiRunCooldownTimers[run.public_id] = window.setTimeout(function () {
        delete aiRunCooldownTimers[run.public_id];
        if (aiRuns[chatId] && aiRuns[chatId].public_id === run.public_id) renderAiRun(chatId, aiRuns[chatId]);
      }, Math.min(retryAfter + 50, 2147483647));
    }
    var plan = Array.isArray(run.plan) ? run.plan : [];
    var done = plan.filter(function (step) { return step.status === 'done'; }).length;
    panel.innerHTML = '<details data-ai-run-details' + (aiRunExpanded[run.public_id] ? ' open' : '') + '>'
      + '<summary class="small" style="cursor:pointer">'
      + '<strong>' + (active ? '<span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>' : '')
      + esc(labels[run.status] || run.status) + '</strong>'
      + '<span class="text-muted float-end">' + (plan.length ? done + ' / ' + plan.length : '') + '</span></summary>'
      + (plan.length ? '<progress class="w-100 mt-2" max="' + plan.length + '" value="' + done + '" aria-label="' + esc(aiLabel('plan', 'План выполнения')) + '"></progress>' : '')
      + '<ol class="small mb-1 mt-2">' + plan.map(function (step) {
        return '<li class="mb-1">' + (step.status === 'done' ? '✓ ' : step.status === 'in_progress' ? '→ ' : '')
          + esc(step.title) + (step.evidence ? '<div class="text-muted">' + esc(step.evidence) + '</div>' : '') + '</li>';
      }).join('') + '</ol>'
      + (run.reply_chat_public_id && run.reply_chat_public_id !== chatId ? '<p class="small mt-2"><a href="index.php?route=chat&amp;id=' + encodeURIComponent(run.reply_chat_public_id) + '">' + esc(aiLabel('private_reply', 'Открыть личный ответ ассистента')) + '</a></p>' : '')
      + (confirmation ? '<div class="my-2"><p class="small">' + esc(aiLabel('confirmation_hint', 'Изменения будут выполнены только после вашего подтверждения. Проверьте каждое действие.')) + '</p>' + (confirmation.operations || []).map(function (operation) {
        var args = operation.arguments || {};
        var verb = args.action && args.action.indexOf('delete') === 0 ? 'delete' : args.action && args.action.indexOf('update') === 0 ? 'update' : 'create';
        var title = aiLabel('change_' + verb, verb === 'delete' ? 'Удалить' : verb === 'update' ? 'Изменить' : 'Создать');
        var target = args.title || args.name || args.public_id || args.task_public_id || args.project_public_id || '';
        var labels = { title: 'task_form.title', description: 'task_form.description', status: 'tasks.col_status', priority: 'tasks.col_priority', assignee_user_public_id: 'tasks.col_assignee', project_public_id: 'tasks.col_project' };
        return '<details class="mb-2" open><summary>' + esc(title + (target ? ': ' + target : '')) + '</summary><dl class="small mt-2 mb-2">' + Object.keys(args).filter(function (key) { return key !== 'action'; }).map(function (key) {
          var value = typeof args[key] === 'object' ? JSON.stringify(args[key]) : String(args[key]);
          var field = labels[key] ? window.CRM.i18n.t(labels[key], key.replace(/_/g, ' ')) : key.replace(/_/g, ' ');
          return '<dt>' + esc(field) + '</dt><dd style="overflow-wrap:anywhere;white-space:pre-wrap">' + esc(value) + '</dd>';
        }).join('') + '</dl></details>';
      }).join('') + (confirmation.expires_at * 1000 < Date.now() ? '<p class="small text-danger">' + esc(aiLabel('confirmation_expired', 'Срок подтверждения истёк. Отклоните предложение и отправьте запрос заново.')) + '</p>' : '') + '<div class="d-flex flex-wrap gap-2"><button type="button" class="btn crm-btn-primary crm-btn-compact" data-ai-run-action="confirm"' + (confirmation.expires_at * 1000 < Date.now() ? ' disabled' : '') + '>' + esc(aiLabel('confirm', 'Подтвердить изменения')) + '</button><button type="button" class="btn crm-btn-secondary crm-btn-compact" data-ai-run-action="cancel">' + esc(aiLabel('reject', 'Отклонить')) + '</button></div></div>' : '')
      + (run.progress ? '<div class="small">' + esc(run.progress) + '</div>' : '')
      + (runError ? '<div class="small text-danger mt-1">' + esc(runError) + '</div>' : '')
      + (active ? '<button type="button" class="btn crm-btn-secondary crm-btn-compact mt-2" data-ai-run-action="cancel">' + esc(aiLabel('stop', 'Остановить')) + '</button>' : '')
      + (['paused', 'failed', 'interrupted'].indexOf(run.status) >= 0 && retryAfter <= 0
        ? '<button type="button" class="btn crm-btn-primary crm-btn-compact mt-2" data-ai-run-action="resume">' + esc(aiLabel('resume', 'Продолжить')) + '</button>' : '') + '</details>';
    panel.querySelector('[data-ai-run-details]').addEventListener('toggle', function (event) {
      aiRunExpanded[run.public_id] = event.currentTarget.open;
    });
    panel.querySelectorAll('[data-ai-run-action]').forEach(function (button) {
      button.addEventListener('click', async function () {
        button.disabled = true;
        try {
          var env = await request('api/v1/chats/' + encodeURIComponent(chatId) + '/ai-run/step', {
            method: 'POST', body: { run_public_id: run.public_id, action: button.dataset.aiRunAction, confirmation_token: button.dataset.aiRunAction === 'confirm' && confirmation ? confirmation.token : '' }, timeoutMs: 120000
          });
          aiRuns[chatId] = env.data.run;
          renderAiRun(chatId, aiRuns[chatId]);
          driveAiRun(chatId);
        } catch (error) {
          button.disabled = false;
          setSendError(aiLabel('connection', 'Нет связи. Прогресс сохранён; переподключаюсь.'));
        }
      });
    });
  }

  async function recoverAiRun(chatId) {
    try {
      var env = await request('api/v1/chats/' + encodeURIComponent(chatId) + '/ai-run', { method: 'GET' });
      aiRuns[chatId] = env.data.run;
      renderAiRun(chatId, aiRuns[chatId]);
      driveAiRun(chatId);
    } catch (error) { /* A later refresh retries status discovery. */ }
  }

  async function driveAiRun(chatId) {
    if (aiDrivers[chatId]) return;
    aiDrivers[chatId] = true;
    try {
      var connectionFailures = 0;
      while (aiRuns[chatId] && ['queued', 'running', 'cancelling', 'interrupted'].indexOf(aiRuns[chatId].status) >= 0) {
        var run = aiRuns[chatId];
        try {
          var env;
          if (run.retry_at && run.retry_at * 1000 > Date.now()) {
            await new Promise(function (resolve) { window.setTimeout(resolve, Math.min(15000, run.retry_at * 1000 - Date.now())); });
            var retryEnv = await request('api/v1/chats/' + encodeURIComponent(chatId) + '/ai-run', { method: 'GET' });
            aiRuns[chatId] = retryEnv.data.run;
            renderAiRun(chatId, aiRuns[chatId]);
            continue;
          }
          if (run.status === 'running' || run.status === 'cancelling') {
            await new Promise(function (resolve) { window.setTimeout(resolve, 1500); });
            env = await request('api/v1/chats/' + encodeURIComponent(chatId) + '/ai-run', { method: 'GET' });
          } else {
            env = await request('api/v1/chats/' + encodeURIComponent(chatId) + '/ai-run/step', {
              method: 'POST', body: { run_public_id: run.public_id, action: 'step' }, timeoutMs: 120000
            });
          }
          aiRuns[chatId] = env.data.run;
          var completedSource = aiRuns[chatId] && aiRuns[chatId].status === 'completed'
            ? findMessage(aiRuns[chatId].message_public_id) : null;
          if (selectedChatId === chatId && completedSource
            && /^(?:\/clear|\/reset|очистить|сброс)$/iu.test(String(completedSource.text || '').trim())) {
            allOlderLoaded = true;
            renderMessages([]);
          }
          if (aiRuns[chatId] && aiRuns[chatId].status === 'queued' && aiRuns[chatId].step_count === run.step_count) {
            await new Promise(function (resolve) { window.setTimeout(resolve, 1000); });
            var headEnv = await request('api/v1/chats/' + encodeURIComponent(chatId) + '/ai-run', { method: 'GET' });
            aiRuns[chatId] = headEnv.data.run;
          }
          if (aiRuns[chatId] && ['completed', 'cancelled', 'waiting_input'].indexOf(aiRuns[chatId].status) >= 0) {
            var nextEnv = await request('api/v1/chats/' + encodeURIComponent(chatId) + '/ai-run', { method: 'GET' });
            aiRuns[chatId] = nextEnv.data.run;
          }
          connectionFailures = 0;
          renderAiRun(chatId, aiRuns[chatId]);
          if (selectedChatId === chatId) await syncMessagesAfterLocalChange('append');
          // Delay failed provider retries to avoid exhausting rate/cost limits.
          if (aiRuns[chatId] && aiRuns[chatId].error) await new Promise(function (resolve) { window.setTimeout(resolve, 3000); });
        } catch (error) {
          connectionFailures++;
          if (selectedChatId === chatId) setSendError(aiLabel('connection', 'Нет связи. Прогресс сохранён; переподключаюсь.'));
          await new Promise(function (resolve) { window.setTimeout(resolve, Math.min(15000, connectionFailures * 3000)); });
          try {
            var statusEnv = await request('api/v1/chats/' + encodeURIComponent(chatId) + '/ai-run', { method: 'GET' });
            aiRuns[chatId] = statusEnv.data.run;
          } catch (ignored) { /* Retry while the page remains open. */ }
        }
      }
      if (selectedChatId === chatId) {
        renderAiRun(chatId, aiRuns[chatId]);
        await syncMessagesAfterLocalChange('append');
        await loadChats({ silent: true });
      }
    } finally {
      aiDrivers[chatId] = false;
    }
  }

  function renderConversationShell(chat) {
    var area = document.getElementById('chatArea');
    if (!area) return;
    currentChat = chat;
    var isAi = (chat && chat.type === 'ai_agent');
    var participants = Array.isArray(chat.participants) ? chat.participants : [];
    var participantText = isAi ? window.CRM.i18n.t('chat.ai_copilot_assistant', 'Персональный ассистент') : (participants.length + ' ' + plural(participants.length, window.CRM.i18n.t('chat.participant_one', 'участник'), window.CRM.i18n.t('chat.participant_few', 'участника'), window.CRM.i18n.t('chat.participant_many', 'участников')));
    var isStandalone = (String(chat.created_by_user_id || '') !== '');
    var isArchived = (chat.is_archived || !!chat.archived_at);
    var placeholder = isAi ? window.CRM.i18n.t('chat.placeholder_ai_message', 'Спросите AI-ассистента о задачах, проектах или базе знаний...') : window.CRM.i18n.t('chat.placeholder_message', 'Сообщение...');
    var hint = isAi ? window.CRM.i18n.t('chat.ai_compose_hint', 'Enter — отправить запрос AI-ассистенту, Shift+Enter — новая строка.') : window.CRM.i18n.t('chat.compose_hint', 'Enter — отправить, Shift+Enter — новая строка. @логин — упоминание.');
    var chipsHtml = '';
    if (isAi && !isArchived && chat.ai_assistant && chat.ai_assistant.available) {
      chipsHtml = '<div class="crm-chat-quick-chips d-flex flex-wrap gap-1 mb-2" id="aiQuickChips">'
        + '<button type="button" class="btn btn-sm py-0 px-2" data-ai-chip="Мои задачи"><i class="fa-solid fa-list-check me-1" aria-hidden="true"></i>' + esc(window.CRM.i18n.t('chat.chip_my_tasks', 'Мои задачи')) + '</button>'
        + '<button type="button" class="btn btn-sm py-0 px-2" data-ai-chip="Проекты"><i class="fa-solid fa-folder-tree me-1" aria-hidden="true"></i>' + esc(window.CRM.i18n.t('chat.chip_projects', 'Проекты')) + '</button>'
        + '<button type="button" class="btn btn-sm py-0 px-2" data-ai-chip="Что запланировано на сегодня?"><i class="fa-regular fa-calendar-check me-1" aria-hidden="true"></i>' + esc(window.CRM.i18n.t('chat.chip_my_day', 'Мой день')) + '</button>'
        + '<button type="button" class="btn btn-sm py-0 px-2" data-ai-chip="/help"><i class="fa-solid fa-circle-question me-1" aria-hidden="true"></i>' + esc(window.CRM.i18n.t('chat.chip_help', 'Справка')) + '</button>'
        + '<button type="button" class="btn btn-sm py-0 px-2 text-danger" data-ai-chip="/clear"><i class="fa-solid fa-eraser me-1" aria-hidden="true"></i>' + esc(window.CRM.i18n.t('chat.chip_clear', 'Очистить')) + '</button>'
        + '</div>';
    }
    area.innerHTML = '<div class="crm-chat-conversation-head">'
      + '<div class="crm-chat-head-main"><div class="crm-chat-conversation-type">' + esc(chatTypeLabel(chat)) + (isArchived ? ' · ' + window.CRM.i18n.t('chat.state_archived', 'Архив') : '') + '</div><h2>' + esc(chatTitle(chat)) + '</h2><button type="button" class="crm-chat-participants-link" id="chatParticipantsBtn" title="' + esc(window.CRM.i18n.t('chat.btn_participants_title', 'Показать участников чата')) + '" aria-label="' + esc(window.CRM.i18n.t('chat.btn_participants_aria', 'Показать участников чата')) + '">' + esc(participantText) + '</button></div>'
      + '<div class="crm-chat-head-actions">'
      + (isStandalone && !isAi ? (isArchived ? '<button class="btn crm-btn-primary crm-btn-compact" type="button" id="restoreChatBtn" title="' + esc(window.CRM.i18n.t('chat.btn_restore_title', 'Восстановить чат')) + '" aria-label="' + esc(window.CRM.i18n.t('chat.btn_restore_aria', 'Восстановить чат')) + '"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i><span class="d-none d-md-inline"> ' + esc(window.CRM.i18n.t('chat.btn_restore', 'Восстановить')) + '</span></button>' : '<button class="btn crm-btn-danger-soft crm-btn-compact" type="button" id="archiveChatBtn" title="' + esc(window.CRM.i18n.t('chat.btn_archive_title', 'Архивировать чат')) + '" aria-label="' + esc(window.CRM.i18n.t('chat.btn_archive_aria', 'Архивировать чат')) + '"><i class="fa-solid fa-box-archive" aria-hidden="true"></i><span class="d-none d-md-inline"> ' + esc(window.CRM.i18n.t('chat.btn_archive', 'В архив')) + '</span></button>') : '')
      + '<button class="btn crm-icon-btn" type="button" id="favoriteChatBtn" title="' + esc((Number(chat.is_favorite || 0) ? window.CRM.i18n.t('chat.btn_unfavorite_title', 'Убрать из избранного') : window.CRM.i18n.t('chat.btn_favorite_title', 'В избранное'))) + '" aria-label="' + esc((Number(chat.is_favorite || 0) ? window.CRM.i18n.t('chat.btn_unfavorite_aria', 'Убрать чат из избранного') : window.CRM.i18n.t('chat.btn_favorite_aria', 'Добавить чат в избранное'))) + '"><i class="' + (Number(chat.is_favorite || 0) ? 'fa-solid' : 'fa-regular') + ' fa-star" aria-hidden="true"></i></button>'
      + '<button class="btn crm-icon-btn" type="button" id="muteChatBtn" title="' + esc((isMuted(chat) ? window.CRM.i18n.t('chat.btn_unmute_title', 'Включить уведомления') : window.CRM.i18n.t('chat.btn_mute_title', 'Отключить уведомления'))) + '" aria-label="' + esc((isMuted(chat) ? window.CRM.i18n.t('chat.btn_unmute_aria', 'Включить уведомления чата') : window.CRM.i18n.t('chat.btn_mute_aria', 'Отключить уведомления чата'))) + '"><i class="fa-solid ' + (isMuted(chat) ? 'fa-bell-slash' : 'fa-bell') + '" aria-hidden="true"></i></button>'
      + '<button class="btn crm-btn-muted d-md-none" type="button" id="backToChatsBtn" aria-label="' + esc(window.CRM.i18n.t('chat.btn_back_aria', 'Вернуться к списку чатов')) + '">' + esc(window.CRM.i18n.t('chat.btn_back', 'К списку')) + '</button></div>'
      + '</div>'
      + '<div class="crm-chat-messages" id="msgArea" aria-live="polite"><div class="crm-chat-list-state">' + window.CRM.i18n.t('chat.loading_messages', 'Загрузка сообщений...') + '</div></div>'
      + (!isArchived ? '<section id="aiRunPanel" class="px-3 py-2 border-top" style="max-height:240px;overflow:auto" aria-live="polite" hidden></section>' : '')
      + (isArchived ? '' : '<div class="crm-chat-compose"><div class="text-danger small d-none" id="chatSendError" aria-live="polite"></div><div class="crm-chat-reply-preview d-none" id="replyPreview"></div>'
      + chipsHtml
      + '<div id="mentionPopup" class="crm-chat-mention-popup d-none" role="listbox" aria-label="' + window.CRM.i18n.t('chat.mention_popup_aria', 'Упомянуть участника') + '"></div><div class="crm-chat-picker d-none" id="emojiPicker"></div>'
      + '<div class="crm-chat-compose-row"><button class="btn crm-icon-btn" type="button" id="attachChatFileBtn" aria-label="' + window.CRM.i18n.t('chat.btn_attach_aria', 'Прикрепить файл') + '" title="' + window.CRM.i18n.t('chat.btn_attach_title', 'Прикрепить файл') + '"><i class="fa-solid fa-paperclip" aria-hidden="true"></i></button><button class="btn crm-icon-btn" type="button" id="knowledgeChatBtn" aria-label="' + window.CRM.i18n.t('chat.btn_knowledge_aria', 'Вставить страницу базы знаний') + '" title="' + window.CRM.i18n.t('chat.btn_knowledge_title', 'База знаний') + '"><i class="fa-solid fa-book-open" aria-hidden="true"></i></button><button class="btn crm-icon-btn" type="button" id="emojiChatBtn" aria-label="' + window.CRM.i18n.t('chat.btn_emoji_aria', 'Эмоджи и стикеры') + '" title="' + window.CRM.i18n.t('chat.btn_emoji_title', 'Эмоджи и стикеры') + '" aria-expanded="false" aria-controls="emojiPicker"><i class="fa-regular fa-face-smile" aria-hidden="true"></i></button><input class="d-none" type="file" id="chatFileInput" accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,.txt,.csv,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.zip,image/jpeg,image/png,image/gif,image/webp,application/pdf,text/plain,text/csv,application/zip"><label class="visually-hidden" for="msgInput">' + window.CRM.i18n.t('chat.msg_input_label', 'Сообщение') + '</label><textarea class="form-control crm-chat-message-input" id="msgInput" rows="1" maxlength="4000" placeholder="' + esc(placeholder) + '"></textarea><button class="btn crm-btn-primary crm-chat-send-btn" type="button" id="sendChatMessageBtn" disabled aria-label="' + window.CRM.i18n.t('chat.btn_send_aria', 'Отправить сообщение') + '" title="' + window.CRM.i18n.t('chat.btn_send_title', 'Отправить сообщение') + '"><i class="fa-solid fa-paper-plane" aria-hidden="true"></i></button></div><div class="crm-chat-compose-hint">' + esc(hint) + '</div></div>')
      + '</div>';
    renderedChatId = selectedChatId;
    bindComposer();
    bindChatHeader(chat);
    var back = document.getElementById('backToChatsBtn');
    if (back) back.addEventListener('click', function () { document.getElementById('chatRoot').classList.remove('is-conversation-open'); });
  }

  function renderReplyQuote(message) {
    if (window.CRM && window.CRM.chat) return window.CRM.chat.renderReplyQuote(message, findMessage);
    var sender = esc(message.reply_sender_name || message.reply_sender_login || window.CRM.i18n.t('chat.reply_default_sender', 'Сообщение'));
    var text = message.reply_text;
    if (text != null && text !== '') return '<strong>' + sender + '</strong><span>' + esc(text) + '</span>';
    var original = findMessage(message.reply_public_id);
    if (original) {
      if (original.deleted_at) return '<strong>' + sender + '</strong><span class="crm-chat-deleted-text">' + window.CRM.i18n.t('chat.msg_deleted', 'Сообщение удалено') + '</span>';
      if (original.text && original.text.trim()) return '<strong>' + sender + '</strong><span>' + esc(original.text) + '</span>';
      var attachments = Array.isArray(original.attachments) ? original.attachments : [];
      if (attachments.length) {
        var names = attachments.map(function (f) { return esc(f.original_name || window.CRM.i18n.t('chat.file_default', 'Файл')); }).slice(0, 3).join(', ');
        if (attachments.length > 3) names += ' ' + window.CRM.i18n.t('chat.and_more', 'и ещё') + ' ' + (attachments.length - 3);
        return '<strong>' + sender + '</strong><span><i class="fa-solid fa-paperclip" aria-hidden="true"></i> ' + names + '</span>';
      }
    }
    return '<strong>' + sender + '</strong><span>' + window.CRM.i18n.t('chat.no_text', 'Без текста') + '</span>';
  }

  function messageNumericId(message) {
    return Number(message && (message.message_seq || message.id) ? (message.message_seq || message.id) : 0) || 0;
  }

  function updateLastMessageId(messages) {
    lastMessageId = (messages || []).reduce(function (max, message) {
      return Math.max(max, messageNumericId(message));
    }, lastMessageId || 0);
  }

  function updateOldestMessageId(messages) {
    (messages || []).forEach(function (message) {
      var id = messageNumericId(message);
      if (id > 0 && (oldestMessageId === 0 || id < oldestMessageId)) oldestMessageId = id;
    });
  }

  function renderOlderBarHtml() {
    if (allOlderLoaded) {
      return '<span class="crm-chat-older-end">' + window.CRM.i18n.t('chat.no_more_messages', 'Начало переписки') + '</span>';
    }
    return '<button type="button" id="loadOlderBtn" class="crm-chat-older-btn">' + window.CRM.i18n.t('chat.load_older', 'Показать более ранние сообщения') + '</button>';
  }

  function bindOlderBar() {
    var btn = document.getElementById('loadOlderBtn');
    if (btn) btn.addEventListener('click', loadOlderMessages);
  }

  function refreshOlderBar() {
    var bar = document.getElementById('chatOlderBar');
    if (!bar) return;
    bar.innerHTML = renderOlderBarHtml();
    bindOlderBar();
  }

  function prependMessages(messages) {
    var box = document.getElementById('msgArea');
    if (!box || !messages.length) return;
    currentMessages = messages.concat(currentMessages);
    updateLastMessageId(messages);
    updateOldestMessageId(messages);
    var html = messages.map(renderMessage).join('');
    var bar = document.getElementById('chatOlderBar');
    if (bar) {
      bar.insertAdjacentHTML('afterend', html);
    } else {
      box.insertAdjacentHTML('afterbegin', html);
    }
    bindMessageActions(box);
  }

  async function loadOlderMessages() {
    if (!selectedChatId || loadingOlder || allOlderLoaded || !oldestMessageId) return;
    loadingOlder = true;
    var box = document.getElementById('msgArea');
    var btn = document.getElementById('loadOlderBtn');
    var scrollHeightBefore = box ? box.scrollHeight : 0;
    if (btn) { btn.disabled = true; btn.textContent = window.CRM.i18n.t('chat.loading_older', 'Загрузка...'); }
    try {
      var env = await request('api/v1/chats/' + encodeURIComponent(selectedChatId) + '/messages', { method: 'GET', query: { before_id: oldestMessageId, limit: 50 } });
      var items = (env.data && env.data.items) || [];
      if (items.length < 50) allOlderLoaded = true;
      if (items.length) {
        prependMessages(items);
        if (box) box.scrollTop += box.scrollHeight - scrollHeightBefore;
      }
      refreshOlderBar();
    } catch (error) {
      if (btn) { btn.disabled = false; btn.textContent = window.CRM.i18n.t('chat.load_older', 'Показать более ранние сообщения'); }
    } finally {
      loadingOlder = false;
    }
  }

  function copyText(text) {
    if (navigator.clipboard && window.isSecureContext) {
      return navigator.clipboard.writeText(text);
    }
    return new Promise(function (resolve, reject) {
      var ta = document.createElement('textarea');
      ta.value = text;
      ta.style.position = 'fixed';
      ta.style.opacity = '0';
      document.body.appendChild(ta);
      ta.focus();
      ta.select();
      try { document.execCommand('copy'); resolve(); } catch (error) { reject(error); }
      document.body.removeChild(ta);
    });
  }

  function messageRevisionKey(message) {
    return [
      message && message.public_id || '',
      message && message.text || '',
      message && message.edited_at || '',
      message && message.deleted_at || '',
      message && message.reply_public_id || '',
      message && message.sender_name || '',
      message && message.sender_login || '',
      message && message.created_at || '',
      message && message.is_optimistic ? 'pending' : 'confirmed',
      JSON.stringify(message && message.attachments || [])
    ].join('|');
  }

  function isNearBottom(box) {
    return !box || (box.scrollHeight - box.scrollTop - box.clientHeight) < 96;
  }

  function renderMessageMoreMenu(message, canEdit, canDelete) {
    if (window.CRM && window.CRM.chat) return window.CRM.chat.renderMessageMoreMenu(message, canEdit, canDelete);
    var deleted = !!message.deleted_at;
    var mid = esc(message.public_id || '');
    var items = [];
    if (!deleted) {
      items.push('<button type="button" class="crm-chat-action crm-chat-more-item" role="menuitem" data-copy-message="' + mid + '" title="' + window.CRM.i18n.t('chat.btn_copy_title', 'Копировать сообщение') + '"><i class="fa-solid fa-copy" aria-hidden="true"></i><span>' + window.CRM.i18n.t('chat.btn_copy', 'Копировать') + '</span></button>');
    }
    if (canEdit) {
      items.push('<button type="button" class="crm-chat-action crm-chat-more-item" role="menuitem" data-edit-message="' + mid + '" title="' + window.CRM.i18n.t('chat.btn_edit_title', 'Изменить сообщение') + '"><i class="fa-solid fa-pen" aria-hidden="true"></i><span>' + window.CRM.i18n.t('chat.btn_edit', 'Изменить') + '</span></button>');
    }
    if (canDelete) {
      items.push('<button type="button" class="crm-chat-action crm-chat-more-item crm-chat-more-item--danger" role="menuitem" data-delete-message="' + mid + '" title="' + window.CRM.i18n.t('chat.btn_delete_title', 'Удалить сообщение') + '"><i class="fa-solid fa-trash-can" aria-hidden="true"></i><span>' + window.CRM.i18n.t('chat.btn_delete', 'Удалить') + '</span></button>');
    }
    items.push('<button type="button" class="crm-chat-action crm-chat-more-item" role="menuitem" data-create-knowledge="' + mid + '" title="' + window.CRM.i18n.t('chat.btn_create_knowledge_title', 'Создать страницу из сообщения') + '"><i class="fa-solid fa-file-lines" aria-hidden="true"></i><span>' + window.CRM.i18n.t('chat.btn_create_knowledge', 'Создать страницу') + '</span></button>');
    if (items.length === 0) return '';
    return '<div class="crm-chat-message-extra">'
      + '<button type="button" class="crm-chat-action crm-chat-more-btn" aria-haspopup="true" aria-expanded="false" aria-label="' + window.CRM.i18n.t('chat.btn_more_aria', 'Дополнительные действия') + '" title="' + window.CRM.i18n.t('chat.btn_more_aria', 'Дополнительные действия') + '" data-chat-more><i class="fa-solid fa-ellipsis-vertical" aria-hidden="true"></i></button>'
      + '<div class="crm-chat-more-menu" role="menu" hidden>' + items.join('') + '</div>'
      + '</div>';
  }

  function renderMessage(message) {
    if (currentChat && currentChat.type === 'ai_agent' && message.deleted_at) return '';
    if (window.CRM && window.CRM.chat) return window.CRM.chat.renderMessage(message, { findMessage: findMessage });
      var sender = message.sender_name || message.sender_login || window.CRM.i18n.t('chat.default_sender', 'Пользователь');
      var own = Number(message.is_own || 0) === 1;
      var deleted = !!message.deleted_at;
      var isOptimistic = !!message.is_optimistic;
      var canEdit = own && !deleted && !isOptimistic && canEditMessage(message);
      var canDelete = own && !deleted && !isOptimistic && canDeleteMessage(message);
      return '<article class="crm-chat-message' + (own ? ' is-own' : '') + (deleted ? ' is-deleted' : '') + (isOptimistic ? ' is-optimistic' : '') + '" data-message-id="' + esc(message.public_id || '') + '">'
        + '<div class="crm-chat-message-meta"><strong>' + esc(sender) + '</strong><time>' + esc(formatTime(message.created_at)) + (isOptimistic ? ' <span class="crm-chat-msg-status" title="' + window.CRM.i18n.t('chat.status_sending', 'Отправляется...') + '"><i class="fa-regular fa-clock ms-1"></i></span>' : '') + '</time></div>'
         + (message.reply_public_id ? '<button type="button" class="crm-chat-quote" data-scroll-message="' + esc(message.reply_public_id) + '" title="' + window.CRM.i18n.t('chat.btn_scroll_title', 'Перейти к исходному сообщению') + '" aria-label="' + window.CRM.i18n.t('chat.btn_scroll_aria', 'Перейти к исходному сообщению') + '">' + renderReplyQuote(message) + '</button>' : '')
        + (deleted ? '<div class="crm-chat-message-text crm-chat-deleted-text">' + window.CRM.i18n.t('chat.msg_deleted', 'Сообщение удалено') + '</div>' : '<div class="crm-chat-message-text">' + renderMessageText(message.text || '') + '</div>')
        + renderAttachments(Array.isArray(message.attachments) ? message.attachments : [])
        + '<div class="crm-chat-message-foot">'
        + (message.edited_at && !deleted ? '<button type="button" class="crm-chat-edited-marker" data-history-message="' + esc(message.public_id || '') + '" title="' + window.CRM.i18n.t('chat.btn_history_title', 'История изменений') + '" aria-label="' + window.CRM.i18n.t('chat.btn_history_aria', 'История изменений сообщения') + '">' + window.CRM.i18n.t('chat.msg_edited', 'изменено') + '</button>' : '')
        + (!isOptimistic ? '<button type="button" class="crm-chat-action crm-chat-quick-action" data-reply-message="' + esc(message.public_id || '') + '" title="' + window.CRM.i18n.t('chat.btn_reply_title', 'Ответить на сообщение') + '" aria-label="' + window.CRM.i18n.t('chat.btn_reply_aria', 'Ответить на сообщение') + '"><i class="fa-solid fa-reply" aria-hidden="true"></i><span>' + window.CRM.i18n.t('chat.btn_reply', 'Ответить') + '</span></button>' : '')
        + (!isOptimistic ? '<button type="button" class="crm-chat-action crm-chat-quick-action" data-create-task="' + esc(message.public_id || '') + '" title="' + window.CRM.i18n.t('chat.btn_create_task_title', 'Создать задачу из сообщения') + '" aria-label="' + window.CRM.i18n.t('chat.btn_create_task_aria', 'Создать задачу из сообщения') + '"><i class="fa-solid fa-list-check" aria-hidden="true"></i><span>' + window.CRM.i18n.t('chat.btn_create_task', 'Создать задачу') + '</span></button>' : '')
        + '</div>'
        + (!isOptimistic ? renderMessageMoreMenu(message, canEdit, canDelete) : '')
        + '</article>';
  }

  function renderMessages(messages) {
    var box = document.getElementById('msgArea');
    if (!box) return;
    currentMessages = messages;
    lastMessageId = 0;
    oldestMessageId = 0;
    updateLastMessageId(messages);
    updateOldestMessageId(messages);
    if (!messages.length) {
      box.innerHTML = '<div class="crm-chat-empty crm-chat-empty--small"><strong>' + window.CRM.i18n.t('chat.messages_empty_title', 'Сообщений пока нет') + '</strong><span>' + window.CRM.i18n.t('chat.messages_empty_text', 'Напишите первое сообщение в этом диалоге.') + '</span></div>';
      return;
    }
    var lastReadId = Number(currentChat && currentChat.last_read_seq) || 0;
    var hasRead = messages.some(function (message) { return messageNumericId(message) <= lastReadId; });
    var hasUnread = messages.some(function (message) { return messageNumericId(message) > lastReadId; });
    var showSeparator = lastReadId > 0 && hasRead && hasUnread;
    var separatorInserted = false;
    var html = '<div class="crm-chat-older" id="chatOlderBar">' + renderOlderBarHtml() + '</div>';
    html += messages.map(function (message) {
      var out = '';
      if (showSeparator && !separatorInserted && messageNumericId(message) > lastReadId) {
        separatorInserted = true;
        out = '<div class="crm-chat-new-messages"><span>' + window.CRM.i18n.t('chat.new_messages', 'Новые сообщения') + '</span></div>';
      }
      return out + renderMessage(message);
    }).join('');
    box.innerHTML = html;
    bindMessageActions();
    bindOlderBar();
    box.scrollTop = box.scrollHeight;
    scrollToMessageOnLoad();
  }

  function reorderAiMessages() {
    if (!currentChat || currentChat.type !== 'ai_agent') return;
    var box = document.getElementById('msgArea');
    if (!box) return;
    currentMessages.sort(function (a, b) {
      var aId = messageNumericId(a) || Number.MAX_SAFE_INTEGER;
      var bId = messageNumericId(b) || Number.MAX_SAFE_INTEGER;
      return aId - bId;
    });
    currentMessages.forEach(function (message) {
      var node = box.querySelector('[data-message-id="' + CSS.escape(message.public_id) + '"]');
      if (node) box.appendChild(node);
    });
    var typing = box.querySelector('#aiTypingIndicator');
    if (typing) box.appendChild(typing);
    var live = box.querySelector('[data-ai-live-progress]');
    if (live) box.appendChild(live);
  }

  function appendMessages(messages) {
    var box = document.getElementById('msgArea');
    if (!box || !messages.length) return;
    var known = new Set(currentMessages.map(function (message) { return String(message.public_id || ''); }));
    var fresh = messages.filter(function (message) {
      var publicId = String(message.public_id || '');
      return publicId && !known.has(publicId);
    });
    if (!fresh.length) return;
    if (!currentMessages.length || box.querySelector('.crm-chat-empty')) {
      renderMessages(currentMessages.concat(fresh));
      return;
    }
    var shouldStick = isNearBottom(box);
    currentMessages = currentMessages.concat(fresh);
    updateLastMessageId(fresh);
    var typingEl = box.querySelector('#aiTypingIndicator');
    var html = fresh.map(renderMessage).join('');
    if (typingEl) {
      typingEl.insertAdjacentHTML('beforebegin', html);
    } else {
      box.insertAdjacentHTML('beforeend', html);
    }
    bindMessageActions(box);
    reorderAiMessages();
    if (shouldStick) box.scrollTop = box.scrollHeight;
  }

  function syncVisibleMessages(messages) {
    var box = document.getElementById('msgArea');
    if (!box || !messages.length) return;
    var byId = new Map(currentMessages.map(function (message) { return [String(message.public_id || ''), message]; }));
    var changed = [];
    messages.forEach(function (message) {
      var id = String(message.public_id || '');
      if (!id) return;
      var current = byId.get(id);
      if (!current) {
        changed.push(message);
        return;
      }
      if (messageRevisionKey(current) !== messageRevisionKey(message)) {
        byId.set(id, message);
        changed.push(message);
      }
    });
    if (!changed.length) return;

    var shouldStick = isNearBottom(box);
    var fresh = [];
    changed.forEach(function (message) {
      var id = String(message.public_id || '');
      var existing = box.querySelector('[data-message-id="' + CSS.escape(id) + '"]');
      if (!existing) {
        fresh.push(message);
        return;
      }
      existing.outerHTML = renderMessage(message);
      var replacement = box.querySelector('[data-message-id="' + CSS.escape(id) + '"]');
      if (replacement) bindMessageActions(replacement);
    });
    currentMessages = currentMessages.map(function (message) {
      return byId.get(String(message.public_id || '')) || message;
    });
    if (fresh.length) appendMessages(fresh);
    reorderAiMessages();
    updateLastMessageId(messages);
    if (shouldStick) box.scrollTop = box.scrollHeight;
  }

  async function syncMessagesAfterLocalChange(mode) {
    if (!selectedChatId) return;
    if (mode === 'append' && lastMessageId > 0) {
      var afterEnv = await request('api/v1/chats/' + encodeURIComponent(selectedChatId) + '/messages', { method: 'GET', query: { after_id: lastMessageId, limit: 50 } });
      var fresh = (afterEnv.data && afterEnv.data.items) || [];
      if (fresh.length) {
        appendMessages(fresh);
        return;
      }
    }
    await refreshVisibleMessageState(selectedChatId);
  }

  function renderMessageText(text) {
    if (window.CRM && window.CRM.chat && typeof window.CRM.chat.renderMessageText === 'function') {
      return window.CRM.chat.renderMessageText(text);
    }
    var safe = esc(text).replace(/\n/g, '<br>');
    safe = safe.replace(/(^|\s)@([\p{L}\p{N}._-]{2,80})/gu, '$1<span class="crm-chat-mention">@$2</span>');
    safe = safe.replace(/\[стикер: ([^\]]+)\]/g, '<span class="crm-chat-sticker">$1</span>');
    safe = safe.replace(/\[gif: ([^\]]+)\]/g, '<span class="crm-chat-sticker">$1</span>');
    safe = safe.replace(/\[([^\]]+)\]\(((?:https?:\/\/|\/(?!\/)|(?:web\/)?index\.php\?)[^\s\)"'<>]+)\)/g, function (_, title, url) {
      return '<a href="' + url.replace(/"/g, '&quot;') + '" class="crm-chat-link" target="_blank" rel="noopener">' + title + '</a>';
    });
    safe = safe.replace(/kb:([a-zA-Z0-9_]+):([^<]*)/g, function(match, publicId, title) {
      title = (title || '').trim() || window.CRM.i18n.t('chat.knowledge_page', 'Knowledge page');
      return '<a href="index.php?route=knowledge-page&amp;id=' + encodeURIComponent(publicId) + '" class="crm-knowledge-chat-card" target="_blank" rel="noopener" title="' + window.CRM.i18n.t('chat.open_knowledge_title', 'Open in Knowledge Base') + ': ' + esc(title) + '">'
        + '<span class="crm-knowledge-chat-icon"><i class="fa-solid fa-book-open" aria-hidden="true"></i></span>'
        + '<span class="crm-knowledge-chat-info"><strong>' + esc(title) + '</strong><span>' + window.CRM.i18n.t('chat.knowledge_page_subtitle', 'Knowledge base page') + '</span></span>'
        + '<span class="crm-knowledge-chat-arrow"><i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i></span></a>';
    });
    return safe;
  }

  function renderAttachments(files) {
    if (window.CRM && window.CRM.chat) return window.CRM.chat.renderAttachments(files);
    if (!files.length) return '';
    return '<div class="crm-chat-attachments">' + files.map(function (file) {
      var url = file.download_url || '#';
      if (String(file.mime_type || '').indexOf('image/') === 0) return '<button type="button" class="crm-chat-image-attachment" data-image-url="' + esc(url) + '" data-image-name="' + esc(file.original_name || window.CRM.i18n.t('chat.image_default', 'Изображение')) + '" title="' + window.CRM.i18n.t('chat.open_image_title', 'Открыть изображение: ') + esc(file.original_name || window.CRM.i18n.t('chat.image_default', 'Изображение')) + '" aria-label="' + window.CRM.i18n.t('chat.open_image_aria', 'Открыть изображение: ') + esc(file.original_name || window.CRM.i18n.t('chat.image_default', 'Изображение')) + '"><img src="' + esc(url) + '" alt="' + esc(file.original_name || window.CRM.i18n.t('chat.image_default', 'Изображение')) + '"></button>';
      return '<a class="crm-chat-file-attachment" href="' + esc(url) + '" download title="' + window.CRM.i18n.t('chat.download_file_title', 'Скачать файл: ') + esc(file.original_name || window.CRM.i18n.t('chat.file_default', 'Файл')) + '" aria-label="' + window.CRM.i18n.t('chat.download_file_aria', 'Скачать файл: ') + esc(file.original_name || window.CRM.i18n.t('chat.file_default', 'Файл')) + '"><i class="fa-solid fa-file" aria-hidden="true"></i><span>' + esc(file.original_name || window.CRM.i18n.t('chat.file_default', 'Файл')) + '</span><small>' + esc(formatFileSize(file.size_bytes || 0)) + '</small></a>';
    }).join('') + '</div>';
  }

  function formatFileSize(bytes) {
    if (window.CRM && window.CRM.chat) return window.CRM.chat.formatFileSize(bytes);
    bytes = Number(bytes || 0);
    if (bytes >= 1048576) return (bytes / 1048576).toFixed(1) + ' ' + window.CRM.i18n.t('chat.file_size_mb', 'МБ');
    if (bytes >= 1024) return Math.round(bytes / 1024) + ' ' + window.CRM.i18n.t('chat.file_size_kb', 'КБ');
    return bytes + ' ' + window.CRM.i18n.t('chat.file_size_b', 'Б');
  }

  var messageAgeMs = (window.CRM && window.CRM.chat) ? window.CRM.chat.messageAgeMs : function (message) {
    var date = new Date(String(message.created_at || '').replace(' ', 'T'));
    if (Number.isNaN(date.getTime())) return Number.POSITIVE_INFINITY;
    return Math.max(0, Date.now() - date.getTime());
  };

  var canEditMessage = (window.CRM && window.CRM.chat) ? window.CRM.chat.canEditMessage : function (message) {
    if (message && message.can_edit !== undefined && message.can_edit !== null) {
      return Number(message.can_edit) === 1;
    }
    return messageAgeMs(message) <= 60 * 60 * 1000;
  };

  var canDeleteMessage = (window.CRM && window.CRM.chat) ? window.CRM.chat.canDeleteMessage : function (message) {
    if (message && message.can_delete !== undefined && message.can_delete !== null) {
      return Number(message.can_delete) === 1;
    }
    return messageAgeMs(message) <= 10 * 60 * 1000;
  };

  async function selectChat(id, options) {
    options = options || {};
    if (!id || loadingMessages) return;
    if (pollTimer) { window.clearTimeout(pollTimer); pollTimer = null; }
    setSelectedChatId(id, options.updateUrl !== false);
    document.getElementById('chatRoot').classList.add('is-conversation-open');
    await loadMessages(id, options);
  }

  async function loadMessages(id, options) {
    options = options || {};
    if (!id) return;
    if (loadingMessages) return;
    loadingMessages = true;
    try {
      var detailEnv = await request('api/v1/chats/' + encodeURIComponent(id), { method: 'GET' });
      var chat = detailEnv.data.chat || {};
      renderConversationShell(chat);
      if (chat.is_archived || chat.archived_at) {
        var archivedBox = document.getElementById('msgArea');
        if (archivedBox) archivedBox.innerHTML = '<div class="crm-chat-empty crm-chat-empty--small"><strong>' + window.CRM.i18n.t('chat.archived_chat_title', 'Чат в архиве') + '</strong><span>' + window.CRM.i18n.t('chat.archived_chat_text', 'Восстановите чат, чтобы продолжить переписку.') + '</span></div>';
        currentMessages = [];
        lastMessageId = 0;
        return;
      }
      var messagesEnv = await request('api/v1/chats/' + encodeURIComponent(id) + '/messages', { method: 'GET', query: { limit: 80 } });
      var loadedItems = (messagesEnv.data && messagesEnv.data.items) || [];
      allOlderLoaded = loadedItems.length < 80;
      renderMessages(loadedItems);
      if (chat.ai_assistant && chat.ai_assistant.available) recoverAiRun(id);
      markRead();
      loadChats({ silent: true });
    } catch (error) {
      if (id !== selectedChatId) return;
      if (error && (error.message === 'NOT_FOUND' || error.status === 404)) {
        setSelectedChatId('', true);
        currentChat = null;
        currentMessages = [];
        lastMessageId = 0;
      }
      var area = document.getElementById('chatArea');
      if (area) area.innerHTML = '<div class="crm-chat-empty"><strong>' + window.CRM.i18n.t('chat.open_error_title', 'Не удалось открыть чат') + '</strong><span>' + window.CRM.i18n.t('chat.open_error_text', 'Проверьте доступ или попробуйте позже.') + '</span></div>';
    } finally {
      loadingMessages = false;
    }
  }

  async function pollMessagesIncrementally() {
    if (!selectedChatId || pollingMessages || loadingMessages || !lastMessageId) return;
    var idAtStart = selectedChatId;
    pollingMessages = true;
    try {
      var messagesEnv = await request('api/v1/chats/' + encodeURIComponent(idAtStart) + '/messages', { method: 'GET', query: { after_id: lastMessageId, limit: 50 } });
      if (idAtStart !== selectedChatId) return;
      var items = (messagesEnv.data && messagesEnv.data.items) || [];
      if (items.length) {
        appendMessages(items);
        messageRevisionTick = 0;
        await markRead();
        await loadChats({ silent: true });
        return;
      }
      messageRevisionTick += 1;
      if (messageRevisionTick >= 5) {
        messageRevisionTick = 0;
        await refreshVisibleMessageState(idAtStart);
      }
    } catch (error) {
    } finally {
      pollingMessages = false;
    }
  }

  async function refreshVisibleMessageState(idAtStart) {
    if (!idAtStart || idAtStart !== selectedChatId) return;
    var messagesEnv = await request('api/v1/chats/' + encodeURIComponent(idAtStart) + '/messages', { method: 'GET', query: { limit: 80 } });
    if (idAtStart !== selectedChatId) return;
    syncVisibleMessages((messagesEnv.data && messagesEnv.data.items) || []);
  }

  function setSendError(text) {
    var el = document.getElementById('chatSendError');
    if (!el) return;
    el.textContent = text || '';
    el.classList.toggle('d-none', !text);
  }

  function bindComposer() {
    var input = document.getElementById('msgInput');
    var button = document.getElementById('sendChatMessageBtn');
    if (!input || !button) return;
    var draftChatId = selectedChatId;
    if (chatDrafts[draftChatId]) {
      input.value = chatDrafts[draftChatId].text;
      replyToMessage = chatDrafts[draftChatId].reply || null;
      renderReplyPreview();
    }
    function sync() {
      button.disabled = !input.value.trim();
      input.style.height = input.value ? 'auto' : '44px';
      if (input.value) input.style.height = Math.min(Math.max(44, input.scrollHeight), 120) + 'px';
      if (input.value.trim()) setSendError('');
    }
    input.addEventListener('input', function () {
      chatDrafts[draftChatId] = { text: input.value, reply: replyToMessage };
      sync();
    });
    input.addEventListener('keydown', function (event) {
      if (event.key === 'Enter' && !event.shiftKey) {
        event.preventDefault();
        sendMsg();
      }
    });
    button.addEventListener('click', sendMsg);
    document.getElementById('attachChatFileBtn').addEventListener('click', function () { document.getElementById('chatFileInput').click(); });
    document.getElementById('chatFileInput').addEventListener('change', uploadChatFile);
    var knowledgeBtn = document.getElementById('knowledgeChatBtn');
    if (knowledgeBtn) knowledgeBtn.addEventListener('click', openKnowledgePicker);
    document.getElementById('emojiChatBtn').addEventListener('click', toggleEmojiPicker);
    var chips = document.getElementById('aiQuickChips');
    if (chips) {
      chips.querySelectorAll('[data-ai-chip]').forEach(function (btn) {
        btn.addEventListener('click', function () {
          var prompt = btn.getAttribute('data-ai-chip');
          if (!prompt) return;
          var inp = document.getElementById('msgInput');
          if (inp) {
            inp.value = prompt;
            sendMsg();
          }
        });
      });
    }
    renderReplyPreview();
    renderEmojiPicker();
    bindMentionAutocomplete(input);
    sync();
  }

  function isAssistantRequest(text, reply) {
    var bot = currentChat && currentChat.ai_assistant;
    if (!bot || !bot.available) return false;
    var aliases = ['ai_agent', 'agent', bot.login].filter(Boolean).map(function (value) { return value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'); });
    if (new RegExp('(^|[^\\p{L}\\p{N}._@-])@(' + aliases.join('|') + ')(?![\\p{L}\\p{N}._-])', 'iu').test(text)) return true;
    if (reply) return !!((bot.public_id && reply.sender_public_id === bot.public_id) || (reply.sender_login && reply.sender_login === bot.login));
    var me = window.CRM.api.getUser() || {};
    var participants = currentChat.participants || [];
    var onlyMeAndBot = participants.every(function (user) { return user.public_id === me.public_id || user.public_id === bot.public_id; });
    return onlyMeAndBot && (currentChat.type === 'ai_agent' || participants.some(function (user) { return user.public_id === bot.public_id; }));
  }

  window.sendMsg = async function () {
    var input = document.getElementById('msgInput');
    var button = document.getElementById('sendChatMessageBtn');
    if (!input || !button) return;
    var text = input.value.trim();
    if (!text) { setSendError(window.CRM.i18n.t('chat.error_write_message', 'Напишите сообщение.')); button.disabled = true; return; }
    if (!selectedChatId) { setSendError(window.CRM.i18n.t('chat.error_select_chat', 'Выберите чат.')); return; }
    var isAi = isAssistantRequest(text, replyToMessage);
    setSendError('');

    var box = document.getElementById('msgArea');

    if (editingMessage) {
      var chatIdAtEdit = selectedChatId;
      input.disabled = true;
      button.disabled = true;
      try {
        await request('api/v1/chats/' + encodeURIComponent(chatIdAtEdit) + '/messages/' + encodeURIComponent(editingMessage.public_id), { method: 'PATCH', body: { text: text } });
        if (selectedChatId !== chatIdAtEdit) return;
        editingMessage = null;
        input.value = '';
        input.style.height = 'auto';
        renderReplyPreview();
        await syncMessagesAfterLocalChange('sync');
        await loadChats({ silent: true });
      } catch (error) {
        if (selectedChatId === chatIdAtEdit) setSendError(window.CRM.i18n.t('chat.error_send_failed', 'Не удалось отправить сообщение. Попробуйте еще раз.'));
      } finally {
        input.disabled = false;
        input.focus();
        button.disabled = !input.value.trim();
      }
      return;
    }

    var chatIdAtSend = selectedChatId;
    var currentReply = replyToMessage;
    var pendingSendKey = chatIdAtSend + ':' + JSON.stringify([text, currentReply ? currentReply.public_id : '']);
    var pendingSend = pendingAiSends[pendingSendKey];
    if (isAi && (!pendingSend || pendingSend.text !== text || pendingSend.replyId !== (currentReply ? currentReply.public_id : ''))) {
      pendingSend = { text: text, replyId: currentReply ? currentReply.public_id : '',
        requestId: window.crypto && window.crypto.randomUUID ? window.crypto.randomUUID() : window.CRM.api.createIdempotencyKey('ai-chat') };
      pendingAiSends[pendingSendKey] = pendingSend;
    }
    if (pendingSend && pendingSend.tempId) {
      currentMessages = currentMessages.filter(function (m) { return m.public_id !== pendingSend.tempId; });
      var oldPending = box && box.querySelector('[data-message-id="' + CSS.escape(pendingSend.tempId) + '"]');
      if (oldPending) oldPending.remove();
    }
    delete chatDrafts[chatIdAtSend];
    replyToMessage = null;
    renderReplyPreview();

    // 1. Immediately clear input field and reset size
    input.value = '';
    input.style.height = '44px';
    button.disabled = true;
    if (isAi) {
      input.disabled = true;
      input.placeholder = window.CRM.i18n.t('chat.ai_typing', 'AI Ассистент думает...');
    }

    var chips = document.getElementById('aiQuickChips');
    if (chips) {
      chips.querySelectorAll('button').forEach(function (b) { b.disabled = true; });
    }

    // 2. Build optimistic user message
    var tempId = 'temp_' + Date.now() + '_' + Math.random().toString(36).substring(2, 8);
    if (isAi) pendingSend.tempId = tempId;
    var nowIso = new Date().toISOString();
    var curUser = (window.CRM && window.CRM.api && typeof window.CRM.api.getUser === 'function'
      ? window.CRM.api.getUser() : null) || {};
    var optimisticMsg = {
      public_id: tempId,
      id: 0,
      text: text,
      created_at: nowIso,
      sender_name: curUser.full_name || curUser.login || window.CRM.i18n.t('chat.default_sender', 'Пользователь'),
      sender_login: curUser.login || '',
      is_own: 1,
      reply_public_id: currentReply ? currentReply.public_id : null,
      reply_text: currentReply ? (currentReply.text || '') : null,
      reply_sender_name: currentReply ? (currentReply.sender_name || currentReply.sender_login || '') : null,
      attachments: [],
      is_optimistic: true
    };

    appendMessages([optimisticMsg]);
    if (box) box.scrollTop = box.scrollHeight;

    // 3. If AI chat, append live animated typing/thinking indicator
    var typingEl = null;
    if (isAi && box) {
      typingEl = document.createElement('div');
      typingEl.className = 'crm-chat-message is-ai-typing';
      typingEl.id = 'aiTypingIndicator';
      typingEl.innerHTML = '<div class="crm-chat-message-meta"><strong>' + esc(window.CRM.i18n.t('chat.ai_agent_title', 'AI Ассистент'))
        + ' <span class="badge bg-secondary ms-1"><i class="fa-solid fa-robot me-1" aria-hidden="true"></i>AI</span></strong></div>'
        + '<div class="crm-chat-typing-dots">'
        + '<div class="crm-chat-typing-bubble"><span class="crm-chat-typing-dot"></span><span class="crm-chat-typing-dot"></span><span class="crm-chat-typing-dot"></span></div>'
        + '<span><i class="fa-solid fa-robot fa-fade text-primary me-1"></i>' + esc(window.CRM.i18n.t('chat.ai_typing', 'AI Ассистент думает...')) + '</span></div>';
      box.appendChild(typingEl);
      box.scrollTop = box.scrollHeight;
    }

    var acknowledged = false;
    try {
      var postOpts = {
        method: 'POST',
        body: { text: text, reply_to_message_public_id: currentReply ? currentReply.public_id : '' }
      };
      if (isAi) {
        postOpts.timeoutMs = 180000;
        postOpts.body.client_request_id = pendingSend.requestId;
      }
      var res = await request('api/v1/chats/' + encodeURIComponent(chatIdAtSend) + '/messages', postOpts);
      var serverData = (res && res.data) || {};
      acknowledged = true;
      if (isAi) delete pendingAiSends[pendingSendKey];
      var realPublicId = serverData.public_id;
      var realId = Number(serverData.message_seq || serverData.id || 0);

      if (serverData.ai_unavailable) setSendError(aiLabel('unavailable', 'AI сейчас недоступен. Проверьте подключение к нейросети.'));
      if (serverData.ai_run) {
        aiRuns[chatIdAtSend] = serverData.ai_run;
        renderAiRun(chatIdAtSend, serverData.ai_run);
        driveAiRun(chatIdAtSend);
      }
      if (selectedChatId !== chatIdAtSend) return;

      // Reconcile optimistic user message in currentMessages array and DOM
      if (realPublicId) {
        var optIdx = currentMessages.findIndex(function (m) { return m.public_id === tempId; });
        var duplicateIdx = currentMessages.findIndex(function (m) { return m.public_id === realPublicId; });
        if (duplicateIdx !== -1 && optIdx !== -1) {
          currentMessages.splice(optIdx, 1);
          var duplicateTempEl = box ? box.querySelector('[data-message-id="' + CSS.escape(tempId) + '"]') : null;
          if (duplicateTempEl) duplicateTempEl.remove();
          optIdx = -1;
        }
        if (optIdx !== -1) {
          currentMessages[optIdx].public_id = realPublicId;
          currentMessages[optIdx].is_optimistic = false;
          if (realId > 0) { currentMessages[optIdx].id = realId; currentMessages[optIdx].message_seq = realId; }
        }
        var optEl = box ? box.querySelector('[data-message-id="' + CSS.escape(tempId) + '"]') : null;
        if (optEl) {
          optEl.setAttribute('data-message-id', realPublicId);
          optEl.classList.remove('is-optimistic');
          var statusIcon = optEl.querySelector('.crm-chat-msg-status');
          if (statusIcon) statusIcon.remove();
        }
      }

      reorderAiMessages();
      // If AI response was returned, remove indicator and append AI response
      if (typingEl && typingEl.parentNode) {
        typingEl.parentNode.removeChild(typingEl);
        typingEl = null;
      }

      if (serverData.ai_message) {
        appendMessages([serverData.ai_message]);
        if (box) box.scrollTop = box.scrollHeight;
      }

      await syncMessagesAfterLocalChange('append');
      await loadChats({ silent: true });
    } catch (error) {
      console.error('Failed to send message:', error);
      if (acknowledged) {
        if (selectedChatId === chatIdAtSend) setSendError(aiLabel('connection', 'Нет связи. Прогресс сохранён; переподключаюсь.'));
        return;
      }
      if (!chatDrafts[chatIdAtSend] || !chatDrafts[chatIdAtSend].text) chatDrafts[chatIdAtSend] = { text: text, reply: currentReply };
      if (isAi && error && error.status >= 400 && error.status < 500 && error.status !== 429) delete pendingAiSends[pendingSendKey];
      if (selectedChatId !== chatIdAtSend) return;
      replyToMessage = currentReply;
      renderReplyPreview();
      if (typingEl && typingEl.parentNode) {
        typingEl.parentNode.removeChild(typingEl);
        typingEl = null;
      }
      var failedEl = box ? box.querySelector('[data-message-id="' + CSS.escape(tempId) + '"]') : null;
      if (failedEl) {
        failedEl.classList.add('is-send-failed');
        var statusIcon = failedEl.querySelector('.crm-chat-msg-status');
        if (statusIcon) statusIcon.innerHTML = '<i class="fa-solid fa-triangle-exclamation text-danger ms-1" title="' + esc(window.CRM.i18n.t('chat.error_send_failed', 'Не удалось отправить сообщение.')) + '"></i>';
      }
      setSendError(window.CRM.i18n.t('chat.error_send_failed', 'Не удалось отправить сообщение. Попробуйте еще раз.'));
      if (!input.value) {
        input.value = text;
        input.style.height = 'auto';
      }
    } finally {
      if (typingEl && typingEl.parentNode) {
        typingEl.parentNode.removeChild(typingEl);
      }
      if (chips) {
        chips.querySelectorAll('button').forEach(function (b) { b.disabled = false; });
      }
      input.disabled = false;
      input.placeholder = currentChat && currentChat.type === 'ai_agent'
        ? window.CRM.i18n.t('chat.placeholder_ai_message', 'Спросите AI-ассистента о задачах, проектах или базе знаний...')
        : window.CRM.i18n.t('chat.placeholder_message', 'Сообщение...');
      input.focus();
      button.disabled = !input.value.trim();
    }
  };

  async function uploadChatFile(event) {
    var input = event.target;
    var file = input.files && input.files[0];
    if (!file || !selectedChatId) return;
    var data = new FormData();
    data.append('file', file);
    try {
      await request('api/v1/chats/' + encodeURIComponent(selectedChatId) + '/attachments', { method: 'POST', body: data });
      input.value = '';
      await syncMessagesAfterLocalChange('append');
      await loadChats({ silent: true });
    } catch (error) {
      setSendError(window.CRM.i18n.t('chat.error_file_upload', 'Не удалось отправить файл.'));
      input.value = '';
    }
  }

  function bindChatHeader(chat) {
    document.getElementById('favoriteChatBtn').addEventListener('click', async function () {
      await request('api/v1/chats/' + encodeURIComponent(selectedChatId) + '/settings', { method: 'PATCH', body: { is_favorite: !(Number(chat.is_favorite || 0) === 1) } });
      await loadMessages(selectedChatId, { silent: true });
      await loadChats({ silent: true });
    });
    document.getElementById('muteChatBtn').addEventListener('click', async function () {
      var muted = isMuted(chat);
      if (!muted && !await showConfirmModal({
        title: window.CRM.i18n.t('chat.confirm_mute_title', 'Отключить уведомления?'),
        body: window.CRM.i18n.t('chat.confirm_mute_body', 'Уведомления этого чата будут скрыты. Включить их обратно можно этой же кнопкой.'),
        submitText: window.CRM.i18n.t('chat.confirm_mute_submit', 'Отключить'),
        danger: false
      })) return;
      await request('api/v1/chats/' + encodeURIComponent(selectedChatId) + '/settings', { method: 'PATCH', body: { is_muted: !muted } });
      await loadMessages(selectedChatId, { silent: true });
      await loadChats({ silent: true });
    });
    document.getElementById('chatParticipantsBtn').addEventListener('click', showParticipantsModal);

    var archiveBtn = document.getElementById('archiveChatBtn');
    if (archiveBtn) {
      archiveBtn.addEventListener('click', async function () {
        if (!await showConfirmModal({
          title: window.CRM.i18n.t('chat.confirm_archive_title', 'Архивировать чат?'),
          body: window.CRM.i18n.t('chat.confirm_archive_body', 'Чат пропадет у всех участников. Восстановить его сможет создатель из списка архивных чатов.'),
          submitText: window.CRM.i18n.t('chat.confirm_archive_submit', 'В архив'),
          danger: true
        })) return;
        archiveBtn.disabled = true;
        var chatToArchive = selectedChatId;
        setSelectedChatId('', true);
        if (pollTimer) { clearTimeout(pollTimer); pollTimer = null; }
        try {
          await request('api/v1/chats/' + encodeURIComponent(chatToArchive) + '/archive', { method: 'POST' });
        } catch (e) {}
        document.getElementById('chatArea').innerHTML = '<div class="crm-chat-empty"><i class="fa-solid fa-box-archive" aria-hidden="true"></i><strong>' + window.CRM.i18n.t('chat.archived_chat_title', 'Чат в архиве') + '</strong><span>' + window.CRM.i18n.t('chat.archived_restore_hint', 'Вы можете восстановить его из списка архивных чатов.') + '</span></div>';
        await loadChats({ silent: true });
        startPolling();
        archiveBtn.disabled = false;
      });
    }

    var restoreBtn = document.getElementById('restoreChatBtn');
    if (restoreBtn) {
      restoreBtn.addEventListener('click', async function () {
        restoreBtn.disabled = true;
        if (pollTimer) { clearTimeout(pollTimer); pollTimer = null; }
        try {
          await request('api/v1/chats/' + encodeURIComponent(selectedChatId) + '/restore', { method: 'POST' });
          await loadMessages(selectedChatId, { silent: true });
          await loadChats({ silent: true });
        } catch (e) {}
        startPolling();
        restoreBtn.disabled = false;
      });
    }
  }

  function bindMessageActions(scope) {
    var box = document.getElementById('msgArea');
    if (!box) return;
    var root = scope || box;
    root.querySelectorAll('[data-reply-message]:not([data-chat-bound])').forEach(function (btn) {
      btn.setAttribute('data-chat-bound', '1');
      btn.addEventListener('click', function () {
        replyToMessage = findMessage(btn.getAttribute('data-reply-message'));
        editingMessage = null;
        chatDrafts[selectedChatId] = { text: document.getElementById('msgInput').value, reply: replyToMessage };
        renderReplyPreview();
        document.getElementById('msgInput').focus();
      });
    });
    root.querySelectorAll('[data-copy-message]:not([data-chat-bound])').forEach(function (btn) {
      btn.setAttribute('data-chat-bound', '1');
      btn.addEventListener('click', async function () {
        var message = findMessage(btn.getAttribute('data-copy-message'));
        var text = message && message.text ? String(message.text).trim() : '';
        if (!text) return;
        try {
          await copyText(text);
          var label = btn.querySelector('span');
          var original = label ? label.textContent : btn.textContent;
          if (label) {
            label.textContent = window.CRM.i18n.t('chat.msg_copied', 'Скопировано');
          } else {
            btn.textContent = window.CRM.i18n.t('chat.msg_copied', 'Скопировано');
          }
          window.setTimeout(function () {
            if (label) { label.textContent = original; } else { btn.textContent = original; }
          }, 1500);
        } catch (error) {}
      });
    });
    root.querySelectorAll('[data-edit-message]:not([data-chat-bound])').forEach(function (btn) {
      btn.setAttribute('data-chat-bound', '1');
      btn.addEventListener('click', function () {
        editingMessage = findMessage(btn.getAttribute('data-edit-message'));
        replyToMessage = null;
        document.getElementById('msgInput').value = editingMessage ? editingMessage.text || '' : '';
        renderReplyPreview();
        document.getElementById('msgInput').focus();
      });
    });
    root.querySelectorAll('[data-delete-message]:not([data-chat-bound])').forEach(function (btn) {
      btn.setAttribute('data-chat-bound', '1');
      btn.addEventListener('click', async function () {
        if (!await showConfirmModal({
          title: window.CRM.i18n.t('chat.confirm_delete_title', 'Удалить сообщение?'),
          body: window.CRM.i18n.t('chat.confirm_delete_body', 'Сообщение будет скрыто в чате, а действие сохранится в журнале изменений.'),
          submitText: window.CRM.i18n.t('chat.confirm_delete_submit', 'Удалить'),
          danger: true
        })) return;
        await request('api/v1/chats/' + encodeURIComponent(selectedChatId) + '/messages/' + encodeURIComponent(btn.getAttribute('data-delete-message')), { method: 'DELETE' });
        await syncMessagesAfterLocalChange('sync');
        await loadChats({ silent: true });
      });
    });
    root.querySelectorAll('[data-history-message]:not([data-chat-bound])').forEach(function (btn) {
      btn.setAttribute('data-chat-bound', '1');
      btn.addEventListener('click', function () { showMessageHistory(btn.getAttribute('data-history-message')); });
    });
    root.querySelectorAll('[data-scroll-message]:not([data-chat-bound])').forEach(function (btn) {
      btn.setAttribute('data-chat-bound', '1');
      btn.addEventListener('click', function () {
        var target = box.querySelector('[data-message-id="' + CSS.escape(btn.getAttribute('data-scroll-message')) + '"]');
        if (target) target.scrollIntoView({ block: 'center', behavior: 'smooth' });
      });
    });
    root.querySelectorAll('[data-image-url]:not([data-chat-bound])').forEach(function (btn) {
      btn.setAttribute('data-chat-bound', '1');
      btn.addEventListener('click', function () { showImageModal(btn.getAttribute('data-image-url'), btn.getAttribute('data-image-name')); });
    });
    root.querySelectorAll('[data-create-knowledge]:not([data-chat-bound])').forEach(function (btn) {
      btn.setAttribute('data-chat-bound', '1');
      btn.addEventListener('click', function () { createKnowledgeFromMessage(btn.getAttribute('data-create-knowledge')); });
    });
    root.querySelectorAll('[data-create-task]:not([data-chat-bound])').forEach(function (btn) {
      btn.setAttribute('data-chat-bound', '1');
      btn.addEventListener('click', function () { createTaskFromMessage(btn.getAttribute('data-create-task')); });
    });
    root.querySelectorAll('[data-chat-more]:not([data-chat-bound])').forEach(function (btn) {
      btn.setAttribute('data-chat-bound', '1');
      btn.addEventListener('click', function (event) {
        event.preventDefault();
        event.stopPropagation();
        closeAllChatMoreMenus(root);
        var menuBox = btn.nextElementSibling;
        var willOpen = !menuBox || menuBox.hidden;
        if (menuBox && willOpen) {
          menuBox.hidden = false;
          btn.setAttribute('aria-expanded', 'true');
        } else {
          btn.setAttribute('aria-expanded', 'false');
        }
      });
    });
    root.querySelectorAll('.crm-chat-more-menu:not([data-chat-bound])').forEach(function (menuBox) {
      menuBox.setAttribute('data-chat-bound', '1');
      menuBox.addEventListener('click', function (event) {
        var item = event.target.closest('[role="menuitem"]');
        if (item) closeAllChatMoreMenus(root);
      });
    });
    root.querySelectorAll('.crm-chat-message-extra [data-chat-more]').forEach(function (btn) {
      var menuBox = btn.nextElementSibling;
      if (menuBox && !menuBox.hidden) {
        menuBox.hidden = true;
        btn.setAttribute('aria-expanded', 'false');
      }
    });
  }

  function closeAllChatMoreMenus(root) {
    root.querySelectorAll('.crm-chat-message-extra').forEach(function (extra) {
      var menuBox = extra.querySelector('.crm-chat-more-menu');
      var btn = extra.querySelector('[data-chat-more]');
      if (menuBox) menuBox.hidden = true;
      if (btn) btn.setAttribute('aria-expanded', 'false');
    });
  }

  function findMessage(id) {
    return currentMessages.find(function (message) { return String(message.public_id || '') === String(id || ''); }) || null;
  }

  function renderReplyPreview() {
    var node = document.getElementById('replyPreview');
    if (!node) return;
    var source = editingMessage || replyToMessage;
    node.classList.toggle('d-none', !source);
    if (!source) { node.innerHTML = ''; return; }
    node.innerHTML = '<div><strong>' + (editingMessage ? window.CRM.i18n.t('chat.reply_editing', 'Редактирование') : window.CRM.i18n.t('chat.reply_reply', 'Ответ')) + '</strong><span>' + esc(source.text || window.CRM.i18n.t('chat.reply_default_sender', 'Сообщение')) + '</span></div><button type="button" aria-label="' + window.CRM.i18n.t('chat.btn_cancel_reply_aria', 'Отменить') + '"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>';
    node.querySelector('button').addEventListener('click', function () {
      var wasEditing = !!editingMessage;
      replyToMessage = null;
      editingMessage = null;
      var input = document.getElementById('msgInput');
      if (wasEditing) input.value = '';
      chatDrafts[selectedChatId] = { text: input.value, reply: null };
      input.dispatchEvent(new Event('input', { bubbles: true }));
      renderReplyPreview();
    });
  }

  function renderEmojiPicker() {
    var picker = document.getElementById('emojiPicker');
    if (!picker) return;
    picker.innerHTML = '<div class="crm-chat-picker-section" aria-label="' + window.CRM.i18n.t('chat.picker_emoji_aria', 'Эмоджи') + '">' + emojiSet.map(function (item) { return '<button type="button" data-emoji="' + esc(item) + '" title="' + window.CRM.i18n.t('chat.picker_add_emoji_title', 'Добавить эмоджи ') + esc(item) + '" aria-label="' + window.CRM.i18n.t('chat.picker_add_emoji_aria', 'Добавить эмоджи ') + esc(item) + '">' + esc(item) + '</button>'; }).join('') + '</div><div class="crm-chat-picker-section crm-chat-sticker-list" aria-label="' + window.CRM.i18n.t('chat.picker_stickers_aria', 'Стикеры') + '">' + stickerSet.map(function (item, index) { return '<button type="button" data-sticker="' + index + '" title="' + window.CRM.i18n.t('chat.picker_send_sticker_title', 'Отправить ') + esc(item.label) + '" aria-label="' + window.CRM.i18n.t('chat.picker_send_sticker_aria', 'Отправить ') + esc(item.label) + '">' + esc(item.label) + '</button>'; }).join('') + '</div>';
    picker.querySelectorAll('[data-emoji]').forEach(function (btn) { btn.addEventListener('click', function () { insertAtCursor(btn.getAttribute('data-emoji')); }); });
    picker.querySelectorAll('[data-sticker]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var item = stickerSet[Number(btn.getAttribute('data-sticker'))];
        if (item) { document.getElementById('msgInput').value = item.text; sendMsg(); }
      });
    });
  }

  function toggleEmojiPicker() {
    var picker = document.getElementById('emojiPicker');
    var button = document.getElementById('emojiChatBtn');
    if (picker) {
      picker.classList.toggle('d-none');
      if (button) button.setAttribute('aria-expanded', String(!picker.classList.contains('d-none')));
    }
  }

  function insertAtCursor(text) {
    var input = document.getElementById('msgInput');
    if (!input) return;
    var start = input.selectionStart || input.value.length;
    var end = input.selectionEnd || input.value.length;
    input.value = input.value.slice(0, start) + text + input.value.slice(end);
    input.focus();
    input.selectionStart = input.selectionEnd = start + text.length;
    input.dispatchEvent(new Event('input'));
  }

  async function showMessageHistory(messagePublicId) {
    if (!selectedChatId || !messagePublicId) return;
    var items = [];
    try {
      var env = await request('api/v1/chats/' + encodeURIComponent(selectedChatId) + '/messages/' + encodeURIComponent(messagePublicId) + '/history', { method: 'GET' });
      items = (env.data && env.data.items) || [];
    } catch (error) {}
    var body;
    if (!items.length) {
      body = '<div class="crm-chat-history-empty">' + window.CRM.i18n.t('chat.history_empty', 'Нет записей об изменении.') + '</div>';
    } else {
      body = '<div class="crm-chat-history-list">' + items.map(function (entry) {
        var actor = entry.actor_name || entry.actor_login || window.CRM.i18n.t('chat.default_sender', 'Пользователь');
        return '<div class="crm-chat-history-item">'
          + '<div class="crm-chat-history-meta"><strong>' + esc(actor) + '</strong><time>' + esc(formatTime(entry.created_at)) + '</time></div>'
          + (entry.before_text !== null && entry.before_text !== undefined ? '<div class="crm-chat-history-version"><span>' + window.CRM.i18n.t('chat.history_before', 'Было') + '</span><div class="crm-chat-message-text">' + renderMessageText(String(entry.before_text)) + '</div></div>' : '')
          + (entry.after_text !== null && entry.after_text !== undefined ? '<div class="crm-chat-history-version"><span>' + window.CRM.i18n.t('chat.history_after', 'Стало') + '</span><div class="crm-chat-message-text">' + renderMessageText(String(entry.after_text)) + '</div></div>' : '')
          + '</div>';
      }).join('') + '</div>';
    }
    showInfoModal(window.CRM.i18n.t('chat.history_title', 'История изменений'), body);
  }

  function showParticipantsModal() {
    var participants = (currentChat && Array.isArray(currentChat.participants)) ? currentChat.participants : [];
    showInfoModal(window.CRM.i18n.t('chat.modal_participants_title', 'Участники чата'), '<div class="crm-chat-participants-list">' + participants.map(function (user) {
      var role = String(user.role || '') === 'admin' ? window.CRM.i18n.t('chat.role_admin', 'Администратор') : window.CRM.i18n.t('chat.role_participant', 'Участник');
      return '<div><strong>' + esc(user.full_name || user.login || window.CRM.i18n.t('chat.default_sender', 'Пользователь')) + '</strong><span>' + esc(role + (user.login ? ' · @' + user.login : '')) + '</span></div>';
    }).join('') + '</div>');
  }

  function showImageModal(url, name) {
    showInfoModal(name || window.CRM.i18n.t('chat.image_default', 'Изображение'), '<img class="crm-chat-modal-image" src="' + esc(url) + '" alt="' + esc(name || window.CRM.i18n.t('chat.image_default', 'Изображение')) + '">');
  }

  function showInfoModal(title, body) {
    var old = document.getElementById('chatInfoModal');
    if (old) old.remove();
    var modal = document.createElement('div');
    modal.id = 'chatInfoModal';
    modal.className = 'crm-chat-modal is-open';
    modal.innerHTML = '<div class="crm-chat-modal-panel crm-chat-info-panel"><div class="crm-chat-modal-head"><h2 class="h5 mb-0">' + esc(title) + '</h2><button class="btn-close" type="button" aria-label="' + window.CRM.i18n.t('page.close_aria', 'Закрыть') + '"></button></div>' + body + '</div>';
    document.body.appendChild(modal);
    modal.querySelector('.btn-close').addEventListener('click', function () { modal.remove(); });
    modal.addEventListener('click', function (event) { if (event.target === modal) modal.remove(); });
  }

  function showConfirmModal(options) {
    options = options || {};
    return new Promise(function (resolve) {
      var old = document.getElementById('chatConfirmModal');
      if (old) old.remove();
      var modal = document.createElement('div');
      modal.id = 'chatConfirmModal';
      modal.className = 'crm-chat-modal is-open';
      modal.setAttribute('role', 'dialog');
      modal.setAttribute('aria-modal', 'true');
      modal.setAttribute('aria-labelledby', 'chatConfirmTitle');
      modal.innerHTML = '<div class="crm-chat-modal-panel crm-chat-confirm-panel">'
        + '<div class="crm-chat-modal-head"><h2 class="h5 mb-0" id="chatConfirmTitle">' + esc(options.title || window.CRM.i18n.t('chat.confirm_default_title', 'Подтвердите действие')) + '</h2><button class="btn-close" type="button" aria-label="' + window.CRM.i18n.t('page.close_aria', 'Закрыть') + '"></button></div>'
        + '<p class="crm-chat-confirm-text">' + esc(options.body || window.CRM.i18n.t('chat.confirm_default_body', 'Продолжить?')) + '</p>'
        + '<div class="crm-chat-modal-actions"><button class="btn crm-btn-muted" type="button" data-chat-confirm-cancel>' + window.CRM.i18n.t('page.cancel', 'Отмена') + '</button><button class="btn ' + (options.danger ? 'crm-btn-danger-soft' : 'crm-btn-primary') + '" type="button" data-chat-confirm-submit>' + esc(options.submitText || window.CRM.i18n.t('chat.confirm_default_submit', 'Подтвердить')) + '</button></div>'
        + '</div>';
      function close(value) {
        modal.remove();
        resolve(value);
      }
      document.body.appendChild(modal);
      modal.querySelector('.btn-close').addEventListener('click', function () { close(false); });
      modal.querySelector('[data-chat-confirm-cancel]').addEventListener('click', function () { close(false); });
      modal.querySelector('[data-chat-confirm-submit]').addEventListener('click', function () { close(true); });
      modal.addEventListener('click', function (event) { if (event.target === modal) close(false); });
      modal.querySelector('[data-chat-confirm-cancel]').focus();
    });
  }

  function markRead() {
    if (!selectedChatId) return;
    return request('api/v1/chats/' + encodeURIComponent(selectedChatId) + '/read', { method: 'POST' }).catch(function () {});
  }

  function setChatError(text) {
    var el = document.getElementById('newChatError');
    if (!el) return;
    el.textContent = text || '';
    el.classList.toggle('d-none', !text);
  }

  function openNewChatModal() {
    var modal = document.getElementById('newChatModal');
    if (!modal) return;
    setChatError('');
    document.getElementById('newChatTitle').value = '';
    chatParticipants = [];
    renderChatParticipants();
    loadAllUsers();
    modal.hidden = false;
    modal.style.display = 'flex';
    modal.classList.add('is-open');
    modal.setAttribute('aria-hidden', 'false');
    window.setTimeout(function () { var input = document.getElementById('chatParticipantSearch'); if (input) input.focus(); }, 0);
  }

  function closeNewChatModal() {
    var modal = document.getElementById('newChatModal');
    if (!modal) return;
    modal.classList.remove('is-open');
    modal.setAttribute('aria-hidden', 'true');
    modal.style.display = '';
    setChatError('');
    document.getElementById('chatParticipantSearch').value = '';
    document.getElementById('chatSearchResults').hidden = true;
  }

  async function createChat() {
    var title = document.getElementById('newChatTitle').value.trim();
    var button = document.getElementById('createChatBtn');
    if (chatParticipants.length === 0) { setChatError(window.CRM.i18n.t('chat.error_create_no_participants', 'Добавьте хотя бы одного участника.')); return; }
    if (!title) { setChatError(window.CRM.i18n.t('chat.error_create_no_title', 'Укажите название чата.')); return; }
    button.disabled = true;
    setChatError('');
    var newPublicId;
    try {
      var env = await request('api/v1/chats', { method: 'POST', body: {
        type: 'group',
        title: title,
        participant_public_ids: chatParticipants.map(function(p) { return p.public_id; })
      }});
      newPublicId = env.data ? env.data.public_id : null;
    } catch (error) {
      var msg = (error.data && error.data.message) || window.CRM.i18n.t('chat.error_create_failed', 'Не удалось создать чат. Проверьте права доступа.');
      setChatError(msg);
      button.disabled = false;
      return;
    }
    if (newPublicId) {
      document.getElementById('chatRoot').classList.add('is-conversation-open');
      await selectChat(newPublicId, { updateUrl: true });
      closeNewChatModal();
    } else {
      setChatError(window.CRM.i18n.t('chat.error_create_unknown', 'Не удалось создать чат.'));
    }
    button.disabled = false;
  }

  function bindPage() {
    document.getElementById('newChatBtn').addEventListener('click', openNewChatModal);
    document.getElementById('closeChatModal').addEventListener('click', closeNewChatModal);
    document.getElementById('closeChatModalIcon').addEventListener('click', closeNewChatModal);
    document.getElementById('createChatBtn').addEventListener('click', createChat);
    document.getElementById('newChatModal').addEventListener('click', function (event) { if (event.target === this) closeNewChatModal(); });
    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape' && document.getElementById('newChatModal').classList.contains('is-open')) closeNewChatModal();
      var info = document.getElementById('chatInfoModal');
      if (event.key === 'Escape' && info) info.remove();
    });
    document.getElementById('chatList').addEventListener('click', function (event) {
      var item = event.target.closest('[data-chat-id]');
      if (!item) return;
      selectChat(item.getAttribute('data-chat-id'), { updateUrl: true });
    });
    document.getElementById('chatSearchInput').addEventListener('input', function (event) {
      chatSearch = event.target.value || '';
      renderChatList();
    });
    document.getElementById('toggleArchivedBtn').addEventListener('click', async function () {
      showArchived = !showArchived;
      var btn = document.getElementById('toggleArchivedBtn');
      btn.setAttribute('aria-pressed', String(showArchived));
      btn.textContent = showArchived ? window.CRM.i18n.t('chat.btn_active', 'Активные') : window.CRM.i18n.t('chat.btn_archived', 'Архив');
      btn.setAttribute('title', showArchived ? window.CRM.i18n.t('chat.btn_active_title', 'Показать активные чаты') : window.CRM.i18n.t('chat.btn_archived_title', 'Показать архивные чаты'));
      btn.setAttribute('aria-label', showArchived ? window.CRM.i18n.t('chat.btn_active_aria', 'Показать активные чаты') : window.CRM.i18n.t('chat.btn_archived_aria', 'Показать архивные чаты'));
      if (showArchived) {
        try {
          var env = await request('api/v1/chats', { method: 'GET', query: { archived: '1' } });
          var items = (env.data && env.data.items) || [];
          var list = document.getElementById('chatList');
          if (!items.length) {
            list.innerHTML = '<div class="crm-chat-list-state"><strong>' + window.CRM.i18n.t('chat.no_archived_title', 'Нет архивных чатов') + '</strong><span>' + window.CRM.i18n.t('chat.no_archived_text', 'Архивированные чаты появятся здесь.') + '</span></div>';
            return;
          }
          list.innerHTML = items.map(function (chat) {
            var id = String(chat.public_id || '');
            var title = chatTitle(chat);
            return '<button type="button" class="crm-chat-item has-unread" data-chat-id="' + esc(id) + '" role="listitem" title="' + esc(window.CRM.i18n.t('chat.open_archived_title', 'Открыть архивный чат: ') + title) + '" aria-label="' + esc(window.CRM.i18n.t('chat.open_archived_aria', 'Открыть архивный чат: ') + title) + '">'
              + '<span class="crm-chat-item-main"><strong>' + esc(chatTitle(chat)) + '</strong><small>' + esc(lastMessageText(chat)) + '</small></span>'
              + '<span class="crm-chat-item-meta"><small>' + window.CRM.i18n.t('chat.state_archived', 'Архив') + '</small></span>'
              + '</button>';
          }).join('');
        } catch (e) {
          document.getElementById('chatList').innerHTML = '<div class="crm-chat-list-state is-error"><strong>' + window.CRM.i18n.t('chat.error_archive_load', 'Ошибка загрузки архива') + '</strong></div>';
        }
      } else {
        setSelectedChatId('', true);
        renderChatList();
      }
    });
    bindChatParticipantSearch();
  }

  function pollingDelay() {
    return document.hidden ? 20000 : 6000;
  }

  async function runPollTick() {
    var input = document.getElementById('msgInput');
    var userTyping = input && document.activeElement === input && input.value.trim();
    try {
      chatListPollTick += 1;
      var shouldRefreshChatList = !selectedChatId || chatListPollTick >= 3;
      if (!showArchived && shouldRefreshChatList && !pollingChats) {
        chatListPollTick = 0;
        pollingChats = true;
        try {
          await loadChats({ silent: true });
        } finally {
          pollingChats = false;
        }
      }
      if (!showArchived && selectedChatId && !userTyping) await pollMessagesIncrementally();
    } finally {
      startPolling();
    }
  }

  function startPolling() {
    if (pollTimer) window.clearTimeout(pollTimer);
    pollTimer = window.setTimeout(runPollTick, pollingDelay());
  }

  function bindMentionAutocomplete(input) {
    var popup = document.getElementById('mentionPopup');
    if (!input || !popup) return;
    var activeIdx = -1;
    var filterText = '';
    var atPos = -1;

    function hidePopup() {
      popup.classList.add('d-none');
      activeIdx = -1;
      filterText = '';
      atPos = -1;
    }

    function getParticipants() {
      var p = (currentChat && Array.isArray(currentChat.participants)) ? currentChat.participants : [];
      var ownLogin = '';
      if (window.CRM && window.CRM.user) {
        ownLogin = String(window.CRM.user.login || '');
      }
      if (currentChat && currentChat.ai_assistant) {
        var bot = currentChat.ai_assistant;
        p = p.filter(function (user) { return user.public_id !== bot.public_id; });
        if (bot.available && !p.some(function (u) { return u.login === bot.login; })) p = p.concat([bot]);
      }
      if (!ownLogin) return p;
      return p.filter(function(u) { return String(u.login || '') !== ownLogin; });
    }

    function showPopup(items) {
      if (!items.length) { hidePopup(); return; }
      activeIdx = 0;
      popup.innerHTML = items.map(function (u, i) {
        var login = u.login || '';
        return '<button type="button" class="crm-chat-mention-item' + (i === 0 ? ' is-active' : '') + '" data-idx="' + i + '" role="option"><strong>@' + esc(login) + '</strong><span>' + esc(u.full_name || '') + '</span></button>';
      }).join('');
      popup.classList.remove('d-none');
      popup.querySelectorAll('[data-idx]').forEach(function (btn) {
        btn.addEventListener('mousedown', function (e) { e.preventDefault(); });
        btn.addEventListener('mouseenter', function () {
          activeIdx = parseInt(btn.getAttribute('data-idx'), 10);
          popup.querySelectorAll('[data-idx]').forEach(function (b, i) { b.classList.toggle('is-active', i === activeIdx); });
        });
        btn.addEventListener('click', function () {
          insertMention(btn);
        });
      });
    }

    function insertMention(btn) {
      if (!btn) return;
      var login = (btn.querySelector('strong') || {}).textContent || '';
      login = login.replace(/^@/, '').trim();
      if (!login) return;
      var before = input.value.slice(0, atPos);
      var after = input.value.slice(input.selectionStart);
      var spaceBefore = before.length > 0 && !/\s$/.test(before) ? ' ' : '';
      input.value = before + spaceBefore + '@' + login + ' ' + after;
      input.focus();
      var cursor = (before + spaceBefore + '@' + login + ' ').length;
      input.selectionStart = input.selectionEnd = cursor;
      input.dispatchEvent(new Event('input'));
      hidePopup();
    }

    input.addEventListener('input', function () {
      var val = input.value;
      var cursor = input.selectionStart;
      var beforeCursor = val.slice(0, cursor);
      var atIdx = beforeCursor.lastIndexOf('@');

      if (atIdx === -1 || atIdx < cursor - 1 && beforeCursor.slice(atIdx + 1).indexOf(' ') !== -1) {
        hidePopup();
        return;
      }

      filterText = beforeCursor.slice(atIdx + 1).toLowerCase();
      if (filterText.indexOf(' ') !== -1) { hidePopup(); return; }

      atPos = atIdx;
      var participants = getParticipants();
      if (filterText) {
        participants = participants.filter(function (u) {
          return (u.login || '').toLowerCase().indexOf(filterText) === 0
            || (u.full_name || '').toLowerCase().indexOf(filterText) !== -1;
        });
      }
      if (participants.length === 0) { hidePopup(); return; }
      showPopup(participants.slice(0, 8));
    });

    input.addEventListener('keydown', function (e) {
      if (popup.classList.contains('d-none')) return;
      var items = popup.querySelectorAll('[data-idx]');
      if (e.key === 'ArrowDown') {
        e.preventDefault();
        activeIdx = Math.min(activeIdx + 1, items.length - 1);
        items.forEach(function (b, i) { b.classList.toggle('is-active', i === activeIdx); });
        items[activeIdx].scrollIntoView({ block: 'nearest' });
      } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        activeIdx = Math.max(activeIdx - 1, 0);
        items.forEach(function (b, i) { b.classList.toggle('is-active', i === activeIdx); });
        items[activeIdx].scrollIntoView({ block: 'nearest' });
      } else if (e.key === 'Enter' || e.key === 'Tab') {
        e.preventDefault();
        insertMention(items[activeIdx]);
      } else if (e.key === 'Escape') {
        e.preventDefault();
        hidePopup();
      }
    });

    input.addEventListener('blur', function () {
      window.setTimeout(hidePopup, 150);
    });
  }

  function getUserInitials(name) {
    var parts = (name || '').trim().split(/\s+/);
    return parts.length >= 2 ? (parts[0][0] + parts[parts.length - 1][0]).toUpperCase() : (parts[0] || '??').slice(0, 2).toUpperCase();
  }

  function renderChatParticipants() {
    var list = document.getElementById('chatParticipantList');
    var empty = document.getElementById('chatParticipantEmpty');
    var count = document.getElementById('chatParticipantCount');
    if (count) count.textContent = String(chatParticipants.length);
    if (empty) empty.hidden = chatParticipants.length > 0;
    if (!list) return;
    list.innerHTML = chatParticipants.map(function (p) {
      var initials = getUserInitials(p.full_name || p.login);
      return '<div class="team-participant-row is-adding" data-user-id="' + esc(p.public_id) + '">'
        + '<div class="team-participant-avatar">' + esc(initials) + '</div>'
        + '<div class="team-participant-info">'
        + '<div class="team-participant-name">' + esc(p.full_name || p.login || p.public_id) + '</div>'
        + '<div class="team-participant-detail">' + esc(p.login || '') + '</div>'
        + '</div>'
        + '<button type="button" class="team-participant-remove" data-remove="' + esc(p.public_id) + '" aria-label="' + window.CRM.i18n.t('chat.btn_remove_participant_aria', 'Удалить') + '"><span class="crm-icon" aria-hidden="true"><i class="fa-solid fa-xmark" aria-hidden="true"></i></span></button>'
        + '</div>';
    }).join('');
    list.querySelectorAll('.team-participant-remove').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var uid = btn.getAttribute('data-remove');
        chatParticipants = chatParticipants.filter(function (p) { return p.public_id !== uid; });
        renderChatParticipants();
      });
    });
  }

  function addChatParticipant(user) {
    if (chatParticipants.some(function (p) { return p.public_id === user.public_id; })) return;
    chatParticipants.push(user);
    renderChatParticipants();
    var dropdown = document.getElementById('chatSearchResults');
    if (dropdown) dropdown.hidden = true;
    document.getElementById('chatParticipantSearch').value = '';
  }

  function showChatSearchResults(items, query) {
    var dropdown = document.getElementById('chatSearchResults');
    if (!dropdown) return;
    if (!items.length) {
      dropdown.innerHTML = '<div class="team-search-no-results"><span class="crm-icon" aria-hidden="true"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i></span>' + window.CRM.i18n.t('chat.search_no_results', 'Ничего не найдено по запросу «') + esc(query) + '»</div>';
      dropdown.hidden = false;
      return;
    }
    dropdown.innerHTML = items.map(function (u) {
      var initials = getUserInitials(u.full_name || u.login);
      var added = chatParticipants.some(function (p) { return p.public_id === u.public_id; });
      return '<div class="team-search-item' + (added ? ' is-added' : '') + '" data-user-id="' + esc(u.public_id) + '">'
        + '<div class="team-search-item-avatar">' + esc(initials) + '</div>'
        + '<div class="team-search-item-info">'
        + '<div class="team-search-item-name">' + esc(u.full_name || u.login || u.public_id) + '</div>'
        + '<div class="team-search-item-detail">' + esc(u.login || '') + '</div>'
        + '</div>'
        + '<div class="team-search-item-action">' + (added ? '<span class="crm-chip">' + window.CRM.i18n.t('chat.badge_added', 'Добавлен') + '</span>' : '<button type="button" class="btn crm-btn-primary crm-btn-compact">+ ' + window.CRM.i18n.t('chat.btn_add', 'Добавить') + '</button>') + '</div>'
        + '</div>';
    }).join('');
    dropdown.hidden = false;
    dropdown.querySelectorAll('.team-search-item:not(.is-added)').forEach(function (item) {
      item.addEventListener('click', function () {
        var uid = item.getAttribute('data-user-id');
        var user = allUsers.find(function (u) { return u.public_id === uid; });
        if (user) addChatParticipant(user);
      });
    });
  }

  function filterUsers(query) {
    var q = query.toLowerCase();
    return allUsers.filter(function (u) {
      var name = (u.full_name || '').toLowerCase();
      var login = (u.login || '').toLowerCase();
      return name.indexOf(q) !== -1 || login.indexOf(q) !== -1;
    }).slice(0, 15);
  }

  function loadAllUsers(cb) {
    if (allUsers.length) { if (cb) cb(); return; }
    request('api/v1/users', { method: 'GET' }).then(function (env) {
      allUsers = Array.isArray(env.data) ? env.data : (env.data && env.data.items) || [];
      if (cb) cb();
    }).catch(function () { if (cb) cb(); });
  }

  function bindChatParticipantSearch() {
    var input = document.getElementById('chatParticipantSearch');
    if (!input) return;
    input.addEventListener('input', function () {
      if (chatSearchTimer) clearTimeout(chatSearchTimer);
      chatSearchTimer = setTimeout(function () {
        var q = input.value.trim();
        var dropdown = document.getElementById('chatSearchResults');
        if (!q) { if (dropdown) dropdown.hidden = true; return; }
        if (!allUsers.length) {
          loadAllUsers(function () { showChatSearchResults(filterUsers(q), q); });
          return;
        }
        showChatSearchResults(filterUsers(q), q);
      }, 250);
    });
    input.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') { input.value = ''; var d = document.getElementById('chatSearchResults'); if (d) d.hidden = true; }
    });
    document.addEventListener('click', function (e) {
      var dropdown = document.getElementById('chatSearchResults');
      if (dropdown && !dropdown.hidden && !dropdown.contains(e.target) && e.target !== input) {
        dropdown.hidden = true;
      }
    });
  }

  function openKnowledgePicker() {
    var modal = document.getElementById('knowledgePickerModal');
    if (!modal) { createKnowledgePickerModal(); modal = document.getElementById('knowledgePickerModal'); }
    bootstrap.Modal.getOrCreateInstance(modal).show();
    setTimeout(function () {
      var input = document.getElementById('knowledgePickerSearch');
      if (input) { input.value = ''; input.focus(); }
      var list = document.getElementById('knowledgePickerList');
      if (list) list.innerHTML = '<div class="text-muted small py-2">' + window.CRM.i18n.t('chat.knowledge_search_hint', 'Начните ввод для поиска...') + '</div>';
    }, 200);
  }
  function createKnowledgePickerModal() {
    var html = '<div class="modal fade" id="knowledgePickerModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><div class="modal-header"><h5 class="modal-title">' + window.CRM.i18n.t('chat.knowledge_modal_title', 'Вставить страницу') + '</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="' + window.CRM.i18n.t('page.close', 'Закрыть') + '"></button></div><div class="modal-body"><input id="knowledgePickerSearch" class="form-control mb-2" placeholder="' + window.CRM.i18n.t('chat.knowledge_search_placeholder', 'Поиск страниц...') + '"><div id="knowledgePickerList" class="crm-knowledge-picker-list" style="max-height:300px;overflow-y:auto"><div class="text-muted small py-2">' + window.CRM.i18n.t('chat.knowledge_search_hint', 'Начните ввод для поиска...') + '</div></div></div></div></div></div>';
    var wrapper = document.createElement('div');
    wrapper.innerHTML = html;
    document.body.appendChild(wrapper.firstElementChild);
    var input = document.getElementById('knowledgePickerSearch');
    if (input) input.addEventListener('input', function () { debounceKnowledgeSearch(input.value); });
  }
  var knowledgeSearchTimer = null;
  function debounceKnowledgeSearch(q) {
    if (knowledgeSearchTimer) clearTimeout(knowledgeSearchTimer);
    if (!q.trim()) {
      var list = document.getElementById('knowledgePickerList');
      if (list) list.innerHTML = '<div class="text-muted small py-2">' + window.CRM.i18n.t('chat.knowledge_search_hint', 'Начните ввод для поиска...') + '</div>';
      return;
    }
    knowledgeSearchTimer = setTimeout(function () {
      request('api/v1/knowledge/search', { method: 'GET', query: { q: q.trim(), limit: 10 } }).then(function (env) {
        var items = env.data && env.data.items || [];
        var list = document.getElementById('knowledgePickerList');
        if (!list) return;
        if (!items.length) {
          list.innerHTML = '<div class="text-muted small py-2">' + window.CRM.i18n.t('chat.knowledge_no_results', 'Ничего не найдено') + '</div>';
          return;
        }
        list.innerHTML = items.map(function (p) {
          return '<div class="crm-knowledge-picker-item" data-id="' + esc(p.public_id) + '" data-title="' + esc(p.title || '') + '" style="cursor:pointer;padding:6px 8px;border-radius:6px">'
            + '<div style="font-weight:500">' + esc(p.title || '') + '</div>'
            + '<div class="text-muted small">' + esc(p.space_title || '') + '</div>'
            + '</div>';
        }).join('');
        list.querySelectorAll('.crm-knowledge-picker-item').forEach(function (el) {
          el.addEventListener('click', function () {
            var id = el.getAttribute('data-id');
            var title = el.getAttribute('data-title');
            if (id) { insertKnowledgePage(id, title); bootstrap.Modal.getInstance(document.getElementById('knowledgePickerModal')).hide(); }
          });
        });
      }).catch(function () {
        var list = document.getElementById('knowledgePickerList');
        if (list) list.innerHTML = '<div class="text-danger small py-2">' + window.CRM.i18n.t('chat.knowledge_search_error', 'Ошибка поиска') + '</div>';
      });
    }, 300);
  }
  function insertKnowledgePage(publicId, title) {
    var input = document.getElementById('msgInput');
    if (!input) return;
    var link = 'kb:' + publicId + ':' + (title || 'Page');
    var text = input.value;
    var start = input.selectionStart;
    input.value = text.substring(0, start) + (start > 0 && text[start - 1] !== '\n' && text[start - 1] !== ' ' ? '\n' : '') + link + '\n' + text.substring(input.selectionEnd);
    input.selectionStart = input.selectionEnd = start + link.length + 1;
    input.dispatchEvent(new Event('input', { bubbles: true }));
    input.focus();
  }

  function renderKnowledgePreview(text) {
    var kbRegex = /kb:([a-zA-Z0-9_]+):([^\n]*)/g;
    var match;
    var result = [];
    var lastIndex = 0;
    while ((match = kbRegex.exec(text)) !== null) {
      if (match.index > lastIndex) {
        result.push(esc(text.slice(lastIndex, match.index)));
      }
      var publicId = match[1];
      var title = match[2] || window.CRM.i18n.t('chat.knowledge_page', 'Knowledge page');
      result.push('<a href="index.php?route=knowledge-page&amp;id=' + encodeURIComponent(publicId) + '" class="crm-knowledge-chat-card" target="_blank" rel="noopener" title="' + esc(window.CRM.i18n.t('chat.open_knowledge_title', 'Open in Knowledge Base: ')) + esc(title) + '">'
        + '<span class="crm-knowledge-chat-icon"><i class="fa-solid fa-book-open" aria-hidden="true"></i></span>'
        + '<span class="crm-knowledge-chat-info"><strong>' + esc(title) + '</strong><span>' + esc(window.CRM.i18n.t('chat.knowledge_page_subtitle', 'Knowledge base page')) + '</span></span>'
        + '<span class="crm-knowledge-chat-arrow"><i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i></span>'
        + '</a>');
      lastIndex = match.index + match[0].length;
    }
    if (lastIndex < text.length) {
      result.push(esc(text.slice(lastIndex)));
    }
    return result.join('');
  }

  function createKnowledgeFromMessage(messageId) {
    var message = findMessage(messageId);
    if (!message) return;
    var text = (message.text || '').trim();
    var title = text.substring(0, 80);
    if (text.length > 80) title += '...';
    if (!title) title = window.CRM.i18n.t('chat.create_knowledge_default_title', 'Из сообщения');

    var modal = document.getElementById('createKnowledgeModal');
    if (!modal) {
      var html = '<div class="crm-chat-modal is-open" id="createKnowledgeModal" role="dialog" aria-modal="true" aria-labelledby="createKnowledgeTitle">'
        + '<div class="crm-chat-modal-panel">'
        + '<div class="crm-chat-modal-head"><h2 class="h5 mb-0" id="createKnowledgeTitle">' + window.CRM.i18n.t('chat.create_knowledge_modal_title', 'Создать страницу из сообщения') + '</h2><button class="btn-close" type="button" aria-label="' + window.CRM.i18n.t('page.close_aria', 'Закрыть') + '"></button></div>'
        + '<div class="row g-3"><div class="col-12"><label class="form-label" for="createKnowledgeTitleInput">' + window.CRM.i18n.t('chat.create_knowledge_title_label', 'Название страницы') + '</label><input type="text" class="form-control" id="createKnowledgeTitleInput" maxlength="255"></div>'
        + '<div class="col-12"><label class="form-label" for="createKnowledgeSpaceSelect">' + window.CRM.i18n.t('chat.create_knowledge_space_label', 'Раздел') + '</label><select class="form-select" id="createKnowledgeSpaceSelect"><option value="">' + window.CRM.i18n.t('chat.create_knowledge_loading_spaces', 'Загрузка...') + '</option></select></div></div>'
        + '<div class="text-danger small mb-2 d-none" id="createKnowledgeError" aria-live="polite"></div>'
        + '<div class="crm-chat-modal-actions"><button class="btn crm-btn-muted" type="button" id="cancelCreateKnowledge">' + window.CRM.i18n.t('page.cancel', 'Отмена') + '</button><button class="btn crm-btn-primary" type="button" id="submitCreateKnowledge" disabled>' + window.CRM.i18n.t('chat.create_knowledge_create_btn', 'Создать') + '</button></div></div></div>';
      var wrapper = document.createElement('div');
      wrapper.innerHTML = html;
      document.body.appendChild(wrapper.firstElementChild);
      modal = document.getElementById('createKnowledgeModal');
      modal.querySelector('.btn-close').addEventListener('click', function () { modal.remove(); });
      document.getElementById('cancelCreateKnowledge').addEventListener('click', function () { modal.remove(); });
      modal.addEventListener('click', function (event) { if (event.target === modal) modal.remove(); });

      document.getElementById('createKnowledgeTitleInput').addEventListener('input', function () {
        var btn = document.getElementById('submitCreateKnowledge');
        var title = this.value.trim();
        var space = document.getElementById('createKnowledgeSpaceSelect').value;
        btn.disabled = !title || !space;
      });
      document.getElementById('createKnowledgeSpaceSelect').addEventListener('change', function () {
        var btn = document.getElementById('submitCreateKnowledge');
        var title = document.getElementById('createKnowledgeTitleInput').value.trim();
        btn.disabled = !title || !this.value;
      });

      document.getElementById('submitCreateKnowledge').addEventListener('click', async function () {
        var title = document.getElementById('createKnowledgeTitleInput').value.trim();
        var spaceId = document.getElementById('createKnowledgeSpaceSelect').value;
        if (!title || !spaceId) return;
        var btn = this;
        btn.disabled = true;
        btn.textContent = window.CRM.i18n.t('chat.create_knowledge_creating', 'Создание...');
        document.getElementById('createKnowledgeError').classList.add('d-none');
        try {
          var env = await request('api/v1/knowledge/pages', { method: 'POST', body: { title: title, space_public_id: spaceId, status: 'draft', content_html: '<p>' + esc(text) + '</p>', content_text: text }, idempotent: true });
          var page = env.data && env.data.page;
          if (page && page.public_id) {
            // Link the page to the chat
            try {
              await request('api/v1/knowledge/pages/' + encodeURIComponent(page.public_id) + '/links', { method: 'POST', body: { entity_type: 'chat', entity_public_id: selectedChatId, relation_type: 'related' }, idempotent: true });
            } catch (linkErr) {
              if (window.console) console.warn('[CRM] Failed to link page to chat', linkErr);
            }
            modal.remove();
            showInfoModal(
              window.CRM.i18n.t('chat.create_knowledge_success_title', 'Страница создана'),
              '<p>' + window.CRM.i18n.t('chat.create_knowledge_success_text', 'Страница создана и привязана к чату.') + '</p><a class="btn crm-btn-primary" href="index.php?route=knowledge-page&amp;id=' + encodeURIComponent(page.public_id) + '" target="_blank" rel="noopener">' + window.CRM.i18n.t('chat.create_knowledge_open_btn', 'Открыть страницу') + '</a>'
            );
          } else {
            throw new Error('No page returned');
          }
        } catch (err) {
          var errorEl = document.getElementById('createKnowledgeError');
          errorEl.textContent = window.CRM.i18n.t('chat.create_knowledge_error', 'Ошибка создания страницы. Попробуйте еще раз.');
          errorEl.classList.remove('d-none');
          btn.disabled = false;
          btn.textContent = window.CRM.i18n.t('chat.create_knowledge_create_btn', 'Создать');
        }
      });
    }

    document.getElementById('createKnowledgeTitleInput').value = title;
    document.getElementById('createKnowledgeError').classList.add('d-none');
    document.getElementById('submitCreateKnowledge').disabled = true;

    // Load spaces
    request('api/v1/knowledge/spaces', { method: 'GET' }).then(function (env) {
      var items = env.data && env.data.items || [];
      var select = document.getElementById('createKnowledgeSpaceSelect');
      select.innerHTML = '<option value="">' + window.CRM.i18n.t('chat.create_knowledge_select_space', 'Выберите раздел') + '</option>' + items.map(function (s) {
        return '<option value="' + esc(s.public_id || '') + '">' + esc(s.title || '') + '</option>';
      }).join('');
      var title2 = document.getElementById('createKnowledgeTitleInput').value.trim();
      document.getElementById('submitCreateKnowledge').disabled = !title2;
    }).catch(function () {
      var select = document.getElementById('createKnowledgeSpaceSelect');
      select.innerHTML = '<option value="">' + window.CRM.i18n.t('chat.create_knowledge_load_error', 'Ошибка загрузки') + '</option>';
    });

    modal.style.display = 'flex';
    modal.classList.add('is-open');
    modal.setAttribute('aria-hidden', 'false');

    var titleInput = document.getElementById('createKnowledgeTitleInput');
    titleInput.focus();
    titleInput.setSelectionRange(title.length, title.length);
  }

  function createTaskFromMessage(messageId) {
    var message = findMessage(messageId);
    if (!message) return;
    if (!selectedChatId) return;
    if (!window.CRM || !window.CRM.api) return;
    if (typeof window.CRM.api.hasPermission === 'function' && !window.CRM.api.hasPermission('task.manage')) {
      showInfoModal(window.CRM.i18n.t('chat.permission_title', 'Нет доступа'), window.CRM.i18n.t('chat.create_task_no_perm', 'Недостаточно прав для создания задачи'));
      return;
    }

    var text = (message.text || '').trim();
    var defaultTitle = text.substring(0, 120);
    if (text.length > 120) defaultTitle += '...';
    if (!defaultTitle) defaultTitle = window.CRM.i18n.t('chat.create_task_default_title', 'Задача из сообщения');

    // Prefill the full global task-create modal with data from the chat and,
    // when this is a project chat, with the linked project and its client.
    var chatTitleText = chatTitle(currentChat) || '';
    var messageLink = 'index.php?route=chat&id=' + encodeURIComponent(selectedChatId) + '&message=' + encodeURIComponent(String(message.public_id || ''));
    var projectPublicId = (currentChat && currentChat.project_public_id) ? String(currentChat.project_public_id) : '';
    var projectClientPublicId = (currentChat && currentChat.project_client_public_id) ? String(currentChat.project_client_public_id) : '';

    window._taskCreatePrefill = {
      title: defaultTitle,
      description: text ? '<p>' + esc(text).replace(/\n/g, '<br>') + '</p>' : '',
      project_public_id: projectPublicId,
      client_public_id: projectClientPublicId,
      source_type: 'chat',
      source_id: selectedChatId,
      source_url: messageLink,
      source_payload_json: JSON.stringify({
        chat_public_id: selectedChatId,
        chat_title: chatTitleText,
        message_public_id: String(message.public_id || ''),
        message_text: text.substring(0, 2000)
      })
    };

    var modalEl = document.getElementById('createTaskModal');
    if (modalEl && window.bootstrap && window.bootstrap.Modal) {
      // Mirror modals.js [data-open-modal]: strip any d-none/permission hiding
      // left by the permission-visibility pass so the modal can actually show.
      modalEl.classList.remove('d-none');
      modalEl.removeAttribute('data-permission-hidden');
      modalEl.removeAttribute('aria-hidden');
      modalEl.style.display = '';
      window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
    } else {
      window.location.href = 'index.php?route=tasks';
    }
  }

  // Deep-link: scroll to a specific message (?id=<chat>&message=<msg>)
  function scrollToMessageOnLoad() {
    var params = new URLSearchParams(window.location.search);
    var targetId = params.get('message') || '';
    if (!targetId) return;
    var box = document.getElementById('msgArea');
    if (!box) return;
    var target = box.querySelector('[data-message-id="' + CSS.escape(targetId) + '"]');
    if (!target) return;
    params.delete('message');
    window.history.replaceState({}, document.title, window.location.pathname + '?' + params.toString());
    target.scrollIntoView({ block: 'center', behavior: 'smooth' });
    target.classList.add('is-highlighted');
    window.setTimeout(function () {
      target.classList.remove('is-highlighted');
    }, 4000);
  }

  bindPage();
  document.addEventListener('visibilitychange', startPolling);

  // Close any open message more-menu when clicking outside of it.
  document.addEventListener('click', function (event) {
    var extra = event.target.closest ? event.target.closest('.crm-chat-message-extra') : null;
    if (extra) return; // handled by the toggle handler
    var box = document.getElementById('msgArea');
    if (box) closeAllChatMoreMenus(box);
  });
  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape') {
      var box = document.getElementById('msgArea');
      if (box) closeAllChatMoreMenus(box);
    }
  });

  loadChats({ initial: true });
  startPolling();
})();
</script>
</body>
