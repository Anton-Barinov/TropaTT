<?php declare(strict_types=1); ?>
<?php $title = $t('admin_api_clients.title', 'TropaTT — API-клиенты'); ?>
<body data-page="admin-api-clients" data-protected="1"><div class="crm-app"><aside class="crm-sidebar"><div class="crm-brand"><span class="crm-brand-mark"></span> <?= htmlspecialchars($t('app.name', 'TropaTT'), ENT_QUOTES, 'UTF-8') ?></div><nav class="nav flex-column crm-nav"></nav></aside>
<div class="crm-main-wrap"><header class="crm-topbar py-2"><div class="container-fluid"></div></header>
<main class="crm-content crm-admin-page crm-admin-api-page"><div class="crm-page-head"><div><ol class="breadcrumb mb-1"><li class="breadcrumb-item"><a href="index.php?route=admin" data-i18n="nav.admin"><?= htmlspecialchars($t('nav.admin', 'Администрирование'), ENT_QUOTES, 'UTF-8') ?></a></li><li class="breadcrumb-item active" data-i18n="admin_api_clients.page_title"><?= htmlspecialchars($t('admin_api_clients.page_title', 'API-клиенты'), ENT_QUOTES, 'UTF-8') ?></li></ol><h1 class="crm-page-title" data-i18n="admin_api_clients.page_title"><?= htmlspecialchars($t('admin_api_clients.page_title', 'API-клиенты'), ENT_QUOTES, 'UTF-8') ?></h1><p class="crm-subtitle" data-i18n="admin_api_clients.subtitle"><?= htmlspecialchars($t('admin_api_clients.subtitle', 'Интеграционные приложения и их ключи доступа.'), ENT_QUOTES, 'UTF-8') ?></p></div><div class="crm-page-actions"><button class="btn crm-btn-primary" id="apcNewClientBtn" type="button" data-i18n="admin_api_clients.new_client_btn"><?= htmlspecialchars($t('admin_api_clients.new_client_btn', 'Новый клиент'), ENT_QUOTES, 'UTF-8') ?></button><a class="btn crm-btn-secondary" href="index.php?route=admin-webhooks" data-i18n="admin_api_clients.webhooks_link"><?= htmlspecialchars($t('admin_api_clients.webhooks_link', 'Вебхуки'), ENT_QUOTES, 'UTF-8') ?></a><a class="btn crm-btn-secondary" href="index.php?route=admin" data-i18n="admin_api_clients.back_to_admin"><?= htmlspecialchars($t('admin_api_clients.back_to_admin', 'Админка'), ENT_QUOTES, 'UTF-8') ?></a></div></div>

<div class="row g-3 align-items-start">
  <div class="col-xl-4">
    <div class="crm-card crm-toolbar-surface crm-filters-card mb-3">
      <div class="d-flex gap-2 flex-wrap">
        <input id="apcSearchInput" class="form-control crm-field-w-220" placeholder="<?= htmlspecialchars($t('admin_api_clients.search_placeholder', 'Поиск клиента'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-placeholder="admin_api_clients.search_placeholder">
        <select id="apcActiveFilter" class="form-select crm-field-w-160">
          <option value="" data-i18n="admin_api_clients.filter_all"><?= htmlspecialchars($t('admin_api_clients.filter_all', 'Все'), ENT_QUOTES, 'UTF-8') ?></option>
          <option value="1" data-i18n="admin_api_clients.filter_active"><?= htmlspecialchars($t('admin_api_clients.filter_active', 'Активные'), ENT_QUOTES, 'UTF-8') ?></option>
          <option value="0" data-i18n="admin_api_clients.filter_inactive"><?= htmlspecialchars($t('admin_api_clients.filter_inactive', 'Неактивные'), ENT_QUOTES, 'UTF-8') ?></option>
        </select>
      </div>
    </div>

    <div class="crm-card crm-section-card p-0 crm-admin-api-clients-list">
      <div id="apcClientsList" class="crm-admin-api-clients-list-inner">
        <div class="p-4 text-muted" data-i18n="admin_api_clients.loading"><?= htmlspecialchars($t('admin_api_clients.loading', 'Загрузка API-клиентов...'), ENT_QUOTES, 'UTF-8') ?></div>
      </div>
    </div>
  </div>

  <div class="col-xl-8">
    <div id="apcClientDetailWrap">
      <div class="crm-card crm-section-card p-4 text-muted" data-i18n="admin_api_clients.select_client_hint"><?= htmlspecialchars($t('admin_api_clients.select_client_hint', 'Выберите клиента слева, чтобы управлять его ключами.'), ENT_QUOTES, 'UTF-8') ?></div>
    </div>

    <div class="crm-card crm-section-card p-3 mt-3" id="apcMcpGuideCard">
      <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
        <div class="crm-section-title fw-semibold mb-0" data-i18n="admin_api_clients.mcp_title"><?= htmlspecialchars($t('admin_api_clients.mcp_title', 'Подключение MCP'), ENT_QUOTES, 'UTF-8') ?></div>
        <div class="d-flex gap-2">
          <a class="small" href="index.php?route=admin-agent-observability" data-i18n="admin_api_clients.mcp_observability_link"><?= htmlspecialchars($t('admin_api_clients.mcp_observability_link', 'Наблюдаемость'), ENT_QUOTES, 'UTF-8') ?></a>
          <a class="small" href="index.php?route=docs#docs-mcp" data-i18n="admin_api_clients.mcp_docs_link"><?= htmlspecialchars($t('admin_api_clients.mcp_docs_link', 'Документация по MCP'), ENT_QUOTES, 'UTF-8') ?></a>
        </div>
      </div>
      <ol class="small text-muted ps-3 mb-3">
        <li class="mb-1" data-i18n="admin_api_clients.mcp_step_1"><?= htmlspecialchars($t('admin_api_clients.mcp_step_1', 'Создайте API-клиент и выпустите ключ (по умолчанию — безопасные права только на чтение).'), ENT_QUOTES, 'UTF-8') ?></li>
        <li class="mb-1" data-i18n="admin_api_clients.mcp_step_2"><?= htmlspecialchars($t('admin_api_clients.mcp_step_2', 'Сразу после выпуска ключа скопируйте готовую конфигурацию с подставленным ключом из окна «Ключ создан».'), ENT_QUOTES, 'UTF-8') ?></li>
        <li data-i18n="admin_api_clients.mcp_step_3"><?= htmlspecialchars($t('admin_api_clients.mcp_step_3', 'Вставьте конфигурацию в Claude Code, Cursor или другой MCP-клиент и выполните тестовый вызов.'), ENT_QUOTES, 'UTF-8') ?></li>
      </ol>
      <div class="alert alert-warning py-2 px-3 small mb-3" data-i18n="admin_api_clients.mcp_root_warning"><?= htmlspecialchars($t('admin_api_clients.mcp_root_warning', 'Важно: при включённой политике CRM_MCP_DENY_ROOT (по умолчанию) MCP-вызовы от имени root-пользователя отклоняются с кодом ROOT_MCP_ACCESS_DENIED. Для подключения агентов выпускайте ключ от имени обычного (non-root) участника организации.'), ENT_QUOTES, 'UTF-8') ?></div>
      <label class="form-label small mb-1" for="apcMcpEndpoint" data-i18n="admin_api_clients.mcp_endpoint_label"><?= htmlspecialchars($t('admin_api_clients.mcp_endpoint_label', 'Адрес MCP-сервера'), ENT_QUOTES, 'UTF-8') ?></label>
      <div class="input-group input-group-sm mb-3">
        <input class="form-control font-monospace" id="apcMcpEndpoint" type="text" readonly value="">
        <button class="btn crm-btn-secondary text-nowrap" type="button" id="apcMcpEndpointCopyBtn" data-i18n="page.copy" data-copied="<?= htmlspecialchars($t('admin_api_clients.mcp_copied', 'Скопировано'), ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($t('page.copy', 'Копировать'), ENT_QUOTES, 'UTF-8') ?></button>
      </div>
      <div class="d-flex justify-content-between align-items-center mb-1">
        <label class="form-label small mb-0" for="apcMcpConfig" data-i18n="admin_api_clients.mcp_config_label"><?= htmlspecialchars($t('admin_api_clients.mcp_config_label', 'Конфигурация клиента (.mcp.json)'), ENT_QUOTES, 'UTF-8') ?></label>
        <button class="btn btn-sm crm-btn-secondary text-nowrap" type="button" id="apcMcpCopyBtn"
                data-i18n="admin_api_clients.mcp_copy"
                data-copied="<?= htmlspecialchars($t('admin_api_clients.mcp_copied', 'Скопировано'), ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($t('admin_api_clients.mcp_copy', 'Копировать'), ENT_QUOTES, 'UTF-8') ?></button>
      </div>
      <pre class="small mb-3 p-2 border rounded crm-mcp-config" id="apcMcpConfig"></pre>
      <div class="d-flex justify-content-between align-items-center mb-1">
        <label class="form-label small mb-0" for="apcMcpCliCmd" data-i18n="admin_api_clients.mcp_cli_label"><?= htmlspecialchars($t('admin_api_clients.mcp_cli_label', 'Команда для Claude Code (CLI)'), ENT_QUOTES, 'UTF-8') ?></label>
        <button class="btn btn-sm crm-btn-secondary text-nowrap" type="button" id="apcMcpCliCopyBtn"
                data-i18n="admin_api_clients.mcp_copy"
                data-copied="<?= htmlspecialchars($t('admin_api_clients.mcp_copied', 'Скопировано'), ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($t('admin_api_clients.mcp_copy', 'Копировать'), ENT_QUOTES, 'UTF-8') ?></button>
      </div>
      <pre class="small mb-2 p-2 border rounded crm-mcp-config crm-mcp-cli" id="apcMcpCliCmd"></pre>
      <div class="small text-muted" data-i18n="admin_api_clients.mcp_key_once"><?= htmlspecialchars($t('admin_api_clients.mcp_key_once', 'Ключ показывается один раз при создании — сохраните его.'), ENT_QUOTES, 'UTF-8') ?></div>
    </div>
  </div>
</div>

<div class="modal fade" id="apcClientModal" tabindex="-1"><div class="modal-dialog modal-lg modal-dialog-centered"><div class="modal-content"><div class="modal-header"><h5 class="modal-title" id="apcClientModalTitle"><?= htmlspecialchars($t('admin_api_clients.modal_client_title', 'Клиент'), ENT_QUOTES, 'UTF-8') ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= htmlspecialchars($t('page.close', 'Закрыть'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-aria-label="page.close"></button></div><form id="apcClientForm"><div class="modal-body">
  <input type="hidden" name="public_id">
  <div class="mb-3"><label class="form-label" data-i18n="admin_api_clients.field_title"><?= htmlspecialchars($t('admin_api_clients.field_title', 'Название'), ENT_QUOTES, 'UTF-8') ?></label><input class="form-control" name="title" maxlength="255" required></div>
  <div class="mb-3"><label class="form-label" data-i18n="admin_api_clients.field_is_active"><?= htmlspecialchars($t('admin_api_clients.field_is_active', 'Активен'), ENT_QUOTES, 'UTF-8') ?></label><select class="form-select" name="is_active"><option value="1" data-i18n="admin_api_clients.opt_yes"><?= htmlspecialchars($t('admin_api_clients.opt_yes', 'Да'), ENT_QUOTES, 'UTF-8') ?></option><option value="0" data-i18n="admin_api_clients.opt_no"><?= htmlspecialchars($t('admin_api_clients.opt_no', 'Нет'), ENT_QUOTES, 'UTF-8') ?></option></select></div>
  <div class="mb-1 d-flex align-items-center gap-2">
    <input type="checkbox" class="form-check-input m-0" id="apcClientFullAccess">
    <label class="form-check-label" for="apcClientFullAccess" data-i18n="admin_api_clients.full_access_like_me"><?= htmlspecialchars($t('admin_api_clients.full_access_like_me', 'Полный доступ — как у меня'), ENT_QUOTES, 'UTF-8') ?></label>
  </div>
  <div class="small text-muted mb-2" data-i18n="admin_api_clients.client_auto_key_note"><?= htmlspecialchars($t('admin_api_clients.client_auto_key_note', 'После создания клиента автоматически выпустится первый ключ — вы сразу получите готовую конфигурацию MCP.'), ENT_QUOTES, 'UTF-8') ?></div>
  <div id="apcClientScopesHint" class="small text-muted mb-2" data-i18n="admin_api_clients.client_scopes_hint"><?= htmlspecialchars($t('admin_api_clients.client_scopes_hint', 'По умолчанию включены только права на чтение. Отметьте нужные разделы ниже или выберите полный доступ.'), ENT_QUOTES, 'UTF-8') ?></div>
  <div id="apcClientScopesBlock" class="border rounded p-2 crm-max-h-320 crm-overflow-auto d-none"></div>
</div><div class="modal-footer"><button class="btn crm-btn-secondary" type="button" data-bs-dismiss="modal" data-i18n="page.cancel"><?= htmlspecialchars($t('page.cancel', 'Отмена'), ENT_QUOTES, 'UTF-8') ?></button><button class="btn crm-btn-primary" type="submit" data-i18n="admin_api_clients.save_btn"><?= htmlspecialchars($t('admin_api_clients.save_btn', 'Сохранить'), ENT_QUOTES, 'UTF-8') ?></button></div></form></div></div></div>

<div class="modal fade" id="apcKeyModal" tabindex="-1"><div class="modal-dialog modal-lg modal-dialog-centered"><div class="modal-content"><div class="modal-header"><h5 class="modal-title" data-i18n="admin_api_clients.modal_key_title"><?= htmlspecialchars($t('admin_api_clients.modal_key_title', 'Новый ключ'), ENT_QUOTES, 'UTF-8') ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= htmlspecialchars($t('page.close', 'Закрыть'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-aria-label="page.close"></button></div><form id="apcKeyForm"><div class="modal-body">
  <div class="mb-3"><label class="form-label" data-i18n="admin_api_clients.field_key_name"><?= htmlspecialchars($t('admin_api_clients.field_key_name', 'Название ключа'), ENT_QUOTES, 'UTF-8') ?></label><input class="form-control" name="name" maxlength="255" placeholder="<?= htmlspecialchars($t('admin_api_clients.placeholder_key_name', 'например: CI, скрипт синхронизации'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-placeholder="admin_api_clients.placeholder_key_name"></div>
  <div class="mb-3"><label class="form-label" data-i18n="admin_api_clients.field_ttl"><?= htmlspecialchars($t('admin_api_clients.field_ttl', 'Срок жизни'), ENT_QUOTES, 'UTF-8') ?></label><select class="form-select" name="ttl"><option value="" data-i18n="admin_api_clients.ttl_never"><?= htmlspecialchars($t('admin_api_clients.ttl_never', 'Без срока'), ENT_QUOTES, 'UTF-8') ?></option><option value="30" data-i18n="admin_api_clients.ttl_30"><?= htmlspecialchars($t('admin_api_clients.ttl_30', '30 дней'), ENT_QUOTES, 'UTF-8') ?></option><option value="90" data-i18n="admin_api_clients.ttl_90"><?= htmlspecialchars($t('admin_api_clients.ttl_90', '90 дней'), ENT_QUOTES, 'UTF-8') ?></option><option value="365" data-i18n="admin_api_clients.ttl_365"><?= htmlspecialchars($t('admin_api_clients.ttl_365', '1 год'), ENT_QUOTES, 'UTF-8') ?></option><option value="custom" data-i18n="admin_api_clients.ttl_custom"><?= htmlspecialchars($t('admin_api_clients.ttl_custom', 'Свой срок'), ENT_QUOTES, 'UTF-8') ?></option></select></div>
  <div class="mb-3 d-none" id="apcKeyExpiryWrap"><label class="form-label" data-i18n="admin_api_clients.field_expires_at"><?= htmlspecialchars($t('admin_api_clients.field_expires_at', 'Действует до'), ENT_QUOTES, 'UTF-8') ?></label><input class="form-control" type="datetime-local" name="expires_at_local"></div>
  <div class="mb-3"><label class="form-label" data-i18n="admin_api_clients.field_resource_binding"><?= htmlspecialchars($t('admin_api_clients.field_resource_binding', 'Привязка к ресурсу'), ENT_QUOTES, 'UTF-8') ?></label><select class="form-select" name="bound_resource_type"><option value="" data-i18n="admin_api_clients.binding_none"><?= htmlspecialchars($t('admin_api_clients.binding_none', 'Без привязки'), ENT_QUOTES, 'UTF-8') ?></option><option value="project" data-i18n="admin_api_clients.binding_project"><?= htmlspecialchars($t('admin_api_clients.binding_project', 'Проект'), ENT_QUOTES, 'UTF-8') ?></option><option value="task" data-i18n="admin_api_clients.binding_task"><?= htmlspecialchars($t('admin_api_clients.binding_task', 'Задача'), ENT_QUOTES, 'UTF-8') ?></option></select><div class="small text-muted mt-1" data-i18n="admin_api_clients.binding_hint"><?= htmlspecialchars($t('admin_api_clients.binding_hint', 'Неизменяемая привязка ограничивает ключ строго одним проектом или задачей (REST, MCP и фоновые запуски).'), ENT_QUOTES, 'UTF-8') ?></div></div>
  <div class="mb-3 d-none" id="apcKeyBoundResourceIdWrap"><label class="form-label" data-i18n="admin_api_clients.field_resource_public_id"><?= htmlspecialchars($t('admin_api_clients.field_resource_public_id', 'Public ID ресурса'), ENT_QUOTES, 'UTF-8') ?></label><input class="form-control font-monospace" type="text" name="bound_resource_public_id" maxlength="64" placeholder="<?= htmlspecialchars($t('admin_api_clients.placeholder_resource_public_id', 'prj_... или tsk_...'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-placeholder="admin_api_clients.placeholder_resource_public_id"></div>
  <div class="mb-1 d-flex align-items-center gap-2">
    <input type="checkbox" class="form-check-input m-0" id="apcKeyFullAccess">
    <label class="form-check-label" for="apcKeyFullAccess" data-i18n="admin_api_clients.inherit_client_scopes"><?= htmlspecialchars($t('admin_api_clients.inherit_client_scopes', 'Унаследовать все права клиента'), ENT_QUOTES, 'UTF-8') ?></label>
  </div>
  <div class="small text-muted mb-2" data-i18n="admin_api_clients.key_scopes_hint"><?= htmlspecialchars($t('admin_api_clients.key_scopes_hint', 'По умолчанию выбраны безопасные права только на чтение (в пределах прав клиента).'), ENT_QUOTES, 'UTF-8') ?></div>
  <div id="apcKeyScopesBlock" class="border rounded p-2 crm-max-h-320 crm-overflow-auto d-none"></div>
</div><div class="modal-footer"><button class="btn crm-btn-secondary" type="button" data-bs-dismiss="modal" data-i18n="page.cancel"><?= htmlspecialchars($t('page.cancel', 'Отмена'), ENT_QUOTES, 'UTF-8') ?></button><button class="btn crm-btn-primary" type="submit" data-i18n="admin_api_clients.issue_btn"><?= htmlspecialchars($t('admin_api_clients.issue_btn', 'Выпустить ключ'), ENT_QUOTES, 'UTF-8') ?></button></div></form></div></div></div>

<div class="modal fade" id="apcRevealModal" tabindex="-1"><div class="modal-dialog modal-lg modal-dialog-centered"><div class="modal-content"><div class="modal-header"><h5 class="modal-title" data-i18n="admin_api_clients.reveal_title"><?= htmlspecialchars($t('admin_api_clients.reveal_title', 'Ключ создан'), ENT_QUOTES, 'UTF-8') ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= htmlspecialchars($t('page.close', 'Закрыть'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-aria-label="page.close"></button></div><div class="modal-body">
  <div class="alert alert-warning py-2 small" data-i18n="admin_api_clients.reveal_once_warning"><?= htmlspecialchars($t('admin_api_clients.reveal_once_warning', 'Ключ показывается только один раз. Скопируйте и сохраните его сейчас.'), ENT_QUOTES, 'UTF-8') ?></div>
  <label class="form-label small mb-1" for="apcRevealKeyInput" data-i18n="admin_api_clients.reveal_step_key"><?= htmlspecialchars($t('admin_api_clients.reveal_step_key', '1. Ваш API-ключ'), ENT_QUOTES, 'UTF-8') ?></label>
  <div class="input-group input-group-sm mb-2"><input class="form-control font-monospace" id="apcRevealKeyInput" type="text" readonly><button class="btn crm-btn-secondary" id="apcRevealCopyBtn" type="button" data-i18n="page.copy"><?= htmlspecialchars($t('page.copy', 'Копировать'), ENT_QUOTES, 'UTF-8') ?></button></div>
  <div class="small text-muted" id="apcRevealKeyLabel"></div>
  <div class="small text-muted mb-3" id="apcRevealKeyId"></div>
  <div class="d-flex justify-content-between align-items-center mb-1">
    <label class="form-label small mb-0" for="apcRevealMcpConfig" data-i18n="admin_api_clients.reveal_step_mcp"><?= htmlspecialchars($t('admin_api_clients.reveal_step_mcp', '2. Готовая конфигурация .mcp.json (ключ уже подставлен)'), ENT_QUOTES, 'UTF-8') ?></label>
    <button class="btn btn-sm crm-btn-secondary text-nowrap" id="apcRevealMcpCopyBtn" type="button" data-i18n="page.copy"><?= htmlspecialchars($t('page.copy', 'Копировать'), ENT_QUOTES, 'UTF-8') ?></button>
  </div>
  <pre class="small mb-3 p-2 border rounded crm-mcp-config" id="apcRevealMcpConfig"></pre>
  <div class="d-flex justify-content-between align-items-center mb-1">
    <label class="form-label small mb-0" for="apcRevealCliCmd" data-i18n="admin_api_clients.reveal_step_cli"><?= htmlspecialchars($t('admin_api_clients.reveal_step_cli', '3. Команда для Claude Code (CLI)'), ENT_QUOTES, 'UTF-8') ?></label>
    <button class="btn btn-sm crm-btn-secondary text-nowrap" id="apcRevealCliCopyBtn" type="button" data-i18n="page.copy"><?= htmlspecialchars($t('page.copy', 'Копировать'), ENT_QUOTES, 'UTF-8') ?></button>
  </div>
  <pre class="small mb-2 p-2 border rounded crm-mcp-config crm-mcp-cli" id="apcRevealCliCmd"></pre>
  <div class="small text-muted mt-2" id="apcRevealKeyHint"><em data-i18n="admin_api_clients.reveal_root_note"><?= htmlspecialchars($t('admin_api_clients.reveal_root_note', 'Примечание: при включённой политике CRM_MCP_DENY_ROOT ключи root-пользователя отклоняются при вызове MCP (ROOT_MCP_ACCESS_DENIED). Используйте ключ обычного (non-root) участника организации.'), ENT_QUOTES, 'UTF-8') ?></em></div>
</div><div class="modal-footer"><button class="btn crm-btn-primary" type="button" data-bs-dismiss="modal" data-i18n="page.done"><?= htmlspecialchars($t('page.done', 'Готово'), ENT_QUOTES, 'UTF-8') ?></button></div></div></div></div>

</main></div></div>
<script nonce="<?= htmlspecialchars((string)($csp_nonce ?? ''), ENT_QUOTES, 'UTF-8') ?>">
(function () {
  var endpoint = document.getElementById('apcMcpEndpoint');
  var config = document.getElementById('apcMcpConfig');
  var cliCmd = document.getElementById('apcMcpCliCmd');
  if (!endpoint || !config) { return; }
  try {
    var url = (window.CRM && window.CRM.api && window.CRM.api.buildUrl)
      ? window.CRM.api.buildUrl('api/v1/mcp')
      : new URL('../api/index.php?route=api/v1/mcp', window.location.href).href;
    endpoint.value = url;
    config.textContent = JSON.stringify({
      mcpServers: {
        tropatt: {
          type: 'http',
          url: url,
          headers: { Authorization: 'Bearer apk_YOUR_API_KEY' }
        }
      }
    }, null, 2);
    if (cliCmd) {
      cliCmd.textContent = 'claude mcp add --transport http tropatt "' + url + '" --header "Authorization: Bearer apk_YOUR_API_KEY"';
    }
  } catch (e) { /* keep the block empty rather than break the page */ }

  function bindCopy(btnId, getText) {
    var btn = document.getElementById(btnId);
    if (!btn) { return; }
    var copiedLabel = btn.getAttribute('data-copied') || 'Copied';
    var restoreLabel = btn.getAttribute('data-orig-label') || btn.textContent;
    btn.setAttribute('data-orig-label', restoreLabel);
    var flash = function () {
      btn.textContent = copiedLabel;
      if (window.CRM && window.CRM.toast) { window.CRM.toast(copiedLabel); }
      setTimeout(function () { btn.textContent = restoreLabel; }, 1500);
    };
    var fallback = function (text) {
      try {
        var ta = document.createElement('textarea');
        ta.value = text;
        ta.setAttribute('readonly', '');
        ta.style.position = 'fixed';
        ta.style.opacity = '0';
        ta.style.left = '-9999px';
        document.body.appendChild(ta);
        ta.focus();
        ta.select();
        var ok = document.execCommand('copy');
        document.body.removeChild(ta);
        if (ok) { flash(); }
      } catch (e) { /* user can select text manually */ }
    };
    btn.addEventListener('click', function () {
      var text = getText() || '';
      if (!text) { return; }
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(flash, function () { fallback(text); });
      } else {
        fallback(text);
      }
    });
  }
  bindCopy('apcMcpEndpointCopyBtn', function () { return endpoint.value; });
  bindCopy('apcMcpCopyBtn', function () { return config.textContent; });
  bindCopy('apcMcpCliCopyBtn', function () { return cliCmd ? cliCmd.textContent : ''; });
})();
</script>
