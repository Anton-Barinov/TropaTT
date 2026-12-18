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

    <div class="crm-card crm-section-card p-3">
      <div class="crm-section-title fw-semibold mb-1" data-i18n="admin_api_clients.mcp_title"><?= htmlspecialchars($t('admin_api_clients.mcp_title', 'Подключение MCP'), ENT_QUOTES, 'UTF-8') ?></div>
      <p class="small text-muted mb-2" data-i18n="admin_api_clients.mcp_hint"><?= htmlspecialchars($t('admin_api_clients.mcp_hint', 'Ключ выше подходит для MCP-клиентов (Claude Code, Cursor и другие). Скопируйте готовую конфигурацию и подставьте свой ключ.'), ENT_QUOTES, 'UTF-8') ?></p>
      <label class="form-label small mb-1" for="apcMcpEndpoint" data-i18n="admin_api_clients.mcp_endpoint_label"><?= htmlspecialchars($t('admin_api_clients.mcp_endpoint_label', 'Адрес MCP-сервера'), ENT_QUOTES, 'UTF-8') ?></label>
      <div class="input-group input-group-sm mb-2">
        <input class="form-control font-monospace" id="apcMcpEndpoint" type="text" readonly value="">
      </div>
      <label class="form-label small mb-1" for="apcMcpConfig" data-i18n="admin_api_clients.mcp_config_label"><?= htmlspecialchars($t('admin_api_clients.mcp_config_label', 'Конфигурация клиента (.mcp.json)'), ENT_QUOTES, 'UTF-8') ?></label>
      <div class="d-flex gap-2 mb-2 align-items-start">
        <pre class="small mb-0 flex-grow-1 crm-mcp-config" id="apcMcpConfig"></pre>
        <button class="btn btn-sm crm-btn-secondary text-nowrap" type="button" id="apcMcpCopyBtn"
                data-i18n="admin_api_clients.mcp_copy"
                data-copied="<?= htmlspecialchars($t('admin_api_clients.mcp_copied', 'Скопировано'), ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($t('admin_api_clients.mcp_copy', 'Копировать'), ENT_QUOTES, 'UTF-8') ?></button>
      </div>
      <div class="small text-muted" data-i18n="admin_api_clients.mcp_key_once"><?= htmlspecialchars($t('admin_api_clients.mcp_key_once', 'Ключ показывается один раз при создании — сохраните его.'), ENT_QUOTES, 'UTF-8') ?></div>
      <div class="small mt-1"><a href="index.php?route=docs#docs-mcp" data-i18n="admin_api_clients.mcp_docs_link"><?= htmlspecialchars($t('admin_api_clients.mcp_docs_link', 'Документация по MCP'), ENT_QUOTES, 'UTF-8') ?></a></div>
    </div>
  </div>

  <div class="col-xl-8">
    <div id="apcClientDetailWrap">
      <div class="crm-card crm-section-card p-4 text-muted" data-i18n="admin_api_clients.select_client_hint"><?= htmlspecialchars($t('admin_api_clients.select_client_hint', 'Выберите клиента слева, чтобы управлять его ключами.'), ENT_QUOTES, 'UTF-8') ?></div>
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
  <div id="apcClientScopesHint" class="small text-muted mb-2" data-i18n="admin_api_clients.scopes_hint"><?= htmlspecialchars($t('admin_api_clients.scopes_hint', 'Снимите галочку, чтобы выбрать разделы вручную. Снять права ниже своих нельзя.'), ENT_QUOTES, 'UTF-8') ?></div>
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
    <label class="form-check-label" for="apcKeyFullAccess" data-i18n="admin_api_clients.full_access_client"><?= htmlspecialchars($t('admin_api_clients.full_access_client', 'Права как у клиента (по умолчанию)'), ENT_QUOTES, 'UTF-8') ?></label>
  </div>
  <div class="small text-muted mb-2" data-i18n="admin_api_clients.scopes_hint"><?= htmlspecialchars($t('admin_api_clients.scopes_hint', 'Снимите галочку, чтобы выбрать разделы вручную. Снять права ниже своих нельзя.'), ENT_QUOTES, 'UTF-8') ?></div>
  <div id="apcKeyScopesBlock" class="border rounded p-2 crm-max-h-320 crm-overflow-auto d-none"></div>
</div><div class="modal-footer"><button class="btn crm-btn-secondary" type="button" data-bs-dismiss="modal" data-i18n="page.cancel"><?= htmlspecialchars($t('page.cancel', 'Отмена'), ENT_QUOTES, 'UTF-8') ?></button><button class="btn crm-btn-primary" type="submit" data-i18n="admin_api_clients.issue_btn"><?= htmlspecialchars($t('admin_api_clients.issue_btn', 'Выпустить ключ'), ENT_QUOTES, 'UTF-8') ?></button></div></form></div></div></div>

<div class="modal fade" id="apcRevealModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><div class="modal-header"><h5 class="modal-title" data-i18n="admin_api_clients.reveal_title"><?= htmlspecialchars($t('admin_api_clients.reveal_title', 'Ключ создан'), ENT_QUOTES, 'UTF-8') ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= htmlspecialchars($t('page.close', 'Закрыть'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-aria-label="page.close"></button></div><div class="modal-body">
  <div class="alert alert-warning py-2" data-i18n="admin_api_clients.reveal_once_warning"><?= htmlspecialchars($t('admin_api_clients.reveal_once_warning', 'Ключ показывается только один раз. Скопируйте и сохраните его сейчас.'), ENT_QUOTES, 'UTF-8') ?></div>
  <div class="input-group"><input class="form-control font-monospace" id="apcRevealKeyInput" type="text" readonly><button class="btn crm-btn-secondary" id="apcRevealCopyBtn" type="button" data-i18n="page.copy"><?= htmlspecialchars($t('page.copy', 'Копировать'), ENT_QUOTES, 'UTF-8') ?></button></div>
  <div class="small text-muted mt-2" id="apcRevealKeyLabel"></div>
  <div class="small text-muted mt-1" id="apcRevealKeyId"></div>
  <div class="small text-muted mt-1" id="apcRevealKeyHint"><em><?= htmlspecialchars($t('admin_api_clients.reveal_key_hint', 'Используйте этот ключ для авторизации (Authorization: Bearer). Значение в таблице ниже — это ID ключа для управления, не сам ключ.'), ENT_QUOTES, 'UTF-8') ?></em></div>
</div><div class="modal-footer"><button class="btn crm-btn-primary" type="button" data-bs-dismiss="modal" data-i18n="page.done"><?= htmlspecialchars($t('page.done', 'Готово'), ENT_QUOTES, 'UTF-8') ?></button></div></div></div></div>

</main></div></div>
<script nonce="<?= htmlspecialchars((string)($csp_nonce ?? ''), ENT_QUOTES, 'UTF-8') ?>">
(function () {
  var endpoint = document.getElementById('apcMcpEndpoint');
  var config = document.getElementById('apcMcpConfig');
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
  } catch (e) { /* keep the block empty rather than break the page */ }

  var btn = document.getElementById('apcMcpCopyBtn');
  if (!btn) { return; }
  var copiedLabel = btn.getAttribute('data-copied') || btn.textContent;
  var restoreLabel = btn.textContent;
  var flash = function () {
    btn.textContent = copiedLabel;
    setTimeout(function () { btn.textContent = restoreLabel; }, 1500);
  };
  btn.addEventListener('click', function () {
    var text = config.textContent || '';
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(flash, selectAndCopy);
    } else {
      selectAndCopy();
    }
  });
  function selectAndCopy() {
    try {
      var range = document.createRange();
      range.selectNodeContents(config);
      var selection = window.getSelection();
      selection.removeAllRanges();
      selection.addRange(range);
      if (document.execCommand('copy')) { flash(); }
    } catch (e) { /* the user can still select the text manually */ }
  }
})();
</script>
