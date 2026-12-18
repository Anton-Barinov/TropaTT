/**
 * Agent experience workspace: search, inspect, record and rate structured
 * experience episodes stored by agents through MCP (no external dependencies).
 */
window.CRM = window.CRM || {};
window.CRM.experience = (function () {
  'use strict';

  var state = {
    page: 1,
    limit: 20,
    total: 0,
    filters: { query: '', context_type: '', outcome: '', tag: '' },
    overview: null,
    current: null,
    loadSeq: 0,
    confirmAction: null,
    feedbackBusy: false,
    saveBusy: false
  };
  var debounceTimer = 0;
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

  function expT(key, fallback, replacements) {
    var value;
    if (window.CRM && window.CRM.i18n && typeof window.CRM.i18n.t === 'function') {
      value = window.CRM.i18n.t('agent_experience.' + key, fallback || key);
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
      return Promise.reject(new Error(expT('error_generic', 'Операция не выполнена')));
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
      normalized = {
        code: (error && error.code) || '',
        message: (error && error.message) || fallback || '',
        fieldErrors: {},
        envelope: error && error.envelope ? error.envelope : null
      };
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
    return normalized.message || fallback || expT('error_generic', 'Операция не выполнена');
  }

  function notify(message, type) {
    var toast = dom.toast || (dom.toast = qs('#expToast'));
    if (!toast) return;
    var item = document.createElement('div');
    item.className = 'crm-experience-toast-item is-' + (type || 'info');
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
    if (isNaN(parsed.getTime())) parsed = new Date(raw);
    if (isNaN(parsed.getTime())) return raw;
    try {
      return parsed.toLocaleString(locale(), {
        day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit'
      });
    } catch (e) {
      return parsed.toISOString().slice(0, 16).replace('T', ' ');
    }
  }

  function truncate(text, max) {
    var value = String(text == null ? '' : text).replace(/\s+/g, ' ').trim();
    if (value.length <= max) return value;
    return value.slice(0, max - 1) + '…';
  }

  function outcomeLabel(outcome) {
    switch (String(outcome || '')) {
      case 'success': return expT('outcome_success', 'Успех');
      case 'failure': return expT('outcome_failure', 'Неудача');
      case 'partial': return expT('outcome_partial', 'Частично');
      case 'reverted': return expT('outcome_reverted', 'Откатили');
      default: return String(outcome || '');
    }
  }

  function applicabilityText(app) {
    var a = app && typeof app === 'object' ? app : {};
    var total = Number(a.total) || 0;
    if (total < 1) return expT('applicability_none', 'Оценок применимости пока нет');
    var parts = [
      expT('applicability_success', 'Помогло: {count}', { count: Number(a.success) || 0 }),
      expT('applicability_failure', 'Не помогло: {count}', { count: Number(a.failure) || 0 })
    ];
    if (a.success_rate !== null && a.success_rate !== undefined) {
      parts.push(expT('applicability_rate', 'Полезность: {rate}%', {
        rate: Math.round((Number(a.success_rate) || 0) * 100)
      }));
    }
    return parts.join(' · ');
  }

  function renderLoading() {
    dom.list.innerHTML = '<div class="crm-experience-loading"><i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i><span>'
      + esc(expT('loading_list', 'Загрузка эпизодов...')) + '</span></div>';
  }

  function renderEmpty(title, text, action) {
    dom.list.innerHTML = '<div class="crm-experience-empty"><strong>' + esc(title) + '</strong><p>' + esc(text) + '</p>'
      + (action ? '<button type="button" class="btn crm-btn-secondary btn-sm mt-2" data-exp-action="' + esc(action.action) + '">' + esc(action.label) + '</button>' : '')
      + '</div>';
  }

  function renderLoadError(error) {
    var message = formatError(error, expT('error_load_text', 'Проверьте соединение и попробуйте снова.'));
    dom.list.innerHTML = '<div class="crm-experience-empty"><strong>' + esc(expT('error_load_title', 'Не удалось загрузить опыт')) + '</strong>'
      + '<p>' + esc(message) + '</p>'
      + '<button type="button" class="btn crm-btn-secondary btn-sm mt-2" data-exp-action="retry">' + esc(expT('retry', 'Повторить')) + '</button></div>';
  }

  function updateOverview() {
    var overview = state.overview || {};
    var applications = overview.applications || {};
    var contexts = Array.isArray(overview.contexts) ? overview.contexts : [];
    setText(dom.statTotal, String(Number(overview.total) || 0));
    setText(dom.statApplied, String(Number(applications.total) || 0));
    setText(dom.statContexts, String(contexts.length));
    var rate = applications.success_rate;
    setText(dom.statSuccessRate, rate === null || rate === undefined
      ? '—'
      : expT('success_rate_value', '{rate}%', { rate: Math.round((Number(rate) || 0) * 100) }));

    var currentValue = dom.contextFilter ? dom.contextFilter.value : '';
    if (dom.contextFilter) {
      var seen = {};
      var options = ['<option value="">' + esc(expT('filter_context_all', 'Все контексты')) + '</option>'];
      contexts.forEach(function (item) {
        var value = String(item && item.context_type || '');
        if (!value || seen[value]) return;
        seen[value] = true;
        var count = Number(item.count) || 0;
        options.push('<option value="' + esc(value) + '">' + esc(value + ' (' + count + ')') + '</option>');
      });
      if (currentValue && !seen[currentValue]) {
        options.push('<option value="' + esc(currentValue) + '">' + esc(currentValue) + '</option>');
      }
      dom.contextFilter.innerHTML = options.join('');
      dom.contextFilter.value = currentValue;
    }
    if (dom.contextHints) {
      var known = { general: true, backend: true, frontend: true, mysql: true, mcp: true, testing: true, security: true, architecture: true };
      var hints = Object.keys(known);
      contexts.forEach(function (item) {
        var value = String(item && item.context_type || '');
        if (value && !known[value]) {
          known[value] = true;
          hints.push(value);
        }
      });
      dom.contextHints.innerHTML = hints.map(function (value) {
        return '<option value="' + esc(value) + '"></option>';
      }).join('');
    }
  }

  function setText(el, text) {
    if (el) el.textContent = text;
  }

  function loadOverview() {
    return request('api/v1/agent-experience/overview', { noCache: true })
      .then(function (envelope) {
        var data = envelope && envelope.data ? envelope.data : {};
        state.overview = data.overview && typeof data.overview === 'object' ? data.overview : {};
        updateOverview();
      })
      .catch(function () {
        return null;
      });
  }

  function renderPagination() {
    var total = Number(state.total) || 0;
    var pages = Math.max(1, Math.ceil(total / state.limit));
    if (state.page > pages) state.page = pages;
    if (dom.pagination) dom.pagination.classList.toggle('d-none', total <= 0);
    if (dom.pageInfo) {
      dom.pageInfo.textContent = expT('page_info', 'Страница {page} из {pages} · всего {total}', {
        page: state.page, pages: pages, total: total
      });
    }
    if (dom.prevBtn) dom.prevBtn.disabled = state.page <= 1;
    if (dom.nextBtn) dom.nextBtn.disabled = state.page >= pages;
  }

  function episodeCardHtml(item) {
    var ep = item && typeof item === 'object' ? item : {};
    var tags = Array.isArray(ep.tags) ? ep.tags : [];
    var tagChips = tags.slice(0, 6).map(function (tag) {
      return '<span class="crm-experience-chip">' + esc(tag) + '</span>';
    }).join('');
    if (tags.length > 6) tagChips += '<span class="crm-experience-chip">+' + (tags.length - 6) + '</span>';
    var outcome = String(ep.outcome || 'success');
    var context = String(ep.context_type || 'general');
    var transferKey = ep.transfer_key ? '<span class="crm-experience-chip crm-experience-chip--key">' + esc(ep.transfer_key) + '</span>' : '';
    return '<article class="crm-experience-card" data-episode-id="' + esc(ep.public_id) + '">'
      + '<button type="button" class="crm-experience-card-main" data-exp-action="open" data-id="' + esc(ep.public_id) + '">'
      + '<span class="crm-experience-card-top">'
      + '<span class="crm-experience-badge is-' + esc(outcome) + '">' + esc(outcomeLabel(outcome)) + '</span>'
      + '<span class="crm-experience-chip">' + esc(context) + '</span>'
      + (transferKey ? transferKey : '')
      + '<span class="crm-experience-confidence" title="' + esc(expT('confidence_label', 'Уверенность')) + '">★ ' + esc(Number(ep.confidence) || 3) + '</span>'
      + '<span class="crm-experience-card-date">' + esc(expT('updated_at', 'Обновлено')) + ': ' + esc(formatDate(ep.updated_at)) + '</span>'
      + '</span>'
      + '<strong class="crm-experience-lesson">' + esc(truncate(ep.lesson, 320)) + '</strong>'
      + (ep.situation ? '<span class="crm-experience-situation">' + esc(truncate(ep.situation, 220)) + '</span>' : '')
      + (tagChips ? '<span class="crm-experience-chips">' + tagChips + '</span>' : '')
      + '<span class="crm-experience-card-meta">'
      + '<span>' + esc(applicabilityText(ep.applicability)) + '</span>'
      + '</span>'
      + '</button>'
      + '<div class="crm-experience-card-actions">'
      + '<button type="button" class="btn crm-btn-ghost btn-sm" data-exp-action="edit" data-id="' + esc(ep.public_id) + '" title="' + esc(expT('edit', 'Редактировать')) + '" aria-label="' + esc(expT('edit', 'Редактировать')) + '"><i class="fa-solid fa-pen" aria-hidden="true"></i></button>'
      + '<button type="button" class="btn crm-btn-ghost btn-sm text-danger" data-exp-action="delete" data-id="' + esc(ep.public_id) + '" title="' + esc(expT('delete', 'Удалить')) + '" aria-label="' + esc(expT('delete', 'Удалить')) + '"><i class="fa-solid fa-trash-can" aria-hidden="true"></i></button>'
      + '</div>'
      + '</article>';
  }

  function renderList(items) {
    if (!items || !items.length) {
      renderEmpty(
        expT('empty_title', 'Эпизодов опыта пока нет'),
        expT('empty_text', 'Агенты записывают сюда структурированные уроки через MCP-инструмент crm_agent_experience. Можно также добавить эпизод вручную.'),
        { action: 'new', label: expT('btn_new', 'Добавить эпизод') }
      );
      return;
    }
    dom.list.innerHTML = items.map(episodeCardHtml).join('');
  }

  function loadList() {
    var seq = ++state.loadSeq;
    renderLoading();
    if (dom.pagination) dom.pagination.classList.add('d-none');
    var query = { page: state.page, limit: state.limit };
    Object.keys(state.filters).forEach(function (key) {
      if (state.filters[key]) query[key] = state.filters[key];
    });
    return request('api/v1/agent-experience', { query: query, noCache: true })
      .then(function (envelope) {
        if (seq !== state.loadSeq) return;
        var data = envelope && envelope.data ? envelope.data : {};
        state.total = Number(data.total) || 0;
        state.page = Number(data.page) || state.page;
        renderList(Array.isArray(data.items) ? data.items : []);
        renderPagination();
      })
      .catch(function (error) {
        if (seq !== state.loadSeq) return;
        renderLoadError(error);
        if (dom.pagination) dom.pagination.classList.add('d-none');
      });
  }

  function queueFilterChange() {
    window.clearTimeout(debounceTimer);
    debounceTimer = window.setTimeout(function () {
      state.filters.query = dom.searchInput ? dom.searchInput.value.trim() : '';
      state.filters.tag = dom.tagFilter ? dom.tagFilter.value.trim() : '';
      state.page = 1;
      loadList();
    }, 300);
  }

  function resetFilters() {
    state.filters = { query: '', context_type: '', outcome: '', tag: '' };
    state.page = 1;
    if (dom.searchInput) dom.searchInput.value = '';
    if (dom.contextFilter) dom.contextFilter.value = '';
    if (dom.outcomeFilter) dom.outcomeFilter.value = '';
    if (dom.tagFilter) dom.tagFilter.value = '';
    loadList();
  }

  function detailField(label, value) {
    if (value === null || value === undefined || value === '') return '';
    return '<div class="crm-experience-detail-field"><dt>' + esc(label) + '</dt><dd>' + esc(value) + '</dd></div>';
  }

  function renderDetail(ep) {
    if (!ep) return;
    state.current = ep;
    var tags = Array.isArray(ep.tags) ? ep.tags : [];
    var app = ep.applicability && typeof ep.applicability === 'object' ? ep.applicability : {};
    var outcome = String(ep.outcome || 'success');
    var html = '';
    html += '<div class="crm-experience-detail-head">'
      + '<span class="crm-experience-badge is-' + esc(outcome) + '">' + esc(outcomeLabel(outcome)) + '</span>'
      + '<span class="crm-experience-chip">' + esc(String(ep.context_type || 'general')) + '</span>'
      + (ep.transfer_key ? '<span class="crm-experience-chip crm-experience-chip--key">' + esc(ep.transfer_key) + '</span>' : '')
      + '<span class="crm-experience-confidence">★ ' + esc(Number(ep.confidence) || 3) + '</span>'
      + '</div>';
    html += '<div class="crm-experience-detail-lesson"><span class="crm-experience-field-label">' + esc(expT('lesson_label', 'Вывод / урок')) + '</span><p>' + esc(ep.lesson || '') + '</p></div>';
    if (ep.public_id) {
      var api = window.CRM && window.CRM.api;
      var canPropose = Boolean(api && typeof api.hasAnyPermission === 'function'
        && api.hasAnyPermission(['project.manage', 'project.view']));
      if (canPropose) {
        html += '<div class="crm-experience-promote mb-3"><a class="btn crm-btn-secondary btn-sm" href="index.php?route=project-lessons&source='
          + encodeURIComponent(ep.public_id) + '"><i class="fa-solid fa-graduation-cap" aria-hidden="true"></i> '
          + esc(expT('promote_to_project_lesson', 'Предложить как урок проекта')) + '</a></div>';
      }
    }
    html += '<dl class="crm-experience-detail-grid">';
    html += detailField(expT('situation_label', 'Ситуация / контекст'), ep.situation);
    html += detailField(expT('action_taken_label', 'Что было сделано'), ep.action_taken);
    html += detailField(expT('expected_result_label', 'Ожидаемый результат'), ep.expected_result);
    html += detailField(expT('actual_result_label', 'Фактический результат'), ep.actual_result);
    html += '</dl>';
    if (tags.length) {
      html += '<div class="crm-experience-chips crm-experience-detail-tags">' + tags.map(function (tag) {
        return '<span class="crm-experience-chip">' + esc(tag) + '</span>';
      }).join('') + '</div>';
    }
    if (ep.project_public_id || ep.task_public_id) {
      html += '<div class="crm-experience-links">';
      if (ep.project_public_id) {
        html += '<a href="index.php?route=project-detail&project_public_id=' + encodeURIComponent(ep.project_public_id) + '">' + esc(expT('linked_project', 'Проект')) + ': ' + esc(ep.project_public_id) + '</a>';
      }
      if (ep.task_public_id) {
        html += '<a href="index.php?route=task-detail&task_public_id=' + encodeURIComponent(ep.task_public_id) + '">' + esc(expT('linked_task', 'Задача')) + ': ' + esc(ep.task_public_id) + '</a>';
      }
      html += '</div>';
    }
    html += '<section class="crm-experience-applicability">'
      + '<h3 class="crm-experience-detail-subtitle">' + esc(expT('applicability_label', 'Применимость')) + '</h3>'
      + '<p class="mb-2">' + esc(applicabilityText(app)) + '</p>'
      + (app.last_feedback_at
        ? '<p class="crm-experience-last-feedback"><span class="text-muted">' + esc(expT('last_feedback_label', 'Последний отзыв')) + ':</span> '
          + esc(formatDate(app.last_feedback_at))
          + (app.last_feedback_note ? ' — ' + esc(app.last_feedback_note) : '') + '</p>'
        : '')
      + '<label class="form-label small" for="expFeedbackNote">' + esc(expT('feedback_note_label', 'Заметка о применимости')) + '</label>'
      + '<textarea id="expFeedbackNote" class="form-control form-control-sm mb-2" rows="2" maxlength="500" placeholder="' + esc(expT('feedback_note_placeholder', 'Коротко: почему урок применим или нет в этой задаче')) + '"></textarea>'
      + '<div class="crm-experience-feedback-actions">'
      + '<button type="button" class="btn crm-btn-primary btn-sm" data-exp-action="feedback" data-applied="1"><i class="fa-solid fa-thumbs-up" aria-hidden="true"></i> ' + esc(expT('feedback_helpful', 'Помогло')) + '</button>'
      + '<button type="button" class="btn crm-btn-secondary btn-sm" data-exp-action="feedback" data-applied="0"><i class="fa-solid fa-thumbs-down" aria-hidden="true"></i> ' + esc(expT('feedback_not_helpful', 'Не помогло')) + '</button>'
      + '</div>'
      + '</section>';
    html += '<dl class="crm-experience-detail-meta">';
    html += detailField(expT('created_at', 'Создано'), formatDate(ep.created_at));
    html += detailField(expT('updated_at', 'Обновлено'), formatDate(ep.updated_at));
    html += detailField(expT('row_version_label', 'Версия записи'), String(Number(ep.row_version) || 1));
    html += '</dl>';
    dom.detailBody.innerHTML = html;
  }

  function openDetail(id) {
    state.current = null;
    dom.detailBody.innerHTML = '<div class="crm-experience-loading"><i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i><span>' + esc(expT('loading', 'Загрузка...')) + '</span></div>';
    showModal('expDetailModal');
    request('api/v1/agent-experience/' + encodeURIComponent(id), { noCache: true })
      .then(function (envelope) {
        var data = envelope && envelope.data ? envelope.data : {};
        if (!data.episode) {
          notify(expT('error_load_title', 'Не удалось загрузить опыт'), 'error');
          hideModal('expDetailModal');
          return;
        }
        renderDetail(data.episode);
      })
      .catch(function (error) {
        var message = formatError(error, expT('error_load_text', 'Проверьте соединение и попробуйте снова.'));
        dom.detailBody.innerHTML = '<div class="crm-experience-empty"><strong>' + esc(expT('error_load_title', 'Не удалось загрузить опыт')) + '</strong><p>' + esc(message) + '</p></div>';
      });
  }

  function fillEditor(ep) {
    var form = dom.editorForm;
    if (!form) return;
    var episode = ep && typeof ep === 'object' ? ep : {};
    form.elements.public_id.value = episode.public_id || '';
    form.elements.row_version.value = episode.row_version ? String(episode.row_version) : '';
    form.elements.context_type.value = episode.context_type || 'general';
    form.elements.transfer_key.value = episode.transfer_key || '';
    form.elements.outcome.value = episode.outcome || 'success';
    form.elements.confidence.value = String(Number(episode.confidence) || 3);
    form.elements.situation.value = episode.situation || '';
    form.elements.action_taken.value = episode.action_taken || '';
    form.elements.expected_result.value = episode.expected_result || '';
    form.elements.actual_result.value = episode.actual_result || '';
    form.elements.lesson.value = episode.lesson || '';
    form.elements.tags.value = Array.isArray(episode.tags) ? episode.tags.join(', ') : '';
    form.elements.project_public_id.value = episode.project_public_id || '';
    form.elements.task_public_id.value = episode.task_public_id || '';
    setText(dom.editorTitle, episode.public_id
      ? expT('edit_title', 'Редактировать эпизод')
      : expT('new_title', 'Новый эпизод опыта'));
  }

  function openCreate() {
    fillEditor(null);
    showModal('expEditorModal');
  }

  function openEdit(id) {
    if (state.current && state.current.public_id === id) {
      fillEditor(state.current);
      hideModal('expDetailModal');
      window.setTimeout(function () { showModal('expEditorModal'); }, 180);
      return;
    }
    request('api/v1/agent-experience/' + encodeURIComponent(id), { noCache: true })
      .then(function (envelope) {
        var data = envelope && envelope.data ? envelope.data : {};
        if (!data.episode) {
          notify(expT('error_load_title', 'Не удалось загрузить опыт'), 'error');
          return;
        }
        fillEditor(data.episode);
        showModal('expEditorModal');
      })
      .catch(function (error) {
        notify(formatError(error, expT('error_load_text', 'Проверьте соединение и попробуйте снова.')), 'error');
      });
  }

  function saveEditor() {
    if (state.saveBusy) return;
    var form = dom.editorForm;
    if (!form) return;
    var situation = String(form.elements.situation.value || '').trim();
    var actionTaken = String(form.elements.action_taken.value || '').trim();
    var lesson = String(form.elements.lesson.value || '').trim();
    if (!situation) { notify(expT('validation_situation', 'Опишите ситуацию или контекст.'), 'error'); return; }
    if (!actionTaken) { notify(expT('validation_action', 'Опишите выполненное действие.'), 'error'); return; }
    if (!lesson) { notify(expT('validation_lesson', 'Сформулируйте вывод или урок.'), 'error'); return; }

    var publicId = String(form.elements.public_id.value || '').trim();
    var tags = String(form.elements.tags.value || '').split(',').map(function (tag) {
      return tag.trim();
    }).filter(function (tag, index, list) {
      return tag !== '' && list.indexOf(tag) === index;
    });
    var payload = {
      context_type: String(form.elements.context_type.value || '').trim() || 'general',
      transfer_key: String(form.elements.transfer_key.value || '').trim(),
      outcome: String(form.elements.outcome.value || 'success'),
      confidence: Number(form.elements.confidence.value) || 3,
      situation: situation,
      action_taken: actionTaken,
      expected_result: String(form.elements.expected_result.value || '').trim(),
      actual_result: String(form.elements.actual_result.value || '').trim(),
      lesson: lesson,
      tags: tags,
      project_public_id: String(form.elements.project_public_id.value || '').trim(),
      task_public_id: String(form.elements.task_public_id.value || '').trim()
    };
    var isEdit = publicId !== '';
    if (isEdit) {
      payload.row_version = Number(form.elements.row_version.value) || 1;
    }
    var saveBtn = qs('#expEditorSaveBtn');
    state.saveBusy = true;
    busy(saveBtn, true);
    request(isEdit ? 'api/v1/agent-experience/' + encodeURIComponent(publicId) : 'api/v1/agent-experience', {
      method: isEdit ? 'PATCH' : 'POST',
      body: payload
    })
      .then(function (envelope) {
        var data = envelope && envelope.data ? envelope.data : {};
        notify(expT(isEdit ? 'saved_updated' : 'saved_created', isEdit ? 'Эпизод опыта обновлён' : 'Эпизод опыта записан'), 'success');
        hideModal('expEditorModal');
        if (isEdit && state.current && state.current.public_id === publicId && data.episode) {
          state.current = data.episode;
        }
        return Promise.all([loadOverview(), loadList()]);
      })
      .catch(function (error) {
        notify(formatError(error, expT('error_save', 'Не удалось сохранить эпизод')), 'error');
      })
      .then(function () {
        state.saveBusy = false;
        busy(saveBtn, false);
      });
  }

  function deleteEpisode(id) {
    var episode = state.current && state.current.public_id === id ? state.current : null;
    openConfirm({
      title: expT('delete_confirm_title', 'Удалить эпизод опыта?'),
      body: expT('delete_confirm_body', 'Эпизод будет удалён без возможности восстановления.'),
      confirmLabel: expT('confirm_delete_btn', 'Удалить'),
      onConfirm: function () {
        return request('api/v1/agent-experience/' + encodeURIComponent(id), { method: 'DELETE' })
          .then(function () {
            notify(expT('saved_deleted', 'Эпизод опыта удалён'), 'success');
            if (episode) {
              state.current = null;
              hideModal('expDetailModal');
            }
            return Promise.all([loadOverview(), loadList()]);
          })
          .catch(function (error) {
            notify(formatError(error, expT('error_delete', 'Не удалось удалить эпизод')), 'error');
          });
      }
    });
  }

  function sendFeedback(applied) {
    var ep = state.current;
    if (!ep || state.feedbackBusy) return;
    var noteEl = qs('#expFeedbackNote');
    var note = noteEl ? String(noteEl.value || '').trim() : '';
    state.feedbackBusy = true;
    var buttons = Array.prototype.slice.call(dom.detailBody.querySelectorAll('[data-exp-action="feedback"]'));
    buttons.forEach(function (btn) { btn.disabled = true; });
    request('api/v1/agent-experience/' + encodeURIComponent(ep.public_id) + '/feedback', {
      method: 'POST',
      body: { row_version: Number(ep.row_version) || 1, applied: !!applied, note: note }
    })
      .then(function (envelope) {
        var data = envelope && envelope.data ? envelope.data : {};
        if (data.episode) {
          renderDetail(data.episode);
        }
        notify(expT('feedback_saved', 'Оценка применимости сохранена'), 'success');
        return Promise.all([loadOverview(), loadList()]);
      })
      .catch(function (error) {
        notify(formatError(error, expT('error_feedback', 'Не удалось сохранить оценку')), 'error');
      })
      .then(function () {
        state.feedbackBusy = false;
        buttons.forEach(function (btn) { btn.disabled = false; });
      });
  }

  function openConfirm(options) {
    var opts = options || {};
    var title = document.getElementById('expConfirmTitle');
    var body = document.getElementById('expConfirmBody');
    var btn = document.getElementById('expConfirmBtn');
    if (title) title.textContent = opts.title || expT('delete_confirm_title', 'Удалить эпизод опыта?');
    if (body) body.textContent = opts.body || '';
    if (btn) btn.textContent = opts.confirmLabel || expT('confirm_delete_btn', 'Удалить');
    state.confirmAction = typeof opts.onConfirm === 'function' ? opts.onConfirm : null;
    showModal('expConfirmModal');
  }

  function confirmModalAction() {
    var action = state.confirmAction;
    if (!action) return;
    var btn = document.getElementById('expConfirmBtn');
    busy(btn, true);
    Promise.resolve()
      .then(function () { return action(); })
      .catch(function () {})
      .then(function () {
        busy(btn, false);
        state.confirmAction = null;
        hideModal('expConfirmModal');
      });
  }

  function handleListClick(event) {
    var trigger = event.target && event.target.closest ? event.target.closest('[data-exp-action]') : null;
    if (!trigger) return;
    var action = trigger.getAttribute('data-exp-action');
    var id = trigger.getAttribute('data-id') || '';
    if (action === 'open' && id) openDetail(id);
    else if (action === 'edit' && id) openEdit(id);
    else if (action === 'delete' && id) deleteEpisode(id);
    else if (action === 'new') openCreate();
    else if (action === 'retry') {
      loadOverview();
      loadList();
    }
  }

  function handleDetailClick(event) {
    var trigger = event.target && event.target.closest ? event.target.closest('[data-exp-action="feedback"]') : null;
    if (!trigger) return;
    sendFeedback(trigger.getAttribute('data-applied') === '1');
  }

  function init() {
    dom = {
      list: document.getElementById('expList'),
      toast: document.getElementById('expToast'),
      searchInput: document.getElementById('expSearchInput'),
      contextFilter: document.getElementById('expContextFilter'),
      outcomeFilter: document.getElementById('expOutcomeFilter'),
      tagFilter: document.getElementById('expTagFilter'),
      pagination: document.getElementById('expPagination'),
      pageInfo: document.getElementById('expPageInfo'),
      prevBtn: document.getElementById('expPrevBtn'),
      nextBtn: document.getElementById('expNextBtn'),
      statTotal: document.getElementById('expStatTotal'),
      statSuccessRate: document.getElementById('expStatSuccessRate'),
      statApplied: document.getElementById('expStatApplied'),
      statContexts: document.getElementById('expStatContexts'),
      editorForm: document.getElementById('expEditorForm'),
      editorTitle: document.getElementById('expEditorTitle'),
      detailBody: document.getElementById('expDetailBody'),
      contextHints: document.getElementById('expContextHints')
    };
    if (!dom.list) return;

    var refreshBtn = qs('#expRefreshBtn');
    if (refreshBtn) refreshBtn.addEventListener('click', function () {
      loadOverview();
      loadList();
    });
    var newBtn = qs('#expNewBtn');
    if (newBtn) newBtn.addEventListener('click', openCreate);
    var resetBtn = qs('#expResetFiltersBtn');
    if (resetBtn) resetBtn.addEventListener('click', resetFilters);
    if (dom.searchInput) dom.searchInput.addEventListener('input', queueFilterChange);
    if (dom.tagFilter) dom.tagFilter.addEventListener('input', queueFilterChange);
    if (dom.contextFilter) dom.contextFilter.addEventListener('change', function () {
      state.filters.context_type = dom.contextFilter.value;
      state.page = 1;
      loadList();
    });
    if (dom.outcomeFilter) dom.outcomeFilter.addEventListener('change', function () {
      state.filters.outcome = dom.outcomeFilter.value;
      state.page = 1;
      loadList();
    });
    if (dom.prevBtn) dom.prevBtn.addEventListener('click', function () {
      if (state.page > 1) {
        state.page -= 1;
        loadList();
      }
    });
    if (dom.nextBtn) dom.nextBtn.addEventListener('click', function () {
      var pages = Math.max(1, Math.ceil((Number(state.total) || 0) / state.limit));
      if (state.page < pages) {
        state.page += 1;
        loadList();
      }
    });
    dom.list.addEventListener('click', handleListClick);
    if (dom.detailBody) dom.detailBody.addEventListener('click', handleDetailClick);

    var saveBtn = qs('#expEditorSaveBtn');
    if (saveBtn) saveBtn.addEventListener('click', saveEditor);
    if (dom.editorForm) dom.editorForm.addEventListener('submit', function (event) {
      event.preventDefault();
      saveEditor();
    });
    var detailEditBtn = qs('#expDetailEditBtn');
    if (detailEditBtn) detailEditBtn.addEventListener('click', function () {
      if (state.current && state.current.public_id) openEdit(state.current.public_id);
    });
    var detailDeleteBtn = qs('#expDetailDeleteBtn');
    if (detailDeleteBtn) detailDeleteBtn.addEventListener('click', function () {
      if (state.current && state.current.public_id) deleteEpisode(state.current.public_id);
    });
    var confirmBtn = qs('#expConfirmBtn');
    if (confirmBtn) confirmBtn.addEventListener('click', confirmModalAction);

    var boot = function () {
      loadOverview();
      loadList();
      var episodeId = '';
      try {
        episodeId = String(new URLSearchParams(window.location.search).get('episode') || '');
      } catch (e) {}
      if (/^exp_[A-Za-z0-9]{1,60}$/.test(episodeId)) {
        window.setTimeout(function () { openDetail(episodeId); }, 0);
      }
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

  return { refresh: function () { loadOverview(); loadList(); } };
})();
