/**
 * MCP observability dashboard: runs, conflicts, AI spend and telemetry export.
 * Uses the internal API client and renders only via DOM/textContent (CSP-safe).
 */
window.CRM = window.CRM || {};
window.CRM.observability = (function () {
  'use strict';

  var state = { hours: 24, loading: false, seq: 0 };

  function obsT(key, fallback) {
    if (window.CRM && window.CRM.i18n && typeof window.CRM.i18n.t === 'function') {
      return window.CRM.i18n.t('agent_observability.' + key, fallback || key);
    }
    return fallback || key;
  }

  function byId(id) { return document.getElementById(id); }

  function setText(id, text) {
    var el = byId(id);
    if (el) el.textContent = String(text == null ? '' : text);
  }

  function apiRequest(route, options) {
    var api = window.CRM && window.CRM.api;
    if (!api || typeof api.request !== 'function') {
      return Promise.reject(new Error(obsT('error_generic', 'Operation failed')));
    }
    return api.request(route, options || {});
  }

  function formatNumber(value) {
    var n = Number(value || 0);
    if (!Number.isFinite(n)) return '0';
    try { return n.toLocaleString(undefined); } catch (e) { return String(n); }
  }

  function formatCost(value) {
    var n = Number(value || 0);
    if (!Number.isFinite(n)) return '$0';
    return '$' + n.toFixed(6).replace(/0+$/, '').replace(/\.$/, '');
  }

  function formatDate(value) {
    if (!value) return '—';
    var raw = String(value).trim();
    var parsed = new Date(raw.indexOf('T') > -1 ? raw : raw.replace(' ', 'T') + 'Z');
    if (isNaN(parsed.getTime())) return raw;
    try { return parsed.toLocaleString(); } catch (e) { return raw; }
  }

  function clear(el) {
    while (el && el.firstChild) el.removeChild(el.firstChild);
  }

  function emptyRow(tbody, colspan, text) {
    clear(tbody);
    var tr = document.createElement('tr');
    var td = document.createElement('td');
    td.colSpan = colspan;
    td.className = 'crm-observability-empty';
    td.textContent = text;
    tr.appendChild(td);
    tbody.appendChild(tr);
  }

  function appendRow(tbody, values) {
    var tr = document.createElement('tr');
    values.forEach(function (value) {
      var td = document.createElement('td');
      td.textContent = String(value == null ? '' : value);
      tr.appendChild(td);
    });
    tbody.appendChild(tr);
  }

  function render(data) {
    var d = data && typeof data === 'object' ? data : {};
    var mcp = d.mcp || {};
    var conflicts = d.conflicts || {};
    var cost = d.cost || {};
    var runs = d.runs || {};
    var asyncTasks = d.async_tasks || {};
    setText('obsKpiMcp', formatNumber(mcp.calls));
    setText('obsKpiErrors', formatNumber(mcp.errors) + ' (' + (Number(mcp.error_rate || 0) * 100).toFixed(2) + '%)');
    setText('obsKpiConflicts', formatNumber(conflicts.total) + ' (' + (Number(conflicts.conflict_rate || 0) * 100).toFixed(2) + '%)');
    setText('obsKpiAi', formatNumber(cost.requests));
    setText('obsKpiTokens', formatNumber(cost.total_tokens));
    setText('obsKpiCost', formatCost(cost.estimated_cost_usd));
    var scope = d.scope || {};
    setText('obsScopeLabel', scope.root ? obsT('scope_all', 'All workspaces (root)') : obsT('scope_workspace', 'Workspace') + ': ' + String(scope.organization_public_id || '—'));

    var runsBody = byId('obsRunsBody');
    if (runsBody) {
      var latest = Array.isArray(runs.latest) ? runs.latest : [];
      if (!latest.length) {
        emptyRow(runsBody, 6, obsT('runs_empty', 'No MCP runs in this window.'));
      } else {
        clear(runsBody);
        latest.forEach(function (run) {
          appendRow(runsBody, [
            String(run.request_id || '—'),
            run.calls,
            run.errors,
            run.duration_ms,
            (Array.isArray(run.tools) ? run.tools.join(', ') : ''),
            formatDate(run.started_at)
          ]);
        });
      }
    }

    var toolsBody = byId('obsToolsBody');
    if (toolsBody) {
      var top = Array.isArray(mcp.top_tools) ? mcp.top_tools : [];
      if (!top.length) emptyRow(toolsBody, 3, obsT('tools_empty', 'No tool calls in this window.'));
      else {
        clear(toolsBody);
        top.forEach(function (tool) { appendRow(toolsBody, [tool.tool, tool.calls, tool.errors]); });
      }
    }

    var conflictsBody = byId('obsConflictsBody');
    if (conflictsBody) {
      var codes = conflicts.by_code && typeof conflicts.by_code === 'object' ? conflicts.by_code : {};
      var keys = Object.keys(codes);
      if (!keys.length) emptyRow(conflictsBody, 2, obsT('conflicts_empty', 'No optimistic-locking conflicts in this window.'));
      else {
        clear(conflictsBody);
        keys.forEach(function (code) { appendRow(conflictsBody, [code, codes[code]]); });
      }
    }

    var costBody = byId('obsCostBody');
    if (costBody) {
      var providers = Array.isArray(cost.by_provider) ? cost.by_provider : [];
      if (!providers.length) emptyRow(costBody, 4, obsT('cost_empty', 'No AI usage in this window.'));
      else {
        clear(costBody);
        providers.forEach(function (p) {
          appendRow(costBody, [p.provider_public_id || '—', p.requests, p.total_tokens, formatCost(p.estimated_cost_usd)]);
        });
      }
    }

    var asyncBody = byId('obsAsyncBody');
    if (asyncBody) {
      var statuses = asyncTasks.by_status && typeof asyncTasks.by_status === 'object' ? asyncTasks.by_status : {};
      var statusKeys = Object.keys(statuses);
      if (!statusKeys.length) emptyRow(asyncBody, 2, obsT('async_empty', 'No asynchronous MCP tasks in this window.'));
      else {
        clear(asyncBody);
        statusKeys.forEach(function (status) { appendRow(asyncBody, [status, statuses[status]]); });
      }
    }
  }

  function load() {
    var seq = ++state.seq;
    state.loading = true;
    setText('obsStatus', obsT('loading_panel', 'Loading observability data...'));
    return apiRequest('api/v1/ops/agent-observability', { query: { hours: state.hours }, noCache: true })
      .then(function (envelope) {
        if (seq !== state.seq) return;
        state.loading = false;
        var data = envelope && envelope.data ? envelope.data : {};
        render(data);
        setText('obsStatus', '');
      })
      .catch(function (error) {
        if (seq !== state.seq) return;
        state.loading = false;
        var message = error && error.message ? String(error.message) : obsT('error_generic', 'Operation failed');
        setText('obsStatus', obsT('error_load', 'Could not load observability data') + ': ' + message);
      });
  }

  function exportTelemetry(format) {
    var api = window.CRM && window.CRM.api;
    if (!api || typeof api.buildUrl !== 'function') return;
    var section = format === 'csv' ? 'mcp_ledger' : 'all';
    var url = api.buildUrl('api/v1/ops/agent-observability/export', {
      format: format,
      section: section,
      hours: state.hours,
      limit: 500
    });
    var headers = {};
    var token = typeof api.getToken === 'function' ? api.getToken() : '';
    if (token) headers.Authorization = 'Bearer ' + token;
    if (typeof api.getPreferredLocale === 'function') headers['X-Locale'] = api.getPreferredLocale();
    var org = typeof api.getOrganizationContext === 'function' ? api.getOrganizationContext() : '';
    if (org) headers['X-Organization-Id'] = org;
    setText('obsStatus', obsT('export_loading', 'Preparing export...'));
    fetch(url, { method: 'GET', headers: headers, credentials: 'same-origin' })
      .then(function (response) {
        if (!response.ok) throw new Error('HTTP ' + response.status);
        return response.blob();
      })
      .then(function (blob) {
        var downloadUrl = URL.createObjectURL(blob);
        var link = document.createElement('a');
        link.href = downloadUrl;
        link.download = 'tropatt-telemetry.' + format;
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
        setTimeout(function () { URL.revokeObjectURL(downloadUrl); }, 2000);
        setText('obsStatus', obsT('export_ready', 'Telemetry export downloaded.'));
      })
      .catch(function (error) {
        setText('obsStatus', obsT('export_failed', 'Export failed') + ': ' + (error && error.message ? error.message : ''));
      });
  }

  function isRunExpired(run) {
    var st = String((run && run.status) || '');
    if (st === 'completed' || st === 'failed' || st === 'cancelled') return false;
    var raw = String((run && run.expires_at) || '').trim();
    if (!raw) return false;
    var iso = raw.indexOf('T') !== -1 ? raw : raw.replace(' ', 'T') + 'Z';
    var ts = Date.parse(iso);
    return !isNaN(ts) && ts <= Date.now();
  }

  function renderStepsDetail(detailCell, steps) {
    clear(detailCell);
    if (!Array.isArray(steps) || !steps.length) {
      var empty = document.createElement('div');
      empty.className = 'small text-muted p-2';
      empty.textContent = obsT('steps_empty', 'No step metadata available.');
      detailCell.appendChild(empty);
      return;
    }
    var wrap = document.createElement('div');
    wrap.className = 'table-responsive p-2 bg-light-subtle';
    var tbl = document.createElement('table');
    tbl.className = 'table table-sm mb-0';
    var thead = document.createElement('thead');
    var htr = document.createElement('tr');
    [
      obsT('th_step_index', '#'),
      obsT('th_tool', 'Tool'),
      obsT('th_status', 'Status'),
      obsT('th_attempts', 'Attempts'),
      obsT('th_error_code', 'Error'),
      obsT('th_approval', 'Approval')
    ].forEach(function (label) {
      var th = document.createElement('th');
      th.textContent = label;
      htr.appendChild(th);
    });
    thead.appendChild(htr);
    tbl.appendChild(thead);
    var tb = document.createElement('tbody');
    steps.forEach(function (s) {
      var tr = document.createElement('tr');
      var errCode = s && s.error && s.error.code ? String(s.error.code) : '—';
      var vals = [
        String(Number((s && s.step_index) || 0) + 1),
        String((s && s.tool) || '—'),
        String((s && s.status) || '—'),
        String(Number((s && s.attempts) || 0)) + '/' + String(Number((s && s.max_attempts) || 1)),
        errCode
      ];
      vals.forEach(function (v, idx) {
        var td = document.createElement('td');
        if (idx === 1 || idx === 4) td.className = 'font-monospace small';
        td.textContent = v;
        tr.appendChild(td);
      });
      var apTd = document.createElement('td');
      var apId = s && s.approval_public_id ? String(s.approval_public_id).trim() : '';
      if (apId) {
        var link = document.createElement('a');
        link.className = 'font-monospace small';
        link.href = 'index.php?route=approvals';
        link.textContent = apId;
        apTd.appendChild(link);
      } else {
        apTd.textContent = '—';
      }
      tr.appendChild(apTd);
      tb.appendChild(tr);
    });
    tbl.appendChild(tb);
    wrap.appendChild(tbl);
    detailCell.appendChild(wrap);
  }

  function toggleRunSteps(publicId, tr, btn) {
    if (!publicId || !tr || !tr.parentNode) return;
    var next = tr.nextSibling;
    if (next && next.classList && next.classList.contains('obs-steps-row') && next.getAttribute('data-run-id') === publicId) {
      next.parentNode.removeChild(next);
      if (btn) btn.textContent = obsT('runs_action_steps', 'Steps');
      return;
    }
    var detailTr = document.createElement('tr');
    detailTr.className = 'obs-steps-row';
    detailTr.setAttribute('data-run-id', publicId);
    var detailTd = document.createElement('td');
    detailTd.colSpan = 6;
    detailTd.className = 'p-0';
    detailTd.textContent = obsT('loading_panel', 'Loading...');
    detailTr.appendChild(detailTd);
    tr.parentNode.insertBefore(detailTr, tr.nextSibling);
    if (btn) btn.textContent = obsT('runs_action_hide_steps', 'Hide');
    apiRequest('api/v1/agent-runs/' + encodeURIComponent(publicId), { noCache: true })
      .then(function (envelope) {
        var run = envelope && envelope.data && envelope.data.run ? envelope.data.run : {};
        renderStepsDetail(detailTd, run.steps || []);
      })
      .catch(function (error) {
        detailTd.className = 'small text-danger p-2';
        detailTd.textContent = error && error.message ? String(error.message) : obsT('error_generic', 'Operation failed');
      });
  }

  function renderRuns(items) {
    var body = byId('obsDurableRunsBody');
    if (!body) return;
    if (!Array.isArray(items) || !items.length) {
      emptyRow(body, 6, obsT('durable_runs_empty', 'No durable agent runs found.'));
      return;
    }
    clear(body);
    items.forEach(function (run) {
      var tr = document.createElement('tr');
      var expired = isRunExpired(run);
      var idCell = document.createElement('td');
      var titleDiv = document.createElement('div');
      titleDiv.textContent = String(run.title || '—');
      var idDiv = document.createElement('div');
      idDiv.className = 'small font-monospace text-muted';
      idDiv.textContent = String(run.public_id || '');
      idCell.appendChild(titleDiv);
      idCell.appendChild(idDiv);
      tr.appendChild(idCell);

      var statusCell = document.createElement('td');
      var stSpan = document.createElement('span');
      stSpan.textContent = String(run.status || '—');
      statusCell.appendChild(stSpan);
      if (expired) {
        var expBadge = document.createElement('span');
        expBadge.className = 'crm-badge warning ms-1 small';
        expBadge.textContent = obsT('runs_badge_expired', 'expired');
        statusCell.appendChild(expBadge);
      }
      tr.appendChild(statusCell);

      var stepCell = document.createElement('td');
      stepCell.textContent = String(Number(run.current_step || 0)) + '/' + String(Number(run.total_steps || 0));
      tr.appendChild(stepCell);

      var errCell = document.createElement('td');
      errCell.className = 'font-monospace small';
      errCell.textContent = run.last_error_code ? String(run.last_error_code) : '—';
      tr.appendChild(errCell);

      var updCell = document.createElement('td');
      updCell.className = 'small text-muted';
      updCell.textContent = String(run.updated_at || run.created_at || '—');
      tr.appendChild(updCell);

      var actCell = document.createElement('td');
      actCell.className = 'd-flex flex-wrap gap-1';
      var st = String(run.status || '');
      var rv = Number(run.row_version || 1);
      var pid = String(run.public_id || '');
      function addBtn(label, handler) {
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'btn btn-sm crm-btn-secondary';
        btn.textContent = label;
        btn.addEventListener('click', function () { handler(btn); });
        actCell.appendChild(btn);
      }
      addBtn(obsT('runs_action_steps', 'Steps'), function (btn) { toggleRunSteps(pid, tr, btn); });
      if (!expired && (st === 'pending' || st === 'waiting_approval' || st === 'running')) {
        addBtn(obsT('runs_action_tick', 'Tick'), function (btn) { runAction(pid, 'tick', rv, btn); });
        addBtn(obsT('runs_action_cancel', 'Cancel'), function (btn) { runAction(pid, 'cancel', rv, btn); });
      } else if (st === 'failed' || st === 'cancelled') {
        addBtn(obsT('runs_action_retry', 'Retry'), function (btn) { runAction(pid, 'retry', rv, btn); });
      }
      tr.appendChild(actCell);
      body.appendChild(tr);
    });
  }

  function loadConfigHealth() {
    var body = byId('obsConfigHealthBody');
    if (!body) return Promise.resolve();
    var meta = byId('obsConfigHealthMeta');
    var warnWrap = byId('obsConfigWarningsWrap');
    return apiRequest('api/v1/health/agent-config', { noCache: true })
      .then(function (envelope) {
        var cfg = envelope && envelope.data && envelope.data.config ? envelope.data.config : {};
        var checks = cfg.checks || {};
        var keys = checks.scoped_api_keys || checks.api_keys || {};
        if (meta) {
          meta.textContent = (cfg.profile ? String(cfg.profile) + ' · ' : '') + String(cfg.status || 'unknown');
        }
        clear(body);
        var rows = [
          [obsT('cfg_active_keys', 'Active API keys'), String(Number(keys.active_keys || 0)), 'info'],
          [obsT('cfg_unscoped_keys', 'Unscoped active keys'), String(Number(keys.unscoped_keys || 0)), Number(keys.unscoped_keys || 0) > 0 ? 'warning' : 'ok'],
          [obsT('cfg_keys_no_expiry', 'Active keys without TTL'), String(Number(keys.keys_without_expiry || 0)), Number(keys.keys_without_expiry || 0) > 0 ? 'warning' : 'ok'],
          [obsT('cfg_keys_no_binding', 'Active keys without resource binding'), String(Number(keys.keys_without_resource_binding || 0)), Number(keys.keys_without_resource_binding || 0) > 0 ? 'warning' : 'ok'],
          [obsT('cfg_keys_expired', 'Expired unrevoked keys'), String(Number(keys.expired_keys || 0)), Number(keys.expired_keys || 0) > 0 ? 'warning' : 'ok']
        ];
        rows.forEach(function (r) {
          var tr = document.createElement('tr');
          var c1 = document.createElement('td'); c1.textContent = r[0];
          var c2 = document.createElement('td'); c2.className = 'font-monospace'; c2.textContent = r[1];
          var c3 = document.createElement('td');
          var b = document.createElement('span');
          b.className = 'crm-badge ' + (r[2] === 'warning' ? 'warning' : (r[2] === 'ok' ? 'success' : 'info'));
          b.textContent = r[2] === 'warning' ? obsT('cfg_status_risk', 'risk') : (r[2] === 'ok' ? obsT('cfg_status_ok', 'ok') : obsT('cfg_status_info', 'info'));
          c3.appendChild(b);
          tr.appendChild(c1); tr.appendChild(c2); tr.appendChild(c3);
          body.appendChild(tr);
        });
        if (warnWrap) {
          var warnings = Array.isArray(cfg.warnings) ? cfg.warnings : [];
          clear(warnWrap);
          if (!warnings.length) {
            warnWrap.classList.add('d-none');
          } else {
            warnWrap.classList.remove('d-none');
            warnings.forEach(function (w) {
              var div = document.createElement('div');
              div.className = 'small text-muted mb-1';
              div.textContent = '[' + String(w.severity || 'warning') + '] ' + String(w.code || '') + ': ' + String(w.message || '');
              warnWrap.appendChild(div);
            });
          }
        }
      })
      .catch(function (error) {
        emptyRow(body, 3, error && error.message ? String(error.message) : obsT('error_load', 'Could not load'));
      });
  }

  function loadRuns() {
    var body = byId('obsDurableRunsBody');
    if (!body) return Promise.resolve();
    var filterEl = byId('obsRunsStatusFilter');
    var status = filterEl ? String(filterEl.value || '').trim() : '';
    var query = { limit: 20 };
    if (status) query.status = status;
    setText('obsRunsNotice', obsT('loading_panel', 'Loading...'));
    return apiRequest('api/v1/agent-runs', { query: query, noCache: true })
      .then(function (envelope) {
        var items = envelope && envelope.data && Array.isArray(envelope.data.items) ? envelope.data.items : [];
        renderRuns(items);
        setText('obsRunsNotice', '');
      })
      .catch(function (error) {
        emptyRow(body, 6, obsT('error_load', 'Could not load runs'));
        setText('obsRunsNotice', error && error.message ? String(error.message) : obsT('error_generic', 'Operation failed'));
      });
  }

  function runAction(publicId, action, rowVersion, btn) {
    if (!publicId) return;
    if (btn) btn.disabled = true;
    var payload = action === 'tick' ? { max_seconds: 5 } : { row_version: rowVersion };
    setText('obsRunsNotice', '');
    apiRequest('api/v1/agent-runs/' + encodeURIComponent(publicId) + '/' + action, { method: 'POST', body: payload })
      .then(function (envelope) {
        var code = envelope && envelope.data && envelope.data.tick_status ? String(envelope.data.tick_status) : action;
        setText('obsRunsNotice', publicId + ': ' + code);
        return loadRuns();
      })
      .catch(function (error) {
        setText('obsRunsNotice', error && error.message ? String(error.message) : obsT('error_generic', 'Operation failed'));
        if (btn) btn.disabled = false;
      });
  }

  function init() {
    var select = byId('obsHoursSelect');
    if (select) {
      state.hours = Math.max(1, Math.min(168, Number(select.value) || 24));
      select.addEventListener('change', function () {
        state.hours = Math.max(1, Math.min(168, Number(select.value) || 24));
        load();
      });
    }
    var refresh = byId('obsRefreshBtn');
    if (refresh) refresh.addEventListener('click', function () { load(); loadRuns(); loadConfigHealth(); });
    var jsonBtn = byId('obsExportJsonBtn');
    if (jsonBtn) jsonBtn.addEventListener('click', function () { exportTelemetry('json'); });
    var csvBtn = byId('obsExportCsvBtn');
    if (csvBtn) csvBtn.addEventListener('click', function () { exportTelemetry('csv'); });
    var runsFilter = byId('obsRunsStatusFilter');
    if (runsFilter) runsFilter.addEventListener('change', loadRuns);
    var runsRefresh = byId('obsRunsRefreshBtn');
    if (runsRefresh) runsRefresh.addEventListener('click', loadRuns);
    load();
    loadRuns();
    loadConfigHealth();
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();

  return { load: load, loadRuns: loadRuns, loadConfigHealth: loadConfigHealth, exportTelemetry: exportTelemetry };
})();
