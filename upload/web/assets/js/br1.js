window.CRM = window.CRM || {};
window.CRM.br1 = (function () {
  // Mirrors Api\System\Library\Security\PasswordPolicy: 6+ characters with an
  // uppercase letter, a lowercase letter and a digit, Unicode-aware (Cyrillic and
  // other non-ASCII letters count) and without a special-character requirement.
  function isWeakPassword(password) {
    var api = window.CRM && window.CRM.api;
    if (api && typeof api.isStrongPassword === 'function') {
      return !api.isStrongPassword(password);
    }
    var value = String(password == null ? '' : password);
    if (Array.from(value).length < 6) return true;
    try {
      return !/\p{Lu}/u.test(value) || !/\p{Ll}/u.test(value) || !/\p{Nd}/u.test(value);
    } catch (e) {
      return !/[A-Z]/.test(value) || !/[a-z]/.test(value) || !/[0-9]/.test(value);
    }
  }
  var currentTask = null;
  var pendingTaskSource = null;
  var currentUserPublicId = '';
  var currentTaskTags = [];
  var currentTaskFiles = [];
  var currentTaskSubtasks = [];
  var currentTaskChecklists = [];
  var checklistActiveEditId = '';
  var checklistDraftState = {};
  var checklistViewAddItemState = {};
  var currentTaskWorklogs = [];
  var worklogAddOpen = false;
  var worklogActiveEditId = '';
  var worklogCreateDraft = null;
  var worklogEditDrafts = {};
  var currentTaskAiSuggestion = null;
  var currentTaskFollowSubscription = null;
  var currentTaskFavorite = null;
  var currentTaskOwnReactionsByComment = {};
  var expandedCommentIds = {};
  var COMMENT_COLLAPSE_MAX_HEIGHT = 200;
  var taskTimerTickIntervalId = null;
  var topbarTimerEl = null;
  var topbarTimerTickId = null;
  var topbarTimerTitles = {};
  var topbarTimerTitleFetching = {};
  var topbarTimerMenuKey = null;
  var topbarTimerMenuDocBound = false;
  var availableTags = [];
  var availableUsers = [];
  var availableProjects = [];
  var availableClients = [];
  var availableTeams = [];
  var availableTaskStatuses = [];
  var currentProject = null;
  var currentTaskPermissions = {
    canEditIdentity: false,
    canEditWorkflow: false,
    canEditAssignment: false,
    canEditProject: false,
    canEditTags: false,
    canWorkItems: false
  };
  var TASK_TIMER_COOKIE_NAME = 'crm_task_timer_state';
  var AI_INTENT_VISIBILITY_SELECTORS = {
    '#taskAiGenerateBtn': 'task_summary',
    '#taskAiNextActionBtn': 'task_next_action',
    '#taskAiDecomposeBtn': 'task_decomposition',
    '#taskAiChecklistBtn': 'task_checklist',
    '#taskAiImproveDescBtn': 'task_summary',
    '#taskAiCommentDraftBtn': 'task_comment_draft',
    '#taskAiQualityBtn': 'task_quality',
    '#tasksAiPriorityBtn': 'task_list_priority',
    '#dashboardAiDigestRefreshBtn': 'dashboard_daily_digest',
    '#projectAiSummaryBtn': 'project_summary',
    '#projectAiRisksBtn': 'project_risk_summary',
    '#projectAiClientReportBtn': 'project_client_report',
    '#projectAiNextActionsBtn': 'project_summary',
    '#clientAiSummaryBtn': 'client_summary',
    '#clientAiMeetingPrepBtn': 'client_meeting_prep',
    '#clientAiDataQualityBtn': 'client_data_quality',
    '#clientAiSafeReportBtn': 'client_safe_report',
    '#analyticsAiKpiBtn': 'analytics_kpi_explanation',
    '#analyticsAiRisksBtn': 'analytics_risks_explanation',
    '#analyticsAiWorkloadBtn': 'analytics_team_workload_summary',
    '#myDayAiGenerateBtn': 'my_day_plan',
    '#myWeekAiGenerateBtn': 'my_week_plan',
    '#adminAiLogReviewBtn': 'admin_log_review',
    '#adminAiWebhookHealthBtn': 'webhook_health_review',
    '#adminAiWorkflowAuditBtn': 'workflow_rule_audit',
    '#adminAiDailyPlanBtn': 'daily_work_plan',
    '#adminAiSecurityLogBtn': 'security_log_review',
    '[data-calendar-ai-plan-generate-btn]': 'my_day_plan',
    '[data-calendar-ai-generate-btn]': 'calendar_event_agenda'
  };

  var LOGIN_FORM_STATE_KEY = 'crm_login_form_state_v1';

  function saveLoginFormState(form) {
    if (!form) return;
    try {
      if (!window.sessionStorage) return;
      var loginInput = form.querySelector('[name="login"]') || form.querySelector('[name="email"]');
      var passwordInput = form.querySelector('[name="password"]');
      window.sessionStorage.setItem(LOGIN_FORM_STATE_KEY, JSON.stringify({
        login: loginInput ? String(loginInput.value || '') : '',
        password: passwordInput ? String(passwordInput.value || '') : ''
      }));
    } catch (e) {
      // Browser storage may be disabled; the language switch still works.
    }
  }

  function restoreLoginFormState(form) {
    if (!form) return;
    try {
      if (!window.sessionStorage) return;
      var raw = window.sessionStorage.getItem(LOGIN_FORM_STATE_KEY);
      if (!raw) return;
      window.sessionStorage.removeItem(LOGIN_FORM_STATE_KEY);
      var state = JSON.parse(raw);
      var loginInput = form.querySelector('[name="login"]') || form.querySelector('[name="email"]');
      var passwordInput = form.querySelector('[name="password"]');
      if (loginInput && typeof state.login === 'string') loginInput.value = state.login;
      if (passwordInput && typeof state.password === 'string') passwordInput.value = state.password;
    } catch (e) {
      try { window.sessionStorage.removeItem(LOGIN_FORM_STATE_KEY); } catch (ignore) { void ignore; }
    }
  }

  function normalizeLocaleCode(locale) {
    var value = String(locale || '').trim().toLowerCase().replace('_', '-');
    if (value === 'ru') return 'ru-ru';
    if (value === 'en') return 'en-gb';
    if (value === 'zh' || value === 'cn' || value === 'zh-hans') return 'zh-cn';
    if (value === 'es') return 'es-es';
    if (value === 'pt') return 'pt-br';
    if (value === 'de') return 'de-de';
    if (value === 'fr') return 'fr-fr';
    if (value === 'he' || value === 'iw') return 'he-il';
    return value;
  }

  function escapeHtml(value) {
    if (window.CRM.text && typeof window.CRM.text.escapeHtml === 'function') {
      return window.CRM.text.escapeHtml(value);
    }
    return String(value || '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#039;');
  }

  function sanitizeRichTextHtml(value) {
    if (window.CRM && window.CRM.VisualEditor && typeof window.CRM.VisualEditor.sanitizeHtml === 'function') {
      return window.CRM.VisualEditor.sanitizeHtml(value);
    }
    var raw = String(value || '').trim();
    if (!raw) return '';
    var template = document.createElement('template');
    template.innerHTML = raw;

    var allowedTags = {
      A: true,
      B: true,
      BLOCKQUOTE: true,
      BR: true,
      CODE: true,
      DIV: true,
      EM: true,
      FIGCAPTION: true,
      FIGURE: true,
      H1: true,
      H2: true,
      H3: true,
      HR: true,
      I: true,
      IMG: true,
      DETAILS: true,
      SUMMARY: true,
      LI: true,
      OL: true,
      P: true,
      PRE: true,
      S: true,
      SPAN: true,
      STRONG: true,
      TABLE: true,
      THEAD: true,
      TBODY: true,
      TR: true,
      TH: true,
      TD: true,
      U: true,
      UL: true
    };

    function isSafeHref(href) {
      var valueHref = String(href || '').trim().toLowerCase();
      return valueHref === ''
        || valueHref.indexOf('#') === 0
        || (valueHref.indexOf('/') === 0 && valueHref.indexOf('//') !== 0)
        || valueHref.indexOf('https://') === 0
        || valueHref.indexOf('http://') === 0
        || valueHref.indexOf('mailto:') === 0;
    }

    function sanitizeNode(node) {
      if (!node) return;
      if (node.nodeType === 3) return;
      if (node.nodeType !== 1) {
        node.remove();
        return;
      }

      var tag = String(node.tagName || '').toUpperCase();
      if (!allowedTags[tag]) {
        var parent = node.parentNode;
        if (parent) {
          while (node.firstChild) {
            parent.insertBefore(node.firstChild, node);
          }
          parent.removeChild(node);
        }
        return;
      }

      Array.prototype.slice.call(node.attributes || []).forEach(function (attr) {
        var attrName = String(attr.name || '').toLowerCase();
        if (attrName.indexOf('on') === 0 || attrName === 'style' || attrName === 'id') {
          node.removeAttribute(attr.name);
          return;
        }
        if (tag === 'A' && attrName === 'href') {
          if (!isSafeHref(attr.value || '')) {
            node.removeAttribute(attr.name);
          }
          return;
        }
        if (tag === 'IMG' && (attrName === 'src' || attrName === 'alt')) {
          if (attrName === 'src' && !isSafeHref(attr.value || '')) {
            node.removeAttribute(attr.name);
          }
          return;
        }
        if (tag === 'FIGURE' && (attrName === 'data-align' || attrName === 'data-width')) {
          if (attrName === 'data-align' && ['left', 'center', 'right'].indexOf(String(attr.value || '')) === -1) {
            node.setAttribute('data-align', 'center');
          }
          if (attrName === 'data-width') {
            var widthNum = parseFloat(String(attr.value || ''));
            if (!Number.isFinite(widthNum)) {
              node.removeAttribute(attr.name);
            } else {
              node.setAttribute('data-width', String(Math.min(Math.max(widthNum, 10), 100)));
            }
          }
          return;
        }
        if (tag === 'A' && (attrName === 'target' || attrName === 'rel')) {
          return;
        }
        if (attrName === 'class' || attrName.indexOf('data-') === 0) return;
        node.removeAttribute(attr.name);
      });

      if (tag === 'A') {
        var href = String(node.getAttribute('href') || '').trim();
        if (href.indexOf('http://') === 0 || href.indexOf('https://') === 0) {
          node.setAttribute('target', '_blank');
          node.setAttribute('rel', 'noopener noreferrer');
        } else {
          node.removeAttribute('target');
          node.removeAttribute('rel');
        }
      }
      if (tag === 'IMG') {
        var src = String(node.getAttribute('src') || '').trim();
        if (!src || src.toLowerCase().indexOf('data:') === 0) {
          node.remove();
          return;
        }
      }

      Array.prototype.slice.call(node.childNodes || []).forEach(sanitizeNode);
    }

    Array.prototype.slice.call(template.content.childNodes || []).forEach(sanitizeNode);
    return template.innerHTML;
  }

  function fileInputPlaceholder(input) {
    return input && input.multiple
      ? window.CRM.i18n.t('js.br1.vyberite_fayly', 'Выберите файлы')
      : window.CRM.i18n.t('js.br1.vyberite_fayl', 'Выберите файл');
  }

  function fileInputEmptyLabel() {
    return window.CRM.i18n.t('js.br1.fayl_ne_vybran', 'Файл не выбран');
  }

  function fileInputSelectionLabel(input) {
    var files = input && input.files ? input.files : null;
    var list = [];
    var i;
    if (!files || !files.length) return fileInputEmptyLabel();
    if (files.length === 1) return files[0].name || fileInputEmptyLabel();
    for (i = 0; i < files.length && i < 2; i += 1) {
      if (files[i] && files[i].name) list.push(files[i].name);
    }
    if (files.length > 2) {
      return window.CRM.i18n.t('js.br1.faylov_vybrano_count', '{count} файлов выбрано')
        .replace('{count}', String(files.length));
    }
    return list.join(', ');
  }

  function updateEnhancedFileInput(input) {
    var shell = input && input.closest ? input.closest('.crm-file-input-shell') : null;
    var display = shell ? shell.querySelector('.crm-file-input-display') : null;
    if (!shell || !display) return;
    var label = fileInputSelectionLabel(input);
    display.textContent = label;
    display.title = label;
    if (label !== fileInputEmptyLabel()) {
      shell.classList.add('is-filled');
    } else {
      shell.classList.remove('is-filled');
    }
  }

  function enhanceFileInput(input) {
    if (!input || input.getAttribute('data-crm-file-enhanced') === '1') return;
    if (input.type !== 'file' || input.getAttribute('data-crm-file-native') === '1') return;
    if (input.closest && input.closest('.crm-file-input-shell')) {
      input.setAttribute('data-crm-file-enhanced', '1');
      return;
    }

    var shell = document.createElement('div');
    var trigger = document.createElement('button');
    var display = document.createElement('div');
    var parent = input.parentNode;
    var beforeNode = input.nextSibling;

    shell.className = 'crm-file-input-shell';
    if (input.id) {
      shell.setAttribute('data-crm-file-shell-for', input.id);
    }
    trigger.type = 'button';
    trigger.className = 'btn crm-file-input-trigger';
    trigger.textContent = fileInputPlaceholder(input);
    display.className = 'crm-file-input-display';
    display.textContent = fileInputEmptyLabel();

    if (parent) {
      parent.insertBefore(shell, beforeNode);
      shell.appendChild(trigger);
      shell.appendChild(display);
      shell.appendChild(input);
    }

    input.classList.add('crm-file-input-native');
    input.setAttribute('data-crm-file-enhanced', '1');
    input.setAttribute('tabindex', '-1');

    trigger.addEventListener('click', function () {
      if (input.disabled) return;
      input.click();
    });

    shell.addEventListener('click', function (event) {
      if (event.target === trigger) return;
      if (input.disabled) return;
      input.click();
    });

    input.addEventListener('change', function () {
      updateEnhancedFileInput(input);
    });

    updateEnhancedFileInput(input);
  }

  function enhanceFileInputs(root) {
    var scope = root && root.querySelectorAll ? root : document;
    var inputs = scope.querySelectorAll ? scope.querySelectorAll('input[type="file"].crm-file-input') : [];
    var i;
    for (i = 0; i < inputs.length; i += 1) {
      enhanceFileInput(inputs[i]);
    }
  }

  function observeFileInputs() {
    if (!window.MutationObserver) return;
    var scheduled = false;
    var observer = new MutationObserver(function (mutations) {
      var needsEnhance = false;
      var i;
      var j;
      for (i = 0; i < mutations.length; i += 1) {
        if (mutations[i].type !== 'childList') continue;
        for (j = 0; j < mutations[i].addedNodes.length; j += 1) {
          var node = mutations[i].addedNodes[j];
          if (!node || node.nodeType !== 1) continue;
          if ((node.matches && node.matches('input[type="file"].crm-file-input')) || (node.querySelector && node.querySelector('input[type="file"].crm-file-input'))) {
            needsEnhance = true;
            break;
          }
        }
        if (needsEnhance) break;
      }
      if (needsEnhance && !scheduled) {
        scheduled = true;
        window.requestAnimationFrame(function () {
          scheduled = false;
          enhanceFileInputs(document);
        });
      }
    });
    observer.observe(document.body, { childList: true, subtree: true });
  }

  function renderRichTextOrPlain(value) {
    var text = String(value || '').trim();
    if (!text) return '';
    if (/<[a-z][\s\S]*>/i.test(text)) {
      return sanitizeRichTextHtml(text);
    }
    return escapeHtml(text).replace(/\n/g, '<br>');
  }

  function refreshVisualEditors(scope, force) {
    var root = scope || document;
    if (window.CRM.VisualEditor && typeof window.CRM.VisualEditor.initScope === 'function') {
      window.CRM.VisualEditor.initScope(root);
    }
    if (window.CRM.VisualEditor && typeof window.CRM.VisualEditor.refreshEditors === 'function') {
      window.CRM.VisualEditor.refreshEditors(root, !!force);
    }
  }

  function isRichTextEmpty(html) {
    if (!html) return true;
    var str = String(html || '');
    var stripped = str.replace(/<[^>]*>/g, '').replace(/&nbsp;/gi, ' ').replace(/\u200B/g, '').replace(/\uFEFF/g, '').trim();
    if (stripped !== '') return false;
    if (/<(img|figure|iframe|embed|object|video|audio)/i.test(str)) return false;
    return true;
  }

  function getVisualEditorTextareaValue(textarea) {
    if (!textarea) return '';
    if (window.CRM.VisualEditor && typeof window.CRM.VisualEditor.getInstances === 'function') {
      var instances = window.CRM.VisualEditor.getInstances();
      for (var i = 0; i < instances.length; i += 1) {
        if (instances[i] && instances[i]._textarea === textarea && typeof instances[i].getValue === 'function') {
          return String(instances[i].getValue() || '');
        }
      }
    }
    return String(textarea.value || '');
  }

  function setVisualEditorTextareaValue(textarea, value) {
    if (!textarea) return;
    var val = typeof value === 'string' ? value : String(value || '');
    textarea.value = val;
    if (window.CRM.VisualEditor && typeof window.CRM.VisualEditor.getInstances === 'function') {
      var instances = window.CRM.VisualEditor.getInstances();
      for (var i = 0; i < instances.length; i += 1) {
        if (instances[i] && instances[i]._textarea === textarea) {
          if ((!val || isRichTextEmpty(val)) && typeof instances[i].clear === 'function') {
            instances[i].clear();
          } else if (typeof instances[i].setValue === 'function') {
            instances[i].setValue(val);
          }
          return;
        }
      }
    }
  }

  function notify(text, type) {
    if (window.CRM.ui && typeof window.CRM.ui.showNotice === 'function' && window.CRM.ui.showNotice(text, type)) return;
    var toastEl = document.getElementById('toastSuccess');
    if (!toastEl || !window.bootstrap) return;

    toastEl.classList.remove('text-bg-success', 'text-bg-danger', 'text-bg-warning');
    toastEl.classList.add(type === 'error' ? 'text-bg-danger' : type === 'warning' ? 'text-bg-warning' : 'text-bg-success');

    var body = toastEl.querySelector('.toast-body');
    if (body) body.textContent = text;

    window.bootstrap.Toast.getOrCreateInstance(toastEl).show();
  }

  function getCurrentRoute() {
    return new URLSearchParams(window.location.search).get('route') || 'dashboard';
  }

  function getTaskPublicIdFromUrl() {
    return new URLSearchParams(window.location.search).get('task_public_id') || '';
  }

  function getProjectPublicIdFromUrl() {
    return new URLSearchParams(window.location.search).get('project_public_id') || '';
  }

  function withQuery(route, key, value) {
    if (!value) return 'index.php?route=' + encodeURIComponent(route);
    return 'index.php?route=' + encodeURIComponent(route) + '&' + encodeURIComponent(key) + '=' + encodeURIComponent(value);
  }

  // Short, shareable task address resolved by TaskShortLinkController
  // (?task=TASK-155 -> canonical task-detail page).
  function taskShortLink(taskKey, absolute) {
    var key = String(taskKey || '').trim();
    if (!key) return '';
    var relative = 'index.php?task=' + encodeURIComponent(key);
    if (!absolute) return relative;
    try {
      return new URL(relative, window.location.href).href;
    } catch (ignore) {
      return relative;
    }
  }

  function statusBadgeClass(code) {
    var key = String(code || '').trim().toLowerCase();
    if (key === 'done' || key === 'completed' || key === 'closed' || key === 'resolved') return 'success';
    if (key === 'in_progress' || key === 'active' || key === 'planning' || key === 'on_hold' || key === 'deploy' || key === 'review') return 'active';
    if (key === 'blocked') return 'blocked';
    if (key === 'overdue') return 'overdue';
    if (key === 'archived' || key === 'canceled' || key === 'cancelled' || key === 'rejected') return 'archived';
    return 'active';
  }

  function normalizeStatusColor(value) {
    var raw = String(value || '').trim();
    if (!raw) return '';
    if (raw.charAt(0) !== '#') {
      raw = '#' + raw;
    }
    var match = raw.match(/^#([0-9a-f]{3}|[0-9a-f]{6})$/i);
    if (!match) return '';
    var hex = match[1];
    if (hex.length === 3) {
      hex = hex.split('').map(function (part) { return part + part; }).join('');
    }
    return '#' + hex.toLowerCase();
  }

  function statusTextColor(backgroundColor) {
    var hex = normalizeStatusColor(backgroundColor);
    if (!hex) return '';

    var red = parseInt(hex.slice(1, 3), 16) / 255;
    var green = parseInt(hex.slice(3, 5), 16) / 255;
    var blue = parseInt(hex.slice(5, 7), 16) / 255;
    var linearize = function (channel) {
      return channel <= 0.03928 ? channel / 12.92 : Math.pow((channel + 0.055) / 1.055, 2.4);
    };
    var luminance = 0.2126 * linearize(red) + 0.7152 * linearize(green) + 0.0722 * linearize(blue);
    // Saturated or medium/dark badge backgrounds (orange, green, red, blue, purple,
    // slate) require crisp white text for high contrast. Only truly light or bright/pastel
    // backgrounds (yellows, limes, light grays, light pastels) with luminance > 0.45 get dark text.
    return luminance > 0.45 ? '#0f172a' : '#ffffff';
  }

  function statusColor(code) {
    var normalizedCode = String(code || '').trim().toLowerCase();
    var status = (availableTaskStatuses || []).find(function (item) {
      return String(item.code || '').trim().toLowerCase() === normalizedCode;
    });
    if (status && status.color) {
      return normalizeStatusColor(status.color);
    }
    var defaultColors = {
      new: '#64748b',
      todo: '#64748b',
      in_progress: '#2563eb',
      active: '#2563eb',
      planning: '#0ea5e9',
      on_hold: '#d97706',
      paused: '#d97706',
      blocked: '#ef4444',
      review: '#8b5cf6',
      in_review: '#8b5cf6',
      qa_testing: '#a855f7',
      testing: '#a855f7',
      deploy: '#0284c7',
      deployment: '#0284c7',
      ready_release: '#14b8a6',
      done: '#16a34a',
      completed: '#16a34a',
      closed: '#16a34a',
      resolved: '#16a34a',
      canceled: '#94a3b8',
      cancelled: '#94a3b8',
      rejected: '#94a3b8',
      archived: '#94a3b8'
    };
    return defaultColors[normalizedCode] || '#64748b';
  }

  function applyTaskStatusBadgeColor(statusBadge, code) {
    if (!statusBadge) return;
    var color = statusColor(code);
    statusBadge.style.removeProperty('background-color');
    statusBadge.style.removeProperty('border-color');
    statusBadge.style.removeProperty('color');
    statusBadge.classList.remove('has-custom-color');
    if (!color) return;

    statusBadge.classList.add('has-custom-color');
    statusBadge.style.setProperty('background-color', color, 'important');
    statusBadge.style.setProperty('border-color', color, 'important');
    statusBadge.style.setProperty('color', statusTextColor(color), 'important');
  }

  function taskStatusBadgeHtml(code, extraClass, options) {
    var codeKey = String(code || '').trim();
    var color = statusColor(codeKey);
    var label = statusLabel(codeKey);
    var opt = options || {};
    var tag = opt.tag || 'span';
    var idAttr = opt.id ? (' id="' + escapeHtml(opt.id) + '"') : '';
    var customAttrs = opt.attrs ? (' ' + opt.attrs) : '';
    var cls = 'crm-badge ' + (color ? 'has-custom-color' : statusBadgeClass(codeKey)) + (extraClass ? (' ' + extraClass) : '');
    var style = color ? (' style="background-color:' + escapeHtml(color) + ' !important;border-color:' + escapeHtml(color) + ' !important;color:' + escapeHtml(statusTextColor(color)) + ' !important;"') : '';
    return '<' + tag + idAttr + ' class="' + cls + '"' + style + customAttrs + '>' + escapeHtml(label) + '</' + tag + '>';
  }

  function statusLabel(code) {
    var codeKey = String(code || '').trim();
    if (!codeKey) {
      return window.CRM.i18n.t('js.br1.bez_statusa', 'Без статуса');
    }

    if (availableTaskStatuses && availableTaskStatuses.length) {
      var dynamicStatus = availableTaskStatuses.find(function (item) {
        return String(item.code || '').trim().toLowerCase() === codeKey.toLowerCase();
      });
      if (dynamicStatus && dynamicStatus.title) {
        return String(dynamicStatus.title);
      }
    }

    var lower = codeKey.toLowerCase();
    var kanbanStatus = window.CRM && window.CRM.messages && window.CRM.messages.kanban && window.CRM.messages.kanban.status;
    if (kanbanStatus && kanbanStatus[lower]) {
      return String(kanbanStatus[lower]);
    }

    var map = {
      new: window.CRM.i18n.t('js.br1.novaya', 'Новая'),
      todo: window.CRM.i18n.t('js.br1.k_vypolneniyu_2', 'К выполнению'),
      in_progress: window.CRM.i18n.t('js.br1.v_rabote', 'В работе'),
      active: window.CRM.i18n.t('js.br1.aktivnyy', 'Активный'),
      planning: window.CRM.i18n.t('js.br1.planning', 'Планирование'),
      on_hold: window.CRM.i18n.t('js.br1.na_pauze', 'На паузе'),
      paused: window.CRM.i18n.t('js.br1.na_pauze', 'На паузе'),
      blocked: window.CRM.i18n.t('js.br1.blokirovano', 'Блокировано'),
      done: window.CRM.i18n.t('js.br1.gotovo', 'Готово'),
      completed: window.CRM.i18n.t('js.br1.gotovo_2', 'Готово'),
      archived: window.CRM.i18n.t('js.br1.arkhiv', 'Архив'),
      review: window.CRM.i18n.t('js.br1.review', 'Ревью'),
      in_review: window.CRM.i18n.t('js.br1.review', 'Ревью'),
      qa_testing: window.CRM.i18n.t('js.br1.qa_testing', 'QA тестирование'),
      testing: window.CRM.i18n.t('js.br1.testing', 'Тестирование'),
      ready_release: window.CRM.i18n.t('js.br1.ready_release', 'Готова к релизу'),
      deploy: window.CRM.i18n.t('js.br1.deploy', 'Деплой'),
      deployment: window.CRM.i18n.t('js.br1.deploy', 'Деплой'),
      canceled: window.CRM.i18n.t('js.br1.otmenena', 'Отменена'),
      cancelled: window.CRM.i18n.t('js.br1.otmenena', 'Отменена'),
      rejected: window.CRM.i18n.t('js.br1.otmenena', 'Отменена'),
      closed: window.CRM.i18n.t('js.br1.gotovo', 'Готово')
    };
    return map[lower] || map[codeKey] || codeKey;
  }

  function priorityLabel(code) {
    var map = {
      low: window.CRM.i18n.t('js.br1.nizkiy', 'Низкий'),
      normal: window.CRM.i18n.t('js.br1.normalnyy', 'Нормальный'),
      high: window.CRM.i18n.t('js.br1.vysokiy', 'Высокий'),
      urgent: window.CRM.i18n.t('js.br1.srochnyy', 'Срочный')
    };
    return map[code] || code || window.CRM.i18n.t('js.br1.bez_prioriteta', 'Без приоритета');
  }

  function formatDate(dateValue) {
    if (!dateValue) return '—';
    var date = new Date(dateValue);
    if (Number.isNaN(date.getTime())) return String(dateValue);
    return date.toLocaleString('ru-RU', {
      day: '2-digit',
      month: '2-digit',
      year: 'numeric',
      hour: '2-digit',
      minute: '2-digit'
    });
  }

  function formatForDatetimeLocal(dateValue) {
    if (!dateValue) return '';
    var date = new Date(dateValue);
    if (Number.isNaN(date.getTime())) return '';
    var pad = function (n) { return String(n).padStart(2, '0'); };
    return date.getFullYear()
      + '-' + pad(date.getMonth() + 1)
      + '-' + pad(date.getDate())
      + 'T' + pad(date.getHours())
      + ':' + pad(date.getMinutes());
  }

  function activityActorLabel(item) {
    if (!item || typeof item !== 'object') return window.CRM.i18n.t('js.br1.sistema', 'Система');
    var explicitName = String(
      item.actor_name
      || item.user_full_name
      || item.user_name
      || item.user_login
      || item.author_name
      || item.login
      || ''
    ).trim();
    if (explicitName && !/^usr_/i.test(explicitName)) {
      return explicitName;
    }

    var actorPublicId = String(
      item.user_public_id
      || item.actor_public_id
      || item.author_public_id
      || explicitName
      || ''
    ).trim();
    if (actorPublicId) {
      var resolvedName = resolveUserNameByPublicId(actorPublicId);
      return resolvedName || actorPublicId;
    }

    return window.CRM.i18n.t('js.br1.sistema_2', 'Система');
  }

  function activityDetailLabel(item) {
    if (!item || typeof item !== 'object') return '';
    if (item.request_route) {
      return (item.method ? item.method + ' ' : '') + item.request_route;
    }
    if (item.details && typeof item.details === 'object') {
      return item.details.route || item.details.entity_public_id || item.details.user_public_id || item.details.diff || '';
    }
    return item.entity_public_id || '';
  }

  function extractTaskPayload(envelope) {
    if (!envelope || typeof envelope !== 'object') return null;
    var data = envelope.data;
    if (data && typeof data === 'object' && data.task && typeof data.task === 'object') {
      return data.task;
    }
    if (data && typeof data === 'object' && (data.public_id || data.title || data.status_code || data.creator_user_public_id)) {
      return data;
    }
    return null;
  }

  function extractProjectPayload(envelope) {
    if (!envelope || typeof envelope !== 'object') return null;
    var data = envelope.data;
    if (data && typeof data === 'object' && data.project && typeof data.project === 'object') {
      return data.project;
    }
    if (data && typeof data === 'object' && (data.public_id || data.title || data.status_code || data.task_key_prefix)) {
      return data;
    }
    return null;
  }

  function mergeTaskState(nextTask) {
    if (!nextTask || typeof nextTask !== 'object') return currentTask;
    if (!currentTask || typeof currentTask !== 'object') {
      return Object.assign({}, nextTask);
    }
    var merged = Object.assign({}, currentTask);
    Object.keys(nextTask).forEach(function (key) {
      merged[key] = nextTask[key];
    });
    return merged;
  }

  function getCurrentUserPublicId() {
    var user = window.CRM.api.getUser();
    return user && user.public_id ? String(user.public_id) : '';
  }

  function resolveUserNameByPublicId(publicId) {
    var id = String(publicId || '').trim();
    if (!id) return '';
    if (currentUserPublicId && id === currentUserPublicId && window.CRM.api && typeof window.CRM.api.getUser === 'function') {
      var me = window.CRM.api.getUser();
      if (me && (me.full_name || me.login)) {
        return String(me.full_name || me.login);
      }
    }
    if (Array.isArray(availableUsers)) {
      var found = availableUsers.find(function (u) { return String(u.public_id || '') === id; });
      if (found) {
        return String(found.full_name || found.login || found.public_id || '');
      }
    }
    return '';
  }

  function resolveUserDisplayName(nameCandidate, publicId, fallbackLabel) {
    var explicit = String(nameCandidate || '').trim();
    if (explicit && !/^usr_/i.test(explicit)) {
      return explicit;
    }
    var resolved = resolveUserNameByPublicId(publicId);
    if (resolved) {
      return resolved;
    }
    if (explicit) {
      return explicit;
    }
    return String(fallbackLabel || '—');
  }

  function hasPermission(code) {
    return !window.CRM.api
      || typeof window.CRM.api.hasPermission !== 'function'
      || window.CRM.api.hasPermission(code);
  }

  function hasAnyPermission(codes) {
    return !window.CRM.api
      || typeof window.CRM.api.hasAnyPermission !== 'function'
      || window.CRM.api.hasAnyPermission(codes);
  }

  function hasAiAdminAccess() {
    if (!window.CRM.api || typeof window.CRM.api.getUser !== 'function') return true;
    var user = window.CRM.api.getUser();
    if (!user || typeof user !== 'object') return false;
    if (Boolean(user.is_root)) return true;
    var roles = Array.isArray(user.roles) ? user.roles : [];
    var isAdminRole = roles.some(function (role) {
      return String(role || '').toLowerCase() === 'admin';
    });
    if (isAdminRole) return true;
    return hasPermission('ai.admin');
  }

  function fallbackRouteForCurrentUser() {
    var candidates = ['dashboard', 'tasks', 'projects', 'notifications', 'profile', 'docs'];
    for (var i = 0; i < candidates.length; i += 1) {
      if (!window.CRM.api || typeof window.CRM.api.canAccessRoute !== 'function' || window.CRM.api.canAccessRoute(candidates[i])) {
        return candidates[i];
      }
    }
    return 'profile';
  }

  function enforceRoutePermission() {
    var route = getCurrentRoute();
    if (route === 'login') return true;
    if (!window.CRM.api || typeof window.CRM.api.canAccessRoute !== 'function') return true;
    if (window.CRM.api.canAccessRoute(route)) return true;

    window.location.href = withQuery(fallbackRouteForCurrentUser());
    return false;
  }

  function removeImpersonationBanner() {
    var existing = document.getElementById('globalImpersonationBanner');
    if (existing) {
      existing.remove();
    }
  }

  async function restoreAfterImpersonationStop() {
    var originalToken = window.CRM.api && typeof window.CRM.api.restoreOriginalSessionAfterImpersonation === 'function'
      ? window.CRM.api.restoreOriginalSessionAfterImpersonation()
      : '';
    if (originalToken) {
      try {
        await window.CRM.api.me();
      } catch (error) {
        window.CRM.api.clearAuth();
      }
    } else if (window.CRM.api && typeof window.CRM.api.clearAuth === 'function') {
      window.CRM.api.clearAuth();
    }
  }

  async function renderImpersonationBanner() {
    if (!window.CRM.api || typeof window.CRM.api.getActiveImpersonation !== 'function') {
      removeImpersonationBanner();
      return;
    }
    var localState = window.CRM.api.getActiveImpersonation();
    if (!localState || !localState.active) {
      removeImpersonationBanner();
      return;
    }

    var status = null;
    try {
      status = await window.CRM.api.request('api/v1/security/impersonation/status', {
        method: 'GET',
        timeoutMs: 7000
      });
    } catch (error) {
      await restoreAfterImpersonationStop();
      removeImpersonationBanner();
      return;
    }

    var current = status && status.data && status.data.current ? status.data.current : {};
    if (!current.active) {
      await restoreAfterImpersonationStop();
      removeImpersonationBanner();
      return;
    }

    var audit = current.audit && typeof current.audit === 'object' ? current.audit : {};
    var targetLabel = localState.target_label || audit.target_login || audit.target_user_public_id || window.CRM.i18n.t('js.br1.polzovatel', 'пользователь');
    var originalLabel = audit.admin_login || audit.admin_user_public_id || window.CRM.i18n.t('js.br1.administrator', 'администратор');
    var existing = document.getElementById('globalImpersonationBanner');
    var banner = existing || document.createElement('div');
    banner.id = 'globalImpersonationBanner';
    banner.className = 'crm-impersonation-banner';
    banner.setAttribute('role', 'status');
    banner.innerHTML = ''
      + window.CRM.i18n.t('js.br1.div_strong_vkhod_kak_polzovatel_strong', '<div><strong>Вход как пользователь:</strong> ') + escapeHtml(targetLabel)
      + window.CRM.i18n.t('js.br1.span_class_text_muted_ms_2_iskhodnaya_sessiya', '<span class="text-muted ms-2">Исходная сессия: ') + escapeHtml(originalLabel) + '</span></div>'
      + window.CRM.i18n.t('js.br1.button_class_btn_btn_sm_btn_danger_type_button_id_globa', '<button class="btn btn-sm crm-btn-danger" type="button" id="globalStopImpersonationBtn">Вернуться</button>');

    if (!existing) {
      var content = document.querySelector('.crm-content');
      if (content) {
        content.insertBefore(banner, content.firstChild);
      } else {
        document.body.insertBefore(banner, document.body.firstChild);
      }
    }

    var stopBtn = document.getElementById('globalStopImpersonationBtn');
    if (stopBtn && stopBtn.dataset.bound !== '1') {
      stopBtn.addEventListener('click', async function () {
        stopBtn.disabled = true;
        try {
          await window.CRM.api.request('api/v1/security/impersonation/stop', { method: 'POST' });
        } catch (error) {
          // Even if the temporary token is already revoked, try to restore the original session below.
        }
        await restoreAfterImpersonationStop();
        window.location.href = withQuery('admin-users');
      });
      stopBtn.dataset.bound = '1';
    }
  }

  function hideOrDisableElement(el) {
    if (!el) return;
    if (el.tagName === 'BUTTON' || el.tagName === 'INPUT' || el.tagName === 'SELECT' || el.tagName === 'TEXTAREA') {
      el.disabled = true;
    }
    if (el.classList.contains('modal')) {
      el.classList.add('d-none');
    } else {
      el.style.display = 'none';
    }
    el.setAttribute('aria-hidden', 'true');
    el.setAttribute('data-permission-hidden', '1');
  }

  function restorePermissionHiddenElement(el) {
    if (!el || el.getAttribute('data-permission-hidden') !== '1') return;

    if (el.tagName === 'BUTTON' || el.tagName === 'INPUT' || el.tagName === 'SELECT' || el.tagName === 'TEXTAREA') {
      el.disabled = false;
    }
    if (el.classList.contains('modal')) {
      el.classList.remove('d-none');
    } else {
      el.style.display = '';
    }
    el.removeAttribute('data-permission-hidden');
    el.removeAttribute('aria-hidden');
  }

  function aiIntentDisabledLabel(reason) {
    var code = String(reason || '').trim();
    if (code === 'ai_disabled') return window.CRM.i18n.t('js.br1.ai_vyklyuchen_v_feature_flags', 'AI выключен в feature flags.');
    if (code === 'provider_missing') return window.CRM.i18n.t('js.br1.ai_provayder_ili_secret_eshche_ne_nastroen', 'AI-провайдер или secret еще не настроен.');
    if (code === 'intent_disabled') return window.CRM.i18n.t('js.br1.ai_intent_vyklyuchen_v_nastroykakh', 'AI intent выключен в настройках.');
    if (code === 'feature_disabled') return window.CRM.i18n.t('js.br1.domennyy_ai_feature_flag_vyklyuchen', 'Доменный AI feature flag выключен.');
    if (code === 'permission_required') return window.CRM.i18n.t('js.br1.nedostatochno_prav_dlya_etogo_ai_deystviya', 'Недостаточно прав для этого AI-действия.');
    return window.CRM.i18n.t('js.br1.ai_deystvie_seychas_nedostupno', 'AI-действие сейчас недоступно.');
  }

  function hideByIntentElement(el, reason) {
    if (!el) return;
    if (String(reason || '').trim() === 'permission_required') {
      if (el.classList.contains('modal')) {
        el.classList.add('d-none');
      } else {
        el.style.display = 'none';
      }
      el.setAttribute('aria-hidden', 'true');
      el.setAttribute('data-ai-intent-hidden', '1');
      el.removeAttribute('data-ai-intent-disabled');
      return;
    }
    if (el.tagName === 'BUTTON' || el.tagName === 'INPUT' || el.tagName === 'SELECT' || el.tagName === 'TEXTAREA') {
      if (!el.hasAttribute('data-ai-original-title')) {
        el.setAttribute('data-ai-original-title', el.getAttribute('title') || '');
      }
      el.disabled = true;
      el.title = aiIntentDisabledLabel(reason);
      el.setAttribute('aria-disabled', 'true');
      el.setAttribute('data-ai-intent-disabled', '1');
      el.removeAttribute('data-ai-intent-hidden');
      el.removeAttribute('aria-hidden');
      return;
    }
    if (el.classList.contains('modal')) {
      el.classList.add('d-none');
    } else {
      el.style.display = 'none';
    }
    el.setAttribute('aria-hidden', 'true');
    el.setAttribute('data-ai-intent-hidden', '1');
  }

  function restoreIntentHiddenElement(el) {
    if (!el || (el.getAttribute('data-ai-intent-hidden') !== '1' && el.getAttribute('data-ai-intent-disabled') !== '1')) return;
    if (el.getAttribute('data-permission-hidden') === '1') return;

    if (el.tagName === 'BUTTON' || el.tagName === 'INPUT' || el.tagName === 'SELECT' || el.tagName === 'TEXTAREA') {
      el.disabled = false;
      el.removeAttribute('aria-disabled');
      if (el.hasAttribute('data-ai-original-title')) {
        var originalTitle = el.getAttribute('data-ai-original-title') || '';
        if (originalTitle) {
          el.setAttribute('title', originalTitle);
        } else {
          el.removeAttribute('title');
        }
        el.removeAttribute('data-ai-original-title');
      }
    }
    if (el.classList.contains('modal')) {
      el.classList.remove('d-none');
    } else {
      el.style.display = '';
    }
    el.removeAttribute('data-ai-intent-hidden');
    el.removeAttribute('data-ai-intent-disabled');
    el.removeAttribute('aria-hidden');
  }

  function hideOrDisable(selector) {
    document.querySelectorAll(selector).forEach(hideOrDisableElement);
  }

  function restorePermissionHidden(selector) {
    document.querySelectorAll(selector).forEach(restorePermissionHiddenElement);
  }

  function isExternalRole(role) {
    if (!window.CRM.api || typeof window.CRM.api.getUser !== 'function') return false;
    var user = window.CRM.api.getUser();
    if (!user || typeof user !== 'object' || !user.is_external) return false;
    return String(user.external_role || 'observer') === role;
  }

  function applyPermissionVisibility() {
    if (!window.CRM.api || document.body.dataset.protected !== '1') return;

    var rules = [
      {
        permission: 'task.manage',
        selectors: [
          '[data-open-modal="createTaskModal"]',
          '[data-open-modal="assignUserModal"]',
          '[data-open-modal="calendarEventModal"]',
          '[data-confirm-delete]',
          '[data-task-actions-menu]',
          '#taskEditBtn',
          '#projectCreateTaskBtn',
          '#bulkActionsBar',
          '#subtaskCreateForm',
          '#checklistCreateForm',
          '#worklogCreateForm',
          '#commentForm',
          '#taskFileUploadBtn',
          '[data-crm-file-shell-for="taskFileInput"]',
          '#statusCreateOpenBtn',
          '#statusCreateForm',
          '#statusEditForm',
          '[data-status-edit]',
          '[data-status-delete]'
        ]
      },
      {
        permission: 'project.manage',
        selectors: [
          '[data-open-modal="createProjectModal"]',
          '[data-project-edit-toggle]',
          '[data-project-manage-form]'
        ]
      },
      {
        permission: 'team.manage',
        selectors: [
          '[data-bs-target="#teamCreateModal"]',
          '#teamCreateForm',
          '#teamEditForm',
          '[data-team-edit]',
          '[data-team-delete]'
        ]
      },
      {
        permission: 'user.manage',
        selectors: [
          '[data-bs-target="#userCreateModal"]',
          '#adminUserCreateForm',
          '#adminUserEditForm',
          '[data-user-edit]',
          '[data-user-delete]'
        ]
      },
      {
        permission: 'role.manage',
        selectors: [
          '#roleCreateOpenBtn',
          '#roleCreateForm',
          '#roleEditForm',
          '#roleDeleteConfirmBtn',
          '[data-role-edit]',
          '[data-role-delete]'
        ]
      },
      {
        permission: 'api_client.manage',
        selectors: [
          '#apcCreateForm',
          '#apcEditForm',
          '#apcIssueKeyForm',
          '#apcRotateKeyBtn',
          '#apcRevokeKeyBtn'
        ]
      },
      {
        permission: 'webhook.manage',
        selectors: [
          '#whCreateForm',
          '#whEditForm',
          '#whTestBtn',
          '#whDeleteBtn'
        ]
      },
      {
        permissionAny: ['api_client.view', 'api_client.manage'],
        selectors: [
          '#apcClientsTableBody',
          '#apcKeysTableBody'
        ]
      },
      {
        permission: 'webhook.manage',
        selectors: [
          '#whTableBody',
          '#whDeliveriesBody'
        ]
      },
      {
        allow: hasAiAdminAccess,
        selectors: [
          '[data-requires-ai-admin]'
        ]
      },
      {
        permission: 'ai.use',
        selectors: [
          '[data-requires-ai-use]'
        ]
      },
      {
        permission: 'feature_flag.manage',
        selectors: [
          '[data-requires-feature-flag-manage]'
        ]
      },
      // External guests (client portal): the external_guest role carries
      // task.manage/project.manage so its RLS-scoped reads work, which would
      // otherwise leave every create/edit/delete control visible. Mirror the
      // server's external gate here. Observer (client) is fully read-only;
      // executor (freelancer) may create tasks, log worklogs and upload
      // files, but may not create projects, edit/delete tasks, change status
      // or assign users.
      // NOTE: allow=true restores the element — these rules therefore return
      // true for everyone EXCEPT the role being restricted.
      {
        allow: function () { return !isExternalRole('observer'); },
        selectors: [
          '[data-open-modal="createTaskModal"]',
          '[data-open-modal="assignUserModal"]',
          '[data-open-modal="calendarEventModal"]',
          '#taskEditBtn',
          '#projectCreateTaskBtn',
          '#bulkActionsBar',
          '#subtaskCreateForm',
          '#checklistCreateForm',
          '#worklogCreateForm',
          '#taskFileUploadBtn',
          '[data-crm-file-shell-for="taskFileInput"]',
          '[data-confirm-delete]',
          '[data-task-actions-menu]',
          '#statusCreateOpenBtn',
          '#statusCreateForm',
          '#statusEditForm',
          '[data-status-edit]',
          '[data-status-delete]',
          '#taskEstimateAddBtn'
        ]
      },
      {
        allow: function () { return !isExternalRole('executor'); },
        selectors: [
          '[data-open-modal="createProjectModal"]',
          '[data-open-modal="assignUserModal"]',
          '#taskEditBtn',
          '[data-confirm-delete]',
          '[data-task-actions-menu]',
          '#statusCreateOpenBtn',
          '#statusCreateForm',
          '#statusEditForm',
          '[data-status-edit]',
          '[data-status-delete]',
          '#taskEstimateAddBtn'
        ]
      },
      // Create-project trigger and form must always stay in sync. This rule
      // runs LAST so it wins over the generic permission rules above: the
      // create-project modal is only ever available when the actor has the
      // project.manage permission and is not an external guest. This prevents
      // the empty-modal state where the button is visible but the form was
      // hidden by initProjectCreateFlow() (no permission).
      {
        allow: function () {
          return hasPermission('project.manage') && !isExternalRole('observer') && !isExternalRole('executor');
        },
        selectors: [
          '[data-open-modal="createProjectModal"]',
          '#createProjectForm'
        ]
      },
      // Task-create modal must stay in sync with its trigger (mirror of the
      // create-project rule above). initTaskCreateFlow() runs before the user
      // is hydrated and hides the modal with d-none when hasPermission() is
      // still fail-closed false; without this rule the class is never removed
      // for permitted actors, so direct .show() calls (e.g. chat "Create task
      // from message") leave an invisible modal.
      {
        allow: function () {
          return hasPermission('task.manage') && !isExternalRole('observer');
        },
        selectors: [
          '#createTaskModal'
        ]
      }
    ];

    rules.forEach(function (rule) {
      var allowed = true;
      if (rule.permission) {
        allowed = hasPermission(rule.permission);
      } else if (rule.permissionAny) {
        allowed = hasAnyPermission(rule.permissionAny);
      } else if (typeof rule.allow === 'function') {
        allowed = Boolean(rule.allow());
      }
      rule.selectors.forEach(allowed ? restorePermissionHidden : hideOrDisable);
    });

    var aiClient = window.CRM.ai || null;
    var canCheckIntent = Boolean(aiClient && typeof aiClient.isIntentEnabledForUi === 'function');
    if (!canCheckIntent) return;

    Object.keys(AI_INTENT_VISIBILITY_SELECTORS).forEach(function (selector) {
      var intentCode = AI_INTENT_VISIBILITY_SELECTORS[selector];
      document.querySelectorAll(selector).forEach(function (node) {
        var availability = aiClient && typeof aiClient.getIntentAvailability === 'function'
          ? aiClient.getIntentAvailability(intentCode)
          : { enabled: aiClient.isIntentEnabledForUi(intentCode), reason: '' };
        var enabled = Boolean(availability.enabled);
        if (enabled) {
          restoreIntentHiddenElement(node);
          return;
        }
        hideByIntentElement(node, availability.reason);
      });
    });
  }

  function setSessionUiUser(user) {
    var fullName = user && (user.full_name || user.login) ? (user.full_name || user.login) : window.CRM.i18n.t('js.br1.gost', 'Гость');
    var publicId = user && user.public_id ? user.public_id : '—';

    document.querySelectorAll('[data-session-user]').forEach(function (el) {
      el.textContent = fullName;
    });

    document.querySelectorAll('[data-session-public-id]').forEach(function (el) {
      el.textContent = publicId;
    });

    // The profile button is the only element that should carry the session
    // user's display name. The old selector also matched ANY `.crm-btn-ghost
    // .dropdown-toggle` on the page, which could overwrite the label of other
    // dropdown buttons with the user name.
    document.querySelectorAll('[data-session-user-btn]').forEach(function (el) {
      el.textContent = fullName;
    });

    // Fallback for server-rendered topbars that mark the user dropdown toggle.
    // Workspace switcher is also a dropdown in the global actions area, but it
    // must always keep the workspace title. Restrict this fallback to the
    // explicitly marked profile menu so session hydration cannot overwrite it.
    document.querySelectorAll('.crm-topbar [data-profile-dropdown] .dropdown-toggle').forEach(function (el) {
      if (el.textContent && el.textContent.trim()) {
        el.textContent = fullName;
      }
    });
  }

  // Login diagnostics must never persist credentials or authentication metadata.
  function plog() {}

  function showLoginError(message) {
    var errorNode = document.getElementById('loginError');
    if (!errorNode) return;
    errorNode.classList.remove('d-none');
    errorNode.textContent = String(message || window.CRM.i18n.t('js.br1.oshibka_vkhoda', 'Ошибка входа'));
  }

  function showFormAlert(id, message, type) {
    var node = document.getElementById(id);
    if (!node) return;
    node.classList.remove('d-none', 'alert-danger', 'alert-success', 'alert-warning');
    node.classList.add(type === 'error' ? 'alert-danger' : (type === 'warning' ? 'alert-warning' : 'alert-success'));
    node.textContent = String(message || '');
  }

  function hideFormAlert(id) {
    var node = document.getElementById(id);
    if (!node) return;
    node.classList.add('d-none');
    node.textContent = '';
  }

  function readTokenFromQuery(name) {
    var params = new URLSearchParams(window.location.search || '');
    var value = String(params.get(name) || '').trim();
    if (!value) return '';
    params.delete(name);
    var route = params.get('route') || '';
    if (!route) params.set('route', getCurrentRoute());
    var nextQuery = params.toString();
    var nextUrl = window.location.pathname + (nextQuery ? ('?' + nextQuery) : '');
    if (window.history && typeof window.history.replaceState === 'function') {
      window.history.replaceState({}, document.title, nextUrl);
    }
    return value;
  }

  async function initLoginFlow() {
    var loginForm = document.getElementById('loginForm');
    if (!loginForm || loginForm.dataset.crmLoginBound === '1') return;
    var loginInput = loginForm.querySelector('[name="login"]') || loginForm.querySelector('[name="email"]');

    var localeSelect = loginForm.querySelector('[name="locale"]');
    restoreLoginFormState(loginForm);
    if (localeSelect && window.CRM.api && typeof window.CRM.api.getPreferredLocale === 'function') {
      var preferredLocale = normalizeLocaleCode(window.CRM.api.getPreferredLocale());
      var activeLocale = normalizeLocaleCode((window.CRM && window.CRM.locale) || '');
      var queryLocale = normalizeLocaleCode(new URLSearchParams(window.location.search || '').get('lang') || '');
      if (queryLocale) {
        preferredLocale = queryLocale;
      }
      localeSelect.value = preferredLocale;
      if (!queryLocale && preferredLocale && activeLocale && preferredLocale !== activeLocale) {
        var localeUrl = new URL(window.location.href);
        localeUrl.searchParams.set('route', 'login');
        localeUrl.searchParams.set('lang', preferredLocale);
        window.location.replace(localeUrl.toString());
        return;
      }
      localeSelect.addEventListener('change', function () {
        var nextLocale = String(localeSelect.value || '').trim().toLowerCase();
        saveLoginFormState(loginForm);
        var localeUrl = new URL(window.location.href);
        localeUrl.searchParams.set('route', 'login');
        localeUrl.searchParams.set('lang', nextLocale);
        window.location.href = localeUrl.toString();
      });
    }

    var submitBtn = loginForm.querySelector('button[type="submit"]') || loginForm.querySelector('button[type="button"]') || loginForm.querySelector('button');
    var twoFactorField = document.getElementById('twoFactorLoginField');
    var twoFactorBackBtn = document.getElementById('twoFactorBackBtn');
    var loginButtonLabel = submitBtn ? submitBtn.textContent : '';

    function resetTwoFactorLogin() {
      delete loginForm.dataset.twoFactorToken;
      if (twoFactorField) twoFactorField.classList.add('d-none');
      if (loginInput) loginInput.disabled = false;
      var passwordField = loginForm.querySelector('[name="password"]');
      if (passwordField) passwordField.disabled = false;
      var codeField = loginForm.querySelector('[name="two_factor_code"]');
      if (codeField) codeField.value = '';
      var backupField = loginForm.querySelector('[name="two_factor_backup"]');
      if (backupField) backupField.checked = false;
      if (submitBtn) submitBtn.textContent = loginButtonLabel;
      hideFormAlert('loginError');
      if (loginInput) loginInput.focus();
    }

    if (twoFactorBackBtn) {
      twoFactorBackBtn.addEventListener('click', resetTwoFactorLogin);
    }

    async function handleLogin(e) {
      if (e) {
        e.preventDefault();
        e.stopPropagation();
      }
      if (!window.CRM.api || typeof window.CRM.api.login !== 'function') {
        showLoginError(window.CRM.i18n.t('js.br1.ne_udalos_initsializirovat_modul_avtorizatsii_obnovite_2', 'Не удалось инициализировать модуль авторизации. Обновите страницу (Ctrl+F5).'));
        return;
      }

      var passInput = loginForm.querySelector('[name="password"]');

      var login = loginInput ? loginInput.value.trim() : '';
      var password = passInput ? passInput.value.trim() : '';
      var locale = localeSelect ? String(localeSelect.value || '').trim().toLowerCase() : '';
      var pendingTwoFactorToken = String(loginForm.dataset.twoFactorToken || '');
      var twoFactorInput = loginForm.querySelector('[name="two_factor_code"]');
      var backupInput = loginForm.querySelector('[name="two_factor_backup"]');

      if (!pendingTwoFactorToken && (!login || !password)) {
        showLoginError(window.CRM.i18n.t('js.br1.vvedite_login_i_parol_2', 'Введите логин и пароль.'));
        return;
      }
      try {
        var loginEnvelope;
        if (pendingTwoFactorToken) {
          var twoFactorCode = twoFactorInput ? String(twoFactorInput.value || '').trim() : '';
          if (!twoFactorCode) {
            showLoginError(window.CRM.i18n.t('login.two_factor_code_required', 'Введите код подтверждения.'));
            return;
          }
          loginEnvelope = await window.CRM.api.verifyTwoFactor(pendingTwoFactorToken, twoFactorCode, !!(backupInput && backupInput.checked), locale);
        } else {
          loginEnvelope = await window.CRM.api.login(login, password, locale);
          if (loginEnvelope.data && loginEnvelope.data.requires_two_factor) {
            loginForm.dataset.twoFactorToken = String(loginEnvelope.data.login_token || '');
            if (twoFactorField) twoFactorField.classList.remove('d-none');
            if (loginInput) loginInput.disabled = true;
            if (passInput) passInput.disabled = true;
            if (submitBtn) submitBtn.textContent = window.CRM.i18n.t('login.btn_verify_two_factor', 'Подтвердить вход');
            if (twoFactorInput) twoFactorInput.focus();
            return;
          }
        }
        var meEnvelope = await window.CRM.api.me();
        if (typeof window.CRM.api.setPreferredLocale === 'function') {
          window.CRM.api.setPreferredLocale(locale);
        }
        notify(window.CRM.i18n.t('js.br1.vkhod_vypolnen_2', 'Вход выполнен'));

        // External guest (client portal) users have no dashboard/admin access —
        // land them on their projects list instead (see MenuController's
        // external nav allowlist and web/index.php's $externalAllowedRoutes).
        var loggedInUser = meEnvelope && meEnvelope.data ? meEnvelope.data.user : null;
        var isExternalUser = Boolean(loggedInUser && loggedInUser.is_external);
        var defaultRoute = isExternalUser ? 'projects' : 'dashboard';

        var query = new URLSearchParams(window.location.search);
        var returnRoute = query.get('return_route') || query.get('redirect');
        // web/index.php appends ?redirect=<route> when an anonymous visitor hits
        // a protected page, so for an external guest the param can point at an
        // internal-only route (e.g. dashboard) that would 403 right after login.
        // Validate it against the same allowlist web/index.php enforces; fall
        // back to the external landing page (projects) otherwise.
        if (isExternalUser) {
          var externalAllowedRoutes = ['projects', 'project-detail', 'tasks', 'task-detail', 'notifications', 'profile', 'my-earnings'];
          if (!returnRoute || externalAllowedRoutes.indexOf(returnRoute) === -1) {
            returnRoute = '';
          }
        }
        window.location.href = withQuery(returnRoute || defaultRoute);
      } catch (error) {
        var normalized = window.CRM.api && typeof window.CRM.api.normalizeError === 'function'
          ? window.CRM.api.normalizeError(error, window.CRM.i18n.t('js.br1.oshibka_vkhoda_4', 'Ошибка входа'))
          : { message: window.CRM.i18n.t('js.br1.oshibka_vkhoda_5', 'Ошибка входа'), fieldErrors: {} };
        var message = window.CRM.api && typeof window.CRM.api.formatErrorMessage === 'function'
          ? window.CRM.api.formatErrorMessage(normalized, { withRequestId: normalized.isServerError })
          : normalized.message;
        var authErrors = normalized.fieldErrors && Array.isArray(normalized.fieldErrors.auth) ? normalized.fieldErrors.auth : [];
        var uniqueAuthErrors = authErrors.filter(function (item) {
          return String(item || '').trim() !== String(message || '').trim();
        });
        var details = uniqueAuthErrors.length ? ' (' + uniqueAuthErrors.join(', ') + ')' : '';
        showLoginError(message + details);
      }
    }

    // Bind click handler on submit button (most reliable)
    if (submitBtn) {
      submitBtn.addEventListener('click', handleLogin, true);
    }

    // Also bind form submit as backup
    loginForm.addEventListener('submit', handleLogin, true);
    loginForm.dataset.crmLoginBound = '1';
  }

  function initPasswordResetRequestFlow() {
    var form = document.getElementById('passwordResetRequestForm');
    if (!form || !window.CRM.api) return;
    form.addEventListener('submit', async function (e) {
      e.preventDefault();
      hideFormAlert('passwordResetRequestError');
      hideFormAlert('passwordResetRequestSuccess');
      var identifierInput = form.querySelector('[name="identifier"]');
      var identifier = identifierInput ? String(identifierInput.value || '').trim() : '';
      if (!identifier) {
        showFormAlert('passwordResetRequestError', window.CRM.i18n.t('js.br1.ukazhite_login_ili_email', 'Укажите логин или email.'), 'error');
        return;
      }
      try {
        await window.CRM.api.request('api/v1/security/password-reset', {
          method: 'POST',
          auth: false,
          body: { identifier: identifier }
        });
        showFormAlert('passwordResetRequestSuccess', window.CRM.i18n.t('js.br1.zapros_prinyat_esli_polzovatel_sushchestvuet_sbros_bude', 'Запрос принят. Если пользователь существует, сброс будет обработан.'), 'success');
      } catch (error) {
        var normalized = window.CRM.api.normalizeError(error, window.CRM.i18n.t('js.br1.ne_udalos_otpravit_zapros', 'Не удалось отправить запрос'));
        showFormAlert('passwordResetRequestError', window.CRM.api.formatErrorMessage(normalized), 'error');
      }
    });
  }

  function initPasswordResetConfirmFlow() {
    var form = document.getElementById('passwordResetConfirmForm');
    if (!form || !window.CRM.api) return;
    var tokenInput = form.querySelector('[name="reset_token"]');
    if (tokenInput && !tokenInput.value) {
      tokenInput.value = readTokenFromQuery('token') || readTokenFromQuery('reset_token');
    }
    form.addEventListener('submit', async function (e) {
      e.preventDefault();
      hideFormAlert('passwordResetConfirmError');
      hideFormAlert('passwordResetConfirmSuccess');
      var resetToken = tokenInput ? String(tokenInput.value || '').trim() : '';
      var passwordInput = form.querySelector('[name="new_password"]');
      var password = passwordInput ? String(passwordInput.value || '') : '';
      if (!resetToken || !password) {
        showFormAlert('passwordResetConfirmError', window.CRM.i18n.t('js.br1.zapolnite_token_i_novyy_parol', 'Заполните токен и новый пароль.'), 'error');
        return;
      }
      if (isWeakPassword(password)) {
        showFormAlert('passwordResetConfirmError', window.CRM.i18n.t('js.br1.novyy_parol_dolzhen_soderzhat_minimum_8_simvolov', 'Пароль должен содержать не менее 6 символов, включая заглавные и строчные буквы и цифры.'), 'error');
        return;
      }
      try {
        await window.CRM.api.request('api/v1/security/password-reset/confirm', {
          method: 'POST',
          auth: false,
          body: { reset_token: resetToken, new_password: password }
        });
        showFormAlert('passwordResetConfirmSuccess', window.CRM.i18n.t('js.br1.parol_obnovlen_teper_vy_mozhete_voyti_v_sistemu', 'Пароль обновлен. Теперь вы можете войти в систему.'), 'success');
      } catch (error) {
        var normalized = window.CRM.api.normalizeError(error, window.CRM.i18n.t('js.br1.ne_udalos_vypolnit_sbros_parolya', 'Не удалось выполнить сброс пароля'));
        showFormAlert('passwordResetConfirmError', window.CRM.api.formatErrorMessage(normalized), 'error');
      }
    });
  }

  function initInvitationAcceptFlow() {
    var form = document.getElementById('invitationAcceptForm');
    if (!form || !window.CRM.api) return;
    var tokenInput = form.querySelector('[name="invitation_token"]');
    if (tokenInput && !tokenInput.value) {
      tokenInput.value = readTokenFromQuery('token') || readTokenFromQuery('invitation_token');
    }
    form.addEventListener('submit', async function (e) {
      e.preventDefault();
      hideFormAlert('invitationAcceptError');
      hideFormAlert('invitationAcceptSuccess');
      var body = {
        invitation_token: tokenInput ? String(tokenInput.value || '').trim() : '',
        login: String(((form.querySelector('[name="login"]') || {}).value) || '').trim(),
        full_name: String(((form.querySelector('[name="full_name"]') || {}).value) || '').trim(),
        password: String(((form.querySelector('[name="password"]') || {}).value) || '')
      };
      if (!body.invitation_token || !body.login || !body.full_name || !body.password) {
        showFormAlert('invitationAcceptError', window.CRM.i18n.t('js.br1.zapolnite_vse_obyazatelnye_polya', 'Заполните все обязательные поля.'), 'error');
        return;
      }
      if (isWeakPassword(body.password)) {
        showFormAlert('invitationAcceptError', window.CRM.i18n.t('js.br1.parol_dolzhen_soderzhat_minimum_12_simvolov', 'Пароль должен содержать минимум 6 символов, включая заглавные и строчные буквы и цифры.'), 'error');
        return;
      }
      try {
        await window.CRM.api.request('api/v1/security/invitations/accept', {
          method: 'POST',
          auth: false,
          body: body
        });
        showFormAlert('invitationAcceptSuccess', window.CRM.i18n.t('js.br1.priglashenie_prinyato_voydite_v_sistemu_pod_novym_login', 'Приглашение принято. Войдите в систему под новым логином.'), 'success');
      } catch (error) {
        var normalized = window.CRM.api.normalizeError(error, window.CRM.i18n.t('js.br1.ne_udalos_prinyat_priglashenie', 'Не удалось принять приглашение'));
        showFormAlert('invitationAcceptError', window.CRM.api.formatErrorMessage(normalized), 'error');
      }
    });
  }

  function bindLogoutButtons() {
    // Use event delegation for robustness
    if (document.body.dataset.logoutBound !== '1') {
      document.body.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-action="logout"]');
        if (!btn) return;
        e.preventDefault();
        e.stopPropagation();
        function redirectToLogin() {
          // Drop the cached menu layout so the next account that signs in on
          // this browser never sees the previous user's saved menu.
          if (window.CRM && window.CRM.navigation && typeof window.CRM.navigation.clearMenuCache === 'function') {
            try { window.CRM.navigation.clearMenuCache(); } catch (ignore) {}
          }
          window.location.href = withQuery('login');
        }
        if (window.CRM && window.CRM.api && typeof window.CRM.api.logout === 'function') {
          window.CRM.api.logout().then(redirectToLogin).catch(redirectToLogin);
        } else {
          redirectToLogin();
        }
      });
      document.body.dataset.logoutBound = '1';
    }
  }

  function ensureProtectedAccess() {
    var protectedPage = document.body.dataset.protected === '1';

    if (!protectedPage) return true;
    return true;
  }

  async function hydrateSessionUi() {
    var cachedUser = window.CRM.api.getUser();
    if (cachedUser) {
      setSessionUiUser(cachedUser);
      currentUserPublicId = cachedUser.public_id ? String(cachedUser.public_id) : '';
    }

    if (document.body.dataset.protected !== '1') {
      return;
    }

    try {
      var envelope = await window.CRM.api.me();
      var meUser = envelope.data && envelope.data.user ? envelope.data.user : null;
      setSessionUiUser(meUser);
      currentUserPublicId = meUser && meUser.public_id ? String(meUser.public_id) : '';
      await renderImpersonationBanner();
      await loadTaskStatusesDictionary();
    } catch (error) {
      var isAuthError = error && error.envelope && (error.envelope.code === 'UNAUTHORIZED' || error.envelope.status === 401);
      if (!isAuthError) return;
      var activeImpersonation = (window.CRM.api && typeof window.CRM.api.getActiveImpersonation === 'function')
        ? window.CRM.api.getActiveImpersonation()
        : null;
      if (activeImpersonation && activeImpersonation.active) {
        if (typeof window.CRM.api.restoreOriginalSessionAfterImpersonation === 'function') {
          window.CRM.api.restoreOriginalSessionAfterImpersonation();
        }
        window.location.reload();
        return;
      }
      var retryKey = 'crm_me_401_retry_at';
      var lastRetry = window.sessionStorage ? parseInt(window.sessionStorage.getItem(retryKey) || '0', 10) : 0;
      var now = Date.now();
      if (now - lastRetry < 15000) {
        window.CRM.api.clearAuth();
        window.location.href = withQuery('login') + '&return_route=' + encodeURIComponent(getCurrentRoute());
        return;
      }
      window.sessionStorage && window.sessionStorage.setItem(retryKey, String(now));
    }

    if (document.body.dataset.protected === '1') {
      var originalRequest = window.CRM.api.request.bind(window.CRM.api);
      window.CRM.api.request = function (route, opts) {
        return originalRequest(route, opts).catch(function (err) {
          if (err && err.isAuthError) {
        /* auth error — keep session alive */
      }
          throw err;
        });
      };
    }
  }

  async function loadTaskStatusesDictionary(projectPublicId) {
    try {
      var query = {
        scope: 'task',
        is_active: 1,
        limit: 200
      };
      var effectiveProjectId = projectPublicId || (currentTask && currentTask.project_public_id ? String(currentTask.project_public_id) : '');
      if (effectiveProjectId) {
        query.project_public_id = effectiveProjectId;
      }
      var statusesEnvelope = await window.CRM.api.request('api/v1/statuses', {
        query: query
      });
      availableTaskStatuses = window.CRM.api.items(statusesEnvelope).map(function (item) {
        return {
          code: String(item.code || ''),
          title: String(item.title || item.code || ''),
          sort_order: Number(item.sort_order || 0),
          color: normalizeStatusColor(item.color),
          is_closed: item.is_closed,
          progress_percent: (item.progress_percent !== null && item.progress_percent !== undefined && item.progress_percent !== '')
            ? Number(item.progress_percent)
            : null
        };
      }).filter(function (item) {
        return item.code !== '';
      }).sort(function (a, b) {
        return a.sort_order - b.sort_order;
      });
    } catch (e) {
      // Для ограниченных ролей endpoint может быть недоступен, оставляем fallback.
    }
  }

  /**
   * The shared "Client" dictionary now lives in api.js
   * (`window.CRM.loadClientDictionary`) because api.js is loaded on every
   * route while br1.js is enqueued only for a subset of them.
   */

  async function initProjectCreateFlow() {
    var form = document.getElementById('createProjectForm');
    if (!form) return;
    form.setAttribute('novalidate', 'novalidate');

    if (!hasPermission('project.manage')) {
      hideOrDisable('[data-open-modal="createProjectModal"]');
      hideOrDisable('#createProjectForm');
      return;
    }

    function renderProjectCreateOptions() {
      var clientSelect = form.querySelector('[name="client_public_id"]');
      var teamSelect = form.querySelector('[name="team_public_id"]');
      var managerSelect = form.querySelector('[name="manager_user_public_id"]');

      if (clientSelect) {
        var projectPrefill = window._projectClientPrefill || '';
        window._projectClientPrefill = null;
        var currentClient = projectPrefill || String(clientSelect.value || '').trim();
        clientSelect.innerHTML = [window.CRM.i18n.t('js.br1.option_value_bez_klienta_option', '<option value="">Без клиента</option>')].concat(availableClients.map(function (client) {
          return '<option value="' + escapeHtml(client.public_id || '') + '">' + escapeHtml(client.title || client.legal_name || client.public_id || window.CRM.i18n.t('js.br1.klient', 'Клиент')) + '</option>';
        })).join('');
        clientSelect.value = currentClient;
      }

      if (teamSelect) {
        var currentTeam = String(teamSelect.value || '').trim();
        teamSelect.innerHTML = [window.CRM.i18n.t('js.br1.option_value_komanda_ne_naznachena_option', '<option value="">Команда не назначена</option>')].concat(availableTeams.map(function (team) {
          return '<option value="' + escapeHtml(team.public_id || '') + '">' + escapeHtml(team.title || team.name || team.public_id || window.CRM.i18n.t('js.br1.komanda', 'Команда')) + '</option>';
        })).join('');
        teamSelect.value = currentTeam;
      }

      if (managerSelect) {
        var currentManager = String(managerSelect.value || '').trim();
        managerSelect.innerHTML = [window.CRM.i18n.t('js.br1.option_value_bez_menedzhera_option', '<option value="">Без менеджера</option>')].concat(availableUsers.map(function (user) {
          return '<option value="' + escapeHtml(user.public_id || '') + '">' + escapeHtml(user.full_name || user.login || user.public_id || window.CRM.i18n.t('js.br1.polzovatel_2', 'Пользователь')) + '</option>';
        })).join('');
        managerSelect.value = currentManager;
      }
    }

    async function ensureProjectCreateDictionaries() {
      var pClients = availableClients.length === 0
        ? (typeof window.CRM.loadClientDictionary === 'function' ? window.CRM.loadClientDictionary() : Promise.resolve([]))
            .then(function (items) { availableClients = Array.isArray(items) ? items : []; })
            .catch(function () { availableClients = []; })
        : Promise.resolve();

      var pTeams = availableTeams.length === 0
        ? window.CRM.api.request('api/v1/teams', { query: { limit: 200 } })
            .then(function (res) { availableTeams = window.CRM.api.items(res); })
            .catch(function () { availableTeams = []; })
        : Promise.resolve();

      var pUsers = availableUsers.length === 0
        ? window.CRM.api.request('api/v1/users', { query: { limit: 200, is_active: 1 } })
            .then(function (res) { availableUsers = window.CRM.api.items(res); })
            .catch(function () { availableUsers = []; })
        : Promise.resolve();

      await Promise.all([pClients, pTeams, pUsers]);
      renderProjectCreateOptions();
    }

    var modal = document.getElementById('createProjectModal');
    if (modal && modal.dataset.boundCreateProject !== '1') {
      modal.addEventListener('show.bs.modal', function () {
        ensureProjectCreateDictionaries().then(function () {
          /* Re-apply prefill after dictionaries load in case the async
             render cycle cleared the client select value. */
          setTimeout(function () {
            if (!window._projectClientPrefill) return;
            var cs = modal.querySelector('[name="client_public_id"]');
            if (cs && window._projectClientPrefill) {
              cs.value = window._projectClientPrefill;
            }
          }, 150);
        });
      });
      modal.addEventListener('hidden.bs.modal', function () {
        window._projectClientPrefill = null;
      });
      modal.dataset.boundCreateProject = '1';

      /* Late-open guard: same race as the create-task modal — the delegated
         click handler may open this modal before session hydration finishes,
         so its show.bs.modal dictionary loader is not yet bound. Populate the
         client/team/manager selects if the modal is already visible. */
      if (modal.classList.contains('show')) {
        ensureProjectCreateDictionaries();
      }
    }

    if (form.dataset.bound === '1') return;
    function clearProjectCreateErrors() {
      form.querySelectorAll('.is-invalid').forEach(function (node) {
        node.classList.remove('is-invalid');
      });
      form.querySelectorAll('[data-project-create-error]').forEach(function (node) {
        node.remove();
      });
    }

    function showProjectCreateError(field, message) {
      if (!field) return;
      field.classList.add('is-invalid');
      var errorNode = document.createElement('div');
      errorNode.className = 'invalid-feedback d-block';
      errorNode.setAttribute('data-project-create-error', '1');
      errorNode.textContent = message;
      field.insertAdjacentElement('afterend', errorNode);
    }

    form.addEventListener('submit', async function (e) {
      e.preventDefault();
      clearProjectCreateErrors();

      var titleEl = form.querySelector('[name="title"]');
      var clientEl = form.querySelector('[name="client_public_id"]');
      var teamEl = form.querySelector('[name="team_public_id"]');
      var managerEl = form.querySelector('[name="manager_user_public_id"]');
      var statusEl = form.querySelector('[name="status"]');
      var priorityEl = form.querySelector('[name="priority"]');
      var descEl = form.querySelector('[name="description"]');
      var submitBtn = form.querySelector('[type="submit"]');

      var title = titleEl ? titleEl.value.trim() : '';
      if (!title) {
        showProjectCreateError(titleEl, window.CRM.i18n.t('js.br1.vvedite_nazvanie_proekta', 'Введите название проекта'));
        notify(window.CRM.i18n.t('js.br1.vvedite_nazvanie_proekta_2', 'Введите название проекта'), 'warning');
        return;
      }

      if (submitBtn) submitBtn.disabled = true;
      try {
        var createEnvelope = await window.CRM.api.request('api/v1/projects', {
          method: 'POST',
          headers: {
            'X-Idempotency-Key': window.CRM.api.createIdempotencyKey('web-project')
          },
          body: {
            title: title,
            description: descEl ? descEl.value.trim() : '',
            client_public_id: clientEl ? String(clientEl.value || '').trim() : '',
            team_public_id: teamEl ? String(teamEl.value || '').trim() : '',
            manager_user_public_id: managerEl ? String(managerEl.value || '').trim() : '',
            status: statusEl ? String(statusEl.value || 'active') : 'active',
            priority: priorityEl ? String(priorityEl.value || 'normal') : 'normal',
            planned_start_date: (function () {
              var el = form.querySelector('[name="planned_start_date"]');
              return el ? String(el.value || '').trim() : '';
            }()),
            planned_end_date: (function () {
              var el = form.querySelector('[name="planned_end_date"]');
              return el ? String(el.value || '').trim() : '';
            }()),
            task_key_prefix: (function () {
              var prefixEl = form.querySelector('[name="task_key_prefix"]');
              return prefixEl ? String(prefixEl.value || '').trim() : '';
            }())
          }
        });
        var createdProject = extractProjectPayload(createEnvelope);
        if (createdProject && createdProject.public_id) {
          availableProjects = availableProjects.filter(function (item) {
            return String(item.public_id || '') !== String(createdProject.public_id);
          });
          availableProjects.push(createdProject);

          var quickProjectTarget = window._quickProjectTargetSelect;
          if (quickProjectTarget) {
            var projectOptionExists = Array.prototype.some.call(quickProjectTarget.options, function (option) {
              return String(option.value || '') === String(createdProject.public_id);
            });
            if (!projectOptionExists) {
              var projectOption = document.createElement('option');
              projectOption.value = String(createdProject.public_id);
              projectOption.textContent = String(createdProject.title || createdProject.public_id);
              quickProjectTarget.appendChild(projectOption);
            }
            quickProjectTarget.value = String(createdProject.public_id);
            quickProjectTarget.dispatchEvent(new Event('change', { bubbles: true }));
            window._quickProjectTargetSelect = null;
          }
        }

        notify(window.CRM.i18n.t('js.br1.proekt_sozdan', 'Проект создан'));
        if (window.bootstrap && modal) {
          window.bootstrap.Modal.getOrCreateInstance(modal).hide();
        }
        form.reset();
        if (statusEl) statusEl.value = 'active';
        if (priorityEl) priorityEl.value = 'normal';

        if (window.CRM.pageApiBindings && typeof window.CRM.pageApiBindings.refreshCurrentPage === 'function') {
          window.CRM.pageApiBindings.refreshCurrentPage();
        }
      } catch (error) {
        var envelope = error && error.envelope ? error.envelope : null;
        var errors = envelope && envelope.errors && typeof envelope.errors === 'object' ? envelope.errors : {};
        if (errors.title) {
          showProjectCreateError(titleEl, Array.isArray(errors.title) ? String(errors.title[0] || window.CRM.i18n.t('js.br1.proverte_nazvanie_proekta', 'Проверьте название проекта')) : String(errors.title));
        }
        notify((envelope && envelope.message) || window.CRM.i18n.t('js.br1.ne_udalos_sozdat_proekt', 'Не удалось создать проект'), 'error');
      } finally {
        if (submitBtn) submitBtn.disabled = false;
      }
    });
    form.dataset.bound = '1';
  }

  function renderCreateTaskProjectOptions() {
    var modal = document.getElementById('createTaskModal');
    if (!modal) return;

    var projectSelect = modal.querySelector('select[name="project_public_id"]');
    if (!projectSelect) return;

    var currentValue = projectSelect.value || '';
    var options = [window.CRM.i18n.t('js.br1.option_value_bez_proekta_option', '<option value="">Без проекта</option>')].concat(availableProjects.map(function (project) {
      return '<option value="' + escapeHtml(project.public_id || '') + '">' + escapeHtml(project.title || project.public_id || '') + '</option>';
    }));
    projectSelect.innerHTML = options.join('');
    projectSelect.value = currentValue;
  }

  function renderCreateTaskAssigneeOptions() {
    var modal = document.getElementById('createTaskModal');
    if (!modal) return;

    var assigneeSelect = modal.querySelector('select[name="assignee_user_public_id"]');
    if (!assigneeSelect) return;

    var currentValue = assigneeSelect.value || '';
    var options = [window.CRM.i18n.t('js.br1.option_value_ne_naznachen_option', '<option value="">Не назначен</option>')].concat(availableUsers.map(function (user) {
      return '<option value="' + escapeHtml(user.public_id || '') + '">' + escapeHtml(user.full_name || user.login || user.public_id || '') + '</option>';
    }));
    assigneeSelect.innerHTML = options.join('');
    assigneeSelect.value = currentValue;
  }

  function renderCreateTaskStatusOptions() {
    var modal = document.getElementById('createTaskModal');
    if (!modal) return;

    var statusSelect = modal.querySelector('select[name="status"]');
    if (!statusSelect) return;

    var currentValue = statusSelect.value || 'new';
    var source = availableTaskStatuses.length ? availableTaskStatuses : [
      { code: 'new', title: window.CRM.i18n.t('js.br1.novaya', 'Новая') },
      { code: 'in_progress', title: window.CRM.i18n.t('js.br1.v_rabote_2', 'В работе') },
      { code: 'blocked', title: window.CRM.i18n.t('js.br1.zablokirovana', 'Заблокирована') },
      { code: 'done', title: window.CRM.i18n.t('js.br1.zavershena', 'Завершена') }
    ];

    statusSelect.innerHTML = source.map(function (status) {
      return '<option value="' + escapeHtml(status.code || '') + '">' + escapeHtml(status.title || status.code || '') + '</option>';
    }).join('');
    statusSelect.value = currentValue && source.some(function (status) { return String(status.code || '') === String(currentValue); }) ? currentValue : 'new';
  }

  function renderCreateTaskTagOptions() {
    var modal = document.getElementById('createTaskModal');
    if (!modal) return;

    var tagsSelect = modal.querySelector('select[name="tag_public_ids"]');
    if (!tagsSelect) return;

    var selectedValues = Array.prototype.slice.call(tagsSelect.selectedOptions || []).map(function (option) {
      return String(option.value || '');
    });

    tagsSelect.innerHTML = availableTags.map(function (tag) {
      var value = String(tag.public_id || '');
      var selected = selectedValues.indexOf(value) >= 0 ? ' selected' : '';
      return '<option value="' + escapeHtml(value) + '"' + selected + '>' + escapeHtml(tag.title || value) + '</option>';
    }).join('');
  }

  async function ensureCreateTaskDictionaries() {
    var pProjects = availableProjects.length === 0
      ? window.CRM.api.request('api/v1/projects', { query: { limit: 100 } })
          .then(function (res) { availableProjects = window.CRM.api.items(res); })
          .catch(function () { availableProjects = []; })
      : Promise.resolve();

    var pUsers = availableUsers.length === 0
      ? window.CRM.api.request('api/v1/tasks/assignee-options', { query: { limit: 500 } })
          .then(function (res) { availableUsers = window.CRM.api.items(res); })
          .catch(function () { availableUsers = []; })
      : Promise.resolve();

    var pTags = availableTags.length === 0
      ? window.CRM.api.request('api/v1/tags', { query: { limit: 100 } })
          .then(function (res) { availableTags = window.CRM.api.items(res); })
          .catch(function () { availableTags = []; })
      : Promise.resolve();

    var pClients = availableClients.length === 0
      ? (typeof window.CRM.loadClientDictionary === 'function' ? window.CRM.loadClientDictionary() : Promise.resolve([]))
          .then(function (items) { availableClients = Array.isArray(items) ? items : []; })
          .catch(function () { availableClients = []; })
      : Promise.resolve();

    var pStatuses = availableTaskStatuses.length === 0
      ? loadTaskStatusesDictionary().catch(function () {})
      : Promise.resolve();

    await Promise.all([pProjects, pUsers, pTags, pClients, pStatuses]);

    renderCreateTaskProjectOptions();
    renderCreateTaskClientOptions();
    renderCreateTaskAssigneeOptions();
    renderCreateTaskStatusOptions();
    renderCreateTaskTagOptions();
  }

  function renderCreateTaskClientOptions() {
    var modal = document.getElementById('createTaskModal');
    if (!modal) return;

    var clientSelect = modal.querySelector('select[name="client_public_id"]');
    if (!clientSelect) return;

    var currentValue = clientSelect.value || '';
    var options = [window.CRM.i18n.t('js.br1.option_value_bez_klienta_2', '<option value="">Без клиента</option>')].concat(availableClients.map(function (client) {
      return '<option value="' + escapeHtml(client.public_id || '') + '">' + escapeHtml(client.title || client.legal_name || client.public_id || window.CRM.i18n.t('js.br1.klient', 'Клиент')) + '</option>';
    }));
    clientSelect.innerHTML = options.join('');
    clientSelect.value = currentValue;
  }

  function applyCreateTaskPrefill() {
    var modal = document.getElementById('createTaskModal');
    if (!modal) return;

    // Full prefill object (used when opening the modal from a chat message or
    // any other rich entry point): { title, description, project_public_id,
    // client_public_id, assignee_user_public_id, source_type, source_id,
    // source_url, source_payload_json }.
    var prefill = window._taskCreatePrefill || null;
    var legacyClient = window._taskClientPrefill || '';
    window._taskCreatePrefill = null;
    window._taskClientPrefill = null;
    if (!prefill && !legacyClient) return;

    var form = modal.querySelector('#createTaskForm');
    var titleInput = form ? form.querySelector('[name="title"]') : null;
    var descInput = form ? form.querySelector('[name="description"]') : null;
    var projectSelect = form ? form.querySelector('select[name="project_public_id"]') : null;
    var clientSelect = form ? form.querySelector('select[name="client_public_id"]') : null;

    if (prefill && prefill.title && titleInput) titleInput.value = String(prefill.title);
    if (prefill && prefill.description && descInput) {
      descInput.value = String(prefill.description);
      refreshVisualEditors(form, true);
    }
    if (prefill && prefill.project_public_id && projectSelect) {
      projectSelect.value = String(prefill.project_public_id);
      if (projectSelect.dataset && projectSelect.dataset.searchable === '1') {
        projectSelect.dispatchEvent(new Event('change', { bubbles: true }));
      }
    }
    var client = legacyClient || (prefill && prefill.client_public_id ? String(prefill.client_public_id) : '');
    if (client && clientSelect) {
      clientSelect.value = client;
      if (clientSelect.dataset && clientSelect.dataset.searchable === '1') {
        clientSelect.dispatchEvent(new Event('change', { bubbles: true }));
      }
    }

    // A hand-over task knows who receives the work before it exists (the dashboard's
    // rebalancing advice opens this modal prefilled), so the assignee travels too.
    var assigneeSelect = form ? form.querySelector('select[name="assignee_user_public_id"]') : null;
    var assignee = prefill && prefill.assignee_user_public_id ? String(prefill.assignee_user_public_id) : '';
    if (assignee && assigneeSelect) {
      assigneeSelect.value = assignee;
      if (assigneeSelect.dataset && assigneeSelect.dataset.searchable === '1') {
        assigneeSelect.dispatchEvent(new Event('change', { bubbles: true }));
      }
    }

    // Carry the optional source-link (e.g. chat message) into the submit payload.
    pendingTaskSource = prefill ? {
      source_type: prefill.source_type || null,
      source_id: prefill.source_id || null,
      source_url: prefill.source_url || null,
      source_payload_json: prefill.source_payload_json || null
    } : null;
  }

  function primeCreateTaskDefaults() {
    var modal = document.getElementById('createTaskModal');
    if (!modal) return;

    var form = modal.querySelector('#createTaskForm');
    if (!form) return;

    form.reset();

    var titleIn = form.querySelector('[name="title"]');
    if (titleIn) {
      titleIn.value = '';
      titleIn.classList.remove('is-invalid');
      var feedback = titleIn.parentNode ? titleIn.parentNode.querySelector('.invalid-feedback') : null;
      if (feedback) feedback.remove();
    }

    var descIn = form.querySelector('[name="description"]');
    if (descIn) {
      setVisualEditorTextareaValue(descIn, '');
    }

    var projectSelect = form.querySelector('select[name="project_public_id"]');
    var clientSelect = form.querySelector('select[name="client_public_id"]');
    var statusSelect = form.querySelector('select[name="status"]');
    var prioritySelect = form.querySelector('select[name="priority"]');
    var assigneeSelect = form.querySelector('select[name="assignee_user_public_id"]');
    var tagsSelect = form.querySelector('select[name="tag_public_ids"]');
    var startInput = form.querySelector('input[name="start_at"]');
    var dueInput = form.querySelector('input[name="due_at"]');
    var endInput = form.querySelector('input[name="end_at"]');
    var routeProjectId = getProjectPublicIdFromUrl();

    if (projectSelect) {
      projectSelect.value = routeProjectId || '';
    }
    if (clientSelect) {
      clientSelect.value = '';
    }
    if (statusSelect) {
      statusSelect.value = 'new';
    }
    if (prioritySelect) {
      prioritySelect.value = 'normal';
    }
    if (assigneeSelect) {
      assigneeSelect.value = '';
    }
    if (tagsSelect) {
      Array.prototype.slice.call(tagsSelect.options).forEach(function (opt) {
        opt.selected = false;
      });
      if (window.jQuery && window.jQuery(tagsSelect).hasClass('select2-hidden-accessible')) {
        window.jQuery(tagsSelect).val(null).trigger('change');
      }
    }
    if (startInput) {
      startInput.value = '';
    }
    if (dueInput) {
      dueInput.value = '';
    }
    if (endInput) {
      endInput.value = '';
    }
  }

  function enhanceClientSelects() {
    // ТЗ 3.1: кнопка «+ Создать» рядом с селектом клиента (формы проекта и задачи).
    if (!hasPermission('client.manage')) return;
    document.querySelectorAll('select[name="client_public_id"]').forEach(function (select) {
      if (!select || select.dataset.quickEnhanced === '1') return;
      if (!select.closest('form')) return;
      select.dataset.quickEnhanced = '1';
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'btn btn-sm crm-btn-secondary crm-quick-client-btn mt-1';
      btn.setAttribute('data-quick-client-create', '1');
      btn.title = window.CRM.i18n.t('js.br1.quick_client_btn_aria', 'Создать клиента');
      btn.textContent = window.CRM.i18n.t('js.br1.quick_client_btn', '+ Создать');
      select.insertAdjacentElement('afterend', btn);
    });
  }

  function enhanceProjectSelects() {
    // Быстрое создание проекта закрывает сценарий «новая задача → новый проект».
    if (!hasPermission('project.manage')) return;
    document.querySelectorAll('#createTaskForm select[name="project_public_id"]').forEach(function (select) {
      if (!select || select.dataset.quickProjectEnhanced === '1') return;
      select.dataset.quickProjectEnhanced = '1';
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'btn btn-sm crm-btn-secondary crm-quick-project-btn mt-1';
      btn.setAttribute('data-quick-project-create', '1');
      btn.title = window.CRM.i18n.t('js.br1.quick_project_btn_aria', 'Создать проект');
      btn.textContent = window.CRM.i18n.t('js.br1.quick_project_btn', '+ Создать');
      select.insertAdjacentElement('afterend', btn);
    });
  }

  function initQuickProjectCreate() {
    if (window._quickProjectBound === '1') return;
    window._quickProjectBound = '1';

    document.addEventListener('click', function (e) {
      var trigger = e.target.closest('[data-quick-project-create]');
      if (!trigger) return;
      e.preventDefault();
      if (!hasPermission('project.manage')) {
        notify(window.CRM.i18n.t('js.br1.quick_project_no_perm', 'Недостаточно прав для создания проекта'), 'warning');
        return;
      }
      var taskForm = trigger.closest('form');
      var targetSelect = taskForm ? taskForm.querySelector('select[name="project_public_id"]') : null;
      if (!targetSelect) return;
      window._quickProjectTargetSelect = targetSelect;
      // If the task already has a client, carry it into the project form.
      window._projectClientPrefill = String((taskForm.querySelector('select[name="client_public_id"]') || {}).value || '').trim();

      var modalEl = document.getElementById('createProjectModal');
      if (modalEl && window.bootstrap && window.bootstrap.Modal) {
        window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
      }
    });

    var modalEl = document.getElementById('createProjectModal');
    if (modalEl && modalEl.dataset.quickProjectBound !== '1') {
      modalEl.addEventListener('hidden.bs.modal', function () {
        window._quickProjectTargetSelect = null;
        window._projectClientPrefill = null;
      });
      modalEl.dataset.quickProjectBound = '1';
    }
  }

  function syncQuickClientTypeOptions(quickForm) {
    var typeSelect = quickForm ? quickForm.querySelector('select[name="client_type"]') : null;
    if (!typeSelect) return;

    // The counterparties module owns the "organization" type; the client endpoint
    // only knows the three person/company types. Offer the option here too, but
    // only for actors that may actually create one — without counterparty.manage
    // the client dictionary holds no organizations either, so the option would
    // only lead to a 403.
    var allowOrganization = hasPermission('counterparty.manage');
    var option = typeSelect.querySelector('option[value="organization"]');
    if (allowOrganization && !option) {
      option = document.createElement('option');
      option.value = 'organization';
      option.textContent = window.CRM.i18n.t('counterparties.type_organization', 'Organization');
      typeSelect.appendChild(option);
    } else if (!allowOrganization && option) {
      option.parentNode.removeChild(option);
    }
    if (typeSelect.value === 'organization' && !allowOrganization) {
      typeSelect.value = 'individual';
    }
  }

  function initQuickClientCreate() {
    if (window._quickClientBound === '1') return;
    window._quickClientBound = '1';

    document.addEventListener('click', function (e) {
      var trigger = e.target.closest('[data-quick-client-create]');
      if (!trigger) return;
      e.preventDefault();
      if (!hasPermission('client.manage')) {
        notify(window.CRM.i18n.t('js.br1.quick_client_no_perm', 'Недостаточно прав для создания клиента'), 'warning');
        return;
      }
      var form = trigger.closest('form');
      var targetSelect = form ? form.querySelector('select[name="client_public_id"]') : null;
      if (!targetSelect) return;
      window._quickClientTargetSelect = targetSelect;

      var quickForm = document.getElementById('quickClientCreateForm');
      if (quickForm) quickForm.reset();
      syncQuickClientTypeOptions(quickForm);
      var modalEl = document.getElementById('quickClientCreateModal');
      if (modalEl) {
        var clearTarget = function () { window._quickClientTargetSelect = null; };
        modalEl.removeEventListener('hidden.bs.modal', clearTarget);
        modalEl.addEventListener('hidden.bs.modal', clearTarget);
        if (window.bootstrap && window.bootstrap.Modal) {
          window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }
      }
    });

    var quickForm = document.getElementById('quickClientCreateForm');
    if (quickForm && quickForm.dataset.bound !== '1') {
      quickForm.addEventListener('submit', async function (ev) {
        ev.preventDefault();
        var titleInput = quickForm.querySelector('[name="title"]');
        var title = titleInput ? String(titleInput.value || '').trim() : '';
        if (!title) {
          notify(window.CRM.i18n.t('js.br1.vvedite_nazvanie_klienta', 'Введите название клиента'), 'warning');
          return;
        }
        var typeInput = quickForm.querySelector('[name="client_type"]');
        var emailInput = quickForm.querySelector('[name="email"]');
        var phoneInput = quickForm.querySelector('[name="phone"]');
        var submitBtn = quickForm.querySelector('[type="submit"]');
        var clientType = typeInput ? String(typeInput.value || 'individual') : 'individual';
        // "organization" lives in the counterparties module: create it through the
        // same endpoint the counterparties page uses, so the row gets a cp_ id and
        // opens on the counterparty detail page (the client detail form only knows
        // the three person/company types).
        var isOrganization = clientType === 'organization';
        if (isOrganization && !hasPermission('counterparty.manage')) {
          notify(window.CRM.i18n.t('js.br1.quick_client_no_perm', 'Недостаточно прав для создания клиента'), 'warning');
          return;
        }
        if (submitBtn) submitBtn.disabled = true;
        try {
          var payload = {
            title: title,
            email: emailInput ? String(emailInput.value || '').trim() : '',
            phone: phoneInput ? String(phoneInput.value || '').trim() : ''
          };
          if (isOrganization) {
            payload.counterparty_type = 'organization';
          } else {
            payload.client_type = clientType;
          }
          var envelope = await window.CRM.api.request(isOrganization ? 'api/v1/counterparties' : 'api/v1/clients', {
            method: 'POST',
            headers: {
              'X-Idempotency-Key': window.CRM.api.createIdempotencyKey('web-client')
            },
            body: payload
          });
          var client = (envelope && envelope.data && (envelope.data.client || envelope.data.counterparty)) || {};
          var clientPublicId = String(client.public_id || '');
          var targetSelect = window._quickClientTargetSelect;
          window._quickClientTargetSelect = null;
          if (clientPublicId && targetSelect) {
            var exists = Array.prototype.some.call(targetSelect.options, function (opt) { return String(opt.value || '') === clientPublicId; });
            if (!exists) {
              var opt = document.createElement('option');
              opt.value = clientPublicId;
              opt.textContent = client.title || client.legal_name || clientPublicId;
              targetSelect.appendChild(opt);
            }
            targetSelect.value = clientPublicId;
            if (targetSelect.dataset && targetSelect.dataset.searchable === '1') {
              targetSelect.dispatchEvent(new Event('change', { bubbles: true }));
            }
          }
          if (typeof availableClients !== 'undefined' && Array.isArray(availableClients)) {
            availableClients = availableClients.filter(function (item) {
              return String(item.public_id || '') !== clientPublicId;
            });
            availableClients.push(client);
          }
          var modalEl = document.getElementById('quickClientCreateModal');
          if (modalEl && window.bootstrap && window.bootstrap.Modal) {
            window.bootstrap.Modal.getOrCreateInstance(modalEl).hide();
          }
          notify(window.CRM.i18n.t('js.br1.quick_client_created', 'Клиент создан'));
        } catch (error) {
          var envelope = error && error.envelope ? error.envelope : null;
          notify((envelope && envelope.message) || window.CRM.i18n.t('js.br1.quick_client_error', 'Не удалось создать клиента'), 'error');
        } finally {
          if (submitBtn) submitBtn.disabled = false;
        }
      });
      quickForm.dataset.bound = '1';
    }
  }

  function initTaskCreateFlow() {
    var modal = document.getElementById('createTaskModal');
    var form = document.getElementById('createTaskForm');
    if (!hasPermission('task.manage')) {
      hideOrDisable('[data-open-modal="createTaskModal"]');
      hideOrDisable('#createTaskModal');
      return;
    }

    if (modal && form) {
      if (form.dataset.bound === '1') {
        return;
      }

      var DRAFT_KEY = 'crm_draft_task_create';
      var isSubmittingTask = false;
      var draftTimer = null;

      function clearTaskCreateDraft() {
        if (draftTimer) {
          clearTimeout(draftTimer);
          draftTimer = null;
        }
        try {
          localStorage.removeItem(DRAFT_KEY);
        } catch (e) {}
        var notice = form.querySelector('#createTaskDraftAlert');
        if (notice) notice.remove();
      }

      function saveTaskCreateDraft() {
        if (isSubmittingTask) return;
        try {
          var titleIn = form.querySelector('[name="title"]');
          var descIn = form.querySelector('[name="description"]');
          var projIn = form.querySelector('[name="project_public_id"]');
          var clientIn = form.querySelector('[name="client_public_id"]');
          var statusIn = form.querySelector('[name="status"]');
          var priorIn = form.querySelector('[name="priority"]');
          var assignIn = form.querySelector('[name="assignee_user_public_id"]');
          var startIn = form.querySelector('[name="start_at"]');
          var dueIn = form.querySelector('[name="due_at"]');

          var titleVal = titleIn ? String(titleIn.value || '').trim() : '';
          var rawDesc = descIn ? getVisualEditorTextareaValue(descIn).trim() : '';
          var descVal = isRichTextEmpty(rawDesc) ? '' : rawDesc;

          if (!titleVal && !descVal) {
            localStorage.removeItem(DRAFT_KEY);
            return;
          }

          var draft = {
            title: titleVal,
            description: descVal,
            project_public_id: projIn ? projIn.value : '',
            client_public_id: clientIn ? clientIn.value : '',
            status: statusIn ? statusIn.value : 'new',
            priority: priorIn ? priorIn.value : 'normal',
            assignee_user_public_id: assignIn ? assignIn.value : '',
            start_at: startIn ? startIn.value : '',
            due_at: dueIn ? dueIn.value : '',
            updated_at: Date.now()
          };
          localStorage.setItem(DRAFT_KEY, JSON.stringify(draft));
        } catch (e) {
          // ignore storage issues
        }
      }

      function scheduleSaveTaskCreateDraft() {
        if (isSubmittingTask || !modal.classList.contains('show')) return;
        if (draftTimer) clearTimeout(draftTimer);
        draftTimer = setTimeout(saveTaskCreateDraft, 350);
      }

      form.addEventListener('input', scheduleSaveTaskCreateDraft);
      form.addEventListener('change', scheduleSaveTaskCreateDraft);

      function restoreTaskCreateDraft() {
        if (isSubmittingTask) return false;
        try {
          var raw = localStorage.getItem(DRAFT_KEY);
          if (!raw) return false;
          var draft = JSON.parse(raw);
          if (!draft) return false;
          var hasTitle = draft.title && String(draft.title).trim() !== '';
          var hasDesc = draft.description && !isRichTextEmpty(draft.description);
          if (!hasTitle && !hasDesc) return false;

          var titleIn = form.querySelector('[name="title"]');
          var descIn = form.querySelector('[name="description"]');
          var projIn = form.querySelector('[name="project_public_id"]');
          var clientIn = form.querySelector('[name="client_public_id"]');
          var statusIn = form.querySelector('[name="status"]');
          var priorIn = form.querySelector('[name="priority"]');
          var assignIn = form.querySelector('[name="assignee_user_public_id"]');
          var startIn = form.querySelector('[name="start_at"]');
          var dueIn = form.querySelector('[name="due_at"]');

          if (titleIn && !titleIn.value && hasTitle) titleIn.value = draft.title;
          if (descIn && hasDesc) {
            try {
              setVisualEditorTextareaValue(descIn, draft.description);
            } catch (err) {
              descIn.value = draft.description;
            }
          }
          if (projIn && draft.project_public_id && !projIn.value) projIn.value = draft.project_public_id;
          if (clientIn && draft.client_public_id && !clientIn.value) clientIn.value = draft.client_public_id;
          if (statusIn && draft.status) statusIn.value = draft.status;
          if (priorIn && draft.priority) priorIn.value = draft.priority;
          if (assignIn && draft.assignee_user_public_id && !assignIn.value) assignIn.value = draft.assignee_user_public_id;
          if (startIn && draft.start_at) startIn.value = draft.start_at;
          if (dueIn && draft.due_at) dueIn.value = draft.due_at;

          var existingAlert = form.querySelector('#createTaskDraftAlert');
          if (!existingAlert) {
            var alertDiv = document.createElement('div');
            alertDiv.id = 'createTaskDraftAlert';
            alertDiv.className = 'alert alert-info py-1 px-2 d-flex justify-content-between align-items-center mb-2 small';
            var timeStr = '';
            if (draft.updated_at) {
              try {
                var d = new Date(draft.updated_at);
                timeStr = ' (' + d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) + ')';
              } catch (e) {}
            }
            alertDiv.innerHTML = '<span><i class="fa-solid fa-clock-rotate-left me-1" aria-hidden="true"></i></span>'
              + '<button type="button" class="btn btn-sm btn-link p-0 text-decoration-none" id="discardTaskDraftBtn"></button>';
            alertDiv.firstElementChild.appendChild(document.createTextNode(window.CRM.i18n.t(
              'visual_editor.task_draft_restored', 'Восстановлен несохранённый черновик задачи'
            ) + timeStr));
            form.insertBefore(alertDiv, form.firstChild);
            var discardBtn = alertDiv.querySelector('#discardTaskDraftBtn');
            if (discardBtn) {
              discardBtn.textContent = window.CRM.i18n.t('visual_editor.task_draft_clear', 'Очистить');
              discardBtn.addEventListener('click', function () {
                clearTaskCreateDraft();
                primeCreateTaskDefaults();
              });
            }
          }
          return true;
        } catch (e) {
          return false;
        }
      }

      modal.addEventListener('show.bs.modal', async function () {
        primeCreateTaskDefaults();
        applyCreateTaskPrefill();
        restoreTaskCreateDraft();

        await ensureCreateTaskDictionaries();

        applyCreateTaskPrefill();
        restoreTaskCreateDraft();
      });

      modal.addEventListener('hidden.bs.modal', function () {
        window._taskClientPrefill = null;
        window._taskCreatePrefill = null;
        pendingTaskSource = null;
        if (draftTimer) {
          clearTimeout(draftTimer);
          draftTimer = null;
        }
        if (isSubmittingTask) {
          clearTaskCreateDraft();
        } else {
          saveTaskCreateDraft();
        }
        var notice = form.querySelector('#createTaskDraftAlert');
        if (notice) notice.remove();
        primeCreateTaskDefaults();
      });

      if (modal.classList.contains('show')) {
        primeCreateTaskDefaults();
        applyCreateTaskPrefill();
        restoreTaskCreateDraft();
        ensureCreateTaskDictionaries().then(function () {
          applyCreateTaskPrefill();
          restoreTaskCreateDraft();
        });
      }

      form.addEventListener('submit', async function (e) {
        if (e.defaultPrevented) return;
        if (window.CRM && window.CRM.VisualEditor) {
          if (typeof window.CRM.VisualEditor.hasPendingUploads === 'function' && window.CRM.VisualEditor.hasPendingUploads(form)) {
            e.preventDefault();
            notify(window.CRM.i18n ? window.CRM.i18n.t('visual_editor.wait_for_uploads', 'Пожалуйста, дождитесь окончания загрузки изображений...') : 'Пожалуйста, дождитесь окончания загрузки изображений...', 'warning');
            return;
          }
          if (typeof window.CRM.VisualEditor.hasUploadErrors === 'function' && window.CRM.VisualEditor.hasUploadErrors(form)) {
            e.preventDefault();
            notify(window.CRM.i18n ? window.CRM.i18n.t('visual_editor.resolve_upload_errors', 'Пожалуйста, повторите загрузку или удалите ошибочное изображение') : 'Пожалуйста, повторите загрузку или удалите ошибочное изображение', 'warning');
            return;
          }
        }
        e.preventDefault();

        var titleInput = form.querySelector('[name="title"]');
        var startInput = form.querySelector('[name="start_at"]');
        var dueInput = form.querySelector('[name="due_at"]');
        var endInput = form.querySelector('[name="end_at"]');
        var descInput = form.querySelector('[name="description"]');
        var projectSelect = form.querySelector('[name="project_public_id"]');
        var clientSelect = form.querySelector('[name="client_public_id"]');
        var statusSelect = form.querySelector('[name="status"]');
        var prioritySelect = form.querySelector('[name="priority"]');
        var assigneeSelect = form.querySelector('[name="assignee_user_public_id"]');
        var tagsSelect = form.querySelector('[name="tag_public_ids"]');
        var submitBtn = form.querySelector('.crm-btn-primary');

        var title = titleInput ? titleInput.value.trim() : '';
        if (!title) {
          if (titleInput) {
            titleInput.classList.add('is-invalid');
            var feedback = titleInput.parentNode.querySelector('.invalid-feedback');
            if (!feedback) {
              feedback = document.createElement('div');
              feedback.className = 'invalid-feedback';
              feedback.textContent = window.CRM.i18n ? window.CRM.i18n.t('js.br1.vvedite_nazvanie_zadachi', 'Введите название задачи') : 'Введите название задачи';
              titleInput.parentNode.appendChild(feedback);
            }
            titleInput.focus();
            titleInput.addEventListener('input', function onInput() {
              titleInput.classList.remove('is-invalid');
              titleInput.removeEventListener('input', onInput);
            });
          }
          notify(window.CRM.i18n.t('js.br1.vvedite_nazvanie_zadachi', 'Введите название задачи'), 'warning');
          return;
        }
        if (!hasPermission('task.manage')) {
          return;
        }

        isSubmittingTask = true;
        if (draftTimer) {
          clearTimeout(draftTimer);
          draftTimer = null;
        }

        var selectedAssigneePublicId = assigneeSelect ? String(assigneeSelect.value || '').trim() : '';
        var selectedTagIds = tagsSelect
          ? Array.prototype.slice.call(tagsSelect.selectedOptions).map(function (option) { return String(option.value || '').trim(); }).filter(Boolean)
          : [];

        function normalizeDateTime(value, fallbackTime) {
          return value ? value + ' ' + fallbackTime + ':00' : null;
        }

        if (submitBtn) submitBtn.disabled = true;

        try {
          var createEnvelope = await window.CRM.api.request('api/v1/tasks', {
            method: 'POST',
            headers: {
              'X-Idempotency-Key': window.CRM.api.createIdempotencyKey('web-task')
            },
            body: {
              title: title,
              description: descInput ? getVisualEditorTextareaValue(descInput).trim() : '',
              start_at: normalizeDateTime(startInput && startInput.value ? startInput.value : '', '09:00'),
              due_at: normalizeDateTime(dueInput && dueInput.value ? dueInput.value : '', '18:00'),
              end_at: normalizeDateTime(endInput && endInput.value ? endInput.value : '', '18:00'),
              project_public_id: projectSelect && projectSelect.value ? String(projectSelect.value) : '',
              client_public_id: clientSelect && clientSelect.value ? String(clientSelect.value) : '',
              status: statusSelect && statusSelect.value ? String(statusSelect.value) : 'new',
              priority: prioritySelect && prioritySelect.value ? String(prioritySelect.value) : 'normal',
              source_type: pendingTaskSource && pendingTaskSource.source_type ? pendingTaskSource.source_type : null,
              source_id: pendingTaskSource && pendingTaskSource.source_id ? pendingTaskSource.source_id : null,
              source_url: pendingTaskSource && pendingTaskSource.source_url ? pendingTaskSource.source_url : null,
              source_payload_json: pendingTaskSource && pendingTaskSource.source_payload_json ? pendingTaskSource.source_payload_json : null
            }
          });

          var taskPayload = extractTaskPayload(createEnvelope);
          var taskPublicId = taskPayload && taskPayload.public_id ? String(taskPayload.public_id) : '';

          if (taskPublicId && selectedAssigneePublicId) {
            await window.CRM.api.request('api/v1/tasks/bulk', {
              method: 'POST',
              body: {
                task_public_ids: [taskPublicId],
                changes: {
                  assignee_user_public_id: selectedAssigneePublicId
                }
              }
            });
          }

          if (taskPublicId && selectedTagIds.length) {
            for (var i = 0; i < selectedTagIds.length; i += 1) {
              await window.CRM.api.request('api/v1/tasks/' + taskPublicId + '/tags/' + selectedTagIds[i], {
                method: 'POST'
              });
            }
          }

          notify(window.CRM.i18n.t('js.br1.zadacha_sozdana', 'Задача создана'));
          clearTaskCreateDraft();
          primeCreateTaskDefaults();

          if (window.bootstrap) {
            window.bootstrap.Modal.getOrCreateInstance(modal).hide();
          }

          if (window.CRM.pageApiBindings && typeof window.CRM.pageApiBindings.refreshCurrentPage === 'function') {
            window.CRM.pageApiBindings.refreshCurrentPage();
          }
        } catch (error) {
          isSubmittingTask = false;
          var envelope = error && error.envelope ? error.envelope : null;
          var is401 = (error && (error.status === 401 || error.code === 'UNAUTHORIZED'))
            || (envelope && (envelope.code === 'UNAUTHORIZED' || envelope.status === 401));
          if (is401) {
            saveTaskCreateDraft();
            notify('Сессия истекла! Ваш черновик надёжно сохранён. Откройте CRM в соседней вкладке и войдите снова — форма не сбросится.', 'error', 12000);
          } else {
            notify((envelope && envelope.message) || window.CRM.i18n.t('js.br1.ne_udalos_sozdat_zadachu', 'Не удалось создать задачу'), 'error');
          }
        } finally {
          isSubmittingTask = false;
          if (submitBtn) submitBtn.disabled = false;
        }
      });
      form.dataset.bound = '1';
    }
  }

  function initCalendarEventCreateFlow() {
    if (!hasPermission('task.manage')) {
      hideOrDisable('[data-open-modal="calendarEventModal"]');
      hideOrDisable('#calendarEventModal');
      return;
    }

    var form = document.getElementById('calendarEventForm');
    var modal = document.getElementById('calendarEventModal');
    if (!form || !modal || form.dataset.bound === '1') return;
    form.setAttribute('novalidate', 'novalidate');

    function clearCalendarFormErrors() {
      form.querySelectorAll('.is-invalid').forEach(function (node) {
        node.classList.remove('is-invalid');
      });
      form.querySelectorAll('[data-inline-error]').forEach(function (node) {
        node.remove();
      });
    }

    function showCalendarFormErrors(errors) {
      clearCalendarFormErrors();
      Object.keys(errors || {}).forEach(function (field) {
        var input = form.querySelector('[name="' + field + '"]');
        var messages = Array.isArray(errors[field]) ? errors[field] : [String(errors[field] || '')];
        var message = String(messages[0] || '').trim();
        if (!input || !message) return;
        input.classList.add('is-invalid');
        var feedback = document.createElement('div');
        feedback.className = 'invalid-feedback d-block';
        feedback.setAttribute('data-inline-error', '1');
        feedback.textContent = message;
        input.insertAdjacentElement('afterend', feedback);
      });
    }

    function setCalendarFormMode(mode, eventId) {
      var isEdit = mode === 'edit' && eventId;
      if (isEdit) {
        form.dataset.calendarEditId = String(eventId || '');
      } else {
        delete form.dataset.calendarEditId;
      }
      var title = modal.querySelector('.modal-title');
      var submitBtn = form.querySelector('[type="submit"]');
      if (title) title.textContent = isEdit ? window.CRM.i18n.t('js.br1.redaktirovat_sobytie', 'Редактировать событие') : window.CRM.i18n.t('js.br1.sozdat_sobytie', 'Создать событие');
      if (submitBtn) submitBtn.textContent = isEdit ? window.CRM.i18n.t('js.br1.sokhranit', 'Сохранить') : window.CRM.i18n.t('js.br1.sozdat', 'Создать');
    }

    function prepareCalendarCreate(trigger) {
      setCalendarFormMode('create', '');
      form.reset();
      clearCalendarFormErrors();
      var rawDate = trigger ? String(trigger.getAttribute('data-calendar-date') || '').trim() : '';
      if (rawDate) {
        var startsDate = form.querySelector('[name="starts_at_date"]');
        var endsDate = form.querySelector('[name="ends_at_date"]');
        if (startsDate) startsDate.value = rawDate;
        if (endsDate) endsDate.value = rawDate;
      }
      setDefaults();
    }

    function splitApiDateTime(raw) {
      var value = String(raw || '').trim().replace('T', ' ');
      var parts = value.split(' ');
      return {
        date: parts[0] || todayValue(),
        time: parts[1] ? parts[1].slice(0, 5) : ''
      };
    }

    window.CRM.calendarOpenEventEditor = function (eventItem) {
      if (!eventItem || !eventItem.public_id) return;
      setCalendarFormMode('edit', eventItem.public_id);
      clearCalendarFormErrors();
      var start = splitApiDateTime(eventItem.starts_at || eventItem.start_at || '');
      var end = splitApiDateTime(eventItem.ends_at || eventItem.end_at || eventItem.starts_at || eventItem.start_at || '');
      var titleInput = form.querySelector('[name="title"]');
      var startsDate = form.querySelector('[name="starts_at_date"]');
      var startsTime = form.querySelector('[name="starts_at_time"]');
      var endsDate = form.querySelector('[name="ends_at_date"]');
      var endsTime = form.querySelector('[name="ends_at_time"]');
      var description = form.querySelector('[name="description"]');
      var taskInput = form.querySelector('[name="task_public_id"]');
      if (titleInput) titleInput.value = String(eventItem.title || eventItem.name || '');
      if (startsDate) startsDate.value = start.date;
      if (startsTime) startsTime.value = start.time || '09:00';
      if (endsDate) endsDate.value = end.date || start.date;
      if (endsTime) endsTime.value = end.time || start.time || '10:00';
      if (description) description.value = String(eventItem.description || eventItem.note || eventItem.comment || eventItem.body || '');
      if (taskInput) taskInput.value = String(eventItem.task_public_id || '');
      applyDateLimits();
      if (window.bootstrap && window.bootstrap.Modal) {
        window.bootstrap.Modal.getOrCreateInstance(modal).show();
      }
    };

    function todayValue() {
      var date = new Date();
      var pad = function (value) { return String(value).padStart(2, '0'); };
      return date.getFullYear() + '-' + pad(date.getMonth() + 1) + '-' + pad(date.getDate());
    }

    function applyDateLimits() {
      var minDate = todayValue();
      var startsDate = form.querySelector('[name="starts_at_date"]');
      var endsDate = form.querySelector('[name="ends_at_date"]');
      if (startsDate) startsDate.min = minDate;
      if (endsDate) endsDate.min = startsDate && startsDate.value ? startsDate.value : minDate;
    }

    function currentTaskContext() {
      var taskId = getTaskPublicIdFromUrl();
      if (!taskId) {
        return { id: '', title: '' };
      }

      var title = currentTask && currentTask.title ? String(currentTask.title) : '';
      if (!title) {
        var titleEl = document.querySelector('.crm-page-title');
        title = titleEl ? String(titleEl.textContent || '').trim() : '';
      }
      if (title === window.CRM.i18n.t('js.br1.zagruzka_zadachi', 'Загрузка задачи...')) title = '';

      return { id: taskId, title: title };
    }

    function applyTaskContext() {
      var context = currentTaskContext();
      var taskInput = form.querySelector('[name="task_public_id"]');
      var contextBox = form.querySelector('[data-calendar-task-context]');
      if (taskInput) taskInput.value = context.id;

      if (!contextBox) return;
      if (!context.id) {
        contextBox.classList.add('d-none');
        contextBox.innerHTML = '';
        return;
      }

      contextBox.classList.remove('d-none');
      contextBox.innerHTML = '<div class="crm-calendar-form-context">'
        + window.CRM.i18n.t('js.br1.span_kontekst_span', '<span>Контекст</span>')
        + window.CRM.i18n.t('js.br1.strong_zadacha', '<strong>Задача: ') + escapeHtml(context.title || context.id) + '</strong>'
        + '</div>';
    }

    function setDefaults() {
      var dateValue = todayValue();
      var startsDate = form.querySelector('[name="starts_at_date"]');
      var endsDate = form.querySelector('[name="ends_at_date"]');
      var startsTime = form.querySelector('[name="starts_at_time"]');
      var endsTime = form.querySelector('[name="ends_at_time"]');
      if (startsDate && (!startsDate.value || startsDate.value < dateValue)) startsDate.value = dateValue;
      if (endsDate && (!endsDate.value || endsDate.value < (startsDate && startsDate.value ? startsDate.value : dateValue))) endsDate.value = startsDate && startsDate.value ? startsDate.value : dateValue;
      if (startsTime && !startsTime.value) startsTime.value = '09:00';
      if (endsTime && !endsTime.value) endsTime.value = '10:00';
      applyDateLimits();
      applyTaskContext();
    }

    document.addEventListener('click', function (event) {
      var trigger = event.target.closest('[data-open-modal="calendarEventModal"]');
      if (!trigger) return;
      prepareCalendarCreate(trigger);
    });

    modal.addEventListener('show.bs.modal', function () {
      if (!form.dataset.calendarEditId) setDefaults();
    });
    applyDateLimits();

    var startsDateLimitInput = form.querySelector('[name="starts_at_date"]');
    if (startsDateLimitInput) {
      startsDateLimitInput.addEventListener('change', function () {
        var endsDate = form.querySelector('[name="ends_at_date"]');
        applyDateLimits();
        if (endsDate && startsDateLimitInput.value && endsDate.value && endsDate.value < startsDateLimitInput.value) {
          endsDate.value = startsDateLimitInput.value;
        }
      });
    }

    form.addEventListener('submit', async function (e) {
      e.preventDefault();
      var titleInput = form.querySelector('[name="title"]');
      var startsDateInput = form.querySelector('[name="starts_at_date"]');
      var startsTimeInput = form.querySelector('[name="starts_at_time"]');
      var endsDateInput = form.querySelector('[name="ends_at_date"]');
      var endsTimeInput = form.querySelector('[name="ends_at_time"]');
      var descriptionInput = form.querySelector('[name="description"]');
      var taskInput = form.querySelector('[name="task_public_id"]');
      var submitBtn = form.querySelector('[type="submit"]');
      clearCalendarFormErrors();

      var title = titleInput ? titleInput.value.trim() : '';
      if (!title) {
        showCalendarFormErrors({ title: [window.CRM.i18n.t('js.br1.vvedite_nazvanie_sobytiya', 'Введите название события')] });
        notify(window.CRM.i18n.t('js.br1.vvedite_nazvanie_sobytiya_2', 'Введите название события'), 'warning');
        return;
      }

      var minDate = todayValue();
      if (!startsDateInput || !startsDateInput.value) {
        showCalendarFormErrors({ starts_at_date: [window.CRM.i18n.t('js.br1.vyberite_datu_nachala_sobytiya', 'Выберите дату начала события')] });
        notify(window.CRM.i18n.t('js.br1.vyberite_datu_nachala_sobytiya_2', 'Выберите дату начала события'), 'warning');
        return;
      }
      if (startsDateInput.value < minDate) {
        showCalendarFormErrors({ starts_at_date: [window.CRM.i18n.t('js.br1.nelzya_sozdat_sobytie_na_datu_iz_proshlogo', 'Нельзя создать событие на дату из прошлого')] });
        notify(window.CRM.i18n.t('js.br1.nelzya_sozdat_sobytie_na_datu_iz_proshlogo_2', 'Нельзя создать событие на дату из прошлого'), 'warning');
        startsDateInput.focus();
        return;
      }
      if (endsDateInput && endsDateInput.value && endsDateInput.value < startsDateInput.value) {
        showCalendarFormErrors({ ends_at_date: [window.CRM.i18n.t('js.br1.data_okonchaniya_ne_mozhet_byt_ranshe_daty_nachala', 'Дата окончания не может быть раньше даты начала')] });
        notify(window.CRM.i18n.t('js.br1.data_okonchaniya_ne_mozhet_byt_ranshe_daty_nachala_2', 'Дата окончания не может быть раньше даты начала'), 'warning');
        endsDateInput.focus();
        return;
      }

      var startsAt = startsDateInput && startsDateInput.value
        ? startsDateInput.value + ' ' + (startsTimeInput && startsTimeInput.value ? startsTimeInput.value : '09:00') + ':00'
        : null;
      var endsAt = endsDateInput && endsDateInput.value
        ? endsDateInput.value + ' ' + (endsTimeInput && endsTimeInput.value ? endsTimeInput.value : (startsTimeInput && startsTimeInput.value ? startsTimeInput.value : '10:00')) + ':00'
        : startsAt;

      if (startsAt && endsAt && new Date(endsAt.replace(' ', 'T')).getTime() <= new Date(startsAt.replace(' ', 'T')).getTime()) {
        showCalendarFormErrors({ ends_at_time: [window.CRM.i18n.t('js.br1.okonchanie_dolzhno_byt_pozzhe_nachala', 'Окончание должно быть позже начала')] });
        notify(window.CRM.i18n.t('js.br1.okonchanie_sobytiya_dolzhno_byt_pozzhe_nachala', 'Окончание события должно быть позже начала'), 'warning');
        return;
      }

      if (submitBtn) submitBtn.disabled = true;
      try {
        var body = {
          title: title,
          description: descriptionInput ? descriptionInput.value.trim() : '',
          starts_at: startsAt,
          ends_at: endsAt
        };
        if (taskInput && taskInput.value) {
          body.task_public_id = taskInput.value;
        }

        var editId = String(form.dataset.calendarEditId || '').trim();
        await window.CRM.api.request('api/v1/calendar/events' + (editId ? '/' + encodeURIComponent(editId) : ''), {
          method: editId ? 'PATCH' : 'POST',
          body: body
        });

        notify(editId ? window.CRM.i18n.t('js.br1.sobytie_obnovleno', 'Событие обновлено') : window.CRM.i18n.t('js.br1.sobytie_sozdano', 'Событие создано'));
        if (window.bootstrap) {
          window.bootstrap.Modal.getOrCreateInstance(modal).hide();
        }
        form.reset();
        setCalendarFormMode('create', '');
        if (window.CRM.pageApiBindings && typeof window.CRM.pageApiBindings.refreshCurrentPage === 'function') {
          window.CRM.pageApiBindings.refreshCurrentPage();
        }
      } catch (error) {
        var envelope = error && error.envelope ? error.envelope : null;
        if (envelope && envelope.errors && typeof envelope.errors === 'object') {
          showCalendarFormErrors(envelope.errors);
        }
        notify((envelope && envelope.message) || (form.dataset.calendarEditId ? window.CRM.i18n.t('js.br1.ne_udalos_obnovit_sobytie', 'Не удалось обновить событие') : window.CRM.i18n.t('js.br1.ne_udalos_sozdat_sobytie', 'Не удалось создать событие')), 'error');
      } finally {
        if (submitBtn) submitBtn.disabled = false;
      }
    });
    form.dataset.bound = '1';
  }

  async function resolveTaskForDetail() {
    var taskId = getTaskPublicIdFromUrl();
    if (taskId) return taskId;

    try {
      var listEnvelope = await window.CRM.api.request('api/v1/tasks', {
        method: 'GET',
        query: { limit: 1 }
      });
      var items = window.CRM.api.items(listEnvelope);
      return items.length ? items[0].public_id : '';
    } catch (error) {
      return '';
    }
  }

  function renderTaskStatus(code) {
    var statusBadge = document.getElementById('taskStatusBadge');
    if (!statusBadge) return;

    statusBadge.className = 'crm-badge' + (statusBadge.tagName === 'BUTTON' ? ' dropdown-toggle' : '') + ' ' + statusBadgeClass(code);
    statusBadge.textContent = statusLabel(code);
    applyTaskStatusBadgeColor(statusBadge, code);
  }

  function orderedTaskStatuses(currentStatusCode) {
    var fallback = [
      { code: 'new', title: window.CRM.i18n.t('js.br1.novaya', 'Новая'), sort_order: 10 },
      { code: 'in_progress', title: window.CRM.i18n.t('js.br1.v_rabote_3', 'В работе'), sort_order: 20 },
      { code: 'blocked', title: window.CRM.i18n.t('js.br1.blokirovano_2', 'Блокировано'), sort_order: 30 },
      { code: 'done', title: window.CRM.i18n.t('js.br1.gotovo_3', 'Готово'), sort_order: 40 }
    ];
    var options = (availableTaskStatuses && availableTaskStatuses.length) ? availableTaskStatuses.slice() : fallback.slice();
    var currentCode = String(currentStatusCode || '');
    if (currentCode) {
      var exists = options.some(function (item) { return String(item.code || '') === currentCode; });
      if (!exists) {
        options.push({
          code: currentCode,
          title: statusLabel(currentCode),
          sort_order: 999
        });
      }
    }
    options.sort(function (a, b) { return Number(a.sort_order || 0) - Number(b.sort_order || 0); });
    return options;
  }

  function renderTaskDescription(description) {
    var text = String(description || '').trim();

    var detail = document.getElementById('taskDescriptionContent');
    if (detail) {
      if (text) {
        var hasMarkup = /<\/?[a-z][\s\S]*>/i.test(text);
        if (hasMarkup) {
          var sanitized = sanitizeRichTextHtml(text);
          detail.innerHTML = sanitized || window.CRM.i18n.t('js.br1.p_class_text_muted_mb_0_opisanie_zadachi_ne_zapolneno_p', '<p class="text-muted mb-0">Описание задачи не заполнено.</p>');
          if (window.CRM.VisualEditor && typeof window.CRM.VisualEditor.renderReadonly === 'function') {
            window.CRM.VisualEditor.renderReadonly(detail);
          }
        } else {
          detail.innerHTML = '<p class="mb-0">' + escapeHtml(text).replace(/\n/g, '<br>') + '</p>';
        }
      } else {
        detail.innerHTML = window.CRM.i18n.t('js.br1.p_class_text_muted_mb_0_opisanie_zadachi_ne_zapolneno_p_2', '<p class="text-muted mb-0">Описание задачи не заполнено.</p>');
      }
    }

    var inlineInput = document.getElementById('taskDescriptionInlineInput');
    if (inlineInput) {
      setVisualEditorTextareaValue(inlineInput, currentTask && currentTask.description ? String(currentTask.description) : '');
    }

  }

  function renderTaskCustomFields(fields) {
    var section = document.getElementById('taskCustomFieldsSection');
    var list = document.getElementById('taskCustomFieldsList');
    if (!section || !list) return;

    if (!Array.isArray(fields) || fields.length === 0) {
      section.classList.add('d-none');
      list.innerHTML = '';
      return;
    }

    section.classList.remove('d-none');
    var canEdit = Boolean(currentTaskPermissions && (currentTaskPermissions.canWorkItems || currentTaskPermissions.canEditIdentity));

    list.innerHTML = fields.map(function (field, index) {
      var defKey = String(
        field.field_public_id ||
        (field.field && field.field.public_id) ||
        field.code ||
        (field.field && field.field.code) ||
        field.field_code ||
        field.public_id ||
        ''
      ).trim();

      var elementKey = defKey || ('cf_idx_' + index);
      var safeDomId = elementKey.replace(/[^a-zA-Z0-9_-]/g, '_');

      var fieldName = String(
        field.title ||
        (field.field && field.field.title) ||
        field.name ||
        (field.field && field.field.name) ||
        field.field_title ||
        field.code ||
        (field.field && field.field.code) ||
        defKey ||
        '—'
      ).trim();

      var fieldType = String(
        field.type ||
        field.field_type ||
        (field.field && field.field.type) ||
        'text'
      ).toLowerCase();

      var isRequired = Boolean(field.is_required || (field.field && field.field.is_required));
      var description = String(field.description || (field.field && field.field.description) || '').trim();

      var val = field.value !== null && field.value !== undefined ? String(field.value) : '';
      var valTrim = val.trim();

      var displayHtml = '';
      if (valTrim === '') {
        displayHtml = '<span class="text-muted fst-italic">— ' + escapeHtml(window.CRM.i18n.t('js.br1.ne_ukazan', 'Не указано')) + ' —</span>';
      } else if (fieldType === 'checkbox' || fieldType === 'boolean') {
        var isChecked = valTrim === '1' || valTrim === 'true' || valTrim === 'yes';
        displayHtml = isChecked
          ? '<span class="badge text-bg-success">' + escapeHtml(window.CRM.i18n.t('page.yes', 'Да')) + '</span>'
          : '<span class="badge text-bg-secondary">' + escapeHtml(window.CRM.i18n.t('page.no', 'Нет')) + '</span>';
      } else {
        displayHtml = '<div class="crm-cf-value-text">' + escapeHtml(val).replace(/\r\n|\r|\n/g, '<br>') + '</div>';
      }

      var inputHtml = '';
      if (fieldType === 'checkbox' || fieldType === 'boolean') {
        var checkedAttr = (valTrim === '1' || valTrim === 'true' || valTrim === 'yes') ? ' checked' : '';
        inputHtml = '<div class="form-check">'
          + '<input class="form-check-input" type="checkbox" id="cf_input_' + escapeHtml(safeDomId) + '"' + checkedAttr + ' data-cf-input="1">'
          + '<label class="form-check-label" for="cf_input_' + escapeHtml(safeDomId) + '">' + escapeHtml(fieldName) + '</label>'
          + '</div>';
      } else if (fieldType === 'number') {
        inputHtml = '<input type="number" class="form-control form-control-sm" value="' + escapeHtml(val) + '" data-cf-input="1">';
      } else if (fieldType === 'date') {
        inputHtml = '<input type="date" class="form-control form-control-sm" value="' + escapeHtml(val.substring(0, 10)) + '" data-cf-input="1">';
      } else if (fieldType === 'select') {
        var rawOpts = field.options || (field.field && field.field.options) || field.options_json;
        var opts = [];
        try {
          if (Array.isArray(rawOpts)) {
            opts = rawOpts;
          } else if (typeof rawOpts === 'string' && rawOpts.trim()) {
            opts = JSON.parse(rawOpts);
          }
        } catch (e) { opts = []; }
        inputHtml = '<select class="form-select form-select-sm" data-cf-input="1">'
          + '<option value="">— ' + escapeHtml(window.CRM.i18n.t('common.select', 'Выберите')) + ' —</option>'
          + opts.map(function (opt) {
              var optVal = typeof opt === 'object' && opt !== null ? (opt.value !== undefined ? opt.value : (opt.id || opt.title)) : opt;
              var optLabel = typeof opt === 'object' && opt !== null ? (opt.label || opt.title || opt.value) : opt;
              var isSel = String(optVal) === val ? ' selected' : '';
              return '<option value="' + escapeHtml(String(optVal)) + '"' + isSel + '>' + escapeHtml(String(optLabel)) + '</option>';
            }).join('')
          + '</select>';
      } else {
        var isMultiline = fieldType === 'textarea' || val.indexOf('\n') !== -1 || val.length > 60 || /solution|deploy|desc/i.test(field.code || field.field_code || '');
        if (isMultiline) {
          inputHtml = '<textarea class="form-control form-control-sm" rows="5" data-cf-input="1">' + escapeHtml(val) + '</textarea>';
        } else {
          inputHtml = '<input type="text" class="form-control form-control-sm" value="' + escapeHtml(val) + '" data-cf-input="1">';
        }
      }

      return '<div class="crm-task-cf-card p-3 rounded border bg-light bg-opacity-25" data-cf-id="' + escapeHtml(safeDomId) + '">'
        + '<div class="d-flex justify-content-between align-items-center mb-2">'
        + '  <div class="fw-semibold small text-secondary d-flex align-items-center gap-1">'
        + '    <span>' + escapeHtml(fieldName) + '</span>'
        + (isRequired ? '    <span class="text-danger">*</span>' : '')
        + (description ? '    <span class="text-muted ms-1 small" title="' + escapeHtml(description) + '"><i class="fa-regular fa-circle-question"></i></span>' : '')
        + '  </div>'
        + '  <button type="button" class="btn btn-sm crm-inline-icon-btn py-0 px-2' + (canEdit ? '' : ' d-none') + '" data-task-cf-edit="' + escapeHtml(safeDomId) + '" aria-label="Редактировать ' + escapeHtml(fieldName) + '" title="Редактировать">'
        + '    <span class="crm-icon" aria-hidden="true"><i class="fa-solid fa-pen" aria-hidden="true"></i></span>'
        + '  </button>'
        + '</div>'
        + '<div class="crm-task-cf-view" id="taskCfView_' + escapeHtml(safeDomId) + '">'
        +    displayHtml
        + '</div>'
        + '<form class="crm-task-cf-form d-none mt-2" id="taskCfForm_' + escapeHtml(safeDomId) + '" data-cf-form-id="' + escapeHtml(safeDomId) + '" data-cf-key="' + escapeHtml(defKey) + '">'
        + '  <div class="mb-2">' + inputHtml + '</div>'
        + '  <div class="d-flex gap-2">'
        + '    <button type="submit" class="btn btn-sm crm-btn-primary crm-btn-compact">' + escapeHtml(window.CRM.i18n.t('page.save', 'Сохранить')) + '</button>'
        + '    <button type="button" class="btn btn-sm crm-btn-secondary crm-btn-compact" data-task-cf-cancel="' + escapeHtml(safeDomId) + '">' + escapeHtml(window.CRM.i18n.t('page.cancel', 'Отмена')) + '</button>'
        + '  </div>'
        + '</form>'
        + '</div>';
    }).join('');

    bindTaskCustomFieldsEvents(fields);
  }

  function bindTaskCustomFieldsEvents(fields) {
    var list = document.getElementById('taskCustomFieldsList');
    if (!list) return;

    list.querySelectorAll('[data-task-cf-edit]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var id = btn.getAttribute('data-task-cf-edit');
        var viewEl = document.getElementById('taskCfView_' + id);
        var formEl = document.getElementById('taskCfForm_' + id);
        if (viewEl && formEl) {
          viewEl.classList.add('d-none');
          formEl.classList.remove('d-none');
          var input = formEl.querySelector('[data-cf-input]');
          if (input) input.focus();
        }
      });
    });

    list.querySelectorAll('[data-task-cf-cancel]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var id = btn.getAttribute('data-task-cf-cancel');
        var viewEl = document.getElementById('taskCfView_' + id);
        var formEl = document.getElementById('taskCfForm_' + id);
        if (viewEl && formEl) {
          formEl.classList.add('d-none');
          viewEl.classList.remove('d-none');
        }
      });
    });

    list.querySelectorAll('.crm-task-cf-form').forEach(function (form) {
      form.addEventListener('submit', async function (e) {
        if (e.defaultPrevented) return;
        if (window.CRM && window.CRM.VisualEditor) {
          if (typeof window.CRM.VisualEditor.hasPendingUploads === 'function' && window.CRM.VisualEditor.hasPendingUploads(form)) {
            e.preventDefault();
            notify(window.CRM.i18n ? window.CRM.i18n.t('visual_editor.wait_for_uploads', 'Пожалуйста, дождитесь окончания загрузки изображений...') : 'Пожалуйста, дождитесь окончания загрузки изображений...', 'warning');
            return;
          }
          if (typeof window.CRM.VisualEditor.hasUploadErrors === 'function' && window.CRM.VisualEditor.hasUploadErrors(form)) {
            e.preventDefault();
            notify(window.CRM.i18n ? window.CRM.i18n.t('visual_editor.resolve_upload_errors', 'Пожалуйста, повторите загрузку или удалите ошибочное изображение') : 'Пожалуйста, повторите загрузку или удалите ошибочное изображение', 'warning');
            return;
          }
        }
        e.preventDefault();
        var safeId = form.getAttribute('data-cf-form-id');
        var defKey = form.getAttribute('data-cf-key');
        var field = fields.find(function (f) {
          var k = String(
            f.field_public_id ||
            (f.field && f.field.public_id) ||
            f.code ||
            (f.field && f.field.code) ||
            f.field_code ||
            f.public_id ||
            ''
          ).trim();
          var domId = (k || '').replace(/[^a-zA-Z0-9_-]/g, '_');
          return k === defKey || domId === safeId || String(f.public_id) === defKey;
        });
        if (!field || !currentTask) return;

        var input = form.querySelector('[data-cf-input]');
        var value = '';
        if (input) {
          if (input.type === 'checkbox') {
            value = input.checked ? '1' : '0';
          } else {
            value = input.value;
          }
        }

        var submitBtn = form.querySelector('button[type="submit"]');
        if (submitBtn) submitBtn.disabled = true;

        try {
          var saveKey = String(
            field.field_public_id ||
            (field.field && field.field.public_id) ||
            field.code ||
            (field.field && field.field.code) ||
            field.field_code ||
            field.public_id ||
            defKey
          );
          var valObj = {};
          valObj[saveKey] = value;
          await window.CRM.api.request('api/v1/custom-fields/values', {
            method: 'POST',
            body: {
              entity_type: 'task',
              entity_public_id: currentTask.public_id,
              values: valObj
            }
          });

          field.value = value;
          field.has_value = true;
          if (currentTask && Array.isArray(currentTask.custom_fields)) {
            var ctField = currentTask.custom_fields.find(function (cf) {
              return String(cf.field_public_id || (cf.field && cf.field.public_id) || cf.code || cf.public_id) === saveKey;
            });
            if (ctField) {
              ctField.value = value;
              ctField.has_value = true;
            }
          }
          notify(window.CRM.i18n.t('js.br1.opisanie_obnovleno', 'Поле сохранено'));
          renderTaskCustomFields(fields);
          if (typeof loadTaskActivity === 'function') {
            loadTaskActivity(currentTask.public_id).catch(function () {});
          }
        } catch (err) {
          var errEnv = err && err.envelope ? err.envelope : null;
          var msg = (errEnv && errEnv.message) || (err && err.message) || window.CRM.i18n.t('js.br1.ne_udalos_obnovit_opisanie', 'Ошибка сохранения поля');
          notify(msg, 'error');
        } finally {
          if (submitBtn) submitBtn.disabled = false;
        }
      });
    });
  }

  async function loadAndRenderTaskCustomFields(taskId) {
    if (currentTask && Array.isArray(currentTask.custom_fields) && currentTask.custom_fields.length > 0) {
      renderTaskCustomFields(currentTask.custom_fields);
      return;
    }
    try {
      var env = await window.CRM.api.request('api/v1/custom-fields/values', {
        query: { entity_type: 'task', entity_public_id: taskId, with_definitions: 1 }
      });
      var fields = (env && env.data && (env.data.values || env.data.items)) || [];
      if (currentTask) currentTask.custom_fields = fields;
      renderTaskCustomFields(fields);
    } catch (e) {
      var section = document.getElementById('taskCustomFieldsSection');
      if (section) section.classList.add('d-none');
    }
  }

  function calculateTaskDeliverables() {
    var total = 0;
    var completed = 0;

    if (Array.isArray(currentTaskChecklists)) {
      currentTaskChecklists.forEach(function (chk) {
        var items = (chk && Array.isArray(chk.items)) ? chk.items : [];
        items.forEach(function (it) {
          total += 1;
          if (Number(it && it.is_done) === 1) completed += 1;
        });
      });
    }

    if (Array.isArray(currentTaskSubtasks)) {
      currentTaskSubtasks.forEach(function (sub) {
        total += 1;
        var subCode = String(sub && sub.status_code || '').toLowerCase();
        if (subCode === 'done' || subCode === 'completed') completed += 1;
      });
    }

    return { total: total, completed: completed };
  }

  function renderTaskProgress(task) {
    var progressBar = document.getElementById('taskProgressBar');
    var progressHint = document.getElementById('taskProgressHint');
    var percentBadge = document.getElementById('taskProgressPercentBadge');
    if (!progressBar) return;

    var cur = task || currentTask || {};
    var code = String(cur.status_code || '').toLowerCase();
    var deliverables = calculateTaskDeliverables();
    var total = deliverables.total;
    var completed = deliverables.completed;

    var isDone = (code === 'done' || code === 'completed');
    var isCanceled = (code === 'canceled' || code === 'cancelled');
    var isHold = (code === 'on_hold' || code === 'paused');
    var isBlocked = (code === 'blocked');

    var currentStatusObj = null;
    if (availableTaskStatuses && availableTaskStatuses.length) {
      currentStatusObj = availableTaskStatuses.find(function (s) {
        return String(s.code || '').toLowerCase() === code;
      });
    }
    if (currentStatusObj && Number(currentStatusObj.is_closed || 0) === 1) {
      isDone = true;
    }

    var percent = 0;
    var hintText = '';

    if (isDone) {
      percent = 100;
      hintText = (total > 0)
        ? 'Задача выполнена (закрыто ' + completed + ' из ' + total + ' пунктов)'
        : 'Задача выполнена (100%)';
    } else if (isCanceled) {
      percent = 0;
      hintText = 'Задача отменена';
    } else if (total > 0) {
      // Deliverables-driven calculation
      percent = Math.round((completed / total) * 100);
      var stateSuffix = isHold ? ' · ⏸ На паузе' : (isBlocked ? ' · ⚠️ Блокирована' : '');
      hintText = 'Чеклисты и подзадачи: ' + completed + ' из ' + total + ' (' + percent + '%)' + stateSuffix;
    } else {
      // Workflow status-driven calculation
      if (currentStatusObj && currentStatusObj.progress_percent !== null && currentStatusObj.progress_percent !== undefined && currentStatusObj.progress_percent !== '') {
        percent = Math.max(0, Math.min(100, Number(currentStatusObj.progress_percent)));
        var stateSuffix = isHold ? ' · ⏸ На паузе' : (isBlocked ? ' · ⚠️ Блокирована' : '');
        hintText = 'Статус «' + statusLabel(code) + '»: ' + percent + '%' + stateSuffix;
      } else if (isHold) {
        percent = 50;
        hintText = '⏸ Задача на паузе';
      } else if (isBlocked) {
        percent = 30;
        hintText = '⚠️ Задача заблокирована';
      } else {
        var all = orderedTaskStatuses(code);
        var linear = all.filter(function (st) {
          var c = String(st.code || '').toLowerCase();
          return c !== 'on_hold' && c !== 'paused' && c !== 'blocked' && c !== 'canceled' && c !== 'cancelled';
        });
        if (linear.length > 1) {
          var idx = linear.findIndex(function (st) { return String(st.code || '').toLowerCase() === code; });
          if (idx >= 0) {
            percent = Math.round((idx / (linear.length - 1)) * 100);
          }
        } else if (code) {
          percent = 50;
        }
        hintText = 'Статус «' + statusLabel(code) + '»: ' + percent + '% воронки';
      }
    }

    progressBar.style.width = percent + '%';
    progressBar.textContent = percent + '%';
    progressBar.className = 'progress-bar progress-bar-striped progress-bar-animated';
    if (percent === 100 || isDone) {
      progressBar.classList.add('bg-success');
    } else if (isHold) {
      progressBar.classList.add('bg-secondary');
    } else if (isBlocked) {
      progressBar.classList.add('bg-warning', 'text-dark');
    } else {
      progressBar.classList.add('bg-primary');
    }

    if (progressHint) {
      progressHint.textContent = hintText;
    }
    if (percentBadge) {
      percentBadge.textContent = percent + '%';
      percentBadge.className = 'badge fw-bold ' + (percent === 100 ? 'bg-success text-white' : (isHold ? 'bg-secondary text-white' : (isBlocked ? 'bg-warning text-dark' : 'bg-primary-subtle text-primary')));
    }
  }

  function renderTaskProgressByStatus(statusCode) {
    if (currentTask) currentTask.status_code = statusCode;
    renderTaskProgress(currentTask);
  }

  function renderTaskRiskBanner() {
    var alert = document.getElementById('taskRiskAlert');
    if (!alert || !currentTask) return;

    var statusCode = String(currentTask.status_code || '').toLowerCase();
    var dueMs = currentTask.due_at ? Date.parse(String(currentTask.due_at)) : NaN;
    var isOverdue = Number.isFinite(dueMs) && dueMs < Date.now() && statusCode !== 'done' && statusCode !== 'completed';

    if (isOverdue) {
      alert.className = 'alert alert-danger mb-2';
      alert.innerHTML = window.CRM.i18n.t('js.br1.strong_risk_strong_zadacha_prosrochena_nuzhen_prioritet', '<strong>Риск:</strong> задача просрочена, нужен приоритетный разбор блокеров.');
      return;
    }

    if (statusCode === 'blocked') {
      alert.className = 'alert alert-warning mb-2';
      alert.innerHTML = window.CRM.i18n.t('js.br1.strong_risk_strong_zadacha_v_bloke_trebuetsya_eskalatsi', '<strong>Риск:</strong> задача в блоке. Требуется эскалация/согласование.');
      return;
    }

    if (statusCode === 'done' || statusCode === 'completed') {
      alert.className = 'alert alert-success mb-2 d-none';
      alert.textContent = '';
      return;
    }

    alert.className = 'alert alert-info mb-2 d-none';
    alert.textContent = '';
  }

  function setTaskEditAvailability(canEdit) {
    var editBtn = document.getElementById('taskEditBtn');
    if (editBtn) {
      editBtn.classList.toggle('d-none', !canEdit);
    }

    var form = document.getElementById('editTaskForm');
    if (!form) return;

    var titleInput = form.querySelector('[name="title"]');
    var descInput = form.querySelector('[name="description"]');
    var saveBtn = form.querySelector('button[type="submit"]');
    var lockInfo = form.querySelector('[data-edit-task-lock]');

    if (titleInput) titleInput.disabled = !canEdit;
    if (descInput) descInput.disabled = !canEdit;
    if (saveBtn) saveBtn.disabled = !canEdit;
    if (lockInfo) lockInfo.classList.toggle('d-none', canEdit);
  }

  function applyTaskInlinePermissions(permissions) {
    var datesToggle = document.querySelector('[data-task-inline-toggle="dates"]');
    if (datesToggle) {
      var datesPanel = datesToggle.closest('.crm-info-panel');
      if (datesPanel) datesPanel.classList.toggle('d-none', !permissions.canEditIdentity);
    }

    var assigneeToggle = document.querySelector('[data-task-inline-toggle="assignee"]');
    if (assigneeToggle) {
      var assigneePanel = assigneeToggle.closest('.crm-info-panel');
      if (assigneePanel) assigneePanel.classList.toggle('d-none', !permissions.canEditAssignment);
    }

    var managerToggle = document.querySelector('[data-task-inline-toggle="manager"]');
    if (managerToggle) {
      var managerPanel = managerToggle.closest('.crm-info-panel');
      if (managerPanel) managerPanel.classList.toggle('d-none', !permissions.canEditAssignment);
    }

    var projectToggle = document.querySelector('[data-task-inline-toggle="project"]');
    if (projectToggle) {
      var projectPanel = projectToggle.closest('.crm-info-panel');
      if (projectPanel) projectPanel.classList.toggle('d-none', !permissions.canEditProject);
    }

    var tagsToggle = document.querySelector('[data-task-inline-toggle="tags"]');
    if (tagsToggle) {
      var tagsPanel = tagsToggle.closest('.crm-info-panel');
      if (tagsPanel) tagsPanel.classList.toggle('d-none', !permissions.canEditTags);
    }

    var descToggle = document.querySelector('[data-task-inline-toggle="description"]');
    if (descToggle) {
      descToggle.classList.toggle('d-none', !permissions.canEditIdentity);
    }

    var canEditCf = Boolean(permissions && (permissions.canWorkItems || permissions.canEditIdentity));
    document.querySelectorAll('[data-task-cf-edit]').forEach(function (btn) {
      btn.classList.toggle('d-none', !canEditCf);
    });
  }

  function renderTaskSidebarSummary() {
    if (!currentTask) return;

    var authorEl = document.getElementById('taskAuthorValue');
    if (authorEl) {
      authorEl.textContent = resolveUserDisplayName(
        currentTask.creator_user_name || '',
        currentTask.creator_user_public_id || '',
        window.CRM.i18n.t('js.br1.ne_ukazan', 'Не указан')
      );
    }

    var assigneeEl = document.getElementById('taskAssigneeValue');
    if (assigneeEl) {
      assigneeEl.textContent = resolveUserDisplayName(
        currentTask.assignee_name || currentTask.assignee_login || '',
        currentTask.assignee_user_public_id || '',
        window.CRM.i18n.t('js.br1.ne_naznachen', 'Не назначен')
      );
    }

    var managerEl = document.getElementById('taskManagerValue');
    if (managerEl) {
      managerEl.textContent = resolveUserDisplayName(
        currentTask.project_manager_name || '',
        currentTask.project_manager_user_public_id || '',
        window.CRM.i18n.t('js.br1.ne_naznachen_2', 'Не назначен')
      );
    }

    var tagsEl = document.getElementById('taskTagsValue');
    if (tagsEl) {
      if (currentTaskTags && currentTaskTags.length) {
        tagsEl.innerHTML = currentTaskTags.map(function (tag) {
          return '<span class="crm-chip me-1 mb-1">' + escapeHtml(tag.title || tag.code || tag.public_id || '—') + '</span>';
        }).join('');
      } else {
        tagsEl.textContent = window.CRM.i18n.t('js.br1.net_tegov', 'Нет тегов');
      }
    }

    var projectLink = document.getElementById('taskProjectLink');
    if (projectLink) {
      if (currentTask.project_public_id) {
        projectLink.textContent = currentTask.project_title || currentTask.project_public_id;
        projectLink.href = withQuery('project-detail', 'project_public_id', currentTask.project_public_id);
      } else {
        projectLink.textContent = window.CRM.i18n.t('js.br1.bez_proekta', 'Без проекта');
        projectLink.href = '#';
      }
    }

    var clientLinkEl = document.getElementById('taskClientLink');
    if (clientLinkEl) {
      var summaryClientTitle = String(currentTask.task_client_title || currentTask.client_title || '').trim();
      var summaryClientPublicId = String(currentTask.task_client_public_id || currentTask.client_public_id || '').trim();
      if (summaryClientTitle) {
        clientLinkEl.textContent = summaryClientTitle;
        clientLinkEl.href = summaryClientPublicId
          ? 'index.php?route=client-detail&client_public_id=' + encodeURIComponent(summaryClientPublicId)
          : 'index.php?route=clients';
      } else {
        clientLinkEl.textContent = window.CRM.i18n.t('js.br1.ne_ukazan', 'Не указан');
        clientLinkEl.href = 'index.php?route=clients';
      }
    }

    var taskKeyEl = document.getElementById('taskKeyValue');
    if (taskKeyEl) {
      taskKeyEl.textContent = '';
      if (currentTask.task_key) {
        var keyLink = document.createElement('a');
        keyLink.className = 'crm-task-key-link';
        keyLink.href = taskShortLink(currentTask.task_key);
        keyLink.textContent = currentTask.task_key;
        keyLink.title = window.CRM.i18n.t('task_detail.short_link_title', 'Короткая ссылка на задачу');
        taskKeyEl.appendChild(keyLink);
      } else {
        taskKeyEl.textContent = window.CRM.i18n.t('js.br1.bez_klyucha', 'Без ключа');
      }
    }

    var copyBtn = document.getElementById('taskKeyCopyBtn');
    if (copyBtn) {
      var keyText = currentTask.task_key || '';
      if (keyText) {
        copyBtn.style.display = '';
        var iconSpan = document.createElement('span');
        iconSpan.className = 'crm-icon';
        iconSpan.setAttribute('aria-hidden', 'true');
        var iconI = document.createElement('i');
        iconI.className = 'fa-regular fa-copy';
        iconSpan.appendChild(iconI);
        copyBtn.innerHTML = '';
        copyBtn.appendChild(iconSpan);
        copyBtn.addEventListener('click', function (e) {
          e.preventDefault();
          navigator.clipboard.writeText(keyText).then(function () {
            copyBtn.innerHTML = '<span class="crm-icon" aria-hidden="true"><i class="fa-solid fa-check" aria-hidden="true"></i></span>';
            copyBtn.classList.add('crm-btn-success');
            setTimeout(function () {
              copyBtn.innerHTML = '<span class="crm-icon" aria-hidden="true"><i class="fa-regular fa-copy" aria-hidden="true"></i></span>';
              copyBtn.classList.remove('crm-btn-success');
            }, 1500);
          })['catch'](function () {
            copyBtn.innerHTML = '<span class="crm-icon" aria-hidden="true"><i class="fa-solid fa-xmark" aria-hidden="true"></i></span>';
            setTimeout(function () {
              copyBtn.innerHTML = '<span class="crm-icon" aria-hidden="true"><i class="fa-regular fa-copy" aria-hidden="true"></i></span>';
            }, 1500);
          });
        });
      } else {
        copyBtn.style.display = 'none';
      }
    }

    var shortLinkBtn = document.getElementById('taskShortLinkCopyBtn');
    if (shortLinkBtn) {
      var shortUrl = taskShortLink(currentTask.task_key, true);
      if (shortUrl) {
        shortLinkBtn.style.display = '';
        shortLinkBtn.innerHTML = '<span class="crm-icon" aria-hidden="true"><i class="fa-solid fa-link" aria-hidden="true"></i></span>';
        if (shortLinkBtn.dataset.crmShortLinkBound !== '1') {
          shortLinkBtn.dataset.crmShortLinkBound = '1';
          shortLinkBtn.addEventListener('click', function (e) {
            e.preventDefault();
            navigator.clipboard.writeText(taskShortLink(currentTask && currentTask.task_key, true)).then(function () {
              shortLinkBtn.innerHTML = '<span class="crm-icon" aria-hidden="true"><i class="fa-solid fa-check" aria-hidden="true"></i></span>';
              shortLinkBtn.classList.add('crm-btn-success');
              setTimeout(function () {
                shortLinkBtn.innerHTML = '<span class="crm-icon" aria-hidden="true"><i class="fa-solid fa-link" aria-hidden="true"></i></span>';
                shortLinkBtn.classList.remove('crm-btn-success');
              }, 1500);
            })['catch'](function () {
              shortLinkBtn.innerHTML = '<span class="crm-icon" aria-hidden="true"><i class="fa-solid fa-xmark" aria-hidden="true"></i></span>';
              setTimeout(function () {
                shortLinkBtn.innerHTML = '<span class="crm-icon" aria-hidden="true"><i class="fa-solid fa-link" aria-hidden="true"></i></span>';
              }, 1500);
            });
          });
        }
      } else {
        shortLinkBtn.style.display = 'none';
      }
    }
    var datesEl = document.getElementById('taskDatesValue');
    if (datesEl) {
      var parts = [];
      if (currentTask.start_at) parts.push(window.CRM.i18n.t('js.br1.nachalo', 'Начало: ') + formatDate(currentTask.start_at));
      if (currentTask.due_at) parts.push(window.CRM.i18n.t('js.br1.dedlayn', 'Дедлайн: ') + formatDate(currentTask.due_at));
      if (currentTask.end_at) parts.push(window.CRM.i18n.t('js.br1.zavershenie', 'Завершение: ') + formatDate(currentTask.end_at));
      datesEl.textContent = parts.length ? parts.join(' · ') : window.CRM.i18n.t('js.br1.ne_zadany', 'Не заданы');
    }

    var datesStartInput = document.getElementById('taskDatesStartAt');
    if (datesStartInput) datesStartInput.value = toDateTimeLocalValue(currentTask.start_at);

    var datesDueInput = document.getElementById('taskDatesDueAt');
    if (datesDueInput) datesDueInput.value = toDateTimeLocalValue(currentTask.due_at);

    var datesEndInput = document.getElementById('taskDatesEndAt');
    if (datesEndInput) datesEndInput.value = toDateTimeLocalValue(currentTask.end_at);

    var projectSelect = document.getElementById('taskProjectInlineSelect');
    if (projectSelect) {
      var projectOptions = [window.CRM.i18n.t('js.br1.option_value_bez_proekta_option_2', '<option value="">Без проекта</option>')].concat(availableProjects.map(function (p) {
        var selected = currentTask && String(currentTask.project_public_id || '') === String(p.public_id || '') ? ' selected' : '';
        return '<option value="' + escapeHtml(p.public_id || '') + '"' + selected + '>' + escapeHtml(p.title || p.public_id || '') + '</option>';
      }));
      projectSelect.innerHTML = projectOptions.join('');
    }

    var assigneeSelect = document.getElementById('taskAssigneeInlineSelect');
    if (assigneeSelect) {
      var assigneeOptions = [window.CRM.i18n.t('js.br1.option_value_ne_naznachen_option_2', '<option value="">Не назначен</option>')].concat(availableUsers.map(function (u) {
        var selected = currentTask && String(currentTask.assignee_user_public_id || '') === String(u.public_id || '') ? ' selected' : '';
        return '<option value="' + escapeHtml(u.public_id || '') + '"' + selected + '>' + escapeHtml(u.full_name || u.login || u.public_id || '') + '</option>';
      }));
      assigneeSelect.innerHTML = assigneeOptions.join('');
    }

    var managerSelect = document.getElementById('taskManagerInlineSelect');
    if (managerSelect) {
      var managerOptions = [window.CRM.i18n.t('js.br1.option_value_ne_naznachen_option_3', '<option value="">Не назначен</option>')].concat(availableUsers.map(function (u) {
        var selected = currentTask && String(currentTask.project_manager_user_public_id || '') === String(u.public_id || '') ? ' selected' : '';
        return '<option value="' + escapeHtml(u.public_id || '') + '"' + selected + '>' + escapeHtml(u.full_name || u.login || u.public_id || '') + '</option>';
      }));
      managerSelect.innerHTML = managerOptions.join('');
    }

    var tagsSelect = document.getElementById('taskTagsInlineSelect');
    if (tagsSelect) {
      var selectedTagIds = currentTaskTags.map(function (tag) { return String(tag.public_id || ''); });
      tagsSelect.innerHTML = availableTags.map(function (tag) {
        var tagId = String(tag.public_id || '');
        var selected = selectedTagIds.indexOf(tagId) >= 0 ? ' selected' : '';
        return '<option value="' + escapeHtml(tagId) + '"' + selected + '>' + escapeHtml(tag.title || tag.code || tagId) + '</option>';
      }).join('');
    }

  }

  function bindTaskInlineEditors(taskId) {
    var descForm = document.getElementById('taskDescriptionInlineForm');
    var assigneeForm = document.getElementById('taskAssigneeInlineForm');
    var managerForm = document.getElementById('taskManagerInlineForm');
    var tagsForm = document.getElementById('taskTagsInlineForm');
    var projectForm = document.getElementById('taskProjectInlineForm');
    var datesForm = document.getElementById('taskDatesInlineForm');
    var descContent = document.getElementById('taskDescriptionContent');

    function openDescriptionEditor() {
      if (!descForm) return;
      var input = document.getElementById('taskDescriptionInlineInput');
      if (input) {
        setVisualEditorTextareaValue(input, currentTask && currentTask.description ? String(currentTask.description) : '');
      }
      if (descContent) descContent.classList.add('d-none');
      descForm.classList.remove('d-none');
      refreshVisualEditors(descForm, true);
      window.setTimeout(function () {
        refreshVisualEditors(descForm, true);
        var content = descForm.querySelector('.crm-ve-content');
        if (content) content.focus();
      }, 80);
    }

    function closeDescriptionEditor() {
      if (descForm) descForm.classList.add('d-none');
      if (descContent) descContent.classList.remove('d-none');
    }

    if (descForm && descForm.dataset.bound !== '1') {
      descForm.addEventListener('submit', async function (e) {
        if (e.defaultPrevented) return;
        if (window.CRM && window.CRM.VisualEditor) {
          if (typeof window.CRM.VisualEditor.hasPendingUploads === 'function' && window.CRM.VisualEditor.hasPendingUploads(descForm)) {
            e.preventDefault();
            notify(window.CRM.i18n ? window.CRM.i18n.t('visual_editor.wait_for_uploads', 'Пожалуйста, дождитесь окончания загрузки изображений...') : 'Пожалуйста, дождитесь окончания загрузки изображений...', 'warning');
            return;
          }
          if (typeof window.CRM.VisualEditor.hasUploadErrors === 'function' && window.CRM.VisualEditor.hasUploadErrors(descForm)) {
            e.preventDefault();
            notify(window.CRM.i18n ? window.CRM.i18n.t('visual_editor.resolve_upload_errors', 'Пожалуйста, повторите загрузку или удалите ошибочное изображение') : 'Пожалуйста, повторите загрузку или удалите ошибочное изображение', 'warning');
            return;
          }
        }
        e.preventDefault();
        if (!currentTaskPermissions.canEditIdentity) {
          notify(window.CRM.i18n.t('js.br1.izmenenie_opisaniya_dostupno_tolko_avtoru_zadachi', 'Изменение описания доступно только автору задачи'), 'warning');
          return;
        }
        var input = document.getElementById('taskDescriptionInlineInput');
        var description = input ? getVisualEditorTextareaValue(input).trim() : '';
        try {
          var envelope = await window.CRM.api.request('api/v1/tasks/' + taskId, {
            method: 'PATCH',
            body: {
              description: description,
              row_version: currentTask.row_version
            }
          });
          currentTask = mergeTaskState(extractTaskPayload(envelope));
          renderTaskDescription(currentTask.description);
          closeDescriptionEditor();
          await loadTaskActivity(taskId);
          notify(window.CRM.i18n.t('js.br1.opisanie_obnovleno', 'Описание обновлено'));
        } catch (error) {
          var envelopeError = error && error.envelope ? error.envelope : null;
          notify((envelopeError && envelopeError.message) || window.CRM.i18n.t('js.br1.ne_udalos_obnovit_opisanie', 'Не удалось обновить описание'), 'error');
        }
      });
      descForm.dataset.bound = '1';
    }

    if (assigneeForm && assigneeForm.dataset.bound !== '1') {
      assigneeForm.addEventListener('submit', async function (e) {
        e.preventDefault();
        if (!currentTaskPermissions.canEditAssignment) {
          notify(window.CRM.i18n.t('js.br1.izmenenie_ispolnitelya_dostupno_tolko_avtoru_zadachi', 'Изменение исполнителя доступно только автору задачи'), 'warning');
          return;
        }
        var assigneeSelect = document.getElementById('taskAssigneeInlineSelect');
        var assigneePublicId = assigneeSelect ? String(assigneeSelect.value || '').trim() : '';
        try {
          await window.CRM.api.request('api/v1/tasks/bulk', {
            method: 'POST',
            body: {
              task_public_ids: [taskId],
              changes: {
                assignee_user_public_id: assigneePublicId
              }
            }
          });
          var taskEnvelope = await window.CRM.api.request('api/v1/tasks/' + taskId);
          currentTask = mergeTaskState(extractTaskPayload(taskEnvelope));
          await loadProjectForTask();
          if (currentProject) {
            currentTask.project_public_id = currentProject.public_id || currentTask.project_public_id;
            currentTask.project_title = currentProject.title || currentTask.project_title;
            currentTask.project_manager_user_public_id = currentProject.manager_user_public_id || currentTask.project_manager_user_public_id;
            currentTask.project_manager_name = currentProject.manager_user_name || currentTask.project_manager_name;
          }
          renderTaskSidebarSummary();
          assigneeForm.classList.add('d-none');
          await loadTaskActivity(taskId);
          notify(window.CRM.i18n.t('js.br1.ispolnitel_obnovlen', 'Исполнитель обновлен'));
        } catch (error) {
          var envelopeError = error && error.envelope ? error.envelope : null;
          notify((envelopeError && envelopeError.message) || window.CRM.i18n.t('js.br1.ne_udalos_obnovit_ispolnitelya', 'Не удалось обновить исполнителя'), 'error');
        }
      });
      assigneeForm.dataset.bound = '1';
    }

    if (managerForm && managerForm.dataset.bound !== '1') {
      managerForm.addEventListener('submit', async function (e) {
        e.preventDefault();
        if (!currentTaskPermissions.canEditAssignment) {
          notify(window.CRM.i18n.t('js.br1.izmenenie_menedzhera_dostupno_tolko_avtoru_zadachi', 'Изменение менеджера доступно только автору задачи'), 'warning');
          return;
        }
        var managerSelect = document.getElementById('taskManagerInlineSelect');
        var managerPublicId = managerSelect ? String(managerSelect.value || '').trim() : '';
        if (!currentTask.project_public_id) {
          notify(window.CRM.i18n.t('js.br1.chtoby_naznachit_menedzhera_snachala_privyazhite_zadach', 'Чтобы назначить менеджера, сначала привяжите задачу к проекту'), 'warning');
          return;
        }
        try {
          await loadProjectForTask();
          if (currentProject) {
            await window.CRM.api.request('api/v1/projects/' + currentTask.project_public_id, {
              method: 'PATCH',
              body: {
                row_version: currentProject.row_version,
                manager_user_public_id: managerPublicId
              }
            });
          }
          await loadProjectForTask();
          var taskEnvelope = await window.CRM.api.request('api/v1/tasks/' + taskId);
          currentTask = mergeTaskState(extractTaskPayload(taskEnvelope));
          if (currentProject && currentProject.manager_user_public_id) {
            currentTask.project_manager_user_public_id = currentProject.manager_user_public_id;
            currentTask.project_manager_name = currentProject.manager_user_name || currentTask.project_manager_name;
          } else {
            currentTask.project_manager_user_public_id = '';
            currentTask.project_manager_name = '';
          }
          renderTaskSidebarSummary();
          managerForm.classList.add('d-none');
          await loadTaskActivity(taskId);
          notify(window.CRM.i18n.t('js.br1.menedzher_obnovlen', 'Менеджер обновлен'));
        } catch (error) {
          var envelopeError = error && error.envelope ? error.envelope : null;
          notify((envelopeError && envelopeError.message) || window.CRM.i18n.t('js.br1.ne_udalos_obnovit_menedzhera', 'Не удалось обновить менеджера'), 'error');
        }
      });
      managerForm.dataset.bound = '1';
    }

    if (projectForm && projectForm.dataset.bound !== '1') {
      projectForm.addEventListener('submit', async function (e) {
        e.preventDefault();
        if (!currentTaskPermissions.canEditProject) {
          notify(window.CRM.i18n.t('js.br1.izmenenie_proekta_dostupno_tolko_avtoru_zadachi', 'Изменение проекта доступно только автору задачи'), 'warning');
          return;
        }
        var projectSelect = document.getElementById('taskProjectInlineSelect');
        var projectPublicId = projectSelect ? String(projectSelect.value || '').trim() : '';
        try {
          var envelope = await window.CRM.api.request('api/v1/tasks/' + taskId, {
            method: 'PATCH',
            body: {
              project_public_id: projectPublicId,
              row_version: currentTask.row_version
            }
          });
          currentTask = mergeTaskState(extractTaskPayload(envelope));
          await loadProjectForTask();
          if (currentProject) {
            currentTask.project_title = currentProject.title || currentTask.project_title;
            currentTask.project_manager_user_public_id = currentProject.manager_user_public_id || currentTask.project_manager_user_public_id;
            currentTask.project_manager_name = currentProject.manager_user_name || currentTask.project_manager_name;
          } else {
            currentTask.project_manager_user_public_id = '';
            currentTask.project_manager_name = '';
          }
          var subtitle = document.querySelector('.crm-subtitle');
          if (subtitle) {
            subtitle.textContent = window.CRM.i18n.t('js.br1.proekt', 'Проект: ') + (currentTask.project_title || '—')
              + window.CRM.i18n.t('js.br1.dedlayn_2', ' · Дедлайн: ') + (currentTask.due_at ? formatDate(currentTask.due_at) : window.CRM.i18n.t('js.br1.ne_zadan', 'не задан'));
          }
          renderTaskSidebarSummary();
          renderTaskMetaChips();
          projectForm.classList.add('d-none');
          await loadTaskActivity(taskId);
          notify(window.CRM.i18n.t('js.br1.proekt_zadachi_obnovlen', 'Проект задачи обновлен'));
        } catch (error) {
          var envelopeError = error && error.envelope ? error.envelope : null;
          notify((envelopeError && envelopeError.message) || window.CRM.i18n.t('js.br1.ne_udalos_obnovit_proekt_zadachi', 'Не удалось обновить проект задачи'), 'error');
        }
      });
      projectForm.dataset.bound = '1';
    }

    if (tagsForm && tagsForm.dataset.bound !== '1') {
      tagsForm.addEventListener('submit', async function (e) {
        e.preventDefault();
        if (!currentTaskPermissions.canEditTags) {
          notify(window.CRM.i18n.t('js.br1.izmenenie_tegov_dostupno_tolko_avtoru_zadachi', 'Изменение тегов доступно только автору задачи'), 'warning');
          return;
        }
        var tagsSelect = document.getElementById('taskTagsInlineSelect');
        var selectedTagIds = tagsSelect
          ? Array.prototype.slice.call(tagsSelect.selectedOptions).map(function (opt) { return String(opt.value || '').trim(); }).filter(Boolean)
          : [];
        var currentTagIds = currentTaskTags.map(function (tag) { return String(tag.public_id || ''); });
        var addTagIds = selectedTagIds.filter(function (id) { return currentTagIds.indexOf(id) < 0; });
        var removeTagIds = currentTagIds.filter(function (id) { return selectedTagIds.indexOf(id) < 0; });

        try {
          if (!addTagIds.length && !removeTagIds.length) {
            notify(window.CRM.i18n.t('js.br1.izmeneniy_po_tegam_net', 'Изменений по тегам нет'), 'warning');
            tagsForm.classList.add('d-none');
            return;
          }

          for (var i = 0; i < addTagIds.length; i += 1) {
            await window.CRM.api.request('api/v1/tasks/' + taskId + '/tags/' + addTagIds[i], {
              method: 'POST'
            });
          }
          for (var j = 0; j < removeTagIds.length; j += 1) {
            await window.CRM.api.request('api/v1/tasks/' + taskId + '/tags/' + removeTagIds[j], {
              method: 'DELETE'
            });
          }

          await loadTaskTags(taskId);
          renderTaskMetaChips();
          renderTaskSidebarSummary();
          tagsForm.classList.add('d-none');
          await loadTaskActivity(taskId);
          notify(window.CRM.i18n.t('js.br1.tegi_zadachi_obnovleny', 'Теги задачи обновлены'));
        } catch (error) {
          var envelopeError = error && error.envelope ? error.envelope : null;
          notify((envelopeError && envelopeError.message) || window.CRM.i18n.t('js.br1.ne_udalos_obnovit_tegi_zadachi', 'Не удалось обновить теги задачи'), 'error');
        }
      });
      tagsForm.dataset.bound = '1';
    }

    var datesForm = document.getElementById('taskDatesInlineForm');
    if (datesForm && datesForm.dataset.bound !== '1') {
      datesForm.addEventListener('submit', async function (e) {
        e.preventDefault();
        if (!currentTaskPermissions.canEditIdentity) {
          notify(window.CRM.i18n.t('js.br1.izmenenie_srokov_dostupno_tolko_avtoru_zadachi', 'Изменение сроков доступно только автору задачи'), 'warning');
          return;
        }
        var startAt = String((document.getElementById('taskDatesStartAt') || {}).value || '').trim();
        var dueAt = String((document.getElementById('taskDatesDueAt') || {}).value || '').trim();
        var endAt = String((document.getElementById('taskDatesEndAt') || {}).value || '').trim();
        // Always send all three date fields so clearing a date (empty value) also
        // persists as NULL on the server instead of being silently dropped.
        var body = {
          row_version: currentTask.row_version,
          start_at: startAt ? startAt.replace('T', ' ') : '',
          due_at: dueAt ? dueAt.replace('T', ' ') : '',
          end_at: endAt ? endAt.replace('T', ' ') : ''
        };
        try {
          var envelope = await window.CRM.api.request('api/v1/tasks/' + taskId, {
            method: 'PATCH',
            body: body
          });
          currentTask = mergeTaskState(extractTaskPayload(envelope));
          renderTaskSidebarSummary();
          var subtitle = document.querySelector('.crm-subtitle');
          if (subtitle) {
            subtitle.textContent = window.CRM.i18n.t('js.br1.proekt_2', 'Проект: ') + (currentTask.project_title || '—')
              + window.CRM.i18n.t('js.br1.dedlayn_3', ' · Дедлайн: ') + (currentTask.due_at ? formatDate(currentTask.due_at) : window.CRM.i18n.t('js.br1.ne_zadan_2', 'не задан'));
          }
          datesForm.classList.add('d-none');
          await loadTaskActivity(taskId);
          notify(window.CRM.i18n.t('js.br1.sroki_zadachi_obnovleny', 'Сроки задачи обновлены'));
        } catch (error) {
          var envelopeError = error && error.envelope ? error.envelope : null;
          notify((envelopeError && envelopeError.message) || window.CRM.i18n.t('js.br1.ne_udalos_obnovit_sroki_zadachi', 'Не удалось обновить сроки задачи'), 'error');
        }
      });
      datesForm.dataset.bound = '1';
    }

    var summaryCard = document.getElementById('taskSummaryCard');
    var descSection = document.querySelector('.crm-task-description-summary');
    [summaryCard, descSection].forEach(function (container) {
      if (!container || container.dataset.inlineBound === '1') return;
      container.addEventListener('click', function (e) {
        var toggle = e.target.closest('[data-task-inline-toggle]');
        if (toggle) {
          var block = String(toggle.getAttribute('data-task-inline-toggle') || '');
          if (block === 'description') {
            if (!currentTaskPermissions.canEditIdentity) {
              notify(window.CRM.i18n.t('js.br1.izmenenie_opisaniya_dostupno_tolko_avtoru_zadachi_2', 'Изменение описания доступно только автору задачи'), 'warning');
              return;
            }
            openDescriptionEditor();
          }
          if (block === 'assignee') {
            if (!currentTaskPermissions.canEditAssignment) {
              notify(window.CRM.i18n.t('js.br1.izmenenie_ispolnitelya_dostupno_tolko_avtoru_zadachi_2', 'Изменение исполнителя доступно только автору задачи'), 'warning');
              return;
            }
            var assigneeInlineForm = document.getElementById('taskAssigneeInlineForm');
            if (assigneeInlineForm) assigneeInlineForm.classList.remove('d-none');
          }
          if (block === 'manager') {
            if (!currentTaskPermissions.canEditAssignment) {
              notify(window.CRM.i18n.t('js.br1.izmenenie_menedzhera_dostupno_tolko_avtoru_zadachi_2', 'Изменение менеджера доступно только автору задачи'), 'warning');
              return;
            }
            var managerInlineForm = document.getElementById('taskManagerInlineForm');
            if (managerInlineForm) managerInlineForm.classList.remove('d-none');
          }
          if (block === 'project') {
            if (!currentTaskPermissions.canEditProject) {
              notify(window.CRM.i18n.t('js.br1.izmenenie_proekta_dostupno_tolko_avtoru_zadachi_2', 'Изменение проекта доступно только автору задачи'), 'warning');
              return;
            }
            var projectInlineForm = document.getElementById('taskProjectInlineForm');
            if (projectInlineForm) projectInlineForm.classList.remove('d-none');
          }
          if (block === 'tags') {
            if (!currentTaskPermissions.canEditTags) {
              notify(window.CRM.i18n.t('js.br1.izmenenie_tegov_dostupno_tolko_avtoru_zadachi_2', 'Изменение тегов доступно только автору задачи'), 'warning');
              return;
            }
            var tagsInlineForm = document.getElementById('taskTagsInlineForm');
            if (tagsInlineForm) tagsInlineForm.classList.remove('d-none');
          }
          if (block === 'dates') {
            if (!currentTaskPermissions.canEditIdentity) {
              notify(window.CRM.i18n.t('js.br1.izmenenie_srokov_dostupno_tolko_avtoru_zadachi_2', 'Изменение сроков доступно только автору задачи'), 'warning');
              return;
            }
            var datesInlineForm = document.getElementById('taskDatesInlineForm');
            if (datesInlineForm) datesInlineForm.classList.remove('d-none');
          }
          return;
        }

        var cancel = e.target.closest('[data-task-inline-cancel]');
        if (!cancel) return;
        var cancelTarget = String(cancel.getAttribute('data-task-inline-cancel') || '');
        if (cancelTarget === 'description') closeDescriptionEditor();
        if (cancelTarget === 'assignee' && assigneeForm) assigneeForm.classList.add('d-none');
        if (cancelTarget === 'manager' && managerForm) managerForm.classList.add('d-none');
        if (cancelTarget === 'tags' && tagsForm) tagsForm.classList.add('d-none');
        if (cancelTarget === 'project' && projectForm) projectForm.classList.add('d-none');
        if (cancelTarget === 'dates' && datesForm) datesForm.classList.add('d-none');
      });
      container.dataset.inlineBound = '1';
    });
  }

  function buildTaskStatusMenuItems(currentStatusCode) {
    var options = orderedTaskStatuses(currentStatusCode || (currentTask && currentTask.status_code ? currentTask.status_code : ''));
    var currentCode = String(currentStatusCode || (currentTask && currentTask.status_code) || '');
    return options.map(function (item) {
      var code = String(item.code || '');
      var selected = currentCode === code;
      return '<li><button class="dropdown-item' + (selected ? ' active' : '') + '" type="button" data-task-status-option="' + escapeHtml(code) + '"' + (selected ? ' disabled aria-current="true"' : '') + '>' + escapeHtml(item.title || code) + '</button></li>';
    }).join('');
  }

  function renderTaskMetaChips() {
    var chips = document.getElementById('taskMetaChips');
    if (!chips || !currentTask) return;

    var taskClientTitle = String(currentTask.task_client_title || currentTask.client_title || '').trim();
    var taskClientPublicId = String(currentTask.task_client_public_id || currentTask.client_public_id || '').trim();
    var clientChip = taskClientTitle
      ? '<a class="crm-chip crm-chip-client text-decoration-none" href="index.php?route=client-detail&client_public_id=' + encodeURIComponent(taskClientPublicId) + '" title="' + escapeHtml(window.CRM.i18n.t('js.pab.client', 'Client') + ': ' + taskClientTitle) + '"><i class="fa-regular fa-building me-1" aria-hidden="true"></i>' + escapeHtml(taskClientTitle) + '</a>'
      : '';

    var tagsHtml = currentTaskTags.map(function (tag) {
      return '<span class="crm-chip crm-tag-chip-link" data-task-tag-filter="' + escapeHtml(tag.public_id || '') + '" style="background:' + escapeHtml(tag.color || '#6b7280') + ';color:#fff;cursor:pointer">'
        + escapeHtml(tag.title || tag.code || tag.public_id || '') + '</span>';
    }).join('');

    // External guests are read-only on tasks (PATCH routes are not
    // external_ok): render the status as a plain badge, no dropdown.
    var isExternalGuest = false;
    if (window.CRM.api && typeof window.CRM.api.getUser === 'function') {
      var currentUserObj = window.CRM.api.getUser();
      isExternalGuest = Boolean(currentUserObj && currentUserObj.is_external);
    }
    var canChangeStatus = Boolean(currentTaskPermissions && currentTaskPermissions.canWorkItems);
    chips.innerHTML = ''
      + (isExternalGuest
        ? '<span id="taskStatusBadge" class="crm-badge ' + statusBadgeClass(currentTask.status_code) + '">' + escapeHtml(statusLabel(currentTask.status_code)) + '</span>'
        : '<div class="dropdown crm-task-status-dropdown">'
          + '<button id="taskStatusBadge" class="crm-badge dropdown-toggle ' + statusBadgeClass(currentTask.status_code) + '" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="' + escapeHtml(window.CRM.i18n.t('task_detail.status_select_label', 'Статус задачи')) + '"' + (canChangeStatus ? '' : ' disabled aria-disabled="true"') + '>' + escapeHtml(statusLabel(currentTask.status_code)) + '</button>'
          + '<ul class="dropdown-menu crm-task-status-menu" id="taskStatusMenu" aria-labelledby="taskStatusBadge">'
          + buildTaskStatusMenuItems(currentTask.status_code)
          + '</ul>'
          + '</div>')
      + '<span class="crm-chip" id="taskPriorityChip">' + escapeHtml(priorityLabel(currentTask.priority_code)) + '</span>'
      + clientChip
      + tagsHtml;

    applyTaskStatusBadgeColor(document.getElementById('taskStatusBadge'), currentTask.status_code);
  }

  async function loadTaskTags(taskId) {
    try {
      var envelope = await window.CRM.api.request('api/v1/tasks/' + taskId + '/tags');
      currentTaskTags = window.CRM.api.items(envelope);
    } catch (e) {
      currentTaskTags = [];
    }
  }

  async function loadProjectForTask() {
    if (!currentTask || !currentTask.project_public_id) {
      currentProject = null;
      return;
    }
    try {
      var envelope = await window.CRM.api.request('api/v1/projects/' + currentTask.project_public_id);
      currentProject = envelope && envelope.data ? envelope.data.project : null;
    } catch (e) {
      currentProject = null;
    }
  }

  async function loadTaskReferenceData() {
    var pUsers = window.CRM.api.request('api/v1/tasks/assignee-options', { query: { limit: 500 } })
      .then(function (res) { availableUsers = window.CRM.api.items(res); })
      .catch(function () { availableUsers = []; });

    var pTags = window.CRM.api.request('api/v1/tags', { query: { limit: 100 } })
      .then(function (res) { availableTags = window.CRM.api.items(res); })
      .catch(function () { availableTags = []; });

    var pProjects = window.CRM.api.request('api/v1/projects', { query: { limit: 100 } })
      .then(function (res) { availableProjects = window.CRM.api.items(res); })
      .catch(function () { availableProjects = []; });

    var pStatuses = loadTaskStatusesDictionary().catch(function () {});

    await Promise.all([pUsers, pTags, pProjects, pStatuses]);

    renderCreateTaskProjectOptions();
  }

  function renderTaskManagePanel(permissions) {
    var panel = document.getElementById('taskManagePanel');
    if (!panel) return;
    var canEditIdentity = Boolean(permissions && permissions.canEditIdentity);
    var canEditWorkflow = Boolean(permissions && permissions.canEditWorkflow);
    var canEditAssignment = Boolean(permissions && permissions.canEditAssignment);
    var canEditProject = Boolean(permissions && permissions.canEditProject);
    var canEditTags = Boolean(permissions && permissions.canEditTags);

    var assigneeOptions = [window.CRM.i18n.t('js.br1.option_value_ne_naznachen_option_4', '<option value="">Не назначен</option>')].concat(availableUsers.map(function (u) {
      var selected = currentTask && currentTask.assignee_user_public_id && String(currentTask.assignee_user_public_id) === String(u.public_id) ? ' selected' : '';
      return '<option value="' + escapeHtml(u.public_id || '') + '"' + selected + '>' + escapeHtml(u.full_name || u.login || u.public_id || '') + '</option>';
    })).join('');

    var managerOptions = [window.CRM.i18n.t('js.br1.option_value_ne_naznachen_option_5', '<option value="">Не назначен</option>')].concat(availableUsers.map(function (u) {
      var selected = currentTask && currentTask.project_manager_user_public_id && String(currentTask.project_manager_user_public_id) === String(u.public_id) ? ' selected' : '';
      return '<option value="' + escapeHtml(u.public_id || '') + '"' + selected + '>' + escapeHtml(u.full_name || u.login || u.public_id || '') + '</option>';
    })).join('');

    var projectOptions = [window.CRM.i18n.t('js.br1.option_value_bez_proekta_option_3', '<option value="">Без проекта</option>')].concat(availableProjects.map(function (project) {
      var selected = currentTask && currentTask.project_public_id && String(currentTask.project_public_id) === String(project.public_id) ? ' selected' : '';
      return '<option value="' + escapeHtml(project.public_id || '') + '"' + selected + '>' + escapeHtml(project.title || project.public_id || '') + '</option>';
    })).join('');

    var currentTagIds = currentTaskTags.map(function (t) { return String(t.public_id || ''); });
    var tagOptions = availableTags.map(function (t) {
      var selected = currentTagIds.indexOf(String(t.public_id || '')) >= 0 ? ' selected' : '';
      return '<option value="' + escapeHtml(t.public_id || '') + '"' + selected + '>' + escapeHtml(t.title || t.code || t.public_id || '') + '</option>';
    }).join('');

    var fallbackTaskStatuses = [
      { code: 'new', title: window.CRM.i18n.t('js.br1.novaya', 'Новая'), sort_order: 10 },
      { code: 'in_progress', title: window.CRM.i18n.t('js.br1.v_rabote_4', 'В работе'), sort_order: 20 },
      { code: 'blocked', title: window.CRM.i18n.t('js.br1.blokirovano_3', 'Блокировано'), sort_order: 30 },
      { code: 'done', title: window.CRM.i18n.t('js.br1.gotovo_4', 'Готово'), sort_order: 40 }
    ];
    var taskStatuses = (availableTaskStatuses && availableTaskStatuses.length) ? availableTaskStatuses.slice() : fallbackTaskStatuses.slice();
    if (currentTask && currentTask.status_code) {
      var currentCode = String(currentTask.status_code);
      var exists = taskStatuses.some(function (item) { return String(item.code) === currentCode; });
      if (!exists) {
        taskStatuses.push({
          code: currentCode,
          title: statusLabel(currentCode),
          sort_order: 999
        });
      }
    }
    taskStatuses.sort(function (a, b) { return Number(a.sort_order || 0) - Number(b.sort_order || 0); });
    var statusOptions = taskStatuses.map(function (item) {
      var code = String(item.code || '');
      var selected = currentTask && String(currentTask.status_code || '') === code ? ' selected' : '';
      return '<option value="' + escapeHtml(code) + '"' + selected + '>' + escapeHtml(item.title || code) + '</option>';
    }).join('');

    var currentTagTitles = currentTaskTags.length
      ? currentTaskTags.map(function (tag) { return escapeHtml(tag.title || tag.code || tag.public_id || '—'); }).join(', ')
      : window.CRM.i18n.t('js.br1.net_tegov_2', 'Нет тегов');
    var currentProjectTitle = window.CRM.i18n.t('js.br1.bez_proekta_2', 'Без проекта');
    if (currentTask && currentTask.project_public_id) {
      var selectedProject = availableProjects.find(function (project) {
        return String(project.public_id || '') === String(currentTask.project_public_id || '');
      });
      currentProjectTitle = selectedProject
        ? String(selectedProject.title || selectedProject.public_id || window.CRM.i18n.t('js.br1.bez_proekta_3', 'Без проекта'))
        : String(currentTask.project_public_id || window.CRM.i18n.t('js.br1.bez_proekta_4', 'Без проекта'));
    }

    panel.innerHTML = ''
      + '<div class="crm-card p-3 bg-light-subtle">'
      + window.CRM.i18n.t('js.br1.div_class_d_flex_justify_content_between_align_items_ce', '<div class="d-flex justify-content-between align-items-center mb-3"><h3 class="h6 mb-0">Параметры задачи</h3><small class="text-muted">')
      + (canEditIdentity ? window.CRM.i18n.t('js.br1.vy_avtor_zadachi_dostupno_redaktirovanie_vsekh_parametr', 'Вы автор задачи: доступно редактирование всех параметров.') : (canEditWorkflow ? window.CRM.i18n.t('js.br1.vy_ispolnitel_zadachi_dostupno_rabochee_izmenenie_statu', 'Вы исполнитель задачи: доступно рабочее изменение статуса и приоритета.') : window.CRM.i18n.t('js.br1.redaktirovanie_parametrov_nedostupno', 'Редактирование параметров недоступно.')))
      + '</small></div>'
      + '<div class="row g-3">'
      + '<div class="col-lg-12">'
      + '<article class="border rounded-3 p-3 h-100">'
      + window.CRM.i18n.t('js.br1.div_class_d_flex_justify_content_between_align_items_ce_2', '<div class="d-flex justify-content-between align-items-center mb-2"><h4 class="h6 mb-0">Название и описание</h4><button type="button" class="btn btn-sm crm-btn-secondary" data-task-edit-toggle="identity"') + (canEditIdentity ? '' : ' disabled') + ' aria-label="Edit"><i class="fa-solid fa-pen" aria-hidden="true"></i></button></div>'
      + window.CRM.i18n.t('js.br1.div_class_small_text_muted_mb_1_nazvanie_div_div_class', '<div class="small text-muted mb-1">Название</div><div class="mb-2">') + escapeHtml(currentTask && currentTask.title || '—') + '</div>'
      + window.CRM.i18n.t('js.br1.div_class_small_text_muted_mb_1_opisanie_div_div_class', '<div class="small text-muted mb-1">Описание</div><div class="mb-2">') + escapeHtml(currentTask && currentTask.description || window.CRM.i18n.t('js.br1.opisanie_otsutstvuet', 'Описание отсутствует')) + '</div>'
      + '<form class="row g-2 d-none" data-task-manage-form="identity">'
      + window.CRM.i18n.t('js.br1.div_class_col_md_6_label_class_form_label_nazvanie_labe', '<div class="col-md-6"><label class="form-label">Название</label><input class="form-control" name="title" maxlength="255" value="') + escapeHtml(currentTask && currentTask.title || '') + '"></div>'
      + window.CRM.i18n.t('js.br1.div_class_col_md_6_label_class_form_label_opisanie_labe', '<div class="col-md-6"><label class="form-label">Описание</label><textarea class="form-control" name="description" rows="3" data-crm-visual-editor="1">') + escapeHtml(currentTask && currentTask.description || '') + '</textarea></div>'
      + window.CRM.i18n.t('js.br1.div_class_col_12_d_flex_gap_2_button_type_submit_class', '<div class="col-12 d-flex gap-2"><button type="submit" class="btn btn-sm crm-btn-primary">Сохранить</button><button type="button" class="btn btn-sm crm-btn-secondary" data-task-edit-cancel="identity">Отмена</button></div>')
      + '</form>'
      + '</article>'
      + '</div>'
      + '<div class="col-lg-6">'
      + '<article class="border rounded-3 p-3 h-100">'
      + window.CRM.i18n.t('js.br1.div_class_d_flex_justify_content_between_align_items_ce_3', '<div class="d-flex justify-content-between align-items-center mb-2"><h4 class="h6 mb-0">Статус и приоритет</h4><button type="button" class="btn btn-sm crm-btn-secondary" data-task-edit-toggle="workflow"') + (canEditWorkflow ? '' : ' disabled') + ' aria-label="Edit"><i class="fa-solid fa-pen" aria-hidden="true"></i></button></div>'
      + '<div class="small text-muted mb-1">' + escapeHtml(window.CRM.i18n.t('js.pab.status', 'Статус')) + '</div><div class="mb-2">' + taskStatusBadgeHtml(currentTask && currentTask.status_code || 'new') + '</div>'
      + window.CRM.i18n.t('js.br1.div_class_small_text_muted_mb_1_prioritet_div_div_class', '<div class="small text-muted mb-1">Приоритет</div><div class="mb-2">') + escapeHtml(priorityLabel(currentTask && currentTask.priority_code || 'normal')) + '</div>'
      + '<form class="row g-2 d-none" data-task-manage-form="workflow">'
      + window.CRM.i18n.t('js.br1.div_class_col_6_label_class_form_label_status_label_sel', '<div class="col-6"><label class="form-label">Статус</label><select class="form-select" name="status">') + statusOptions + '</select></div>'
      + window.CRM.i18n.t('js.br1.div_class_col_6_label_class_form_label_prioritet_label', '<div class="col-6"><label class="form-label">Приоритет</label><select class="form-select" name="priority">')
      + '<option value="low"' + (currentTask && currentTask.priority_code === 'low' ? ' selected' : '') + window.CRM.i18n.t('js.br1.nizkiy_option', '>Низкий</option>')
      + '<option value="normal"' + (currentTask && currentTask.priority_code === 'normal' ? ' selected' : '') + window.CRM.i18n.t('js.br1.normalnyy_option', '>Нормальный</option>')
      + '<option value="high"' + (currentTask && currentTask.priority_code === 'high' ? ' selected' : '') + window.CRM.i18n.t('js.br1.vysokiy_option', '>Высокий</option>')
      + '<option value="urgent"' + (currentTask && currentTask.priority_code === 'urgent' ? ' selected' : '') + window.CRM.i18n.t('js.br1.srochnyy_option', '>Срочный</option>')
      + '</select></div>'
      + window.CRM.i18n.t('js.br1.div_class_col_12_d_flex_gap_2_button_type_submit_class_2', '<div class="col-12 d-flex gap-2"><button type="submit" class="btn btn-sm crm-btn-primary">Сохранить</button><button type="button" class="btn btn-sm crm-btn-secondary" data-task-edit-cancel="workflow">Отмена</button></div>')
      + '</form>'
      + '</article>'
      + '</div>'
      + '<div class="col-lg-6">'
      + '<article class="border rounded-3 p-3 h-100">'
      + window.CRM.i18n.t('js.br1.div_class_d_flex_justify_content_between_align_items_ce_4', '<div class="d-flex justify-content-between align-items-center mb-2"><h4 class="h6 mb-0">Исполнители</h4><button type="button" class="btn btn-sm crm-btn-secondary" data-task-edit-toggle="assignment"') + (canEditAssignment ? '' : ' disabled') + ' aria-label="Edit"><i class="fa-solid fa-pen" aria-hidden="true"></i></button></div>'
      + window.CRM.i18n.t('js.br1.div_class_small_text_muted_mb_1_ispolnitel_div_div_clas', '<div class="small text-muted mb-1">Исполнитель</div><div class="mb-2">') + escapeHtml(currentTask && (currentTask.assignee_name || currentTask.assignee_login || currentTask.assignee_user_public_id) || window.CRM.i18n.t('js.br1.ne_naznachen_3', 'Не назначен')) + '</div>'
      + window.CRM.i18n.t('js.br1.div_class_small_text_muted_mb_1_menedzher_proekta_div_d', '<div class="small text-muted mb-1">Менеджер проекта</div><div class="mb-2">') + escapeHtml(currentTask && (currentTask.project_manager_name || currentTask.project_manager_user_public_id) || window.CRM.i18n.t('js.br1.ne_naznachen_4', 'Не назначен')) + '</div>'
      + '<form class="row g-2 d-none" data-task-manage-form="assignment">'
      + window.CRM.i18n.t('js.br1.div_class_col_6_label_class_form_label_ispolnitel_label', '<div class="col-6"><label class="form-label">Исполнитель</label><select class="form-select" name="assignee_user_public_id">') + assigneeOptions + '</select></div>'
      + window.CRM.i18n.t('js.br1.div_class_col_6_label_class_form_label_menedzher_proekt', '<div class="col-6"><label class="form-label">Менеджер проекта</label><select class="form-select" name="manager_user_public_id">') + managerOptions + '</select></div>'
      + window.CRM.i18n.t('js.br1.div_class_col_12_small_class_text_muted_menedzher_nazna', '<div class="col-12"><small class="text-muted">Менеджер назначается на выбранный проект. Если у задачи нет проекта, сначала выберите проект в блоке «Проект».</small></div>')
      + window.CRM.i18n.t('js.br1.div_class_col_12_d_flex_gap_2_button_type_submit_class_3', '<div class="col-12 d-flex gap-2"><button type="submit" class="btn btn-sm crm-btn-primary">Сохранить</button><button type="button" class="btn btn-sm crm-btn-secondary" data-task-edit-cancel="assignment">Отмена</button></div>')
      + '</form>'
      + '</article>'
      + '</div>'
      + '<div class="col-lg-6">'
      + '<article class="border rounded-3 p-3 h-100">'
      + window.CRM.i18n.t('js.br1.div_class_d_flex_justify_content_between_align_items_ce_5', '<div class="d-flex justify-content-between align-items-center mb-2"><h4 class="h6 mb-0">Проект</h4><button type="button" class="btn btn-sm crm-btn-secondary" data-task-edit-toggle="project"') + (canEditProject ? '' : ' disabled') + ' aria-label="Edit"><i class="fa-solid fa-pen" aria-hidden="true"></i></button></div>'
      + window.CRM.i18n.t('js.br1.div_class_small_text_muted_mb_1_tekushchiy_proekt_div_d', '<div class="small text-muted mb-1">Текущий проект</div><div class="mb-2">') + escapeHtml(currentProjectTitle) + '</div>'
      + '<form class="row g-2 d-none" data-task-manage-form="project">'
      + window.CRM.i18n.t('js.br1.div_class_col_12_label_class_form_label_proekt_label_se', '<div class="col-12"><label class="form-label">Проект</label><select class="form-select" name="project_public_id">') + projectOptions + '</select></div>'
      + window.CRM.i18n.t('js.br1.div_class_col_12_d_flex_gap_2_button_type_submit_class_4', '<div class="col-12 d-flex gap-2"><button type="submit" class="btn btn-sm crm-btn-primary">Сохранить</button><button type="button" class="btn btn-sm crm-btn-secondary" data-task-edit-cancel="project">Отмена</button></div>')
      + '</form>'
      + '</article>'
      + '</div>'
      + '<div class="col-lg-6">'
      + '<article class="border rounded-3 p-3 h-100">'
      + window.CRM.i18n.t('js.br1.div_class_d_flex_justify_content_between_align_items_ce_6', '<div class="d-flex justify-content-between align-items-center mb-2"><h4 class="h6 mb-0">Теги</h4><button type="button" class="btn btn-sm crm-btn-secondary" data-task-edit-toggle="tags"') + (canEditTags ? '' : ' disabled') + ' aria-label="Edit"><i class="fa-solid fa-pen" aria-hidden="true"></i></button></div>'
      + window.CRM.i18n.t('js.br1.div_class_small_text_muted_mb_1_naznachennye_tegi_div_d', '<div class="small text-muted mb-1">Назначенные теги</div><div class="mb-2">') + currentTagTitles + '</div>'
      + '<form class="row g-2 d-none" data-task-manage-form="tags">'
      + window.CRM.i18n.t('js.br1.div_class_col_12_label_class_form_label_tegi_label_sele', '<div class="col-12"><label class="form-label">Теги</label><select class="form-select" name="tag_public_ids" multiple size="5">') + tagOptions + '</select></div>'
      + window.CRM.i18n.t('js.br1.div_class_col_12_d_flex_gap_2_button_type_submit_class_5', '<div class="col-12 d-flex gap-2"><button type="submit" class="btn btn-sm crm-btn-primary">Сохранить</button><button type="button" class="btn btn-sm crm-btn-secondary" data-task-edit-cancel="tags">Отмена</button></div>')
      + '</form>'
      + '</article>'
      + '</div>'
      + '</div>'
      + '</div>';

    refreshVisualEditors(panel, true);
  }

  function renderTaskComments(items) {
    var list = document.getElementById('commentsList');
    if (!list) return;
    setTaskTabCounter('detailCommentsCounter', Array.isArray(items) ? items.length : 0);

    // The compose-form checkbox only exists in an internal viewer's DOM
    // (task_detail.php gates it behind is_external_user, same pattern used
    // everywhere else on this page) — reuse its presence as the "am I an
    // internal viewer" signal instead of threading a separate flag through.
    var isInternalViewer = Boolean(document.getElementById('commentVisibilityClient'));

    list.innerHTML = items.length ? items.map(function (item) {
      var canEditComment = currentUserPublicId !== ''
        && String(item.author_public_id || '') === currentUserPublicId;
      var editButton = canEditComment
        ? '<button type="button" class="btn btn-sm crm-btn-secondary" data-comment-edit="' + escapeHtml(item.public_id || '') + window.CRM.i18n.t('js.br1.redaktirovat_button', '">Редактировать</button>')
        : '';
      // Deleting a comment goes through DELETE /api/v1/comments/{public_id}.
      // The route is open to any authenticated user; the server only allows
      // the author (or root / task participants) via CommentService. The
      // author therefore gets the button even without task.manage.
      var deleteButton = (canEditComment || hasPermission('task.manage'))
        ? '<button type="button" class="btn btn-sm crm-btn-secondary" data-comment-delete="' + escapeHtml(item.public_id || '') + window.CRM.i18n.t('js.br1.udalit_kommentariy_button', '">Удалить</button>')
        : '';
      var itemVisibility = String(item.visibility || 'internal');
      // Only an internal viewer sees/toggles this — a guest only ever receives
      // visibility=client comments in the first place (CommentService filters
      // server-side), so the badge/toggle would be redundant noise for them.
      var visibilityBadge = '';
      var toggleVisibilityButton = '';
      if (isInternalViewer) {
        visibilityBadge = itemVisibility === 'client'
          ? '<span class="crm-badge crm-badge-info" title="' + escapeHtml(window.CRM.i18n.t('js.br1.comment_visibility_client_hint', 'Виден приглашённому пользователю (клиенту/фрилансеру), если такой привязан к задаче')) + '">' + escapeHtml(window.CRM.i18n.t('js.br1.comment_visibility_client_badge', 'Видно приглашённому')) + '</span>'
          : '<span class="crm-badge crm-badge-muted" title="' + escapeHtml(window.CRM.i18n.t('js.br1.comment_visibility_internal_hint', 'Виден только сотрудникам компании')) + '">' + escapeHtml(window.CRM.i18n.t('js.br1.comment_visibility_internal_badge', 'Внутренний')) + '</span>';
        if (canEditComment || hasPermission('task.manage')) {
          toggleVisibilityButton = '<button type="button" class="btn btn-sm crm-btn-secondary" data-comment-toggle-visibility="' + escapeHtml(item.public_id || '') + '" data-current-visibility="' + escapeHtml(itemVisibility) + '">'
            + escapeHtml(itemVisibility === 'client'
              ? window.CRM.i18n.t('js.br1.comment_make_internal_btn', 'Скрыть от приглашённого')
              : window.CRM.i18n.t('js.br1.comment_make_client_btn', 'Показать приглашённому'))
            + '</button>';
        }
      }
      var commentActionsHtml = (editButton || deleteButton || toggleVisibilityButton)
        ? '<div class="d-flex gap-2 flex-wrap">' + editButton + deleteButton + toggleVisibilityButton + '</div>'
        : '';
      var commentId = String(item.public_id || '');
      var ownReaction = currentTaskOwnReactionsByComment[commentId] || null;
      var reactionLabel = ownReaction && ownReaction.reaction
        ? (window.CRM.i18n.t('js.br1.moya_reaktsiya', 'Моя реакция: ') + String(ownReaction.reaction))
        : window.CRM.i18n.t('js.br1.bez_reaktsii', 'Без реакции');

      return '<div class="crm-comment mb-2" data-comment-id="' + escapeHtml(item.public_id || '') + '" data-comment-author="' + escapeHtml(item.author_public_id || '') + '" data-comment-raw="' + escapeHtml(item.body || '') + '">'
        + '<div class="d-flex justify-content-between align-items-start gap-2">'
        + '<div><strong>' + escapeHtml(item.author_name || item.author_login || window.CRM.i18n.t('js.br1.polzovatel_3', 'Пользователь')) + '</strong>' + (visibilityBadge ? ' ' + visibilityBadge : '') + '</div>'
        + commentActionsHtml
        + '</div>'
        + '<div class="mb-1" data-comment-body="' + escapeHtml(item.public_id || '') + '">' + renderRichTextOrPlain(item.body || '') + '</div>'
        + '<div class="d-flex gap-2 flex-wrap align-items-center mb-1">'
        + '<button type="button" class="btn btn-sm crm-btn-secondary crm-btn-compact" data-comment-react="' + escapeHtml(commentId) + '" data-reaction="like" aria-label="Like" title="Like"><i class="fa-solid fa-thumbs-up" aria-hidden="true"></i></button>'
        + '<button type="button" class="btn btn-sm crm-btn-secondary crm-btn-compact" data-comment-react="' + escapeHtml(commentId) + '" data-reaction="love" aria-label="Love" title="Love"><i class="fa-regular fa-heart" aria-hidden="true"></i></button>'
        + '<button type="button" class="btn btn-sm crm-btn-secondary crm-btn-compact" data-comment-react="' + escapeHtml(commentId) + '" data-reaction="up" aria-label="Upvote" title="Upvote"><i class="fa-solid fa-arrow-up" aria-hidden="true"></i></button>'
        + '<button type="button" class="btn btn-sm crm-btn-secondary crm-btn-compact" data-comment-reaction-clear="' + escapeHtml(commentId) + '"' + (ownReaction ? '' : ' disabled') + window.CRM.i18n.t('js.br1.snyat_button', '>Снять</button>')
        + '<small class="text-muted">' + escapeHtml(reactionLabel) + '</small>'
        + '</div>'
        + '<small class="text-muted">' + escapeHtml(formatDate(item.created_at)) + '</small>'
        + '</div>';
    }).join('') : window.CRM.i18n.t('js.br1.div_class_crm_empty_h3_class_h6_kommentariev_poka_net_h', '<div class="crm-empty"><h3 class="h6">Комментариев пока нет</h3><p class="text-muted mb-0">Добавьте первый комментарий к задаче.</p></div>');
    if (window.CRM.VisualEditor && typeof window.CRM.VisualEditor.renderReadonly === 'function') {
      window.CRM.VisualEditor.renderReadonly(list);
    }
    applyCommentCollapse(list);
  }

  // Long comments are collapsed to COMMENT_COLLAPSE_MAX_HEIGHT with a toggle
  // button (Jira-style expand block) so the feed does not grow endlessly.
  function applyCommentCollapse(list) {
    if (!list) return;
    var expandLabel = window.CRM.i18n.t('js.br1.razvernut_kommentariy', 'Развернуть');
    var collapseLabel = window.CRM.i18n.t('js.br1.svernut_kommentariy', 'Свернуть');
    var comments = list.querySelectorAll('.crm-comment');
    for (var ci = 0; ci < comments.length; ci += 1) {
      bindCommentCollapse(comments[ci], expandLabel, collapseLabel);
    }
  }

  // One closure per comment card. The toggle has to remember ITS OWN wrap,
  // button and public id — keeping that state in `var`s declared inside the
  // render loop made every handler act on the last long comment of the feed.
  function bindCommentCollapse(card, expandLabel, collapseLabel) {
    var body = card.querySelector('[data-comment-body]');
    if (!body) return;
    if (body.scrollHeight <= COMMENT_COLLAPSE_MAX_HEIGHT) return;

    var publicId = String(card.getAttribute('data-comment-id') || '');
    var wrap = document.createElement('div');
    wrap.className = 'crm-comment-body-wrap';
    body.parentNode.insertBefore(wrap, body);
    wrap.appendChild(body);

    // Fade sits inside the clipped body so it is hidden while editing too.
    var fade = document.createElement('div');
    fade.className = 'crm-comment-collapse-fade';
    body.appendChild(fade);

    var toggle = document.createElement('button');
    toggle.type = 'button';
    toggle.className = 'crm-comment-collapse-toggle';
    wrap.appendChild(toggle);

    function setExpanded(expanded) {
      wrap.classList.toggle('crm-comment-expanded', expanded);
      toggle.textContent = expanded ? collapseLabel : expandLabel;
      toggle.setAttribute('aria-expanded', expanded ? 'true' : 'false');
      if (expanded) {
        expandedCommentIds[publicId] = true;
      } else {
        delete expandedCommentIds[publicId];
      }
    }
    setExpanded(Boolean(expandedCommentIds[publicId]));
    toggle.addEventListener('click', function () {
      setExpanded(!wrap.classList.contains('crm-comment-expanded'));
    });
  }

  function matchMentionedUsersFromText(text) {
    var content = String(text || '');
    if (!content) return [];
    var matches = content.match(/@([a-zA-Z0-9_.-]+)/g) || [];
    if (!matches.length) return [];
    var result = [];
    var seen = {};
    matches.forEach(function (token) {
      var key = String(token || '').replace(/^@/, '').trim().toLowerCase();
      if (!key || seen[key]) return;
      seen[key] = true;
      var user = availableUsers.find(function (item) {
        var login = String(item && item.login || '').trim().toLowerCase();
        var fullName = String(item && item.full_name || '').trim().toLowerCase();
        return key === login || key === fullName;
      });
      if (user && user.public_id) {
        result.push(String(user.public_id));
      }
    });
    return result;
  }

  async function loadTaskCollaborationState(taskId) {
    var followBtn = document.getElementById('taskFollowBtn');
    var favoriteBtn = document.getElementById('taskFavoriteBtn');
    if (!taskId) return;

    async function safeRequest(route, options) {
      try {
        return await window.CRM.api.request(route, options || {});
      } catch (e) {
        return { success: false, data: { items: [] } };
      }
    }

    var reactionsEnvelope = await safeRequest('api/v1/reactions', {
      query: {
        entity_type: 'comment',
        limit: 200
      }
    });
    var ownReactions = window.CRM.api.items(reactionsEnvelope);
    currentTaskOwnReactionsByComment = {};
    ownReactions.forEach(function (item) {
      var key = String(item.entity_public_id || '').trim();
      if (!key) return;
      currentTaskOwnReactionsByComment[key] = item;
    });

    var subscriptionsEnvelope = await safeRequest('api/v1/subscriptions', {
      query: {
        entity_type: 'task',
        entity_public_id: taskId,
        limit: 5
      }
    });
    var subs = window.CRM.api.items(subscriptionsEnvelope);
    currentTaskFollowSubscription = subs.length ? subs[0] : null;
    if (followBtn) {
      followBtn.textContent = currentTaskFollowSubscription ? window.CRM.i18n.t('js.br1.ne_otslezhivat_zadachu', 'Не отслеживать задачу') : window.CRM.i18n.t('js.br1.otslezhivat_zadachu', 'Отслеживать задачу');
      followBtn.classList.toggle('crm-btn-primary', Boolean(currentTaskFollowSubscription));
      followBtn.classList.toggle('crm-btn-secondary', !currentTaskFollowSubscription);
    }

    var favoritesEnvelope = await safeRequest('api/v1/favorites', {
      query: {
        entity_type: 'task',
        entity_public_id: taskId,
        limit: 5
      }
    });
    var favorites = window.CRM.api.items(favoritesEnvelope);
    currentTaskFavorite = favorites.length ? favorites[0] : null;
    if (favoriteBtn) {
      favoriteBtn.textContent = currentTaskFavorite ? window.CRM.i18n.t('js.br1.ubrat_iz_izbrannogo', 'Убрать из избранного') : window.CRM.i18n.t('js.br1.v_izbrannoe', 'В избранное');
      favoriteBtn.classList.toggle('crm-btn-primary', Boolean(currentTaskFavorite));
      favoriteBtn.classList.toggle('crm-btn-secondary', !currentTaskFavorite);
    }
  }

  async function loadTaskComments(taskId) {
    var commentsEnvelope = await window.CRM.api.request('api/v1/tasks/' + taskId + '/comments');
    var items = window.CRM.api.items(commentsEnvelope);
    renderTaskComments(items);
    return items;
  }

  function renderTaskFiles(files) {
    setTaskTabCounter('detailFilesCounter', Array.isArray(files) ? files.length : 0);
    var list = document.getElementById('taskFilesList');
    if (!list) return;

    list.innerHTML = files.length ? files.map(function (file) {
      var displayName = String(
        file.original_name
        || file.name
        || file.file_name
        || file.filename
        || file.public_id
        || window.CRM.i18n.t('js.br1.fayl', 'Файл')
      );
      var mime = String(file.mime_type || file.type || '').toLowerCase();
      var isImg = mime.indexOf('image/') === 0 || /\.(png|jpe?g|gif|webp|svg)$/i.test(displayName);
      var downloadUrl = file.public_id ? window.CRM.api.buildUrl('api/v1/files/' + encodeURIComponent(file.public_id) + '/download') : '#';
      var previewHtml = '';
      if (isImg && file.public_id) {
        previewHtml = '<div class="crm-file-thumb me-3" style="width:52px;height:52px;flex-shrink:0;border-radius:6px;overflow:hidden;background:var(--crm-bg-subtle,#f1f5f9);display:flex;align-items:center;justify-content:center;border:1px solid var(--crm-border,#cbd5e1);">'
          + '<a href="' + escapeHtml(downloadUrl) + '" target="_blank" rel="noopener" title="' + escapeHtml(displayName) + '">'
          + '<img src="' + escapeHtml(downloadUrl) + '" alt="' + escapeHtml(displayName) + '" style="max-width:100%;max-height:100%;object-fit:cover;" loading="lazy">'
          + '</a></div>';
      }

      var canDeleteFile = Boolean(file.can_delete);
      var deleteFileLabel = window.CRM.i18n.t('task_detail.btn_delete', 'Удалить');
      var deleteFileBtn = canDeleteFile
        ? '<button type="button" class="btn btn-sm crm-btn-danger" data-file-delete="' + escapeHtml(String(file.public_id || '')) + '" title="' + escapeHtml(deleteFileLabel) + '" aria-label="' + escapeHtml(deleteFileLabel) + '"><i class="fa-solid fa-trash" aria-hidden="true"></i></button>'
        : '';

      return '<div class="crm-file-item mb-2 d-flex justify-content-between align-items-center p-2 rounded" style="background:var(--crm-card-bg,#fff);border:1px solid var(--crm-border-subtle,#e2e8f0);">'
        + '<div class="d-flex align-items-center">'
        + previewHtml
        + '<div><strong>' + escapeHtml(displayName) + '</strong><div class="small text-muted">'
        + escapeHtml(formatDate(file.created_at || new Date().toISOString())) + '</div></div>'
        + '</div>'
        + '<div class="d-flex align-items-center gap-2 ms-2">'
        + '<button type="button" class="btn btn-sm crm-btn-secondary" data-file-download="' + escapeHtml(String(file.public_id || '')) + '" data-file-name="' + escapeHtml(displayName) + window.CRM.i18n.t('js.br1.skachat_button', '">Скачать</button>')
        + deleteFileBtn
        + '</div>'
        + '</div>';
    }).join('') : window.CRM.i18n.t('js.br1.div_class_text_muted_fayly_k_zadache_poka_ne_zagruzheny', '<div class="text-muted">Файлы к задаче пока не загружены.</div>');
  }

  async function loadTaskFiles(taskId) {
    try {
      var envelope = await window.CRM.api.request('api/v1/tasks/' + taskId + '/files');
      currentTaskFiles = window.CRM.api.items(envelope);
      renderTaskFiles(currentTaskFiles);
    } catch (e) {
      currentTaskFiles = [];
      renderTaskFiles([]);
    }
  }

  function subtaskStatusOptions(selectedStatus) {
    return orderedTaskStatuses(selectedStatus).map(function (item) {
      var selected = String(selectedStatus || '') === item.code ? ' selected' : '';
      return '<option value="' + escapeHtml(item.code) + '"' + selected + '>' + escapeHtml(item.title) + '</option>';
    }).join('');
  }

  function subtaskStatusControl(item, canChangeStatus) {
    var currentCode = String((item && item.status_code) || 'new');
    var color = statusColor(currentCode);
    var colorStyle = color
      ? ' style="background-color:' + escapeHtml(color) + ' !important;border-color:' + escapeHtml(color) + ' !important;color:' + escapeHtml(statusTextColor(color)) + ' !important;"'
      : '';
    var options = orderedTaskStatuses(currentCode).map(function (status) {
      var code = String(status.code || '');
      var selected = code === currentCode;
      return '<li><button class="dropdown-item' + (selected ? ' active' : '') + '" type="button" data-subtask-status-option="' + escapeHtml(code) + '"' + (selected ? ' disabled aria-current="true"' : '') + '>' + escapeHtml(status.title || code) + '</button></li>';
    }).join('');

    return '<div class="dropdown crm-subtask-status-dropdown">'
      + '<button class="crm-badge dropdown-toggle ' + statusBadgeClass(currentCode) + (color ? ' has-custom-color' : '') + '" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="' + window.CRM.i18n.t('js.br1.subtask_status', 'Статус подзадачи') + '"' + colorStyle + (canChangeStatus ? '' : ' disabled aria-disabled="true"') + '>' + escapeHtml(statusLabel(currentCode)) + '</button>'
      + '<ul class="dropdown-menu crm-task-status-menu">' + options + '</ul>'
      + '</div>';
  }

  function subtaskPriorityOptions(selectedPriority) {
    var priorities = [
      { code: 'low', title: window.CRM.i18n.t('js.br1.nizkiy_2', 'Низкий') },
      { code: 'normal', title: window.CRM.i18n.t('js.br1.normalnyy_2', 'Нормальный') },
      { code: 'high', title: window.CRM.i18n.t('js.br1.vysokiy_2', 'Высокий') },
      { code: 'urgent', title: window.CRM.i18n.t('js.br1.srochnyy_2', 'Срочный') }
    ];
    return priorities.map(function (item) {
      var selected = String(selectedPriority || 'normal') === item.code ? ' selected' : '';
      return '<option value="' + escapeHtml(item.code) + '"' + selected + '>' + escapeHtml(item.title) + '</option>';
    }).join('');
  }

  function toDateInputValue(value) {
    var raw = String(value || '').trim();
    if (!raw) return '';
    if (raw.indexOf(' ') > -1) return raw.slice(0, 10);
    if (raw.indexOf('T') > -1) return raw.slice(0, 10);
    return raw.slice(0, 10);
  }

  function toDateTimeLocalValue(value) {
    var raw = String(value || '').trim();
    if (!raw) return '';
    if (raw.indexOf('T') > -1) return raw.slice(0, 16);
    if (raw.indexOf(' ') > -1) return raw.slice(0, 10) + 'T' + raw.slice(11, 16);
    return raw.slice(0, 10) + 'T00:00';
  }

  function collectSelectedValues(selectNode) {
    if (!selectNode || !selectNode.selectedOptions) return [];
    return Array.prototype.slice.call(selectNode.selectedOptions)
      .map(function (option) { return String(option.value || '').trim(); })
      .filter(Boolean);
  }

  async function loadTaskTagIds(taskPublicId) {
    var targetTaskId = String(taskPublicId || '').trim();
    if (!targetTaskId) return [];
    try {
      var envelope = await window.CRM.api.request('api/v1/tasks/' + targetTaskId + '/tags');
      return window.CRM.api.items(envelope).map(function (tag) {
        return String(tag.public_id || '').trim();
      }).filter(Boolean);
    } catch (e) {
      return [];
    }
  }

  function renderSubtaskFormProjectOption(formNode, selectedProjectId, selectedProjectTitle) {
    if (!formNode) return;
    var projectSelect = formNode.querySelector('[name="project_public_id"]');
    if (!projectSelect) return;

    var currentProjectId = String(selectedProjectId || '').trim();
    var currentProjectTitle = String(selectedProjectTitle || '').trim();
    var projects = availableProjects || [];
    var inDictionary = projects.some(function (project) {
      return String(project.public_id || '') === currentProjectId;
    });

    var options = [];
    // The field always shows the value the server will store: an explicit empty
    // value means "inherit the parent's project", so "Без проекта" is only
    // offered when there is no project to inherit in the first place.
    if (!currentProjectId) {
      options.push(window.CRM.i18n.t('js.br1.option_value_bez_proekta_option', '<option value="">Без проекта</option>'));
    } else if (!inDictionary) {
      // The dictionary is capped (limit=100/200), so the parent's project may be
      // outside it — keep it selectable rather than losing the pre-selection.
      options.push('<option value="' + escapeHtml(currentProjectId) + '">' + escapeHtml(currentProjectTitle || currentProjectId) + '</option>');
    }
    options = options.concat(projects.map(function (project) {
      var selected = currentProjectId && String(project.public_id || '') === currentProjectId ? ' selected' : '';
      return '<option value="' + escapeHtml(project.public_id || '') + '"' + selected + '>' + escapeHtml(project.title || project.public_id || '') + '</option>';
    }));

    projectSelect.innerHTML = options.join('');
    if (currentProjectId) projectSelect.value = currentProjectId;
  }

  function renderSubtaskFormStatusOptions(formNode, selectedStatus) {
    if (!formNode) return;
    var statusSelect = formNode.querySelector('[name="status"]');
    if (!statusSelect) return;
    var status = String(selectedStatus || 'new');
    statusSelect.innerHTML = subtaskStatusOptions(status);
    statusSelect.value = status;
  }

  function renderSubtaskFormPriorityOptions(formNode, selectedPriority) {
    if (!formNode) return;
    var prioritySelect = formNode.querySelector('[name="priority"]');
    if (!prioritySelect) return;
    var priority = String(selectedPriority || 'normal');
    prioritySelect.innerHTML = subtaskPriorityOptions(priority);
    prioritySelect.value = priority;
  }

  function renderSubtaskFormAssigneeOptions(formNode, selectedAssigneePublicId) {
    if (!formNode) return;
    var assigneeSelect = formNode.querySelector('[name="assignee_user_public_id"]');
    if (!assigneeSelect) return;
    var selectedAssignee = String(selectedAssigneePublicId || '').trim();
    assigneeSelect.innerHTML = window.CRM.i18n.t('js.br1.option_value_ne_naznachen_option_6', '<option value="">Не назначен</option>') + availableUsers.map(function (user) {
      var label = String(user.full_name || user.login || user.public_id || '').trim();
      var value = String(user.public_id || '');
      var selected = selectedAssignee === value ? ' selected' : '';
      return '<option value="' + escapeHtml(value) + '"' + selected + '>' + escapeHtml(label || window.CRM.i18n.t('js.br1.polzovatel_4', 'Пользователь')) + '</option>';
    }).join('');
    if (selectedAssignee && !Array.prototype.some.call(assigneeSelect.options, function (option) { return option.value === selectedAssignee; })) {
      var option = document.createElement('option');
      option.value = selectedAssignee;
      option.textContent = selectedAssignee;
      assigneeSelect.appendChild(option);
    }
    assigneeSelect.value = selectedAssignee;
    formNode.dataset.initialAssignee = selectedAssignee;
  }

  function renderSubtaskFormTagOptions(formNode, selectedTagIds) {
    if (!formNode) return;
    var tagsSelect = formNode.querySelector('[name="tag_public_ids"]');
    if (!tagsSelect) return;
    var selectedSet = {};
    (selectedTagIds || []).forEach(function (id) {
      selectedSet[String(id || '')] = true;
    });
    tagsSelect.innerHTML = availableTags.map(function (tag) {
      var value = String(tag.public_id || '');
      var title = String(tag.title || value || '').trim();
      var selected = selectedSet[value] ? ' selected' : '';
      return '<option value="' + escapeHtml(value) + '"' + selected + '>' + escapeHtml(title) + '</option>';
    }).join('');
  }

  function fillSubtaskForm(formNode, item, selectedTagIds) {
    if (!formNode) return;
    var subtask = item || {};
    var titleInput = formNode.querySelector('[name="title"]');
    var descInput = formNode.querySelector('[name="description"]');
    var startInput = formNode.querySelector('[name="start_at"]');
    var dueInput = formNode.querySelector('[name="due_at"]');
    var endInput = formNode.querySelector('[name="end_at"]');

    // Both subtask modals carry a project field. The create modal starts from
    // the parent task's project (that is what the server inherits anyway); the
    // edit modal starts from the subtask's own project, which may differ when
    // the author moved it at creation time.
    var isEditForm = formNode.id === 'subtaskEditForm';
    var hasOwnProject = isEditForm && Object.prototype.hasOwnProperty.call(subtask, 'project_public_id');
    var selectedProjectId = hasOwnProject
      ? String(subtask.project_public_id || '')
      : String((currentTask && currentTask.project_public_id) || '');
    var selectedProjectTitle = hasOwnProject
      ? String(subtask.project_title || '')
      : String((currentTask && currentTask.project_title) || '');

    renderSubtaskFormProjectOption(formNode, selectedProjectId, selectedProjectTitle);
    if (isEditForm) formNode.dataset.initialProject = selectedProjectId;
    if (subtask.parent_due_at) formNode.dataset.parentDueAt = subtask.parent_due_at;
    renderSubtaskFormStatusOptions(formNode, String(subtask.status_code || 'new'));
    renderSubtaskFormPriorityOptions(formNode, String(subtask.priority_code || 'normal'));
    renderSubtaskFormAssigneeOptions(formNode, String(subtask.assignee_user_public_id || ''));
    renderSubtaskFormTagOptions(formNode, selectedTagIds || []);

    if (titleInput) titleInput.value = String(subtask.title || '');
    if (descInput) {
      descInput.value = String(subtask.description || '');
      refreshVisualEditors(formNode, true);
    }
    if (startInput) startInput.value = toDateInputValue(subtask.start_at);
    if (dueInput) {
      dueInput.value = toDateInputValue(subtask.due_at);
      if (dueInput.dataset.warnBound !== '1') {
        var onDueChange = function () { checkSubtaskDueWarning(formNode); };
        dueInput.addEventListener('input', onDueChange);
        dueInput.addEventListener('change', onDueChange);
        dueInput.dataset.warnBound = '1';
      }
    }
    if (endInput) endInput.value = toDateInputValue(subtask.end_at);
    checkSubtaskDueWarning(formNode);
  }

  function checkSubtaskDueWarning(formNode) {
    if (!formNode) return;
    var dueInput = formNode.querySelector('[name="due_at"]');
    var warnEl = formNode.querySelector('.subtask-due-warning');
    if (!dueInput || !warnEl) return;
    var subVal = String(dueInput.value || '').trim();
    var parentVal = String((currentTask && currentTask.due_at) || formNode.dataset.parentDueAt || '').trim();
    var parentDay = parentVal ? toDateInputValue(parentVal) : '';
    if (subVal && parentDay && subVal > parentDay) {
      warnEl.classList.remove('d-none');
    } else {
      warnEl.classList.add('d-none');
    }
  }

  function isSubtaskAuthor(item) {
    if (window.CRM.api && typeof window.CRM.api.isRootUser === 'function' && window.CRM.api.isRootUser()) {
      return true;
    }
    if (typeof hasPermission === 'function' && hasPermission('task.manage')) {
      return true;
    }
    var actorId = getCurrentUserPublicId();
    if (!actorId) return false;
    return String(item && item.creator_user_public_id || '') === actorId;
  }

  function renderSubtasks(items, canWorkTask, canCreateTask) {
    var list = document.getElementById('subtasksList');
    if (!list) return;
    setTaskTabCounter('detailSubtasksCounter', Array.isArray(items) ? items.length : 0);

    if (!items.length) {
      list.innerHTML = window.CRM.i18n.t('js.br1.div_class_text_muted_podzadach_poka_net_nazhmite_sozdat', '<div class="text-muted">Подзадач пока нет. Нажмите «Создать подзадачу», чтобы создать первую.</div>');
      return;
    }

    list.innerHTML = '<div class="table-responsive"><table class="table align-middle crm-subtasks-table mb-0">'
      + '<thead><tr>'
      + window.CRM.i18n.t('js.br1.th_podzadacha_th', '<th>Подзадача</th>')
      + window.CRM.i18n.t('js.br1.th_dedlayn_th', '<th>Дедлайн</th>')
      + window.CRM.i18n.t('js.br1.th_status_th', '<th>Статус</th>')
      + window.CRM.i18n.t('js.br1.th_prioritet_th', '<th>Приоритет</th>')
      + window.CRM.i18n.t('js.br1.th_class_text_end_deystviya_th', '<th class="text-end">Действия</th>')
      + '</tr></thead><tbody>'
      + items.map(function (item) {
        var subtaskId = String(item.public_id || '');
        var dueLabel = item.due_at ? formatDate(item.due_at) : window.CRM.i18n.t('js.br1.bez_dedlayna', 'Без дедлайна');
        var canEditSubtask = canCreateTask && isSubtaskAuthor(item);
        var authorLabel = resolveUserDisplayName(item.creator_name || '', item.creator_user_public_id || '', window.CRM.i18n.t('js.br1.ne_ukazan_2', 'Не указан'));
        var parentDueVal = (currentTask && currentTask.due_at) || item.parent_due_at;
        var isExceedingParent = Boolean(item.is_overdue_vs_parent) || (Boolean(item.due_at && parentDueVal && toDateInputValue(item.due_at) > toDateInputValue(parentDueVal)));
        var dueHtml = escapeHtml(dueLabel);
        if (isExceedingParent) {
          dueHtml += ' <span class="badge bg-warning-subtle text-warning-emphasis ms-1" title="' + escapeHtml(window.CRM.i18n.t('js.br1.subtask_exceeds_parent_due', 'Дедлайн подзадачи позже дедлайна родительской задачи')) + '"><i class="fa-solid fa-triangle-exclamation me-1" aria-hidden="true"></i>' + escapeHtml(window.CRM.i18n.t('js.br1.subtask_later_than_parent', 'позже задачи')) + '</span>';
        }
        return '<tr data-subtask-id="' + escapeHtml(subtaskId) + '">'
          + '<td>'
          + '<a class="crm-subtask-link fw-semibold" href="index.php?route=task-detail&task_public_id=' + encodeURIComponent(subtaskId) + '">'
          + escapeHtml(item.title || window.CRM.i18n.t('js.br1.bez_nazvaniya', 'Без названия'))
          + '</a>'
          + window.CRM.i18n.t('js.br1.div_class_small_text_muted_mt_1_avtor', '<div class="small text-muted mt-1">Автор: ') + escapeHtml(authorLabel) + '</div>'
          + '</td>'
          + '<td>' + dueHtml + '</td>'
          + '<td class="crm-subtask-status-cell">'
          + subtaskStatusControl(item, canWorkTask)
          + '</td>'
          + '<td><span class="crm-chip">' + escapeHtml(priorityLabel(item.priority_code || 'normal')) + '</span></td>'
          + '<td class="text-end">'
          + '<div class="d-inline-flex gap-2">'
          + '<a class="btn btn-sm crm-btn-subtle crm-btn-compact" href="index.php?route=task-detail&task_public_id=' + encodeURIComponent(subtaskId) + window.CRM.i18n.t('js.br1.otkryt_a', '">Открыть</a>')
          + '<button type="button" class="btn btn-sm crm-btn-secondary crm-btn-compact" data-subtask-edit="' + escapeHtml(subtaskId) + '"' + (canEditSubtask ? '' : ' disabled') + window.CRM.i18n.t('js.br1.redaktirovat_button_2', '>Редактировать</button>')
          + '</div>'
          + '</td>'
          + '</tr>';
      }).join('')
      + '</tbody></table></div>';
  }

  async function loadSubtasks(taskId, canWorkTask, canCreateTask) {
    try {
      var envelope = await window.CRM.api.request('api/v1/tasks/' + taskId + '/subtasks');
      currentTaskSubtasks = window.CRM.api.items(envelope);
      renderSubtasks(currentTaskSubtasks, canWorkTask, canCreateTask);
      renderTaskProgress(currentTask);
    } catch (e) {
      currentTaskSubtasks = [];
      renderSubtasks([], canWorkTask, canCreateTask);
    }
  }

  function checklistProgressMeta(items) {
    var list = Array.isArray(items) ? items : [];
    var total = list.length;
    var done = list.filter(function (item) { return Number(item && item.is_done || 0) === 1; }).length;
    var percent = total > 0 ? Math.round((done / total) * 100) : 0;
    return { total: total, done: done, percent: percent };
  }

  function buildChecklistDraft(checklist) {
    var source = checklist && typeof checklist === 'object' ? checklist : {};
    var items = Array.isArray(source.items) ? source.items : [];
    return {
      title: String(source.title || ''),
      items: items.map(function (item) {
        return {
          public_id: String(item && item.public_id || ''),
          title: String(item && item.title || ''),
          is_done: Number(item && item.is_done || 0) === 1 ? 1 : 0,
          sort_order: Number(item && item.sort_order || 0),
          _is_new: false,
          _deleted: false
        };
      })
    };
  }

  function getChecklistById(checklistId) {
    var id = String(checklistId || '');
    for (var i = 0; i < currentTaskChecklists.length; i += 1) {
      var checklist = currentTaskChecklists[i];
      if (String(checklist && checklist.public_id || '') === id) return checklist;
    }
    return null;
  }

  function renderChecklistViewMode(checklist, canEditTask) {
    var checklistId = String(checklist && checklist.public_id || '');
    var checklistItems = Array.isArray(checklist && checklist.items) ? checklist.items : [];
    var progress = checklistProgressMeta(checklistItems);
    var canAdd = checklistViewAddItemState[checklistId] === true;
    return ''
      + '<article class="crm-checklist-card" data-checklist-id="' + escapeHtml(checklistId) + '">'
      + '<header class="crm-checklist-head">'
      + '<div class="crm-checklist-head-main">'
      + '<div class="crm-checklist-title">' + escapeHtml(checklist.title || window.CRM.i18n.t('js.br1.bez_nazvaniya_2', 'Без названия')) + '</div>'
      + '<div class="crm-checklist-progress-line">'
      + '<span class="crm-checklist-progress-copy">' + escapeHtml(String(progress.done)) + window.CRM.i18n.t('js.br1.iz', ' из ') + escapeHtml(String(progress.total)) + window.CRM.i18n.t('js.br1.vypolneno_span', ' выполнено</span>')
      + window.CRM.i18n.t('js.br1.div_class_crm_checklist_progress_bar_role_progressbar_a', '<div class="crm-checklist-progress-bar" role="progressbar" aria-label="Прогресс чеклиста"><span style="width:') + escapeHtml(String(progress.percent)) + '%"></span></div>'
      + '<span class="crm-checklist-progress-percent">' + escapeHtml(String(progress.percent)) + '%</span>'
      + '</div>'
      + '</div>'
      + '<div class="crm-checklist-head-actions">'
      + '<button class="btn btn-sm crm-btn-secondary crm-btn-compact" type="button" data-checklist-edit="' + escapeHtml(checklistId) + '"' + (canEditTask ? '' : ' disabled') + window.CRM.i18n.t('js.br1.redaktirovat_button_3', '>Редактировать</button>')
      + '<button class="btn btn-sm crm-btn-secondary crm-btn-compact" type="button" data-checklist-more="' + escapeHtml(checklistId) + '"' + (canEditTask ? '' : ' disabled') + '>...</button>'
      + '</div>'
      + '</header>'
      + '<ul class="crm-checklist-view-items">'
      + (checklistItems.length ? checklistItems.map(function (item) {
        var done = Number(item && item.is_done || 0) === 1;
        return '<li class="crm-checklist-view-item' + (done ? ' is-done' : '') + '">'
          + '<label class="crm-checklist-view-label">'
          + '<input class="form-check-input mt-0" type="checkbox" data-checklist-item-toggle="' + escapeHtml(String(item && item.public_id || '')) + '"' + (done ? ' checked' : '') + (canEditTask ? '' : ' disabled') + '>'
          + '<span class="crm-checklist-view-title">' + escapeHtml(item && item.title || window.CRM.i18n.t('js.br1.bez_nazvaniya_3', 'Без названия')) + '</span>'
          + '</label>'
          + '<span class="crm-checklist-view-status">' + (done ? window.CRM.i18n.t('js.br1.vypolneno', 'Выполнено') : window.CRM.i18n.t('js.br1.ne_vypolneno', 'Не выполнено')) + '</span>'
          + '</li>';
      }).join('') : window.CRM.i18n.t('js.br1.li_class_crm_checklist_empty_punktov_poka_net_li', '<li class="crm-checklist-empty">Пунктов пока нет.</li>'))
      + '</ul>'
      + (canEditTask
        ? '<div class="crm-checklist-view-add">'
          + (canAdd
            ? '<form class="d-flex gap-2" data-checklist-item-create-view="' + escapeHtml(checklistId) + '">'
              + window.CRM.i18n.t('js.br1.input_class_form_control_form_control_sm_name_title_max', '<input class="form-control form-control-sm" name="title" maxlength="255" placeholder="Новый пункт чеклиста" required>')
              + window.CRM.i18n.t('js.br1.button_class_btn_btn_sm_crm_btn_primary_crm_btn_compact', '<button class="btn btn-sm crm-btn-primary crm-btn-compact" type="submit">Добавить</button>')
              + '<button class="btn btn-sm crm-btn-secondary crm-btn-compact" type="button" data-checklist-item-create-cancel="' + escapeHtml(checklistId) + window.CRM.i18n.t('js.br1.otmena_button', '">Отмена</button>')
              + '</form>'
            : '<button class="btn btn-sm btn-link p-0 text-decoration-none" type="button" data-checklist-item-create-toggle="' + escapeHtml(checklistId) + window.CRM.i18n.t('js.br1.dobavit_punkt_button', '">+ Добавить пункт</button>'))
          + '</div>'
        : '')
      + '</article>';
  }

  function renderChecklistEditMode(checklist, draft, canEditTask) {
    var checklistId = String(checklist && checklist.public_id || '');
    var draftItems = Array.isArray(draft && draft.items) ? draft.items.filter(function (item) { return item && item._deleted !== true; }) : [];
    var progress = checklistProgressMeta(draftItems);
    return ''
      + '<article class="crm-checklist-card is-editing" data-checklist-id="' + escapeHtml(checklistId) + '">'
      + '<form data-checklist-save="' + escapeHtml(checklistId) + '">'
      + '<header class="crm-checklist-head">'
      + '<div class="crm-checklist-head-main">'
      + '<input class="form-control crm-checklist-title-input" name="title" maxlength="255" value="' + escapeHtml(draft && draft.title || '') + '"' + (canEditTask ? '' : ' disabled') + '>'
      + '<div class="crm-checklist-progress-line">'
      + '<span class="crm-checklist-progress-copy">' + escapeHtml(String(progress.done)) + window.CRM.i18n.t('js.br1.iz_2', ' из ') + escapeHtml(String(progress.total)) + window.CRM.i18n.t('js.br1.vypolneno_span_2', ' выполнено</span>')
      + window.CRM.i18n.t('js.br1.div_class_crm_checklist_progress_bar_role_progressbar_a_2', '<div class="crm-checklist-progress-bar" role="progressbar" aria-label="Прогресс чеклиста"><span style="width:') + escapeHtml(String(progress.percent)) + '%"></span></div>'
      + '<span class="crm-checklist-progress-percent">' + escapeHtml(String(progress.percent)) + '%</span>'
      + '</div>'
      + '</div>'
      + '<div class="crm-checklist-head-actions">'
      + '<button class="btn btn-sm crm-btn-secondary crm-btn-compact" type="button" data-checklist-edit-cancel="' + escapeHtml(checklistId) + '"' + (canEditTask ? '' : ' disabled') + window.CRM.i18n.t('js.br1.otmena_button_2', '>Отмена</button>')
      + '<button class="btn btn-sm crm-btn-primary crm-btn-compact" type="submit"' + (canEditTask ? '' : ' disabled') + window.CRM.i18n.t('js.br1.sokhranit_button', '>Сохранить</button>')
      + '</div>'
      + '</header>'
      + '<div class="crm-checklist-edit-items">'
      + (draftItems.length ? draftItems.map(function (item, index) {
        return '<div class="crm-checklist-edit-item">'
          + '<span class="crm-checklist-drag-handle" aria-hidden="true">⋮⋮</span>'
          + '<input class="form-check-input mt-0" type="checkbox" data-checklist-draft-done="' + escapeHtml(String(item.public_id || '')) + '"' + (Number(item.is_done || 0) === 1 ? ' checked' : '') + (canEditTask ? '' : ' disabled') + '>'
          + '<input class="form-control form-control-sm" data-checklist-draft-title="' + escapeHtml(String(item.public_id || '')) + '" maxlength="255" value="' + escapeHtml(item.title || '') + '"' + (canEditTask ? '' : ' disabled') + '>'
          + '<span class="crm-checklist-order-meta small text-muted" aria-hidden="true">#' + escapeHtml(String(index + 1)) + '</span>'
          + window.CRM.i18n.t('js.br1.button_class_btn_btn_sm_crm_btn_danger_icon_type_button', '<button class="btn btn-sm crm-btn-danger-icon" type="button" aria-label="Удалить пункт чеклиста" data-checklist-draft-delete="') + escapeHtml(String(item.public_id || '')) + '"' + (canEditTask ? '' : ' disabled') + '><span class="crm-icon" aria-hidden="true"><i class="fa-regular fa-trash-can" aria-hidden="true"></i></span></button>'
          + '</div>';
      }).join('') : window.CRM.i18n.t('js.br1.div_class_crm_checklist_empty_punktov_poka_net_div', '<div class="crm-checklist-empty">Пунктов пока нет.</div>'))
      + '</div>'
      + '<div class="crm-checklist-edit-add">'
      + '<button class="btn btn-sm btn-link p-0 text-decoration-none" type="button" data-checklist-draft-add-item="' + escapeHtml(checklistId) + '"' + (canEditTask ? '' : ' disabled') + window.CRM.i18n.t('js.br1.dobavit_punkt_button_2', '>+ Добавить пункт</button>')
      + '</div>'
      + '<div class="crm-checklist-edit-danger">'
      + '<button class="btn btn-sm crm-btn-danger crm-btn-compact" type="button" data-checklist-delete="' + escapeHtml(checklistId) + '"' + (canEditTask ? '' : ' disabled') + window.CRM.i18n.t('js.br1.udalit_cheklist_button', '>Удалить чеклист</button>')
      + '</div>'
      + '</form>'
      + '</article>';
  }

  function renderChecklists(items, canEditTask) {
    var list = document.getElementById('checklistsList');
    if (!list) return;
    setTaskTabCounter('detailChecklistsCounter', Array.isArray(items) ? items.length : 0);

    if (!items.length) {
      list.innerHTML = window.CRM.i18n.t('js.br1.div_class_text_muted_cheklistov_poka_net_dobavte_pervyy', '<div class="text-muted">Чеклистов пока нет. Добавьте первый чеклист выше.</div>');
      return;
    }

    list.innerHTML = '<div class="vstack gap-3">' + items.map(function (checklist) {
      var checklistId = String(checklist && checklist.public_id || '');
      var isChecklistEditing = checklistActiveEditId === checklistId && !!checklistDraftState[checklistId];
      if (isChecklistEditing) {
        return renderChecklistEditMode(checklist, checklistDraftState[checklistId], canEditTask);
      }
      return renderChecklistViewMode(checklist, canEditTask);
    }).join('') + '</div>';
  }

  async function loadChecklists(taskId, canEditTask) {
    try {
      var envelope = await window.CRM.api.request('api/v1/tasks/' + taskId + '/checklists');
      var checklists = window.CRM.api.items(envelope);
      var itemResults = await Promise.all(checklists.map(function (checklist) {
        return window.CRM.api.request('api/v1/checklists/' + checklist.public_id + '/items')
          .then(function (resp) {
            checklist.items = window.CRM.api.items(resp);
          })
          .catch(function () {
            checklist.items = [];
          });
      }));
      void itemResults;
      currentTaskChecklists = checklists;

      if (checklistActiveEditId) {
        var exists = currentTaskChecklists.some(function (item) {
          return String(item && item.public_id || '') === checklistActiveEditId;
        });
        if (!exists) {
          checklistActiveEditId = '';
        }
      }
      if (checklistActiveEditId) {
        var sourceChecklist = getChecklistById(checklistActiveEditId);
        if (sourceChecklist) {
          checklistDraftState[checklistActiveEditId] = buildChecklistDraft(sourceChecklist);
        }
      }
      renderChecklists(currentTaskChecklists, canEditTask);
      renderTaskProgress(currentTask);
    } catch (e) {
      currentTaskChecklists = [];
      checklistActiveEditId = '';
      checklistDraftState = {};
      renderChecklists([], canEditTask);
    }
  }

  function renderTaskActivity(items) {
    setTaskTabCounter('detailActivityCounter', Array.isArray(items) ? items.length : 0);
    var list = document.getElementById('taskActivityList');
    if (!list) return;

    function activityHeadline(item) {
      var raw = String(
        item.event_type
        || item.result_code
        || item.action
        || item.channel
        || ''
      ).toLowerCase();
      var route = String(item.request_route || '').toLowerCase();
      var joined = raw + ' ' + route;

      if (joined.indexOf('comment') >= 0) {
        if (joined.indexOf('delete') >= 0) return window.CRM.i18n.t('js.br1.udalen_kommentariy', 'Удален комментарий');
        if (joined.indexOf('update') >= 0 || joined.indexOf('edit') >= 0 || joined.indexOf('patch') >= 0) return window.CRM.i18n.t('js.br1.izmenen_kommentariy', 'Изменен комментарий');
        return window.CRM.i18n.t('js.br1.dobavlen_kommentariy', 'Добавлен комментарий');
      }
      if (joined.indexOf('status') >= 0) return window.CRM.i18n.t('js.br1.izmenen_status_zadachi', 'Изменен статус задачи');
      if (joined.indexOf('assignee') >= 0) return window.CRM.i18n.t('js.br1.izmenen_ispolnitel', 'Изменен исполнитель');
      if (joined.indexOf('manager') >= 0) return window.CRM.i18n.t('js.br1.izmenen_menedzher_proekta', 'Изменен менеджер проекта');
      if (joined.indexOf('project') >= 0) return window.CRM.i18n.t('js.br1.izmenen_svyazannyy_proekt', 'Изменен связанный проект');
      if (joined.indexOf('tag') >= 0) return window.CRM.i18n.t('js.br1.obnovleny_tegi_zadachi', 'Обновлены теги задачи');
      if (joined.indexOf('worklog') >= 0 || joined.indexOf('time') >= 0) return window.CRM.i18n.t('js.br1.izmenen_uchet_vremeni', 'Изменен учет времени');
      if (joined.indexOf('file') >= 0 || joined.indexOf('attachment') >= 0 || joined.indexOf('upload') >= 0) return window.CRM.i18n.t('js.br1.izmeneny_fayly_zadachi', 'Изменены файлы задачи');
      if (joined.indexOf('subtask') >= 0) return window.CRM.i18n.t('js.br1.izmeneny_podzadachi', 'Изменены подзадачи');
      if (joined.indexOf('checklist') >= 0) return window.CRM.i18n.t('js.br1.izmenen_cheklist', 'Изменен чеклист');
      if (joined.indexOf('create') >= 0 && joined.indexOf('task') >= 0) return window.CRM.i18n.t('js.br1.sozdana_zadacha', 'Создана задача');
      if (joined.indexOf('update') >= 0 || joined.indexOf('patch') >= 0 || joined.indexOf('put') >= 0) return window.CRM.i18n.t('js.br1.obnovleny_parametry_zadachi', 'Обновлены параметры задачи');
      if (joined.indexOf('delete') >= 0) return window.CRM.i18n.t('js.br1.vypolneno_udalenie_po_zadache', 'Выполнено удаление по задаче');
      return window.CRM.i18n.t('js.br1.sobytie_po_zadache', 'Событие по задаче');
    }

    function activityReadableDetail(item) {
      if (!item || typeof item !== 'object') return '';
      var payload = item.payload && typeof item.payload === 'object' ? item.payload : null;
      if (payload && payload.reason) {
        return window.CRM.i18n.t('js.br1.prichina_smeny_statusa', 'Причина: ') + String(payload.reason);
      }
      if (item.field_name && (item.old_label || item.new_label)) {
        return window.CRM.i18n.t('js.br1.iz_4', 'Из "') + String(item.old_label || '—') + window.CRM.i18n.t('js.br1.v_2', '" в "') + String(item.new_label || '—') + '"';
      }
      if (item.body) return String(item.body);
      if (item.note) return String(item.note);
      if (item.message) return String(item.message);
      if (item.details && typeof item.details === 'object') {
        var d = item.details;
        if (d.comment_body) return String(d.comment_body);
        if (d.diff && typeof d.diff === 'string') return String(d.diff);
        if (d.from && d.to) return window.CRM.i18n.t('js.br1.iz_3', 'Из "') + String(d.from) + window.CRM.i18n.t('js.br1.v', '" в "') + String(d.to) + '"';
        if (d.status_from || d.status_to) {
          return window.CRM.i18n.t('js.br1.iz_4', 'Из "') + statusLabel(d.status_from || '') + window.CRM.i18n.t('js.br1.v_2', '" в "') + statusLabel(d.status_to || '') + '"';
        }
      }
      return '';
    }

    list.innerHTML = items.length ? items.map(function (item) {
      var actor = activityActorLabel(item);
      var headline = activityHeadline(item);
      var detail = activityReadableDetail(item);
      return '<div class="crm-timeline-item">'
        + '<div><strong>' + escapeHtml(headline) + '</strong></div>'
        + (detail ? '<div class="small mt-1">' + escapeHtml(detail) + '</div>' : '')
        + '<div class="small text-muted mt-1">' + escapeHtml(actor) + ' · ' + escapeHtml(formatDate(item.created_at_iso || item.created_at)) + '</div>'
        + '</div>';
    }).join('') : window.CRM.i18n.t('js.br1.div_class_crm_timeline_item_istoriya_izmeneniy_poka_pus', '<div class="crm-timeline-item">История изменений пока пуста.</div>');
  }

  async function loadTaskActivity(taskId) {
    try {
      var envelope = await window.CRM.api.request('api/v1/tasks/' + encodeURIComponent(taskId) + '/activity', {
        query: { limit: 50 }
      });
      renderTaskActivity(window.CRM.api.items(envelope));
    } catch (e) {
      renderTaskActivity([]);
    }
  }

  function setTaskTabCounter(counterId, count) {
    var el = document.getElementById(counterId);
    if (!el) return;
    var safeCount = Number(count || 0);
    if (safeCount > 0) {
      el.textContent = String(safeCount);
      el.classList.remove('d-none');
      return;
    }
    el.textContent = '0';
    el.classList.add('d-none');
  }

  function bindTaskStatusButtons(taskId) {
    function renderStatusMenu() {
      var menu = document.getElementById('taskStatusMenu');
      var statusBadge = document.getElementById('taskStatusBadge');
      if (!menu || !statusBadge) return;
      var currentCode = String(currentTask && currentTask.status_code || '');
      menu.innerHTML = buildTaskStatusMenuItems(currentCode);
      var canChangeStatus = Boolean(currentTaskPermissions && currentTaskPermissions.canWorkItems);
      statusBadge.disabled = !canChangeStatus;
      statusBadge.setAttribute('aria-disabled', canChangeStatus ? 'false' : 'true');
    }

    async function updateTaskStatus(nextStatus, reasonText) {
      if (!currentTask) return;
      if (!currentTaskPermissions.canWorkItems) {
        notify(window.CRM.i18n.t('js.br1.izmenenie_statusa_dostupno_avtoru_ili_ispolnitelyu_zada', 'Изменение статуса доступно автору или исполнителю задачи'), 'warning');
        return;
      }
      var targetStatus = String(nextStatus || '').trim();
      if (!targetStatus) {
        notify(window.CRM.i18n.t('js.br1.vyberite_status', 'Выберите статус'), 'warning');
        return;
      }
      // Причина смены статуса опциональна (см. ТЗ 3.6): заполнение не блокирует перевод.
      var statusReason = String(reasonText || '').trim();
      var oldStatusCode = String(currentTask.status_code || '');
      var patchBody = {
        status: targetStatus,
        row_version: currentTask.row_version
      };
      if (statusReason) {
        patchBody.status_reason = statusReason;
      }
      try {
        var envelope = await window.CRM.api.request('api/v1/tasks/' + taskId, {
          method: 'PATCH',
          body: patchBody
        });

        currentTask = mergeTaskState(extractTaskPayload(envelope));
        renderTaskStatus(currentTask.status_code || targetStatus);
        renderTaskMetaChips();
        renderTaskProgressByStatus(currentTask.status_code || targetStatus);
        renderTaskRiskBanner();
        renderStatusMenu();
        await loadTaskActivity(taskId);
        notify(window.CRM.i18n.t('js.br1.status_zadachi_obnovlen', 'Статус задачи обновлен'));
        return true;
      } catch (error) {
        var envelopeError = error && error.envelope ? error.envelope : null;
        var errorCode = String((envelopeError && envelopeError.code) || '');
        var refreshed = false;
        if (errorCode === 'ROW_VERSION_CONFLICT' || Number(error && error.status) >= 500) {
          try {
            var latestEnvelope = await window.CRM.api.request('api/v1/tasks/' + encodeURIComponent(taskId), {
              method: 'GET',
              noCache: true,
              noDedupe: true
            });
            var latestTask = extractTaskPayload(latestEnvelope);
            if (latestTask) {
              currentTask = mergeTaskState(latestTask);
              renderTaskStatus(currentTask.status_code || '');
              renderTaskMetaChips();
              renderTaskProgressByStatus(currentTask.status_code || '');
              renderTaskRiskBanner();
              renderStatusMenu();
              refreshed = true;
            }
          } catch (refreshError) {
            // Preserve the original mutation error; the task card remains unchanged.
          }
        }
        if (errorCode === 'ROW_VERSION_CONFLICT') {
          if (reasonTarget) {
            reasonTarget.textContent = '"' + statusLabel(currentTask ? currentTask.status_code : '') + '" → "' + statusLabel(targetStatus) + '"';
          }
          if (String(currentTask && currentTask.status_code || '') === targetStatus) {
            closeReasonForm(false);
            notify(window.CRM.i18n.t('task_detail.status_conflict_already_applied', 'Другой запрос уже установил выбранный статус. Причина из этой формы не подтверждена и не была отправлена повторно.'), 'warning');
          } else {
            notify(window.CRM.i18n.t('task_detail.status_conflict_reloaded', 'Задача изменилась параллельно. Данные обновлены; проверьте новый статус и подтвердите переход ещё раз.'), 'warning');
          }
          return false;
        }
        if (Number(error && error.status) >= 500 && refreshed) {
          notify(window.CRM.i18n.t('task_detail.status_result_reloaded', 'Ответ сервера не подтвердил сохранение. Данные задачи обновлены; проверьте статус и историю перед повтором.'), 'warning');
          return false;
        }
        notify((envelopeError && envelopeError.message) || window.CRM.i18n.t('js.br1.ne_udalos_obnovit_status', 'Не удалось обновить статус'), 'error');
        return false;
      }
    }

    renderStatusMenu();
    if (currentTask && currentTask.project_public_id) {
      loadTaskStatusesDictionary(currentTask.project_public_id).then(function () {
        renderStatusMenu();
        renderTaskStatus(currentTask && currentTask.status_code ? currentTask.status_code : '');
        renderTaskProgressByStatus(currentTask && currentTask.status_code ? currentTask.status_code : '');
      }).catch(function () {});
    }
    var statusChips = document.getElementById('taskMetaChips');
    var reasonForm = document.getElementById('taskStatusReasonForm');
    var reasonInput = document.getElementById('taskStatusReasonInput');
    var reasonTarget = document.getElementById('taskStatusReasonTarget');
    var reasonCancelBtn = document.getElementById('taskStatusReasonCancelBtn');
    var pendingStatus = '';

    function closeReasonForm(resetSelection) {
      if (reasonForm) reasonForm.classList.add('d-none');
      if (reasonInput) reasonInput.value = '';
      pendingStatus = '';
    }

    if (statusChips && statusChips.dataset.statusMenuBound !== '1') {
      statusChips.addEventListener('click', function (event) {
        var option = event.target.closest('[data-task-status-option]');
        if (!option || option.disabled) return;
        if (!currentTaskPermissions.canWorkItems) {
          notify(window.CRM.i18n.t('js.br1.izmenenie_statusa_dostupno_avtoru_ili_ispolnitelyu_zada_2', 'Изменение статуса доступно автору или исполнителю задачи'), 'warning');
          return;
        }
        pendingStatus = String(option.getAttribute('data-task-status-option') || '').trim();
        if (!pendingStatus || (currentTask && String(currentTask.status_code || '') === pendingStatus)) return;
        if (reasonTarget) {
          reasonTarget.textContent = '"' + statusLabel(currentTask ? currentTask.status_code : '') + '" → "' + statusLabel(pendingStatus) + '"';
        }
        if (reasonForm) reasonForm.classList.remove('d-none');
        if (reasonInput) reasonInput.focus();
      });
      statusChips.dataset.statusMenuBound = '1';
    }

    if (reasonForm && reasonForm.dataset.bound !== '1') {
      reasonForm.addEventListener('submit', async function (e) {
        e.preventDefault();
        if (!pendingStatus) {
          notify(window.CRM.i18n.t('js.br1.snachala_vyberite_novyy_status', 'Сначала выберите новый статус'), 'warning');
          return;
        }
        if (String(currentTask && currentTask.status_code || '') === pendingStatus) {
          notify(window.CRM.i18n.t('task_detail.status_conflict_already_applied', 'Другой запрос уже установил выбранный статус. Причина из этой формы не подтверждена и не была отправлена повторно.'), 'warning');
          return;
        }
        var reason = reasonInput ? String(reasonInput.value || '').trim() : '';
        var submitButton = reasonForm.querySelector('button[type="submit"]');
        if (submitButton && submitButton.disabled) return;
        if (submitButton) {
          submitButton.disabled = true;
          submitButton.setAttribute('aria-busy', 'true');
        }
        try {
          var saved = await updateTaskStatus(pendingStatus, reason);
          if (saved) closeReasonForm(false);
        } finally {
          if (submitButton) {
            submitButton.disabled = false;
            submitButton.removeAttribute('aria-busy');
          }
        }
      });
      reasonForm.dataset.bound = '1';
    }

    if (reasonCancelBtn && reasonCancelBtn.dataset.bound !== '1') {
      reasonCancelBtn.addEventListener('click', function () {
        closeReasonForm(true);
      });
      reasonCancelBtn.dataset.bound = '1';
    }

    var statusBadgeEl = document.getElementById('taskStatusBadge');
    if (statusBadgeEl && statusBadgeEl.dataset.menuRefreshBound !== '1') {
      statusBadgeEl.addEventListener('show.bs.dropdown', renderStatusMenu);
      statusBadgeEl.addEventListener('click', renderStatusMenu);
      statusBadgeEl.dataset.menuRefreshBound = '1';
    }
  }

  function bindTaskCommentFlow(taskId) {
    var form = document.getElementById('commentForm');
    if (!form) return;

    var textArea = form.querySelector('[name="comment_text"]');
    var mentionSelect = document.getElementById('commentMentionUserSelect');
    var followBtn = document.getElementById('taskFollowBtn');
    var favoriteBtn = document.getElementById('taskFavoriteBtn');
    // Absent entirely from a guest's DOM (task_detail.php gates it on
    // is_external_user) — a guest's own comments are always forced
    // visibility=client server-side (CommentService::createByTask), so the
    // checkbox would be meaningless for them anyway.
    var visibilityCheckbox = document.getElementById('commentVisibilityClient');

    function renderMentionOptions() {
      if (!mentionSelect) return;
      mentionSelect.textContent = '';
      var base = document.createElement('option');
      base.value = '';
      base.textContent = window.CRM.i18n.t('js.br1.bez_upominaniya', 'Без упоминания');
      mentionSelect.appendChild(base);
      availableUsers.forEach(function (user) {
        var userId = String(user && user.public_id || '').trim();
        if (!userId) return;
        var option = document.createElement('option');
        option.value = userId;
        option.textContent = String(user.full_name || user.login || userId);
        mentionSelect.appendChild(option);
      });
    }
    renderMentionOptions();

    if (followBtn && followBtn.dataset.bound !== '1') {
      followBtn.dataset.bound = '1';
      followBtn.addEventListener('click', async function () {
        try {
          if (currentTaskFollowSubscription && currentTaskFollowSubscription.public_id) {
            await window.CRM.api.request('api/v1/subscriptions/' + encodeURIComponent(String(currentTaskFollowSubscription.public_id)), {
              method: 'DELETE'
            });
            notify(window.CRM.i18n.t('js.br1.otslezhivanie_zadachi_otklyucheno', 'Отслеживание задачи отключено'));
          } else {
            await window.CRM.api.request('api/v1/subscriptions', {
              method: 'POST',
              body: {
                entity_type: 'task',
                entity_public_id: taskId
              }
            });
            notify(window.CRM.i18n.t('js.br1.otslezhivanie_zadachi_vklyucheno', 'Отслеживание задачи включено'));
          }
          await loadTaskCollaborationState(taskId);
        } catch (error) {
          var envelopeError = error && error.envelope ? error.envelope : null;
          notify((envelopeError && envelopeError.message) || window.CRM.i18n.t('js.br1.ne_udalos_izmenit_podpisku', 'Не удалось изменить подписку'), 'error');
        }
      });
    }

    if (favoriteBtn && favoriteBtn.dataset.bound !== '1') {
      favoriteBtn.dataset.bound = '1';
      favoriteBtn.addEventListener('click', async function () {
        try {
          if (currentTaskFavorite && currentTaskFavorite.public_id) {
            await window.CRM.api.request('api/v1/favorites/' + encodeURIComponent(String(currentTaskFavorite.public_id)), {
              method: 'DELETE'
            });
            notify(window.CRM.i18n.t('js.br1.ubrano_iz_izbrannogo', 'Убрано из избранного'));
          } else {
            await window.CRM.api.request('api/v1/favorites', {
              method: 'POST',
              body: {
                entity_type: 'task',
                entity_public_id: taskId
              }
            });
            notify(window.CRM.i18n.t('js.br1.dobavleno_v_izbrannoe', 'Добавлено в избранное'));
          }
          await loadTaskCollaborationState(taskId);
        } catch (error) {
          var envelopeError = error && error.envelope ? error.envelope : null;
          notify((envelopeError && envelopeError.message) || window.CRM.i18n.t('js.br1.ne_udalos_izmenit_izbrannoe', 'Не удалось изменить избранное'), 'error');
        }
      });
    }

    if (textArea) {
      textArea.addEventListener('blur', async function () {
        var value = getVisualEditorTextareaValue(textArea).trim();
        if (!value) return;

        try {
          await window.CRM.api.request('api/v1/tasks/' + taskId + '/comment-draft', {
            method: 'POST',
            body: { body: value }
          });
        } catch (e) {
          // ignore draft save errors
        }
      });
    }

    var cancelBtn = form.querySelector('[data-comment-create-cancel]');

    function resetCommentMention() {
      if (!mentionSelect) return;
      mentionSelect.value = '';
      // #commentMentionUserSelect is converted to a searchable select by
      // applySearchableSelects(): the widget mirrors the value into a visible
      // input only on 'change', so dispatch it to keep the UI in sync.
      if (mentionSelect.dataset && mentionSelect.dataset.searchable === '1') {
        mentionSelect.dispatchEvent(new Event('change', { bubbles: true }));
      }
    }

    if (cancelBtn && cancelBtn.dataset.bound !== '1') {
      cancelBtn.dataset.bound = '1';
      cancelBtn.addEventListener('click', function () {
        if (textArea) {
          textArea.value = '';
          refreshVisualEditors(form, true);
        }
        resetCommentMention();
        if (visibilityCheckbox) visibilityCheckbox.checked = false;
        // Best-effort: drop the auto-saved draft so it does not resurrect on
        // the next page load after the user cancelled the comment. The blur
        // handler saves the draft (fire-and-forget) right before this click,
        // so delay the DELETE a little to let that POST settle first.
        window.setTimeout(function () {
          window.CRM.api.request('api/v1/tasks/' + taskId + '/comment-draft', {
            method: 'DELETE'
          }).catch(function () {});
        }, 300);
      });
    }

    form.addEventListener('submit', async function (e) {
      if (e.defaultPrevented) return;
      if (window.CRM && window.CRM.VisualEditor) {
        if (typeof window.CRM.VisualEditor.hasPendingUploads === 'function' && window.CRM.VisualEditor.hasPendingUploads(form)) {
          e.preventDefault();
          notify(window.CRM.i18n ? window.CRM.i18n.t('visual_editor.wait_for_uploads', 'Пожалуйста, дождитесь окончания загрузки изображений...') : 'Пожалуйста, дождитесь окончания загрузки изображений...', 'warning');
          return;
        }
        if (typeof window.CRM.VisualEditor.hasUploadErrors === 'function' && window.CRM.VisualEditor.hasUploadErrors(form)) {
          e.preventDefault();
          notify(window.CRM.i18n ? window.CRM.i18n.t('visual_editor.resolve_upload_errors', 'Пожалуйста, повторите загрузку или удалите ошибочное изображение') : 'Пожалуйста, повторите загрузку или удалите ошибочное изображение', 'warning');
          return;
        }
      }
      e.preventDefault();
      var text = textArea ? getVisualEditorTextareaValue(textArea).trim() : '';
      if (!text) {
        notify(window.CRM.i18n.t('js.br1.vvedite_tekst_kommentariya', 'Введите текст комментария'), 'warning');
        return;
      }

      try {
        var commentBody = { body: text };
        if (visibilityCheckbox && visibilityCheckbox.checked) {
          commentBody.visibility = 'client';
        }
        var createdCommentEnvelope = await window.CRM.api.request('api/v1/tasks/' + taskId + '/comments', {
          method: 'POST',
          body: commentBody
        });
        var createdComment = createdCommentEnvelope && createdCommentEnvelope.data
          ? createdCommentEnvelope.data.comment
          : null;
        var createdCommentPublicId = String(createdComment && createdComment.public_id || '').trim();

        var mentionedUserIds = matchMentionedUsersFromText(text);
        var selectedMentionUser = mentionSelect ? String(mentionSelect.value || '').trim() : '';
        if (selectedMentionUser) {
          mentionedUserIds.push(selectedMentionUser);
        }
        if (createdCommentPublicId && mentionedUserIds.length) {
          var dedup = {};
          for (var i = 0; i < mentionedUserIds.length; i += 1) {
            var mentionedUserPublicId = String(mentionedUserIds[i] || '').trim();
            if (!mentionedUserPublicId || dedup[mentionedUserPublicId]) continue;
            dedup[mentionedUserPublicId] = true;
            try {
              await window.CRM.api.request('api/v1/mentions', {
                method: 'POST',
                body: {
                  entity_type: 'comment',
                  entity_public_id: createdCommentPublicId,
                  mentioned_user_public_id: mentionedUserPublicId
                }
              });
            } catch (mentionError) {
              void mentionError;
            }
          }
        }

        if (textArea) {
          textArea.value = '';
          refreshVisualEditors(form, true);
        }
        resetCommentMention();
        if (visibilityCheckbox) visibilityCheckbox.checked = false;

        await window.CRM.api.request('api/v1/tasks/' + taskId + '/comment-draft', {
          method: 'DELETE'
        });

        await loadTaskCollaborationState(taskId);
        await loadTaskComments(taskId);
        notify(window.CRM.i18n.t('js.br1.kommentariy_sokhranen', 'Комментарий сохранен'));
      } catch (error) {
        var envelopeError = error && error.envelope ? error.envelope : null;
        notify((envelopeError && envelopeError.message) || window.CRM.i18n.t('js.br1.ne_udalos_sokhranit_kommentariy', 'Не удалось сохранить комментарий'), 'error');
      }
    });

    var commentsList = document.getElementById('commentsList');
    if (!commentsList || commentsList.dataset.editBound === '1') return;

    commentsList.addEventListener('click', function (e) {
      var editBtn = e.target.closest('[data-comment-edit]');
      if (!editBtn) return;

      var commentPublicId = String(editBtn.dataset.commentEdit || '');
      if (!commentPublicId) return;

      var commentCard = editBtn.closest('.crm-comment');
      if (!commentCard) return;

      var bodyEl = commentCard.querySelector('[data-comment-body="' + commentPublicId + '"]');
      if (!bodyEl) return;

      var oldEditor = commentCard.querySelector('[data-comment-edit-form]');
      if (oldEditor) return;

      var currentBody = commentCard.getAttribute('data-comment-raw') || bodyEl.innerHTML || bodyEl.textContent || '';
      bodyEl.classList.add('d-none');
      commentCard.classList.add('crm-comment-editing');

      var editor = document.createElement('div');
      editor.setAttribute('data-comment-edit-form', '1');
      editor.className = 'crm-comment-edit-shell';
      editor.innerHTML = ''
        + '<textarea class="form-control" rows="3" data-comment-edit-text="' + commentPublicId + '" data-crm-visual-editor="1"></textarea>'
        + '<div class="crm-comment-edit-actions">'
        + '<button type="button" class="btn btn-sm crm-btn-primary crm-btn-compact" data-comment-save="' + commentPublicId + window.CRM.i18n.t('js.br1.sokhranit_button_2', '">Сохранить</button>')
        + '<button type="button" class="btn btn-sm crm-btn-secondary crm-btn-compact" data-comment-cancel="' + commentPublicId + window.CRM.i18n.t('js.br1.otmena_button_3', '">Отмена</button>')
        + '</div>';
      commentCard.appendChild(editor);

      var textArea = editor.querySelector('[data-comment-edit-text="' + commentPublicId + '"]');
      if (textArea) {
        textArea.value = currentBody.trim();
        window.setTimeout(function () { refreshVisualEditors(editor, true); }, 0);
        window.setTimeout(function () { refreshVisualEditors(editor, true); }, 120);
      }
    });

    commentsList.addEventListener('click', async function (e) {
      var cancelBtn = e.target.closest('[data-comment-cancel]');
      if (cancelBtn) {
        var cancelId = String(cancelBtn.dataset.commentCancel || '');
        var cancelCard = cancelBtn.closest('.crm-comment');
        if (cancelCard) {
          var cancelBody = cancelCard.querySelector('[data-comment-body="' + cancelId + '"]');
          if (cancelBody) cancelBody.classList.remove('d-none');
          var cancelEditor = cancelCard.querySelector('[data-comment-edit-form]');
          if (cancelEditor) cancelEditor.remove();
          cancelCard.classList.remove('crm-comment-editing');
        }
        return;
      }

      var saveBtn = e.target.closest('[data-comment-save]');
      var reactBtn = e.target.closest('[data-comment-react]');
      if (reactBtn) {
        var reactionCommentId = String(reactBtn.getAttribute('data-comment-react') || '').trim();
        var reactionCode = String(reactBtn.getAttribute('data-reaction') || '').trim().toLowerCase();
        if (!reactionCommentId || !reactionCode) return;
        try {
          await window.CRM.api.request('api/v1/reactions', {
            method: 'POST',
            body: {
              entity_type: 'comment',
              entity_public_id: reactionCommentId,
              reaction: reactionCode
            }
          });
          await loadTaskCollaborationState(taskId);
          await loadTaskComments(taskId);
          notify(window.CRM.i18n.t('js.br1.reaktsiya_sokhranena', 'Реакция сохранена'));
        } catch (reactionError) {
          var reactionEnvelopeError = reactionError && reactionError.envelope ? reactionError.envelope : null;
          notify((reactionEnvelopeError && reactionEnvelopeError.message) || window.CRM.i18n.t('js.br1.ne_udalos_sokhranit_reaktsiyu', 'Не удалось сохранить реакцию'), 'error');
        }
        return;
      }

      var clearReactionBtn = e.target.closest('[data-comment-reaction-clear]');
      if (clearReactionBtn) {
        var clearCommentId = String(clearReactionBtn.getAttribute('data-comment-reaction-clear') || '').trim();
        var ownReaction = currentTaskOwnReactionsByComment[clearCommentId] || null;
        if (!ownReaction || !ownReaction.public_id) {
          notify(window.CRM.i18n.t('js.br1.dlya_kommentariya_net_vashey_reaktsii', 'Для комментария нет вашей реакции'), 'warning');
          return;
        }
        try {
          await window.CRM.api.request('api/v1/reactions/' + encodeURIComponent(String(ownReaction.public_id)), {
            method: 'DELETE'
          });
          await loadTaskCollaborationState(taskId);
          await loadTaskComments(taskId);
          notify(window.CRM.i18n.t('js.br1.reaktsiya_udalena', 'Реакция удалена'));
        } catch (clearError) {
          var clearEnvelopeError = clearError && clearError.envelope ? clearError.envelope : null;
          notify((clearEnvelopeError && clearEnvelopeError.message) || window.CRM.i18n.t('js.br1.ne_udalos_udalit_reaktsiyu', 'Не удалось удалить реакцию'), 'error');
        }
        return;
      }

      if (!saveBtn) return;

      var commentPublicId = String(saveBtn.dataset.commentSave || '');
      if (!commentPublicId) return;

      var editorCard = saveBtn.closest('.crm-comment');
      if (!editorCard) return;

      if (window.CRM && window.CRM.VisualEditor) {
        if (typeof window.CRM.VisualEditor.hasPendingUploads === 'function' && window.CRM.VisualEditor.hasPendingUploads(editorCard)) {
          notify(window.CRM.i18n ? window.CRM.i18n.t('visual_editor.wait_for_uploads', 'Пожалуйста, дождитесь окончания загрузки изображений...') : 'Пожалуйста, дождитесь окончания загрузки изображений...', 'warning');
          return;
        }
        if (typeof window.CRM.VisualEditor.hasUploadErrors === 'function' && window.CRM.VisualEditor.hasUploadErrors(editorCard)) {
          notify(window.CRM.i18n ? window.CRM.i18n.t('visual_editor.resolve_upload_errors', 'Пожалуйста, повторите загрузку или удалите ошибочное изображение') : 'Пожалуйста, повторите загрузку или удалите ошибочное изображение', 'warning');
          return;
        }
      }
      if (!editorCard) return;

      var commentAuthorPublicId = String(editorCard.getAttribute('data-comment-author') || '');
      if (!currentUserPublicId || !commentAuthorPublicId || commentAuthorPublicId !== currentUserPublicId) {
        notify(window.CRM.i18n.t('js.br1.redaktirovat_mozhno_tolko_svoi_kommentarii', 'Редактировать можно только свои комментарии'), 'warning');
        return;
      }

      var editText = editorCard.querySelector('[data-comment-edit-text="' + commentPublicId + '"]');
      var body = editText ? getVisualEditorTextareaValue(editText).trim() : '';
      if (!body) {
        notify(window.CRM.i18n.t('js.br1.tekst_kommentariya_ne_mozhet_byt_pustym', 'Текст комментария не может быть пустым'), 'warning');
        return;
      }

      try {
        await window.CRM.api.request('api/v1/comments/' + commentPublicId, {
          method: 'PATCH',
          body: { body: body }
        });
        await loadTaskComments(taskId);
        notify(window.CRM.i18n.t('js.br1.kommentariy_obnovlen', 'Комментарий обновлен'));
      } catch (error) {
        var envelopeError = error && error.envelope ? error.envelope : null;
        notify((envelopeError && envelopeError.message) || window.CRM.i18n.t('js.br1.ne_udalos_obnovit_kommentariy', 'Не удалось обновить комментарий'), 'error');
      }
    });

    commentsList.addEventListener('click', async function (e) {
      var deleteBtn = e.target.closest('[data-comment-delete]');
      if (!deleteBtn) return;
      var deleteCommentId = String(deleteBtn.getAttribute('data-comment-delete') || '');
      if (!deleteCommentId) return;
      if (!window.confirm(window.CRM.i18n.t('js.br1.udalit_kommentariy_confirm', 'Удалить комментарий?'))) return;

      try {
        await window.CRM.api.request('api/v1/comments/' + encodeURIComponent(deleteCommentId), {
          method: 'DELETE'
        });
        await loadTaskComments(taskId);
        notify(window.CRM.i18n.t('js.br1.kommentariy_udalen', 'Комментарий удалён'));
      } catch (error) {
        var envelopeError = error && error.envelope ? error.envelope : null;
        notify((envelopeError && envelopeError.message) || window.CRM.i18n.t('js.br1.ne_udalos_udalit_kommentariy', 'Не удалось удалить комментарий'), 'error');
      }
    });

    // Lets internal staff flip an already-posted comment (typically a reply
    // to a guest) between internal-only and client-visible without reopening
    // the body editor. This is the direct fix for "invited users never see
    // replies from other users": a reply defaults to visibility=internal
    // (CommentService::createByTaskInternal) and, before this control
    // existed, there was no UI at all to change that after the fact.
    commentsList.addEventListener('click', async function (e) {
      var toggleBtn = e.target.closest('[data-comment-toggle-visibility]');
      if (!toggleBtn) return;
      var toggleCommentId = String(toggleBtn.getAttribute('data-comment-toggle-visibility') || '');
      if (!toggleCommentId) return;
      var nextVisibility = String(toggleBtn.getAttribute('data-current-visibility') || '') === 'client' ? 'internal' : 'client';

      try {
        await window.CRM.api.request('api/v1/comments/' + encodeURIComponent(toggleCommentId), {
          method: 'PATCH',
          body: { visibility: nextVisibility }
        });
        await loadTaskComments(taskId);
        notify(nextVisibility === 'client'
          ? window.CRM.i18n.t('js.br1.comment_now_client_visible', 'Комментарий теперь виден приглашённому пользователю')
          : window.CRM.i18n.t('js.br1.comment_now_internal', 'Комментарий теперь виден только сотрудникам'));
      } catch (error) {
        var envelopeError = error && error.envelope ? error.envelope : null;
        notify((envelopeError && envelopeError.message) || window.CRM.i18n.t('js.br1.ne_udalos_izmenit_vidimost_kommentariya', 'Не удалось изменить видимость комментария'), 'error');
      }
    });

    commentsList.dataset.editBound = '1';
  }

  function bindTaskFileUpload(taskId) {
    var input = document.getElementById('taskFileInput');
    var button = document.getElementById('taskFileUploadBtn');
    var list = document.getElementById('taskFilesList');
    if (!input || !button) return;

    button.addEventListener('click', async function () {
      if (!input.files || !input.files.length) {
        notify(window.CRM.i18n.t('js.br1.vyberite_fayl_dlya_zagruzki', 'Выберите файл для загрузки'), 'warning');
        return;
      }

      var file = input.files[0];
      var maxSizeBytes = 100 * 1024 * 1024; // 100 MB
      if (file.size > maxSizeBytes) {
        notify(window.CRM.i18n.t('js.br1.file_too_large', 'Файл слишком большой. Максимальный размер: 100 МБ.'), 'warning');
        return;
      }

      button.disabled = true;
      var originalBtnText = button.textContent;
      button.textContent = window.CRM.i18n.t('js.br1.zagruzka', 'Загрузка…');

      try {
        var envelope;
        if (typeof FormData !== 'undefined') {
          var formData = new FormData();
          formData.append('entity_type', 'task');
          formData.append('entity_public_id', taskId);
          formData.append('file', file);

          envelope = await window.CRM.api.request('api/v1/files', {
            method: 'POST',
            body: formData,
            timeoutMs: 180000
          });
        } else {
          var base64 = await new Promise(function (resolve, reject) {
            var reader = new FileReader();
            reader.onload = function () {
              var dataUrl = String(reader.result || '');
              resolve(dataUrl.indexOf(',') >= 0 ? dataUrl.split(',')[1] : dataUrl);
            };
            reader.onerror = reject;
            reader.readAsDataURL(file);
          });

          envelope = await window.CRM.api.request('api/v1/files', {
            method: 'POST',
            body: {
              entity_type: 'task',
              entity_public_id: taskId,
              name: file.name,
              mime_type: file.type || 'application/octet-stream',
              content_base64: base64
            },
            timeoutMs: 180000
          });
        }

        var uploaded = envelope.data && envelope.data.file
          ? envelope.data.file
          : { public_id: 'uploaded', original_name: file.name, name: file.name };
        currentTaskFiles.unshift(uploaded);
        renderTaskFiles(currentTaskFiles);

        input.value = '';
        notify(window.CRM.i18n.t('js.br1.fayl_zagruzhen', 'Файл загружен'));
      } catch (error) {
        var envelopeError = error && error.envelope ? error.envelope : null;
        notify((envelopeError && envelopeError.message) || window.CRM.i18n.t('js.br1.ne_udalos_zagruzit_fayl', 'Не удалось загрузить файл'), 'error');
      } finally {
        button.disabled = false;
        button.textContent = originalBtnText;
      }
    });

    if (list && list.dataset.downloadBound !== '1') {
      list.addEventListener('click', async function (e) {
        var deleteBtn = e.target.closest('[data-file-delete]');
        if (deleteBtn) {
          var deleteFileId = String(deleteBtn.getAttribute('data-file-delete') || '').trim();
          if (!deleteFileId) return;
          if (!window.confirm(window.CRM.i18n.t('js.br1.file_delete_confirm', 'Удалить файл?'))) return;
          deleteBtn.disabled = true;
          try {
            await window.CRM.api.request('api/v1/files/' + encodeURIComponent(deleteFileId), {
              method: 'DELETE'
            });
            await loadTaskFiles(taskId);
            notify(window.CRM.i18n.t('js.br1.file_deleted', 'Файл удалён'));
          } catch (error) {
            deleteBtn.disabled = false;
            var deleteError = error && error.envelope ? error.envelope : null;
            notify((deleteError && deleteError.message) || window.CRM.i18n.t('js.br1.file_delete_error', 'Не удалось удалить файл'), 'error');
          }
          return;
        }

        var downloadBtn = e.target.closest('[data-file-download]');
        if (!downloadBtn) return;

        var filePublicId = String(downloadBtn.getAttribute('data-file-download') || '').trim();
        var fileName = String(downloadBtn.getAttribute('data-file-name') || 'file.bin').trim();
        if (!filePublicId) return;

        try {
          var headers = {};
          var locale = window.CRM.api && typeof window.CRM.api.getPreferredLocale === 'function'
            ? String(window.CRM.api.getPreferredLocale() || '')
            : '';
          if (locale) {
            headers['X-Locale'] = locale;
          }

          var response = await fetch(window.CRM.api.buildUrl('api/v1/files/' + filePublicId + '/download'), {
            method: 'GET',
            credentials: 'same-origin',
            headers: headers
          });

          if (!response.ok) {
            var errorMessage = window.CRM.i18n.t('js.br1.ne_udalos_skachat_fayl', 'Не удалось скачать файл');
            try {
              var errorEnvelope = await response.json();
              errorMessage = (errorEnvelope && errorEnvelope.message) ? String(errorEnvelope.message) : errorMessage;
            } catch (jsonErr) {
              void jsonErr;
            }
            notify(errorMessage, 'error');
            return;
          }

          var blob = await response.blob();
          var blobUrl = window.URL.createObjectURL(blob);
          var a = document.createElement('a');
          a.href = blobUrl;
          a.download = fileName || 'file.bin';
          a.style.display = 'none';
          document.body.appendChild(a);
          a.click();
          document.body.removeChild(a);
          window.URL.revokeObjectURL(blobUrl);
        } catch (error) {
          notify(window.CRM.i18n.t('js.br1.ne_udalos_skachat_fayl_2', 'Не удалось скачать файл'), 'error');
        }
      });
      list.dataset.downloadBound = '1';
    }
  }

  function bindSubtaskFlow(taskId, canWorkTask, canCreateTask) {
    var createForm = document.getElementById('subtaskCreateForm');
    var editForm = document.getElementById('subtaskEditForm');
    var list = document.getElementById('subtasksList');
    var openCreateBtn = document.getElementById('openCreateSubtaskModalBtn');
    var createModalEl = document.getElementById('createSubtaskModal');
    var editModalEl = document.getElementById('editSubtaskModal');
    if (!createForm || !editForm || !list || !openCreateBtn || !createModalEl || !editModalEl) return;

    openCreateBtn.disabled = !canCreateTask;
    createForm.querySelectorAll('input,select,button,textarea').forEach(function (el) {
      el.disabled = !canCreateTask;
    });
    editForm.querySelectorAll('input,select,button,textarea').forEach(function (el) {
      if (String(el.name || '') !== 'public_id') {
        el.disabled = !canCreateTask;
      }
    });

    var getSubtaskCreateDefaults = function () {
      return {
        status_code: 'new',
        priority_code: (currentTask && currentTask.priority_code) || 'normal',
        start_at: (currentTask && currentTask.start_at) || '',
        due_at: (currentTask && currentTask.due_at) || '',
        end_at: (currentTask && currentTask.end_at) || '',
        parent_due_at: (currentTask && currentTask.due_at) || ''
      };
    };

    var populateSubtaskCreateDefaults = function () {
      if (createForm) {
        createForm.dataset.parentDueAt = (currentTask && currentTask.due_at) || '';
      }
      fillSubtaskForm(createForm, getSubtaskCreateDefaults(), []);
    };

    populateSubtaskCreateDefaults();

    createModalEl.addEventListener('show.bs.modal', function () {
      populateSubtaskCreateDefaults();
    });

    var bootSubtaskDictionaries = async function () {
      await ensureCreateTaskDictionaries();
      populateSubtaskCreateDefaults();
    };

    bootSubtaskDictionaries();

    if (openCreateBtn.dataset.bound !== '1') {
      openCreateBtn.addEventListener('click', async function () {
        if (!canCreateTask) return;
        populateSubtaskCreateDefaults();
        await ensureCreateTaskDictionaries();
        populateSubtaskCreateDefaults();
      });
      openCreateBtn.dataset.bound = '1';
    }

    var createDueInput = createForm.querySelector('[name="due_at"]');
    if (createDueInput && createDueInput.dataset.warnBound !== '1') {
      var onCreateDueChange = function () { checkSubtaskDueWarning(createForm); };
      createDueInput.addEventListener('input', onCreateDueChange);
      createDueInput.addEventListener('change', onCreateDueChange);
      createDueInput.dataset.warnBound = '1';
    }

    var editDueInput = editForm.querySelector('[name="due_at"]');
    if (editDueInput && editDueInput.dataset.warnBound !== '1') {
      var onEditDueChange = function () { checkSubtaskDueWarning(editForm); };
      editDueInput.addEventListener('input', onEditDueChange);
      editDueInput.addEventListener('change', onEditDueChange);
      editDueInput.dataset.warnBound = '1';
    }

    if (createForm.dataset.bound !== '1') {
      createForm.addEventListener('submit', async function (e) {
        if (e.defaultPrevented) return;
        if (window.CRM && window.CRM.VisualEditor) {
          if (typeof window.CRM.VisualEditor.hasPendingUploads === 'function' && window.CRM.VisualEditor.hasPendingUploads(createForm)) {
            e.preventDefault();
            notify(window.CRM.i18n ? window.CRM.i18n.t('visual_editor.wait_for_uploads', 'Пожалуйста, дождитесь окончания загрузки изображений...') : 'Пожалуйста, дождитесь окончания загрузки изображений...', 'warning');
            return;
          }
          if (typeof window.CRM.VisualEditor.hasUploadErrors === 'function' && window.CRM.VisualEditor.hasUploadErrors(createForm)) {
            e.preventDefault();
            notify(window.CRM.i18n ? window.CRM.i18n.t('visual_editor.resolve_upload_errors', 'Пожалуйста, повторите загрузку или удалите ошибочное изображение') : 'Пожалуйста, повторите загрузку или удалите ошибочное изображение', 'warning');
            return;
          }
        }
        e.preventDefault();
        if (!canCreateTask) return;

        var title = String((createForm.querySelector('[name="title"]') || {}).value || '').trim();
        if (!title) {
          notify(window.CRM.i18n.t('js.br1.vvedite_nazvanie_podzadachi', 'Введите название подзадачи'), 'warning');
          return;
        }

        var selectedTagIds = collectSelectedValues(createForm.querySelector('[name="tag_public_ids"]'));
        var submitBtn = createForm.querySelector('[type="submit"]');
        if (submitBtn) submitBtn.disabled = true;
        try {
          var createEnvelope = await window.CRM.api.request('api/v1/tasks/' + taskId + '/subtasks', {
            method: 'POST',
            headers: {
              'X-Idempotency-Key': window.CRM.api.createIdempotencyKey('web-subtask')
            },
            body: {
              title: title,
              project_public_id: String((createForm.querySelector('[name="project_public_id"]') || {}).value || '').trim(),
              status: String((createForm.querySelector('[name="status"]') || {}).value || 'new'),
              priority: String((createForm.querySelector('[name="priority"]') || {}).value || 'normal'),
              description: getVisualEditorTextareaValue(createForm.querySelector('[name="description"]')).trim(),
              assignee_user_public_id: String((createForm.querySelector('[name="assignee_user_public_id"]') || {}).value || '').trim(),
              due_at: String((createForm.querySelector('[name="due_at"]') || {}).value || '').trim(),
              start_at: String((createForm.querySelector('[name="start_at"]') || {}).value || '').trim(),
              end_at: String((createForm.querySelector('[name="end_at"]') || {}).value || '').trim()
            }
          });

          var createdSubtask = (createEnvelope && createEnvelope.data && createEnvelope.data.subtask) ? createEnvelope.data.subtask : null;
          var createdSubtaskPublicId = String((createdSubtask && createdSubtask.public_id) || '').trim();
          if (createdSubtaskPublicId && selectedTagIds.length) {
            for (var i = 0; i < selectedTagIds.length; i += 1) {
              await window.CRM.api.request('api/v1/tasks/' + createdSubtaskPublicId + '/tags/' + selectedTagIds[i], { method: 'POST' });
            }
          }

          createForm.reset();
          fillSubtaskForm(createForm, getSubtaskCreateDefaults(), []);
          await loadSubtasks(taskId, canWorkTask, canCreateTask);
          notify(window.CRM.i18n.t('js.br1.podzadacha_sozdana', 'Подзадача создана'));
          window.bootstrap.Modal.getOrCreateInstance(createModalEl).hide();
        } catch (error) {
          var envelopeError = error && error.envelope ? error.envelope : null;
          notify((envelopeError && envelopeError.message) || window.CRM.i18n.t('js.br1.ne_udalos_sozdat_podzadachu', 'Не удалось создать подзадачу'), 'error');
        } finally {
          if (submitBtn) submitBtn.disabled = false;
        }
      });
      createForm.dataset.bound = '1';
    }

    if (editForm.dataset.bound !== '1') {
      editForm.addEventListener('submit', async function (e) {
        if (e.defaultPrevented) return;
        if (window.CRM && window.CRM.VisualEditor) {
          if (typeof window.CRM.VisualEditor.hasPendingUploads === 'function' && window.CRM.VisualEditor.hasPendingUploads(editForm)) {
            e.preventDefault();
            notify(window.CRM.i18n ? window.CRM.i18n.t('visual_editor.wait_for_uploads', 'Пожалуйста, дождитесь окончания загрузки изображений...') : 'Пожалуйста, дождитесь окончания загрузки изображений...', 'warning');
            return;
          }
          if (typeof window.CRM.VisualEditor.hasUploadErrors === 'function' && window.CRM.VisualEditor.hasUploadErrors(editForm)) {
            e.preventDefault();
            notify(window.CRM.i18n ? window.CRM.i18n.t('visual_editor.resolve_upload_errors', 'Пожалуйста, повторите загрузку или удалите ошибочное изображение') : 'Пожалуйста, повторите загрузку или удалите ошибочное изображение', 'warning');
            return;
          }
        }
        e.preventDefault();
        if (!canCreateTask) return;

        var subtaskPublicId = String((editForm.querySelector('[name="public_id"]') || {}).value || '').trim();
        if (!subtaskPublicId) return;
        var editedItem = currentTaskSubtasks.find(function (item) {
          return String(item.public_id || '') === subtaskPublicId;
        });
        if (!editedItem || !isSubtaskAuthor(editedItem)) {
          notify(window.CRM.i18n.t('js.br1.redaktirovat_podzadachu_mozhet_tolko_ee_avtor', 'Редактировать подзадачу может только ее автор'), 'warning');
          return;
        }

        var selectedTagIds = collectSelectedValues(editForm.querySelector('[name="tag_public_ids"]'));
        var initialTagIds = String(editForm.dataset.initialTags || '')
          .split(',')
          .map(function (item) { return String(item || '').trim(); })
          .filter(Boolean);

        var patchBody = {
          title: String((editForm.querySelector('[name="title"]') || {}).value || '').trim(),
          status: String((editForm.querySelector('[name="status"]') || {}).value || 'new'),
          priority: String((editForm.querySelector('[name="priority"]') || {}).value || 'normal'),
          description: getVisualEditorTextareaValue(editForm.querySelector('[name="description"]')).trim(),
          due_at: String((editForm.querySelector('[name="due_at"]') || {}).value || '').trim(),
          start_at: String((editForm.querySelector('[name="start_at"]') || {}).value || '').trim(),
          end_at: String((editForm.querySelector('[name="end_at"]') || {}).value || '').trim()
        };
        var assigneeSelect = editForm.querySelector('[name="assignee_user_public_id"]');
        if (assigneeSelect && assigneeSelect.value !== String(editForm.dataset.initialAssignee || '')) {
          patchBody.assignee_user_public_id = assigneeSelect.value;
        }
        var selectedProjectValue = String((editForm.querySelector('[name="project_public_id"]') || {}).value || '').trim();
        // Only send the project when it actually changed: on an untouched form
        // the field mirrors the stored value, and an empty one would otherwise
        // drag the subtask back into the parent's project on every save.
        if (selectedProjectValue !== String(editForm.dataset.initialProject || '').trim()) {
          patchBody.project_public_id = selectedProjectValue;
        }

        try {
          await window.CRM.api.request('api/v1/subtasks/' + subtaskPublicId, {
            method: 'PATCH',
            body: patchBody
          });

          var tagsToDelete = initialTagIds.filter(function (tagId) { return selectedTagIds.indexOf(tagId) === -1; });
          var tagsToAdd = selectedTagIds.filter(function (tagId) { return initialTagIds.indexOf(tagId) === -1; });
          for (var d = 0; d < tagsToDelete.length; d += 1) {
            await window.CRM.api.request('api/v1/tasks/' + subtaskPublicId + '/tags/' + tagsToDelete[d], { method: 'DELETE' });
          }
          for (var a = 0; a < tagsToAdd.length; a += 1) {
            await window.CRM.api.request('api/v1/tasks/' + subtaskPublicId + '/tags/' + tagsToAdd[a], { method: 'POST' });
          }

          await loadSubtasks(taskId, canWorkTask, canCreateTask);
          notify(window.CRM.i18n.t('js.br1.podzadacha_obnovlena', 'Подзадача обновлена'));
          window.bootstrap.Modal.getOrCreateInstance(editModalEl).hide();
        } catch (error) {
          var envelopeError = error && error.envelope ? error.envelope : null;
          notify((envelopeError && envelopeError.message) || window.CRM.i18n.t('js.br1.ne_udalos_obnovit_podzadachu', 'Не удалось обновить подзадачу'), 'error');
        }
      });
      editForm.dataset.bound = '1';
    }

    if (list.dataset.bound === '1') return;
    list.addEventListener('click', async function (e) {
      var statusOption = e.target.closest('[data-subtask-status-option]');
      if (!statusOption || statusOption.disabled) return;

      if (!canWorkTask) {
        return;
      }

      var subtaskRow = statusOption.closest('[data-subtask-id]');
      var subtaskPublicId = String((subtaskRow && subtaskRow.getAttribute('data-subtask-id')) || '').trim();
      if (!subtaskPublicId) return;
      try {
        await window.CRM.api.request('api/v1/subtasks/' + subtaskPublicId, {
          method: 'PATCH',
          body: {
            status: String(statusOption.getAttribute('data-subtask-status-option') || 'new')
          }
        });
        await loadSubtasks(taskId, canWorkTask, canCreateTask);
        notify(window.CRM.i18n.t('js.br1.status_podzadachi_obnovlen', 'Статус подзадачи обновлен'));
      } catch (error) {
        var envelopeError = error && error.envelope ? error.envelope : null;
        notify((envelopeError && envelopeError.message) || window.CRM.i18n.t('js.br1.ne_udalos_izmenit_status_podzadachi', 'Не удалось изменить статус подзадачи'), 'error');
      }
    });

    list.addEventListener('click', async function (e) {
      var editBtn = e.target.closest('[data-subtask-edit]');
      if (!editBtn) return;
      var subtaskPublicId = String(editBtn.getAttribute('data-subtask-edit') || '').trim();
      if (!subtaskPublicId) return;
      var subtaskItem = currentTaskSubtasks.find(function (item) {
        return String(item.public_id || '') === subtaskPublicId;
      });
      if (!subtaskItem) return;
      if (!canCreateTask || !isSubtaskAuthor(subtaskItem)) {
        notify(window.CRM.i18n.t('js.br1.redaktirovat_podzadachu_mozhet_tolko_ee_avtor_2', 'Редактировать подзадачу может только ее автор'), 'warning');
        return;
      }

      var tagIds = await loadTaskTagIds(subtaskPublicId);
      editForm.dataset.parentDueAt = (currentTask && currentTask.due_at) || '';
      fillSubtaskForm(editForm, subtaskItem, tagIds);
      editForm.dataset.initialTags = tagIds.join(',');
      var publicIdInput = editForm.querySelector('[name="public_id"]');
      if (publicIdInput) publicIdInput.value = subtaskPublicId;
      window.bootstrap.Modal.getOrCreateInstance(editModalEl).show();
    });

    list.dataset.bound = '1';
  }

  function bindChecklistFlow(taskId, canEditTask) {
    var createForm = document.getElementById('checklistCreateForm');
    var list = document.getElementById('checklistsList');
    if (!createForm || !list) return;

    createForm.querySelectorAll('input,button').forEach(function (el) {
      el.disabled = !canEditTask;
    });

    if (createForm.dataset.bound !== '1') {
      createForm.addEventListener('submit', async function (e) {
        if (e.defaultPrevented) return;
        if (window.CRM && window.CRM.VisualEditor) {
          if (typeof window.CRM.VisualEditor.hasPendingUploads === 'function' && window.CRM.VisualEditor.hasPendingUploads(createForm)) {
            e.preventDefault();
            notify(window.CRM.i18n ? window.CRM.i18n.t('visual_editor.wait_for_uploads', 'Пожалуйста, дождитесь окончания загрузки изображений...') : 'Пожалуйста, дождитесь окончания загрузки изображений...', 'warning');
            return;
          }
          if (typeof window.CRM.VisualEditor.hasUploadErrors === 'function' && window.CRM.VisualEditor.hasUploadErrors(createForm)) {
            e.preventDefault();
            notify(window.CRM.i18n ? window.CRM.i18n.t('visual_editor.resolve_upload_errors', 'Пожалуйста, повторите загрузку или удалите ошибочное изображение') : 'Пожалуйста, повторите загрузку или удалите ошибочное изображение', 'warning');
            return;
          }
        }
        e.preventDefault();
        if (!canEditTask) return;
        var title = String((createForm.querySelector('[name="title"]') || {}).value || '').trim();
        if (!title) {
          notify(window.CRM.i18n.t('js.br1.vvedite_nazvanie_cheklista', 'Введите название чеклиста'), 'warning');
          return;
        }
        try {
          await window.CRM.api.request('api/v1/tasks/' + taskId + '/checklists', {
            method: 'POST',
            body: { title: title }
          });
          createForm.reset();
          await loadChecklists(taskId, canEditTask);
          notify(window.CRM.i18n.t('js.br1.cheklist_sozdan', 'Чеклист создан'));
        } catch (error) {
          var envelopeError = error && error.envelope ? error.envelope : null;
          notify((envelopeError && envelopeError.message) || window.CRM.i18n.t('js.br1.ne_udalos_sozdat_cheklist', 'Не удалось создать чеклист'), 'error');
        }
      });
      createForm.dataset.bound = '1';
    }

    async function saveChecklistDraft(checklistId) {
      var targetId = String(checklistId || '');
      if (!targetId) return;
      var sourceChecklist = getChecklistById(targetId);
      var draft = checklistDraftState[targetId];
      if (!sourceChecklist || !draft) return;

      var nextTitle = String(draft.title || '').trim();
      if (!nextTitle) {
        notify(window.CRM.i18n.t('js.br1.nazvanie_cheklista_ne_mozhet_byt_pustym', 'Название чеклиста не может быть пустым'), 'warning');
        return;
      }

      if (nextTitle !== String(sourceChecklist.title || '').trim()) {
        await window.CRM.api.request('api/v1/checklists/' + targetId, {
          method: 'PATCH',
          body: { title: nextTitle }
        });
      }

      var sourceItems = Array.isArray(sourceChecklist.items) ? sourceChecklist.items : [];
      var sourceMap = {};
      sourceItems.forEach(function (item) {
        sourceMap[String(item && item.public_id || '')] = item;
      });

      var draftItems = Array.isArray(draft.items) ? draft.items : [];
      for (var i = 0; i < draftItems.length; i += 1) {
        var draftItem = draftItems[i];
        if (!draftItem || draftItem._deleted === true) {
          if (draftItem && !draftItem._is_new && draftItem.public_id) {
            await window.CRM.api.request('api/v1/checklist-items/' + draftItem.public_id, { method: 'DELETE' });
          }
          continue;
        }

        var draftTitle = String(draftItem.title || '').trim();
        if (!draftTitle) continue;
        if (draftItem._is_new) {
          await window.CRM.api.request('api/v1/checklists/' + targetId + '/items', {
            method: 'POST',
            body: {
              title: draftTitle,
              is_done: Number(draftItem.is_done || 0) === 1 ? 1 : 0,
              sort_order: Number(draftItem.sort_order || 0)
            }
          });
          continue;
        }

        var sourceItem = sourceMap[String(draftItem.public_id || '')];
        if (!sourceItem) continue;
        var sourceTitle = String(sourceItem.title || '').trim();
        var sourceDone = Number(sourceItem.is_done || 0) === 1 ? 1 : 0;
        var sourceSort = Number(sourceItem.sort_order || 0);
        var draftDone = Number(draftItem.is_done || 0) === 1 ? 1 : 0;
        var draftSort = Number(draftItem.sort_order || 0);
        if (sourceTitle !== draftTitle || sourceDone !== draftDone || sourceSort !== draftSort) {
          await window.CRM.api.request('api/v1/checklist-items/' + draftItem.public_id, {
            method: 'PATCH',
            body: {
              title: draftTitle,
              is_done: draftDone,
              sort_order: draftSort
            }
          });
        }
      }
    }

    if (list.dataset.bound === '1') return;
    list.addEventListener('submit', async function (e) {
      var checklistSaveForm = e.target.closest('[data-checklist-save]');
      if (checklistSaveForm) {
        e.preventDefault();
        if (!canEditTask) return;
        var checklistId = String(checklistSaveForm.getAttribute('data-checklist-save') || '');
        if (!checklistId) return;
        var draft = checklistDraftState[checklistId];
        if (draft) {
          draft.title = String((checklistSaveForm.querySelector('[name="title"]') || {}).value || '').trim();
          var draftItems = Array.isArray(draft.items) ? draft.items : [];
          draftItems.forEach(function (item) {
            if (!item || item._deleted === true) return;
            var itemId = String(item.public_id || '');
            var titleInput = checklistSaveForm.querySelector('[data-checklist-draft-title="' + itemId + '"]');
            var doneInput = checklistSaveForm.querySelector('[data-checklist-draft-done="' + itemId + '"]');
            if (titleInput) item.title = String(titleInput.value || '').trim();
            if (doneInput) item.is_done = doneInput.checked ? 1 : 0;
          });
          draftItems.forEach(function (item, index) {
            if (!item || item._deleted === true) return;
            item.sort_order = index;
          });
        }
        try {
          await saveChecklistDraft(checklistId);
          checklistActiveEditId = '';
          delete checklistDraftState[checklistId];
          await loadChecklists(taskId, canEditTask);
          notify(window.CRM.i18n.t('js.br1.cheklist_sokhranen', 'Чеклист сохранен'));
        } catch (error) {
          var envelopeError = error && error.envelope ? error.envelope : null;
          notify((envelopeError && envelopeError.message) || window.CRM.i18n.t('js.br1.ne_udalos_sokhranit_cheklist', 'Не удалось сохранить чеклист'), 'error');
        }
        return;
      }

      var createItemForm = e.target.closest('[data-checklist-item-create-view]');
      if (createItemForm) {
        e.preventDefault();
        if (!canEditTask) return;
        var checklistPublicId = String(createItemForm.getAttribute('data-checklist-item-create-view') || '');
        var itemTitle = String((createItemForm.querySelector('[name="title"]') || {}).value || '').trim();
        if (!checklistPublicId || !itemTitle) {
          notify(window.CRM.i18n.t('js.br1.vvedite_nazvanie_punkta', 'Введите название пункта'), 'warning');
          return;
        }
        try {
          await window.CRM.api.request('api/v1/checklists/' + checklistPublicId + '/items', {
            method: 'POST',
            body: { title: itemTitle }
          });
          createItemForm.reset();
          checklistViewAddItemState[checklistPublicId] = false;
          await loadChecklists(taskId, canEditTask);
          notify(window.CRM.i18n.t('js.br1.punkt_cheklista_dobavlen', 'Пункт чеклиста добавлен'));
        } catch (error) {
          var envelopeError = error && error.envelope ? error.envelope : null;
          notify((envelopeError && envelopeError.message) || window.CRM.i18n.t('js.br1.ne_udalos_dobavit_punkt', 'Не удалось добавить пункт'), 'error');
        }
        return;
      }
    });

    list.addEventListener('change', async function (e) {
      var checkbox = e.target.closest('[data-checklist-item-toggle]');
      if (!checkbox || !canEditTask) return;
      var itemPublicId = String(checkbox.getAttribute('data-checklist-item-toggle') || '');
      if (!itemPublicId) return;
      var targetItem = null;
      for (var i = 0; i < currentTaskChecklists.length && !targetItem; i += 1) {
        var checklist = currentTaskChecklists[i];
        var checklistItems = Array.isArray(checklist && checklist.items) ? checklist.items : [];
        for (var j = 0; j < checklistItems.length; j += 1) {
          if (String(checklistItems[j] && checklistItems[j].public_id || '') === itemPublicId) {
            targetItem = checklistItems[j];
            break;
          }
        }
      }
      if (!targetItem) return;
      try {
        await window.CRM.api.request('api/v1/checklist-items/' + itemPublicId, {
          method: 'PATCH',
          body: {
            title: String(targetItem.title || ''),
            is_done: checkbox.checked ? 1 : 0,
            sort_order: Number(targetItem.sort_order || 0)
          }
        });
        await loadChecklists(taskId, canEditTask);
      } catch (error) {
        var envelopeError = error && error.envelope ? error.envelope : null;
        notify((envelopeError && envelopeError.message) || window.CRM.i18n.t('js.br1.ne_udalos_izmenit_status_punkta', 'Не удалось изменить статус пункта'), 'error');
      }
    });

    list.addEventListener('click', async function (e) {
      var checklistEditBtn = e.target.closest('[data-checklist-edit]');
      if (checklistEditBtn && canEditTask) {
        var checklistEditId = String(checklistEditBtn.getAttribute('data-checklist-edit') || '');
        if (!checklistEditId) return;
        checklistActiveEditId = checklistEditId;
        var sourceChecklist = getChecklistById(checklistEditId);
        checklistDraftState[checklistEditId] = buildChecklistDraft(sourceChecklist || {});
        renderChecklists(currentTaskChecklists, canEditTask);
        return;
      }

      var checklistEditCancelBtn = e.target.closest('[data-checklist-edit-cancel]');
      if (checklistEditCancelBtn && canEditTask) {
        var checklistCancelId = String(checklistEditCancelBtn.getAttribute('data-checklist-edit-cancel') || '');
        if (!checklistCancelId) return;
        checklistActiveEditId = '';
        delete checklistDraftState[checklistCancelId];
        renderChecklists(currentTaskChecklists, canEditTask);
        return;
      }

      var addItemToggleBtn = e.target.closest('[data-checklist-item-create-toggle]');
      if (addItemToggleBtn && canEditTask) {
        var checklistAddId = String(addItemToggleBtn.getAttribute('data-checklist-item-create-toggle') || '');
        if (!checklistAddId) return;
        checklistViewAddItemState[checklistAddId] = true;
        renderChecklists(currentTaskChecklists, canEditTask);
        return;
      }

      var addItemCancelBtn = e.target.closest('[data-checklist-item-create-cancel]');
      if (addItemCancelBtn && canEditTask) {
        var checklistAddCancelId = String(addItemCancelBtn.getAttribute('data-checklist-item-create-cancel') || '');
        if (!checklistAddCancelId) return;
        checklistViewAddItemState[checklistAddCancelId] = false;
        renderChecklists(currentTaskChecklists, canEditTask);
        return;
      }

      var addDraftItemBtn = e.target.closest('[data-checklist-draft-add-item]');
      if (addDraftItemBtn && canEditTask) {
        var checklistDraftId = String(addDraftItemBtn.getAttribute('data-checklist-draft-add-item') || '');
        if (!checklistDraftId) return;
        var draft = checklistDraftState[checklistDraftId];
        if (!draft) return;
        var nextIndex = Array.isArray(draft.items) ? draft.items.length : 0;
        draft.items = Array.isArray(draft.items) ? draft.items : [];
        draft.items.push({
          public_id: 'draft_' + String(Date.now()) + '_' + String(Math.floor(Math.random() * 100000)),
          title: '',
          is_done: 0,
          sort_order: nextIndex,
          _is_new: true,
          _deleted: false
        });
        renderChecklists(currentTaskChecklists, canEditTask);
        return;
      }

      var draftDeleteBtn = e.target.closest('[data-checklist-draft-delete]');
      if (draftDeleteBtn && canEditTask) {
        var itemDraftId = String(draftDeleteBtn.getAttribute('data-checklist-draft-delete') || '');
        if (!itemDraftId || !checklistActiveEditId) return;
        var activeDraft = checklistDraftState[checklistActiveEditId];
        if (!activeDraft || !Array.isArray(activeDraft.items)) return;
        for (var d = 0; d < activeDraft.items.length; d += 1) {
          var activeItem = activeDraft.items[d];
          if (String(activeItem && activeItem.public_id || '') !== itemDraftId) continue;
          if (activeItem._is_new) {
            activeDraft.items.splice(d, 1);
          } else {
            activeItem._deleted = true;
          }
          break;
        }
        renderChecklists(currentTaskChecklists, canEditTask);
        return;
      }

      var checklistDeleteBtn = e.target.closest('[data-checklist-delete]');
      if (checklistDeleteBtn && canEditTask) {
        var checklistPublicId = String(checklistDeleteBtn.getAttribute('data-checklist-delete') || '');
        if (!checklistPublicId) return;
        try {
          await window.CRM.api.request('api/v1/checklists/' + checklistPublicId, { method: 'DELETE' });
          if (checklistActiveEditId === checklistPublicId) checklistActiveEditId = '';
          delete checklistDraftState[checklistPublicId];
          delete checklistViewAddItemState[checklistPublicId];
          await loadChecklists(taskId, canEditTask);
          notify(window.CRM.i18n.t('js.br1.cheklist_udalen', 'Чеклист удален'));
        } catch (error) {
          var envelopeError = error && error.envelope ? error.envelope : null;
          notify((envelopeError && envelopeError.message) || window.CRM.i18n.t('js.br1.ne_udalos_udalit_cheklist', 'Не удалось удалить чеклист'), 'error');
        }
        return;
      }

    });

    list.dataset.bound = '1';
  }

  function formatMinutes(minutes) {
    var total = Number(minutes || 0);
    var hours = Math.floor(total / 60);
    var mins = total % 60;
    if (hours <= 0) return String(mins) + window.CRM.i18n.t('js.br1.min', ' мин');
    return String(hours) + window.CRM.i18n.t('js.br1.ch', ' ч ') + String(mins) + window.CRM.i18n.t('js.br1.min_2', ' мин');
  }

  function timerSecondsFromNote(note) {
    var match = String(note || '').match(/\[timer_seconds:(\d+)\]/i);
    if (!match) return 0;
    var seconds = Number(match[1]);
    return Number.isFinite(seconds) && seconds > 0 ? Math.floor(seconds) : 0;
  }

  function worklogDurationLabel(item) {
    var exactSeconds = timerSecondsFromNote(item && item.note);
    return exactSeconds > 0
      ? formatElapsedSeconds(exactSeconds)
      : formatMinutes(item && item.minutes_spent ? item.minutes_spent : 0);
  }

  function worklogVisibleNote(note) {
    return String(note || '').replace(/\[timer_seconds:\d+\]\s*/i, '').trim();
  }

  function formatWorklogEntriesLabel(count) {
    var normalized = Number(count || 0);
    var mod10 = normalized % 10;
    var mod100 = normalized % 100;
    if (mod10 === 1 && mod100 !== 11) return String(normalized) + window.CRM.i18n.t('js.br1.zapis', ' запись');
    if (mod10 >= 2 && mod10 <= 4 && (mod100 < 12 || mod100 > 14)) return String(normalized) + window.CRM.i18n.t('js.br1.zapisi', ' записи');
    return String(normalized) + window.CRM.i18n.t('js.br1.zapisey', ' записей');
  }

  function toApiDatetimeFromLocal(value) {
    var raw = String(value || '').trim();
    if (!raw) return '';
    // datetime-local has no zone: interpret it in the browser's timezone and
    // send an RFC 3339 instant. The API converts it to the company timezone
    // for storage and day limits, so users in another zone log the right time.
    var date = new Date(raw);
    if (!Number.isNaN(date.getTime())) return date.toISOString();
    return raw;
  }

  function toLocalDatetimeValue(value) {
    var raw = String(value || '').trim();
    if (!raw) return '';
    // ISO values (with an offset) must be converted to the viewer's local
    // clock; legacy space-separated wall-clock values are already local.
    var date = new Date(raw);
    if (!Number.isNaN(date.getTime())) return formatForDatetimeLocal(date);
    var normalized = raw.replace(' ', 'T');
    return normalized.length >= 16 ? normalized.slice(0, 16) : normalized;
  }

  function setCookie(name, value, days) {
    var expires = '';
    if (days && Number(days) > 0) {
      var date = new Date();
      date.setTime(date.getTime() + Number(days) * 24 * 60 * 60 * 1000);
      expires = '; expires=' + date.toUTCString();
    }
    document.cookie = name + '=' + encodeURIComponent(String(value || '')) + expires + '; path=/; SameSite=Lax';
  }

  function getCookie(name) {
    var escaped = String(name || '').replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    var match = document.cookie.match(new RegExp('(?:^|; )' + escaped + '=([^;]*)'));
    return match ? decodeURIComponent(match[1]) : '';
  }

  function removeCookie(name) {
    document.cookie = String(name || '') + '=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/; SameSite=Lax';
  }

  function readTaskTimerState() {
    var raw = getCookie(TASK_TIMER_COOKIE_NAME);
    if (!raw) return null;
    try {
      var parsed = JSON.parse(raw);
      if (!parsed || typeof parsed !== 'object') return null;
      // Migrate the legacy single-timer cookie {task_public_id, user_public_id,
      // started_at} to the multi-timer shape {user_public_id, timers: {task: startedAt}}.
      if (parsed.timers === undefined && parsed.task_public_id && parsed.started_at) {
        var migrated = { user_public_id: String(parsed.user_public_id || ''), timers: {} };
        migrated.timers[String(parsed.task_public_id)] = String(parsed.started_at);
        parsed = migrated;
      }
      if (!parsed.user_public_id || !parsed.timers || typeof parsed.timers !== 'object') return null;
      var timers = {};
      Object.keys(parsed.timers).forEach(function (taskId) {
        var ts = parsed.timers[taskId];
        if (typeof ts !== 'string' || ts === '') return;
        if (Number.isNaN(new Date(ts).getTime())) return;
        timers[String(taskId)] = ts;
      });
      if (Object.keys(timers).length === 0) return null;
      return { user_public_id: String(parsed.user_public_id), timers: timers };
    } catch (e) {
      return null;
    }
  }

  // Timers that belong to the current user. A cookie left by a previously
  // logged-in user (different user_public_id) is deliberately ignored.
  function getMyTimerState() {
    var state = readTaskTimerState();
    var currentUserId = getCurrentUserPublicId();
    if (!state || String(state.user_public_id || '') !== String(currentUserId || '')) return null;
    return state;
  }

  function getTimerEntries(state) {
    var entries = [];
    if (!state || !state.timers || typeof state.timers !== 'object') return entries;
    Object.keys(state.timers).forEach(function (taskId) {
      entries.push({ task_public_id: String(taskId), started_at: String(state.timers[taskId]) });
    });
    entries.sort(function (a, b) { return String(a.started_at).localeCompare(String(b.started_at)); });
    return entries;
  }

  function getTaskTimerStartedAt(state, taskId) {
    if (!state || !state.timers || typeof state.timers !== 'object') return null;
    var ts = state.timers[String(taskId || '')];
    return (typeof ts === 'string' && ts !== '') ? ts : null;
  }

  function writeTaskTimerState(state) {
    if (!state) return;
    setCookie(TASK_TIMER_COOKIE_NAME, JSON.stringify(state), 7);
  }

  function clearTaskTimerState() {
    removeCookie(TASK_TIMER_COOKIE_NAME);
  }

  function persistTimerState(timers) {
    var entries = {};
    Object.keys(timers || {}).forEach(function (taskId) {
      var ts = timers[taskId];
      if (typeof ts === 'string' && ts !== '' && !Number.isNaN(new Date(ts).getTime())) {
        entries[String(taskId)] = ts;
      }
    });
    if (Object.keys(entries).length === 0) {
      clearTaskTimerState();
      return null;
    }
    var state = { user_public_id: String(getCurrentUserPublicId() || ''), timers: entries };
    writeTaskTimerState(state);
    return state;
  }

  // Starts the timer for a task without touching timers of other tasks: several
  // timers may run in parallel, each tracked separately by task.
  function startTaskTimer(taskId) {
    var state = getMyTimerState() || { user_public_id: String(getCurrentUserPublicId() || ''), timers: {} };
    var timers = state.timers || {};
    var key = String(taskId || '');
    if (!timers[key]) timers[key] = new Date().toISOString();
    return persistTimerState(timers);
  }

  // Stops the timer of one task and returns the exact measured span
  // {started_at, finished_at, seconds}. {error:'not_found'} when the task has
  // no running timer; {error:'damaged'} when the stored timestamp is unusable
  // (in that case the entry is dropped so it cannot block the flow).
  function stopTaskTimer(taskId) {
    var state = getMyTimerState();
    if (!state) return { error: 'not_found' };
    var timers = state.timers || {};
    var key = String(taskId || '');
    if (!Object.prototype.hasOwnProperty.call(timers, key)) return { error: 'not_found' };
    var startedAt = String(timers[key]);
    var started = new Date(startedAt);
    if (Number.isNaN(started.getTime())) {
      delete timers[key];
      persistTimerState(timers);
      return { error: 'damaged' };
    }
    var finishedAt = new Date();
    var seconds = Math.max(1, Math.floor((finishedAt.getTime() - started.getTime()) / 1000));
    delete timers[key];
    persistTimerState(timers);
    return { started_at: startedAt, finished_at: finishedAt.toISOString(), seconds: seconds };
  }

  // Sum of all running timers of the current user - the topbar widget shows
  // this total while several timers run in parallel, while each task keeps its
  // own start timestamp so per-task accounting stays exact.
  function getTotalElapsedSeconds(state) {
    var total = 0;
    var now = Date.now();
    getTimerEntries(state).forEach(function (entry) {
      var ms = new Date(entry.started_at).getTime();
      if (!Number.isNaN(ms)) total += Math.max(0, Math.floor((now - ms) / 1000));
    });
    return total;
  }

  function formatElapsedSeconds(totalSeconds) {
    var sec = Math.max(0, Number(totalSeconds || 0));
    var hours = Math.floor(sec / 3600);
    var minutes = Math.floor((sec % 3600) / 60);
    var seconds = sec % 60;
    return String(hours).padStart(2, '0') + ':' + String(minutes).padStart(2, '0') + ':' + String(seconds).padStart(2, '0');
  }

  function initTopbarTaskTimer() {
    var slot = document.getElementById('topbarTaskTimer');
    if (!slot || slot.dataset.bound === '1') return;
    slot.dataset.bound = '1';
    topbarTimerEl = slot;
    renderTopbarTaskTimer();
  }

  // Global running-timer indicator in the topbar: shows the total elapsed time
  // of all running timers and the task while a single timer runs. With several
  // parallel timers it shows the total + a count badge; clicking opens a small
  // menu listing every running task with its own elapsed time.
  function renderTopbarTaskTimer() {
    if (!topbarTimerEl) return;
    var state = getMyTimerState();
    var entries = getTimerEntries(state);

    if (entries.length === 0) {
      if (topbarTimerTickId) {
        window.clearInterval(topbarTimerTickId);
        topbarTimerTickId = null;
      }
      closeTopbarTimerMenu();
      topbarTimerEl.classList.add('d-none');
      return;
    }

    topbarTimerEl.classList.remove('d-none');
    if (!topbarTimerEl.dataset.built) {
      topbarTimerEl.dataset.built = '1';
      topbarTimerEl.innerHTML = ''
        + '<div class="crm-topbar-timer-wrap">'
        + '<a class="crm-topbar-timer-link" href="javascript:void(0)" title="' + window.CRM.i18n.t('topbar.timer_running', 'Таймер запущен') + '">'
        + '<span class="crm-topbar-timer-dot" aria-hidden="true"></span>'
        + '<span class="crm-topbar-timer-time">00:00:00</span>'
        + '<span class="crm-topbar-timer-title"></span>'
        + '<span class="crm-topbar-timer-count d-none" aria-hidden="true"></span>'
        + '</a>'
        + '<div class="crm-topbar-timer-menu d-none" role="menu"></div>'
        + '</div>';
      var linkEl = topbarTimerEl.querySelector('.crm-topbar-timer-link');
      if (linkEl) {
        linkEl.addEventListener('click', function (e) {
          if (getTimerEntries(getMyTimerState()).length > 1) {
            e.preventDefault();
            toggleTopbarTimerMenu();
          }
        });
      }
    }

    var timeEl = topbarTimerEl.querySelector('.crm-topbar-timer-time');
    var titleEl = topbarTimerEl.querySelector('.crm-topbar-timer-title');
    var countEl = topbarTimerEl.querySelector('.crm-topbar-timer-count');
    var linkEl = topbarTimerEl.querySelector('.crm-topbar-timer-link');

    var updateFn = function () {
      var s = getMyTimerState();
      var list = getTimerEntries(s);
      if (list.length === 0) {
        renderTopbarTaskTimer();
        return;
      }
      timeEl.textContent = formatElapsedSeconds(getTotalElapsedSeconds(s));
      prefetchTopbarTimerTitles(list);
      if (list.length === 1) {
        var one = list[0];
        countEl.classList.add('d-none');
        titleEl.classList.remove('d-none');
        titleEl.textContent = topbarTimerTitles[one.task_public_id] || one.task_public_id;
        linkEl.setAttribute('href', 'index.php?route=task-detail&task_public_id=' + encodeURIComponent(one.task_public_id));
        linkEl.setAttribute('title', window.CRM.i18n.t('topbar.timer_running', 'Таймер запущен') + (titleEl.textContent ? ' · ' + titleEl.textContent : ''));
      } else {
        titleEl.classList.add('d-none');
        titleEl.textContent = '';
        countEl.classList.remove('d-none');
        countEl.textContent = '×' + list.length;
        linkEl.removeAttribute('href');
        linkEl.setAttribute('title', window.CRM.i18n.t('topbar.timers_running', 'Таймеры запущены') + ' (' + list.length + ')');
        renderTopbarTimerMenu(s);
      }
    };
    updateFn();
    if (topbarTimerTickId) {
      window.clearInterval(topbarTimerTickId);
    }
    topbarTimerTickId = window.setInterval(updateFn, 1000);
  }

  // Fetches task titles for the topbar widget once per task (cached), so the
  // running-timer indicator and its menu show human-readable names without
  // hammering the API on every tick.
  function prefetchTopbarTimerTitles(entries) {
    entries.forEach(function (entry) {
      var id = String(entry.task_public_id || '');
      if (!id || topbarTimerTitles[id] !== undefined || topbarTimerTitleFetching[id]) return;
      topbarTimerTitleFetching[id] = true;
      window.CRM.api.request('api/v1/tasks/' + encodeURIComponent(id), { silent: true })
        .then(function (env) {
          var task = env && env.data ? (env.data.task || env.data) : null;
          var title = task && task.title ? String(task.title) : '';
          topbarTimerTitles[id] = title || id;
          delete topbarTimerTitleFetching[id];
          renderTopbarTaskTimer();
        })
        .catch(function () {
          topbarTimerTitles[id] = id;
          delete topbarTimerTitleFetching[id];
        });
    });
  }

  function renderTopbarTimerMenu(state) {
    var menu = topbarTimerEl ? topbarTimerEl.querySelector('.crm-topbar-timer-menu') : null;
    if (!menu) return;
    var list = getTimerEntries(state);
    var key = list.map(function (e) { return e.task_public_id; }).sort().join('|');
    if (topbarTimerMenuKey !== key) {
      topbarTimerMenuKey = key;
      var header = '<div class="crm-topbar-timer-menu-head">' + window.CRM.i18n.t('topbar.timers_running', 'Таймеры запущены') + ' (' + list.length + ')</div>';
      var rows = list.map(function (entry) {
        return '<a class="crm-topbar-timer-menu-item" role="menuitem" href="index.php?route=task-detail&task_public_id=' + encodeURIComponent(entry.task_public_id) + '">'
          + '<span class="crm-topbar-timer-menu-id" data-menu-title="' + entry.task_public_id + '"></span>'
          + '<span class="crm-topbar-timer-menu-time" data-menu-time="' + entry.task_public_id + '"></span>'
          + '</a>';
      }).join('');
      menu.innerHTML = header + rows;
    }
    var now = Date.now();
    list.forEach(function (entry) {
      var id = String(entry.task_public_id);
      var titleEl = menu.querySelector('[data-menu-title="' + id + '"]');
      if (titleEl) titleEl.textContent = topbarTimerTitles[id] || id;
      var timeEl = menu.querySelector('[data-menu-time="' + id + '"]');
      if (timeEl) {
        var ms = new Date(entry.started_at).getTime();
        timeEl.textContent = Number.isNaN(ms) ? '00:00:00' : formatElapsedSeconds(Math.max(0, Math.floor((now - ms) / 1000)));
      }
    });
  }

  function toggleTopbarTimerMenu() {
    var menu = topbarTimerEl ? topbarTimerEl.querySelector('.crm-topbar-timer-menu') : null;
    if (!menu) return;
    if (!menu.classList.contains('d-none')) {
      menu.classList.add('d-none');
      return;
    }
    renderTopbarTimerMenu(getMyTimerState());
    menu.classList.remove('d-none');
    if (!topbarTimerMenuDocBound) {
      topbarTimerMenuDocBound = true;
      document.addEventListener('click', function (e) {
        if (topbarTimerEl && !topbarTimerEl.contains(e.target)) closeTopbarTimerMenu();
      });
      document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' || e.key === 'Esc') closeTopbarTimerMenu();
      });
    }
  }

  function closeTopbarTimerMenu() {
    var menu = topbarTimerEl ? topbarTimerEl.querySelector('.crm-topbar-timer-menu') : null;
    if (menu) menu.classList.add('d-none');
  }

  function renderTaskTimerState(taskId, state) {
    var elapsedEl = document.getElementById('taskTimerElapsed');
    var startedAtEl = document.getElementById('taskTimerStartedAt');
    var startBtn = document.getElementById('taskTimerStartBtn');
    var stopBtn = document.getElementById('taskTimerStopBtn');
    var timerForm = document.getElementById('taskTimerLogForm');

    if (!elapsedEl || !startedAtEl || !startBtn || !stopBtn) return;

    var canUseTimer = Boolean(currentTaskPermissions.canWorkItems);
    var myState = getMyTimerState();
    var startedAtHere = getTaskTimerStartedAt(myState, taskId);
    var isRunningHere = Boolean(startedAtHere);
    var otherTimers = myState ? getTimerEntries(myState).filter(function (e) {
      return String(e.task_public_id) !== String(taskId || '');
    }) : [];

    if (taskTimerTickIntervalId) {
      window.clearInterval(taskTimerTickIntervalId);
      taskTimerTickIntervalId = null;
    }

    if (!canUseTimer) {
      elapsedEl.textContent = '00:00:00';
      startedAtEl.textContent = window.CRM.i18n.t('js.br1.taymer_nedostupen_nedostatochno_prav', 'Таймер недоступен: недостаточно прав');
      startBtn.disabled = true;
      stopBtn.disabled = true;
      if (timerForm) timerForm.classList.add('d-none');
      return;
    }

    if (!isRunningHere) {
      elapsedEl.textContent = '00:00:00';
      if (otherTimers.length > 0) {
        var hint = window.CRM.i18n.t('js.br1.taymer_takzhe_zapushchen_v_neskolkikh_zadachakh', 'Таймер также запущен ещё в {n} задачах');
        startedAtEl.textContent = String(hint).replace('{n}', String(otherTimers.length));
      } else {
        startedAtEl.textContent = window.CRM.i18n.t('js.br1.taymer_ne_zapushchen', 'Таймер не запущен');
      }
      startBtn.disabled = false;
      stopBtn.disabled = true;
      if (timerForm) timerForm.classList.add('d-none');
      return;
    }

    startBtn.disabled = true;
    stopBtn.disabled = false;

    var updateElapsed = function () {
      var s = getMyTimerState();
      var ts = getTaskTimerStartedAt(s, taskId);
      var ms = ts ? new Date(ts).getTime() : NaN;
      if (Number.isNaN(ms)) {
        elapsedEl.textContent = '00:00:00';
        return;
      }
      elapsedEl.textContent = formatElapsedSeconds(Math.max(0, Math.floor((Date.now() - ms) / 1000)));
    };

    startedAtEl.textContent = window.CRM.i18n.t('js.br1.start', 'Старт: ') + formatDate(startedAtHere);
    updateElapsed();
    taskTimerTickIntervalId = window.setInterval(updateElapsed, 1000);
  }

  function bindTaskTimerFlow(taskId) {
    var startBtn = document.getElementById('taskTimerStartBtn');
    var stopBtn = document.getElementById('taskTimerStopBtn');
    var timerForm = document.getElementById('taskTimerLogForm');
    var timerCancelBtn = document.getElementById('taskTimerLogCancelBtn');
    if (!startBtn || !stopBtn || !timerForm) return;

    var hoursInput = timerForm.querySelector('[name="hours_spent"]');
    var minutesInput = timerForm.querySelector('[name="minutes_spent"]');
    var noteInput = timerForm.querySelector('[name="note"]');
    var activityInput = timerForm.querySelector('[name="activity_code"]');
    var pendingLogPayload = null;

    if (startBtn.dataset.bound === '1') {
      renderTaskTimerState(taskId, readTaskTimerState());
      return;
    }

    startBtn.addEventListener('click', function () {
      if (!currentTaskPermissions.canWorkItems) {
        return;
      }

      if (getTaskTimerStartedAt(getMyTimerState(), taskId)) {
        notify(window.CRM.i18n.t('js.br1.taymer_uzhe_zapushchen_dlya_etoy_zadachi', 'Таймер уже запущен для этой задачи'), 'warning');
        return;
      }

      startTaskTimer(taskId);
      pendingLogPayload = null;
      if (hoursInput) hoursInput.value = '';
      if (minutesInput) minutesInput.value = '';
      if (noteInput) noteInput.value = '';
      timerForm.classList.add('d-none');
      renderTaskTimerState(taskId, getMyTimerState());
      renderTopbarTaskTimer();
      notify(window.CRM.i18n.t('js.br1.taymer_zapushchen', 'Таймер запущен'));
    });

    stopBtn.addEventListener('click', function () {
      var result = stopTaskTimer(taskId);
      if (!result || result.error === 'not_found') {
        notify(window.CRM.i18n.t('js.br1.aktivnyy_taymer_dlya_etoy_zadachi_ne_nayden', 'Активный таймер для этой задачи не найден'), 'warning');
        renderTaskTimerState(taskId, getMyTimerState());
        return;
      }
      if (result.error === 'damaged') {
        renderTaskTimerState(taskId, getMyTimerState());
        renderTopbarTaskTimer();
        notify(window.CRM.i18n.t('js.br1.taymer_byl_povrezhdyon_i_sbroshen', 'Таймер был повреждён и сброшен'), 'warning');
        return;
      }

      var seconds = result.seconds;
      // Round to the nearest whole minute (minimum 1). The exact elapsed time
      // is always preserved in the worklog note (e.g. [00:02:12]) and shown in
      // the form hint below, so the logged value never silently contradicts
      // what the timer displayed while it was running.
      var roundedMinutes = Math.max(1, Math.round(seconds / 60));
      loadTimeRoundingSetting().then(function (rounding) {
        if (rounding > 0) roundedMinutes = applyTimeRounding(roundedMinutes);
        setWorklogDurationInputs(timerForm, roundedMinutes);
      });
      pendingLogPayload = {
        seconds: seconds,
        started_at: result.started_at,
        finished_at: result.finished_at
      };
      renderTaskTimerState(taskId, getMyTimerState());
      renderTopbarTaskTimer();
      if (noteInput) noteInput.value = '';
      timerForm.classList.remove('d-none');
      var elapsedHint = document.getElementById('taskTimerLogElapsedHint');
      if (elapsedHint) {
        elapsedHint.textContent = window.CRM.i18n.t('js.br1.taymer_tochnoe_vremya', 'Точное время: ') + formatElapsedSeconds(seconds);
        elapsedHint.classList.remove('d-none');
      }
      if (noteInput) noteInput.focus();
    });

    if (timerCancelBtn) {
      timerCancelBtn.addEventListener('click', function () {
        pendingLogPayload = null;
        timerForm.classList.add('d-none');
      });
    }

    timerForm.addEventListener('submit', async function (e) {
      e.preventDefault();
      if (!pendingLogPayload) {
        notify(window.CRM.i18n.t('js.br1.snachala_ostanovite_taymer', 'Сначала остановите таймер'), 'warning');
        return;
      }

      var minutes = readWorklogDurationMinutes(timerForm);
      var note = String(noteInput ? noteInput.value : '').trim();
      var activityCode = String(activityInput ? activityInput.value : '').trim();

      await loadTimeRoundingSetting();
      minutes = applyTimeRounding(minutes);
      setWorklogDurationInputs(timerForm, minutes);

      if (minutes <= 0) {
        notify(window.CRM.i18n.t('js.br1.ukazhite_zatrachennoe_vremya', 'Укажите затраченное время больше нуля'), 'warning');
        return;
      }

      var timerNote = '[timer_seconds:' + String(Math.max(1, Math.floor(pendingLogPayload.seconds))) + '] '
        + window.CRM.i18n.t('js.br1.taymer_tochnoe_vremya', 'Точное время: ')
        + formatElapsedSeconds(pendingLogPayload.seconds)
        + (note ? ' — ' + note : '');

      try {
        await window.CRM.api.request('api/v1/worklogs', {
          method: 'POST',
          body: {
            task_public_id: taskId,
            minutes_spent: minutes,
            note: timerNote,
            started_at: pendingLogPayload.started_at,
            ended_at: pendingLogPayload.finished_at,
            activity_code: activityCode || null
          }
        });

        pendingLogPayload = null;
        timerForm.classList.add('d-none');
        if (hoursInput) hoursInput.value = '';
        if (minutesInput) minutesInput.value = '';
        if (noteInput) noteInput.value = '';
        await loadTaskWorklogs(taskId);
        await loadTaskActivity(taskId);
        renderTaskTimerState(taskId, getMyTimerState());
        renderTopbarTaskTimer();
        notify(window.CRM.i18n.t('js.br1.vremya_po_taymeru_dobavleno_v_uchyot', 'Время по таймеру добавлено в учёт'));
      } catch (error) {
        var envelopeError = error && error.envelope ? error.envelope : null;
        notify((envelopeError && envelopeError.message) || window.CRM.i18n.t('js.br1.ne_udalos_sokhranit_vremya_po_taymeru', 'Не удалось сохранить время по таймеру'), 'error');
      }
    });

    startBtn.dataset.bound = '1';
    renderTaskTimerState(taskId, readTaskTimerState());
  }

  function renderTaskAiSuggestionCard(suggestion, preview) {
    var card = document.getElementById('taskAiSummaryCard');
    var stateNode = document.getElementById('taskAiSummaryState');
    var resultNode = document.getElementById('taskAiSummaryResult');
    var summaryNode = document.getElementById('taskAiSummaryText');
    var metaNode = document.getElementById('taskAiSummaryMeta');
    var previewNode = document.getElementById('taskAiSummaryPreview');
    var previewWrap = document.getElementById('taskAiSummaryPreviewWrap');
    var dismissBtn = document.getElementById('taskAiDismissBtn');
    var previewBtn = document.getElementById('taskAiPreviewBtn');
    var applyBtn = document.getElementById('taskAiApplyBtn');

    function setTaskCardState(stateCode, message) {
      if (card && typeof card.setAttribute === 'function') {
        card.setAttribute('data-ai-state', String(stateCode || 'idle'));
      }
      if (stateNode) {
        stateNode.textContent = String(message || (window.CRM.i18n.t('js.br1.sostoyanie', 'Состояние: ') + String(stateCode || 'idle')));
      }
    }

    if (!stateNode || !resultNode || !summaryNode || !metaNode || !previewNode || !previewWrap) return;
    if (!suggestion) {
      setTaskCardState('empty', window.CRM.i18n.t('js.br1.ai_svodka_ne_sformirovana', 'AI-сводка не сформирована.'));
      resultNode.classList.add('d-none');
      previewWrap.classList.add('d-none');
      if (dismissBtn) dismissBtn.disabled = true;
      if (previewBtn) previewBtn.disabled = true;
      if (applyBtn) applyBtn.disabled = true;
      return;
    }

    setTaskCardState('ready', window.CRM.i18n.t('js.br1.sformirovano', 'Сформировано: ') + formatDate(suggestion.created_at || ''));
    summaryNode.textContent = String(suggestion.summary || '—');
    metaNode.textContent = window.CRM.i18n.t('js.br1.status_2', 'Статус: ') + String(suggestion.status || 'draft');
    resultNode.classList.remove('d-none');
    var isFinal = String(suggestion.status || '') === 'applied' || String(suggestion.status || '') === 'dismissed';
    if (dismissBtn) dismissBtn.disabled = isFinal;
    if (previewBtn) previewBtn.disabled = isFinal;
    if (applyBtn) applyBtn.disabled = isFinal;

    if (preview && Array.isArray(preview.changes) && preview.changes.length) {
      previewNode.innerHTML = '<ul class="mb-0 ps-3">'
        + preview.changes.map(function (change) {
          var label = String(change.field || change.type || 'change');
          var value = String(change.value || '');
          return '<li><strong>' + escapeHtml(label) + '</strong>: ' + escapeHtml(value) + '</li>';
        }).join('')
        + '</ul>';
      previewWrap.classList.remove('d-none');
    } else {
      previewNode.innerHTML = '';
      previewWrap.classList.add('d-none');
    }
  }

  function bindTaskAiSummaryFlow(taskId) {
    var card = document.getElementById('taskAiSummaryCard');
    var generateBtn = document.getElementById('taskAiGenerateBtn');
    var nextActionBtn = document.getElementById('taskAiNextActionBtn');
    var decomposeBtn = document.getElementById('taskAiDecomposeBtn');
    var checklistBtn = document.getElementById('taskAiChecklistBtn');
    var improveDescriptionBtn = document.getElementById('taskAiImproveDescBtn');
    var commentDraftBtn = document.getElementById('taskAiCommentDraftBtn');
    var qualityBtn = document.getElementById('taskAiQualityBtn');
    var createMeetingBtn = document.getElementById('taskAiCreateMeetingBtn');
    var previewBtn = document.getElementById('taskAiPreviewBtn');
    var applyBtn = document.getElementById('taskAiApplyBtn');
    var dismissBtn = document.getElementById('taskAiDismissBtn');
    var stateNode = document.getElementById('taskAiSummaryState');
    var descriptionDiffModal = document.getElementById('taskAiDescriptionDiffModal');
    var descriptionDiffOldNode = document.getElementById('taskAiDescriptionDiffOld');
    var descriptionDiffNewNode = document.getElementById('taskAiDescriptionDiffNew');
    var descriptionDiffApplyBtn = document.getElementById('taskAiDescriptionDiffApplyBtn');
    var regenerateModal = document.getElementById('taskAiRegenerateModal');
    var regenerateModalTitle = document.getElementById('taskAiRegenerateModalTitle');
    var regenerateInfo = document.getElementById('taskAiRegenerateInfo');
    var regenerateLoading = document.getElementById('taskAiRegenerateLoading');
    var regenerateLoadingText = document.getElementById('taskAiRegenerateLoadingText');
    var regenerateFooter = document.getElementById('taskAiRegenerateFooter');
    var regenerateSummaryNode = document.getElementById('taskAiRegenerateSummary');
    var regenerateStatusNode = document.getElementById('taskAiRegenerateStatus');
    var regenerateUpdatedNode = document.getElementById('taskAiRegenerateUpdated');
    var regenerateBtn = document.getElementById('taskAiRegenerateBtn');
    var highRiskModal = document.getElementById('taskAiHighRiskModal');
    var highRiskActionsNode = document.getElementById('taskAiHighRiskActions');
    var highRiskConfirmBtn = document.getElementById('taskAiHighRiskConfirmBtn');
    var pendingSelectedActions = [];
    var latestPreview = null;
    var pendingRegenerateIntent = null;
    if (!card || !generateBtn) return;
    var aiClient = window.CRM.ai || null;
    var primaryButtons = [
      generateBtn,
      nextActionBtn,
      decomposeBtn,
      checklistBtn,
      improveDescriptionBtn,
      commentDraftBtn,
      qualityBtn,
      createMeetingBtn
    ];

    function openTaskLinkedCalendarModal() {
      var trigger = document.querySelector('.crm-task-calendar-action[data-open-modal="calendarEventModal"]')
        || document.querySelector('[data-open-modal="calendarEventModal"]');
      if (trigger && typeof trigger.click === 'function') {
        trigger.click();
        return true;
      }

      var modal = document.getElementById('calendarEventModal');
      if (modal && window.bootstrap && typeof window.bootstrap.Modal === 'function') {
        window.bootstrap.Modal.getOrCreateInstance(modal).show();
        return true;
      }

      return false;
    }

    function toAiUiError(error, fallbackMessage) {
      if (aiClient && typeof aiClient.toUiError === 'function') {
        return aiClient.toUiError(error, fallbackMessage);
      }
      var envelope = error && error.envelope ? error.envelope : null;
      return {
        code: String((envelope && envelope.code) || 'AI_REQUEST_FAILED'),
        message: String((envelope && envelope.message) || fallbackMessage || window.CRM.i18n.t('js.br1.ne_udalos_vypolnit_ai_zapros', 'Не удалось выполнить AI-запрос'))
      };
    }

    function toAiUiState(value, fallbackMessage) {
      if (aiClient && typeof aiClient.toUiState === 'function') {
        return aiClient.toUiState(value, fallbackMessage);
      }
      var code = '';
      if (typeof value === 'string') {
        code = String(value || '');
      } else if (value && typeof value === 'object' && typeof value.code === 'string') {
        code = String(value.code || '');
      } else if (value && value.envelope) {
        code = String(value.envelope.code || '');
      }
      if (code === 'AI_PROVIDER_NOT_CONFIGURED') return 'provider_missing';
      if (code === 'AI_RATE_LIMITED') return 'rate_limited';
      if (code === 'AI_DISABLED' || code === 'AI_INTENT_DISABLED' || code === 'AI_FEATURE_DISABLED') return 'disabled';
      if (code === 'AI_ROW_VERSION_CONFLICT') return 'conflict';
      return 'error';
    }

    function setTaskAiState(stateCode, message) {
      if (card && typeof card.setAttribute === 'function') {
        card.setAttribute('data-ai-state', String(stateCode || 'idle'));
      }
      if (stateNode) {
        stateNode.textContent = String(message || (window.CRM.i18n.t('js.br1.sostoyanie_2', 'Состояние: ') + String(stateCode || 'idle')));
      }
    }

    function setTaskAiHardDisabled(isDisabled) {
      primaryButtons.forEach(function (btn) {
        if (!btn) return;
        btn.dataset.hardDisabled = isDisabled ? '1' : '0';
        btn.disabled = Boolean(isDisabled);
      });
    }

    function applyTaskAiSoftState(aiError) {
      if (aiClient && typeof aiClient.applyAiSoftState === 'function') {
        aiClient.applyAiSoftState({
          aiError: aiError,
          controls: primaryButtons.concat([previewBtn, applyBtn, dismissBtn]),
          setState: setTaskAiState,
          fallbackMessage: window.CRM.i18n.t('js.br1.ai_deystvie_vremenno_nedostupno', 'AI-действие временно недоступно.')
        });
        return;
      }
      setTaskAiHardDisabled(true);
      setTaskAiState(toAiUiState(aiError), String((aiError && aiError.message) || window.CRM.i18n.t('js.br1.ai_deystvie_vremenno_nedostupno_2', 'AI-действие временно недоступно.')));
    }

    if (generateBtn.dataset.bound === '1') {
      renderTaskAiSuggestionCard(currentTaskAiSuggestion, null);
      return;
    }

    renderTaskAiSuggestionCard(currentTaskAiSuggestion, null);

    function ensureDrawerHandlers() {
      return {
        onApply: function (selectedActions) {
          var selected = Array.isArray(selectedActions) ? selectedActions : [];
          if (selected.length === 0) {
            notify(window.CRM.i18n.t('js.br1.vyberite_khotya_by_odno_deystvie_dlya_primeneniya', 'Выберите хотя бы одно действие для применения'), 'warning');
            return;
          }
          pendingSelectedActions = selected.slice();
          if (applyBtn) applyBtn.click();
        },
        onDismiss: function () {
          if (dismissBtn) dismissBtn.click();
        },
        onRefresh: function () {
          if (previewBtn) previewBtn.click();
        }
      };
    }

    function showHighRiskModal(actions) {
      if (!highRiskModal || !highRiskConfirmBtn || !window.bootstrap || typeof window.bootstrap.Modal !== 'function') {
        return Promise.resolve(window.confirm(window.CRM.i18n.t('js.br1.vy_vybrali_deystvie_s_povyshennym_riskom_prodolzhit_pri', 'Вы выбрали действие с повышенным риском. Продолжить применение?')));
      }
      var highRiskActions = actions.filter(function (a) { return a && a.high_risk; });
      if (highRiskActionsNode) {
        highRiskActionsNode.innerHTML = '<ul class="mb-0 ps-3">' + highRiskActions.map(function (a) {
          var label = a.label || a.field || a.type || window.CRM.i18n.t('js.br1.deystvie', 'действие');
          return '<li>' + escapeHtml(label) + '</li>';
        }).join('') + '</ul>';
      }
      var modalInstance = window.bootstrap.Modal.getOrCreateInstance(highRiskModal);
      return new Promise(function (resolve) {
        var settled = false;
        function done(value) {
          if (settled) return;
          settled = true;
          highRiskConfirmBtn.removeEventListener('click', onConfirm);
          highRiskModal.removeEventListener('hidden.bs.modal', onHidden);
          resolve(Boolean(value));
        }
        function onConfirm() { done(true); modalInstance.hide(); }
        function onHidden() { done(false); }
        highRiskModal.addEventListener('hidden.bs.modal', onHidden, { once: true });
        highRiskConfirmBtn.addEventListener('click', onConfirm);
        modalInstance.show();
      });
    }

    async function loadSuggestionPreview() {
      if (!currentTaskAiSuggestion || !currentTaskAiSuggestion.public_id) return null;
      if (aiClient && typeof aiClient.canPreviewSuggestion === 'function' && !aiClient.canPreviewSuggestion(currentTaskAiSuggestion)) {
        var blockedMessage = typeof aiClient.suggestionPreviewPolicyMessage === 'function'
          ? aiClient.suggestionPreviewPolicyMessage(currentTaskAiSuggestion)
          : window.CRM.i18n.t('js.br1.predprosmotr_vremenno_nedostupen_obnovite_ai_rezultat', 'Предпросмотр временно недоступен. Обновите AI-результат.');
        setTaskAiState('ready', blockedMessage);
        return null;
      }
      setTaskAiState('loading', window.CRM.i18n.t('js.br1.podgotavlivaem_preview_ai_predlozheniya', 'Подготавливаем preview AI-предложения...'));
      var envelope = aiClient && typeof aiClient.previewSuggestion === 'function'
        ? await aiClient.previewSuggestion(currentTaskAiSuggestion.public_id)
        : await window.CRM.api.request('api/v1/ai/suggestions/' + encodeURIComponent(currentTaskAiSuggestion.public_id) + '/preview-apply', {
          method: 'POST',
          headers: { 'X-Idempotency-Key': window.CRM.api.createIdempotencyKey('ai-suggestion-preview') }
        });
      latestPreview = envelope && envelope.data ? envelope.data.preview : null;
      renderTaskAiSuggestionCard(currentTaskAiSuggestion, latestPreview);
      return latestPreview;
    }

    async function requestTaskSuggestion(intentPath, payload, successMessage, options) {
      var opts = options && typeof options === 'object' ? options : {};
      if (!hasPermission('ai.use')) {
        return null;
      }
      var hasExisting = currentTaskAiSuggestion && ['applied', 'ready', 'draft'].indexOf(String(currentTaskAiSuggestion.status || '')) !== -1;
      if (hasExisting && regenerateModal && window.bootstrap && typeof window.bootstrap.Modal === 'function') {
        pendingRegenerateIntent = { intentPath: intentPath, payload: payload || {}, successMessage: successMessage, options: opts };
        if (regenerateSummaryNode) regenerateSummaryNode.textContent = String(currentTaskAiSuggestion.summary || '—');
        if (regenerateStatusNode) {
          var statusLabels = { draft: window.CRM.i18n.t('js.br1.chernovik', 'Черновик'), ready: window.CRM.i18n.t('js.br1.gotovo_5', 'Готово'), applied: window.CRM.i18n.t('js.br1.primeneno', 'Применено'), dismissed: window.CRM.i18n.t('js.br1.otkloneno', 'Отклонено'), error: window.CRM.i18n.t('js.br1.oshibka', 'Ошибка') };
          regenerateStatusNode.textContent = statusLabels[String(currentTaskAiSuggestion.status || '')] || String(currentTaskAiSuggestion.status || '—');
        }
        if (regenerateUpdatedNode) regenerateUpdatedNode.textContent = String(currentTaskAiSuggestion.updated_at || '—');
        window.bootstrap.Modal.getOrCreateInstance(regenerateModal).show();
        return currentTaskAiSuggestion;
      }
      if (hasExisting) {
        return doRegenerateTaskSuggestion(intentPath, payload, successMessage, opts);
      }
      return doRequestTaskSuggestion(intentPath, payload, successMessage, opts);
    }

    async function doRequestTaskSuggestion(intentPath, payload, successMessage, opts) {
      setTaskAiState('loading', window.CRM.i18n.t('js.br1.formiruem_ai_predlozhenie_po_zadache', 'Формируем AI-предложение по задаче...'));

      var envelope = aiClient && typeof aiClient.requestAi === 'function'
        ? await aiClient.requestAi('api/v1/ai/tasks/' + encodeURIComponent(taskId) + '/' + intentPath, payload || {})
        : await window.CRM.api.request('api/v1/ai/tasks/' + encodeURIComponent(taskId) + '/' + intentPath, {
          method: 'POST',
          headers: { 'X-Idempotency-Key': window.CRM.api.createIdempotencyKey('ai-task-' + intentPath) },
          body: payload || {}
        });

      var suggestion = envelope && envelope.data ? envelope.data.suggestion : null;
      currentTaskAiSuggestion = suggestion || null;
      latestPreview = null;
      pendingSelectedActions = [];
      renderTaskAiSuggestionCard(currentTaskAiSuggestion, null);

      if (currentTaskAiSuggestion && ['applied', 'ready', 'draft'].indexOf(String(currentTaskAiSuggestion.status || '')) !== -1) {
        if (regenerateModal && window.bootstrap && typeof window.bootstrap.Modal === 'function') {
          pendingRegenerateIntent = { intentPath: intentPath, payload: payload || {}, successMessage: successMessage, options: opts };
          if (regenerateSummaryNode) regenerateSummaryNode.textContent = String(currentTaskAiSuggestion.summary || '—');
          if (regenerateStatusNode) {
            var statusLabels = { draft: window.CRM.i18n.t('js.br1.chernovik_2', 'Черновик'), ready: window.CRM.i18n.t('js.br1.gotovo_6', 'Готово'), applied: window.CRM.i18n.t('js.br1.primeneno_2', 'Применено'), dismissed: window.CRM.i18n.t('js.br1.otkloneno_2', 'Отклонено'), error: window.CRM.i18n.t('js.br1.oshibka_2', 'Ошибка') };
            regenerateStatusNode.textContent = statusLabels[String(currentTaskAiSuggestion.status || '')] || String(currentTaskAiSuggestion.status || '—');
          }
          if (regenerateUpdatedNode) regenerateUpdatedNode.textContent = String(currentTaskAiSuggestion.updated_at || '—');
          window.bootstrap.Modal.getOrCreateInstance(regenerateModal).show();
        } else {
          return doRegenerateTaskSuggestion(intentPath, payload, successMessage, opts);
        }
        return currentTaskAiSuggestion;
      }

      if (currentTaskAiSuggestion && opts.autoApply) {
        try {
          await autoApplyDescriptionSuggestion();
        } catch (_) {
          // already shows its own notifications
        }
      } else if (currentTaskAiSuggestion && opts.autoPreview) {
        try {
          await autoApplyAiSuggestion();
        } catch (_) {
          // autoApplyAiSuggestion already shows its own notifications
        }
      } else if (currentTaskAiSuggestion && opts.showDrawer && aiClient && typeof aiClient.openSuggestionDrawer === 'function') {
        var preview = await loadSuggestionPreview();
        aiClient.openSuggestionDrawer(currentTaskAiSuggestion, preview, ensureDrawerHandlers());
      }
      return currentTaskAiSuggestion;
    }

    async function doRegenerateTaskSuggestion(intentPath, payload, successMessage, opts) {
      setTaskAiState('loading', window.CRM.i18n.t('js.br1.peregeneriruem_ai_predlozhenie', 'Перегенерируем AI-предложение...'));

      var requestPayload = Object.assign({}, payload || {}, { force_refresh: true });
      var envelope = aiClient && typeof aiClient.requestAi === 'function'
        ? await aiClient.requestAi('api/v1/ai/tasks/' + encodeURIComponent(taskId) + '/' + intentPath, requestPayload)
        : await window.CRM.api.request('api/v1/ai/tasks/' + encodeURIComponent(taskId) + '/' + intentPath, {
          method: 'POST',
          headers: { 'X-Idempotency-Key': window.CRM.api.createIdempotencyKey('ai-task-' + intentPath) },
          body: requestPayload
        });

      var suggestion = envelope && envelope.data ? envelope.data.suggestion : null;
      currentTaskAiSuggestion = suggestion || null;
      latestPreview = null;
      pendingSelectedActions = [];
      renderTaskAiSuggestionCard(currentTaskAiSuggestion, null);

      if (regenerateModalInstance && regenerateModal) {
        regenerateModalInstance.hide();
        regenerateModalInstance = null;
      }

      if (currentTaskAiSuggestion && opts.autoApply) {
        try {
          await autoApplyDescriptionSuggestion();
        } catch (_) {
          // already shows its own notifications
        }
      } else if (currentTaskAiSuggestion && opts.autoPreview) {
        try {
          await autoApplyAiSuggestion();
        } catch (_) {
          // autoApplyAiSuggestion already shows its own notifications
        }
      } else if (currentTaskAiSuggestion && opts.showDrawer && aiClient && typeof aiClient.openSuggestionDrawer === 'function') {
        var preview = await loadSuggestionPreview();
        aiClient.openSuggestionDrawer(currentTaskAiSuggestion, preview, ensureDrawerHandlers());
      }
      return currentTaskAiSuggestion;
    }

    async function autoApplyDescriptionSuggestion() {
      if (!currentTaskAiSuggestion || !currentTaskAiSuggestion.public_id) return;
      try {
        var previewEnvelope = aiClient && typeof aiClient.previewSuggestion === 'function'
          ? await aiClient.previewSuggestion(currentTaskAiSuggestion.public_id)
          : await window.CRM.api.request('api/v1/ai/suggestions/' + encodeURIComponent(currentTaskAiSuggestion.public_id) + '/preview-apply', {
            method: 'POST',
            headers: { 'X-Idempotency-Key': window.CRM.api.createIdempotencyKey('ai-suggestion-preview') }
          });
        latestPreview = previewEnvelope && previewEnvelope.data ? previewEnvelope.data.preview : null;
        renderTaskAiSuggestionCard(currentTaskAiSuggestion, latestPreview);

        var descChange = (Array.isArray(latestPreview && latestPreview.changes) ? latestPreview.changes : []).find(function (c) {
          return String(c && c.type || '') === 'update_task_description' || String(c && c.field || '') === 'task.description';
        });
        if (!descChange || !descChange.value) {
          setTaskAiState('ready', window.CRM.i18n.t('js.br1.ai_ne_predlozhil_izmeneniy_opisaniya', 'AI не предложил изменений описания.'));
          notify(window.CRM.i18n.t('js.br1.ai_ne_predlozhil_izmeneniy_opisaniya_2', 'AI не предложил изменений описания.'), 'warning');
          return;
        }

        var confirmed = await confirmDescriptionDiff(descChange.value);
        if (!confirmed) {
          setTaskAiState('ready', window.CRM.i18n.t('js.br1.primenenie_otmeneno', 'Применение отменено.'));
          notify(window.CRM.i18n.t('js.br1.primenenie_otmeneno_2', 'Применение отменено.'), 'warning');
          return;
        }

        setTaskAiState('loading', window.CRM.i18n.t('js.br1.primenyaem_uluchshenie_opisaniya', 'Применяем улучшение описания...'));
        var rowVersion = Number(currentTask && currentTask.row_version ? currentTask.row_version : 0);
        if (!rowVersion) {
          var reloadEnvelope = await window.CRM.api.request('api/v1/tasks/' + encodeURIComponent(taskId));
          currentTask = mergeTaskState(extractTaskPayload(reloadEnvelope));
          rowVersion = Number(currentTask && currentTask.row_version ? currentTask.row_version : 0);
        }
        var updateEnvelope = await window.CRM.api.request('api/v1/tasks/' + encodeURIComponent(taskId), {
          method: 'PATCH',
          body: { description: descChange.value, row_version: rowVersion }
        });
        currentTask = mergeTaskState(extractTaskPayload(updateEnvelope));

        var confirmEnvelope = aiClient && typeof aiClient.confirmSuggestion === 'function'
          ? await aiClient.confirmSuggestion(currentTaskAiSuggestion.public_id, {
            decision: 'applied',
            apply_target: 'update_task_description',
            apply_target_public_id: String(taskId || ''),
            row_version: Number(currentTask && currentTask.row_version ? currentTask.row_version : 0)
          })
          : await window.CRM.api.request('api/v1/ai/suggestions/' + encodeURIComponent(currentTaskAiSuggestion.public_id) + '/confirm', {
            method: 'POST',
            headers: { 'X-Idempotency-Key': window.CRM.api.createIdempotencyKey('ai-suggestion-confirm') },
            body: {
              decision: 'applied',
              apply_target: 'update_task_description',
              apply_target_public_id: String(taskId || ''),
              row_version: Number(currentTask && currentTask.row_version ? currentTask.row_version : 0)
            }
          });

        currentTaskAiSuggestion = confirmEnvelope && confirmEnvelope.data ? confirmEnvelope.data.suggestion : currentTaskAiSuggestion;
        latestPreview = null;
        pendingSelectedActions = [];
        renderTaskAiSuggestionCard(currentTaskAiSuggestion, null);
        setTaskAiState('applied', window.CRM.i18n.t('js.br1.ai_predlozhenie_primeneno', 'AI-предложение применено.'));
        if (aiClient && typeof aiClient.setDrawerState === 'function') {
          aiClient.setDrawerState('applied');
        }
        await loadTaskActivity(taskId);
        notify(window.CRM.i18n.t('js.br1.opisanie_zadachi_uluchsheno', 'Описание задачи улучшено.'));
      } catch (error) {
        var aiError = toAiUiError(error, window.CRM.i18n.t('js.br1.ne_udalos_uluchshit_opisanie', 'Не удалось улучшить описание'));
        setTaskAiState(toAiUiState(aiError), aiError.message || window.CRM.i18n.t('js.br1.ne_udalos_uluchshit_opisanie_2', 'Не удалось улучшить описание'));
        notify(aiError.message || window.CRM.i18n.t('js.br1.ne_udalos_uluchshit_opisanie_3', 'Не удалось улучшить описание'), 'error');
      }
    }

    async function autoApplyAiSuggestion() {
      if (!currentTaskAiSuggestion || !currentTaskAiSuggestion.public_id) return;
      try {
        var previewEnvelope;
        try {
          previewEnvelope = aiClient && typeof aiClient.previewSuggestion === 'function'
            ? await aiClient.previewSuggestion(currentTaskAiSuggestion.public_id)
            : await window.CRM.api.request('api/v1/ai/suggestions/' + encodeURIComponent(currentTaskAiSuggestion.public_id) + '/preview-apply', {
              method: 'POST',
              headers: { 'X-Idempotency-Key': window.CRM.api.createIdempotencyKey('ai-suggestion-preview') }
            });
        } catch (previewError) {
          var previewCode = previewError && previewError.code ? String(previewError.code) : '';
          var previewMsg = previewError && previewError.message ? String(previewError.message) : '';
          if (previewCode === 'AI_SUGGESTION_NOT_ACTIONABLE' || previewCode === 'AI_SUGGESTION_STALE' || previewMsg.indexOf(window.CRM.i18n.t('js.br1.ustarelo', 'устарело')) >= 0 || previewMsg.indexOf(window.CRM.i18n.t('js.br1.uzhe_primeneno', 'уже применено')) >= 0) {
            setTaskAiState('ready', window.CRM.i18n.t('js.br1.ai_predlozhenie_uzhe_primeneno', 'AI-предложение уже применено.'));
            notify(window.CRM.i18n.t('js.br1.ai_predlozhenie_uzhe_primeneno_nazhmite_knopku_eshchyo', 'AI-предложение уже применено. Нажмите кнопку ещё раз для перегенерации.'), 'warning');
            return;
          }
          throw previewError;
        }
        latestPreview = previewEnvelope && previewEnvelope.data ? previewEnvelope.data.preview : null;
        renderTaskAiSuggestionCard(currentTaskAiSuggestion, latestPreview);

        var selectedActions = Array.isArray(latestPreview && latestPreview.changes) ? latestPreview.changes.map(function (change) {
          return {
            type: String(change && change.type || ''),
            field: String(change && change.field || ''),
            label: String(change && change.label || ''),
            value: String(change && change.value || ''),
            high_risk: String(change && change.risk_level || '') === 'high',
            raw: change
          };
        }) : [];

        if (selectedActions.length === 0) {
          setTaskAiState('ready', window.CRM.i18n.t('js.br1.ai_predlozhenie_sformirovano_net_deystviy_dlya_primenen', 'AI-предложение сформировано. Нет действий для применения.'));
          notify(window.CRM.i18n.t('js.br1.ai_predlozhenie_sformirovano_net_deystviy_dlya_primenen_2', 'AI-предложение сформировано. Нет действий для применения.'), 'warning');
          return;
        }

        var hasHighRisk = selectedActions.some(function (action) {
          return Boolean(action && action.high_risk);
        });
        if (hasHighRisk) {
          var confirmed = await showHighRiskModal(selectedActions);
          if (!confirmed) {
            setTaskAiState('ready', window.CRM.i18n.t('js.br1.ai_predlozhenie_sformirovano_primenenie_otmeneno', 'AI-предложение сформировано. Применение отменено.'));
            notify(window.CRM.i18n.t('js.br1.primenenie_otmeneno_3', 'Применение отменено.'), 'warning');
            return;
          }
        }

        setTaskAiState('loading', window.CRM.i18n.t('js.br1.primenyaem_ai_predlozhenie', 'Применяем AI-предложение...'));
        var applyResult = await applySelectedActions(selectedActions);

        if (applyResult.appliedCount <= 0) {
          setTaskAiState('error', window.CRM.i18n.t('js.br1.ne_udalos_primenit_ai_predlozhenie', 'Не удалось применить AI-предложение.'));
          notify(window.CRM.i18n.t('js.br1.ne_udalos_primenit_ai_predlozhenie_2', 'Не удалось применить AI-предложение.'), 'error');
          return;
        }

        var isPartiallyApplied = applyResult.appliedCount < selectedActions.length || applyResult.invalidCount > 0;
        var confirmDecision = isPartiallyApplied ? 'partially_applied' : 'applied';

        var confirmEnvelope = aiClient && typeof aiClient.confirmSuggestion === 'function'
          ? await aiClient.confirmSuggestion(currentTaskAiSuggestion.public_id, {
            decision: confirmDecision,
            apply_target: applyResult.applyTarget || 'multiple',
            apply_target_public_id: String(taskId || ''),
            row_version: applyResult.rowVersionUsed || undefined,
            warnings: Array.isArray(applyResult.warnings) ? applyResult.warnings : [],
            applied_action_types: Array.isArray(applyResult.appliedActionTypes) ? applyResult.appliedActionTypes : [],
            skipped_action_types: Array.isArray(applyResult.skippedActionTypes) ? applyResult.skippedActionTypes : []
          })
          : await window.CRM.api.request('api/v1/ai/suggestions/' + encodeURIComponent(currentTaskAiSuggestion.public_id) + '/confirm', {
            method: 'POST',
            headers: { 'X-Idempotency-Key': window.CRM.api.createIdempotencyKey('ai-suggestion-confirm') },
            body: {
              decision: confirmDecision,
              apply_target: applyResult.applyTarget || 'multiple',
              apply_target_public_id: String(taskId || ''),
              row_version: applyResult.rowVersionUsed || undefined,
              warnings: Array.isArray(applyResult.warnings) ? applyResult.warnings : [],
              applied_action_types: Array.isArray(applyResult.appliedActionTypes) ? applyResult.appliedActionTypes : [],
              skipped_action_types: Array.isArray(applyResult.skippedActionTypes) ? applyResult.skippedActionTypes : []
            }
          });

        currentTaskAiSuggestion = confirmEnvelope && confirmEnvelope.data ? confirmEnvelope.data.suggestion : currentTaskAiSuggestion;
        latestPreview = null;
        pendingSelectedActions = [];
        renderTaskAiSuggestionCard(currentTaskAiSuggestion, latestPreview);
        setTaskAiState(
          isPartiallyApplied ? 'partially_applied' : 'applied',
          isPartiallyApplied ? window.CRM.i18n.t('js.br1.ai_predlozhenie_primeneno_chastichno', 'AI-предложение применено частично.') : window.CRM.i18n.t('js.br1.ai_predlozhenie_primeneno_2', 'AI-предложение применено.')
        );
        if (aiClient && typeof aiClient.setDrawerState === 'function') {
          aiClient.setDrawerState(isPartiallyApplied ? 'partially_applied' : 'applied');
        }
        if (applyResult.touchedSubtasks) {
          await loadSubtasks(taskId, Boolean(currentTaskPermissions.canWorkItems), Boolean(currentTaskPermissions.canEditIdentity));
        }
        if (applyResult.touchedChecklists) {
          await loadChecklists(taskId, Boolean(currentTaskPermissions.canWorkItems));
        }
        if (applyResult.touchedComments) {
          await loadTaskComments(taskId);
        }
        if (applyResult.touchedActivity || applyResult.touchedDescription) {
          await loadTaskActivity(taskId);
        }
        notify(window.CRM.i18n.t('js.br1.ai_predlozhenie_primeneno_3', 'AI-предложение применено: ') + String(applyResult.appliedCount) + window.CRM.i18n.t('js.br1.deystv', ' действ.'));
      } catch (error) {
        var aiError = toAiUiError(error, window.CRM.i18n.t('js.br1.ne_udalos_primenit_ai_predlozhenie_3', 'Не удалось применить AI-предложение'));
        setTaskAiState(toAiUiState(aiError), aiError.message || window.CRM.i18n.t('js.br1.ne_udalos_primenit_ai_predlozhenie_4', 'Не удалось применить AI-предложение'));
        notify(aiError.message || window.CRM.i18n.t('js.br1.ne_udalos_primenit_ai_predlozhenie_5', 'Не удалось применить AI-предложение'), 'error');
      }
    }

    function normalizeActionMeta(action) {
      if (!action || typeof action !== 'object') return {};
      var raw = action.raw && typeof action.raw === 'object' ? action.raw : {};
      var meta = raw.meta && typeof raw.meta === 'object' ? raw.meta : {};
      return meta;
    }

    async function confirmDescriptionDiff(newDescription) {
      if (!descriptionDiffModal || !descriptionDiffApplyBtn || !window.bootstrap || typeof window.bootstrap.Modal !== 'function') {
        return window.confirm(window.CRM.i18n.t('js.br1.primenit_uluchshennoe_opisanie_zadachi', 'Применить улучшенное описание задачи?'));
      }

      if (descriptionDiffOldNode) {
        descriptionDiffOldNode.textContent = String(currentTask && currentTask.description ? currentTask.description : window.CRM.i18n.t('js.br1.opisanie_otsutstvuet_2', 'Описание отсутствует'));
      }
      if (descriptionDiffNewNode) {
        descriptionDiffNewNode.textContent = String(newDescription || '').trim();
      }

      var modalInstance = window.bootstrap.Modal.getOrCreateInstance(descriptionDiffModal);
      return await new Promise(function (resolve) {
        var settled = false;
        function done(value) {
          if (settled) return;
          settled = true;
          descriptionDiffApplyBtn.removeEventListener('click', onApply);
          descriptionDiffModal.removeEventListener('hidden.bs.modal', onHidden);
          resolve(Boolean(value));
        }
        function onApply() {
          done(true);
          modalInstance.hide();
        }
        function onHidden() {
          done(false);
        }
        descriptionDiffApplyBtn.addEventListener('click', onApply);
        descriptionDiffModal.addEventListener('hidden.bs.modal', onHidden, { once: true });
        modalInstance.show();
      });
    }

    async function applySelectedActions(actions) {
      var selected = Array.isArray(actions) ? actions : [];
      if (selected.length === 0) {
        return {
          appliedCount: 0,
          invalidCount: 0,
          warnings: [],
          appliedActionTypes: [],
          skippedActionTypes: [],
          applyTarget: '',
          rowVersionUsed: 0,
          touchedComments: false,
          touchedSubtasks: false,
          touchedChecklists: false,
          touchedActivity: false,
          touchedDescription: false,
        };
      }

      var createdChecklistMap = {};
      var applyTargets = {};
      var touchedComments = false;
      var touchedSubtasks = false;
      var touchedChecklists = false;
      var touchedActivity = false;
      var touchedDescription = false;
      var appliedCount = 0;
      var invalidCount = 0;
      var warnings = [];
      var appliedActionTypes = [];
      var skippedActionTypes = [];
      var rowVersionUsed = Number(currentTask && currentTask.row_version ? currentTask.row_version : 0);

      for (var index = 0; index < selected.length; index += 1) {
        var action = selected[index] || {};
        var actionType = String(action.type || '').trim();
        var actionField = String(action.field || '').trim();
        var actionValue = String(action.value || '').trim();
        var meta = normalizeActionMeta(action);

        if (!actionType && !actionField) continue;

        if (actionType === 'comment_draft' || actionField === 'task_comment_draft.body' || actionField === 'task_comment.body') {
          if (!actionValue) continue;
          await window.CRM.api.request('api/v1/tasks/' + encodeURIComponent(taskId) + '/comment-draft', {
            method: 'POST',
            body: { body: actionValue }
          });
          var textArea = document.querySelector('#commentForm [name="comment_text"]');
          if (textArea) textArea.value = actionValue;
          touchedComments = true;
          touchedActivity = true;
          applyTargets['/api/v1/tasks/{public_id}/comment-draft'] = true;
          appliedCount += 1;
          appliedActionTypes.push(actionType || actionField || 'create_comment_draft');
          continue;
        }

        if (actionType === 'create_subtask' || actionType === 'create_follow_up_task' || actionField === 'subtask.title') {
          if (!actionValue) continue;
          await window.CRM.api.request('api/v1/tasks/' + encodeURIComponent(taskId) + '/subtasks', {
            method: 'POST',
            headers: {
              'X-Idempotency-Key': window.CRM.api.createIdempotencyKey('web-subtask-intent')
            },
            body: {
              title: actionValue,
              description: String(meta.description || ''),
              status: 'new',
              priority: 'normal'
            }
          });
          touchedSubtasks = true;
          touchedActivity = true;
          applyTargets['/api/v1/tasks/{public_id}/subtasks'] = true;
          appliedCount += 1;
          appliedActionTypes.push(actionType || actionField || 'create_subtask');
          continue;
        }

        if (actionType === 'create_checklist' || actionField === 'checklist.title') {
          var checklistTitle = actionValue || String(meta.checklist_title || '').trim();
          if (!checklistTitle) {
            continue;
          }
          var createChecklistEnvelope = await window.CRM.api.request('api/v1/tasks/' + encodeURIComponent(taskId) + '/checklists', {
            method: 'POST',
            body: { title: checklistTitle }
          });
          var createdChecklist = createChecklistEnvelope && createChecklistEnvelope.data
            ? createChecklistEnvelope.data.checklist
            : null;
          if (createdChecklist && createdChecklist.public_id) {
            createdChecklistMap[checklistTitle] = String(createdChecklist.public_id);
          }
          touchedChecklists = true;
          touchedActivity = true;
          applyTargets['/api/v1/tasks/{public_id}/checklists'] = true;
          appliedCount += 1;
          appliedActionTypes.push(actionType || actionField || 'create_checklist');
          continue;
        }

        if (actionType === 'create_checklist_item' || actionField === 'checklist_item.title') {
          if (!actionValue) continue;
          var ownerChecklistTitle = String(meta.checklist_title || 'AI checklist').trim();
          if (!ownerChecklistTitle) {
            continue;
          }
          var ownerChecklistId = String(meta.checklist_public_id || createdChecklistMap[ownerChecklistTitle] || '');
          if (!ownerChecklistId) {
            var ownerChecklistEnvelope = await window.CRM.api.request('api/v1/tasks/' + encodeURIComponent(taskId) + '/checklists', {
              method: 'POST',
              body: { title: ownerChecklistTitle }
            });
            var ownerChecklist = ownerChecklistEnvelope && ownerChecklistEnvelope.data
              ? ownerChecklistEnvelope.data.checklist
              : null;
            ownerChecklistId = String(ownerChecklist && ownerChecklist.public_id ? ownerChecklist.public_id : '');
            if (ownerChecklistId) {
              createdChecklistMap[ownerChecklistTitle] = ownerChecklistId;
              applyTargets['/api/v1/tasks/{public_id}/checklists'] = true;
            }
          }
          if (!ownerChecklistId) continue;
          await window.CRM.api.request('api/v1/checklists/' + encodeURIComponent(ownerChecklistId) + '/items', {
            method: 'POST',
            body: { title: actionValue }
          });
          touchedChecklists = true;
          touchedActivity = true;
          applyTargets['/api/v1/checklists/{public_id}/items'] = true;
          appliedCount += 1;
          appliedActionTypes.push(actionType || actionField || 'create_checklist_item');
          continue;
        }

        if (actionType === 'update_task' || actionField === 'task.description') {
          if (!actionValue) continue;
          if (!rowVersionUsed) {
            var reloadEnvelope = await window.CRM.api.request('api/v1/tasks/' + encodeURIComponent(taskId));
            currentTask = mergeTaskState(extractTaskPayload(reloadEnvelope));
            rowVersionUsed = Number(currentTask && currentTask.row_version ? currentTask.row_version : 0);
          }
          if (!rowVersionUsed) {
            throw {
              envelope: {
                code: 'AI_ROW_VERSION_CONFLICT',
                message: window.CRM.i18n.t('js.br1.dlya_izmeneniya_opisaniya_trebuetsya_aktualnaya_versiya', 'Для изменения описания требуется актуальная версия задачи.')
              }
            };
          }
          var confirmed = await confirmDescriptionDiff(actionValue);
          if (!confirmed) {
            continue;
          }
          var updateEnvelope = await window.CRM.api.request('api/v1/tasks/' + encodeURIComponent(taskId), {
            method: 'PATCH',
            body: {
              description: actionValue,
              row_version: rowVersionUsed
            }
          });
          currentTask = mergeTaskState(extractTaskPayload(updateEnvelope));
          rowVersionUsed = Number(currentTask && currentTask.row_version ? currentTask.row_version : rowVersionUsed);
          renderTaskDescription(currentTask && currentTask.description ? currentTask.description : '');
          touchedDescription = true;
          touchedActivity = true;
          applyTargets['/api/v1/tasks/{public_id}'] = true;
          appliedCount += 1;
          appliedActionTypes.push(actionType || actionField || 'update_task');
          continue;
        }

        if (
          actionType === 'create_meeting'
          || actionType === 'create_calendar_event'
          || actionType === 'schedule_meeting'
          || actionField === 'calendar_event.title'
          || actionField === 'meeting.title'
        ) {
          if (!openTaskLinkedCalendarModal()) {
            throw {
              envelope: {
                code: 'AI_CALENDAR_MODAL_NOT_AVAILABLE',
                message: window.CRM.i18n.t('js.br1.ne_udalos_otkryt_formu_vstrechi_obnovite_stranitsu_i_po', 'Не удалось открыть форму встречи. Обновите страницу и повторите.')
              }
            };
          }
          applyTargets['/api/v1/calendar/events'] = true;
          appliedCount += 1;
          appliedActionTypes.push(actionType || actionField || 'create_calendar_event');
          continue;
        }

        if (actionType || actionField || actionValue) {
          invalidCount += 1;
          skippedActionTypes.push(actionType || actionField || 'unknown_action');
          warnings.push(window.CRM.i18n.t('js.br1.nevalidnoe_ili_nepodderzhivaemoe_ai_deystvie_propushche', 'Невалидное или неподдерживаемое AI-действие пропущено: ') + (actionType || actionField || 'unknown_action'));
        }
      }

      var targetList = Object.keys(applyTargets);
      var applyTarget = '';
      if (targetList.length === 1) {
        applyTarget = targetList[0];
      } else if (targetList.length > 1) {
        applyTarget = 'multiple';
      }

      return {
        appliedCount: appliedCount,
        invalidCount: invalidCount,
        warnings: warnings,
        appliedActionTypes: Array.from(new Set(appliedActionTypes)),
        skippedActionTypes: Array.from(new Set(skippedActionTypes)),
        applyTarget: applyTarget,
        rowVersionUsed: rowVersionUsed,
        touchedComments: touchedComments,
        touchedSubtasks: touchedSubtasks,
        touchedChecklists: touchedChecklists,
        touchedActivity: touchedActivity,
        touchedDescription: touchedDescription,
      };
    }

    function bindIntentButton(button, intentPath, successMessage, fallbackMessage, payloadFactory, options) {
      if (aiClient && typeof aiClient.bindAiActionButton === 'function') {
        aiClient.bindAiActionButton(button, {
          canRun: function () { return hasPermission('ai.use'); },
          run: async function () {
            var payload = typeof payloadFactory === 'function' ? payloadFactory() : {};
            await requestTaskSuggestion(intentPath, payload || {}, successMessage, options);
          },
          successMessage: successMessage,
          fallbackMessage: fallbackMessage,
          onError: function (aiError, originalError) {
            applyTaskAiSoftState(aiError);
            if (aiClient && typeof aiClient.renderAiError === 'function') {
              aiClient.renderAiError(originalError, fallbackMessage);
            }
            notify(aiError.message || fallbackMessage, 'error');
          }
        });
        return;
      }
      if (!button || button.dataset.bound === '1') return;
      button.addEventListener('click', async function () {
        if (!hasPermission('ai.use')) return;
        button.disabled = true;
        try {
          var payload = typeof payloadFactory === 'function' ? payloadFactory() : {};
          await requestTaskSuggestion(intentPath, payload || {}, successMessage, options);
          if (successMessage) notify(successMessage);
        } catch (error) {
          var aiError = toAiUiError(error, fallbackMessage);
          applyTaskAiSoftState(aiError);
          notify(aiError.message || fallbackMessage, 'error');
        } finally {
          button.disabled = button.dataset.hardDisabled === '1';
        }
      });
      button.dataset.bound = '1';
    }

    bindIntentButton(generateBtn, 'summary', window.CRM.i18n.t('js.br1.ai_svodka_sformirovana', 'AI-сводка сформирована'), window.CRM.i18n.t('js.br1.ne_udalos_sformirovat_ai_svodku', 'Не удалось сформировать AI-сводку'), function () {
      return { prompt: window.CRM.i18n.t('js.br1.sdelay_kratkuyu_read_only_svodku_po_zadache', 'Сделай краткую read-only сводку по задаче.') };
    }, { showDrawer: true });
    bindIntentButton(nextActionBtn, 'next-action', window.CRM.i18n.t('js.br1.ai_sleduyushchiy_shag_sformirovan', 'AI-следующий шаг сформирован'), window.CRM.i18n.t('js.br1.ne_udalos_sformirovat_sleduyushchiy_shag', 'Не удалось сформировать следующий шаг'), function () {
      return {};
    }, { showDrawer: true });
    bindIntentButton(decomposeBtn, 'decompose', window.CRM.i18n.t('js.br1.ai_predlozhenie_podzadach_sformirovano', 'AI-предложение подзадач сформировано'), window.CRM.i18n.t('js.br1.ne_udalos_sformirovat_predlozhenie_podzadach', 'Не удалось сформировать предложение подзадач'), function () {
      return {};
    }, { showDrawer: true });
    bindIntentButton(checklistBtn, 'checklist', window.CRM.i18n.t('js.br1.ai_predlozhenie_cheklista_sformirovano', 'AI-предложение чеклиста сформировано'), window.CRM.i18n.t('js.br1.ne_udalos_sformirovat_ai_cheklist', 'Не удалось сформировать AI-чеклист'), function () {
      return {};
    }, { showDrawer: true });
    bindIntentButton(improveDescriptionBtn, 'summary', window.CRM.i18n.t('js.br1.ai_predlozhenie_uluchshennogo_opisaniya_sformirovano', 'AI-предложение улучшенного описания сформировано'), window.CRM.i18n.t('js.br1.ne_udalos_uluchshit_opisanie_4', 'Не удалось улучшить описание'), function () {
      return {
        prompt: window.CRM.i18n.t('js.br1.sfokusiruysya_na_uluchshenii_opisaniya_zadachi_verni_re', 'Сфокусируйся на улучшении описания задачи. Верни результат строго в structured JSON по системной схеме task_summary с полями improved_description и suggested_actions(update_task_description).')
      };
    }, { autoApply: true });
    bindIntentButton(commentDraftBtn, 'comment-draft', window.CRM.i18n.t('js.br1.ai_chernovik_kommentariya_sformirovan', 'AI-черновик комментария сформирован'), window.CRM.i18n.t('js.br1.ne_udalos_sformirovat_ai_chernovik_kommentariya', 'Не удалось сформировать AI-черновик комментария'), function () {
      return {};
    }, { showDrawer: true });
    bindIntentButton(qualityBtn, 'quality', window.CRM.i18n.t('js.br1.ai_proverka_zadachi_sformirovana', 'AI-проверка задачи сформирована'), window.CRM.i18n.t('js.br1.ne_udalos_vypolnit_ai_proverku_zadachi', 'Не удалось выполнить AI-проверку задачи'), function () {
      return {};
    }, { showDrawer: true });

    if (createMeetingBtn && createMeetingBtn.dataset.bound !== '1') {
      createMeetingBtn.addEventListener('click', function () {
        if (!openTaskLinkedCalendarModal()) {
          notify(window.CRM.i18n.t('js.br1.ne_udalos_otkryt_formu_vstrechi_obnovite_stranitsu_i_po_2', 'Не удалось открыть форму встречи. Обновите страницу и повторите.'), 'error');
          return;
        }
        notify(window.CRM.i18n.t('js.br1.otkryta_forma_vstrechi_proverte_detali_i_sokhranite_sob', 'Открыта форма встречи. Проверьте детали и сохраните событие вручную.'));
      });
      createMeetingBtn.dataset.bound = '1';
    }

    if (previewBtn) {
      previewBtn.addEventListener('click', async function () {
        if (!currentTaskAiSuggestion || !currentTaskAiSuggestion.public_id) {
          notify(window.CRM.i18n.t('js.br1.snachala_sformiruyte_ai_svodku', 'Сначала сформируйте AI-сводку'), 'warning');
          return;
        }
        if (aiClient && typeof aiClient.canPreviewSuggestion === 'function' && !aiClient.canPreviewSuggestion(currentTaskAiSuggestion)) {
          var blockedMessage = typeof aiClient.suggestionPreviewPolicyMessage === 'function'
            ? aiClient.suggestionPreviewPolicyMessage(currentTaskAiSuggestion)
            : window.CRM.i18n.t('js.br1.predprosmotr_vremenno_nedostupen_obnovite_ai_rezultat_2', 'Предпросмотр временно недоступен. Обновите AI-результат.');
          setTaskAiState('ready', blockedMessage);
          if (aiClient && typeof aiClient.openSuggestionDrawer === 'function') {
            aiClient.openSuggestionDrawer(currentTaskAiSuggestion, null, ensureDrawerHandlers());
          }
          notify(blockedMessage, 'warning');
          return;
        }
        previewBtn.disabled = true;
        try {
          var preview = await loadSuggestionPreview();
          if (aiClient && typeof aiClient.openSuggestionDrawer === 'function') {
            aiClient.openSuggestionDrawer(currentTaskAiSuggestion, preview, ensureDrawerHandlers());
          }
          notify(window.CRM.i18n.t('js.br1.predprosmotr_gotov_izmeneniya_primenyayutsya_tolko_vruc', 'Предпросмотр готов. Изменения применяются только вручную.'));
        } catch (error) {
          var aiError = toAiUiError(error, window.CRM.i18n.t('js.br1.ne_udalos_postroit_predprosmotr', 'Не удалось построить предпросмотр'));
          setTaskAiState(toAiUiState(aiError), aiError.message || window.CRM.i18n.t('js.br1.ne_udalos_postroit_predprosmotr_2', 'Не удалось построить предпросмотр'));
          if (aiClient && typeof aiClient.renderAiError === 'function') {
            aiClient.renderAiError(error, window.CRM.i18n.t('js.br1.ne_udalos_postroit_predprosmotr_3', 'Не удалось построить предпросмотр'));
          }
          notify(aiError.message || window.CRM.i18n.t('js.br1.ne_udalos_postroit_predprosmotr_4', 'Не удалось построить предпросмотр'), 'error');
        } finally {
          previewBtn.disabled = false;
        }
      });
    }

    if (dismissBtn) {
      dismissBtn.addEventListener('click', async function () {
        if (!currentTaskAiSuggestion || !currentTaskAiSuggestion.public_id) {
          notify(window.CRM.i18n.t('js.br1.svodka_ne_vybrana', 'Сводка не выбрана'), 'warning');
          return;
        }
        dismissBtn.disabled = true;
        setTaskAiState('loading', window.CRM.i18n.t('js.br1.otklonyaem_ai_predlozhenie', 'Отклоняем AI-предложение...'));
        try {
          var envelope = aiClient && typeof aiClient.dismissSuggestion === 'function'
            ? await aiClient.dismissSuggestion(currentTaskAiSuggestion.public_id)
            : await window.CRM.api.request('api/v1/ai/suggestions/' + encodeURIComponent(currentTaskAiSuggestion.public_id) + '/dismiss', {
              method: 'POST',
              headers: { 'X-Idempotency-Key': window.CRM.api.createIdempotencyKey('ai-suggestion-dismiss') }
            });
          currentTaskAiSuggestion = envelope && envelope.data ? envelope.data.suggestion : currentTaskAiSuggestion;
          renderTaskAiSuggestionCard(currentTaskAiSuggestion, null);
          setTaskAiState('dismissed', window.CRM.i18n.t('js.br1.ai_predlozhenie_skryto', 'AI-предложение скрыто.'));
          if (aiClient && typeof aiClient.setDrawerState === 'function') {
            aiClient.setDrawerState('dismissed');
          }
          if (aiClient && typeof aiClient.closeSuggestionDrawer === 'function') {
            aiClient.closeSuggestionDrawer();
          }
          notify(window.CRM.i18n.t('js.br1.ai_predlozhenie_skryto_2', 'AI-предложение скрыто'));
        } catch (error) {
          var aiError = toAiUiError(error, window.CRM.i18n.t('js.br1.ne_udalos_skryt_ai_predlozhenie', 'Не удалось скрыть AI-предложение'));
          setTaskAiState(toAiUiState(aiError), aiError.message || window.CRM.i18n.t('js.br1.ne_udalos_skryt_ai_predlozhenie_2', 'Не удалось скрыть AI-предложение'));
          if (aiClient && typeof aiClient.renderAiError === 'function') {
            aiClient.renderAiError(error, window.CRM.i18n.t('js.br1.ne_udalos_skryt_ai_predlozhenie_3', 'Не удалось скрыть AI-предложение'));
          }
          if (aiClient && typeof aiClient.closeSuggestionDrawer === 'function') {
            aiClient.closeSuggestionDrawer();
          }
          notify(aiError.message || window.CRM.i18n.t('js.br1.ne_udalos_skryt_ai_predlozhenie_4', 'Не удалось скрыть AI-предложение'), 'error');
        } finally {
          dismissBtn.disabled = false;
        }
      });
    }

    if (applyBtn) {
      applyBtn.addEventListener('click', async function () {
        if (!currentTaskAiSuggestion || !currentTaskAiSuggestion.public_id) {
          notify(window.CRM.i18n.t('js.br1.snachala_sformiruyte_ai_svodku_2', 'Сначала сформируйте AI-сводку'), 'warning');
          return;
        }
        if (String(currentTaskAiSuggestion.status || '') === 'applied') {
          notify(window.CRM.i18n.t('js.br1.predlozhenie_uzhe_primeneno', 'Предложение уже применено'), 'warning');
          return;
        }

        applyBtn.disabled = true;
        setTaskAiState('loading', window.CRM.i18n.t('js.br1.primenyaem_vybrannye_ai_deystviya', 'Применяем выбранные AI-действия...'));
        try {
          if (!latestPreview) {
            await loadSuggestionPreview();
          }

          var selectedActions = Array.isArray(pendingSelectedActions) && pendingSelectedActions.length > 0
            ? pendingSelectedActions.slice()
            : (Array.isArray(latestPreview && latestPreview.changes) ? (latestPreview.changes.map(function (change) {
              return {
                type: String(change && change.type || ''),
                field: String(change && change.field || ''),
                label: String(change && change.label || ''),
                value: String(change && change.value || ''),
                high_risk: String(change && change.risk_level || '') === 'high',
                raw: change
              };
            })) : []);
          if (selectedActions.length === 0) {
            notify(window.CRM.i18n.t('js.br1.dlya_etogo_predlozheniya_net_deystviy_primeneniya_rezhi', 'Для этого предложения нет действий применения. Режим read-only.'), 'warning');
            return;
          }

          var hasHighRisk = selectedActions.some(function (action) {
            return Boolean(action && action.high_risk);
          });
          if (hasHighRisk) {
            var confirmed = await showHighRiskModal(selectedActions);
            if (!confirmed) return;
          }

          var applyResult = await applySelectedActions(selectedActions);
          if (applyResult.appliedCount <= 0) {
            if (applyResult.invalidCount > 0) {
              var failedEnvelope = aiClient && typeof aiClient.confirmSuggestion === 'function'
                ? await aiClient.confirmSuggestion(currentTaskAiSuggestion.public_id, {
                  decision: 'failed',
                  apply_target: 'invalid_action',
                  apply_target_public_id: String(taskId || ''),
                  warnings: Array.isArray(applyResult.warnings) ? applyResult.warnings : []
                })
                : await window.CRM.api.request('api/v1/ai/suggestions/' + encodeURIComponent(currentTaskAiSuggestion.public_id) + '/confirm', {
                  method: 'POST',
                  headers: { 'X-Idempotency-Key': window.CRM.api.createIdempotencyKey('ai-suggestion-confirm-failed') },
                  body: {
                    decision: 'failed',
                    apply_target: 'invalid_action',
                    apply_target_public_id: String(taskId || ''),
                    warnings: Array.isArray(applyResult.warnings) ? applyResult.warnings : []
                  }
                });
              currentTaskAiSuggestion = failedEnvelope && failedEnvelope.data ? failedEnvelope.data.suggestion : currentTaskAiSuggestion;
              renderTaskAiSuggestionCard(currentTaskAiSuggestion, latestPreview);
              setTaskAiState('error', window.CRM.i18n.t('js.br1.ai_deystviya_ne_primeneny_obnaruzheny_nevalidnye_punkty', 'AI-действия не применены: обнаружены невалидные пункты.'));
              notify(window.CRM.i18n.t('js.br1.ai_deystviya_ne_primeneny_obnaruzheny_nevalidnye_punkty_2', 'AI-действия не применены: обнаружены невалидные пункты.'), 'warning');
              return;
            }
            notify(window.CRM.i18n.t('js.br1.ne_vybrano_ni_odnogo_primenimogo_deystviya', 'Не выбрано ни одного применимого действия'), 'warning');
            return;
          }

          var totalPreviewActions = Array.isArray(latestPreview && latestPreview.changes) ? latestPreview.changes.length : selectedActions.length;
          var isPartiallyApplied = applyResult.appliedCount < totalPreviewActions || applyResult.invalidCount > 0;
          var confirmDecision = isPartiallyApplied ? 'partially_applied' : 'applied';

          var confirmEnvelope = aiClient && typeof aiClient.confirmSuggestion === 'function'
            ? await aiClient.confirmSuggestion(currentTaskAiSuggestion.public_id, {
              decision: confirmDecision,
              apply_target: applyResult.applyTarget || 'multiple',
              apply_target_public_id: String(taskId || ''),
              row_version: applyResult.rowVersionUsed || undefined,
              warnings: Array.isArray(applyResult.warnings) ? applyResult.warnings : [],
              applied_action_types: Array.isArray(applyResult.appliedActionTypes) ? applyResult.appliedActionTypes : [],
              skipped_action_types: Array.isArray(applyResult.skippedActionTypes) ? applyResult.skippedActionTypes : []
            })
            : await window.CRM.api.request('api/v1/ai/suggestions/' + encodeURIComponent(currentTaskAiSuggestion.public_id) + '/confirm', {
              method: 'POST',
              headers: { 'X-Idempotency-Key': window.CRM.api.createIdempotencyKey('ai-suggestion-confirm') },
              body: {
                decision: confirmDecision,
                apply_target: applyResult.applyTarget || 'multiple',
                apply_target_public_id: String(taskId || ''),
                row_version: applyResult.rowVersionUsed || undefined,
                warnings: Array.isArray(applyResult.warnings) ? applyResult.warnings : [],
                applied_action_types: Array.isArray(applyResult.appliedActionTypes) ? applyResult.appliedActionTypes : [],
                skipped_action_types: Array.isArray(applyResult.skippedActionTypes) ? applyResult.skippedActionTypes : []
              }
            });

          currentTaskAiSuggestion = confirmEnvelope && confirmEnvelope.data ? confirmEnvelope.data.suggestion : currentTaskAiSuggestion;
          latestPreview = null;
          pendingSelectedActions = [];
          renderTaskAiSuggestionCard(currentTaskAiSuggestion, latestPreview);
          setTaskAiState(
            isPartiallyApplied ? 'partially_applied' : 'applied',
            isPartiallyApplied
              ? window.CRM.i18n.t('js.br1.ai_predlozhenie_primeneno_chastichno_2', 'AI-предложение применено частично.')
              : window.CRM.i18n.t('js.br1.ai_predlozhenie_primeneno_4', 'AI-предложение применено.')
          );
          if (aiClient && typeof aiClient.setDrawerState === 'function') {
            aiClient.setDrawerState(isPartiallyApplied ? 'partially_applied' : 'applied');
          }
          if (aiClient && typeof aiClient.closeSuggestionDrawer === 'function') {
            aiClient.closeSuggestionDrawer();
          }
          if (applyResult.touchedSubtasks) {
            await loadSubtasks(taskId, Boolean(currentTaskPermissions.canWorkItems), Boolean(currentTaskPermissions.canEditIdentity));
          }
          if (applyResult.touchedChecklists) {
            await loadChecklists(taskId, Boolean(currentTaskPermissions.canWorkItems));
          }
          if (applyResult.touchedComments) {
            await loadTaskComments(taskId);
          }
          if (applyResult.touchedActivity || applyResult.touchedDescription) {
    await loadTaskActivity(taskId);
          }
          notify(window.CRM.i18n.t('js.br1.ai_predlozhenie_primeneno_5', 'AI-предложение применено: ') + String(applyResult.appliedCount) + window.CRM.i18n.t('js.br1.deystv_2', ' действ.'));
        } catch (error) {
          var aiError = toAiUiError(error, window.CRM.i18n.t('js.br1.ne_udalos_primenit_ai_svodku', 'Не удалось применить AI-сводку'));
          setTaskAiState(toAiUiState(aiError), aiError.message || window.CRM.i18n.t('js.br1.ne_udalos_primenit_ai_svodku_2', 'Не удалось применить AI-сводку'));
          pendingSelectedActions = [];
          if (aiClient && typeof aiClient.renderAiError === 'function') {
            aiClient.renderAiError(error, window.CRM.i18n.t('js.br1.ne_udalos_primenit_ai_svodku_3', 'Не удалось применить AI-сводку'));
          }
          if (aiClient && typeof aiClient.closeSuggestionDrawer === 'function') {
            aiClient.closeSuggestionDrawer();
          }
          notify(aiError.message || window.CRM.i18n.t('js.br1.ne_udalos_primenit_ai_svodku_4', 'Не удалось применить AI-сводку'), 'error');
        } finally {
          applyBtn.disabled = false;
        }
      });
    }

    if (regenerateModal && regenerateBtn && window.bootstrap && typeof window.bootstrap.Modal === 'function') {
      var regenerateModalInstance = null;
      regenerateModal.addEventListener('show.bs.modal', function () {
        regenerateModalInstance = window.bootstrap.Modal.getOrCreateInstance(regenerateModal);
        if (regenerateInfo) regenerateInfo.classList.remove('d-none');
        if (regenerateLoading) regenerateLoading.classList.add('d-none');
        if (regenerateFooter) regenerateFooter.classList.remove('d-none');
        if (regenerateModalTitle) regenerateModalTitle.textContent = window.CRM.i18n.t('js.br1.ai_predlozhenie_uzhe_sushchestvuet', 'AI-предложение уже существует');
        if (regenerateBtn) {
          regenerateBtn.disabled = false;
          regenerateBtn.innerHTML = window.CRM.i18n.t('js.br1.peregenerirovat', 'Перегенерировать');
        }
      });
      regenerateBtn.addEventListener('click', function () {
        if (!pendingRegenerateIntent) return;
        var intent = pendingRegenerateIntent;
        pendingRegenerateIntent = null;
        if (regenerateInfo) regenerateInfo.classList.add('d-none');
        if (regenerateLoading) regenerateLoading.classList.remove('d-none');
        if (regenerateLoadingText) regenerateLoadingText.textContent = window.CRM.i18n.t('js.br1.peregeneriruem_ai_predlozhenie_2', 'Перегенерируем AI-предложение...');
        if (regenerateFooter) regenerateFooter.classList.add('d-none');
        if (regenerateModalTitle) regenerateModalTitle.textContent = window.CRM.i18n.t('js.br1.peregeneratsiya_ai', 'Перегенерация AI');
        if (regenerateBtn) {
          regenerateBtn.disabled = true;
          regenerateBtn.innerHTML = window.CRM.i18n.t('js.br1.span_class_spinner_border_spinner_border_sm_me_1_span_p', '<span class="spinner-border spinner-border-sm me-1"></span>Перегенерация...');
        }
        doRegenerateTaskSuggestion(intent.intentPath, intent.payload, intent.successMessage, intent.options).then(function () {
          if (regenerateModalInstance) {
            regenerateModalInstance.hide();
          }
        }).catch(function () {
          if (regenerateInfo) regenerateInfo.classList.remove('d-none');
          if (regenerateLoading) regenerateLoading.classList.add('d-none');
          if (regenerateFooter) regenerateFooter.classList.remove('d-none');
          if (regenerateModalTitle) regenerateModalTitle.textContent = window.CRM.i18n.t('js.br1.ai_predlozhenie_uzhe_sushchestvuet_2', 'AI-предложение уже существует');
          if (regenerateBtn) {
            regenerateBtn.disabled = false;
            regenerateBtn.innerHTML = window.CRM.i18n.t('js.br1.peregenerirovat_2', 'Перегенерировать');
          }
        });
      });
    }

    generateBtn.dataset.bound = '1';
  }

  // --- Time rounding ---
  var _timeRoundingMinutes = null;
  var _timeRoundingLoaded = false;

  async function loadTimeRoundingSetting() {
    if (_timeRoundingLoaded) return _timeRoundingMinutes || 0;
    // Public whitelist endpoint: available to external executors too (the
    // full /api/v1/settings list is admin-only and contains finance.* keys).
    try {
      var env = await window.CRM.api.request('api/v1/settings/public', { query: { scope: 'system' } });
      var items = window.CRM.api.items(env);
      var found = items.find(function (s) { return String(s.name) === 'time_rounding_minutes'; });
      _timeRoundingMinutes = Number((found && found.value) || 0);
    } catch (e) {
      _timeRoundingMinutes = 0;
    }
    _timeRoundingLoaded = true;
    return _timeRoundingMinutes || 0;
  }

  /** Apply time rounding: round up to the nearest N-minute boundary.
   *  If rounding is 0 or not set, returns the original minutes unchanged. */
  function applyTimeRounding(minutes) {
    if (!_timeRoundingLoaded || !_timeRoundingMinutes || _timeRoundingMinutes <= 0) return minutes;
    var n = Math.floor(_timeRoundingMinutes);
    if (minutes <= 0) return n;
    return Math.ceil(minutes / n) * n;
  }

  function readWorklogDurationMinutes(scope) {
    if (!scope) return 0;
    var hoursInput = scope.querySelector('[name="hours_spent"]');
    var minutesInput = scope.querySelector('[name="minutes_spent"]');
    var hours = Math.max(0, parseInt(String((hoursInput && hoursInput.value) || '').trim(), 10) || 0);
    var minutes = Math.max(0, parseInt(String((minutesInput && minutesInput.value) || '').trim(), 10) || 0);
    return (hours * 60) + minutes;
  }

  function setWorklogDurationInputs(scope, totalMinutes) {
    if (!scope) return;
    var total = Math.max(0, Math.floor(Number(totalMinutes) || 0));
    var hoursInput = scope.querySelector('[name="hours_spent"]');
    var minutesInput = scope.querySelector('[name="minutes_spent"]');
    if (hoursInput) hoursInput.value = String(Math.floor(total / 60));
    if (minutesInput) minutesInput.value = String(total % 60);
  }

  function isDurationNumberInput(el) {
    return Boolean(
      el &&
      el.tagName === 'INPUT' &&
      (el.name === 'hours_spent' || el.name === 'minutes_spent') &&
      el.closest &&
      el.closest('.crm-duration-group')
    );
  }

  function bindDurationZeroInputs() {
    if (document.documentElement.dataset.crmDurationZeroBound === '1') return;
    document.documentElement.dataset.crmDurationZeroBound = '1';

    document.addEventListener('focusin', function (e) {
      var target = e.target;
      if (!isDurationNumberInput(target)) return;
      if (String(target.value || '').trim() === '0') {
        try { target.select(); } catch (err) {}
      }
    });

    document.addEventListener('keydown', function (e) {
      var target = e.target;
      if (!isDurationNumberInput(target)) return;
      if (e.ctrlKey || e.metaKey || e.altKey) return;
      if (!/^[0-9]$/.test(String(e.key || ''))) return;
      if (String(target.value || '').trim() === '0') {
        target.value = '';
      }
    });

    document.addEventListener('focusout', function (e) {
      var target = e.target;
      if (!isDurationNumberInput(target)) return;
      if (String(target.value || '').trim() === '') {
        target.value = '0';
        try {
          target.dispatchEvent(new Event('input', { bubbles: true }));
        } catch (err) {}
      }
    });
  }

  function getDefaultWorklogDraft() {
    var now = new Date();
    return {
      hours_spent: '0',
      minutes_spent: '0',
      logged_at: new Date(now.getTime() - now.getTimezoneOffset() * 60000).toISOString().slice(0, 16),
      note: '',
      activity_code: ''
    };
  }

  function getWorklogDraftFromItem(item) {
    var total = Math.max(0, Math.floor(Number(item && item.minutes_spent ? item.minutes_spent : 0) || 0));
    return {
      hours_spent: String(Math.floor(total / 60)),
      minutes_spent: String(total % 60),
      logged_at: toLocalDatetimeValue(item && (item.logged_at_iso || item.logged_at) ? (item.logged_at_iso || item.logged_at) : ''),
      note: String(item && item.note ? item.note : ''),
      activity_code: String(item && item.activity_code ? item.activity_code : '')
    };
  }

  function renderWorklogs(items) {
    setTaskTabCounter('detailWorklogsCounter', Array.isArray(items) ? items.length : 0);
    var list = document.getElementById('taskWorklogsList');
    var summary = document.getElementById('taskWorklogSummary');
    var createForm = document.getElementById('worklogCreateForm');
    var addToggleBtn = document.getElementById('worklogAddToggleBtn');
    if (!list) return;

    var totalMinutes = items.reduce(function (acc, item) {
      return acc + Number(item.minutes_spent || 0);
    }, 0);
    if (summary) {
      // Per-user breakdown
      var userTotals = {};
      items.forEach(function (item) {
        var uid = item.user_public_id || 'unknown';
        if (!userTotals[uid]) userTotals[uid] = { name: item.user_full_name || item.user_login || '—', minutes: 0 };
        userTotals[uid].minutes += Number(item.minutes_spent || 0);
      });
      var userBreakdownHtml = '';
      var sortedUsers = Object.keys(userTotals).sort(function (a, b) { return userTotals[b].minutes - userTotals[a].minutes; });
      sortedUsers.forEach(function (uid) {
        var u = userTotals[uid];
        var pct = totalMinutes > 0 ? (u.minutes / totalMinutes * 100).toFixed(0) : 0;
        userBreakdownHtml += '<div class="crm-worklog-user-row"><span class="crm-worklog-user-name">' + escapeHtml(u.name) + '</span>'
          + '<span class="crm-worklog-user-minutes">' + escapeHtml(formatMinutes(u.minutes)) + '</span>'
          + '<span class="crm-worklog-user-pct">(' + pct + '%)</span></div>';
      });
      var userBreakdownBlock = sortedUsers.length > 1
        ? window.CRM.i18n.t('js.br1.div_class_crm_worklog_summary_users_div_class_crm_worklog_summary_label_po_polzovatelyam_div', '<div class="crm-worklog-summary-users"><div class="crm-worklog-summary-label">По пользователям</div>') + userBreakdownHtml + '</div>'
        : '';

      summary.innerHTML = '<div class="crm-worklog-summary-stat">'
        + '<span class="crm-worklog-summary-icon" aria-hidden="true"><i class="fa-regular fa-clock" aria-hidden="true"></i></span>'
        + '<strong class="crm-worklog-summary-value">' + escapeHtml(formatMinutes(totalMinutes)) + '</strong>'
        + window.CRM.i18n.t('js.br1.span_class_crm_worklog_summary_label_vsego_vremeni_span', '<span class="crm-worklog-summary-label">Всего времени</span>')
        + '</div>'
        + '<div class="crm-worklog-summary-stat">'
        + '<span class="crm-worklog-summary-icon" aria-hidden="true"><i class="fa-regular fa-rectangle-list" aria-hidden="true"></i></span>'
        + '<strong class="crm-worklog-summary-value">' + escapeHtml(formatWorklogEntriesLabel(items.length)) + '</strong>'
        + window.CRM.i18n.t('js.br1.span_class_crm_worklog_summary_label_v_zhurnale_span', '<span class="crm-worklog-summary-label">В журнале</span>')
        + '</div>'
        + userBreakdownBlock;
    }

    if (createForm) {
      if (!worklogCreateDraft) worklogCreateDraft = getDefaultWorklogDraft();
      createForm.classList.toggle('d-none', !worklogAddOpen);
      if (worklogAddOpen) {
        var createHoursInput = createForm.querySelector('[name="hours_spent"]');
        var createMinutesInput = createForm.querySelector('[name="minutes_spent"]');
        var createLoggedAtInput = createForm.querySelector('[name="logged_at"]');
        var createNoteInput = createForm.querySelector('[name="note"]');
        if (createHoursInput) createHoursInput.value = worklogCreateDraft.hours_spent;
        if (createMinutesInput) createMinutesInput.value = worklogCreateDraft.minutes_spent;
        if (createLoggedAtInput) createLoggedAtInput.value = worklogCreateDraft.logged_at;
        if (createNoteInput) createNoteInput.value = worklogCreateDraft.note;
      }
    }
    if (addToggleBtn) addToggleBtn.classList.toggle('d-none', worklogAddOpen);

    if (!items.length) {
      list.innerHTML = window.CRM.i18n.t('js.br1.div_class_crm_worklog_empty_zapisey_vremeni_poka_net_div', '<div class="crm-worklog-empty"><span class="crm-worklog-empty-icon" aria-hidden="true"><i class="fa-regular fa-clock" aria-hidden="true"></i></span><div class="text-muted">Записей времени пока нет.</div></div>');
      return;
    }

    list.innerHTML = '<div class="vstack gap-2">' + items.map(function (item) {
      var worklogId = String(item.public_id || '');
      var isEditing = worklogActiveEditId === worklogId;
      var draft = isEditing ? (worklogEditDrafts[worklogId] || getWorklogDraftFromItem(item)) : null;
      var author = resolveUserDisplayName(item.user_full_name || item.user_login || '', item.user_public_id || '', '—');
      var note = worklogVisibleNote(item.note);
      var noteHtml = note
        ? '<div class="crm-worklog-note">' + escapeHtml(note) + '</div>'
        : window.CRM.i18n.t('js.br1.div_class_crm_worklog_note_text_muted_kommentariy_ne_uk', '<div class="crm-worklog-note text-muted">Комментарий не указан</div>');
      if (!isEditing) {
        var intervalNote = ((item.started_at_iso || item.started_at) && (item.ended_at_iso || item.ended_at))
          ? '<span class="crm-worklog-entry-interval"><i class="fa-regular fa-hourglass" aria-hidden="true"></i>' + escapeHtml(window.CRM.i18n.t('js.br1.interval_label', 'Интервал: ')) + escapeHtml(formatDate(item.started_at_iso || item.started_at) + ' — ' + formatDate(item.ended_at_iso || item.ended_at)) + '</span>'
          : '';
        var activityNote = item.activity_code
          ? '<span class="crm-worklog-entry-activity" title="' + escapeHtml(window.CRM.i18n.t('js.br1.worklog_activity_label', 'Вид работ')) + '"><i class="fa-solid fa-tag" aria-hidden="true"></i>' + escapeHtml(worklogActivityLabel(item.activity_code)) + '</span>'
          : '';
        return '<article class="crm-worklog-card" data-worklog-id="' + escapeHtml(worklogId) + '">'
          + '<div class="crm-worklog-view-head">'
          + '<div class="crm-worklog-view-main"><span class="crm-worklog-entry-icon" aria-hidden="true"><i class="fa-regular fa-clock" aria-hidden="true"></i></span><strong>' + escapeHtml(worklogDurationLabel(item)) + '</strong>'
          + '<span class="crm-worklog-entry-date"><i class="fa-regular fa-calendar" aria-hidden="true"></i>' + escapeHtml(formatDate(item.logged_at_iso || item.logged_at)) + '</span>' + intervalNote + activityNote + '</div>'
          + '<div class="crm-worklog-view-actions"><button class="btn crm-btn-secondary crm-btn-compact" type="button" data-worklog-edit-open="' + escapeHtml(worklogId) + window.CRM.i18n.t('js.br1.redaktirovat_button_4', '" aria-label="Редактировать запись" title="Редактировать"><i class="fa-solid fa-pen" aria-hidden="true"></i><span class="visually-hidden">Редактировать</span></button>')
          + window.CRM.i18n.t('js.br1.details_class_crm_worklog_more_summary_class_btn_btn_li', '<details class="crm-worklog-more"><summary class="btn crm-btn-secondary crm-btn-compact" aria-label="Дополнительные действия"><span>...</span></summary><div class="crm-worklog-more-menu"><button class="btn btn-sm crm-btn-danger crm-btn-compact" type="button" data-worklog-delete-view="') + escapeHtml(worklogId) + window.CRM.i18n.t('js.br1.udalit_button_div_details_div', '">Удалить</button></div></details></div>')
          + '</div>'
          + noteHtml
          + window.CRM.i18n.t('js.br1.div_class_crm_worklog_meta_avtor', '<div class="crm-worklog-meta">Автор: ') + escapeHtml(author) + window.CRM.i18n.t('js.br1.sozdano', ' · Создано: ') + escapeHtml(formatDate(item.created_at_iso || item.created_at)) + '</div>'
          + '</article>';
      }
      return '<article class="crm-worklog-card is-editing" data-worklog-id="' + escapeHtml(worklogId) + '">'
        + window.CRM.i18n.t('js.br1.div_class_crm_worklog_edit_badge_rezhim_redaktirovaniya', '<div class="crm-worklog-edit-badge">Режим редактирования</div>')
        + '<form class="row g-2" data-worklog-update-form="' + escapeHtml(worklogId) + '">'
        + '<div class="col-md-3"><label class="form-label">' + window.CRM.i18n.t('task_detail.worklog_time_spent_label', 'Затраченное время') + '</label><div class="input-group crm-duration-group">'
        + '<input class="form-control" type="number" min="0" step="1" name="hours_spent" value="' + escapeHtml(draft.hours_spent || '0') + '" aria-label="Часы">'
        + '<span class="input-group-text">ч</span>'
        + '<input class="form-control" type="number" min="0" max="59" step="1" name="minutes_spent" value="' + escapeHtml(draft.minutes_spent || '0') + '" aria-label="Минуты">'
        + '<span class="input-group-text">мин</span>'
        + '</div></div>'
        + window.CRM.i18n.t('js.br1.div_class_col_md_3_label_class_form_label_data_vremya_l', '<div class="col-md-3"><label class="form-label">Дата/время</label><input class="form-control" type="datetime-local" name="logged_at" value="') + escapeHtml(draft.logged_at) + '" required></div>'
        + '<div class="col-md-6"><label class="form-label">' + window.CRM.i18n.t('js.br1.worklog_activity_label', 'Вид работ') + '</label><select class="form-select" name="activity_code">' + worklogActivityOptionsHtml(draft.activity_code) + '</select></div>'
        + window.CRM.i18n.t('js.br1.div_class_col_md_6_label_class_form_label_kommentariy_l', '<div class="col-md-6"><label class="form-label">Комментарий</label><input class="form-control" name="note" maxlength="8000" value="') + escapeHtml(draft.note) + '"></div>'
        + window.CRM.i18n.t('js.br1.div_class_col_12_div_class_crm_worklog_meta_avtor', '<div class="col-12"><div class="crm-worklog-meta">Автор: ') + escapeHtml(author) + window.CRM.i18n.t('js.br1.sozdano_2', ' · Создано: ') + escapeHtml(formatDate(item.created_at_iso || item.created_at)) + '</div></div>'
        + '<div class="col-12 crm-task-row-actions">'
        + window.CRM.i18n.t('js.br1.button_class_btn_btn_sm_crm_btn_primary_crm_btn_compact_2', '<button class="btn btn-sm crm-btn-primary crm-btn-compact" type="submit">Сохранить</button>')
        + '<button class="btn btn-sm crm-btn-secondary crm-btn-compact" type="button" data-worklog-edit-cancel="' + escapeHtml(worklogId) + window.CRM.i18n.t('js.br1.otmena_button_4', '">Отмена</button>')
        + '<button class="btn btn-sm crm-btn-danger crm-btn-compact" type="button" data-worklog-delete="' + escapeHtml(worklogId) + window.CRM.i18n.t('js.br1.udalit_button', '">Удалить</button>')
        + '</div>'
        + '</form>'
        + '</article>';
    }).join('') + '</div>';
  }

  async function loadTaskWorklogs(taskId) {
    try {
      var envelope = await window.CRM.api.request('api/v1/worklogs', { query: { task_public_id: taskId, limit: 100 }, noCache: true });
      currentTaskWorklogs = window.CRM.api.items(envelope);
      renderWorklogs(currentTaskWorklogs);
    } catch (e) {
      currentTaskWorklogs = [];
      renderWorklogs([]);
    }
  }

  // --- Work-type (activity_code) dictionary for the time-entry forms (TZ 8.6) ---
  var _worklogActivitiesResolved = [];
  var _worklogActivitiesLoading = false;

  async function loadWorklogActivities() {
    if (_worklogActivitiesResolved.length) return _worklogActivitiesResolved;
    if (_worklogActivitiesLoading) return _worklogActivitiesResolved;
    _worklogActivitiesLoading = true;
    try {
      var env = await window.CRM.api.request('api/v1/statuses', { query: { scope: 'worklog_activity', limit: 200 } });
      _worklogActivitiesResolved = window.CRM.api.items(env) || [];
    } catch (e) {
      _worklogActivitiesResolved = [];
    }
    _worklogActivitiesLoading = false;
    return _worklogActivitiesResolved;
  }

  function worklogActivityOptionsHtml(selectedCode) {
    var html = '<option value="">' + window.CRM.i18n.t('js.br1.worklog_activity_none', '— не указан —') + '</option>';
    _worklogActivitiesResolved.forEach(function (s) {
      var code = String(s && s.code ? s.code : '');
      var title = String(s && s.title ? s.title : code);
      var sel = code === String(selectedCode || '') ? ' selected' : '';
      html += '<option value="' + escapeHtml(code) + '"' + sel + '>' + escapeHtml(title) + '</option>';
    });
    if (selectedCode && !_worklogActivitiesResolved.some(function (s) { return String(s && s.code) === String(selectedCode); })) {
      html += '<option value="' + escapeHtml(selectedCode) + '" selected>' + escapeHtml(selectedCode) + '</option>';
    }
    return html;
  }

  function worklogActivityLabel(code) {
    if (!code) return '';
    var found = null;
    for (var i = 0; i < _worklogActivitiesResolved.length; i++) {
      if (String(_worklogActivitiesResolved[i] && _worklogActivitiesResolved[i].code) === String(code)) {
        found = _worklogActivitiesResolved[i];
        break;
      }
    }
    return found ? String(found.title || found.code) : String(code);
  }

  function populateWorklogActivitySelects(defaultCode) {
    var selects = document.querySelectorAll('select[data-worklog-activity-select]');
    if (!selects.length) return;
    loadWorklogActivities().then(function () {
      selects.forEach(function (sel) {
        if (sel.dataset.activityPopulated === '1') return;
        sel.insertAdjacentHTML('beforeend', worklogActivityOptionsHtml(defaultCode));
        sel.dataset.activityPopulated = '1';
      });
    });
  }

  function bindTaskWorklogFlow(taskId) {
    var createForm = document.getElementById('worklogCreateForm');
    var list = document.getElementById('taskWorklogsList');
    var addToggleBtn = document.getElementById('worklogAddToggleBtn');
    var createCancelBtn = document.getElementById('worklogCreateCancelBtn');
    if (!createForm || !list || !addToggleBtn) return;

    bindDurationZeroInputs();

    if (!worklogCreateDraft) worklogCreateDraft = getDefaultWorklogDraft();
    if (Array.isArray(currentTaskWorklogs) && currentTaskWorklogs.length > 0) {
      renderWorklogs(currentTaskWorklogs);
    }

    if (addToggleBtn.dataset.bound !== '1') {
      addToggleBtn.addEventListener('click', function () {
        if (!worklogCreateDraft) worklogCreateDraft = getDefaultWorklogDraft();
        worklogAddOpen = true;
        worklogActiveEditId = '';
        renderWorklogs(currentTaskWorklogs);
      });
      addToggleBtn.dataset.bound = '1';
    }

    if (createCancelBtn && createCancelBtn.dataset.bound !== '1') {
      createCancelBtn.addEventListener('click', function () {
        worklogAddOpen = false;
        worklogCreateDraft = getDefaultWorklogDraft();
        renderWorklogs(currentTaskWorklogs);
      });
      createCancelBtn.dataset.bound = '1';
    }

    if (createForm.dataset.bound !== '1') {
      createForm.addEventListener('input', function (e) {
        var target = e.target;
        if (!target || !target.name) return;
        if (!worklogCreateDraft) worklogCreateDraft = getDefaultWorklogDraft();
        worklogCreateDraft[target.name] = String(target.value || '');
      });

      createForm.addEventListener('submit', async function (e) {
        e.preventDefault();
        var minutes = readWorklogDurationMinutes(createForm);
        var note = String((createForm.querySelector('[name="note"]') || {}).value || '').trim();
        var activityCode = String((createForm.querySelector('[name="activity_code"]') || {}).value || '').trim();
        var loggedAtRaw = String((createForm.querySelector('[name="logged_at"]') || {}).value || '').trim();
        var loggedAt = toApiDatetimeFromLocal(loggedAtRaw);

        await loadTimeRoundingSetting();
        minutes = applyTimeRounding(minutes);

        if (minutes <= 0) {
          notify(window.CRM.i18n.t('js.br1.ukazhite_zatrachennoe_vremya', 'Укажите затраченное время больше нуля'), 'warning');
          return;
        }
        if (!loggedAtRaw) {
          notify(window.CRM.i18n.t('js.br1.ukazhite_datu_i_vremya', 'Укажите дату и время'), 'warning');
          return;
        }

        try {
          await window.CRM.api.request('api/v1/worklogs', {
            method: 'POST',
            body: {
              task_public_id: taskId,
              minutes_spent: minutes,
              note: note,
              logged_at: loggedAt || undefined,
              activity_code: activityCode || null
            }
          });
          worklogAddOpen = false;
          worklogCreateDraft = getDefaultWorklogDraft();
          await loadTaskWorklogs(taskId);
          await loadTaskActivity(taskId);
          notify(window.CRM.i18n.t('js.br1.zapis_vremeni_dobavlena', 'Запись времени добавлена'));
        } catch (error) {
          var envelopeError = error && error.envelope ? error.envelope : null;
          notify((envelopeError && envelopeError.message) || window.CRM.i18n.t('js.br1.ne_udalos_dobavit_zapis_vremeni', 'Не удалось добавить запись времени'), 'error');
        }
      });
      createForm.dataset.bound = '1';
    }

    if (list.dataset.bound === '1') return;
    list.addEventListener('input', function (e) {
      var form = e.target.closest('[data-worklog-update-form]');
      if (!form) return;
      var worklogId = String(form.getAttribute('data-worklog-update-form') || '');
      if (!worklogId) return;
      if (!worklogEditDrafts[worklogId]) {
        var source = currentTaskWorklogs.find(function (item) { return String(item.public_id || '') === worklogId; });
        worklogEditDrafts[worklogId] = getWorklogDraftFromItem(source || {});
      }
      var target = e.target;
      if (!target || !target.name) return;
      worklogEditDrafts[worklogId][target.name] = String(target.value || '');
    });

    list.addEventListener('submit', async function (e) {
      var form = e.target.closest('[data-worklog-update-form]');
      if (!form) return;
      e.preventDefault();
      var worklogId = String(form.getAttribute('data-worklog-update-form') || '');
      if (!worklogId) return;

      var minutes = readWorklogDurationMinutes(form);
      var note = String((form.querySelector('[name="note"]') || {}).value || '').trim();
      var activityCode = String((form.querySelector('[name="activity_code"]') || {}).value || '').trim();
      var loggedAtRaw = String((form.querySelector('[name="logged_at"]') || {}).value || '').trim();
      var loggedAt = toApiDatetimeFromLocal(loggedAtRaw);

      await loadTimeRoundingSetting();
      minutes = applyTimeRounding(minutes);

      if (minutes <= 0) {
        notify(window.CRM.i18n.t('js.br1.ukazhite_zatrachennoe_vremya', 'Укажите затраченное время больше нуля'), 'warning');
        return;
      }
      if (!loggedAtRaw) {
        notify(window.CRM.i18n.t('js.br1.ukazhite_datu_i_vremya_2', 'Укажите дату и время'), 'warning');
        return;
      }

      try {
        await window.CRM.api.request('api/v1/worklogs/' + worklogId, {
          method: 'PATCH',
          body: {
            minutes_spent: minutes,
            note: note,
            logged_at: loggedAt || undefined,
            activity_code: activityCode || null
          }
        });
        worklogActiveEditId = '';
        delete worklogEditDrafts[worklogId];
        await loadTaskWorklogs(taskId);
        await loadTaskActivity(taskId);
        notify(window.CRM.i18n.t('js.br1.zapis_vremeni_obnovlena', 'Запись времени обновлена'));
      } catch (error) {
        var envelopeError = error && error.envelope ? error.envelope : null;
        notify((envelopeError && envelopeError.message) || window.CRM.i18n.t('js.br1.ne_udalos_obnovit_zapis_vremeni', 'Не удалось обновить запись времени'), 'error');
      }
    });

    list.addEventListener('click', async function (e) {
      var openEditBtn = e.target.closest('[data-worklog-edit-open]');
      if (openEditBtn) {
        var openEditId = String(openEditBtn.getAttribute('data-worklog-edit-open') || '');
        if (!openEditId) return;
        var sourceItem = currentTaskWorklogs.find(function (item) { return String(item.public_id || '') === openEditId; });
        if (sourceItem) worklogEditDrafts[openEditId] = getWorklogDraftFromItem(sourceItem);
        worklogAddOpen = false;
        worklogActiveEditId = openEditId;
        renderWorklogs(currentTaskWorklogs);
        return;
      }

      var cancelEditBtn = e.target.closest('[data-worklog-edit-cancel]');
      if (cancelEditBtn) {
        var cancelEditId = String(cancelEditBtn.getAttribute('data-worklog-edit-cancel') || '');
        if (cancelEditId) delete worklogEditDrafts[cancelEditId];
        worklogActiveEditId = '';
        renderWorklogs(currentTaskWorklogs);
        return;
      }

      var deleteBtn = e.target.closest('[data-worklog-delete]');
      var deleteViewBtn = e.target.closest('[data-worklog-delete-view]');
      if (!deleteBtn && !deleteViewBtn) return;
      deleteBtn = deleteBtn || deleteViewBtn;
      var worklogId = String(deleteBtn.getAttribute('data-worklog-delete') || '');
      if (!worklogId) worklogId = String(deleteBtn.getAttribute('data-worklog-delete-view') || '');
      if (!worklogId) return;
      if (!window.confirm(window.CRM.i18n.t('js.br1.udalit_zapis_vremeni', 'Удалить запись времени?'))) return;

      try {
        await window.CRM.api.request('api/v1/worklogs/' + worklogId, { method: 'DELETE' });
        if (worklogActiveEditId === worklogId) worklogActiveEditId = '';
        delete worklogEditDrafts[worklogId];
        await loadTaskWorklogs(taskId);
        await loadTaskActivity(taskId);
        notify(window.CRM.i18n.t('js.br1.zapis_vremeni_udalena', 'Запись времени удалена'));
      } catch (error) {
        var envelopeError = error && error.envelope ? error.envelope : null;
        notify((envelopeError && envelopeError.message) || window.CRM.i18n.t('js.br1.ne_udalos_udalit_zapis_vremeni', 'Не удалось удалить запись времени'), 'error');
      }
    });

    list.dataset.bound = '1';
  }

  function bindTaskManageFlow(taskId) {
    var panel = document.getElementById('taskManagePanel');
    if (!panel || panel.dataset.bound === '1') return;

    panel.addEventListener('click', function (e) {
      var toggle = e.target.closest('[data-task-edit-toggle]');
      if (toggle) {
        var section = String(toggle.dataset.taskEditToggle || '');
        if (!section) return;
        var form = panel.querySelector('[data-task-manage-form="' + section + '"]');
        if (!form) return;
        form.classList.remove('d-none');
        refreshVisualEditors(form, true);
        return;
      }

      var cancel = e.target.closest('[data-task-edit-cancel]');
      if (!cancel) return;
      var cancelSection = String(cancel.dataset.taskEditCancel || '');
      var cancelForm = panel.querySelector('[data-task-manage-form="' + cancelSection + '"]');
      if (cancelForm) cancelForm.classList.add('d-none');
    });

    panel.addEventListener('submit', async function (e) {
      var form = e.target.closest('[data-task-manage-form]');
      if (!form) return;
      e.preventDefault();
      if (!currentTask) return;

      var section = String(form.getAttribute('data-task-manage-form') || '');
      if (section === 'identity' && !currentTaskPermissions.canEditIdentity) {
        notify(window.CRM.i18n.t('js.br1.izmenenie_nazvaniya_i_opisaniya_dostupno_tolko_avtoru_z', 'Изменение названия и описания доступно только автору задачи'), 'warning');
        return;
      }
      if (section === 'workflow' && !currentTaskPermissions.canEditWorkflow) {
        notify(window.CRM.i18n.t('js.br1.izmenenie_statusa_i_prioriteta_dostupno_avtoru_ili_ispo', 'Изменение статуса и приоритета доступно автору или исполнителю задачи'), 'warning');
        return;
      }
      if ((section === 'assignment' || section === 'project' || section === 'tags') && !currentTaskPermissions.canEditIdentity) {
        notify(window.CRM.i18n.t('js.br1.izmenenie_etogo_bloka_dostupno_tolko_avtoru_zadachi', 'Изменение этого блока доступно только автору задачи'), 'warning');
        return;
      }

      try {
        if (section === 'identity') {
          var titleValue = String((form.querySelector('[name="title"]') || {}).value || '').trim();
          var descriptionValue = getVisualEditorTextareaValue(form.querySelector('[name="description"]')).trim();
          if (!titleValue) {
            notify(window.CRM.i18n.t('js.br1.vvedite_nazvanie_zadachi_2', 'Введите название задачи'), 'warning');
            return;
          }
          var identityEnvelope = await window.CRM.api.request('api/v1/tasks/' + taskId, {
            method: 'PATCH',
            body: {
              title: titleValue,
              description: descriptionValue,
              row_version: currentTask.row_version
            }
          });
          currentTask = mergeTaskState(extractTaskPayload(identityEnvelope));
          renderTaskDescription(currentTask.description);
          var titleEl = document.querySelector('.crm-page-title');
          if (titleEl) titleEl.textContent = currentTask.title || titleEl.textContent;
          updateTaskDocumentTitle(currentTask);
        } else if (section === 'project') {
          var projectPublicId = ((form.querySelector('[name="project_public_id"]') || {}).value || '').trim();
          if (projectPublicId !== String(currentTask.project_public_id || '')) {
            var projectTaskEnvelope = await window.CRM.api.request('api/v1/tasks/' + taskId, {
              method: 'PATCH',
              body: {
                project_public_id: projectPublicId,
                row_version: currentTask.row_version
              }
            });
            currentTask = mergeTaskState(extractTaskPayload(projectTaskEnvelope));
          }
        } else {
          var bulkChanges = {};
          if (section === 'workflow') {
            bulkChanges.status = (form.querySelector('[name="status"]') || {}).value || 'new';
            bulkChanges.priority = (form.querySelector('[name="priority"]') || {}).value || 'normal';
          }
          if (section === 'assignment') {
            bulkChanges.assignee_user_public_id = ((form.querySelector('[name="assignee_user_public_id"]') || {}).value || '').trim();
            var managerPublicId = ((form.querySelector('[name="manager_user_public_id"]') || {}).value || '').trim();
            if (managerPublicId && !currentTask.project_public_id) {
              notify(window.CRM.i18n.t('js.br1.chtoby_naznachit_menedzhera_snachala_vyberite_proekt_dl', 'Чтобы назначить менеджера, сначала выберите проект для задачи'), 'warning');
              return;
            }
            if (currentTask.project_public_id && String(managerPublicId) !== String(currentTask.project_manager_user_public_id || '')) {
              await loadProjectForTask();
              if (currentProject) {
                await window.CRM.api.request('api/v1/projects/' + currentTask.project_public_id, {
                  method: 'PATCH',
                  body: {
                    row_version: currentProject.row_version,
                    manager_user_public_id: managerPublicId
                  }
                });
              }
            }
          }
          if (section === 'tags') {
            var tagsSelect = form.querySelector('[name="tag_public_ids"]');
            var selectedTagIds = tagsSelect ? Array.prototype.slice.call(tagsSelect.selectedOptions).map(function (opt) { return String(opt.value || ''); }).filter(Boolean) : [];
            var existingTagIds = currentTaskTags.map(function (tag) { return String(tag.public_id || ''); });
            bulkChanges.add_tag_public_ids = selectedTagIds.filter(function (id) { return existingTagIds.indexOf(id) < 0; });
            bulkChanges.remove_tag_public_ids = existingTagIds.filter(function (id) { return selectedTagIds.indexOf(id) < 0; });
          }

          if (Object.keys(bulkChanges).length) {
            await window.CRM.api.request('api/v1/tasks/bulk', {
              method: 'POST',
              body: {
                task_public_ids: [taskId],
                changes: bulkChanges
              }
            });
          }
        }

        var taskEnvelope = await window.CRM.api.request('api/v1/tasks/' + taskId);
        currentTask = mergeTaskState(extractTaskPayload(taskEnvelope));
        await loadProjectForTask();
        if (currentProject && currentProject.manager_user_public_id) {
          currentTask.project_manager_user_public_id = currentProject.manager_user_public_id;
          currentTask.project_manager_name = currentProject.manager_user_name || currentTask.project_manager_name;
        }
        await loadTaskTags(taskId);
        renderTaskMetaChips();
        renderTaskProgressByStatus(currentTask.status_code);
        renderTaskRiskBanner();
        renderTaskSidebarSummary();
        renderTaskStatus(currentTask.status_code);
        await loadTaskActivity(taskId);
        notify(window.CRM.i18n.t('js.br1.parametry_zadachi_obnovleny', 'Параметры задачи обновлены'));
      } catch (error) {
        var envelopeError = error && error.envelope ? error.envelope : null;
        notify((envelopeError && envelopeError.message) || window.CRM.i18n.t('js.br1.ne_udalos_obnovit_parametry_zadachi', 'Не удалось обновить параметры задачи'), 'error');
      }
    });

    panel.dataset.bound = '1';
  }

  function bindTaskEditFlow(taskId) {
    var form = document.getElementById('editTaskForm');
    var modal = document.getElementById('editTaskModal');
    if (!form || !modal) return;
    if (form.dataset.bound === '1') return;

    function fillForm() {
      if (!currentTask) return;
      var titleInput = form.querySelector('[name="title"]');
      var projectSelect = form.querySelector('[name="project_public_id"]');
      var clientSelect = form.querySelector('[name="client_public_id"]');
      var statusSelect = form.querySelector('[name="status"]');
      var prioritySelect = form.querySelector('[name="priority"]');
      var assigneeSelect = form.querySelector('[name="assignee_user_public_id"]');
      var startInput = form.querySelector('[name="start_at"]');
      var dueInput = form.querySelector('[name="due_at"]');
      var endInput = form.querySelector('[name="end_at"]');
      var tagsSelect = form.querySelector('[name="tag_public_ids"]');
      var descInput = form.querySelector('[name="description"]');

      if (titleInput) titleInput.value = currentTask.title || '';
      if (projectSelect) projectSelect.value = currentTask.project_public_id || '';
      if (clientSelect) clientSelect.value = currentTask.task_client_public_id || currentTask.client_public_id || '';
      if (statusSelect) statusSelect.value = currentTask.status_code || 'new';
      if (prioritySelect) prioritySelect.value = currentTask.priority_code || 'normal';
      if (assigneeSelect) assigneeSelect.value = currentTask.assignee_user_public_id || '';
      if (startInput) startInput.value = toDateInputValue(currentTask.start_at);
      if (dueInput) dueInput.value = toDateInputValue(currentTask.due_at);
      if (endInput) endInput.value = toDateInputValue(currentTask.end_at);
      if (descInput) {
        setVisualEditorTextareaValue(descInput, currentTask.description || '');
        refreshVisualEditors(form, true);
      }

      // Sync searchable-select widgets (page-api-bindings.js makeSelectSearchable):
      // they hide the native <select> and mirror the value into a visible input
      // on 'change'. Setting .value directly does not fire 'change', so the
      // visible input stays empty (e.g. Project field). Dispatch 'change' so
      // the widget re-renders from the selected option.
      [projectSelect, assigneeSelect, clientSelect].forEach(function (sel) {
        if (sel && sel.dataset && sel.dataset.searchable === '1') {
          sel.dispatchEvent(new Event('change', { bubbles: true }));
        }
      });

      if (tagsSelect && currentTaskTags) {
        var selectedTagIds = currentTaskTags.map(function (tag) { return String(tag.public_id || ''); });
        for (var i = 0; i < tagsSelect.options.length; i++) {
          tagsSelect.options[i].selected = selectedTagIds.indexOf(String(tagsSelect.options[i].value)) >= 0;
        }
      }

      var activitySelect = form.querySelector('[name="activity_code"]');
      if (activitySelect) activitySelect.value = currentTask.activity_code || '';

      var overrideWrap = form.querySelector('[data-task-rate-overrides]');
      var canManageRates = window.CRM.api && typeof window.CRM.api.hasPermission === 'function'
        ? window.CRM.api.hasPermission('finance.rate.manage') : false;
      if (overrideWrap) overrideWrap.classList.toggle('d-none', !canManageRates);
      var costOverride = form.querySelector('[name="override_cost_rate"]');
      var billOverride = form.querySelector('[name="override_bill_rate"]');
      var payoutOverride = form.querySelector('[name="override_payout_rate"]');
      if (costOverride) costOverride.value = currentTask.override_cost_rate != null ? currentTask.override_cost_rate : '';
      if (billOverride) billOverride.value = currentTask.override_bill_rate != null ? currentTask.override_bill_rate : '';
      if (payoutOverride) payoutOverride.value = currentTask.override_payout_rate != null ? currentTask.override_payout_rate : '';
    }

    modal.addEventListener('show.bs.modal', async function () {
      await populateEditTaskFormSelects();
      fillForm();
    });

    /* Late-open guard (same race as the create-task modal): the delegated
       [data-open-modal] handler opens this modal immediately, while the task
       detail page binds this flow only after its async hydration — by which
       point the button is already visible and the show event has fired. The
       first open therefore rendered every select (project/client/assignee/…)
       with just their empty placeholder option. Hydrate now if the modal is
       already open. */
    if (modal.classList.contains('show')) {
      populateEditTaskFormSelects().then(function () {
        fillForm();
      });
    }

    form.addEventListener('submit', async function (e) {
      if (e.defaultPrevented) return;
      if (window.CRM && window.CRM.VisualEditor) {
        if (typeof window.CRM.VisualEditor.hasPendingUploads === 'function' && window.CRM.VisualEditor.hasPendingUploads(form)) {
          e.preventDefault();
          notify(window.CRM.i18n ? window.CRM.i18n.t('visual_editor.wait_for_uploads', 'Пожалуйста, дождитесь окончания загрузки изображений...') : 'Пожалуйста, дождитесь окончания загрузки изображений...', 'warning');
          return;
        }
        if (typeof window.CRM.VisualEditor.hasUploadErrors === 'function' && window.CRM.VisualEditor.hasUploadErrors(form)) {
          e.preventDefault();
          notify(window.CRM.i18n ? window.CRM.i18n.t('visual_editor.resolve_upload_errors', 'Пожалуйста, повторите загрузку или удалите ошибочное изображение') : 'Пожалуйста, повторите загрузку или удалите ошибочное изображение', 'warning');
          return;
        }
      }
      e.preventDefault();
      if (!currentTask) return;

      var titleInput = form.querySelector('[name="title"]');
      var projectSelect = form.querySelector('[name="project_public_id"]');
      var clientSelect = form.querySelector('[name="client_public_id"]');
      var statusSelect = form.querySelector('[name="status"]');
      var prioritySelect = form.querySelector('[name="priority"]');
      var assigneeSelect = form.querySelector('[name="assignee_user_public_id"]');
      var startInput = form.querySelector('[name="start_at"]');
      var dueInput = form.querySelector('[name="due_at"]');
      var endInput = form.querySelector('[name="end_at"]');
      var tagsSelect = form.querySelector('[name="tag_public_ids"]');
      var descInput = form.querySelector('[name="description"]');

      var title = titleInput ? titleInput.value.trim() : '';
      if (!title) {
        notify(window.CRM.i18n.t('js.br1.vvedite_nazvanie_zadachi_3', 'Введите название задачи'), 'warning');
        return;
      }

      var body = {
        title: title,
        row_version: currentTask.row_version
      };

      var projectPublicId = projectSelect ? String(projectSelect.value || '').trim() : '';
      body.project_public_id = projectPublicId || null;

      var clientPublicId = clientSelect ? String(clientSelect.value || '').trim() : '';
      body.client_public_id = clientPublicId || null;

      var statusCode = statusSelect ? String(statusSelect.value || '').trim() : '';
      if (statusCode) body.status_code = statusCode;

      var priorityCode = prioritySelect ? String(prioritySelect.value || '').trim() : '';
      if (priorityCode) body.priority_code = priorityCode;

      var assigneePublicId = assigneeSelect ? String(assigneeSelect.value || '').trim() : '';
      if (assigneeSelect && assigneePublicId !== String(currentTask.assignee_user_public_id || '')) body.assignee_user_public_id = assigneePublicId;

      var startAt = startInput ? String(startInput.value || '').trim() : '';
      body.start_at = startAt ? startAt + ' 00:00:00' : '';

      var dueAt = dueInput ? String(dueInput.value || '').trim() : '';
      body.due_at = dueAt ? dueAt + ' 18:00:00' : '';

      var endAt = endInput ? String(endInput.value || '').trim() : '';
      body.end_at = endAt ? endAt + ' 18:00:00' : '';
      var description = descInput ? getVisualEditorTextareaValue(descInput).trim() : '';
      body.description = description;

      var activitySelect = form.querySelector('[name="activity_code"]');
      if (activitySelect) body.activity_code = String(activitySelect.value || '').trim() || null;

      var canManageRates = window.CRM.api && typeof window.CRM.api.hasPermission === 'function'
        ? window.CRM.api.hasPermission('finance.rate.manage') : false;
      if (canManageRates) {
        var costOverride = form.querySelector('[name="override_cost_rate"]');
        var billOverride = form.querySelector('[name="override_bill_rate"]');
        var payoutOverride = form.querySelector('[name="override_payout_rate"]');
        body.override_cost_rate = costOverride && costOverride.value !== '' ? Number(costOverride.value) : null;
        body.override_bill_rate = billOverride && billOverride.value !== '' ? Number(billOverride.value) : null;
        body.override_payout_rate = payoutOverride && payoutOverride.value !== '' ? Number(payoutOverride.value) : null;
      }

      try {
        var envelope = await window.CRM.api.request('api/v1/tasks/' + taskId, {
          method: 'PATCH',
          body: body
        });

        currentTask = mergeTaskState(extractTaskPayload(envelope));

        if (tagsSelect) {
          var selectedTagIds = Array.prototype.slice.call(tagsSelect.selectedOptions).map(function (opt) { return String(opt.value || '').trim(); }).filter(Boolean);
          var currentTagIds = currentTaskTags.map(function (tag) { return String(tag.public_id || ''); });
          var addTagIds = selectedTagIds.filter(function (id) { return currentTagIds.indexOf(id) < 0; });
          var removeTagIds = currentTagIds.filter(function (id) { return selectedTagIds.indexOf(id) < 0; });

          for (var i = 0; i < addTagIds.length; i += 1) {
            await window.CRM.api.request('api/v1/tasks/' + taskId + '/tags/' + addTagIds[i], { method: 'POST' });
          }
          for (var j = 0; j < removeTagIds.length; j += 1) {
            await window.CRM.api.request('api/v1/tasks/' + taskId + '/tags/' + removeTagIds[j], { method: 'DELETE' });
          }
          await loadTaskTags(taskId);
        }

        var titleEl = document.querySelector('.crm-page-title');
        if (titleEl) titleEl.textContent = currentTask.title || titleEl.textContent;
        updateTaskDocumentTitle(currentTask);
        renderTaskDescription(currentTask.description);
        renderTaskSidebarSummary();
        renderTaskMetaChips();
        renderTaskProgressByStatus(currentTask.status_code);
        renderTaskRiskBanner();
        var subtitle = document.querySelector('.crm-subtitle');
        if (subtitle) {
          subtitle.textContent = window.CRM.i18n.t('js.br1.proekt_4', 'Проект: ') + (currentTask.project_title || '—')
            + window.CRM.i18n.t('js.br1.dedlayn_5', ' · Дедлайн: ') + (currentTask.due_at ? formatDate(currentTask.due_at) : window.CRM.i18n.t('js.br1.ne_zadan_3', 'не задан'));
        }
        await loadTaskActivity(taskId);

        if (window.bootstrap) {
          window.bootstrap.Modal.getOrCreateInstance(modal).hide();
        }
        notify(window.CRM.i18n.t('js.br1.zadacha_obnovlena', 'Задача обновлена'));
      } catch (error) {
        var envelopeError = error && error.envelope ? error.envelope : null;
        notify((envelopeError && envelopeError.message) || window.CRM.i18n.t('js.br1.ne_udalos_obnovit_zadachu', 'Не удалось обновить задачу'), 'error');
      }
    });

    form.dataset.bound = '1';
  }

  async function populateEditTaskFormSelects() {
    if (!availableUsers || !availableUsers.length) {
      try {
        var usersEnvelope = await window.CRM.api.request('api/v1/tasks/assignee-options', { query: { limit: 500 } });
        availableUsers = window.CRM.api.items(usersEnvelope);
      } catch (e) {
        availableUsers = [];
      }
    }

    if (!availableTags || !availableTags.length) {
      try {
        var tagsEnvelope = await window.CRM.api.request('api/v1/tags', { query: { limit: 200 } });
        availableTags = window.CRM.api.items(tagsEnvelope);
      } catch (e) {
        availableTags = [];
      }
    }

    if (!availableProjects || !availableProjects.length) {
      try {
        var projectsEnvelope = await window.CRM.api.request('api/v1/projects', { query: { limit: 200 } });
        availableProjects = window.CRM.api.items(projectsEnvelope);
      } catch (e) {
        availableProjects = [];
      }
    }

    if (!availableClients || !availableClients.length) {
      availableClients = await window.CRM.loadClientDictionary();
    }

    if (!currentTaskTags || !currentTaskTags.length) {
      try {
        var tagsEnv = await window.CRM.api.request('api/v1/tasks/' + (currentTask && currentTask.public_id) + '/tags');
        currentTaskTags = window.CRM.api.items(tagsEnv);
      } catch (e) {
        currentTaskTags = [];
      }
    }

    var form = document.getElementById('editTaskForm');
    if (!form) return;

    var projectSelect = form.querySelector('[name="project_public_id"]');
    if (projectSelect) {
      var projects = availableProjects || [];
      var projectOptions = [window.CRM.i18n.t('js.br1.option_value_bez_proekta_option_4', '<option value="">Без проекта</option>')].concat(projects.map(function (p) {
        var selected = currentTask && String(currentTask.project_public_id || '') === String(p.public_id || '') ? ' selected' : '';
        return '<option value="' + escapeHtml(p.public_id || '') + '"' + selected + '>' + escapeHtml(p.title || p.public_id || '') + '</option>';
      }));
      projectSelect.innerHTML = projectOptions.join('');
    }

    var clientSelect = form.querySelector('[name="client_public_id"]');
    if (clientSelect) {
      var clients = availableClients || [];
      var currentClientId = currentTask ? (String(currentTask.task_client_public_id || '') || String(currentTask.client_public_id || '')) : '';
      var clientOptions = [window.CRM.i18n.t('js.br1.option_value_bez_klienta_2', '<option value="">Без клиента</option>')].concat(clients.map(function (client) {
        var sel = currentClientId && String(currentClientId) === String(client.public_id || '') ? ' selected' : '';
        return '<option value="' + escapeHtml(client.public_id || '') + '"' + sel + '>' + escapeHtml(client.title || client.legal_name || client.public_id || '') + '</option>';
      }));
      clientSelect.innerHTML = clientOptions.join('');
    }

    var statusSelect = form.querySelector('[name="status"]');
    if (statusSelect) {
      var fallbackStatuses = [
        { code: 'new', title: window.CRM.i18n.t('js.br1.novaya', 'Новая') },
        { code: 'in_progress', title: window.CRM.i18n.t('js.br1.v_rabote_5', 'В работе') },
        { code: 'blocked', title: window.CRM.i18n.t('js.br1.blokirovano_4', 'Блокировано') },
        { code: 'done', title: window.CRM.i18n.t('js.br1.gotovo_7', 'Готово') }
      ];
      var statuses = (availableTaskStatuses && availableTaskStatuses.length) ? availableTaskStatuses.slice() : fallbackStatuses;
      if (currentTask && currentTask.status_code) {
        var currentCode = String(currentTask.status_code);
        var exists = statuses.some(function (item) { return String(item.code) === currentCode; });
        if (!exists) {
          statuses.push({ code: currentCode, title: statusLabel(currentCode) });
        }
      }
      statusSelect.innerHTML = statuses.map(function (s) {
        var selected = currentTask && String(currentTask.status_code || 'new') === String(s.code || '') ? ' selected' : '';
        return '<option value="' + escapeHtml(s.code || '') + '"' + selected + '>' + escapeHtml(s.title || s.code || '') + '</option>';
      }).join('');
    }

    var prioritySelect = form.querySelector('[name="priority"]');
    if (prioritySelect) {
      var priorities = (typeof availablePriorities !== 'undefined' && availablePriorities && availablePriorities.length)
        ? availablePriorities
        : [
            { code: 'low', title: window.CRM.i18n.t('js.br1.nizkiy_3', 'Низкий') },
            { code: 'normal', title: window.CRM.i18n.t('js.br1.normalnyy_3', 'Нормальный') },
            { code: 'high', title: window.CRM.i18n.t('js.br1.vysokiy_3', 'Высокий') },
            { code: 'urgent', title: window.CRM.i18n.t('js.br1.srochnyy_3', 'Срочный') }
          ];
      prioritySelect.innerHTML = priorities.map(function (p) {
        var selected = currentTask && String(currentTask.priority_code || 'normal') === String(p.code || '') ? ' selected' : '';
        return '<option value="' + escapeHtml(p.code || '') + '"' + selected + '>' + escapeHtml(p.title || p.code || '') + '</option>';
      }).join('');
    }

    var assigneeSelect = form.querySelector('[name="assignee_user_public_id"]');
    if (assigneeSelect) {
      var users = availableUsers || [];
      var assigneeOptions = [window.CRM.i18n.t('js.br1.option_value_ne_naznachen_option_7', '<option value="">Не назначен</option>')].concat(users.map(function (u) {
        var selected = currentTask && String(currentTask.assignee_user_public_id || '') === String(u.public_id || '') ? ' selected' : '';
        return '<option value="' + escapeHtml(u.public_id || '') + '"' + selected + '>' + escapeHtml(u.full_name || u.login || u.public_id || '') + '</option>';
      }));
      assigneeSelect.innerHTML = assigneeOptions.join('');
      var currentAssigneeId = String(currentTask && currentTask.assignee_user_public_id || '');
      if (currentAssigneeId && !users.some(function (user) { return String(user.public_id || '') === currentAssigneeId; })) {
        var currentOption = document.createElement('option');
        currentOption.value = currentAssigneeId;
        currentOption.textContent = currentTask.assignee_name || currentTask.assignee_login || currentAssigneeId;
        assigneeSelect.appendChild(currentOption);
        assigneeSelect.value = currentAssigneeId;
      }
    }

    var tagsSelect = form.querySelector('[name="tag_public_ids"]');
    if (tagsSelect) {
      var tags = availableTags || [];
      var selectedTagIds = currentTaskTags ? currentTaskTags.map(function (tag) { return String(tag.public_id || ''); }) : [];
      tagsSelect.innerHTML = tags.map(function (tag) {
        var tagId = String(tag.public_id || '');
        var selected = selectedTagIds.indexOf(tagId) >= 0 ? ' selected' : '';
        return '<option value="' + escapeHtml(tagId) + '"' + selected + '>' + escapeHtml(tag.title || tag.code || tagId) + '</option>';
      }).join('');
    }

    var activitySelect = form.querySelector('[name="activity_code"]');
    if (activitySelect) {
      var acts = [];
      try {
        var actEnv = await window.CRM.api.request('api/v1/statuses', { query: { scope: 'worklog_activity', limit: 200 } });
        acts = window.CRM.api.items(actEnv);
      } catch (e) {
        acts = [];
      }
      activitySelect.innerHTML = [window.CRM.i18n.t('js.br1.worklog_activity_none', '<option value="">Не задан</option>')]
        .concat(acts.map(function (s) {
          var selected = currentTask && String(currentTask.activity_code || '') === String(s.code || '') ? ' selected' : '';
          return '<option value="' + escapeHtml(s.code || '') + '"' + selected + '>' + escapeHtml(s.title || s.code || '') + '</option>';
        })).join('');
    }
  }

  function updateTaskDocumentTitle(task) {
    if (!task) return;
    var key = String(task.task_key || '').trim();
    if (!key && task.task_key_prefix && task.task_sequence_number) {
      key = String(task.task_key_prefix) + '-' + String(task.task_sequence_number);
    }
    if (!key && task.key_num) {
      key = String(task.key_num).trim();
    }
    if (!key && task.task_number) {
      key = String(task.task_number).trim();
    }

    var title = String(task.title || '').trim();
    var brand = '';
    if (window.CRM && window.CRM.config && window.CRM.config.brandName) {
      brand = String(window.CRM.config.brandName).trim();
    }
    if (!brand && window.CRM && window.CRM.i18n && typeof window.CRM.i18n.t === 'function') {
      brand = String(window.CRM.i18n.t('app.name', 'TropaTT')).trim();
    }
    if (!brand) {
      brand = 'TropaTT';
    }

    var fullTitle = '';
    if (key && title) {
      fullTitle = '[' + key + '] ' + title + ' — ' + brand;
    } else if (title) {
      fullTitle = title + ' — ' + brand;
    } else if (key) {
      fullTitle = '[' + key + '] — ' + brand;
    }
    if (fullTitle) {
      document.title = fullTitle;
    }
  }

  function renderTaskDetailOverview() {
    if (!currentTask) return;

    var titleEl = document.querySelector('.crm-page-title');
    if (titleEl) titleEl.textContent = currentTask.title || titleEl.textContent;
    updateTaskDocumentTitle(currentTask);

    var subtitle = document.querySelector('.crm-subtitle');
    if (subtitle) {
      subtitle.textContent = window.CRM.i18n.t('js.br1.proekt_5', 'Проект: ') + (currentTask.project_title || '—')
        + window.CRM.i18n.t('js.br1.dedlayn_6', ' · Дедлайн: ') + (currentTask.due_at ? formatDate(currentTask.due_at) : window.CRM.i18n.t('js.br1.ne_zadan_4', 'не задан'));
    }

    // Problem 3: Parent task visibility in breadcrumbs & hero chips
    var parentBreadcrumb = document.getElementById('taskParentBreadcrumb');
    var parentBreadcrumbLink = document.getElementById('taskParentBreadcrumbLink');
    var parentPill = document.getElementById('taskParentPill');
    var parentPillText = document.getElementById('taskParentPillText');
    if (currentTask.parent_task_public_id) {
      var parentKey = currentTask.parent_task_key ? currentTask.parent_task_key + ' ' : '';
      var parentTitle = currentTask.parent_task_title || window.CRM.i18n.t('js.br1.parent_task', 'Родительская задача');
      var parentLabel = parentKey + parentTitle;
      var parentUrl = 'index.php?route=task-detail&task_public_id=' + encodeURIComponent(currentTask.parent_task_public_id);
      if (parentBreadcrumb && parentBreadcrumbLink) {
        parentBreadcrumbLink.href = parentUrl;
        parentBreadcrumbLink.textContent = parentLabel;
        parentBreadcrumb.classList.remove('d-none');
      }
      if (parentPill && parentPillText) {
        parentPill.href = parentUrl;
        parentPillText.textContent = parentLabel;
        parentPill.title = 'Родительская задача: ' + parentLabel;
        parentPill.classList.remove('d-none');
      }
    } else {
      if (parentBreadcrumb) parentBreadcrumb.classList.add('d-none');
      if (parentPill) parentPill.classList.add('d-none');
    }

    renderTaskMetaChips();
    renderTaskDescription(currentTask.description);
    renderTaskCustomFields(currentTask.custom_fields);
    renderTaskProgress(currentTask);
    renderTaskRiskBanner();
    window.CRM.currentTaskProjectId = currentTask.project_public_id || '';
    renderTaskSourceChat();
    renderTaskSidebarSummary();
  }

  // Task created from a chat message: show a link back to the dialogue.
  function renderTaskSourceChat() {
    var section = document.getElementById('taskSourceChatSection');
    if (!section || !currentTask) return;
    if (String(currentTask.source_type || '') !== 'chat') {
      section.classList.add('d-none');
      return;
    }

    var payload = null;
    var raw = currentTask.source_payload_json;
    if (raw) {
      try { payload = JSON.parse(raw); } catch (e) { payload = null; }
    }
    payload = payload || {};

    var chatPublicId = String(payload.chat_public_id || currentTask.source_id || '');
    var messagePublicId = String(payload.message_public_id || '');
    var chatTitle = String(payload.chat_title || '');
    var textEl = document.getElementById('taskSourceChatText');
    if (textEl && chatTitle) {
      textEl.textContent = window.CRM.i18n.t('task_detail.chat_source_text', 'Задача создана из сообщения в чате. Перейдите к диалогу, чтобы увидеть контекст.')
        + ' ' + window.CRM.i18n.t('task_detail.chat_source_chat', 'Чат: ') + chatTitle;
    }

    var link = document.getElementById('taskSourceChatLink');
    if (link) {
      var href = 'index.php?route=chat&id=' + encodeURIComponent(chatPublicId);
      if (messagePublicId) href += '&message=' + encodeURIComponent(messagePublicId);
      link.href = href;
    }

    section.classList.remove('d-none');
  }

  async function loadTaskCommentDraft(taskId) {
    try {
      var draftEnvelope = await window.CRM.api.request('api/v1/tasks/' + taskId + '/comment-draft');
      var draftBody = draftEnvelope && draftEnvelope.data && draftEnvelope.data.draft ? draftEnvelope.data.draft.body : '';
      var textArea = document.querySelector('#commentForm [name="comment_text"]');
      if (textArea && draftBody) {
        textArea.value = draftBody;
        refreshVisualEditors(document.getElementById('commentForm'), true);
      }
    } catch (draftError) {
      // Отсутствие черновика не является ошибкой.
    }
  }

  function bindTaskDetailDeferredLoads(taskId, canWorkTask, canEditTask) {
    var tabsNav = document.querySelector('.crm-task-tabs-nav');
    if (!tabsNav || tabsNav.dataset.deferredLoadsBound === '1') return;

    var loads = {};
    function loadForTab(target) {
      if (!target || loads[target]) return loads[target];

      var loader = null;
      if (target === '#detailSubtasks') {
        loader = function () { return loadSubtasks(taskId, canWorkTask, canEditTask); };
      } else if (target === '#detailChecklists') {
        loader = function () { return loadChecklists(taskId, canWorkTask); };
      } else if (target === '#detailComments') {
        loader = function () {
          return Promise.all([
            loadTaskCommentDraft(taskId),
            loadTaskComments(taskId).catch(function () { renderTaskComments([]); })
          ]);
        };
      } else if (target === '#detailWorklogs') {
        loader = function () { return loadTaskWorklogs(taskId); };
      } else if (target === '#detailFiles') {
        loader = function () { return loadTaskFiles(taskId); };
      } else if (target === '#detailActivity') {
        loader = function () { return loadTaskActivity(taskId); };
      } else if (target === '#detailDependencies') {
        loader = function () {
          if (window.CRM.pageApiBindings && typeof window.CRM.pageApiBindings.bindTaskDependencies === 'function') {
            window.CRM.pageApiBindings.bindTaskDependencies(taskId);
          }
          return Promise.resolve();
        };
      }

      if (!loader) return null;
      loads[target] = Promise.resolve().then(loader);
      return loads[target];
    }

    tabsNav.addEventListener('shown.bs.tab', function (event) {
      loadForTab(event.target && event.target.getAttribute('data-bs-target'));
    });
    tabsNav.dataset.deferredLoadsBound = '1';
    var initialTab = tabsNav.querySelector('.nav-link.active[data-bs-target]');
    loadForTab(initialTab && initialTab.getAttribute('data-bs-target'));

    openWorklogTabFromQuery(tabsNav, loadForTab);
  }

  /**
   * "Залогировать время" on the dashboard's actual-time card links to
   * `index.php?route=task-detail&task_public_id=<tsk_...>&worklog=1`. Landing on the
   * card's first tab would leave the user hunting for the time form, so the marker
   * activates the worklogs tab and expands the create form.
   */
  function wantsWorklogDeepLink() {
    try {
      var params = new URLSearchParams(window.location.search || '');
      var flag = String(params.get('worklog') || '').trim().toLowerCase();

      return flag === '1' || flag === 'true';
    } catch (error) {
      return false;
    }
  }

  /** Open the "add worklog" form through the existing toggle button. */
  function openWorklogCreateForm() {
    var form = document.getElementById('worklogCreateForm');
    var toggle = document.getElementById('worklogAddToggleBtn');
    if (!form || !toggle) return;

    if (form.classList.contains('d-none')) {
      // Routed through the button so the same state machine runs (worklogAddOpen,
      // draft reset) - a second code path into the form would drift from the button.
      toggle.click();
    }

    var hours = form.querySelector('input[name="hours_spent"]');
    if (hours && typeof hours.focus === 'function') hours.focus();
  }

  function openWorklogTabFromQuery(tabsNav, loadForTab) {
    if (!wantsWorklogDeepLink()) return;

    var worklogTab = tabsNav.querySelector('[data-bs-target="#detailWorklogs"]');
    if (!worklogTab) return;

    if (window.bootstrap && window.bootstrap.Tab) {
      window.bootstrap.Tab.getOrCreateInstance(worklogTab).show();
    } else {
      worklogTab.click();
    }

    // The form is rendered by the worklog flow, which runs once the tab's data has
    // loaded - opening it earlier would be undone by the next render.
    Promise.resolve(loadForTab('#detailWorklogs')).then(function () {
      window.requestAnimationFrame(openWorklogCreateForm);
    });
  }

  async function loadAndRenderTaskRelations(taskId, canEdit) {
    var container = document.getElementById('taskLinkedTasksList');
    var counter = document.getElementById('taskLinkedCounter');
    if (!container) return;

    try {
      var env = await window.CRM.api.request('api/v1/tasks/' + encodeURIComponent(taskId) + '/relations', { silent: true });
      var data = (env && env.data) || {};
      var groups = data.groups || {};

      var groupDefs = [
        { key: 'child_of', title: 'Родительская задача', icon: 'fa-solid fa-turn-up fa-rotate-90 text-secondary' },
        { key: 'parent_of', title: 'Подзадачи', icon: 'fa-solid fa-diagram-project text-secondary' },
        { key: 'blocking', title: 'Блокирует', icon: 'fa-solid fa-arrow-right text-danger' },
        { key: 'blocked_by', title: 'Блокируется', icon: 'fa-solid fa-arrow-left text-warning' },
        { key: 'relates_to', title: 'Связана с', icon: 'fa-solid fa-link text-primary' },
        { key: 'duplicates', title: 'Дублирует', icon: 'fa-regular fa-clone text-secondary' },
        { key: 'implements', title: 'Реализует', icon: 'fa-solid fa-check-double text-success' },
        { key: 'implemented_by', title: 'Реализуется в', icon: 'fa-solid fa-code text-info' },
        { key: 'causes', title: 'Причина для', icon: 'fa-solid fa-triangle-exclamation text-warning' },
        { key: 'caused_by', title: 'Вызвана', icon: 'fa-solid fa-bug text-danger' }
      ];

      var totalCount = 0;
      var html = '';

      groupDefs.forEach(function (g) {
        var items = groups[g.key];
        if (!Array.isArray(items) || items.length === 0) return;
        totalCount += items.length;

        html += '<div class="crm-linked-group mb-3">';
        html += '<div class="small fw-semibold text-muted text-uppercase mb-1 d-flex align-items-center gap-1"><i class="' + g.icon + '"></i> ' + escapeHtml(g.title) + ' <span class="badge text-bg-light border ms-1">' + items.length + '</span></div>';
        html += '<div class="list-group list-group-flush border rounded-2">';

        items.forEach(function (item) {
          var relId = escapeHtml(String(item.relation_public_id || ''));
          var itemTaskId = escapeHtml(String(item.task_public_id || ''));
          var itemKey = escapeHtml(String(item.task_key || itemTaskId));
          var itemTitle = escapeHtml(String(item.title || 'Без названия'));
          var statusCode = String(item.status_code || '');
          var statusTitle = item.status_title || statusLabel(statusCode);
          var bg = normalizeStatusColor(item.status_color) || statusColor(statusCode) || '#64748b';
          var textClr = statusTextColor(bg);
          var assignee = escapeHtml(String(item.assignee_name || ''));

          html += '<div class="list-group-item d-flex align-items-center justify-content-between py-2 px-3 gap-2">';
          html += '<div class="d-flex align-items-center gap-2 flex-grow-1 text-truncate">';
          html += '<a href="index.php?route=task-detail&task_public_id=' + encodeURIComponent(itemTaskId) + '" class="fw-bold text-decoration-none text-nowrap">' + itemKey + '</a>';
          html += '<a href="index.php?route=task-detail&task_public_id=' + encodeURIComponent(itemTaskId) + '" class="text-truncate text-body text-decoration-none">' + itemTitle + '</a>';
          html += '</div>';

          html += '<div class="d-flex align-items-center gap-2 flex-shrink-0">';
          html += '<span class="crm-badge" style="background-color:' + bg + ';color:' + textClr + ';border-color:' + bg + ';">' + escapeHtml(statusTitle) + '</span>';
          if (assignee) {
            html += '<span class="small text-muted d-none d-sm-inline"><i class="fa-regular fa-user me-1"></i>' + assignee + '</span>';
          }
          if (item.is_hierarchy) {
            html += '<span class="badge text-bg-light border text-muted small" title="Связь из структуры подзадач"><i class="fa-solid fa-sitemap me-1"></i>иерархия</span>';
          } else if (canEdit && relId) {
            html += '<button type="button" class="btn btn-sm btn-link text-danger p-0 ms-1" data-task-relation-delete="' + relId + '" title="Удалить связь" aria-label="Удалить связь"><i class="fa-regular fa-trash-can"></i></button>';
          }
          html += '</div>';
          html += '</div>';
        });

        html += '</div></div>';
      });

      if (counter) {
        counter.textContent = String(totalCount);
        counter.classList.toggle('d-none', totalCount === 0);
      }

      if (totalCount === 0) {
        container.innerHTML = '<div class="text-muted small py-1"><i class="fa-solid fa-link-slash me-1"></i> Связанных задач нет.</div>';
      } else {
        container.innerHTML = html;
      }
    } catch (e) {
      container.innerHTML = '<div class="text-muted small py-1">Связи не загружены.</div>';
    }
  }

  document.addEventListener('click', async function (e) {
    var delBtn = e.target.closest('[data-task-relation-delete]');
    if (!delBtn) return;
    var relId = delBtn.getAttribute('data-task-relation-delete');
    if (!relId) return;
    if (!window.confirm('Удалить эту связь между задачами?')) return;
    try {
      await window.CRM.api.request('api/v1/task-relations/' + encodeURIComponent(relId), { method: 'DELETE' });
      notify('Связь удалена');
      if (currentTask && currentTask.public_id) {
        loadAndRenderTaskRelations(currentTask.public_id, true);
      }
    } catch (err) {
      notify('Ошибка при удалении связи', 'error');
    }
  });

  function initTaskLinkRelationModal(taskId, canEditTask) {
    var openLinkBtn = document.getElementById('openLinkTaskBtn');
    var modalEl = document.getElementById('taskLinkRelationModal');
    if (!modalEl) return;

    if (openLinkBtn && openLinkBtn.dataset.boundRel !== '1') {
      openLinkBtn.dataset.boundRel = '1';
      openLinkBtn.addEventListener('click', function (e) {
        e.preventDefault();
        if (window.bootstrap) {
          window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }
      });
    }

    if (modalEl.dataset.relBound === '1') return;
    modalEl.dataset.relBound = '1';

    var form = document.getElementById('taskLinkRelationForm');
    var searchInput = document.getElementById('taskRelationSearchInput');
    var resultsBox = document.getElementById('taskRelationSearchResults');
    var targetTaskIdInput = document.getElementById('taskRelationTargetTaskId');
    var previewBox = document.getElementById('taskRelationSelectedPreview');
    var previewText = document.getElementById('taskRelationSelectedText');
    var clearBtn = document.getElementById('taskRelationClearSelectionBtn');
    var typeSelect = document.getElementById('taskRelationTypeSelect');
    var noteInput = document.getElementById('taskRelationNote');
    var submitBtn = document.getElementById('taskLinkRelationSubmitBtn');

    function resetForm() {
      if (searchInput) searchInput.value = '';
      if (targetTaskIdInput) targetTaskIdInput.value = '';
      if (noteInput) noteInput.value = '';
      if (resultsBox) {
        resultsBox.innerHTML = '';
        resultsBox.style.display = 'none';
      }
      if (previewBox) previewBox.classList.add('d-none');
      if (previewText) previewText.textContent = '';
      if (typeSelect) typeSelect.value = 'relates_to';
      if (submitBtn) submitBtn.disabled = false;
    }

    modalEl.addEventListener('show.bs.modal', function () {
      resetForm();
    });

    modalEl.addEventListener('shown.bs.modal', function () {
      if (searchInput) searchInput.focus();
    });

    if (clearBtn) {
      clearBtn.addEventListener('click', function (e) {
        e.preventDefault();
        if (targetTaskIdInput) targetTaskIdInput.value = '';
        if (searchInput) {
          searchInput.value = '';
          searchInput.focus();
        }
        if (previewBox) previewBox.classList.add('d-none');
        if (previewText) previewText.textContent = '';
      });
    }

    var searchTimer = null;
    if (searchInput && resultsBox) {
      searchInput.addEventListener('input', function () {
        clearTimeout(searchTimer);
        var q = (this.value || '').trim();
        if (targetTaskIdInput && targetTaskIdInput.value && previewText && !this.value.includes(previewText.textContent)) {
          targetTaskIdInput.value = '';
          if (previewBox) previewBox.classList.add('d-none');
        }

        if (q.length < 2) {
          resultsBox.innerHTML = '';
          resultsBox.style.display = 'none';
          return;
        }

        resultsBox.innerHTML = '<div class="p-2 text-muted small"><i class="fa-solid fa-spinner fa-spin me-1"></i> Поиск задач...</div>';
        resultsBox.style.display = 'block';

        searchTimer = setTimeout(async function () {
          try {
            var res = await window.CRM.api.request('api/v1/task-relations/search-tasks', {
              query: { q: q, limit: 10 },
              silent: true
            });
            var items = (res && res.data && res.data.items) || [];
            items = items.filter(function (it) {
              return String(it.public_id || '') !== String(taskId);
            });

            if (items.length === 0) {
              resultsBox.innerHTML = '<div class="p-2 text-muted small"><i class="fa-solid fa-circle-info me-1"></i> Задачи не найдены</div>';
              return;
            }

            var html = '';
            items.forEach(function (it) {
              var pId = escapeHtml(String(it.public_id || ''));
              var key = escapeHtml(String(it.task_key || pId));
              var title = escapeHtml(String(it.title || 'Без названия'));
              var sc = String(it.status_code || '');
              var sl = escapeHtml(it.status_title || statusLabel(sc));
              var bg = normalizeStatusColor(it.status_color) || statusColor(sc) || '#64748b';
              var tc = statusTextColor(bg);

              html += '<button type="button" class="list-group-item list-group-item-action py-2 px-3 d-flex align-items-center justify-content-between gap-2" data-task-pid="' + pId + '" data-task-key="' + key + '" data-task-title="' + title + '">';
              html += '<div class="text-truncate text-start"><strong class="me-1 text-primary">' + key + '</strong> ' + title + '</div>';
              html += '<span class="crm-badge flex-shrink-0" style="background-color:' + bg + ';color:' + tc + ';border-color:' + bg + ';">' + sl + '</span>';
              html += '</button>';
            });

            resultsBox.innerHTML = html;
          } catch (e) {
            resultsBox.innerHTML = '<div class="p-2 text-danger small">Ошибка поиска</div>';
          }
        }, 250);
      });

      resultsBox.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-task-pid]');
        if (!btn) return;
        e.preventDefault();
        var pId = btn.getAttribute('data-task-pid');
        var key = btn.getAttribute('data-task-key');
        var title = btn.getAttribute('data-task-title');

        if (targetTaskIdInput) targetTaskIdInput.value = pId;
        if (searchInput) searchInput.value = key ? (key + ': ' + title) : title;
        if (previewText) previewText.textContent = (key ? key + ' — ' : '') + title;
        if (previewBox) previewBox.classList.remove('d-none');
        resultsBox.innerHTML = '';
        resultsBox.style.display = 'none';
      });

      document.addEventListener('click', function (e) {
        if (!modalEl.contains(e.target)) return;
        if (e.target !== searchInput && !resultsBox.contains(e.target)) {
          resultsBox.style.display = 'none';
        }
      });
    }

    if (form) {
      form.addEventListener('submit', async function (e) {
        if (e.defaultPrevented) return;
        if (window.CRM && window.CRM.VisualEditor) {
          if (typeof window.CRM.VisualEditor.hasPendingUploads === 'function' && window.CRM.VisualEditor.hasPendingUploads(form)) {
            e.preventDefault();
            notify(window.CRM.i18n ? window.CRM.i18n.t('visual_editor.wait_for_uploads', 'Пожалуйста, дождитесь окончания загрузки изображений...') : 'Пожалуйста, дождитесь окончания загрузки изображений...', 'warning');
            return;
          }
          if (typeof window.CRM.VisualEditor.hasUploadErrors === 'function' && window.CRM.VisualEditor.hasUploadErrors(form)) {
            e.preventDefault();
            notify(window.CRM.i18n ? window.CRM.i18n.t('visual_editor.resolve_upload_errors', 'Пожалуйста, повторите загрузку или удалите ошибочное изображение') : 'Пожалуйста, повторите загрузку или удалите ошибочное изображение', 'warning');
            return;
          }
        }
        e.preventDefault();
        var targetPid = (targetTaskIdInput && targetTaskIdInput.value ? targetTaskIdInput.value.trim() : '');
        var typedVal = (searchInput && searchInput.value ? searchInput.value.trim() : '');
        var relType = (typeSelect && typeSelect.value ? typeSelect.value.trim() : 'relates_to');
        var note = (noteInput && noteInput.value ? noteInput.value.trim() : '');

        var body = {
          relation_type: relType,
          note: note
        };

        if (targetPid) {
          body.target_task_public_id = targetPid;
        } else if (typedVal) {
          var keyMatch = typedVal.match(/^([A-Z0-9_\-]+-\d+)/i) || typedVal.match(/^(tsk_[a-z0-9]+)/i);
          if (keyMatch) {
            body.target_task_key = keyMatch[1];
          } else {
            body.target_task_key = typedVal;
          }
        } else {
          notify('Выберите задачу для создания связи', 'warning');
          return;
        }

        if (submitBtn) submitBtn.disabled = true;

        try {
          await window.CRM.api.request('api/v1/tasks/' + encodeURIComponent(taskId) + '/relations', {
            method: 'POST',
            body: body
          });

          notify('Связь добавлена');
          if (window.bootstrap) {
            var inst = window.bootstrap.Modal.getInstance(modalEl);
            if (inst) inst.hide();
          }

          loadAndRenderTaskRelations(taskId, canEditTask);

          if (relType === 'parent_of' || relType === 'child_of') {
            loadInitialTaskDeliverables(taskId, true, canEditTask);
          }
        } catch (err) {
          var msg = (err && (err.message || (err.error && err.error.message))) || 'Не удалось создать связь';
          if (err && err.error && err.error.code === 'TASK_RELATION_ALREADY_EXISTS') {
            msg = 'Эта связь уже существует';
          } else if (err && err.error && err.error.code === 'TASK_RELATION_CYCLE_DETECTED') {
            msg = 'Нельзя создать связь: обнаружен циклический граф зависимостей';
          } else if (err && err.error && err.error.code === 'TASK_RELATION_SELF_LINK_FORBIDDEN') {
            msg = 'Нельзя связать задачу с самой собой';
          }
          notify(msg, 'error');
        } finally {
          if (submitBtn) submitBtn.disabled = false;
        }
      });
    }
  }

  async function loadInitialTaskDeliverables(taskId, canWorkTask, canEditTask) {
    try {
      var results = await Promise.all([
        window.CRM.api.request('api/v1/tasks/' + taskId + '/subtasks', { silent: true }).catch(function () { return null; }),
        window.CRM.api.request('api/v1/tasks/' + taskId + '/checklists', { silent: true }).catch(function () { return null; }),
        window.CRM.api.request('api/v1/tasks/' + taskId + '/comments', { silent: true }).catch(function () { return null; }),
        window.CRM.api.request('api/v1/worklogs', { query: { task_public_id: taskId, limit: 100 }, noCache: true, silent: true }).catch(function () { return null; }),
        window.CRM.api.request('api/v1/tasks/' + taskId + '/files', { silent: true }).catch(function () { return null; }),
        window.CRM.api.request('api/v1/tasks/' + encodeURIComponent(taskId) + '/activity', { query: { limit: 50 }, silent: true }).catch(function () { return null; })
      ]);
      if (results[0]) {
        currentTaskSubtasks = window.CRM.api.items(results[0]);
        setTaskTabCounter('detailSubtasksCounter', currentTaskSubtasks.length);
      }
      if (results[1]) {
        currentTaskChecklists = window.CRM.api.items(results[1]);
        setTaskTabCounter('detailChecklistsCounter', currentTaskChecklists.length);
      }
      if (results[2]) {
        var initialComments = window.CRM.api.items(results[2]);
        setTaskTabCounter('detailCommentsCounter', Array.isArray(initialComments) ? initialComments.length : 0);
        renderTaskComments(initialComments);
      }
      if (results[3]) {
        currentTaskWorklogs = window.CRM.api.items(results[3]);
        setTaskTabCounter('detailWorklogsCounter', Array.isArray(currentTaskWorklogs) ? currentTaskWorklogs.length : 0);
        renderWorklogs(currentTaskWorklogs);
      }
      if (results[4]) {
        currentTaskFiles = window.CRM.api.items(results[4]);
        setTaskTabCounter('detailFilesCounter', Array.isArray(currentTaskFiles) ? currentTaskFiles.length : 0);
        renderTaskFiles(currentTaskFiles);
      }
      if (results[5]) {
        var initialActivity = window.CRM.api.items(results[5]);
        setTaskTabCounter('detailActivityCounter', Array.isArray(initialActivity) ? initialActivity.length : 0);
      }
      if (window.CRM.pageApiBindings && typeof window.CRM.pageApiBindings.bindTaskDependencies === 'function') {
        window.CRM.pageApiBindings.bindTaskDependencies(taskId);
      } else {
        var depAttempts = 0;
        var depTimer = setInterval(function () {
          depAttempts++;
          if (window.CRM.pageApiBindings && typeof window.CRM.pageApiBindings.bindTaskDependencies === 'function') {
            clearInterval(depTimer);
            window.CRM.pageApiBindings.bindTaskDependencies(taskId);
          } else if (depAttempts > 30) {
            clearInterval(depTimer);
          }
        }, 100);
      }
      renderTaskProgress(currentTask);
    } catch (e) {
      // silent
    }
  }

  var TASK_TAB_DEFS = {
    subtasks: { code: 'subtasks', title: 'Подзадачи', target: '#detailSubtasks', counterId: 'detailSubtasksCounter', internalOnly: true },
    checklists: { code: 'checklists', title: 'Чеклисты', target: '#detailChecklists', counterId: 'detailChecklistsCounter', internalOnly: true },
    comments: { code: 'comments', title: 'Комментарии', target: '#detailComments', counterId: 'detailCommentsCounter', internalOnly: false },
    worklogs: { code: 'worklogs', title: 'Учет времени', target: '#detailWorklogs', counterId: 'detailWorklogsCounter', internalOnly: false },
    dependencies: { code: 'dependencies', title: 'Зависимости', target: '#detailDependencies', counterId: 'detailDependenciesCounter', internalOnly: true },
    files: { code: 'files', title: 'Файлы', target: '#detailFiles', counterId: 'detailFilesCounter', internalOnly: false },
    activity: { code: 'activity', title: 'История', target: '#detailActivity', counterId: 'detailActivityCounter', internalOnly: true },
    knowledge: { code: 'knowledge', title: 'База знаний', target: '#detailKnowledge', counterId: 'detailKnowledgeCounter', internalOnly: true }
  };
  var DEFAULT_TASK_TABS_ORDER = ['subtasks', 'checklists', 'comments', 'worklogs', 'dependencies', 'files', 'activity', 'knowledge'];
  var currentTaskTabsOrder = DEFAULT_TASK_TABS_ORDER.slice();

  function normalizeTabsOrder(list) {
    var valid = [];
    var seen = {};
    if (Array.isArray(list)) {
      list.forEach(function (code) {
        var c = String(code || '').trim();
        if (TASK_TAB_DEFS[c] && !seen[c]) {
          valid.push(c);
          seen[c] = true;
        }
      });
    }
    DEFAULT_TASK_TABS_ORDER.forEach(function (c) {
      if (!seen[c]) valid.push(c);
    });
    return valid;
  }

  async function loadTaskTabsOrder() {
    var cached = null;
    try {
      var rawLocal = localStorage.getItem('crm_task_tabs_order');
      if (rawLocal) {
        var parsedLocal = JSON.parse(rawLocal);
        if (Array.isArray(parsedLocal) && parsedLocal.length > 0) {
          cached = normalizeTabsOrder(parsedLocal);
        }
      }
    } catch (e) {}

    try {
      var pPref = window.CRM.api.request('api/v1/profile/preferences', { silent: true });
      var pSet = window.CRM.api.request('api/v1/settings/public', { silent: true });
      var results = await Promise.all([pPref, pSet]);
      var prefEnv = results[0];
      var setEnv = results[1];

      var prefs = (prefEnv && prefEnv.data && prefEnv.data.preferences) || {};
      if (prefs.tasks_tabs_order) {
        var raw = prefs.tasks_tabs_order;
        var parsed = Array.isArray(raw) ? raw : (typeof raw === 'string' ? JSON.parse(raw) : null);
        if (Array.isArray(parsed) && parsed.length > 0) {
          var resolved = normalizeTabsOrder(parsed);
          try { localStorage.setItem('crm_task_tabs_order', JSON.stringify(resolved)); } catch (e) {}
          return resolved;
        }
      }

      var items = (setEnv && setEnv.data && setEnv.data.items) || [];
      var sysTabOrder = items.find(function (it) { return it.name === 'tasks.tabs_order'; });
      if (sysTabOrder && sysTabOrder.value) {
        var rawVal = sysTabOrder.value;
        var parsedVal = Array.isArray(rawVal) ? rawVal : (typeof rawVal === 'string' ? JSON.parse(rawVal) : null);
        if (Array.isArray(parsedVal) && parsedVal.length > 0) {
          var resolvedGlobal = normalizeTabsOrder(parsedVal);
          try { localStorage.setItem('crm_task_tabs_order', JSON.stringify(resolvedGlobal)); } catch (e) {}
          return resolvedGlobal;
        }
      }
    } catch (e) {
      // fallback
    }

    if (cached) return cached;
    return DEFAULT_TASK_TABS_ORDER.slice();
  }

  function applyTaskTabsOrder(order) {
    currentTaskTabsOrder = order.slice();
    try { localStorage.setItem('crm_task_tabs_order', JSON.stringify(order)); } catch (e) {}
    var nav = document.getElementById('taskDetailTabsNav');
    var moreDropdown = document.getElementById('taskTabsMoreDropdown');
    var moreMenu = document.getElementById('taskTabsMoreMenu');
    if (!nav || !moreDropdown || !moreMenu) return;

    var isExternalUser = Boolean(window.CRM.api && window.CRM.api.getUser() && window.CRM.api.getUser().is_external);

    var tabNodes = {};
    document.querySelectorAll('[data-tab-code]').forEach(function (el) {
      var code = el.getAttribute('data-tab-code');
      if (code) tabNodes[code] = el;
    });

    var visibleCount = 0;
    var VISIBLE_LIMIT = 4;

    var currentActiveBtn = nav.querySelector('.nav-link.active') || moreMenu.querySelector('.dropdown-item.active');
    var currentActiveTarget = currentActiveBtn ? currentActiveBtn.getAttribute('data-bs-target') : null;

    order.forEach(function (code) {
      var node = tabNodes[code];
      if (!node) return;
      var def = TASK_TAB_DEFS[code];
      if (isExternalUser && def && def.internalOnly) {
        node.remove();
        return;
      }

      var btn = node.querySelector('button');
      if (visibleCount < VISIBLE_LIMIT) {
        node.className = 'nav-item';
        if (btn) {
          btn.className = 'nav-link';
          btn.removeAttribute('data-task-overflow-tab');
        }
        nav.insertBefore(node, moreDropdown);
        visibleCount += 1;
      } else {
        node.className = '';
        if (btn) {
          btn.className = 'dropdown-item';
          btn.setAttribute('data-task-overflow-tab', '1');
        }
        moreMenu.appendChild(node);
      }
    });

    var targetToActivate = currentActiveTarget;
    if (!targetToActivate) {
      for (var i = 0; i < order.length; i += 1) {
        var def = TASK_TAB_DEFS[order[i]];
        if (!isExternalUser || !def.internalOnly) {
          targetToActivate = def.target;
          break;
        }
      }
    }

    if (targetToActivate) {
      document.querySelectorAll('#taskDetailTabsNav .nav-link, #taskTabsMoreMenu .dropdown-item').forEach(function (b) {
        b.classList.remove('active');
      });
      document.querySelectorAll('.crm-content .tab-pane').forEach(function (pane) {
        pane.classList.remove('show', 'active');
      });
      var btnToActivate = document.querySelector('[data-bs-target="' + targetToActivate + '"]');
      if (btnToActivate) {
        btnToActivate.classList.add('active');
        if (btnToActivate.hasAttribute('data-task-overflow-tab')) {
          var moreBtn = document.getElementById('taskTabsMore');
          if (moreBtn) moreBtn.classList.add('active');
        }
      }
      var paneToActivate = document.querySelector(targetToActivate);
      if (paneToActivate) {
        paneToActivate.classList.add('show', 'active');
      }
    }
  }

  function bindTaskTabsConfigModal(canManageGlobal) {
    var openBtn = document.getElementById('taskTabsConfigBtn');
    var modalEl = document.getElementById('taskTabsConfigModal');
    var listEl = document.getElementById('taskTabsOrderList');
    var savePersonalBtn = document.getElementById('taskTabsSavePersonalBtn');
    var saveGlobalBtn = document.getElementById('taskTabsSaveGlobalBtn');
    var resetBtn = document.getElementById('taskTabsResetBtn');

    if (!modalEl || !listEl) return;

    if (saveGlobalBtn) {
      saveGlobalBtn.classList.toggle('d-none', !canManageGlobal);
    }

    var draftOrder = currentTaskTabsOrder.slice();

    function renderModalList() {
      listEl.innerHTML = draftOrder.map(function (code, idx) {
        var def = TASK_TAB_DEFS[code];
        if (!def) return '';
        var isFirst = idx === 0;
        var isLast = idx === draftOrder.length - 1;
        return '<li class="list-group-item d-flex align-items-center justify-content-between py-2 px-3" data-order-code="' + code + '">'
          + '<div class="d-flex align-items-center gap-2">'
          + '<span class="badge text-bg-secondary rounded-pill">' + (idx + 1) + '</span>'
          + '<span class="fw-semibold">' + escapeHtml(def.title) + '</span>'
          + (isFirst ? '<span class="badge bg-success-subtle text-success small ms-2">По умолчанию</span>' : '')
          + '</div>'
          + '<div class="d-flex align-items-center gap-1">'
          + '<button type="button" class="btn btn-sm btn-light border py-0 px-2" data-move-tab="up" data-idx="' + idx + '"' + (isFirst ? ' disabled' : '') + ' title="Выше"><i class="fa-solid fa-arrow-up"></i></button>'
          + '<button type="button" class="btn btn-sm btn-light border py-0 px-2" data-move-tab="down" data-idx="' + idx + '"' + (isLast ? ' disabled' : '') + ' title="Ниже"><i class="fa-solid fa-arrow-down"></i></button>'
          + '</div>'
          + '</li>';
      }).join('');
    }

    if (openBtn && openBtn.dataset.bound !== '1') {
      openBtn.dataset.bound = '1';
      openBtn.addEventListener('click', function () {
        draftOrder = currentTaskTabsOrder.slice();
        renderModalList();
        if (window.bootstrap) {
          window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }
      });
    }

    if (listEl.dataset.bound !== '1') {
      listEl.dataset.bound = '1';
      listEl.addEventListener('click', function (e) {
        var moveUpBtn = e.target.closest('[data-move-tab="up"]');
        var moveDownBtn = e.target.closest('[data-move-tab="down"]');
        if (moveUpBtn) {
          var idx = Number(moveUpBtn.getAttribute('data-idx'));
          if (idx > 0) {
            var temp = draftOrder[idx - 1];
            draftOrder[idx - 1] = draftOrder[idx];
            draftOrder[idx] = temp;
            renderModalList();
          }
        } else if (moveDownBtn) {
          var idx = Number(moveDownBtn.getAttribute('data-idx'));
          if (idx < draftOrder.length - 1) {
            var temp = draftOrder[idx + 1];
            draftOrder[idx + 1] = draftOrder[idx];
            draftOrder[idx] = temp;
            renderModalList();
          }
        }
      });
    }

    if (savePersonalBtn && savePersonalBtn.dataset.bound !== '1') {
      savePersonalBtn.dataset.bound = '1';
      savePersonalBtn.addEventListener('click', async function () {
        savePersonalBtn.disabled = true;
        try {
          await window.CRM.api.request('api/v1/profile/preferences', {
            method: 'PATCH',
            body: { preferences: { tasks_tabs_order: draftOrder } }
          });
          notify('Порядок закладок сохранён в ваш профиль');
          applyTaskTabsOrder(draftOrder);
          if (window.bootstrap) window.bootstrap.Modal.getOrCreateInstance(modalEl).hide();
        } catch (err) {
          notify('Не удалось сохранить настройки', 'error');
        } finally {
          savePersonalBtn.disabled = false;
        }
      });
    }

    if (saveGlobalBtn && saveGlobalBtn.dataset.bound !== '1') {
      saveGlobalBtn.dataset.bound = '1';
      saveGlobalBtn.addEventListener('click', async function () {
        saveGlobalBtn.disabled = true;
        try {
          await window.CRM.api.request('api/v1/settings/tasks.tabs_order', {
            method: 'PATCH',
            body: { value: draftOrder }
          });
          notify('Порядок закладок сохранён для всех пользователей');
          applyTaskTabsOrder(draftOrder);
          if (window.bootstrap) window.bootstrap.Modal.getOrCreateInstance(modalEl).hide();
        } catch (err) {
          notify('Не удалось сохранить глобальные настройки', 'error');
        } finally {
          saveGlobalBtn.disabled = false;
        }
      });
    }

    if (resetBtn && resetBtn.dataset.bound !== '1') {
      resetBtn.dataset.bound = '1';
      resetBtn.addEventListener('click', async function () {
        resetBtn.disabled = true;
        try {
          try { localStorage.removeItem('crm_task_tabs_order'); } catch (e) {}
          await window.CRM.api.request('api/v1/profile/preferences', {
            method: 'PATCH',
            body: { preferences: { tasks_tabs_order: null } }
          });
          var fallbackOrder = await loadTaskTabsOrder();
          draftOrder = fallbackOrder.slice();
          applyTaskTabsOrder(draftOrder);
          renderModalList();
          notify('Порядок закладок сброшен к умолчанию');
          if (window.bootstrap) window.bootstrap.Modal.getOrCreateInstance(modalEl).hide();
        } catch (err) {
          notify('Не удалось сбросить настройки', 'error');
        } finally {
          resetBtn.disabled = false;
        }
      });
    }
  }

  async function initTaskDetailFlow() {
    var statusBadge = document.getElementById('taskStatusBadge');
    if (!statusBadge) return;

    bindTaskTabOverflowNavigation();

    var taskId = await resolveTaskForDetail();
    if (!taskId) {
      notify(window.CRM.i18n.t('js.br1.ne_udalos_opredelit_zadachu_dlya_kartochki', 'Не удалось определить задачу для карточки'), 'warning');
      return;
    }

    try {
      var taskEnvelope = await window.CRM.api.request('api/v1/tasks/' + taskId);
      currentTask = mergeTaskState(extractTaskPayload(taskEnvelope));
      renderTaskDetailOverview();
    } catch (error) {
      var envelopeError = error && error.envelope ? error.envelope : null;
      var errorMessage = (envelopeError && envelopeError.message) || window.CRM.i18n.t('js.br1.ne_udalos_zagruzit_kartochku_zadachi', 'Не удалось загрузить карточку задачи');
      var notFound = envelopeError && (envelopeError.status === 404 || envelopeError.code === 'TASK_NOT_FOUND');
      var titleEl = document.querySelector('.crm-task-page-head .crm-page-title') || document.querySelector('.crm-page-title');
      var subtitleEl = document.querySelector('.crm-task-page-head .crm-subtitle') || document.querySelector('.crm-subtitle');
      if (titleEl) {
        titleEl.removeAttribute('data-i18n');
        titleEl.textContent = notFound
          ? window.CRM.i18n.t('task_detail.not_found_title', 'Задача не найдена')
          : window.CRM.i18n.t('js.br1.ne_udalos_zagruzit_kartochku_zadachi', 'Не удалось загрузить карточку задачи');
      }
      if (subtitleEl) {
        subtitleEl.removeAttribute('data-i18n');
        subtitleEl.textContent = notFound
          ? window.CRM.i18n.t('task_detail.not_found_subtitle', 'Возможно, задача удалена или у вас нет доступа к ней.')
          : errorMessage;
      }
      notify(errorMessage, 'error');
      return;
    }

    var canEditTask = false;
    var canWorkTask = false;

    var pRef = loadTaskReferenceData();
    var pTags = loadTaskTags(taskId);
    var pProj = loadProjectForTask();
    var pCustom = (currentTask && (!currentTask.custom_fields || !Array.isArray(currentTask.custom_fields)))
      ? loadAndRenderTaskCustomFields(taskId)
      : Promise.resolve();
    var pTabs = loadTaskTabsOrder();

    await Promise.all([pRef, pTags, pProj, pCustom]);

    if (currentTask) {
      currentUserPublicId = getCurrentUserPublicId();
      if (!currentUserPublicId) {
        try {
          var meEnvelope = await window.CRM.api.me();
          var meUser = meEnvelope && meEnvelope.data ? meEnvelope.data.user : null;
          currentUserPublicId = meUser && meUser.public_id ? String(meUser.public_id) : '';
        } catch (e) {
          currentUserPublicId = '';
        }
      }

      if (currentProject && currentProject.manager_user_public_id) {
        currentTask.project_manager_user_public_id = currentProject.manager_user_public_id;
        currentTask.project_manager_name = currentProject.manager_user_name || currentTask.project_manager_name;
      }

      var userObj = window.CRM.api && typeof window.CRM.api.getUser === 'function' ? window.CRM.api.getUser() : null;
      var isRoot = !!(userObj && userObj.is_root);
      var isAdmin = (window.CRM.api && typeof window.CRM.api.hasRole === 'function')
        ? (window.CRM.api.hasRole('admin') || window.CRM.api.hasRole('superadmin'))
        : (userObj && Array.isArray(userObj.roles) && (userObj.roles.indexOf('admin') !== -1 || userObj.roles.indexOf('superadmin') !== -1));
      var hasTaskManage = (window.CRM.api && typeof window.CRM.api.hasPermission === 'function')
        ? (window.CRM.api.hasPermission('task.manage') || window.CRM.api.hasPermission('system.manage'))
        : false;
      var canManageTasks = isRoot || isAdmin || hasTaskManage;
      var isExternalGuest = Boolean(userObj && userObj.is_external);
      var isAuthor = !isExternalGuest
        && currentUserPublicId !== ''
        && currentTask.creator_user_public_id
        && currentUserPublicId === String(currentTask.creator_user_public_id);
      var isAssignee = !isExternalGuest
        && currentUserPublicId !== ''
        && currentTask.assignee_user_public_id
        && currentUserPublicId === String(currentTask.assignee_user_public_id);
      canEditTask = isAuthor || canManageTasks;
      canWorkTask = isAuthor || isAssignee || canManageTasks;
      currentTaskPermissions = {
        canEditIdentity: canEditTask,
        canEditWorkflow: canWorkTask,
        canEditAssignment: canEditTask,
        canEditProject: canEditTask,
        canEditTags: canEditTask,
        canWorkItems: canWorkTask
      };
      setTaskEditAvailability(Boolean(canEditTask));
      applyTaskInlinePermissions(currentTaskPermissions);
      bindTaskInlineEditors(taskId);

      renderTaskDetailOverview();

      bindSubtaskFlow(taskId, canWorkTask, canEditTask);
      bindChecklistFlow(taskId, canWorkTask);

      // Jira-style Linked Tasks
      loadAndRenderTaskRelations(taskId, canEditTask);

      // Initial lightweight background fetch of deliverables (subtasks and checklists)
      loadInitialTaskDeliverables(taskId, canWorkTask, canEditTask);

      // Configurable task tabs
      var tabOrder = await pTabs;
      applyTaskTabsOrder(tabOrder);
      bindTaskTabsConfigModal(canManageTasks);

      initTaskLinkRelationModal(taskId, canEditTask);
    }

    await loadTaskCollaborationState(taskId);

    bindTaskStatusButtons(taskId);
    bindTaskCommentFlow(taskId);
    bindTaskFileUpload(taskId);
    bindTaskEditFlow(taskId);
    bindTaskDetailDelete(taskId);
    populateWorklogActivitySelects(currentTask && currentTask.activity_code);
    bindTaskWorklogFlow(taskId);
    bindTaskTimerFlow(taskId);
    bindTaskAiSummaryFlow(taskId);
    bindTaskDetailDeferredLoads(taskId, canWorkTask, canEditTask);
  }

  // The "Delete" item of the card actions menu opens the shared confirmation
  // modal, but the handler that submits it lives in bindTaskBulkDelete() and is
  // only bound on the tasks list route (there it hangs off #bulkActionsBar,
  // which this page does not render). Without this binding confirming used to
  // do nothing, so the task silently survived its own delete dialog.
  function bindTaskDetailDelete(taskId) {
    var menu = document.querySelector('[data-task-actions-menu]');
    var modal = document.getElementById('deleteConfirmModal');
    var confirmBtn = document.getElementById('deleteConfirmSubmitBtn');
    if (!menu || !modal || !confirmBtn) return;
    var trigger = menu.querySelector('[data-confirm-delete]');
    if (!trigger) return;

    var titleNode = document.getElementById('deleteConfirmTitle');
    var bodyNode = document.getElementById('deleteConfirmBody');

    if (trigger.dataset.boundTaskDetailDelete !== '1') {
      trigger.addEventListener('click', function () {
        if (titleNode) {
          titleNode.textContent = window.CRM.i18n.t('js.pab.delete_task_q', 'Удалить задачу?');
        }
        if (bodyNode) {
          var taskLabel = window.CRM.i18n.t('js.pab.task', 'Task');
          var taskTitle = String((currentTask && currentTask.title) || taskLabel);
          bodyNode.textContent = window.CRM.i18n.t('js.pab.action_irreversible', 'Это действие необратимо.') + ' ' + taskLabel + ': «' + taskTitle + '».';
        }
        confirmBtn.dataset.taskDetailId = taskId;
        confirmBtn.dataset.deleteMode = 'task-detail';
      });
      trigger.dataset.boundTaskDetailDelete = '1';
    }

    if (confirmBtn.dataset.boundTaskDetailDelete !== '1') {
      confirmBtn.addEventListener('click', async function () {
        // The modal is shared: only act when this page's trigger opened it,
        // otherwise a future consumer of the modal would delete a task by
        // pressing its own confirm button.
        if (confirmBtn.dataset.deleteMode !== 'task-detail') return;
        var id = String(confirmBtn.dataset.taskDetailId || '').trim() || String(taskId || '').trim();
        if (!id) return;

        confirmBtn.disabled = true;
        try {
          await window.CRM.api.request('api/v1/tasks/' + encodeURIComponent(id), { method: 'DELETE' });
          if (window.bootstrap && window.bootstrap.Modal) {
            window.bootstrap.Modal.getOrCreateInstance(modal).hide();
          }
          notify(window.CRM.i18n.t('js.pab.task_deleted', 'Задача удалена'), 'success');
          window.location.href = 'index.php?route=tasks';
        } catch (error) {
          var deleteError = window.CRM.api.normalizeError(error, window.CRM.i18n.t('js.pab.error', 'Ошибка'));
          notify(window.CRM.api.formatErrorMessage(deleteError, { withRequestId: true }), 'error');
        } finally {
          confirmBtn.disabled = false;
          confirmBtn.dataset.deleteMode = '';
          confirmBtn.dataset.taskDetailId = '';
        }
      });
      confirmBtn.dataset.boundTaskDetailDelete = '1';
    }

    if (modal.dataset.taskDetailCleanupBound !== '1') {
      modal.addEventListener('hidden.bs.modal', function () {
        confirmBtn.disabled = false;
        confirmBtn.dataset.deleteMode = '';
        confirmBtn.dataset.taskDetailId = '';
      });
      modal.dataset.taskDetailCleanupBound = '1';
    }
  }

  function bindTaskTabOverflowNavigation() {
    var tabsNav = document.querySelector('.crm-task-tabs-nav');
    var moreButton = document.getElementById('taskTabsMore');
    if (!tabsNav || !moreButton || tabsNav.dataset.overflowBound === '1') return;

    tabsNav.addEventListener('shown.bs.tab', function (event) {
      var selected = event.target;
      var isOverflowTab = selected && selected.matches('[data-task-overflow-tab]');
      moreButton.classList.toggle('active', Boolean(isOverflowTab));
      if (isOverflowTab) {
        moreButton.setAttribute('aria-current', 'page');
      } else {
        moreButton.removeAttribute('aria-current');
      }
    });

    tabsNav.dataset.overflowBound = '1';
  }

  /* ==========================================================================
     CRM Native Custom Image Viewer & Zoom Overlay (Independent implementation)
     ========================================================================== */
  function showImageViewer(src, caption) {
    if (!src) return;
    var existing = document.getElementById('crmImageViewer') || document.getElementById('crmImageLightbox');
    if (existing) existing.remove();

    var overlay = document.createElement('div');
    overlay.id = 'crmImageViewer';
    overlay.className = 'crm-image-viewer crm-image-lightbox';
    overlay.setAttribute('role', 'dialog');
    overlay.setAttribute('aria-modal', 'true');
    overlay.setAttribute('aria-label', (window.CRM && window.CRM.i18n) ? window.CRM.i18n.t('js.image_viewer.view_image', 'Просмотр изображения') : 'Просмотр изображения');

    var toolbar = document.createElement('div');
    toolbar.className = 'crm-image-viewer-toolbar crm-image-viewer-header crm-image-lightbox-header';

    // Current zoom state
    var currentScale = 1;
    var isFitMode = true;
    var isDragging = false;
    var startX = 0;
    var startY = 0;
    var scrollLeft = 0;
    var scrollTop = 0;

    // Zoom In (+)
    var zoomInBtn = document.createElement('button');
    zoomInBtn.type = 'button';
    zoomInBtn.className = 'crm-image-viewer-btn crm-image-lightbox-btn';
    zoomInBtn.title = (window.CRM && window.CRM.i18n) ? window.CRM.i18n.t('js.image_viewer.zoom_in', 'Приблизить') : 'Приблизить';
    zoomInBtn.innerHTML = '<svg width="18" height="18" viewBox="0 0 16 16" fill="currentColor"><path d="M8 4a.5.5 0 0 1 .5.5v3h3a.5.5 0 0 1 0 1h-3v3a.5.5 0 0 1-1 0v-3h-3a.5.5 0 0 1 0-1h3v-3A.5.5 0 0 1 8 4z"/></svg>';

    // 1:1 Scale Toggle
    var zoomToggleBtn = document.createElement('button');
    zoomToggleBtn.type = 'button';
    zoomToggleBtn.className = 'crm-image-viewer-btn crm-image-lightbox-btn';
    zoomToggleBtn.title = (window.CRM && window.CRM.i18n) ? window.CRM.i18n.t('js.image_viewer.zoom_toggle', 'Масштаб 1:1 / По размеру экрана') : 'Масштаб 1:1 / По размеру экрана';
    zoomToggleBtn.innerHTML = '<span style="font-size:12px;font-weight:700;letter-spacing:-0.5px;">1:1</span>';

    // Zoom Out (-)
    var zoomOutBtn = document.createElement('button');
    zoomOutBtn.type = 'button';
    zoomOutBtn.className = 'crm-image-viewer-btn crm-image-lightbox-btn';
    zoomOutBtn.title = (window.CRM && window.CRM.i18n) ? window.CRM.i18n.t('js.image_viewer.zoom_out', 'Отдалить') : 'Отдалить';
    zoomOutBtn.innerHTML = '<svg width="18" height="18" viewBox="0 0 16 16" fill="currentColor"><path d="M4 8a.5.5 0 0 1 .5-.5h7a.5.5 0 0 1 0 1h-7A.5.5 0 0 1 4 8z"/></svg>';

    // Open original in new tab
    var openBtn = document.createElement('a');
    openBtn.href = src;
    openBtn.target = '_blank';
    openBtn.rel = 'noopener noreferrer';
    openBtn.className = 'crm-image-viewer-btn crm-image-lightbox-btn';
    openBtn.title = (window.CRM && window.CRM.i18n) ? window.CRM.i18n.t('js.image_viewer.open_new_tab', 'Открыть оригинал в новой вкладке') : 'Открыть оригинал в новой вкладке';
    openBtn.innerHTML = '<svg width="16" height="16" viewBox="0 0 16 16" fill="currentColor"><path fill-rule="evenodd" d="M8.636 3.5a.5.5 0 0 0-.5-.5H1.5A1.5 1.5 0 0 0 0 4.5v10A1.5 1.5 0 0 0 1.5 16h10a1.5 1.5 0 0 0 1.5-1.5V7.864a.5.5 0 0 0-1 0V14.5a.5.5 0 0 1-.5.5h-10a.5.5 0 0 1-.5-.5v-10a.5.5 0 0 1 .5-.5h6.636a.5.5 0 0 0 .5-.5z"/><path fill-rule="evenodd" d="M16 .5a.5.5 0 0 0-.5-.5h-5a.5.5 0 0 0 0 1h3.793L6.146 9.146a.5.5 0 1 0 .708.708L15 1.707V5.5a.5.5 0 0 0 1 0v-5z"/></svg>';

    // Close button
    var closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.className = 'crm-image-viewer-btn crm-image-lightbox-btn';
    closeBtn.title = (window.CRM && window.CRM.i18n) ? window.CRM.i18n.t('page.close', 'Закрыть') : 'Закрыть';
    closeBtn.setAttribute('aria-label', (window.CRM && window.CRM.i18n) ? window.CRM.i18n.t('page.close', 'Закрыть') : 'Закрыть');
    closeBtn.innerHTML = '<svg width="18" height="18" viewBox="0 0 16 16" fill="currentColor"><path d="M4.646 4.646a.5.5 0 0 1 .708 0L8 7.293l2.646-2.647a.5.5 0 0 1 .708.708L8.707 8l2.647 2.646a.5.5 0 0 1-.708.708L8 8.707l-2.646 2.647a.5.5 0 0 1-.708-.708L7.293 8 4.646 5.354a.5.5 0 0 1 0-.708z"/></svg>';

    toolbar.appendChild(zoomOutBtn);
    toolbar.appendChild(zoomToggleBtn);
    toolbar.appendChild(zoomInBtn);
    toolbar.appendChild(openBtn);
    toolbar.appendChild(closeBtn);

    var stage = document.createElement('div');
    stage.className = 'crm-image-viewer-stage crm-image-viewer-body crm-image-lightbox-body';

    var img = document.createElement('img');
    img.className = 'crm-image-viewer-img crm-image-lightbox-img';
    img.src = src;
    img.alt = caption || '';

    stage.appendChild(img);
    overlay.appendChild(toolbar);
    overlay.appendChild(stage);

    if (caption && caption.trim()) {
      var cap = document.createElement('div');
      cap.className = 'crm-image-viewer-caption crm-image-lightbox-caption';
      cap.textContent = caption.trim();
      overlay.appendChild(cap);
    }

    function applyScale() {
      if (isFitMode) {
        img.classList.remove('is-zoomed');
        img.style.transform = '';
        stage.style.cursor = '';
      } else {
        img.classList.add('is-zoomed');
        if (currentScale !== 1) {
          img.style.transform = 'scale(' + currentScale + ')';
        } else {
          img.style.transform = '';
        }
        stage.style.cursor = 'grab';
      }
    }

    function toggleZoom(e) {
      if (e) e.stopPropagation();
      isFitMode = !isFitMode;
      currentScale = 1;
      applyScale();
    }

    function zoomIn(e) {
      if (e) e.stopPropagation();
      if (isFitMode) {
        isFitMode = false;
        currentScale = 1.25;
      } else {
        currentScale = Math.min(currentScale * 1.25, 4.0);
      }
      applyScale();
    }

    function zoomOut(e) {
      if (e) e.stopPropagation();
      if (currentScale > 1.05) {
        currentScale = Math.max(currentScale / 1.25, 1);
        if (currentScale <= 1.05) {
          isFitMode = true;
          currentScale = 1;
        }
        applyScale();
      } else {
        isFitMode = true;
        currentScale = 1;
        applyScale();
      }
    }

    zoomToggleBtn.addEventListener('click', toggleZoom);
    zoomInBtn.addEventListener('click', zoomIn);
    zoomOutBtn.addEventListener('click', zoomOut);
    img.addEventListener('click', toggleZoom);

    // Mouse drag to pan when zoomed
    stage.addEventListener('mousedown', function (e) {
      if (isFitMode) return;
      if (e.target !== img && e.target !== stage) return;
      isDragging = true;
      startX = e.pageX - stage.offsetLeft;
      startY = e.pageY - stage.offsetTop;
      scrollLeft = stage.scrollLeft;
      scrollTop = stage.scrollTop;
      stage.style.cursor = 'grabbing';
      e.preventDefault();
    });

    window.addEventListener('mousemove', function (e) {
      if (!isDragging) return;
      e.preventDefault();
      var x = e.pageX - stage.offsetLeft;
      var y = e.pageY - stage.offsetTop;
      var walkX = (x - startX) * 1.5;
      var walkY = (y - startY) * 1.5;
      stage.scrollLeft = scrollLeft - walkX;
      stage.scrollTop = scrollTop - walkY;
    });

    window.addEventListener('mouseup', function () {
      if (!isDragging) return;
      isDragging = false;
      if (!isFitMode) stage.style.cursor = 'grab';
    });

    // Mouse wheel zoom
    stage.addEventListener('wheel', function (e) {
      if (e.ctrlKey || e.metaKey || !isFitMode) {
        e.preventDefault();
        if (e.deltaY < 0) {
          zoomIn(e);
        } else {
          zoomOut(e);
        }
      }
    }, { passive: false });

    function closeViewer() {
      overlay.classList.remove('is-open');
      document.body.style.overflow = '';
      document.removeEventListener('keydown', onKeyDown);
      setTimeout(function () {
        if (overlay.parentNode) overlay.parentNode.removeChild(overlay);
      }, 220);
    }

    closeBtn.addEventListener('click', function (e) {
      e.stopPropagation();
      closeViewer();
    });

    stage.addEventListener('click', function (e) {
      if (e.target === stage) {
        closeViewer();
      }
    });

    overlay.addEventListener('click', function (e) {
      if (e.target === overlay) {
        closeViewer();
      }
    });

    function onKeyDown(e) {
      if (e.key === 'Escape' || e.keyCode === 27) {
        closeViewer();
      } else if (e.key === '+' || e.key === '=') {
        zoomIn();
      } else if (e.key === '-' || e.key === '_') {
        zoomOut();
      } else if (e.key === '0') {
        isFitMode = true;
        currentScale = 1;
        applyScale();
      }
    }
    document.addEventListener('keydown', onKeyDown);

    document.body.appendChild(overlay);
    document.body.style.overflow = 'hidden';
    requestAnimationFrame(function () {
      overlay.classList.add('is-open');
    });
  }

  function initImageViewer() {
    if (document.body && document.body.dataset.imageViewerBound === '1') return;
    if (document.body) document.body.dataset.imageViewerBound = '1';

    document.addEventListener('click', function (e) {
      var targetImg = e.target.closest('img');
      if (!targetImg) return;

      // Do NOT trigger if inside an active editable visual editor
      var editor = targetImg.closest('.crm-ve-editor');
      if (editor && !editor.classList.contains('is-readonly')) {
        var editable = targetImg.closest('.crm-ve-content[contenteditable="true"]');
        if (editable) return; // Allow normal editor click/selection
      }

      // Check if target is inside content blocks or is an editor image
      var isContentImage = targetImg.closest(
        '#taskDescriptionContent, .crm-task-description-summary, #commentsList, .crm-comment-body, '
        + '[data-comment-body], .crm-file-thumb, .crm-ve-editor.is-readonly, .crm-ve-content[contenteditable="false"], '
        + '.crm-rich-text-content, .crm-task-deliverable-content, #taskKnowledgeContent, .crm-ve-image-block'
      ) || targetImg.classList.contains('crm-ve-image') || targetImg.classList.contains('crm-zoomable');

      if (!isContentImage) return;

      var parentA = targetImg.closest('a');
      var src = targetImg.currentSrc || targetImg.src || (parentA ? parentA.href : '');
      if (!src) return;

      var caption = '';
      var figure = targetImg.closest('figure, .crm-ve-image-figure, .crm-ve-image-block');
      if (figure) {
        var figCap = figure.querySelector('figcaption, .crm-ve-image-caption');
        if (figCap && figCap.textContent) {
          caption = figCap.textContent.trim();
        }
      }
      if (!caption) {
        caption = targetImg.alt || targetImg.title || (parentA ? parentA.title : '');
      }

      e.preventDefault();
      e.stopPropagation();
      showImageViewer(src, caption);
    }, false);
  }

  // Expose on CRM namespace
  window.CRM.showImageViewer = showImageViewer;
  window.CRM.initImageViewer = initImageViewer;
  window.CRM.ImageViewer = {
    open: showImageViewer,
    init: initImageViewer
  };

  // Backwards compatibility alias
  var initImageLightbox = initImageViewer;
  window.CRM.showImageLightbox = showImageViewer;
  window.CRM.initImageLightbox = initImageViewer;

  // Bind viewer click listener immediately so images on any loaded view are zoomable
  if (typeof document !== 'undefined') {
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', initImageViewer);
    } else {
      initImageViewer();
    }
  }

  function init() {
    initImageViewer();
    initLoginFlow();
    initPasswordResetRequestFlow();
    initPasswordResetConfirmFlow();
    initInvitationAcceptFlow();

    if (!window.CRM.api) {
      return;
    }

    bindLogoutButtons();
    enhanceFileInputs(document);
    observeFileInputs();

    // Bind modal flows and select enhancements IMMEDIATELY so that
    // user clicks on [data-open-modal] never encounter unbound forms or empty dictionaries,
    // regardless of session hydration network latency.
    initProjectCreateFlow();
    initTaskCreateFlow();
    initCalendarEventCreateFlow();
    enhanceClientSelects();
    enhanceProjectSelects();
    initQuickClientCreate();
    initQuickProjectCreate();

    ensureProtectedAccess();
    if (!enforceRoutePermission()) return;

    hydrateSessionUi().then(function () {
      if (!enforceRoutePermission()) return;
      applyPermissionVisibility();
      if (document.body.dataset.protected === '1' && window.CRM.ai && typeof window.CRM.ai.hydrateAvailability === 'function') {
        var knownIntents = Array.from(new Set(Object.keys(AI_INTENT_VISIBILITY_SELECTORS).map(function (selector) {
          return AI_INTENT_VISIBILITY_SELECTORS[selector];
        })));
        var aiAvailabilityHydrated = false;
        var hydrateAiAvailability = function () {
          if (aiAvailabilityHydrated) return;
          aiAvailabilityHydrated = true;
          window.CRM.ai.hydrateAvailability(knownIntents).finally(function () {
            applyPermissionVisibility();
          });
        };
        document.addEventListener('crm:page-data-ready', function () {
          window.setTimeout(hydrateAiAvailability, 1500);
        }, { once: true });
        window.setTimeout(hydrateAiAvailability, 12000);
      } else {
        window.setTimeout(function () {
          applyPermissionVisibility();
        }, 0);
      }
      initProjectCreateFlow();
      initTaskCreateFlow();
      initCalendarEventCreateFlow();
      enhanceClientSelects();
      enhanceProjectSelects();
      initQuickClientCreate();
      initQuickProjectCreate();
      if (window.CRM.navigation && typeof window.CRM.navigation.init === 'function') {
        var navInitPromise = window.CRM.navigation.init();
        // navigation.init() is async: it fetches the menu and only then builds
        // the topbar with the profile button. Re-apply the user name after it
        // resolves, otherwise the button is left with the default label.
        if (navInitPromise && typeof navInitPromise.finally === 'function') {
          navInitPromise
            .finally(function () {
              var syncedAfterNav = window.CRM.api && typeof window.CRM.api.getUser === 'function'
                ? window.CRM.api.getUser()
                : null;
              if (syncedAfterNav) {
                setSessionUiUser(syncedAfterNav);
              }
            })
            .catch(function () {
              // Menu fetch may fail on slow networks; the topbar fallback
              // labels are acceptable. Never surface an unhandled rejection.
            });
        }
      }
      initTopbarTaskTimer();
      var syncedUser = window.CRM.api && typeof window.CRM.api.getUser === 'function'
        ? window.CRM.api.getUser()
        : null;
      if (syncedUser) {
        setSessionUiUser(syncedUser);
      }
    });
    initTaskDetailFlow();

    if (document.body.dataset.protected === '1') {
      var permissionReapplyScheduled = false;
      var observer = new MutationObserver(function () {
        if (permissionReapplyScheduled) return;
        permissionReapplyScheduled = true;
        window.requestAnimationFrame(function () {
          permissionReapplyScheduled = false;
          applyPermissionVisibility();
        });
      });
      observer.observe(document.body, { childList: true, subtree: true });
    }
  }

  /* Expose init functions for late-bound modal injection (app.js calls these
     after injectGlobalOverlays() inserts the modal HTML into the DOM). */
  window.CRM._initTaskCreateFlow = initTaskCreateFlow;
  window.CRM._initProjectCreateFlow = initProjectCreateFlow;
  window.CRM._enhanceClientSelects = enhanceClientSelects;
  window.CRM._initQuickClientCreate = initQuickClientCreate;
  window.CRM._initQuickProjectCreate = initQuickProjectCreate;
  window.CRM.showImageViewer = showImageViewer;
  window.CRM.showImageLightbox = showImageViewer;

  return {
    init: init,
    notify: notify,
    showImageViewer: showImageViewer,
    showImageLightbox: showImageViewer,
    statusBadgeClass: statusBadgeClass,
    statusColor: statusColor,
    statusTextColor: statusTextColor,
    statusLabel: statusLabel,
    taskStatusBadgeHtml: taskStatusBadgeHtml,
    applyTaskStatusBadgeColor: applyTaskStatusBadgeColor,
    formatDate: formatDate,
    escapeHtml: escapeHtml,
    getProjectPublicIdFromUrl: getProjectPublicIdFromUrl,
    getTaskPublicIdFromUrl: getTaskPublicIdFromUrl,
    bindLogoutButtons: bindLogoutButtons,
    setSessionUiUser: setSessionUiUser
  };
})();
