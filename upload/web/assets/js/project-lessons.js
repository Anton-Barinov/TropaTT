/**
 * Team project lessons workspace: project-scoped lessons with proposal
 * moderation. Uses only the internal REST API and bootstrap modals.
 */
window.CRM = window.CRM || {};
window.CRM.projectLessons = (function () {
  'use strict';

  var state = {
    projects: [],
    projectId: '',
    page: 1,
    limit: 20,
    total: 0,
    canModerate: false,
    filters: { status: 'approved', query: '', tag: '' },
    items: [],
    current: null,
    loadSeq: 0,
    saveBusy: false,
    reviewBusy: false,
    confirmAction: null,
    sourceOpened: false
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

  function plT(key, fallback, replacements) {
    var value;
    if (window.CRM && window.CRM.i18n && typeof window.CRM.i18n.t === 'function') {
      value = window.CRM.i18n.t('project_lessons.' + key, fallback || key);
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
      return Promise.reject(new Error(plT('error_generic', 'Операция не выполнена')));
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
      normalized = { message: (error && error.message) || fallback || plT('error_generic', 'Операция не выполнена') };
    }
    if (window.CRM && window.CRM.api && typeof window.CRM.api.formatErrorMessage === 'function') {
      try {
        return window.CRM.api.formatErrorMessage(normalized, { withRequestId: false });
      } catch (e) {}
    }
    return normalized.message || fallback || plT('error_generic', 'Операция не выполнена');
  }

  function notify(message, type) {
    var toast = dom.toast || (dom.toast = qs('#plToast'));
    if (!toast) return;
    var item = document.createElement('div');
    item.className = 'crm-lessons-toast-item is-' + (type || 'info');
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

  function formatDate(value) {
    if (!value) return '—';
    var raw = String(value).trim();
    var parsed = new Date(raw.indexOf('T') > -1 ? raw : raw.replace(' ', 'T') + 'Z');
    if (isNaN(parsed.getTime())) parsed = new Date(raw);
    if (isNaN(parsed.getTime())) return raw;
    try {
      var locale = window.CRM && window.CRM.i18n && typeof window.CRM.i18n.safeIntlLocale === 'function'
        ? window.CRM.i18n.safeIntlLocale((window.CRM.locale || ''), 'ru-RU')
        : undefined;
      return parsed.toLocaleString(locale, {
        day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit'
      });
    } catch (e) {
      return raw;
    }
  }

  function truncate(text, max) {
    var value = String(text == null ? '' : text);
    if (value.length <= max) return value;
    return value.slice(0, Math.max(0, max - 1)) + '…';
  }

  function statusLabel(status) {
    if (status === 'approved') return plT('status_approved', 'Одобренные');
    if (status === 'rejected') return plT('status_rejected', 'Отклонённые');
    return plT('status_pending', 'На модерации');
  }

  function statusBadge(status) {
    var normalized = String(status || 'pending');
    return '<span class="crm-lessons-status is-' + esc(normalized) + '">' + esc(statusLabel(normalized)) + '</span>';
  }

  function renderLoading() {
    if (!dom.list) return;
    dom.list.innerHTML = '<div class="crm-lessons-loading"><i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i><span>'
      + esc(plT('loading_list', 'Загрузка уроков...')) + '</span></div>';
  }

  function renderEmpty(title, text, action) {
    if (!dom.list) return;
    var html = '<div class="crm-lessons-empty"><strong>' + esc(title) + '</strong><p>' + esc(text) + '</p>';
    if (action) {
      html += '<button type="button" class="btn crm-btn-secondary btn-sm mt-2" data-pl-action="' + esc(action.action) + '">'
        + esc(action.label) + '</button>';
    }
    html += '</div>';
    dom.list.innerHTML = html;
  }

  function renderLoadError(error) {
    var message = formatError(error, plT('error_load_text', 'Проверьте соединение и попробуйте снова.'));
    renderEmpty(plT('error_load_title', 'Не удалось загрузить уроки'), message, { action: 'retry', label: plT('retry', 'Повторить') });
    if (dom.pagination) dom.pagination.classList.add('d-none');
  }

  function renderPagination() {
    var total = Number(state.total) || 0;
    var pages = Math.max(1, Math.ceil(total / state.limit));
    if (state.page > pages) state.page = pages;
    if (dom.pagination) dom.pagination.classList.toggle('d-none', total <= 0);
    if (dom.pageInfo) {
      dom.pageInfo.textContent = plT('page_info', 'Страница {page} из {pages} · всего {total}', {
        page: state.page, pages: pages, total: total
      });
    }
    if (dom.prevBtn) dom.prevBtn.disabled = state.page <= 1;
    if (dom.nextBtn) dom.nextBtn.disabled = state.page >= pages;
  }

  function lessonCardHtml(lesson) {
    var item = lesson && typeof lesson === 'object' ? lesson : {};
    var perms = item.permissions && typeof item.permissions === 'object' ? item.permissions : {};
    var tags = Array.isArray(item.tags) ? item.tags : [];
    var tagChips = tags.slice(0, 6).map(function (tag) {
      return '<span class="crm-lessons-chip">' + esc(tag) + '</span>';
    }).join('');
    if (tags.length > 6) tagChips += '<span class="crm-lessons-chip">+' + (tags.length - 6) + '</span>';
    var actions = '';
    if (perms.can_review) {
      actions += '<button type="button" class="btn crm-btn-primary btn-sm" data-pl-action="approve" data-id="' + esc(item.public_id) + '" title="' + esc(plT('approve', 'Одобрить')) + '" aria-label="' + esc(plT('approve', 'Одобрить')) + '"><i class="fa-solid fa-check" aria-hidden="true"></i></button>';
      actions += '<button type="button" class="btn crm-btn-secondary btn-sm" data-pl-action="reject" data-id="' + esc(item.public_id) + '" title="' + esc(plT('reject', 'Отклонить')) + '" aria-label="' + esc(plT('reject', 'Отклонить')) + '"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>';
    }
    if (perms.can_edit) {
      actions += '<button type="button" class="btn crm-btn-ghost btn-sm" data-pl-action="edit" data-id="' + esc(item.public_id) + '" title="' + esc(plT('edit', 'Редактировать')) + '" aria-label="' + esc(plT('edit', 'Редактировать')) + '"><i class="fa-solid fa-pen" aria-hidden="true"></i></button>';
    }
    if (perms.can_delete) {
      actions += '<button type="button" class="btn crm-btn-ghost btn-sm text-danger" data-pl-action="delete" data-id="' + esc(item.public_id) + '" title="' + esc(plT('delete', 'Удалить')) + '" aria-label="' + esc(plT('delete', 'Удалить')) + '"><i class="fa-solid fa-trash-can" aria-hidden="true"></i></button>';
    }
    return '<article class="crm-lessons-card' + (item.status === 'approved' ? '' : ' is-' + esc(item.status || 'pending')) + '" data-lesson-id="' + esc(item.public_id) + '">'
      + '<button type="button" class="crm-lessons-card-main" data-pl-action="open" data-id="' + esc(item.public_id) + '">'
      + '<span class="crm-lessons-card-top">'
      + statusBadge(item.status)
      + '<span class="crm-lessons-card-date">' + esc(plT('updated_at', 'Обновлено')) + ': ' + esc(formatDate(item.updated_at)) + '</span>'
      + '</span>'
      + '<strong class="crm-lessons-card-title">' + esc(item.title || '') + '</strong>'
      + (item.situation ? '<span class="crm-lessons-card-situation">' + esc(truncate(item.situation, 220)) + '</span>' : '')
      + '<span class="crm-lessons-card-excerpt">' + esc(truncate(item.lesson, 320)) + '</span>'
      + (tagChips || item.transfer_key
        ? '<span class="crm-lessons-card-meta">'
          + (item.transfer_key ? '<span class="crm-lessons-chip crm-lessons-chip--key">' + esc(item.transfer_key) + '</span>' : '')
          + tagChips
          + '</span>'
        : '')
      + '<span class="crm-lessons-card-meta crm-lessons-card-author">'
      + esc(plT('author', 'Автор')) + ': ' + esc(item.proposed_by_name || item.proposed_by_user_public_id || '—')
      + '</span>'
      + '</button>'
      + (actions ? '<div class="crm-lessons-card-actions">' + actions + '</div>' : '')
      + '</article>';
  }

  function renderList(items) {
    if (!state.projectId) {
      renderEmpty(
        plT('no_project_title', 'Нет доступного проекта'),
        plT('no_project_text', 'Выберите проект, чтобы просматривать и предлагать командные уроки.')
      );
      return;
    }
    if (!items || !items.length) {
      renderEmpty(
        plT('empty_title', 'Уроков пока нет'),
        plT('empty_text', 'Одобренных уроков в этом проекте пока нет. Предложите первый урок — после модерации он появится у всей команды.'),
        { action: 'new', label: plT('btn_new', 'Предложить урок') }
      );
      return;
    }
    dom.list.innerHTML = items.map(lessonCardHtml).join('');
  }

  function loadLessons() {
    var seq = ++state.loadSeq;
    if (!state.projectId) {
      state.items = [];
      state.total = 0;
      renderList([]);
      renderPagination();
      return Promise.resolve();
    }
    renderLoading();
    if (dom.pagination) dom.pagination.classList.add('d-none');
    var query = { page: state.page, limit: state.limit, status: state.filters.status };
    if (state.filters.query) query.query = state.filters.query;
    if (state.filters.tag) query.tag = state.filters.tag;
    return request('api/v1/projects/' + encodeURIComponent(state.projectId) + '/lessons', { query: query, noCache: true })
      .then(function (envelope) {
        if (seq !== state.loadSeq) return;
        var data = envelope && envelope.data ? envelope.data : {};
        state.items = Array.isArray(data.items) ? data.items : [];
        state.total = Number(data.total) || 0;
        state.page = Number(data.page) || state.page;
        state.canModerate = !!data.can_moderate;
        renderList(state.items);
        renderPagination();
      })
      .catch(function (error) {
        if (seq !== state.loadSeq) return;
        state.items = [];
        renderLoadError(error);
      });
  }

  function populateProjectSelect() {
    if (!dom.projectSelect) return;
    var html = '';
    state.projects.forEach(function (project) {
      var id = String(project.public_id || '');
      if (!id) return;
      html += '<option value="' + esc(id) + '">' + esc(project.title || id) + '</option>';
    });
    dom.projectSelect.innerHTML = html;
    if (state.projectId) dom.projectSelect.value = state.projectId;
  }

  function loadProjects() {
    if (dom.projectSelect) {
      dom.projectSelect.disabled = true;
    }
    return request('api/v1/projects', { query: { limit: 100 }, noCache: true })
      .then(function (envelope) {
        var data = envelope && envelope.data ? envelope.data : {};
        state.projects = Array.isArray(data.items) ? data.items : [];
        var fromUrl = '';
        try {
          fromUrl = String(new URLSearchParams(window.location.search).get('project') || '');
        } catch (e) {}
        var known = state.projects.some(function (project) { return String(project.public_id) === fromUrl; });
        if (known) {
          state.projectId = fromUrl;
        } else if (!state.projectId || !state.projects.some(function (project) { return String(project.public_id) === state.projectId; })) {
          state.projectId = state.projects.length ? String(state.projects[0].public_id || '') : '';
        }
        populateProjectSelect();
        if (dom.projectSelect) dom.projectSelect.disabled = state.projects.length === 0;
        return loadLessons().then(function () {
          var sourceId = '';
          try {
            sourceId = String(new URLSearchParams(window.location.search).get('source') || '');
          } catch (e) {}
          if (!state.sourceOpened && /^exp_[A-Za-z0-9]{1,60}$/.test(sourceId)) {
            state.sourceOpened = true;
            openSourceProposal(sourceId);
          }
        });
      })
      .catch(function (error) {
        state.projects = [];
        state.projectId = '';
        populateProjectSelect();
        if (dom.projectSelect) dom.projectSelect.disabled = true;
        renderLoadError(error);
        return null;
      });
  }

  function syncUrl() {
    try {
      var url = new URL(window.location.href);
      if (state.projectId) url.searchParams.set('project', state.projectId);
      else url.searchParams.delete('project');
      window.history.replaceState(null, '', url.toString());
    } catch (e) {}
  }

  function handleProjectChange() {
    if (!dom.projectSelect) return;
    state.projectId = String(dom.projectSelect.value || '');
    state.page = 1;
    syncUrl();
    loadLessons();
  }

  function queueFilterChange() {
    window.clearTimeout(debounceTimer);
    debounceTimer = window.setTimeout(function () {
      state.filters.query = dom.searchInput ? dom.searchInput.value.trim() : '';
      state.filters.tag = dom.tagFilter ? dom.tagFilter.value.trim() : '';
      state.page = 1;
      loadLessons();
    }, 300);
  }

  function resetFilters() {
    state.filters = { status: 'approved', query: '', tag: '' };
    state.page = 1;
    if (dom.statusFilter) dom.statusFilter.value = 'approved';
    if (dom.searchInput) dom.searchInput.value = '';
    if (dom.tagFilter) dom.tagFilter.value = '';
    loadLessons();
  }

  function detailField(label, value) {
    if (value === null || value === undefined || value === '') return '';
    return '<div class="crm-lessons-detail-field"><dt>' + esc(label) + '</dt><dd>' + esc(value) + '</dd></div>';
  }

  function renderDetail(lesson) {
    if (!dom.detailBody) return;
    if (!lesson || typeof lesson !== 'object') {
      dom.detailBody.innerHTML = '';
      return;
    }
    state.current = lesson;
    var perms = lesson.permissions && typeof lesson.permissions === 'object' ? lesson.permissions : {};
    var tags = Array.isArray(lesson.tags) ? lesson.tags : [];
    var html = '<div class="crm-lessons-detail-head">'
      + statusBadge(lesson.status)
      + (lesson.transfer_key ? '<span class="crm-lessons-chip crm-lessons-chip--key">' + esc(lesson.transfer_key) + '</span>' : '')
      + '</div>';
    html += '<h3 class="crm-lessons-detail-title">' + esc(lesson.title || '') + '</h3>';
    if (lesson.situation) {
      html += '<div class="crm-lessons-detail-block"><span class="crm-lessons-field-label">' + esc(plT('situation_label', 'Когда применимо (контекст)')) + '</span><p>' + esc(lesson.situation) + '</p></div>';
    }
    html += '<div class="crm-lessons-detail-block crm-lessons-detail-lesson"><span class="crm-lessons-field-label">' + esc(plT('body_label', 'Текст урока')) + '</span><p>' + esc(lesson.lesson || '') + '</p></div>';
    if (tags.length) {
      html += '<div class="crm-lessons-chips crm-lessons-detail-tags">' + tags.map(function (tag) {
        return '<span class="crm-lessons-chip">' + esc(tag) + '</span>';
      }).join('') + '</div>';
    }
    if (lesson.source_experience_public_id) {
      var apiNow = getApi();
      var userNow = apiNow && typeof apiNow.getUser === 'function' ? apiNow.getUser() : null;
      var isAuthor = Boolean(userNow && String(userNow.public_id || '') !== ''
        && String(userNow.public_id) === String(lesson.proposed_by_user_public_id || ''));
      html += '<div class="crm-lessons-detail-source">';
      if (isAuthor) {
        html += '<a class="btn crm-btn-ghost btn-sm px-0" href="index.php?route=agent-experience&episode='
          + encodeURIComponent(lesson.source_experience_public_id) + '"><i class="fa-solid fa-link" aria-hidden="true"></i> '
          + esc(plT('source_experience_link', 'Связанный эпизод опыта')) + ': ' + esc(lesson.source_experience_public_id) + '</a>';
      } else {
        html += '<span class="small text-muted"><i class="fa-solid fa-link" aria-hidden="true"></i> '
          + esc(plT('source_experience_link', 'Связанный эпизод опыта')) + ': ' + esc(lesson.source_experience_public_id) + '</span>';
      }
      html += '</div>';
    }
    if (lesson.reviewed_at || lesson.review_note) {
      html += '<section class="crm-lessons-review-block">'
        + '<h4 class="crm-lessons-detail-subtitle">' + esc(plT('review_block_title', 'Модерация')) + '</h4>'
        + '<dl class="crm-lessons-detail-grid">'
        + detailField(plT('reviewed_by', 'Проверил'), lesson.reviewed_by_name || lesson.reviewed_by_user_public_id || '')
        + detailField(plT('reviewed_at', 'Дата решения'), lesson.reviewed_at ? formatDate(lesson.reviewed_at) : '')
        + '</dl>'
        + (lesson.review_note ? '<p class="crm-lessons-review-note"><span class="text-muted">' + esc(plT('review_note_label', 'Комментарий модератора')) + ':</span> ' + esc(lesson.review_note) + '</p>' : '')
        + '</section>';
    }
    html += '<dl class="crm-lessons-detail-meta">'
      + detailField(plT('author', 'Автор'), lesson.proposed_by_name || lesson.proposed_by_user_public_id || '')
      + detailField(plT('created_at', 'Создано'), formatDate(lesson.created_at))
      + detailField(plT('updated_at', 'Обновлено'), formatDate(lesson.updated_at))
      + detailField(plT('row_version_label', 'Версия записи'), String(Number(lesson.row_version) || 1))
      + '</dl>';
    var actions = '';
    if (perms.can_review) {
      actions += '<button type="button" class="btn crm-btn-primary btn-sm" data-pl-action="approve" data-id="' + esc(lesson.public_id) + '"><i class="fa-solid fa-check" aria-hidden="true"></i> ' + esc(plT('approve', 'Одобрить')) + '</button>';
      actions += '<button type="button" class="btn crm-btn-secondary btn-sm" data-pl-action="reject" data-id="' + esc(lesson.public_id) + '"><i class="fa-solid fa-xmark" aria-hidden="true"></i> ' + esc(plT('reject', 'Отклонить')) + '</button>';
    }
    if (perms.can_edit) {
      actions += '<button type="button" class="btn crm-btn-secondary btn-sm" data-pl-action="edit" data-id="' + esc(lesson.public_id) + '"><i class="fa-solid fa-pen" aria-hidden="true"></i> ' + esc(plT('edit', 'Редактировать')) + '</button>';
    }
    if (perms.can_delete) {
      actions += '<button type="button" class="btn crm-btn-ghost btn-sm text-danger" data-pl-action="delete" data-id="' + esc(lesson.public_id) + '"><i class="fa-solid fa-trash-can" aria-hidden="true"></i> ' + esc(plT('delete', 'Удалить')) + '</button>';
    }
    if (actions) {
      html += '<div class="crm-lessons-detail-actions">' + actions + '</div>';
    }
    dom.detailBody.innerHTML = html;
  }

  function findLesson(id) {
    if (state.current && state.current.public_id === id) return state.current;
    for (var i = 0; i < state.items.length; i += 1) {
      if (state.items[i].public_id === id) return state.items[i];
    }
    return null;
  }

  function openDetail(id) {
    state.current = null;
    if (dom.detailBody) {
      dom.detailBody.innerHTML = '<div class="crm-lessons-loading"><i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i><span>'
        + esc(plT('loading', 'Загрузка...')) + '</span></div>';
    }
    showModal('plDetailModal');
    request('api/v1/project-lessons/' + encodeURIComponent(id), { noCache: true })
      .then(function (envelope) {
        var data = envelope && envelope.data ? envelope.data : {};
        if (!data.lesson) {
          notify(plT('error_load_title', 'Не удалось загрузить уроки'), 'error');
          hideModal('plDetailModal');
          return;
        }
        renderDetail(data.lesson);
      })
      .catch(function (error) {
        if (dom.detailBody) {
          dom.detailBody.innerHTML = '<div class="crm-lessons-empty"><strong>' + esc(plT('error_load_title', 'Не удалось загрузить уроки'))
            + '</strong><p>' + esc(formatError(error, plT('error_load_text', 'Проверьте соединение и попробуйте снова.'))) + '</p></div>';
        }
      });
  }

  function updateSourceHint() {
    var form = dom.editorForm;
    var hint = dom.sourceHint;
    if (!form || !hint) return;
    var sourceId = String((form.elements.source_experience_public_id || {}).value || '').trim();
    hint.classList.toggle('d-none', sourceId === '');
    hint.classList.toggle('d-flex', sourceId !== '');
    if (dom.sourceHintText) {
      dom.sourceHintText.textContent = sourceId
        ? plT('source_experience_hint', 'Связанный личный эпизод опыта: {id}', { id: sourceId })
        : '';
    }
  }

  function applySourceEpisode(episode) {
    var form = dom.editorForm;
    if (!form || !episode || typeof episode !== 'object') return;
    fillEditor(null);
    var lessonText = String(episode.lesson || '').trim();
    var situationText = String(episode.situation || '').trim();
    form.elements.title.value = truncate(lessonText || situationText || String(episode.context_type || 'Lesson'), 120);
    form.elements.situation.value = situationText;
    form.elements.lesson.value = lessonText;
    form.elements.tags.value = Array.isArray(episode.tags) ? episode.tags.join(', ') : '';
    form.elements.transfer_key.value = episode.transfer_key || '';
    form.elements.source_experience_public_id.value = String(episode.public_id || '');
    updateSourceHint();
    try {
      var url = new URL(window.location.href);
      url.searchParams.delete('source');
      window.history.replaceState(null, '', url.toString());
    } catch (e) {}
    showModal('plEditorModal');
  }

  function openSourceProposal(sourceId) {
    if (!state.projectId || !/^exp_[A-Za-z0-9]{1,60}$/.test(sourceId)) return;
    request('api/v1/agent-experience/' + encodeURIComponent(sourceId), { noCache: true })
      .then(function (envelope) {
        var data = envelope && envelope.data ? envelope.data : {};
        if (!data.episode) {
          notify(plT('error_source_load', 'Не удалось загрузить эпизод опыта для предложения урока.'), 'error');
          return;
        }
        applySourceEpisode(data.episode);
      })
      .catch(function (error) {
        notify(formatError(error, plT('error_source_load', 'Не удалось загрузить эпизод опыта для предложения урока.')), 'error');
      });
  }

  function fillEditor(lesson) {
    var form = dom.editorForm;
    if (!form) return;
    var item = lesson && typeof lesson === 'object' ? lesson : {};
    var projectId = item.project_public_id || state.projectId || '';
    form.elements.public_id.value = item.public_id || '';
    form.elements.row_version.value = item.row_version ? String(item.row_version) : '';
    form.elements.project_public_id.value = projectId;
    form.elements.title.value = item.title || '';
    form.elements.situation.value = item.situation || '';
    form.elements.lesson.value = item.lesson || '';
    form.elements.tags.value = Array.isArray(item.tags) ? item.tags.join(', ') : '';
    form.elements.transfer_key.value = item.transfer_key || '';
    if (form.elements.source_experience_public_id) {
      form.elements.source_experience_public_id.value = item.source_experience_public_id || '';
    }
    updateSourceHint();
    form.dataset.status = item.status || '';
    if (dom.editorTitle) {
      if (item.public_id && item.status === 'rejected') {
        dom.editorTitle.textContent = plT('edit_resubmit_title', 'Исправить и отправить на модерацию');
      } else if (item.public_id) {
        dom.editorTitle.textContent = plT('edit_title', 'Редактировать урок проекта');
      } else {
        dom.editorTitle.textContent = plT('new_title', 'Предложить урок проекта');
      }
    }
  }

  function openCreate() {
    if (!state.projectId) {
      notify(plT('no_project_title', 'Нет доступного проекта'), 'warning');
      return;
    }
    fillEditor(null);
    showModal('plEditorModal');
  }

  function openEdit(id) {
    var lesson = findLesson(id);
    if (lesson) {
      fillEditor(lesson);
      hideModal('plDetailModal');
      window.setTimeout(function () { showModal('plEditorModal'); }, 180);
      return;
    }
    request('api/v1/project-lessons/' + encodeURIComponent(id), { noCache: true })
      .then(function (envelope) {
        var data = envelope && envelope.data ? envelope.data : {};
        if (!data.lesson) {
          notify(plT('error_load_title', 'Не удалось загрузить уроки'), 'error');
          return;
        }
        fillEditor(data.lesson);
        hideModal('plDetailModal');
        window.setTimeout(function () { showModal('plEditorModal'); }, 180);
      })
      .catch(function (error) {
        notify(formatError(error, plT('error_load_text', 'Проверьте соединение и попробуйте снова.')), 'error');
      });
  }

  function saveEditor() {
    if (state.saveBusy) return;
    var form = dom.editorForm;
    if (!form) return;
    var title = String(form.elements.title.value || '').trim();
    var lesson = String(form.elements.lesson.value || '').trim();
    if (!title) { notify(plT('validation_title', 'Укажите название урока.'), 'error'); return; }
    if (!lesson) { notify(plT('validation_lesson', 'Введите текст урока.'), 'error'); return; }
    var tags = String(form.elements.tags.value || '').split(',').map(function (tag) {
      return tag.trim();
    }).filter(function (tag, index, list) {
      return tag !== '' && list.indexOf(tag) === index;
    });
    var publicId = String(form.elements.public_id.value || '').trim();
    var projectId = String(form.elements.project_public_id.value || state.projectId || '').trim();
    var payload = {
      title: title,
      situation: String(form.elements.situation.value || '').trim(),
      lesson: lesson,
      tags: tags,
      transfer_key: String(form.elements.transfer_key.value || '').trim()
    };
    var sourceExperienceId = String((form.elements.source_experience_public_id || {}).value || '').trim();
    if (sourceExperienceId) {
      payload.source_experience_public_id = sourceExperienceId;
    }
    var isEdit = publicId !== '';
    var wasRejected = isEdit && form.dataset.status === 'rejected';
    if (isEdit) {
      payload.row_version = Number(form.elements.row_version.value) || 1;
    }
    var saveBtn = qs('#plEditorSaveBtn');
    state.saveBusy = true;
    busy(saveBtn, true);
    request(isEdit
      ? 'api/v1/project-lessons/' + encodeURIComponent(publicId)
      : 'api/v1/projects/' + encodeURIComponent(projectId) + '/lessons', {
      method: isEdit ? 'PATCH' : 'POST',
      body: payload
    })
      .then(function () {
        notify(plT(
          wasRejected ? 'saved_resubmitted' : (isEdit ? 'saved_updated' : 'saved_created'),
          wasRejected ? 'Урок исправлен и отправлен на модерацию' : (isEdit ? 'Урок обновлён' : 'Урок отправлен на модерацию')
        ), 'success');
        hideModal('plEditorModal');
        if (isEdit && state.current && state.current.public_id === publicId) {
          hideModal('plDetailModal');
        }
        return loadLessons();
      })
      .catch(function (error) {
        notify(formatError(error, plT('error_save', 'Не удалось сохранить урок')), 'error');
      })
      .then(function () {
        state.saveBusy = false;
        busy(saveBtn, false);
      });
  }

  function openReview(action, id) {
    var lesson = findLesson(id);
    if (!lesson) {
      notify(plT('error_load_title', 'Не удалось загрузить уроки'), 'error');
      return;
    }
    var isApprove = action === 'approve';
    var actionInput = document.getElementById('plReviewAction');
    var idInput = document.getElementById('plReviewLessonId');
    var versionInput = document.getElementById('plReviewRowVersion');
    var title = document.getElementById('plReviewTitle');
    var help = document.getElementById('plReviewHelp');
    var note = document.getElementById('plReviewNote');
    var confirmBtn = document.getElementById('plReviewConfirmBtn');
    if (actionInput) actionInput.value = action;
    if (idInput) idInput.value = id;
    if (versionInput) versionInput.value = String(Number(lesson.row_version) || 1);
    if (title) title.textContent = isApprove ? plT('approve_title', 'Одобрить урок?') : plT('reject_title', 'Отклонить урок?');
    if (help) help.textContent = isApprove
      ? plT('approve_help', 'Урок станет виден всей команде проекта. Комментарий необязателен.')
      : plT('reject_help', 'Урок будет виден только автору и модераторам. Укажите причину, чтобы автор мог его исправить.');
    if (note) note.value = '';
    if (confirmBtn) {
      confirmBtn.textContent = isApprove ? plT('approve', 'Одобрить') : plT('reject', 'Отклонить');
      confirmBtn.classList.toggle('crm-btn-danger', !isApprove);
      confirmBtn.classList.toggle('crm-btn-primary', isApprove);
    }
    showModal('plReviewModal');
  }

  function submitReview() {
    if (state.reviewBusy) return;
    var action = String((document.getElementById('plReviewAction') || {}).value || '');
    var id = String((document.getElementById('plReviewLessonId') || {}).value || '');
    var rowVersion = Number((document.getElementById('plReviewRowVersion') || {}).value) || 1;
    var noteEl = document.getElementById('plReviewNote');
    var note = noteEl ? String(noteEl.value || '').trim() : '';
    if (action === 'reject' && !note) {
      notify(plT('validation_note', 'Укажите причину отклонения.'), 'warning');
      return;
    }
    if ((action !== 'approve' && action !== 'reject') || !id) return;
    var btn = document.getElementById('plReviewConfirmBtn');
    state.reviewBusy = true;
    busy(btn, true);
    request('api/v1/project-lessons/' + encodeURIComponent(id) + '/' + action, {
      method: 'POST',
      body: { row_version: rowVersion, note: note }
    })
      .then(function () {
        notify(plT(action === 'approve' ? 'saved_approved' : 'saved_rejected', action === 'approve' ? 'Урок одобрен' : 'Урок отклонён'), 'success');
        hideModal('plReviewModal');
        if (state.current && state.current.public_id === id) {
          hideModal('plDetailModal');
        }
        return loadLessons();
      })
      .catch(function (error) {
        notify(formatError(error, plT('error_review', 'Не удалось сохранить решение')), 'error');
      })
      .then(function () {
        state.reviewBusy = false;
        busy(btn, false);
      });
  }

  function openConfirm(options) {
    var opts = options || {};
    var title = document.getElementById('plConfirmTitle');
    var body = document.getElementById('plConfirmBody');
    var btn = document.getElementById('plConfirmBtn');
    if (title) title.textContent = opts.title || plT('delete_confirm_title', 'Удалить урок проекта?');
    if (body) body.textContent = opts.body || '';
    if (btn) btn.textContent = opts.confirmLabel || plT('confirm_delete_btn', 'Удалить');
    state.confirmAction = typeof opts.onConfirm === 'function' ? opts.onConfirm : null;
    showModal('plConfirmModal');
  }

  function confirmModalAction() {
    var action = state.confirmAction;
    if (!action) return;
    var btn = document.getElementById('plConfirmBtn');
    busy(btn, true);
    Promise.resolve()
      .then(function () { return action(); })
      .catch(function () {})
      .then(function () {
        busy(btn, false);
        state.confirmAction = null;
        hideModal('plConfirmModal');
      });
  }

  function deleteLesson(id) {
    var lesson = findLesson(id);
    var title = lesson ? String(lesson.title || lesson.public_id) : '';
    openConfirm({
      title: plT('delete_confirm_title', 'Удалить урок проекта?'),
      body: plT('delete_confirm_body', 'Урок «{title}» будет удалён и исчезнет из списков проекта.', { title: title }),
      confirmLabel: plT('confirm_delete_btn', 'Удалить'),
      onConfirm: function () {
        return request('api/v1/project-lessons/' + encodeURIComponent(id), { method: 'DELETE' })
          .then(function () {
            notify(plT('saved_deleted', 'Урок удалён'), 'success');
            if (state.current && state.current.public_id === id) {
              state.current = null;
              hideModal('plDetailModal');
            }
            return loadLessons();
          })
          .catch(function (error) {
            notify(formatError(error, plT('error_delete', 'Не удалось удалить урок')), 'error');
          });
      }
    });
  }

  function handleActionClick(event) {
    var trigger = event.target && event.target.closest ? event.target.closest('[data-pl-action]') : null;
    if (!trigger) return;
    var action = trigger.getAttribute('data-pl-action');
    var id = trigger.getAttribute('data-id') || '';
    if (action === 'new') openCreate();
    else if (action === 'retry') loadProjects();
    else if (action === 'open' && id) openDetail(id);
    else if (action === 'edit' && id) openEdit(id);
    else if (action === 'delete' && id) deleteLesson(id);
    else if (action === 'approve' && id) openReview('approve', id);
    else if (action === 'reject' && id) openReview('reject', id);
  }

  function init() {
    dom = {
      list: document.getElementById('plList'),
      toast: document.getElementById('plToast'),
      projectSelect: document.getElementById('plProjectSelect'),
      statusFilter: document.getElementById('plStatusFilter'),
      searchInput: document.getElementById('plSearchInput'),
      tagFilter: document.getElementById('plTagFilter'),
      pagination: document.getElementById('plPagination'),
      pageInfo: document.getElementById('plPageInfo'),
      prevBtn: document.getElementById('plPrevBtn'),
      nextBtn: document.getElementById('plNextBtn'),
      editorForm: document.getElementById('plEditorForm'),
      editorTitle: document.getElementById('plEditorTitle'),
      detailBody: document.getElementById('plDetailBody'),
      sourceHint: document.getElementById('plSourceHint'),
      sourceHintText: document.getElementById('plSourceHintText')
    };
    if (!dom.list) return;

    var refreshBtn = qs('#plRefreshBtn');
    if (refreshBtn) refreshBtn.addEventListener('click', function () { loadProjects(); });
    var newBtn = qs('#plNewBtn');
    if (newBtn) newBtn.addEventListener('click', openCreate);
    var resetBtn = qs('#plResetFiltersBtn');
    if (resetBtn) resetBtn.addEventListener('click', resetFilters);
    if (dom.projectSelect) dom.projectSelect.addEventListener('change', handleProjectChange);
    if (dom.statusFilter) dom.statusFilter.addEventListener('change', function () {
      state.filters.status = dom.statusFilter.value || 'approved';
      state.page = 1;
      loadLessons();
    });
    if (dom.searchInput) dom.searchInput.addEventListener('input', queueFilterChange);
    if (dom.tagFilter) dom.tagFilter.addEventListener('input', queueFilterChange);
    if (dom.prevBtn) dom.prevBtn.addEventListener('click', function () {
      if (state.page > 1) { state.page -= 1; loadLessons(); }
    });
    if (dom.nextBtn) dom.nextBtn.addEventListener('click', function () {
      var pages = Math.max(1, Math.ceil((Number(state.total) || 0) / state.limit));
      if (state.page < pages) { state.page += 1; loadLessons(); }
    });
    dom.list.addEventListener('click', handleActionClick);
    if (dom.detailBody) dom.detailBody.addEventListener('click', handleActionClick);
    var saveBtn = qs('#plEditorSaveBtn');
    if (saveBtn) saveBtn.addEventListener('click', saveEditor);
    var sourceClearBtn = qs('#plSourceClearBtn');
    if (sourceClearBtn) sourceClearBtn.addEventListener('click', function () {
      if (!dom.editorForm || !dom.editorForm.elements.source_experience_public_id) return;
      dom.editorForm.elements.source_experience_public_id.value = '';
      updateSourceHint();
    });
    if (dom.editorForm) dom.editorForm.addEventListener('submit', function (event) {
      event.preventDefault();
      saveEditor();
    });
    var reviewBtn = qs('#plReviewConfirmBtn');
    if (reviewBtn) reviewBtn.addEventListener('click', submitReview);
    var confirmBtn = qs('#plConfirmBtn');
    if (confirmBtn) confirmBtn.addEventListener('click', confirmModalAction);

    var boot = function () { loadProjects(); };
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

  return { refresh: loadProjects };
})();
