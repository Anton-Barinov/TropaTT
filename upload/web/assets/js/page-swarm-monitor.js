(function () {
  'use strict';

  function esc(val) {
    return String(val == null ? '' : val)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  function loadOverview() {
    if (!window.Api || typeof window.Api.get !== 'function') {
      return;
    }
    window.Api.get('/api/v1/swarm/overview').then(function (resp) {
      var data = (resp && resp.data) || {};
      var runs = Array.isArray(data.runs) ? data.runs : [];
      var roster = Array.isArray(data.roster) ? data.roster : [];
      var decisions = Array.isArray(data.decisions) ? data.decisions : [];
      var legacy = data.legacy_unscoped_audit || {};

      var set = function (id, val) {
        var el = document.getElementById(id);
        if (el) el.textContent = String(val);
      };
      set('swarmStatActiveRuns', runs.filter(function (r) { return r.status === 'active'; }).length);
      set('swarmStatOnlineWorkers', roster.filter(function (w) { return w.is_online; }).length);
      set('swarmStatOpenDecisions', decisions.length);
      set('swarmStatTriageQueue', Number(data.triage_blocked_count || 0));

      var banner = document.getElementById('swarmLegacyAuditBanner');
      if (banner) {
        var totalUnscoped = Number(legacy.total_unscoped || 0);
        if (totalUnscoped > 0) {
          banner.classList.remove('d-none');
          banner.textContent = 'Unscoped legacy records (organization_id IS NULL): ' + totalUnscoped;
        } else {
          banner.classList.add('d-none');
        }
      }

      var runsBody = document.getElementById('swarmMonitorRunsBody');
      if (runsBody) {
        runsBody.innerHTML = runs.length === 0
          ? '<tr><td colspan="5" class="text-muted small text-center py-3">No swarm runs.</td></tr>'
          : runs.map(function (r) {
              var btn = (r.status === 'active' || r.status === 'paused')
                ? '<button type="button" class="btn btn-sm btn-outline-danger" data-kill-run="' + esc(r.swarm_run_id) + '">Kill</button>'
                : '';
              return '<tr><td class="font-monospace small">' + esc(String(r.swarm_run_id || '').slice(0, 12)) + '</td>' +
                '<td>' + esc(r.repo_scope || '') + '</td>' +
                '<td><span class="badge bg-secondary">' + esc(r.status || '') + '</span></td>' +
                '<td>' + esc(r.cost_usd || '0') + '</td>' +
                '<td class="text-end">' + btn + '</td></tr>';
            }).join('');
      }

      var decBody = document.getElementById('swarmMonitorDecisionsBody');
      if (decBody) {
        decBody.innerHTML = decisions.length === 0
          ? '<div class="text-muted small">No open decisions.</div>'
          : decisions.map(function (d) {
              var opts = [];
              try { opts = JSON.parse(d.options_json || '[]'); } catch (e) { opts = []; }
              var btns = Array.isArray(opts) ? opts.map(function (o) {
                return '<button type="button" class="btn btn-sm btn-outline-primary me-1 mt-1" data-resolve-decision="' + esc(d.public_id) + '" data-option-key="' + esc(o.key) + '">' + esc(o.label || o.key) + '</button>';
              }).join('') : '';
              return '<div class="border-bottom pb-2 mb-2"><div class="fw-semibold small">' + esc(d.title) + '</div><div class="text-muted small">' + esc(d.context || '') + '</div><div>' + btns + '</div></div>';
            }).join('');
      }

      var rosterBody = document.getElementById('swarmMonitorRosterBody');
      if (rosterBody) {
        rosterBody.innerHTML = roster.length === 0
          ? '<div class="text-muted small">No registered workers.</div>'
          : roster.map(function (w) {
              var dot = w.is_online ? 'bg-success' : 'bg-secondary';
              return '<div class="d-flex justify-content-between align-items-center border-bottom py-1 small"><span><span class="badge ' + dot + ' me-2">' + (w.is_online ? 'online' : 'offline') + '</span>' + esc(w.agent_id) + '</span><span class="text-muted">' + esc(w.model || '') + '</span></div>';
            }).join('');
      }
    }).catch(function () {});
  }

  document.addEventListener('DOMContentLoaded', function () {
    var root = document.getElementById('swarmMonitorRoot');
    if (!root) return;
    var refresh = document.getElementById('swarmMonitorRefreshBtn');
    if (refresh) refresh.addEventListener('click', loadOverview);
    root.addEventListener('click', function (ev) {
      if (!window.Api || typeof window.Api.post !== 'function') return;
      var killBtn = ev.target && ev.target.closest ? ev.target.closest('[data-kill-run]') : null;
      if (killBtn) {
        var runId = killBtn.getAttribute('data-kill-run');
        if (!runId) return;
        killBtn.disabled = true;
        window.Api.post('/api/v1/swarm/runs/' + encodeURIComponent(runId) + '/cancel', {}).then(loadOverview).catch(function () { killBtn.disabled = false; });
        return;
      }
      var resBtn = ev.target && ev.target.closest ? ev.target.closest('[data-resolve-decision]') : null;
      if (resBtn) {
        var decId = resBtn.getAttribute('data-resolve-decision');
        var optKey = resBtn.getAttribute('data-option-key');
        if (!decId || !optKey) return;
        resBtn.disabled = true;
        window.Api.post('/api/v1/swarm/decisions/' + encodeURIComponent(decId) + '/resolve', { chosen_option_key: optKey }).then(loadOverview).catch(function () { resBtn.disabled = false; });
      }
    });
    loadOverview();
    setInterval(function () { if (!document.hidden) loadOverview(); }, 10000);
  });
})();
