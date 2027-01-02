(function () {
  'use strict';

  var pollTimer = null;
  var initialized = false;
  var loading = false;

  function t(key, fallback) {
    if (window.CRM && window.CRM.i18n && typeof window.CRM.i18n.t === 'function') {
      return window.CRM.i18n.t('swarm.monitor.' + key, fallback || key);
    }
    return fallback || key;
  }

  function byId(id) {
    return document.getElementById(id);
  }

  function clear(el) {
    while (el && el.firstChild) {
      el.removeChild(el.firstChild);
    }
  }

  function setText(id, val) {
    var el = byId(id);
    if (el) {
      el.textContent = String(val == null ? '' : val);
    }
  }

  function setNotice(message, variant) {
    var el = byId('swarmMonitorNotice');
    if (!el) return;
    if (!message) {
      el.classList.add('d-none');
      el.textContent = '';
      return;
    }
    el.className = 'alert py-2 px-3 small mb-3 alert-' + (variant || 'secondary');
    el.textContent = String(message);
  }

  function apiRequest(route, options) {
    var api = window.CRM && window.CRM.api;
    if (!api || typeof api.request !== 'function') {
      return Promise.reject(new Error(t('error_load', 'Failed to load swarm monitor data.')));
    }
    return api.request(route, options || {});
  }

  function emptyTableRow(tbody, colspan, text) {
    clear(tbody);
    var tr = document.createElement('tr');
    var td = document.createElement('td');
    td.colSpan = colspan;
    td.className = 'text-muted small text-center py-3';
    td.textContent = text;
    tr.appendChild(td);
    tbody.appendChild(tr);
  }

  function renderRuns(runs) {
    var runsBody = byId('swarmMonitorRunsBody');
    if (!runsBody) return;
    if (!runs.length) {
      emptyTableRow(runsBody, 5, t('runs_empty', 'No swarm runs.'));
      return;
    }
    clear(runsBody);
    runs.forEach(function (r) {
      var tr = document.createElement('tr');

      var tdId = document.createElement('td');
      tdId.className = 'font-monospace small ps-3';
      tdId.textContent = String(r.swarm_run_id || '').slice(0, 12);
      tr.appendChild(tdId);

      var tdRepo = document.createElement('td');
      tdRepo.textContent = String(r.repo_scope || '');
      tr.appendChild(tdRepo);

      var tdStatus = document.createElement('td');
      var badge = document.createElement('span');
      var status = String(r.status || '');
      var badgeClass = status === 'active' ? 'bg-success' : (status === 'paused' ? 'bg-warning text-dark' : 'bg-secondary');
      badge.className = 'badge ' + badgeClass;
      badge.textContent = status;
      tdStatus.appendChild(badge);
      tr.appendChild(tdStatus);

      var tdCost = document.createElement('td');
      tdCost.textContent = String(r.cost_usd || '0');
      tr.appendChild(tdCost);

      var tdAct = document.createElement('td');
      tdAct.className = 'text-end pe-3 text-nowrap';
      var detailBtn = document.createElement('button');
      detailBtn.type = 'button';
      detailBtn.className = 'btn btn-sm btn-outline-secondary me-1';
      detailBtn.setAttribute('data-detail-run', String(r.swarm_run_id || ''));
      detailBtn.textContent = t('detail_btn', 'Details');
      tdAct.appendChild(detailBtn);
      if (status === 'active' || status === 'paused') {
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'btn btn-sm btn-outline-danger';
        btn.setAttribute('data-kill-run', String(r.swarm_run_id || ''));
        btn.textContent = t('kill_btn', 'Stop');
        tdAct.appendChild(btn);
      }
      tr.appendChild(tdAct);

      runsBody.appendChild(tr);
    });
  }

  function renderDecisions(decisions) {
    var decBody = byId('swarmMonitorDecisionsBody');
    if (!decBody) return;
    clear(decBody);
    if (!decisions.length) {
      var empty = document.createElement('div');
      empty.className = 'text-muted small';
      empty.textContent = t('decisions_empty', 'No open decisions.');
      decBody.appendChild(empty);
      return;
    }
    decisions.forEach(function (d) {
      var wrap = document.createElement('div');
      wrap.className = 'border-bottom pb-2 mb-2';

      var title = document.createElement('div');
      title.className = 'fw-semibold small';
      title.textContent = String(d.title || '');
      wrap.appendChild(title);

      var ctx = document.createElement('div');
      ctx.className = 'text-muted small';
      ctx.textContent = String(d.context || '');
      wrap.appendChild(ctx);

      var actions = document.createElement('div');
      var opts = [];
      try {
        opts = JSON.parse(d.options_json || '[]');
      } catch (e) {
        opts = [];
      }
      if (Array.isArray(opts)) {
        opts.forEach(function (o) {
          if (!o || !o.key) return;
          var btn = document.createElement('button');
          btn.type = 'button';
          btn.className = 'btn btn-sm btn-outline-primary me-1 mt-1';
          btn.setAttribute('data-resolve-decision', String(d.public_id || ''));
          btn.setAttribute('data-option-key', String(o.key));
          btn.textContent = String(o.label || o.key);
          actions.appendChild(btn);
        });
      }
      wrap.appendChild(actions);
      decBody.appendChild(wrap);
    });
  }

  function renderRoster(roster) {
    var rosterBody = byId('swarmMonitorRosterBody');
    if (!rosterBody) return;
    clear(rosterBody);
    if (!roster.length) {
      var empty = document.createElement('div');
      empty.className = 'text-muted small';
      empty.textContent = t('roster_empty', 'No registered workers.');
      rosterBody.appendChild(empty);
      return;
    }
    roster.forEach(function (w) {
      var row = document.createElement('div');
      row.className = 'd-flex justify-content-between align-items-center border-bottom py-1 small';

      var left = document.createElement('span');
      var dot = document.createElement('span');
      dot.className = 'badge me-2 ' + (w.is_online ? 'bg-success' : 'bg-secondary');
      dot.textContent = w.is_online ? t('status_online', 'online') : t('status_offline', 'offline');
      left.appendChild(dot);
      left.appendChild(document.createTextNode(String(w.agent_id || '')));
      row.appendChild(left);

      var right = document.createElement('span');
      right.className = 'text-muted';
      right.textContent = String(w.model || '');
      row.appendChild(right);

      rosterBody.appendChild(row);
    });
  }

  function loadOverview() {
    if (loading) return;
    loading = true;
    var refreshBtn = byId('swarmMonitorRefreshBtn');
    if (refreshBtn) refreshBtn.disabled = true;

    apiRequest('api/v1/swarm/overview', { timeoutMs: 15000 }).then(function (resp) {
      var data = (resp && resp.data) || {};
      var runs = Array.isArray(data.runs) ? data.runs : [];
      var roster = Array.isArray(data.roster) ? data.roster : [];
      var decisions = Array.isArray(data.decisions) ? data.decisions : [];
      var legacy = data.legacy_unscoped_audit && typeof data.legacy_unscoped_audit === 'object'
        ? data.legacy_unscoped_audit
        : null;

      setText('swarmStatActiveRuns', runs.filter(function (r) { return r.status === 'active'; }).length);
      setText('swarmStatOnlineWorkers', roster.filter(function (w) { return !!w.is_online; }).length);
      setText('swarmStatOpenDecisions', decisions.length);
      setText('swarmStatTriageQueue', Number(data.triage_blocked_count || 0));

      var banner = byId('swarmLegacyAuditBanner');
      if (banner) {
        var totalUnscoped = legacy ? Number(legacy.total_unscoped || 0) : 0;
        if (totalUnscoped > 0) {
          banner.classList.remove('d-none');
          banner.textContent = t('legacy_unscoped_warning', 'Unscoped legacy records (organization_id IS NULL): {count}')
            .replace('{count}', String(totalUnscoped));
        } else {
          banner.classList.add('d-none');
          banner.textContent = '';
        }
      }

      setNotice('', '');
      renderRuns(runs);
      renderDecisions(decisions);
      renderRoster(roster);
    }).catch(function (err) {
      var status = err && err.status ? Number(err.status) : 0;
      if (status === 403) {
        setNotice(t('error_forbidden', 'Access denied. Permission task.manage is required.'), 'warning');
      } else {
        setNotice(t('error_load', 'Failed to load swarm monitor data.'), 'danger');
      }
    }).finally(function () {
      loading = false;
      if (refreshBtn) refreshBtn.disabled = false;
    });
  }

  function stopPolling() {
    if (pollTimer !== null) {
      clearInterval(pollTimer);
      pollTimer = null;
    }
  }

  function renderRunDetail(data) {
    var card = byId('swarmRunDetailCard');
    var titleEl = byId('swarmRunDetailTitle');
    var bodyEl = byId('swarmRunDetailBody');
    if (!card || !bodyEl) return;
    var run = data && data.run ? data.run : {};
    var participants = Array.isArray(data && data.participants) ? data.participants : [];
    var claims = Array.isArray(data && data.path_claims) ? data.path_claims : [];
    var events = Array.isArray(data && data.recent_events) ? data.recent_events : [];

    card.classList.remove('d-none');
    if (titleEl) {
      titleEl.textContent = t('run_detail_heading', 'Run details') + ': ' + String(run.swarm_run_id || '').slice(0, 12);
    }
    clear(bodyEl);

    var meta = document.createElement('div');
    meta.className = 'mb-2 text-muted';
    meta.textContent = String(run.repo_scope || '') + ' · ' + String(run.status || '') + ' · $' + String(run.cost_usd || '0')
      + (run.budget_limit_usd != null ? (' / $' + String(run.budget_limit_usd)) : '')
      + (run.summary ? (' — ' + String(run.summary)) : '');
    bodyEl.appendChild(meta);

    var stats = document.createElement('div');
    stats.className = 'mb-2';
    stats.textContent = t('detail_counts', 'Participants') + ': ' + String(participants.length)
      + ' · ' + t('detail_claims', 'Path claims') + ': ' + String(claims.length)
      + ' · ' + t('detail_events', 'Recent events') + ': ' + String(events.length);
    bodyEl.appendChild(stats);

    if (claims.length) {
      var claimsWrap = document.createElement('div');
      claimsWrap.className = 'mb-2 font-monospace';
      claimsWrap.textContent = claims.map(function (c) {
        return String(c.normalized_path || '') + ' (' + String(c.agent_id || '') + ')';
      }).join(', ');
      bodyEl.appendChild(claimsWrap);
    }

    if (events.length) {
      var list = document.createElement('div');
      list.className = 'border-top pt-2';
      events.slice(0, 10).forEach(function (ev) {
        var row = document.createElement('div');
        row.className = 'mb-1';
        row.textContent = '[' + String(ev.event_kind || '') + '/' + String(ev.stage || '') + '] '
          + String(ev.agent_id || '') + ': ' + String(ev.body || '');
        list.appendChild(row);
      });
      bodyEl.appendChild(list);
    }
  }

  function init() {
    var root = byId('swarmMonitorRoot');
    if (!root || initialized) return;
    initialized = true;

    var detailClose = byId('swarmRunDetailCloseBtn');
    if (detailClose) {
      detailClose.addEventListener('click', function () {
        var card = byId('swarmRunDetailCard');
        var bodyEl = byId('swarmRunDetailBody');
        if (card) card.classList.add('d-none');
        if (bodyEl) clear(bodyEl);
      });
    }

    var refresh = byId('swarmMonitorRefreshBtn');
    if (refresh) {
      refresh.addEventListener('click', loadOverview);
    }

    root.addEventListener('click', function (ev) {
      var target = ev.target;
      if (!target || typeof target.closest !== 'function') return;

      var detailBtn = target.closest('[data-detail-run]');
      if (detailBtn) {
        var dRunId = detailBtn.getAttribute('data-detail-run');
        if (!dRunId) return;
        detailBtn.disabled = true;
        apiRequest('api/v1/swarm/runs/' + encodeURIComponent(dRunId), { method: 'GET' })
          .then(function (resp) {
            renderRunDetail(resp && resp.data ? resp.data : {});
          })
          .catch(function () {
            setNotice(t('error_load', 'Failed to load swarm run details.'), 'danger');
          })
          .finally(function () {
            detailBtn.disabled = false;
          });
        return;
      }

      var killBtn = target.closest('[data-kill-run]');
      if (killBtn) {
        var runId = killBtn.getAttribute('data-kill-run');
        if (!runId) return;
        if (typeof window.confirm === 'function' && !window.confirm(t('kill_confirm', 'Stop this swarm run and release its active claims?'))) {
          return;
        }
        killBtn.disabled = true;
        apiRequest('api/v1/swarm/runs/' + encodeURIComponent(runId) + '/cancel', { method: 'POST', body: {} })
          .then(function () {
            setNotice(t('run_stopped', 'Swarm run stopped.'), 'info');
            loadOverview();
          })
          .catch(function () {
            killBtn.disabled = false;
            setNotice(t('error_action', 'Failed to complete action.'), 'danger');
          });
        return;
      }

      var resBtn = target.closest('[data-resolve-decision]');
      if (resBtn) {
        var decId = resBtn.getAttribute('data-resolve-decision');
        var optKey = resBtn.getAttribute('data-option-key');
        if (!decId || !optKey) return;
        resBtn.disabled = true;
        apiRequest('api/v1/swarm/decisions/' + encodeURIComponent(decId) + '/resolve', {
          method: 'POST',
          body: { chosen_option_key: optKey }
        }).then(function () {
          setNotice(t('decision_resolved', 'Decision resolved.'), 'info');
          loadOverview();
        }).catch(function () {
          resBtn.disabled = false;
          setNotice(t('error_action', 'Failed to complete action.'), 'danger');
        });
      }
    });

    window.addEventListener('pagehide', stopPolling);
    window.addEventListener('beforeunload', stopPolling);

    loadOverview();
    pollTimer = setInterval(function () {
      if (!document.hidden && byId('swarmMonitorRoot')) {
        loadOverview();
      }
    }, 10000);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
