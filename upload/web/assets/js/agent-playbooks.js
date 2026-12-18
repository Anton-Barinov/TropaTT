/**
 * Admin workspace for custom MCP playbooks (prompts/list & prompts/get).
 * Uses only the internal REST API client and bootstrap modals.
 */
window.CRM = window.CRM || {};
window.CRM.playbooks = (function () {
  'use strict';

  var state = {
    items: [],
    loadSeq: 0,
    confirmAction: null,
    saveBusy: false
  };
  var dom = {};

  function qs(selector, root) {
    return (root || document).querySelector(selector);
  }

  function esc(value) {
    return String(value == null ? '' : value).replace(/[&<>"']/g, function (ch) {
      if (ch === '&') return '&amp;';
      if (ch === '<') return '&lt;';
      if (ch === '>') return '&gt;';
      if (ch === '"') return '&quot;';
      return '&#39;';
    });
  }

  function pbT(key, fallback, replacements) {
    var value;
    if (window.CRM && window.CRM.i18n && typeof window.CRM.i18n.t === 'function') {
      value = window.CRM.i18n.t('agent_playbooks.' + key, fallback || key);
    } else {
      value = fallback || key;
    }
    if (replacements && typeof replacements === 'object') {
      Object.keys(replacements).forEach(function (name) {
        value = value.replace(new RegExp('\\{' + name + '\\}', 'g'), String(replacements[name]));
      });
    }
    return value;
  }

  function getApi() {
    return window.CRM && window.CRM.api && typeof window.CRM.api.request === 'function' ? window.CRM.api : null;
  }

  function request(route, options) {
    var api = getApi();
    if (!api) {
      return Promise.reject(new Error(pbT('error_generic', 'Операция не выполнена')));
    }
    return api.request(route, options || {});
  }

  function formatError(error, fallback) {
    var normalized = null;
    if (window.CRM && window.CRM.api && typeof window.CRM.api.normalizeError === 'function') {
      try {
        normalized = window.CRM.api.normalizeError(error, fallback);
      } catch (e) {}
    }
    if (!normalized) {
      normalized = { message: (error && error.message) || fallback || '' };
    }
    if (window.CRM && window.CRM.api && typeof window.CRM.api.formatErrorMessage === 'function') {
      try {
        return window.CRM.api.formatErrorMessage(normalized, { withRequestId: false });
      } catch (e) {}
    }
    return normalized.message || fallback || pbT('error_generic', 'Операция не выполнена');
  }

  function notify(message, type) {
    var toast = dom.toast || (dom.toast = qs('#pbToast'));
    if (!toast) return;
    var item = document.createElement('div');
    item.className = 'crm-playbooks-toast-item is-' + (type || 'info');
    item.textContent = String(message || '');
    toast.appendChild(item);
    while (toast.children.length > 3) {
      toast.removeChild(toast.firstChild);
    }
    window.setTimeout(function () {
      if (item.parentNode === toast) {
        toast.removeChild(item);
      }
    }, 4600);
  }

  function busy(button, isBusy) {
    if (!button) return;
    button.disabled = !!isBusy;
    button.classList.toggle('is-loading', !!isBusy);
  }

  function modal(id) {
    var el = document.getElementById(id);
    if (!el || !window.bootstrap || !window.bootstrap.Modal) return null;
    return window.bootstrap.Modal.getOrCreateInstance(el);
  }

  function showModal(id) {
    var m = modal(id);
    if (m) m.show();
  }

  function hideModal(id) {
    var m = modal(id);
    if (m) m.hide();
  }

  function locale() {
    try {
      if (window.CRM && window.CRM.i18n && typeof window.CRM.i18n.safeIntlLocale === 'function') {
        var raw = window.CRM.api && typeof window.CRM.api.getPreferredLocale === 'function'
          ? window.CRM.api.getPreferredLocale()
          : (window.CRM.locale || '');
        return window.CRM.i18n.safeIntlLocale(raw, 'ru-RU');
      }
    } catch (e) {}
    return undefined;
  }

  function formatDate(value) {
    if (!value) return '—';
    var raw = String(value).trim();
    var parsed = new Date(raw.indexOf('T') > -1 ? raw : raw.replace(' ', 'T') + 'Z');
    if (isNaN(parsed.getTime())) parsed = new Date(raw);
    if (isNaN(parsed.getTime())) return raw;
    try {
      return parsed.toLocaleString(locale(), {
        day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit'
      });
    } catch (e) {
      return raw;
    }
  }

  function renderLoading() {
    dom.list.innerHTML = '<div class="crm-playbooks-loading"><i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i><span>'
      + esc(pbT('loading_list', 'Загрузка плейбуков...')) + '</span></div>';
  }

  function renderEmpty() {
    dom.list.innerHTML = '<div class="crm-playbooks-empty"><strong>' + esc(pbT('empty_title', 'Пользовательских плейбуков пока нет')) + '</strong>'
      + '<p>' + esc(pbT('empty_text', 'Создайте плейбук — он появится у MCP-клиентов в prompts/list и будет доступен через prompts/get.')) + '</p>'
      + '<button type="button" class="btn crm-btn-secondary btn-sm mt-2" data-pb-action="new">' + esc(pbT('btn_new', 'Новый плейбук')) + '</button></div>';
  }

  function renderLoadError(error) {
    var message = formatError(error, pbT('error_load_text', 'Проверьте соединение и попробуйте снова.'));
    dom.list.innerHTML = '<div class="crm-playbooks-empty"><strong>' + esc(pbT('error_load_title', 'Не удалось загрузить плейбуки')) + '</strong>'
      + '<p>' + esc(message) + '</p>'
      + '<button type="button" class="btn crm-btn-secondary btn-sm mt-2" data-pb-action="retry">' + esc(pbT('retry', 'Повторить')) + '</button></div>';
  }

  function renderList(items) {
    if (!items || !items.length) {
      renderEmpty();
      return;
    }
    dom.list.innerHTML = items.map(function (item) {
      var enabled = !!item.is_enabled;
      return '<article class="crm-playbooks-card' + (enabled ? '' : ' is-disabled') + '" data-playbook-id="' + esc(item.public_id) + '">'
        + '<div class="crm-playbooks-card-main">'
        + '<div class="crm-playbooks-card-top">'
        + '<span class="crm-playbooks-name">' + esc(item.name) + '</span>'
        + '<span class="crm-playbooks-status ' + (enabled ? 'is-enabled' : 'is-disabled') + '">'
        + esc(pbT(enabled ? 'status_enabled' : 'status_disabled', enabled ? 'Включён' : 'Отключён')) + '</span>'
        + '</div>'
        + '<div class="crm-playbooks-card-title">' + esc(item.title) + '</div>'
        + '<div class="crm-playbooks-card-desc">' + esc(item.description) + '</div>'
        + '<div class="crm-playbooks-card-meta"><span>' + esc(pbT('updated_at', 'Обновлено')) + ': ' + esc(formatDate(item.updated_at)) + '</span>'
        + '<span>' + esc(pbT('version_label', 'Версия')) + ': ' + esc(Number(item.row_version) || 1) + '</span></div>'
        + '</div>'
        + '<div class="crm-playbooks-actions">'
        + '<button type="button" class="btn crm-btn-ghost btn-sm" data-pb-action="edit" data-id="' + esc(item.public_id) + '" title="' + esc(pbT('edit', 'Редактировать')) + '" aria-label="' + esc(pbT('edit', 'Редактировать')) + '"><i class="fa-solid fa-pen" aria-hidden="true"></i></button>'
        + '<button type="button" class="btn crm-btn-ghost btn-sm text-danger" data-pb-action="delete" data-id="' + esc(item.public_id) + '" title="' + esc(pbT('delete', 'Удалить')) + '" aria-label="' + esc(pbT('delete', 'Удалить')) + '"><i class="fa-solid fa-trash-can" aria-hidden="true"></i></button>'
        + '</div>'
        + '</article>';
    }).join('');
  }

  function loadList() {
    var seq = ++state.loadSeq;
    renderLoading();
    return request('api/v1/admin/agent-playbooks', { noCache: true })
      .then(function (envelope) {
        if (seq !== state.loadSeq) return;
        var data = envelope && envelope.data ? envelope.data : {};
        state.items = Array.isArray(data.items) ? data.items : [];
        renderList(state.items);
      })
      .catch(function (error) {
        if (seq !== state.loadSeq) return;
        renderLoadError(error);
      });
  }

  function findItem(id) {
    for (var i = 0; i < state.items.length; i += 1) {
      if (state.items[i].public_id === id) return state.items[i];
    }
    return null;
  }

  function fillEditor(item) {
    var form = dom.editorForm;
    if (!form) return;
    var pb = item && typeof item === 'object' ? item : {};
    form.elements.public_id.value = pb.public_id || '';
    form.elements.row_version.value = pb.row_version ? String(pb.row_version) : '';
    form.elements.name.value = pb.name || '';
    form.elements.name.readOnly = !!pb.public_id;
    form.elements.title.value = pb.title || '';
    form.elements.description.value = pb.description || '';
    form.elements.body_markdown.value = pb.body_markdown || '';
    form.elements.is_enabled.checked = pb.public_id ? !!pb.is_enabled : true;
    if (dom.editorTitle) {
      dom.editorTitle.textContent = pb.public_id
        ? pbT('edit_title', 'Редактировать MCP-плейбук')
        : pbT('new_title', 'Новый MCP-плейбук');
    }
    if (dom.nameHelp) {
      dom.nameHelp.textContent = pb.public_id
        ? pbT('name_readonly_hint', 'Имя плейбука нельзя изменить после создания.')
        : pbT('name_hint', 'Строчные латинские буквы, цифры, дефис и подчёркивание; имя нельзя изменить после создания.');
    }
  }

  function openCreate() {
    fillEditor(null);
    showModal('pbEditorModal');
  }

  function openEdit(id) {
    var item = findItem(id);
    if (!item) return;
    fillEditor(item);
    showModal('pbEditorModal');
  }

  function saveEditor() {
    if (state.saveBusy) return;
    var form = dom.editorForm;
    if (!form) return;
    var publicId = String(form.elements.public_id.value || '').trim();
    var isEdit = publicId !== '';
    var name = String(form.elements.name.value || '').trim().toLowerCase();
    var title = String(form.elements.title.value || '').trim();
    var description = String(form.elements.description.value || '').trim();
    var body = String(form.elements.body_markdown.value || '').trim();
    if (!isEdit && !/^[a-z0-9][a-z0-9_-]{2,63}$/.test(name)) {
      notify(pbT('validation_name', 'Имя: 3–64 символа, строчные латинские буквы, цифры, дефис или подчёркивание.'), 'error');
      return;
    }
    if (!title) { notify(pbT('validation_title', 'Укажите название плейбука.'), 'error'); return; }
    if (!description) { notify(pbT('validation_description', 'Добавьте описание плейбука.'), 'error'); return; }
    if (!body) { notify(pbT('validation_body', 'Введите текст плейбука.'), 'error'); return; }

    var payload = {
      title: title,
      description: description,
      body_markdown: body,
      is_enabled: !!form.elements.is_enabled.checked
    };
    if (isEdit) {
      payload.row_version = Number(form.elements.row_version.value) || 1;
    } else {
      payload.name = name;
    }
    var saveBtn = qs('#pbEditorSaveBtn');
    state.saveBusy = true;
    busy(saveBtn, true);
    request(isEdit ? 'api/v1/admin/agent-playbooks/' + encodeURIComponent(publicId) : 'api/v1/admin/agent-playbooks', {
      method: isEdit ? 'PATCH' : 'POST',
      body: payload
    })
      .then(function () {
        notify(pbT(isEdit ? 'saved_updated' : 'saved_created', isEdit ? 'Плейбук обновлён' : 'Плейбук создан'), 'success');
        hideModal('pbEditorModal');
        return loadList();
      })
      .catch(function (error) {
        notify(formatError(error, pbT('error_save', 'Не удалось сохранить плейбук')), 'error');
      })
      .then(function () {
        state.saveBusy = false;
        busy(saveBtn, false);
      });
  }

  function openConfirm(options) {
    var opts = options || {};
    var title = document.getElementById('pbConfirmTitle');
    var body = document.getElementById('pbConfirmBody');
    var btn = document.getElementById('pbConfirmBtn');
    if (title) title.textContent = opts.title || pbT('delete_confirm_title', 'Удалить плейбук?');
    if (body) body.textContent = opts.body || '';
    if (btn) btn.textContent = opts.confirmLabel || pbT('confirm_delete_btn', 'Удалить');
    state.confirmAction = typeof opts.onConfirm === 'function' ? opts.onConfirm : null;
    showModal('pbConfirmModal');
  }

  function deletePlaybook(id) {
    var item = findItem(id);
    var label = item ? (item.title || item.name) : '';
    openConfirm({
      title: pbT('delete_confirm_title', 'Удалить плейбук?'),
      body: pbT('delete_confirm_body', 'Плейбук «{name}» будет удалён и исчезнет из prompts/list. Это действие необратимо.', { name: label }),
      confirmLabel: pbT('confirm_delete_btn', 'Удалить'),
      onConfirm: function () {
        return request('api/v1/admin/agent-playbooks/' + encodeURIComponent(id), { method: 'DELETE' })
          .then(function () {
            notify(pbT('saved_deleted', 'Плейбук удалён'), 'success');
            return loadList();
          })
          .catch(function (error) {
            notify(formatError(error, pbT('error_delete', 'Не удалось удалить плейбук')), 'error');
          });
      }
    });
  }

  function confirmAction() {
    var action = state.confirmAction;
    if (!action) return;
    var btn = document.getElementById('pbConfirmBtn');
    busy(btn, true);
    Promise.resolve()
      .then(function () { return action(); })
      .catch(function () {})
      .then(function () {
        busy(btn, false);
        state.confirmAction = null;
        hideModal('pbConfirmModal');
      });
  }

  function handleListClick(event) {
    var trigger = event.target && event.target.closest ? event.target.closest('[data-pb-action]') : null;
    if (!trigger) return;
    var action = trigger.getAttribute('data-pb-action');
    var id = trigger.getAttribute('data-id') || '';
    if (action === 'new') openCreate();
    else if (action === 'edit' && id) openEdit(id);
    else if (action === 'delete' && id) deletePlaybook(id);
    else if (action === 'retry') loadList();
  }

  function init() {
    dom = {
      list: document.getElementById('pbList'),
      toast: document.getElementById('pbToast'),
      editorForm: document.getElementById('pbEditorForm'),
      editorTitle: document.getElementById('pbEditorTitle'),
      nameHelp: document.getElementById('pbNameHelp')
    };
    if (!dom.list) return;

    var refreshBtn = qs('#pbRefreshBtn');
    if (refreshBtn) refreshBtn.addEventListener('click', loadList);
    var newBtn = qs('#pbNewBtn');
    if (newBtn) newBtn.addEventListener('click', openCreate);
    var saveBtn = qs('#pbEditorSaveBtn');
    if (saveBtn) saveBtn.addEventListener('click', saveEditor);
    if (dom.editorForm) dom.editorForm.addEventListener('submit', function (event) {
      event.preventDefault();
      saveEditor();
    });
    var confirmBtn = qs('#pbConfirmBtn');
    if (confirmBtn) confirmBtn.addEventListener('click', confirmAction);
    dom.list.addEventListener('click', handleListClick);

    var boot = function () { loadList(); };
    var api = getApi();
    if (api && typeof api.me === 'function') {
      renderLoading();
      api.me().catch(function () {}).then(boot);
    } else {
      boot();
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }

  return { refresh: loadList };
})();
