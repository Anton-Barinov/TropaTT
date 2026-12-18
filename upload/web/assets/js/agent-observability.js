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
      statusCell.textContent = String(run.status || '—');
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
      function addBtn(label, action) {
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'btn btn-sm crm-btn-secondary';
        btn.textContent = label;
        btn.addEventListener('click', function () { runAction(pid, action, rv, btn); });
        actCell.appendChild(btn);
      }
      if (st === 'pending' || st === 'waiting_approval' || st === 'running') {
        addBtn(obsT('runs_action_tick', 'Tick'), 'tick');
        addBtn(obsT('runs_action_cancel', 'Cancel'), 'cancel');
      } else if (st === 'failed' || st === 'cancelled') {
        addBtn(obsT('runs_action_retry', 'Retry'), 'retry');
      } else {
        actCell.textContent = '—';
      }
      tr.appendChild(actCell);
      body.appendChild(tr);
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
    if (refresh) refresh.addEventListener('click', function () { load(); loadRuns(); });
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
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();

  return { load: load, loadRuns: loadRuns, exportTelemetry: exportTelemetry };
})();
