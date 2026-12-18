<?php declare(strict_types=1); ?>
<?php $title = $t('agent_playbooks.title', 'TropaTT — MCP-плейбуки'); ?>
<body data-page="admin-agent-playbooks" data-protected="1" data-ajax="1">
<div class="crm-app">
  <aside class="crm-sidebar">
    <div class="crm-brand"><span class="crm-brand-mark"></span> <?= htmlspecialchars($t('app.name', 'TropaTT'), ENT_QUOTES, 'UTF-8') ?></div>
    <nav class="nav flex-column crm-nav"></nav>
  </aside>
  <div class="crm-main-wrap">
    <header class="crm-topbar py-2"><div class="container-fluid d-flex align-items-center gap-2">
      <button class="btn crm-btn-secondary d-xl-none" id="sidebarToggle" type="button" aria-label="<?= htmlspecialchars($t('agent_playbooks.nav_toggle', 'Открыть меню'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-aria-label="agent_playbooks.nav_toggle"><i class="fa-solid fa-bars" aria-hidden="true"></i></button>
      <div class="ms-auto d-flex gap-2" data-global-actions="1"><button class="btn crm-btn-ghost crm-btn-icon" type="button" data-global-notifications data-bs-toggle="popover" data-bs-html="true" data-bs-content="<div class='text-muted small'><?= htmlspecialchars($t('agent_playbooks.loading', 'Загрузка...'), ENT_QUOTES, 'UTF-8') ?></div>" aria-label="<?= htmlspecialchars($t('agent_playbooks.notifications', 'Уведомления'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-aria-label="agent_playbooks.notifications"><i class="fa-regular fa-bell" aria-hidden="true"></i></button></div>
    </div></header>
    <main class="crm-content crm-playbooks-page">
      <?php
      $actionsHtml = '<button class="btn crm-btn-secondary btn-sm" type="button" id="pbRefreshBtn" title="' . htmlspecialchars($t('agent_playbooks.btn_refresh', 'Обновить'), ENT_QUOTES, 'UTF-8') . '" aria-label="' . htmlspecialchars($t('agent_playbooks.btn_refresh', 'Обновить'), ENT_QUOTES, 'UTF-8') . '" data-i18n-title="agent_playbooks.btn_refresh" data-i18n-aria-label="agent_playbooks.btn_refresh"><i class="fa-solid fa-arrows-rotate" aria-hidden="true"></i></button>'
        . '<button class="btn crm-btn-primary btn-sm" type="button" id="pbNewBtn" data-i18n="agent_playbooks.btn_new"><i class="fa-solid fa-plus" aria-hidden="true"></i> ' . htmlspecialchars($t('agent_playbooks.btn_new', 'Новый плейбук'), ENT_QUOTES, 'UTF-8') . '</button>';
      crm_page_head(
          [
              ['label' => $t('nav.admin', 'Администрирование'), 'href' => 'index.php?route=admin'],
              ['label' => $t('agent_playbooks.page_title', 'MCP-плейбуки'), 'active' => true],
          ],
          $t('agent_playbooks.page_title', 'MCP-плейбуки'),
          $t('agent_playbooks.subtitle', 'Пользовательские инженерные плейбуки рабочего пространства для MCP-клиентов: prompts/list и prompts/get.'),
          $actionsHtml
      );
      ?>
      <div class="crm-playbooks-hint">
        <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
        <span data-i18n="agent_playbooks.hint"><?= htmlspecialchars($t('agent_playbooks.hint', 'Плейбуки доступны всем аутентифицированным MCP-клиентам рабочего пространства, пока включены. Встроенные имена зарезервированы; используйте {{context}} в тексте, чтобы подставить переданный клиентом контекст.'), ENT_QUOTES, 'UTF-8') ?></span>
      </div>
      <div id="pbList" class="crm-playbooks-list" aria-live="polite"></div>
    </main>
  </div>
</div>

<div id="pbToast" class="crm-playbooks-toast" role="status" aria-live="polite"></div>

<div class="modal fade" id="pbEditorModal" tabindex="-1" aria-hidden="true" aria-labelledby="pbEditorTitle">
  <div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content">
    <div class="modal-header">
      <h2 class="modal-title h5" id="pbEditorTitle" data-i18n="agent_playbooks.new_title"><?= htmlspecialchars($t('agent_playbooks.new_title', 'Новый MCP-плейбук'), ENT_QUOTES, 'UTF-8') ?></h2>
      <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= htmlspecialchars($t('agent_playbooks.cancel', 'Отмена'), ENT_QUOTES, 'UTF-8') ?>"></button>
    </div>
    <div class="modal-body">
      <form id="pbEditorForm" novalidate>
        <input type="hidden" name="public_id" value="">
        <input type="hidden" name="row_version" value="">
        <div class="row g-3 mb-3">
          <div class="col-md-4">
            <label class="form-label" for="pbFieldName" data-i18n="agent_playbooks.name_label"><?= htmlspecialchars($t('agent_playbooks.name_label', 'Имя (slug)'), ENT_QUOTES, 'UTF-8') ?> *</label>
            <input id="pbFieldName" name="name" class="form-control crm-playbooks-mono" maxlength="64" pattern="[a-z0-9][a-z0-9_-]{2,63}" autocomplete="off" placeholder="<?= htmlspecialchars($t('agent_playbooks.name_placeholder', 'team-review'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-placeholder="agent_playbooks.name_placeholder" required>
            <div class="form-text" id="pbNameHelp" data-i18n="agent_playbooks.name_hint"><?= htmlspecialchars($t('agent_playbooks.name_hint', 'Строчные латинские буквы, цифры, дефис и подчёркивание; имя нельзя изменить после создания.'), ENT_QUOTES, 'UTF-8') ?></div>
          </div>
          <div class="col-md-8">
            <label class="form-label" for="pbFieldTitle" data-i18n="agent_playbooks.title_label"><?= htmlspecialchars($t('agent_playbooks.title_label', 'Название'), ENT_QUOTES, 'UTF-8') ?> *</label>
            <input id="pbFieldTitle" name="title" class="form-control" maxlength="160" autocomplete="off" placeholder="<?= htmlspecialchars($t('agent_playbooks.title_placeholder', 'Например: Проверка релиза команды'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-placeholder="agent_playbooks.title_placeholder" required>
          </div>
        </div>
        <div class="mb-3">
          <label class="form-label" for="pbFieldDescription" data-i18n="agent_playbooks.description_label"><?= htmlspecialchars($t('agent_playbooks.description_label', 'Описание'), ENT_QUOTES, 'UTF-8') ?> *</label>
          <input id="pbFieldDescription" name="description" class="form-control" maxlength="500" autocomplete="off" placeholder="<?= htmlspecialchars($t('agent_playbooks.description_placeholder', 'Когда и зачем агенту загружать этот плейбук'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-placeholder="agent_playbooks.description_placeholder" required>
        </div>
        <div class="mb-3">
          <label class="form-label" for="pbFieldBody" data-i18n="agent_playbooks.body_label"><?= htmlspecialchars($t('agent_playbooks.body_label', 'Текст плейбука (Markdown)'), ENT_QUOTES, 'UTF-8') ?> *</label>
          <textarea id="pbFieldBody" name="body_markdown" class="form-control crm-playbooks-body" rows="14" maxlength="16000" placeholder="<?= htmlspecialchars($t('agent_playbooks.body_placeholder', "1. Проверь точный diff и тесты.\n2. Убедись, что изменения соответствуют архитектуре.\n{{context}}"), ENT_QUOTES, 'UTF-8') ?>" data-i18n-placeholder="agent_playbooks.body_placeholder" required></textarea>
          <div class="form-text" data-i18n="agent_playbooks.body_hint"><?= htmlspecialchars($t('agent_playbooks.body_hint', 'Текст инструкции для модели. Плейсхолдер {{context}} заменяется недоверенным контекстом клиента; если его нет, контекст добавляется в конец.'), ENT_QUOTES, 'UTF-8') ?></div>
        </div>
        <div class="form-check">
          <input class="form-check-input" type="checkbox" id="pbFieldEnabled" name="is_enabled" checked>
          <label class="form-check-label" for="pbFieldEnabled" data-i18n="agent_playbooks.enabled_label"><?= htmlspecialchars($t('agent_playbooks.enabled_label', 'Включён и доступен через prompts/list'), ENT_QUOTES, 'UTF-8') ?></label>
        </div>
      </form>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn crm-btn-secondary" data-bs-dismiss="modal" data-i18n="agent_playbooks.cancel"><?= htmlspecialchars($t('agent_playbooks.cancel', 'Отмена'), ENT_QUOTES, 'UTF-8') ?></button>
      <button type="button" class="btn crm-btn-primary" id="pbEditorSaveBtn" data-i18n="agent_playbooks.save"><?= htmlspecialchars($t('agent_playbooks.save', 'Сохранить'), ENT_QUOTES, 'UTF-8') ?></button>
    </div>
  </div></div>
</div>

<div class="modal fade" id="pbConfirmModal" tabindex="-1" aria-hidden="true" aria-labelledby="pbConfirmTitle">
  <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
    <div class="modal-header">
      <h2 class="modal-title h5" id="pbConfirmTitle" data-i18n="agent_playbooks.delete_confirm_title"><?= htmlspecialchars($t('agent_playbooks.delete_confirm_title', 'Удалить плейбук?'), ENT_QUOTES, 'UTF-8') ?></h2>
      <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= htmlspecialchars($t('agent_playbooks.cancel', 'Отмена'), ENT_QUOTES, 'UTF-8') ?>"></button>
    </div>
    <div class="modal-body"><p id="pbConfirmBody" class="mb-0"></p></div>
    <div class="modal-footer">
      <button type="button" class="btn crm-btn-secondary" data-bs-dismiss="modal" data-i18n="agent_playbooks.cancel"><?= htmlspecialchars($t('agent_playbooks.cancel', 'Отмена'), ENT_QUOTES, 'UTF-8') ?></button>
      <button type="button" class="btn crm-btn-danger" id="pbConfirmBtn" data-i18n="agent_playbooks.confirm_delete_btn"><?= htmlspecialchars($t('agent_playbooks.confirm_delete_btn', 'Удалить'), ENT_QUOTES, 'UTF-8') ?></button>
    </div>
  </div></div>
</div>
