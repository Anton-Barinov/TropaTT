/**
 * Spec-driven development workspace controller.
 * Renders living specifications, change board, archive and delta editor
 * using only the CRM API client (no external dependencies).
 */
window.CRM = window.CRM || {};
window.CRM.specs = (function () {
  'use strict';

  var CHANGE_STATUSES = ['draft', 'review', 'approved', 'in_progress', 'done', 'cancelled'];
  var TRANSITIONS = {
    draft: ['review', 'approved', 'in_progress', 'cancelled'],
    review: ['draft', 'approved', 'in_progress', 'cancelled'],
    approved: ['draft', 'review', 'in_progress', 'done', 'cancelled'],
    in_progress: ['draft', 'review', 'approved', 'done', 'cancelled'],
    done: ['approved', 'in_progress'],
    cancelled: ['draft', 'review', 'approved'],
    archived: []
  };
  var SPEC_STATUSES = ['active', 'deprecated'];
  var OPS = ['ADDED', 'MODIFIED', 'REMOVED'];
  var STRENGTHS = ['must', 'should', 'may'];

  var state = {
    view: 'board',
    detailId: '',
    overview: null,
    changeDetail: null,
    specDetail: null,
    specList: [],
    specListLoaded: false,
    projects: [],
    projectsLoaded: false,
    filters: { q: '', status: '', label: '' },
    canManage: false,
    loadSeq: 0,
    confirmAction: null,
    deltaEditing: null,
    targetEditing: null
  };

  var debounceTimer = 0;
  var dom = {};

  function qs(selector, root) {
    return (root || document).querySelector(selector);
  }

  function qsa(selector, root) {
    return Array.prototype.slice.call((root || document).querySelectorAll(selector));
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

  function specT(key, fallback, replacements) {
    var fullKey = 'specs.' + key;
    var value;
    if (window.CRM && window.CRM.i18n && typeof window.CRM.i18n.t === 'function') {
      value = window.CRM.i18n.t(fullKey, fallback || key);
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
      return Promise.reject(new Error(specT('error_generic', 'Операция не выполнена')));
    }
    return api.request(route, options || {});
  }

  function normalizeError(error, fallback) {
    var normalized = null;
    if (window.CRM && window.CRM.api && typeof window.CRM.api.normalizeError === 'function') {
      try {
        normalized = window.CRM.api.normalizeError(error, fallback);
      } catch (e) {}
    }
    if (!normalized) {
      normalized = { code: (error && error.code) || '', message: (error && error.message) || fallback || '', fieldErrors: {}, envelope: error && error.envelope ? error.envelope : null };
    }
    if (error && error.code && !normalized.envelope && normalized.code !== error.code) {
      normalized.code = error.code;
    }
    if (normalized.envelope && normalized.envelope.code) {
      normalized.code = normalized.envelope.code;
    }
    return normalized;
  }

  function formatError(error, fallback) {
    var normalized = normalizeError(error, fallback);
    if (window.CRM && window.CRM.api && typeof window.CRM.api.formatErrorMessage === 'function') {
      try {
        return window.CRM.api.formatErrorMessage(normalized, { withRequestId: false });
      } catch (e) {}
    }
    return normalized.message || fallback || specT('error_generic', 'Операция не выполнена');
  }

  function notify(message, type) {
    var toast = dom.toast || (dom.toast = qs('#specsToast'));
    if (!toast) return;
    var item = document.createElement('div');
    item.className = 'crm-specs-toast-item is-' + (type || 'info');
    item.textContent = String(message || '');
    toast.appendChild(item);
    while (toast.children.length > 3) {
      toast.removeChild(toast.firstChild);
    }
    window.setTimeout(function () {
      if (item.parentNode === toast) {
        toast.removeChild(item);
      }
    }, 4800);
  }

  function busy(button, isBusy) {
    if (!button) return;
    button.disabled = !!isBusy;
    button.classList.toggle('is-loading', !!isBusy);
  }

  function modalInstance(id) {
    var el = document.getElementById(id);
    if (!el || !window.bootstrap || !window.bootstrap.Modal) return null;
    return window.bootstrap.Modal.getOrCreateInstance(el);
  }

  function showModal(id) {
    var instance = modalInstance(id);
    if (instance) instance.show();
  }

  function hideModal(id) {
    var instance = modalInstance(id);
    if (instance) instance.hide();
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
    if (isNaN(parsed.getTime())) {
      parsed = new Date(raw);
    }
    if (isNaN(parsed.getTime())) return raw;
    try {
      return parsed.toLocaleString(locale(), {
        day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit'
      });
    } catch (e) {
      return parsed.toISOString().slice(0, 16).replace('T', ' ');
    }
  }

  function statusLabel(status) {
    var fallbacks = {
      draft: 'Черновик',
      review: 'На проверке',
      approved: 'Согласовано',
      in_progress: 'В работе',
      done: 'Выполнено',
      cancelled: 'Отменено',
      archived: 'Архив'
    };
    if (status === 'active') return specT('spec_status_active', 'Активна');
    if (status === 'deprecated') return specT('spec_status_deprecated', 'Устарела');
    return specT('column_' + status, fallbacks[status] || status);
  }

  function strengthLabel(strength) {
    var value = String(strength || 'must').toLowerCase();
    var fallbacks = { must: 'Обязательно', should: 'Рекомендуется', may: 'Допустимо' };
    if (value !== 'must' && value !== 'should' && value !== 'may') value = 'must';
    return specT('strength_' + value, fallbacks[value]);
  }

  function opLabel(op) {
    var value = String(op || '').toUpperCase();
    var fallbacks = { ADDED: 'Добавление', MODIFIED: 'Изменение', REMOVED: 'Удаление' };
    var key = value === 'MODIFIED' ? 'modified' : (value === 'REMOVED' ? 'removed' : 'added');
    return specT('op_' + key, fallbacks[value] || String(op || ''));
  }

  function fieldLabel(field) {
    var name = String(field || '').trim();
    var fallbacks = {
      title: 'Название',
      summary: 'Краткое описание',
      intent: 'Зачем это нужно',
      scope_in: 'Входит в объём',
      scope_out: 'Не входит в объём',
      approach: 'Подход',
      design_markdown: 'Дизайн',
      labels: 'Метки',
      project: 'Проект',
      status: 'Статус'
    };
    if (Object.prototype.hasOwnProperty.call(fallbacks, name)) {
      return specT('field_' + name, fallbacks[name]);
    }
    return name;
  }

  function conflictLabel(reason) {
    var fallbacks = {
      requirement_exists: 'Требование с таким ключом уже существует в спецификации.',
      requirement_missing: 'Базовое требование не найдено в целевой спецификации.',
      requirement_changed: 'Требование было изменено после сохранения дельты.',
      spec_missing: 'Целевая спецификация не найдена.',
      invalid_delta: 'Дельта содержит неполные данные.'
    };
    return specT('conflict_' + reason, fallbacks[reason] || String(reason || ''));
  }

  function eventLabel(type) {
    var fallbacks = {
      change_created: 'Изменение создано',
      change_updated: 'Изменение обновлено',
      status_changed: 'Статус изменён',
      target_saved: 'Цель сохранена',
      target_removed: 'Цель удалена',
      delta_saved: 'Дельта сохранена',
      delta_removed: 'Дельта удалена',
      task_added: 'Задача добавлена',
      task_updated: 'Задача обновлена',
      task_toggled: 'Задача переключена',
      task_removed: 'Задача удалена',
      change_archived: 'Изменение архивировано',
      spec_created: 'Спецификация создана',
      spec_updated: 'Спецификация обновлена',
      spec_imported: 'Спецификация импортирована',
      spec_updated_from_change: 'Спецификация обновлена из изменения'
    };
    return specT('event_' + type, fallbacks[type] || String(type || ''));
  }

  function eventSummary(event) {
    var payload = event && event.payload && typeof event.payload === 'object' ? event.payload : {};
    switch (event.event_type) {
      case 'status_changed':
        return statusLabel(payload.from || '') + ' → ' + statusLabel(payload.to || '');
      case 'delta_saved':
        return [opLabel(payload.op || ''), payload.requirement_key || '', payload.target_slug ? '(' + payload.target_slug + ')' : '']
          .filter(Boolean).join(' ');
      case 'delta_removed':
        return [opLabel(payload.op || ''), payload.requirement_key || ''].filter(Boolean).join(' ');
      case 'target_saved':
        return String(payload.target_slug || '');
      case 'target_removed':
        return String(payload.target_slug || '');
      case 'task_added':
        return String(payload.title || '');
      case 'task_toggled':
        return String(payload.title || '') + ' — ' + statusLabel(payload.is_done ? 'done' : 'in_progress');
      case 'task_updated':
      case 'task_removed':
        return String(payload.title || '');
      case 'change_updated':
        return Array.isArray(payload.fields) ? payload.fields.map(fieldLabel).join(', ') : '';
      case 'change_archived':
        return Array.isArray(payload.applied)
          ? specT('applied_targets_count', 'Целей применено: {count}', { count: payload.applied.length })
          : '';
      case 'spec_updated_from_change':
        return (payload.target_slug || '') + (payload.revision ? ' v' + payload.revision : '');
      default:
        return String(payload.title || payload.slug || '');
    }
  }

  function truncate(text, max) {
    var value = String(text == null ? '' : text).replace(/\s+/g, ' ').trim();
    if (value.length <= max) return value;
    return value.slice(0, max - 1) + '…';
  }

  function markdownBlock(text) {
    var value = String(text == null ? '' : text).trim();
    if (value === '') return '<span class="text-muted small">—</span>';
    return '<pre class="crm-specs-md">' + esc(value) + '</pre>';
  }

  function scenarioHtml(scenario) {
    var name = String(scenario && scenario.name || '').trim();
    var items = [];
    if (scenario && scenario.given) items.push('<li><span>' + esc(specT('scenario_short_given', 'Дано')) + '</span>' + esc(scenario.given) + '</li>');
    if (scenario && scenario.when) items.push('<li><span>' + esc(specT('scenario_short_when', 'Когда')) + '</span>' + esc(scenario.when) + '</li>');
    if (scenario && scenario.then) items.push('<li><span>' + esc(specT('scenario_short_then', 'Тогда')) + '</span>' + esc(scenario.then) + '</li>');
    return '<div class="crm-specs-scenario"><strong>' + esc(name || specT('scenario_fallback', 'Сценарий')) + '</strong>'
      + (items.length ? '<ol>' + items.join('') + '</ol>' : '') + '</div>';
  }

  function progressHtml(done, total) {
    var safeTotal = Math.max(0, Number(total) || 0);
    var safeDone = Math.min(safeTotal, Math.max(0, Number(done) || 0));
    return '<div class="crm-specs-card-progress">'
      + '<progress class="crm-specs-progress" max="' + (safeTotal || 1) + '" value="' + safeDone + '"></progress>'
      + '<span class="crm-specs-progress-label">' + esc(specT('task_progress', 'Выполнено {done} из {total}', { done: safeDone, total: safeTotal })) + '</span>'
      + '</div>';
  }

  function changeCardHtml(item) {
    var labels = Array.isArray(item.labels) ? item.labels : [];
    var chips = labels.slice(0, 4).map(function (label) {
      return '<span class="crm-specs-chip">' + esc(label) + '</span>';
    }).join('');
    if (labels.length > 4) {
      chips += '<span class="crm-specs-chip">+' + (labels.length - 4) + '</span>';
    }
    var conflicts = Number(item.conflict_count) || 0;
    var summary = item.summary ? '<div class="crm-specs-card-summary">' + esc(truncate(item.summary, 220)) + '</div>' : '';
    return '<button type="button" class="crm-specs-card" data-specs-action="open-change" data-id="' + esc(item.public_id) + '">'
      + '<span class="crm-specs-card-title">' + esc(item.title) + '</span>'
      + summary
      + (chips ? '<span class="crm-specs-chips">' + chips + '</span>' : '')
      + '<span class="crm-specs-card-meta">'
      + (item.project_title ? '<span class="crm-specs-chip crm-specs-chip--accent">' + esc(item.project_title) + '</span>' : '')
      + '<span class="crm-specs-chip">' + esc(specT('badge_deltas', 'Дельты')) + ': ' + (Number(item.delta_total) || 0) + '</span>'
      + '<span class="crm-specs-chip">' + esc(specT('badge_tasks', 'Задачи')) + ': ' + (Number(item.task_done) || 0) + '/' + (Number(item.task_total) || 0) + '</span>'
      + (conflicts > 0 ? '<span class="crm-specs-chip crm-specs-chip--danger">' + esc(specT('badge_conflict', 'Конфликт')) + ' · ' + conflicts + '</span>' : '')
      + '</span>'
      + (Number(item.task_total) > 0 ? progressHtml(item.task_done, item.task_total) : '')
      + '<span class="crm-specs-card-meta">'
      + '<span>' + esc(specT('updated_at', 'Обновлено')) + ': ' + esc(formatDate(item.updated_at)) + '</span>'
      + (item.updated_by_user_name ? '<span>· ' + esc(item.updated_by_user_name) + '</span>' : '')
      + '</span>'
      + '</button>';
  }

  function renderBoard(items) {
    if (!items.length) {
      dom.view.innerHTML = emptyStateHtml(
        specT('empty_board_title', 'Нет активных изменений'),
        specT('empty_board_text', 'Создайте первое предложение изменения, чтобы описать требования и задачи до реализации.'),
        state.canManage ? { label: specT('btn_new_change', 'Новое изменение'), action: 'new-change', primary: true } : null
      );
      return;
    }
    var html = '<div class="crm-specs-board">';
    CHANGE_STATUSES.forEach(function (status) {
      var column = items.filter(function (item) { return item.status === status; });
      html += '<section class="crm-specs-column" data-status="' + esc(status) + '" aria-label="' + esc(statusLabel(status)) + '">'
        + '<div class="crm-specs-column-head">'
        + '<span class="crm-specs-status-dot" aria-hidden="true"></span>'
        + '<h3 class="crm-specs-column-title">' + esc(statusLabel(status)) + '</h3>'
        + '<span class="crm-specs-column-count">' + column.length + '</span>'
        + '</div>';
      if (!column.length) {
        html += '<div class="crm-specs-column-empty">' + esc(specT('column_empty', 'Нет изменений')) + '</div>';
      } else {
        column.forEach(function (item) { html += changeCardHtml(item); });
      }
      html += '</section>';
    });
    html += '</div>';
    dom.view.innerHTML = html;
  }

  function specCardHtml(spec) {
    var purpose = spec.purpose_markdown ? truncate(spec.purpose_markdown, 220) : '';
    return '<button type="button" class="crm-specs-list-card" data-specs-action="open-spec" data-id="' + esc(spec.public_id) + '">'
      + '<span class="crm-specs-list-head">'
      + '<h3>' + esc(spec.title) + '</h3>'
      + '<span class="crm-specs-status-badge" data-status="' + esc(spec.status) + '">' + esc(statusLabel(spec.status)) + '</span>'
      + '</span>'
      + '<span class="crm-specs-slug">' + esc(spec.slug) + '</span>'
      + (purpose ? '<p>' + esc(purpose) + '</p>' : '')
      + '<span class="crm-specs-meta-row">'
      + (spec.project_title ? '<span class="crm-specs-chip crm-specs-chip--accent">' + esc(spec.project_title) + '</span>' : '')
      + '<span class="crm-specs-chip">' + esc(specT('spec_revision', 'Ревизия')) + ' v' + (Number(spec.revision) || 1) + '</span>'
      + '<span class="crm-specs-chip">' + esc(specT('stat_requirements', 'Требований')) + ': ' + (Number(spec.requirement_count) || 0) + '</span>'
      + '<span class="crm-specs-chip">' + esc(specT('stat_active_changes', 'Активных изменений')) + ': ' + (Number(spec.open_changes_count) || 0) + '</span>'
      + '</span>'
      + '<span class="crm-specs-meta-row"><span>' + esc(specT('updated_at', 'Обновлено')) + ': ' + esc(formatDate(spec.updated_at)) + '</span>'
      + (spec.updated_by_user_name ? '<span>· ' + esc(spec.updated_by_user_name) + '</span>' : '') + '</span>'
      + '</button>';
  }

  function renderSpecsList(items) {
    if (!items.length) {
      dom.view.innerHTML = emptyStateHtml(
        specT('empty_specs_title', 'Спецификаций пока нет'),
        specT('empty_specs_text', 'Создайте живую спецификацию или импортируйте Markdown.'),
        state.canManage ? { label: specT('btn_new_spec', 'Новая спецификация'), action: 'new-spec', primary: true } : null
      );
      return;
    }
    dom.view.innerHTML = '<div class="crm-specs-list">' + items.map(specCardHtml).join('') + '</div>';
  }

  function renderArchive(items) {
    if (!items.length) {
      dom.view.innerHTML = emptyStateHtml(
        specT('empty_archive_title', 'Архив пуст'),
        specT('empty_archive_text', 'Архивированные изменения появятся здесь.'),
        null
      );
      return;
    }
    var html = '<div class="crm-specs-list">';
    items.forEach(function (item) {
      var labels = Array.isArray(item.labels) ? item.labels : [];
      html += '<button type="button" class="crm-specs-list-card" data-specs-action="open-change" data-id="' + esc(item.public_id) + '">'
        + '<span class="crm-specs-list-head"><h3>' + esc(item.title) + '</h3>'
        + '<span class="crm-specs-status-badge" data-status="archived">' + esc(specT('badge_archived', 'Архив')) + '</span></span>'
        + '<span class="crm-specs-slug">' + esc(item.slug) + '</span>'
        + (item.summary ? '<p>' + esc(truncate(item.summary, 220)) + '</p>' : '')
        + (labels.length ? '<span class="crm-specs-chips">' + labels.slice(0, 5).map(function (label) {
          return '<span class="crm-specs-chip">' + esc(label) + '</span>';
        }).join('') + '</span>' : '')
        + '<span class="crm-specs-meta-row">'
        + '<span class="crm-specs-chip">' + esc(specT('badge_deltas', 'Дельты')) + ': ' + (Number(item.delta_total) || 0) + '</span>'
        + '<span class="crm-specs-chip">' + esc(specT('badge_tasks', 'Задачи')) + ': ' + (Number(item.task_done) || 0) + '/' + (Number(item.task_total) || 0) + '</span>'
        + (item.archived_at ? '<span>' + esc(specT('badge_archived', 'Архив')) + ': ' + esc(formatDate(item.archived_at)) + '</span>' : '')
        + (item.archived_by_user_name ? '<span>· ' + esc(item.archived_by_user_name) + '</span>' : '')
        + '</span></button>';
    });
    html += '</div>';
    dom.view.innerHTML = html;
  }

  function requirementHtml(requirement) {
    var scenarios = Array.isArray(requirement.scenarios) ? requirement.scenarios : [];
    return '<article class="crm-specs-requirement">'
      + '<div class="crm-specs-requirement-head">'
      + '<span class="crm-specs-strength" data-strength="' + esc(requirement.strength) + '">' + esc(strengthLabel(requirement.strength)) + '</span>'
      + '<h4 class="crm-specs-requirement-title">' + esc(requirement.title) + '</h4>'
      + '<span class="crm-specs-req-key">' + esc(requirement.requirement_key) + '</span>'
      + '<span class="crm-specs-chip">v' + (Number(requirement.revision) || 1) + '</span>'
      + '</div>'
      + markdownBlock(requirement.statement_markdown)
      + (scenarios.length ? '<div class="crm-specs-scenarios">' + scenarios.map(scenarioHtml).join('') + '</div>' : '')
      + (requirement.source_change_public_id
        ? '<div class="crm-specs-meta-row mt-2"><button type="button" class="crm-specs-link" data-specs-action="open-change" data-id="' + esc(requirement.source_change_public_id) + '">'
          + esc(specT('requirement_source', 'Источник')) + ': ' + esc(requirement.source_change_public_id) + '</button></div>'
        : '')
      + '</article>';
  }

  function renderSpecDetail(detail) {
    var spec = detail && detail.spec ? detail.spec : {};
    var requirements = detail && Array.isArray(detail.requirements) ? detail.requirements : [];
    var changes = detail && Array.isArray(detail.changes) ? detail.changes : [];
    var reqHtml = requirements.length
      ? '<div class="crm-specs-requirements">' + requirements.map(requirementHtml).join('') + '</div>'
      : '<div class="crm-specs-column-empty">' + esc(specT('spec_no_requirements', 'Требований пока нет.')) + '</div>';
    var changesHtml = changes.length
      ? '<div class="crm-specs-items">' + changes.map(function (change) {
        return '<button type="button" class="crm-specs-card" data-specs-action="open-change" data-id="' + esc(change.public_id) + '">'
          + '<span class="crm-specs-card-title">' + esc(change.title) + '</span>'
          + '<span class="crm-specs-card-meta"><span class="crm-specs-status-badge" data-status="' + esc(change.status) + '">' + esc(statusLabel(change.status)) + '</span>'
          + '<span class="crm-specs-req-key">' + esc(change.target_slug) + '</span>'
          + '<span>' + esc(formatDate(change.updated_at)) + '</span></span></button>';
      }).join('') + '</div>'
      : '<div class="crm-specs-column-empty">' + esc(specT('spec_no_changes', 'Нет активных изменений, ссылающихся на спецификацию.')) + '</div>';

    dom.view.innerHTML = '<div class="crm-specs-detail">'
      + '<div class="crm-specs-detail-head">'
      + '<div class="crm-specs-detail-heading">'
      + '<button type="button" class="crm-specs-link" data-specs-action="back"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> ' + esc(specT('back', 'Назад')) + '</button>'
      + '<h2>' + esc(spec.title) + '</h2>'
      + '<div class="crm-specs-meta-row">'
      + '<span class="crm-specs-status-badge" data-status="' + esc(spec.status) + '">' + esc(statusLabel(spec.status)) + '</span>'
      + '<span class="crm-specs-req-key">' + esc(spec.slug) + '</span>'
      + '<span class="crm-specs-chip">' + esc(specT('spec_revision', 'Ревизия')) + ' v' + (Number(spec.revision) || 1) + '</span>'
      + '<span class="crm-specs-chip">' + esc(specT('stat_requirements', 'Требований')) + ': ' + requirements.length + '</span>'
      + (spec.project_title ? '<span class="crm-specs-chip crm-specs-chip--accent">' + esc(spec.project_title) + '</span>' : '')
      + '</div></div>'
      + '<div class="crm-specs-detail-actions">'
      + '<button type="button" class="btn crm-btn-secondary btn-sm" data-specs-action="export-spec" data-id="' + esc(spec.public_id) + '"><i class="fa-solid fa-file-arrow-down" aria-hidden="true"></i> ' + esc(specT('export_md', 'Экспорт Markdown')) + '</button>'
      + (state.canManage ? '<button type="button" class="btn crm-btn-secondary btn-sm" data-specs-action="edit-spec"><i class="fa-solid fa-pen" aria-hidden="true"></i> ' + esc(specT('edit', 'Редактировать')) + '</button>' : '')
      + '</div></div>'
      + '<div class="crm-specs-detail-grid">'
      + '<div class="crm-specs-detail-main">'
      + '<section class="crm-specs-panel"><div class="crm-specs-panel-head"><h3 class="crm-specs-panel-title">' + esc(specT('spec_purpose_label', 'Назначение (Markdown)')) + '</h3></div>'
      + markdownBlock(spec.purpose_markdown) + '</section>'
      + '<section class="crm-specs-panel"><div class="crm-specs-panel-head"><h3 class="crm-specs-panel-title">' + esc(specT('stat_requirements', 'Требований')) + ' (' + requirements.length + ')</h3></div>'
      + reqHtml + '</section>'
      + '</div>'
      + '<div class="crm-specs-detail-side">'
      + '<section class="crm-specs-panel"><div class="crm-specs-panel-head"><h3 class="crm-specs-panel-title">' + esc(specT('spec_open_changes', 'Активные изменения')) + '</h3></div>' + changesHtml + '</section>'
      + '<section class="crm-specs-panel"><div class="crm-specs-panel-head"><h3 class="crm-specs-panel-title">' + esc(specT('info_title', 'Сведения')) + '</h3></div>'
      + '<dl class="crm-specs-definition">'
      + '<dt>' + esc(specT('created_by', 'Автор')) + '</dt><dd>' + esc(spec.created_by_user_name || '—') + '</dd>'
      + '<dt>' + esc(specT('updated_by', 'Обновил')) + '</dt><dd>' + esc(spec.updated_by_user_name || '—') + '</dd>'
      + '<dt>' + esc(specT('updated_at', 'Обновлено')) + '</dt><dd>' + esc(formatDate(spec.updated_at)) + '</dd>'
      + '<dt>' + esc(specT('row_version_label', 'Версия записи')) + '</dt><dd>' + (Number(spec.row_version) || 1) + '</dd>'
      + '</dl></section>'
      + '</div></div></div>';
  }

  function renderDeltaHtml(target, delta) {
    var conflict = delta.conflict || null;
    var scenarios = Array.isArray(delta.scenarios) ? delta.scenarios : [];
    var statement = delta.statement_markdown ? markdownBlock(delta.statement_markdown) : '';
    var canEdit = state.canManage && state.changeDetail && state.changeDetail.status !== 'archived';
    var actions = '';
    if (canEdit) {
      actions = '<span class="crm-specs-delta-actions">'
        + '<button type="button" class="btn crm-btn-ghost crm-btn-icon btn-sm" data-specs-action="edit-delta" data-id="' + esc(delta.public_id) + '" title="' + esc(specT('edit', 'Редактировать')) + '" aria-label="' + esc(specT('edit', 'Редактировать')) + '"><i class="fa-solid fa-pen" aria-hidden="true"></i></button>'
        + '<button type="button" class="btn crm-btn-ghost crm-btn-icon btn-sm" data-specs-action="delete-delta" data-id="' + esc(delta.public_id) + '" title="' + esc(specT('delete', 'Удалить')) + '" aria-label="' + esc(specT('delete', 'Удалить')) + '"><i class="fa-solid fa-trash-can" aria-hidden="true"></i></button>'
        + '</span>';
    }
    return '<article class="crm-specs-delta' + (conflict ? ' is-conflict' : '') + '" data-op="' + esc(delta.op) + '">'
      + '<div class="crm-specs-delta-head">'
      + '<span class="crm-specs-op" data-op="' + esc(delta.op) + '">' + esc(opLabel(delta.op)) + '</span>'
      + '<span class="crm-specs-req-key">' + esc(delta.requirement_key) + '</span>'
      + '<span class="crm-specs-delta-title">' + esc(delta.title) + '</span>'
      + '<span class="crm-specs-strength" data-strength="' + esc(delta.strength) + '">' + esc(strengthLabel(delta.strength)) + '</span>'
      + actions + '</div>'
      + statement
      + (scenarios.length ? '<div class="crm-specs-scenarios">' + scenarios.map(scenarioHtml).join('') + '</div>' : '')
      + (delta.base_requirement_revision != null
        ? '<div class="crm-specs-meta-row mt-2">' + esc(specT('delta_base_revision', 'Базовая ревизия требования')) + ': ' + (Number(delta.base_requirement_revision) || 0) + '</div>'
        : '')
      + (conflict ? '<div class="crm-specs-conflict-note">' + esc(specT('badge_conflict', 'Конфликт')) + ': ' + esc(conflictLabel(conflict))
        + '<div class="mt-1">' + esc(specT('archive_conflict_hint', 'Требования изменились после сохранения дельты. Откройте дельту и сохраните её заново, чтобы перебазировать на актуальную ревизию.')) + '</div></div>' : '')
      + '</article>';
  }

  function renderTargetHtml(target) {
    var deltas = Array.isArray(target.deltas) ? target.deltas : [];
    var active = state.canManage && state.changeDetail && state.changeDetail.status !== 'archived';
    var linked = target.spec_public_id
      ? '<button type="button" class="crm-specs-link" data-specs-action="open-spec" data-id="' + esc(target.spec_public_id) + '">'
        + esc(target.spec_title || target.spec_slug || target.target_slug) + '</button>'
        + (target.spec_revision ? ' <span class="crm-specs-chip">v' + (Number(target.spec_revision) || 1) + '</span>' : '')
      : '<span class="crm-specs-chip crm-specs-chip--warning">' + esc(specT('target_new_badge', 'Новая')) + '</span>';
    var deltasHtml = deltas.length
      ? deltas.map(function (delta) { return renderDeltaHtml(target, delta); }).join('')
      : '<div class="crm-specs-column-empty">' + esc(specT('no_deltas', 'Нет изменений требований.')) + '</div>';
    return '<div class="crm-specs-target" data-target-id="' + esc(target.public_id) + '">'
      + '<div class="crm-specs-target-head">'
      + '<div><h4 class="crm-specs-target-title">' + esc(target.title || target.target_slug) + '</h4>'
      + '<div class="crm-specs-meta-row">'
      + (target.spec_public_id ? '<span class="crm-specs-chip crm-specs-chip--success">' + esc(specT('target_linked', 'Существующая')) + '</span>' : '<span class="crm-specs-chip crm-specs-chip--warning">' + esc(specT('target_new_badge', 'Новая')) + '</span>')
      + '<span class="crm-specs-req-key">' + esc(target.target_slug) + '</span>'
      + '<span>' + esc(specT('target_title', 'Целевая спецификация')) + ': ' + linked + '</span>'
      + '</div></div>'
      + (active
        ? '<div class="crm-specs-target-actions">'
          + '<button type="button" class="btn crm-btn-secondary btn-sm" data-specs-action="add-delta" data-target-id="' + esc(target.public_id) + '"><i class="fa-solid fa-plus" aria-hidden="true"></i> ' + esc(specT('add_delta', 'Добавить дельту')) + '</button>'
          + '<button type="button" class="btn crm-btn-ghost btn-sm" data-specs-action="edit-target" data-id="' + esc(target.public_id) + '">' + esc(specT('edit', 'Редактировать')) + '</button>'
          + '<button type="button" class="btn crm-btn-ghost btn-sm" data-specs-action="delete-target" data-id="' + esc(target.public_id) + '">' + esc(specT('delete_target', 'Удалить цель')) + '</button>'
          + '</div>'
        : '')
      + '</div>'
      + (target.purpose_markdown ? '<div class="mb-2">' + markdownBlock(target.purpose_markdown) + '</div>' : '')
      + '<div class="crm-specs-items">' + deltasHtml + '</div>'
      + '</div>';
  }

  function renderTaskHtml(task) {
    var active = state.canManage && state.changeDetail && state.changeDetail.status !== 'archived';
    var disabled = active ? '' : ' disabled';
    return '<div class="crm-specs-task' + (task.is_done ? ' is-done' : '') + '" data-task-id="' + esc(task.public_id) + '">'
      + '<input class="form-check-input" type="checkbox" data-specs-action="toggle-task" data-id="' + esc(task.public_id) + '"'
      + (task.is_done ? ' checked' : '') + disabled + ' aria-label="' + esc(task.title) + '">'
      + '<div class="crm-specs-task-body"><div class="crm-specs-task-title">' + esc(task.title) + '</div>'
      + (task.details ? '<div class="crm-specs-task-details">' + esc(task.details) + '</div>' : '')
      + '</div>'
      + (active
        ? '<div class="crm-specs-task-actions">'
          + '<button type="button" class="btn crm-btn-ghost crm-btn-icon btn-sm" data-specs-action="edit-task" data-id="' + esc(task.public_id) + '" title="' + esc(specT('edit', 'Редактировать')) + '" aria-label="' + esc(specT('edit', 'Редактировать')) + '"><i class="fa-solid fa-pen" aria-hidden="true"></i></button>'
          + '<button type="button" class="btn crm-btn-ghost crm-btn-icon btn-sm" data-specs-action="delete-task" data-id="' + esc(task.public_id) + '" title="' + esc(specT('delete', 'Удалить')) + '" aria-label="' + esc(specT('delete', 'Удалить')) + '"><i class="fa-solid fa-trash-can" aria-hidden="true"></i></button>'
          + '</div>'
        : '')
      + '</div>';
  }

  function renderIntentBlock(change) {
    var fields = [
      ['change_summary_label', 'Краткое описание', change.summary],
      ['change_intent_label', 'Зачем это нужно (Intent)', change.intent],
      ['change_scope_in_label', 'Входит в объём', change.scope_in],
      ['change_scope_out_label', 'Не входит в объём', change.scope_out],
      ['change_approach_label', 'Подход', change.approach],
      ['change_design_label', 'Дизайн', change.design_markdown]
    ];
    var html = '';
    fields.forEach(function (entry) {
      if (!entry[2]) return;
      html += '<div><span class="crm-specs-field-label">' + esc(specT(entry[0], entry[1])) + '</span>' + markdownBlock(entry[2]) + '</div>';
    });
    if (!html) {
      html = '<div class="crm-specs-column-empty">' + esc(specT('no_proposal', 'Текст предложения не заполнен.')) + '</div>';
    }
    return '<div class="crm-specs-fields">' + html + '</div>';
  }

  function renderActivityHtml(events) {
    if (!events || !events.length) {
      return '<div class="crm-specs-column-empty">' + esc(specT('no_activity', 'Активности пока нет.')) + '</div>';
    }
    return '<ul class="crm-specs-activity">' + events.map(function (event) {
      var summary = eventSummary(event);
      return '<li><span class="crm-specs-activity-dot" aria-hidden="true"></span><div class="crm-specs-activity-text">'
        + '<strong>' + esc(eventLabel(event.event_type)) + '</strong>'
        + (summary ? ' <span>' + esc(summary) + '</span>' : '')
        + '<span class="crm-specs-activity-time">' + esc(event.actor_user_name || '') + (event.actor_user_name ? ' · ' : '') + esc(formatDate(event.created_at)) + '</span>'
        + '</div></li>';
    }).join('') + '</ul>';
  }

  function renderArchiveSummary(change) {
    if (change.status !== 'archived') return '';
    var archive = change.archive && typeof change.archive === 'object' ? change.archive : null;
    var applied = archive && Array.isArray(archive.applied) ? archive.applied : [];
    var html = '<section class="crm-specs-panel"><div class="crm-specs-panel-head"><h3 class="crm-specs-panel-title">' + esc(specT('badge_archived', 'Архив')) + '</h3></div>';
    html += '<dl class="crm-specs-definition">';
    html += '<dt>' + esc(specT('archived_by', 'Архивировал')) + '</dt><dd>' + esc(change.archived_by_user_name || '—') + '</dd>';
    html += '<dt>' + esc(specT('updated_at', 'Обновлено')) + '</dt><dd>' + esc(formatDate(change.archived_at)) + '</dd>';
    html += '</dl>';
    if (applied.length) {
      html += '<div class="crm-specs-field-label mt-3">' + esc(specT('archive_applied_title', 'Применено к спецификациям')) + '</div>';
      html += '<div class="crm-specs-items">' + applied.map(function (item) {
        return '<button type="button" class="crm-specs-card" data-specs-action="open-spec" data-id="' + esc(item.spec_public_id) + '">'
          + '<span class="crm-specs-card-title">' + esc(item.spec_title || item.target_slug) + '</span>'
          + '<span class="crm-specs-card-meta">'
          + '<span class="crm-specs-chip crm-specs-chip--success">+' + (Number(item.added) || 0) + '</span>'
          + '<span class="crm-specs-chip crm-specs-chip--warning">~' + (Number(item.modified) || 0) + '</span>'
          + '<span class="crm-specs-chip crm-specs-chip--danger">-' + (Number(item.removed) || 0) + '</span>'
          + '<span class="crm-specs-chip">v' + (Number(item.revision) || 1) + '</span>'
          + '</span></button>';
      }).join('') + '</div>';
    }
    html += '</section>';
    return html;
  }

  function renderChangeDetail(change) {
    if (!change) return;
    var archived = change.status === 'archived';
    setActiveTab(archived ? 'archive' : 'board');
    var labels = Array.isArray(change.labels) ? change.labels : [];
    var targets = Array.isArray(change.targets) ? change.targets : [];
    var tasks = Array.isArray(change.tasks) ? change.tasks : [];
    var events = Array.isArray(change.events) ? change.events : [];
    var conflicts = [];
    targets.forEach(function (target) {
      (target.deltas || []).forEach(function (delta) {
        if (delta.conflict) conflicts.push({ target: target, delta: delta });
      });
    });

    var heading = '<div class="crm-specs-detail-head">'
      + '<div class="crm-specs-detail-heading">'
      + '<button type="button" class="crm-specs-link" data-specs-action="back"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> ' + esc(specT('back', 'Назад')) + '</button>'
      + '<h2>' + esc(change.title) + '</h2>'
      + '<div class="crm-specs-meta-row">'
      + '<span class="crm-specs-status-badge" data-status="' + esc(change.status) + '">' + esc(statusLabel(change.status)) + '</span>'
      + '<span class="crm-specs-req-key">' + esc(change.slug) + '</span>'
      + (change.project_title ? '<span class="crm-specs-chip crm-specs-chip--accent">' + esc(change.project_title) + '</span>' : '')
      + labels.map(function (label) { return '<span class="crm-specs-chip">' + esc(label) + '</span>'; }).join('')
      + '<span class="crm-specs-chip">v' + (Number(change.row_version) || 1) + '</span>'
      + '</div></div>';

    var actions = '<div class="crm-specs-detail-actions">';
    if (!archived && state.canManage) {
      var transitions = TRANSITIONS[change.status] || [];
      var options = [change.status].concat(transitions.filter(function (status) { return status !== change.status; }));
      actions += '<label class="visually-hidden" for="changeStatusSelect">' + esc(specT('change_status_label', 'Статус')) + '</label>'
        + '<select id="changeStatusSelect" class="form-select form-select-sm crm-specs-status-select" aria-label="' + esc(specT('change_status_label', 'Статус')) + '">'
        + options.map(function (status) {
          return '<option value="' + esc(status) + '"' + (status === change.status ? ' selected' : '') + '>' + esc(statusLabel(status)) + '</option>';
        }).join('') + '</select>';
      actions += '<button type="button" class="btn crm-btn-secondary btn-sm" data-specs-action="edit-change"><i class="fa-solid fa-pen" aria-hidden="true"></i> ' + esc(specT('edit', 'Редактировать')) + '</button>';
    }
    actions += '<button type="button" class="btn crm-btn-secondary btn-sm" data-specs-action="export-change" data-id="' + esc(change.public_id) + '"><i class="fa-solid fa-file-arrow-down" aria-hidden="true"></i> ' + esc(specT('export_md', 'Экспорт Markdown')) + '</button>';
    if (!archived && state.canManage) {
      actions += '<button type="button" class="btn crm-btn-primary btn-sm" data-specs-action="archive">' + esc(specT('archive_action', 'Архивировать')) + '</button>';
    }
    actions += '</div></div>';

    var conflictBanner = '';
    if (conflicts.length) {
      conflictBanner = '<section class="crm-specs-panel crm-specs-conflict-banner">'
        + '<div class="crm-specs-panel-head"><h3 class="crm-specs-panel-title">' + esc(specT('archive_conflict_title', 'Обнаружены конфликты')) + ' (' + conflicts.length + ')</h3></div>'
        + '<p class="crm-specs-panel-subtitle">' + esc(specT('archive_conflict_hint', 'Требования изменились после сохранения дельты. Откройте дельту и сохраните её заново, чтобы перебазировать на актуальную ревизию.')) + '</p>'
        + '<ul class="crm-specs-conflict-list">' + conflicts.map(function (item) {
          return '<li><strong>' + esc(item.target.target_slug) + '</strong> · ' + esc(item.delta.requirement_key) + ': ' + esc(conflictLabel(item.delta.conflict)) + '</li>';
        }).join('') + '</ul></section>';
    }

    var addTargetBtn = !archived && state.canManage
      ? '<button type="button" class="btn crm-btn-secondary btn-sm" data-specs-action="add-target"><i class="fa-solid fa-plus" aria-hidden="true"></i> ' + esc(specT('add_target', 'Добавить цель')) + '</button>'
      : '';
    var targetsHtml = targets.length
      ? targets.map(renderTargetHtml).join('')
      : '<div class="crm-specs-column-empty">' + esc(specT('no_targets', 'Цели изменения не добавлены.')) + '</div>';

    var active = state.canManage && !archived;
    var progress = progressHtml(change.task_done, change.task_total);
    var tasksHtml = tasks.length
      ? '<div class="crm-specs-tasks">' + tasks.map(renderTaskHtml).join('') + '</div>'
      : '<div class="crm-specs-column-empty">' + esc(specT('no_tasks', 'Задач пока нет.')) + '</div>';

    dom.view.innerHTML = heading + actions
      + '<div class="crm-specs-detail-grid">'
      + '<div class="crm-specs-detail-main">'
      + conflictBanner
      + '<section class="crm-specs-panel"><div class="crm-specs-panel-head"><h3 class="crm-specs-panel-title">' + esc(specT('proposal_section', 'Предложение и дизайн')) + '</h3></div>'
      + renderIntentBlock(change) + '</section>'
      + '<section class="crm-specs-panel"><div class="crm-specs-panel-head"><h3 class="crm-specs-panel-title">' + esc(specT('deltas_section', 'Изменения требований')) + ' (' + (Number(change.delta_total) || 0) + ')</h3>' + addTargetBtn + '</div>'
      + targetsHtml + '</section>'
      + '</div>'
      + '<div class="crm-specs-detail-side">'
      + renderArchiveSummary(change)
      + '<section class="crm-specs-panel"><div class="crm-specs-panel-head"><h3 class="crm-specs-panel-title">' + esc(specT('tasks_section', 'Задачи реализации')) + '</h3>'
      + (active ? '<button type="button" class="btn crm-btn-secondary btn-sm" data-specs-action="add-task"><i class="fa-solid fa-plus" aria-hidden="true"></i> ' + esc(specT('task_add', 'Добавить задачу')) + '</button>' : '')
      + '</div><div class="crm-specs-progress-block">' + progress + '</div>' + tasksHtml + '</section>'
      + '<section class="crm-specs-panel"><div class="crm-specs-panel-head"><h3 class="crm-specs-panel-title">' + esc(specT('info_title', 'Сведения')) + '</h3></div>'
      + '<dl class="crm-specs-definition">'
      + '<dt>' + esc(specT('change_status_label', 'Статус')) + '</dt><dd><span class="crm-specs-status-badge" data-status="' + esc(change.status) + '">' + esc(statusLabel(change.status)) + '</span></dd>'
      + '<dt>' + esc(specT('change_project_label', 'Проект')) + '</dt><dd>' + esc(change.project_title || '—') + '</dd>'
      + '<dt>' + esc(specT('created_by', 'Автор')) + '</dt><dd>' + esc(change.created_by_user_name || '—') + '</dd>'
      + '<dt>' + esc(specT('updated_by', 'Обновил')) + '</dt><dd>' + esc(change.updated_by_user_name || '—') + '</dd>'
      + '<dt>' + esc(specT('updated_at', 'Обновлено')) + '</dt><dd>' + esc(formatDate(change.updated_at)) + '</dd>'
      + '<dt>' + esc(specT('row_version_label', 'Версия записи')) + '</dt><dd>' + (Number(change.row_version) || 1) + '</dd>'
      + '</dl></section>'
      + '<section class="crm-specs-panel"><div class="crm-specs-panel-head"><h3 class="crm-specs-panel-title">' + esc(specT('activity_section', 'Активность')) + '</h3></div>'
      + renderActivityHtml(events) + '</section>'
      + '</div></div>';
  }

  function emptyStateHtml(title, text, action) {
    return '<div class="crm-specs-empty">'
      + '<strong>' + esc(title) + '</strong>'
      + '<p>' + esc(text) + '</p>'
      + (action
        ? '<button type="button" class="btn ' + (action.primary ? 'crm-btn-primary' : 'crm-btn-secondary') + ' btn-sm mt-2" data-specs-action="' + esc(action.action) + '">' + esc(action.label) + '</button>'
        : '')
      + '</div>';
  }

  function renderLoading() {
    dom.view.innerHTML = '<div class="crm-specs-loading"><i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i><span>' + esc(specT('loading', 'Загрузка...')) + '</span></div>';
  }

  function renderLoadError(error) {
    var message = formatError(error, specT('load_error_text', 'Проверьте соединение и попробуйте снова.'));
    dom.view.innerHTML = '<div class="crm-specs-empty"><strong>' + esc(specT('load_error_title', 'Не удалось загрузить данные')) + '</strong>'
      + '<p>' + esc(message) + '</p>'
      + '<button type="button" class="btn crm-btn-secondary btn-sm mt-2" data-specs-action="retry">' + esc(specT('retry', 'Повторить')) + '</button></div>';
  }

  function setActiveTab(tab) {
    qsa('[data-specs-tab]').forEach(function (button) {
      var active = button.getAttribute('data-specs-tab') === tab;
      button.classList.toggle('active', active);
      button.setAttribute('aria-selected', active ? 'true' : 'false');
    });
  }

  function updateTabCounts(stats) {
    if (!stats) return;
    var set = function (id, value) {
      var el = document.getElementById(id);
      if (el) el.textContent = String(Number(value) || 0);
    };
    set('specsBoardCount', stats.active_changes);
    set('specsSpecsCount', stats.specs);
    var byStatus = stats.changes_by_status && typeof stats.changes_by_status === 'object' ? stats.changes_by_status : {};
    set('specsArchiveCount', byStatus.archived);
  }

  function updateStats(overview) {
    var stats = overview && overview.stats ? overview.stats : {};
    var set = function (id, value) {
      var el = document.getElementById(id);
      if (el) el.textContent = String(Number(value) || 0);
    };
    set('specsStatSpecs', stats.specs);
    set('specsStatRequirements', stats.requirements);
    set('specsStatChanges', stats.active_changes);
    set('specsStatOpenTasks', Math.max(0, (Number(stats.open_tasks) || 0) - (Number(stats.done_tasks) || 0)));
    set('specsStatDoneTasks', stats.done_tasks);
    set('specsStatArchived', stats.changes_by_status ? stats.changes_by_status.archived : 0);
    updateTabCounts(stats);
  }

  function loadOverview() {
    return request('api/v1/specs/overview', { noCache: true })
      .then(function (envelope) {
        var data = envelope && envelope.data ? envelope.data : {};
        state.overview = data;
        updateStats(data);
        return data;
      })
      .catch(function () {
        return null;
      });
  }

  function readHash() {
    var raw = String(window.location.hash || '').replace(/^#\/?/, '');
    var parts = raw.split('/').filter(Boolean);
    if (parts[0] === 'change' && parts[1]) {
      return { view: 'change', id: decodeURIComponent(parts[1]) };
    }
    if (parts[0] === 'spec' && parts[1]) {
      return { view: 'spec', id: decodeURIComponent(parts[1]) };
    }
    if (parts[0] === 'specs') return { view: 'specs', id: '' };
    if (parts[0] === 'archive') return { view: 'archive', id: '' };
    return { view: 'board', id: '' };
  }

  function navigate(view, id) {
    var targetHash;
    if (view === 'change' || view === 'spec') {
      targetHash = '#/' + view + '/' + encodeURIComponent(id || '');
    } else {
      targetHash = '#/' + view;
    }
    if (window.location.hash === targetHash) {
      applyRoute();
    } else {
      window.location.hash = targetHash;
    }
  }

  function configureFilters(view) {
    var showFilters = view === 'board' || view === 'specs' || view === 'archive';
    dom.filters.classList.toggle('d-none', !showFilters);
    if (!showFilters) return;

    var statusSelect = dom.statusSelect;
    var options = [];
    if (view === 'specs') {
      options = [
        { value: '', key: 'filter_all_statuses', fallback: 'Все статусы' },
        { value: 'active', key: 'spec_status_active', fallback: 'Активна' },
        { value: 'deprecated', key: 'spec_status_deprecated', fallback: 'Устарела' }
      ];
      statusSelect.classList.remove('d-none');
      dom.labelFilter.classList.add('d-none');
    } else if (view === 'archive') {
      options = [{ value: 'archived', key: 'badge_archived', fallback: 'Архив' }];
      statusSelect.classList.add('d-none');
      dom.labelFilter.classList.remove('d-none');
      state.filters.status = 'archived';
    } else {
      options = [
        { value: '', key: 'filter_all_statuses', fallback: 'Все статусы' },
        { value: 'draft', key: 'column_draft', fallback: 'Черновик' },
        { value: 'review', key: 'column_review', fallback: 'На проверке' },
        { value: 'approved', key: 'column_approved', fallback: 'Согласовано' },
        { value: 'in_progress', key: 'column_in_progress', fallback: 'В работе' },
        { value: 'done', key: 'column_done', fallback: 'Выполнено' },
        { value: 'cancelled', key: 'column_cancelled', fallback: 'Отменено' }
      ];
      statusSelect.classList.remove('d-none');
      dom.labelFilter.classList.remove('d-none');
    }
    var currentStatus = state.filters.status;
    var allowed = options.map(function (option) { return option.value; });
    if (allowed.indexOf(currentStatus) === -1) {
      state.filters.status = view === 'archive' ? 'archived' : '';
    }
    statusSelect.innerHTML = '';
    options.forEach(function (option) {
      var el = document.createElement('option');
      el.value = option.value;
      el.textContent = specT(option.key, option.fallback);
      statusSelect.appendChild(el);
    });
    statusSelect.value = state.filters.status;
    dom.searchInput.value = state.filters.q;
    dom.labelFilter.value = state.filters.label;
  }

  function loadList(view) {
    var seq = ++state.loadSeq;
    renderLoading();
    var query = { limit: 100 };
    if (state.filters.q) query.q = state.filters.q;
    var route = 'api/v1/specs';
    if (view === 'board') {
      route = 'api/v1/spec-changes';
      if (state.filters.status) query.status = state.filters.status;
      if (state.filters.label) query.label = state.filters.label;
    } else if (view === 'archive') {
      route = 'api/v1/spec-changes';
      query.status = 'archived';
      if (state.filters.label) query.label = state.filters.label;
    } else if (view === 'specs') {
      route = 'api/v1/specs';
      if (state.filters.status) query.status = state.filters.status;
    }
    return request(route, { query: query, noCache: true })
      .then(function (envelope) {
        if (seq !== state.loadSeq) return;
        var data = envelope && envelope.data ? envelope.data : {};
        var items = Array.isArray(data.items) ? data.items : [];
        if (view === 'board') {
          state.changes = items;
          renderBoard(items);
        } else if (view === 'archive') {
          state.archive = items;
          renderArchive(items);
        } else {
          renderSpecsList(items);
        }
      })
      .catch(function (error) {
        if (seq !== state.loadSeq) return;
        renderLoadError(error);
      });
  }

  function loadChangeDetail(id) {
    var seq = ++state.loadSeq;
    renderLoading();
    return request('api/v1/spec-changes/' + encodeURIComponent(id), { noCache: true })
      .then(function (envelope) {
        if (seq !== state.loadSeq) return;
        var data = envelope && envelope.data ? envelope.data : {};
        state.changeDetail = data.change || null;
        if (!state.changeDetail) {
          dom.view.innerHTML = '<div class="crm-specs-empty"><strong>' + esc(specT('not_found', 'Не найдено')) + '</strong><p>' + esc(specT('change_not_found', 'Изменение не найдено.')) + '</p></div>';
          return;
        }
        renderChangeDetail(state.changeDetail);
      })
      .catch(function (error) {
        if (seq !== state.loadSeq) return;
        renderLoadError(error);
      });
  }

  function loadSpecDetail(id) {
    var seq = ++state.loadSeq;
    renderLoading();
    return request('api/v1/specs/' + encodeURIComponent(id), { noCache: true })
      .then(function (envelope) {
        if (seq !== state.loadSeq) return;
        var data = envelope && envelope.data ? envelope.data : {};
        state.specDetail = data;
        if (!data.spec) {
          dom.view.innerHTML = '<div class="crm-specs-empty"><strong>' + esc(specT('not_found', 'Не найдено')) + '</strong><p>' + esc(specT('spec_not_found', 'Спецификация не найдена.')) + '</p></div>';
          return;
        }
        renderSpecDetail(data);
      })
      .catch(function (error) {
        if (seq !== state.loadSeq) return;
        renderLoadError(error);
      });
  }

  function applyRoute() {
    var route = readHash();
    state.view = route.view;
    state.detailId = route.id || '';
    dom.filters && configureFilters(route.view);
    if (route.view === 'board') {
      setActiveTab('board');
      loadList('board');
    } else if (route.view === 'specs') {
      setActiveTab('specs');
      loadList('specs');
    } else if (route.view === 'archive') {
      setActiveTab('archive');
      loadList('archive');
    } else if (route.view === 'change') {
      loadChangeDetail(route.id);
    } else if (route.view === 'spec') {
      setActiveTab('specs');
      loadSpecDetail(route.id);
    }
  }

  function refresh() {
    loadOverview();
    applyRoute();
  }

  function canManageSpecs() {
    if (!window.CRM || !window.CRM.api) return false;
    var user = typeof window.CRM.api.getUser === 'function' ? window.CRM.api.getUser() : null;
    if (user && (user.is_root === true || user.is_root === 1 || user.is_root === '1')) return true;
    return typeof window.CRM.api.hasPermission === 'function' && window.CRM.api.hasPermission('spec.manage');
  }

  function applyPermissions() {
    state.canManage = canManageSpecs();
    qsa('[data-spec-manage]').forEach(function (el) {
      el.classList.toggle('d-none', !state.canManage);
    });
  }

  function loadProjects(force) {
    if (state.projectsLoaded && !force) return;
    state.projectsLoaded = true;
    if (!window.CRM || !window.CRM.api || !window.CRM.api.hasPermission('project.manage')) return;
    request('api/v1/projects', { query: { limit: 100 } })
      .then(function (envelope) {
        var data = envelope && envelope.data ? envelope.data : {};
        var items = Array.isArray(data.items) ? data.items : (Array.isArray(data.projects) ? data.projects : []);
        state.projects = items.map(function (item) {
          return { public_id: String(item.public_id || ''), title: String(item.title || item.name || item.public_id || '') };
        }).filter(function (item) { return item.public_id !== ''; });
        populateProjectSelects();
      })
      .catch(function () {
        state.projects = [];
      });
  }

  function populateProjectSelects() {
    ['specFieldProject', 'specImportProject', 'changeFieldProject'].forEach(function (id) {
      var select = document.getElementById(id);
      if (!select) return;
      var current = select.value;
      select.innerHTML = '';
      var none = document.createElement('option');
      none.value = '';
      none.textContent = specT('change_no_project', 'Без проекта');
      select.appendChild(none);
      state.projects.forEach(function (project) {
        var option = document.createElement('option');
        option.value = project.public_id;
        option.textContent = project.title;
        select.appendChild(option);
      });
      if (current && !qsa('option', select).some(function (option) { return option.value === current; })) {
        var extra = document.createElement('option');
        extra.value = current;
        extra.textContent = current;
        select.appendChild(extra);
      }
      select.value = current;
    });
  }

  function setSelectValue(select, value) {
    if (!select) return;
    var target = String(value || '');
    if (target && !qsa('option', select).some(function (option) { return option.value === target; })) {
      var option = document.createElement('option');
      option.value = target;
      option.textContent = target;
      select.appendChild(option);
    }
    select.value = target;
  }

  function openSpecEditorCreate() {
    var form = document.getElementById('specEditorForm');
    if (!form) return;
    state.specEditorMode = 'create';
    form.reset();
    form.elements.spec_public_id.value = '';
    form.elements.row_version.value = '';
    document.getElementById('specSlugFieldWrap').classList.remove('d-none');
    document.getElementById('specEditorTitle').textContent = specT('btn_new_spec', 'Новая спецификация');
    document.getElementById('specFieldStatus').value = 'active';
    setSelectValue(document.getElementById('specFieldProject'), '');
    loadProjects();
    populateProjectSelects();
    showModal('specEditorModal');
    window.setTimeout(function () { var input = document.getElementById('specFieldTitle'); if (input) input.focus(); }, 250);
  }

  function openSpecEditorEdit() {
    var detail = state.specDetail;
    if (!detail || !detail.spec) return;
    var spec = detail.spec;
    var form = document.getElementById('specEditorForm');
    if (!form) return;
    state.specEditorMode = 'edit';
    form.reset();
    form.elements.spec_public_id.value = spec.public_id;
    form.elements.row_version.value = spec.row_version;
    document.getElementById('specSlugFieldWrap').classList.add('d-none');
    document.getElementById('specEditorTitle').textContent = specT('edit_spec_title', 'Редактировать спецификацию');
    document.getElementById('specFieldTitle').value = spec.title || '';
    document.getElementById('specFieldStatus').value = spec.status || 'active';
    document.getElementById('specFieldPurpose').value = spec.purpose_markdown || '';
    loadProjects();
    populateProjectSelects();
    setSelectValue(document.getElementById('specFieldProject'), spec.project_public_id || '');
    showModal('specEditorModal');
  }

  function saveSpecEditor() {
    var form = document.getElementById('specEditorForm');
    if (!form) return;
    var button = document.getElementById('specEditorSaveBtn');
    var isEdit = state.specEditorMode === 'edit';
    var title = form.elements.title.value.trim();
    if (!title) {
      notify(specT('title_required', 'Укажите название.'), 'error');
      return;
    }
    var payload = {
      title: title,
      purpose_markdown: form.elements.purpose_markdown.value,
      status: form.elements.status.value,
      project_public_id: form.elements.project_public_id.value || ''
    };
    var slug = form.elements.slug.value.trim();
    if (!isEdit && slug) {
      payload.slug = slug;
    }
    var route = 'api/v1/specs';
    var options = { method: 'POST', body: payload };
    if (isEdit) {
      var id = form.elements.spec_public_id.value;
      if (!id) return;
      payload.row_version = Number(form.elements.row_version.value) || 1;
      route = 'api/v1/specs/' + encodeURIComponent(id);
      options = { method: 'PATCH', body: payload };
    }
    busy(button, true);
    request(route, options)
      .then(function (envelope) {
        var data = envelope && envelope.data ? envelope.data : {};
        hideModal('specEditorModal');
        notify(isEdit ? specT('spec_updated', 'Спецификация обновлена') : specT('spec_created', 'Спецификация создана'), 'success');
        loadOverview();
        state.specListLoaded = false;
        if (isEdit) {
          state.specDetail = data;
          renderSpecDetail(data);
        } else if (data.spec && data.spec.public_id) {
          navigate('spec', data.spec.public_id);
        }
      })
      .catch(function (error) {
        notify(formatError(error, specT('save_error', 'Не удалось сохранить')), 'error');
      })
      .finally(function () {
        busy(button, false);
      });
  }

  function openImportModal() {
    var form = document.getElementById('specImportForm');
    if (!form) return;
    form.reset();
    loadProjects();
    populateProjectSelects();
    setSelectValue(document.getElementById('specImportProject'), '');
    showModal('specImportModal');
  }

  function saveSpecImport() {
    var form = document.getElementById('specImportForm');
    if (!form) return;
    var button = document.getElementById('specImportSaveBtn');
    var markdown = form.elements.markdown.value;
    if (!markdown.trim()) {
      notify(specT('markdown_required', 'Вставьте Markdown спецификации.'), 'error');
      return;
    }
    var payload = { markdown: markdown };
    var title = form.elements.title.value.trim();
    var slug = form.elements.slug.value.trim();
    if (title) payload.title = title;
    if (slug) payload.slug = slug;
    payload.project_public_id = form.elements.project_public_id.value || '';
    busy(button, true);
    request('api/v1/specs/import', { method: 'POST', body: payload })
      .then(function (envelope) {
        var data = envelope && envelope.data ? envelope.data : {};
        hideModal('specImportModal');
        notify(specT('spec_imported', 'Спецификация импортирована'), 'success');
        loadOverview();
        if (data.spec && data.spec.public_id) {
          navigate('spec', data.spec.public_id);
        }
      })
      .catch(function (error) {
        notify(formatError(error, specT('save_error', 'Не удалось сохранить')), 'error');
      })
      .finally(function () {
        busy(button, false);
      });
  }

  function fillChangeStatusSelect(select, current) {
    if (!select) return;
    select.innerHTML = '';
    var options = [current].concat((TRANSITIONS[current] || []).filter(function (status) { return status !== current; }));
    options.forEach(function (status) {
      var option = document.createElement('option');
      option.value = status;
      option.textContent = statusLabel(status);
      select.appendChild(option);
    });
    select.value = current;
  }

  function openChangeEditorCreate() {
    var form = document.getElementById('changeEditorForm');
    if (!form) return;
    state.changeEditorMode = 'create';
    form.reset();
    form.elements.change_public_id.value = '';
    form.elements.row_version.value = '';
    document.getElementById('changeSlugFieldWrap').classList.remove('d-none');
    document.getElementById('changeStatusFieldWrap').classList.add('d-none');
    document.getElementById('changeEditorTitle').textContent = specT('btn_new_change', 'Новое изменение');
    loadProjects();
    populateProjectSelects();
    setSelectValue(document.getElementById('changeFieldProject'), '');
    showModal('changeEditorModal');
    window.setTimeout(function () { var input = document.getElementById('changeFieldTitle'); if (input) input.focus(); }, 250);
  }

  function openChangeEditorEdit() {
    var change = state.changeDetail;
    if (!change) return;
    var form = document.getElementById('changeEditorForm');
    if (!form) return;
    state.changeEditorMode = 'edit';
    form.reset();
    form.elements.change_public_id.value = change.public_id;
    form.elements.row_version.value = change.row_version;
    document.getElementById('changeSlugFieldWrap').classList.add('d-none');
    document.getElementById('changeStatusFieldWrap').classList.remove('d-none');
    document.getElementById('changeEditorTitle').textContent = specT('edit_change_title', 'Редактировать изменение');
    document.getElementById('changeFieldTitle').value = change.title || '';
    document.getElementById('changeFieldSummary').value = change.summary || '';
    document.getElementById('changeFieldIntent').value = change.intent || '';
    document.getElementById('changeFieldScopeIn').value = change.scope_in || '';
    document.getElementById('changeFieldScopeOut').value = change.scope_out || '';
    document.getElementById('changeFieldApproach').value = change.approach || '';
    document.getElementById('changeFieldDesign').value = change.design_markdown || '';
    document.getElementById('changeFieldLabels').value = Array.isArray(change.labels) ? change.labels.join(', ') : '';
    fillChangeStatusSelect(document.getElementById('changeFieldStatus'), change.status || 'draft');
    loadProjects();
    populateProjectSelects();
    setSelectValue(document.getElementById('changeFieldProject'), change.project_public_id || '');
    showModal('changeEditorModal');
  }

  function parseLabels(value) {
    return String(value || '').split(',').map(function (label) { return label.trim(); }).filter(function (label) { return label !== ''; });
  }

  function saveChangeEditor() {
    var form = document.getElementById('changeEditorForm');
    if (!form) return;
    var button = document.getElementById('changeEditorSaveBtn');
    var isEdit = state.changeEditorMode === 'edit';
    var title = form.elements.title.value.trim();
    if (!title) {
      notify(specT('title_required', 'Укажите название.'), 'error');
      return;
    }
    var payload = {
      title: title,
      summary: form.elements.summary.value,
      intent: form.elements.intent.value,
      scope_in: form.elements.scope_in.value,
      scope_out: form.elements.scope_out.value,
      approach: form.elements.approach.value,
      design_markdown: form.elements.design_markdown.value,
      labels: parseLabels(form.elements.labels.value),
      project_public_id: form.elements.project_public_id.value || ''
    };
    var slug = form.elements.slug.value.trim();
    if (!isEdit && slug) payload.slug = slug;
    var route = 'api/v1/spec-changes';
    var options = { method: 'POST', body: payload };
    if (isEdit) {
      var id = form.elements.change_public_id.value;
      if (!id) return;
      payload.row_version = Number(form.elements.row_version.value) || 1;
      payload.status = form.elements.status.value;
      route = 'api/v1/spec-changes/' + encodeURIComponent(id);
      options = { method: 'PATCH', body: payload };
    }
    busy(button, true);
    request(route, options)
      .then(function (envelope) {
        var data = envelope && envelope.data ? envelope.data : {};
        hideModal('changeEditorModal');
        notify(isEdit ? specT('change_updated', 'Изменение обновлено') : specT('change_created', 'Изменение создано'), 'success');
        loadOverview();
        if (isEdit) {
          state.changeDetail = data.change || state.changeDetail;
          if (state.changeDetail) renderChangeDetail(state.changeDetail);
        } else if (data.change && data.change.public_id) {
          navigate('change', data.change.public_id);
        }
      })
      .catch(function (error) {
        notify(formatError(error, specT('save_error', 'Не удалось сохранить')), 'error');
      })
      .finally(function () {
        busy(button, false);
      });
  }

  function loadSpecListForTargets() {
    if (state.specListLoaded && state.specList.length) return Promise.resolve(state.specList);
    return request('api/v1/specs', { query: { limit: 100 }, noCache: true })
      .then(function (envelope) {
        var data = envelope && envelope.data ? envelope.data : {};
        state.specList = Array.isArray(data.items) ? data.items : [];
        state.specListLoaded = true;
        return state.specList;
      })
      .catch(function () {
        state.specList = [];
        return state.specList;
      });
  }

  function fillTargetSpecSelect(target) {
    var select = document.getElementById('targetSpecSelect');
    if (!select) return;
    select.innerHTML = '';
    var selected = target && target.spec_public_id ? target.spec_public_id : '';
    var found = false;
    state.specList.forEach(function (spec) {
      var option = document.createElement('option');
      option.value = spec.public_id;
      option.textContent = spec.title + ' (' + spec.slug + ')';
      if (spec.public_id === selected) {
        option.selected = true;
        found = true;
      }
      select.appendChild(option);
    });
    if (selected && !found) {
      var extra = document.createElement('option');
      extra.value = selected;
      extra.textContent = target.spec_title || selected;
      extra.selected = true;
      select.appendChild(extra);
    }
    if (!select.options.length) {
      var none = document.createElement('option');
      none.value = '';
      none.textContent = specT('no_available_specs', 'Нет доступных спецификаций');
      select.appendChild(none);
    }
    select.disabled = !!(state.targetEditing && state.targetEditing.spec_public_id);
  }

  function updateTargetModeUi() {
    var mode = document.getElementById('targetModeSelect').value;
    document.getElementById('targetExistingWrap').classList.toggle('d-none', mode !== 'existing');
    document.getElementById('targetNewWrap').classList.toggle('d-none', mode !== 'new');
  }

  function openTargetModal(target) {
    var change = state.changeDetail;
    if (!change) return;
    state.targetEditing = target || null;
    var form = document.getElementById('targetForm');
    if (!form) return;
    form.reset();
    form.elements.change_public_id.value = change.public_id;
    document.getElementById('targetModalTitle').textContent = target
      ? specT('edit_target', 'Редактировать цель')
      : specT('add_target', 'Добавить цель');
    var mode = target && !target.spec_public_id ? 'new' : 'existing';
    document.getElementById('targetModeSelect').value = mode;
    updateTargetModeUi();
    if (mode === 'new' && target) {
      document.getElementById('targetNewTitle').value = target.title || '';
      document.getElementById('targetNewSlug').value = target.target_slug || '';
      document.getElementById('targetNewPurpose').value = target.purpose_markdown || '';
    } else {
      document.getElementById('targetNewTitle').value = '';
      document.getElementById('targetNewSlug').value = '';
      document.getElementById('targetNewPurpose').value = '';
    }
    showModal('targetModal');
    loadSpecListForTargets().then(function () {
      fillTargetSpecSelect(mode === 'existing' ? target : null);
    });
  }

  function saveTarget() {
    var form = document.getElementById('targetForm');
    if (!form) return;
    var button = document.getElementById('targetSaveBtn');
    var changeId = form.elements.change_public_id.value;
    if (!changeId) return;
    var mode = document.getElementById('targetModeSelect').value;
    var payload = {};
    if (mode === 'existing') {
      var specId = document.getElementById('targetSpecSelect').value;
      if (!specId) {
        notify(specT('target_required', 'Выберите спецификацию.'), 'error');
        return;
      }
      payload.spec_public_id = specId;
    } else {
      var title = document.getElementById('targetNewTitle').value.trim();
      if (!title) {
        notify(specT('title_required', 'Укажите название.'), 'error');
        return;
      }
      payload.title = title;
      payload.purpose_markdown = document.getElementById('targetNewPurpose').value;
      var slug = document.getElementById('targetNewSlug').value.trim();
      if (slug) payload.target_slug = slug;
    }
    busy(button, true);
    request('api/v1/spec-changes/' + encodeURIComponent(changeId) + '/targets', { method: 'POST', body: payload })
      .then(function () {
        hideModal('targetModal');
        notify(specT('target_saved', 'Цель сохранена'), 'success');
        loadChangeDetail(changeId);
        loadOverview();
      })
      .catch(function (error) {
        notify(formatError(error, specT('save_error', 'Не удалось сохранить')), 'error');
      })
      .finally(function () {
        busy(button, false);
      });
  }

  function addScenarioRow(scenario) {
    var template = document.getElementById('scenarioRowTemplate');
    var container = document.getElementById('deltaScenarios');
    if (!template || !container) return;
    var fragment = template.content.cloneNode(true);
    var row = fragment.querySelector('.crm-specs-scenario-row');
    if (!row) return;
    if (scenario) {
      row.querySelector('.scenario-name').value = scenario.name || '';
      row.querySelector('.scenario-given').value = scenario.given || '';
      row.querySelector('.scenario-when').value = scenario.when || '';
      row.querySelector('.scenario-then').value = scenario.then || '';
    }
    container.appendChild(fragment);
  }

  function updateDeltaOpUi() {
    var op = document.getElementById('deltaFieldOp').value;
    var scenariosSection = document.getElementById('deltaScenarios');
    if (scenariosSection) {
      var wrapper = scenariosSection.closest('div');
      var labelRow = scenariosSection.previousElementSibling;
      if (labelRow && labelRow.classList && labelRow.classList.contains('d-flex')) {
        labelRow.classList.toggle('d-none', op === 'REMOVED');
      }
      scenariosSection.classList.toggle('d-none', op === 'REMOVED');
    }
  }

  function openDeltaModal(target, delta) {
    var form = document.getElementById('deltaForm');
    var container = document.getElementById('deltaScenarios');
    if (!form || !target) return;
    state.deltaEditing = delta || null;
    form.reset();
    form.elements.target_public_id.value = target.public_id;
    form.elements.delta_public_id.value = delta ? delta.public_id : '';
    document.getElementById('deltaModalTitle').textContent = delta
      ? specT('edit_delta', 'Редактировать дельту')
      : specT('add_delta', 'Добавить дельту');
    document.getElementById('deltaFieldOp').disabled = !!delta;
    document.getElementById('deltaFieldKey').readOnly = !!delta;
    var op = delta ? delta.op : 'ADDED';
    document.getElementById('deltaFieldOp').value = op;
    document.getElementById('deltaFieldKey').value = delta ? (delta.requirement_key || '') : '';
    document.getElementById('deltaFieldTitle').value = delta ? (delta.title || '') : '';
    document.getElementById('deltaFieldStrength').value = delta ? (delta.strength || 'must') : 'must';
    document.getElementById('deltaFieldStatement').value = delta ? (delta.statement_markdown || '') : '';
    container.innerHTML = '';
    var scenarios = delta && Array.isArray(delta.scenarios) ? delta.scenarios : [];
    scenarios.forEach(function (scenario) { addScenarioRow(scenario); });
    updateDeltaOpUi();
    showModal('deltaModal');
    window.setTimeout(function () {
      var focus = delta ? document.getElementById('deltaFieldTitle') : document.getElementById('deltaFieldKey');
      if (focus) focus.focus();
    }, 250);
  }

  function collectScenarios() {
    var rows = qsa('.crm-specs-scenario-row', document.getElementById('deltaScenarios'));
    var result = [];
    var invalid = false;
    rows.forEach(function (row) {
      var scenario = {
        name: row.querySelector('.scenario-name').value.trim(),
        given: row.querySelector('.scenario-given').value.trim(),
        when: row.querySelector('.scenario-when').value.trim(),
        then: row.querySelector('.scenario-then').value.trim()
      };
      if (!scenario.name && !scenario.given && !scenario.when && !scenario.then) {
        return;
      }
      if (!scenario.name) {
        invalid = true;
      }
      result.push(scenario);
    });
    return { scenarios: result, invalid: invalid };
  }

  function saveDelta() {
    var form = document.getElementById('deltaForm');
    if (!form) return;
    var button = document.getElementById('deltaSaveBtn');
    var targetId = form.elements.target_public_id.value;
    var change = state.changeDetail;
    if (!targetId || !change) return;
    var op = document.getElementById('deltaFieldOp').value;
    var key = document.getElementById('deltaFieldKey').value.trim();
    var title = document.getElementById('deltaFieldTitle').value.trim();
    var strength = document.getElementById('deltaFieldStrength').value;
    var statement = document.getElementById('deltaFieldStatement').value;
    if (!state.deltaEditing) {
      if (op === 'ADDED' && !title) {
        notify(specT('title_required', 'Укажите название.'), 'error');
        return;
      }
      if (op === 'ADDED' && !statement.trim()) {
        notify(specT('statement_required', 'Укажите формулировку требования.'), 'error');
        return;
      }
      if ((op === 'MODIFIED' || op === 'REMOVED') && !key) {
        notify(specT('key_required', 'Укажите ключ требования.'), 'error');
        return;
      }
    }
    var payload = { op: op, title: title, strength: strength, statement_markdown: statement };
    if (key) payload.requirement_key = key;
    if (op !== 'REMOVED') {
      var collected = collectScenarios();
      if (collected.invalid) {
        notify(specT('scenario_name_required', 'У каждого сценария должно быть название.'), 'error');
        return;
      }
      payload.scenarios = collected.scenarios;
    }
    busy(button, true);
    request('api/v1/spec-change-targets/' + encodeURIComponent(targetId) + '/deltas', { method: 'POST', body: payload })
      .then(function () {
        hideModal('deltaModal');
        notify(specT('delta_saved', 'Дельта сохранена'), 'success');
        loadChangeDetail(change.public_id);
        loadOverview();
      })
      .catch(function (error) {
        notify(formatError(error, specT('save_error', 'Не удалось сохранить')), 'error');
      })
      .finally(function () {
        busy(button, false);
      });
  }

  function openTaskModal(task) {
    var change = state.changeDetail;
    if (!change) return;
    var form = document.getElementById('taskForm');
    if (!form) return;
    form.reset();
    form.elements.change_public_id.value = change.public_id;
    form.elements.task_public_id.value = task ? task.public_id : '';
    document.getElementById('taskModalTitle').textContent = task ? specT('edit_task_title', 'Редактировать задачу') : specT('task_add', 'Добавить задачу');
    document.getElementById('taskFieldTitle').value = task ? (task.title || '') : '';
    document.getElementById('taskFieldDetails').value = task ? (task.details || '') : '';
    document.getElementById('taskDoneWrap').classList.toggle('d-none', !task);
    document.getElementById('taskFieldDone').checked = !!(task && task.is_done);
    showModal('taskModal');
    window.setTimeout(function () { var input = document.getElementById('taskFieldTitle'); if (input) input.focus(); }, 250);
  }

  function saveTask() {
    var form = document.getElementById('taskForm');
    if (!form) return;
    var button = document.getElementById('taskSaveBtn');
    var changeId = form.elements.change_public_id.value;
    var taskId = form.elements.task_public_id.value;
    var title = document.getElementById('taskFieldTitle').value.trim();
    var details = document.getElementById('taskFieldDetails').value;
    if (!changeId) return;
    if (!title) {
      notify(specT('title_required', 'Укажите название.'), 'error');
      return;
    }
    var payload = { title: title, details: details };
    var route = 'api/v1/spec-changes/' + encodeURIComponent(changeId) + '/tasks';
    var options = { method: 'POST', body: payload };
    if (taskId) {
      payload.is_done = document.getElementById('taskFieldDone').checked;
      route = 'api/v1/spec-change-tasks/' + encodeURIComponent(taskId);
      options = { method: 'PATCH', body: payload };
    }
    busy(button, true);
    request(route, options)
      .then(function () {
        hideModal('taskModal');
        notify(taskId ? specT('task_updated', 'Задача обновлена') : specT('task_added', 'Задача добавлена'), 'success');
        loadChangeDetail(changeId);
        loadOverview();
      })
      .catch(function (error) {
        notify(formatError(error, specT('save_error', 'Не удалось сохранить')), 'error');
      })
      .finally(function () {
        busy(button, false);
      });
  }

  function openConfirm(options) {
    var opts = options || {};
    var title = document.getElementById('specsConfirmTitle');
    var body = document.getElementById('specsConfirmBody');
    var btn = document.getElementById('specsConfirmBtn');
    if (title) title.textContent = opts.title || specT('confirm_delete_title', 'Подтвердите действие');
    if (body) body.textContent = opts.body || '';
    if (btn) {
      btn.textContent = opts.confirmLabel || specT('confirm_btn', 'Подтвердить');
      btn.className = 'btn ' + (opts.danger ? 'crm-btn-danger' : 'crm-btn-primary');
    }
    state.confirmAction = typeof opts.onConfirm === 'function' ? opts.onConfirm : null;
    showModal('specsConfirmModal');
  }

  function confirmModalAction() {
    var action = state.confirmAction;
    if (!action) return;
    var btn = document.getElementById('specsConfirmBtn');
    var modalId = 'specsConfirmModal';
    busy(btn, true);
    Promise.resolve()
      .then(function () { return action(); })
      .catch(function () {})
      .then(function () {
        busy(btn, false);
        if (state.confirmAction === action) {
          state.confirmAction = null;
          hideModal(modalId);
        }
      });
  }

  function deleteRequest(route, successMessage, successCallback) {
    return request(route, { method: 'DELETE' })
      .then(function () {
        notify(successMessage, 'success');
        if (typeof successCallback === 'function') successCallback();
      })
      .catch(function (error) {
        notify(formatError(error, specT('error_generic', 'Операция не выполнена')), 'error');
      });
  }

  function findTargetById(id) {
    var change = state.changeDetail;
    if (!change || !Array.isArray(change.targets)) return null;
    return change.targets.filter(function (target) { return target.public_id === id; })[0] || null;
  }

  function findDeltaById(deltaId) {
    var change = state.changeDetail;
    if (!change || !Array.isArray(change.targets)) return null;
    for (var i = 0; i < change.targets.length; i += 1) {
      var target = change.targets[i];
      var deltas = Array.isArray(target.deltas) ? target.deltas : [];
      for (var j = 0; j < deltas.length; j += 1) {
        if (deltas[j].public_id === deltaId) {
          return { target: target, delta: deltas[j] };
        }
      }
    }
    return null;
  }

  function findTaskById(id) {
    var change = state.changeDetail;
    if (!change || !Array.isArray(change.tasks)) return null;
    return change.tasks.filter(function (task) { return task.public_id === id; })[0] || null;
  }

  function downloadMarkdown(markdown, filename) {
    try {
      var blob = new Blob([String(markdown || '')], { type: 'text/markdown;charset=utf-8' });
      var url = URL.createObjectURL(blob);
      var link = document.createElement('a');
      link.href = url;
      link.download = filename || 'specification.md';
      document.body.appendChild(link);
      link.click();
      document.body.removeChild(link);
      window.setTimeout(function () { URL.revokeObjectURL(url); }, 1500);
      notify(specT('downloaded', 'Файл сформирован'), 'success');
    } catch (e) {
      notify(specT('error_generic', 'Операция не выполнена'), 'error');
    }
  }

  function exportSpec(id) {
    request('api/v1/specs/' + encodeURIComponent(id) + '/export', { noCache: true })
      .then(function (envelope) {
        var data = envelope && envelope.data ? envelope.data : {};
        downloadMarkdown(data.markdown || '', (data.slug || 'specification') + '.md');
      })
      .catch(function (error) {
        notify(formatError(error, specT('error_generic', 'Операция не выполнена')), 'error');
      });
  }

  function exportChange(id) {
    request('api/v1/spec-changes/' + encodeURIComponent(id) + '/export', { noCache: true })
      .then(function (envelope) {
        var data = envelope && envelope.data ? envelope.data : {};
        downloadMarkdown(data.markdown || '', (data.slug || 'change') + '.md');
      })
      .catch(function (error) {
        notify(formatError(error, specT('error_generic', 'Операция не выполнена')), 'error');
      });
  }

  function archiveChangeRequest(changeId, rowVersion, force) {
    var payload = { row_version: Number(rowVersion) || 1 };
    if (force) payload.force = true;
    return request('api/v1/spec-changes/' + encodeURIComponent(changeId) + '/archive', { method: 'POST', body: payload })
      .then(function () {
        notify(specT('archive_success', 'Изменение архивировано'), 'success');
        loadOverview();
        loadChangeDetail(changeId);
      })
      .catch(function (error) {
        var normalized = normalizeError(error, specT('error_generic', 'Операция не выполнена'));
        if (normalized.code === 'SPEC_TASKS_INCOMPLETE' && !force) {
          var errors = normalized.envelope && normalized.envelope.errors ? normalized.envelope.errors : {};
          var tasks = Array.isArray(errors.tasks) ? errors.tasks : [];
          var count = tasks.length || 1;
          openConfirm({
            title: specT('archive_confirm_title', 'Архивировать изменение?'),
            body: specT('archive_confirm_force', 'Задачи не все выполнены ({count}). Всё равно архивировать?', { count: count }),
            confirmLabel: specT('archive_action', 'Архивировать'),
            onConfirm: function () { return archiveChangeRequest(changeId, rowVersion, true); }
          });
          return;
        }
        notify(formatError(error, specT('error_generic', 'Операция не выполнена')), 'error');
        if (normalized.code === 'SPEC_CONFLICT' || normalized.code === 'SPEC_VERSION_CONFLICT' || normalized.code === 'SPEC_ALREADY_ARCHIVED') {
          loadChangeDetail(changeId);
        }
      });
  }

  function requestArchive() {
    var change = state.changeDetail;
    if (!change || !state.canManage) return;
    openConfirm({
      title: specT('archive_confirm_title', 'Архивировать изменение?'),
      body: specT('archive_confirm_body', 'Проверить конфликты и применить дельты к живым спецификациям? Действие необратимо.'),
      confirmLabel: specT('archive_action', 'Архивировать'),
      onConfirm: function () { return archiveChangeRequest(change.public_id, change.row_version, false); }
    });
  }

  function updateChangeStatus(value) {
    var change = state.changeDetail;
    if (!change) return;
    var select = document.getElementById('changeStatusSelect');
    if (select) select.disabled = true;
    request('api/v1/spec-changes/' + encodeURIComponent(change.public_id), {
      method: 'PATCH',
      body: { status: value, row_version: Number(change.row_version) || 1 }
    })
      .then(function (envelope) {
        var data = envelope && envelope.data ? envelope.data : {};
        notify(specT('status_updated', 'Статус обновлён'), 'success');
        state.changeDetail = data.change || state.changeDetail;
        if (state.changeDetail) renderChangeDetail(state.changeDetail);
        loadOverview();
      })
      .catch(function (error) {
        notify(formatError(error, specT('error_generic', 'Операция не выполнена')), 'error');
        if (select) {
          select.disabled = false;
          select.value = change.status;
        }
      });
  }

  function toggleTask(checkbox) {
    var taskId = checkbox.getAttribute('data-id');
    if (!taskId || !state.changeDetail) return;
    var desired = !!checkbox.checked;
    checkbox.disabled = true;
    request('api/v1/spec-change-tasks/' + encodeURIComponent(taskId), {
      method: 'PATCH',
      body: { is_done: desired }
    })
      .then(function () {
        loadChangeDetail(state.changeDetail.public_id);
        loadOverview();
      })
      .catch(function (error) {
        checkbox.checked = !desired;
        checkbox.disabled = false;
        notify(formatError(error, specT('error_generic', 'Операция не выполнена')), 'error');
      });
  }

  function handleViewClick(event) {
    var target = event.target && event.target.closest ? event.target.closest('[data-specs-action]') : null;
    if (!target || !dom.view.contains(target)) return;
    var action = target.getAttribute('data-specs-action');
    if (action === 'toggle-task') return;
    if (action === 'retry') {
      refresh();
      return;
    }
    if (action === 'back') {
      if (state.view === 'spec') {
        navigate('specs');
      } else {
        var change = state.changeDetail;
        navigate(change && change.status === 'archived' ? 'archive' : 'board');
      }
      return;
    }
    if (action === 'open-change') {
      var changeId = target.getAttribute('data-id');
      if (changeId) navigate('change', changeId);
      return;
    }
    if (action === 'open-spec') {
      var specId = target.getAttribute('data-id');
      if (specId) navigate('spec', specId);
      return;
    }
    if (action === 'new-change') {
      openChangeEditorCreate();
      return;
    }
    if (action === 'new-spec') {
      openSpecEditorCreate();
      return;
    }
    if (action === 'import-spec') {
      openImportModal();
      return;
    }
    if (action === 'edit-spec') {
      openSpecEditorEdit();
      return;
    }
    if (action === 'export-spec') {
      exportSpec(target.getAttribute('data-id'));
      return;
    }
    if (action === 'edit-change') {
      openChangeEditorEdit();
      return;
    }
    if (action === 'export-change') {
      exportChange(target.getAttribute('data-id'));
      return;
    }
    if (action === 'archive') {
      requestArchive();
      return;
    }
    if (action === 'add-target') {
      openTargetModal(null);
      return;
    }
    if (action === 'edit-target') {
      var targetForEdit = findTargetById(target.getAttribute('data-id'));
      if (targetForEdit) openTargetModal(targetForEdit);
      return;
    }
    if (action === 'delete-target') {
      var targetId = target.getAttribute('data-id');
      var changeForTarget = state.changeDetail;
      if (!targetId || !changeForTarget) return;
      openConfirm({
        title: specT('delete_target', 'Удалить цель'),
        body: specT('confirm_delete_body', 'Удалить без возможности восстановления?'),
        confirmLabel: specT('delete', 'Удалить'),
        danger: true,
        onConfirm: function () {
          return deleteRequest(
            'api/v1/spec-change-targets/' + encodeURIComponent(targetId),
            specT('target_removed', 'Цель удалена'),
            function () { loadChangeDetail(changeForTarget.public_id); loadOverview(); }
          );
        }
      });
      return;
    }
    if (action === 'add-delta') {
      var deltaTarget = findTargetById(target.getAttribute('data-target-id'));
      if (deltaTarget) openDeltaModal(deltaTarget, null);
      return;
    }
    if (action === 'edit-delta') {
      var deltaMatch = findDeltaById(target.getAttribute('data-id'));
      if (deltaMatch) openDeltaModal(deltaMatch.target, deltaMatch.delta);
      return;
    }
    if (action === 'delete-delta') {
      var deltaId = target.getAttribute('data-id');
      var changeForDelta = state.changeDetail;
      if (!deltaId || !changeForDelta) return;
      openConfirm({
        title: specT('delete', 'Удалить'),
        body: specT('confirm_delete_body', 'Удалить без возможности восстановления?'),
        confirmLabel: specT('delete', 'Удалить'),
        danger: true,
        onConfirm: function () {
          return deleteRequest(
            'api/v1/spec-change-deltas/' + encodeURIComponent(deltaId),
            specT('delta_removed', 'Дельта удалена'),
            function () { loadChangeDetail(changeForDelta.public_id); loadOverview(); }
          );
        }
      });
      return;
    }
    if (action === 'add-task') {
      openTaskModal(null);
      return;
    }
    if (action === 'edit-task') {
      var taskForEdit = findTaskById(target.getAttribute('data-id'));
      if (taskForEdit) openTaskModal(taskForEdit);
      return;
    }
    if (action === 'delete-task') {
      var taskId = target.getAttribute('data-id');
      var changeForTask = state.changeDetail;
      if (!taskId || !changeForTask) return;
      openConfirm({
        title: specT('delete', 'Удалить'),
        body: specT('confirm_delete_body', 'Удалить без возможности восстановления?'),
        confirmLabel: specT('delete', 'Удалить'),
        danger: true,
        onConfirm: function () {
          return deleteRequest(
            'api/v1/spec-change-tasks/' + encodeURIComponent(taskId),
            specT('task_removed', 'Задача удалена'),
            function () { loadChangeDetail(changeForTask.public_id); loadOverview(); }
          );
        }
      });
    }
  }

  function handleViewChange(event) {
    var checkbox = event.target && event.target.closest ? event.target.closest('input[data-specs-action="toggle-task"]') : null;
    if (checkbox) {
      toggleTask(checkbox);
      return;
    }
    var statusSelect = event.target && event.target.id === 'changeStatusSelect' ? event.target : null;
    if (statusSelect) {
      if (state.changeDetail && statusSelect.value === state.changeDetail.status) return;
      updateChangeStatus(statusSelect.value);
    }
  }

  function handleFilterChange() {
    state.filters.q = dom.searchInput.value.trim();
    state.filters.label = dom.labelFilter.value.trim();
    if (state.view === 'board' || state.view === 'specs' || state.view === 'archive') {
      loadList(state.view);
    }
  }

  function queueFilterChange() {
    window.clearTimeout(debounceTimer);
    debounceTimer = window.setTimeout(handleFilterChange, 280);
  }

  function resetFilters() {
    state.filters.q = '';
    state.filters.label = '';
    state.filters.status = state.view === 'archive' ? 'archived' : '';
    dom.searchInput.value = '';
    dom.labelFilter.value = '';
    configureFilters(state.view);
    handleFilterChange();
  }

  function init() {
    dom.view = qs('#specsView');
    dom.filters = qs('#specsFilters');
    dom.searchInput = qs('#specsSearchInput');
    dom.statusSelect = qs('#specsStatusFilter');
    dom.labelFilter = qs('#specsLabelFilter');
    dom.toast = qs('#specsToast');
    if (!dom.view) return;

    applyPermissions();

    var refreshBtn = qs('#specsRefreshBtn');
    if (refreshBtn) refreshBtn.addEventListener('click', refresh);
    var newSpecBtn = qs('#specsNewSpecBtn');
    if (newSpecBtn) newSpecBtn.addEventListener('click', openSpecEditorCreate);
    var importBtn = qs('#specsImportBtn');
    if (importBtn) importBtn.addEventListener('click', openImportModal);
    var newChangeBtn = qs('#specsNewChangeBtn');
    if (newChangeBtn) newChangeBtn.addEventListener('click', openChangeEditorCreate);
    var resetBtn = qs('#specsResetFiltersBtn');
    if (resetBtn) resetBtn.addEventListener('click', resetFilters);

    qsa('[data-specs-tab]').forEach(function (tab) {
      tab.addEventListener('click', function () {
        var target = tab.getAttribute('data-specs-tab');
        state.filters.status = target === 'archive' ? 'archived' : '';
        navigate(target);
      });
    });

    dom.searchInput.addEventListener('input', queueFilterChange);
    dom.labelFilter.addEventListener('input', queueFilterChange);
    dom.statusSelect.addEventListener('change', function () {
      state.filters.status = dom.statusSelect.value;
      loadList(state.view);
    });

    dom.view.addEventListener('click', handleViewClick);
    dom.view.addEventListener('change', handleViewChange);

    var saveSpecBtn = qs('#specEditorSaveBtn');
    if (saveSpecBtn) saveSpecBtn.addEventListener('click', saveSpecEditor);
    var saveImportBtn = qs('#specImportSaveBtn');
    if (saveImportBtn) saveImportBtn.addEventListener('click', saveSpecImport);
    var saveChangeBtn = qs('#changeEditorSaveBtn');
    if (saveChangeBtn) saveChangeBtn.addEventListener('click', saveChangeEditor);
    var saveTargetBtn = qs('#targetSaveBtn');
    if (saveTargetBtn) saveTargetBtn.addEventListener('click', saveTarget);
    var saveDeltaBtn = qs('#deltaSaveBtn');
    if (saveDeltaBtn) saveDeltaBtn.addEventListener('click', saveDelta);
    var saveTaskBtn = qs('#taskSaveBtn');
    if (saveTaskBtn) saveTaskBtn.addEventListener('click', saveTask);
    var confirmBtn = qs('#specsConfirmBtn');
    if (confirmBtn) confirmBtn.addEventListener('click', confirmModalAction);
    var targetMode = qs('#targetModeSelect');
    if (targetMode) targetMode.addEventListener('change', updateTargetModeUi);
    var deltaOp = qs('#deltaFieldOp');
    if (deltaOp) deltaOp.addEventListener('change', updateDeltaOpUi);
    var addScenarioBtn = qs('#deltaAddScenarioBtn');
    if (addScenarioBtn) addScenarioBtn.addEventListener('click', function () { addScenarioRow(null); });
    var scenariosContainer = qs('#deltaScenarios');
    if (scenariosContainer) {
      scenariosContainer.addEventListener('click', function (event) {
        var remove = event.target && event.target.closest ? event.target.closest('.crm-specs-scenario-remove') : null;
        if (!remove) return;
        var row = remove.closest('.crm-specs-scenario-row');
        if (row && row.parentNode) row.parentNode.removeChild(row);
      });
    }

    var formBindings = [
      ['specEditorForm', saveSpecEditor],
      ['specImportForm', saveSpecImport],
      ['changeEditorForm', saveChangeEditor],
      ['targetForm', saveTarget],
      ['deltaForm', saveDelta],
      ['taskForm', saveTask]
    ];
    formBindings.forEach(function (binding) {
      var form = document.getElementById(binding[0]);
      if (!form) return;
      form.addEventListener('submit', function (event) {
        event.preventDefault();
        binding[1]();
      });
    });

    window.addEventListener('hashchange', applyRoute);

    var boot = function () {
      applyPermissions();
      loadProjects();
      loadOverview();
      applyRoute();
    };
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

  return {
    refresh: refresh,
    reload: applyRoute
  };
})();
