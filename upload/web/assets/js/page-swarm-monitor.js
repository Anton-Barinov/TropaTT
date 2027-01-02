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

      var set = function (id, val) {
        var el = document.getElementById(id);
        if (el) el.textContent = String(val);
      };
      set('swarmStatActiveRuns', runs.filter(function (r) { return r.status === 'active'; }).length);
      set('swarmStatOnlineWorkers', roster.filter(function (w) { return w.is_online; }).length);
      set('swarmStatOpenDecisions', decisions.length);
      set('swarmStatTriageQueue', Number(data.triage_blocked_count || 0));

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
    }).catch(function () {});
  }

  document.addEventListener('DOMContentLoaded', function () {
    var root = document.getElementById('swarmMonitorRoot');
    if (!root) return;
    var refresh = document.getElementById('swarmMonitorRefreshBtn');
    if (refresh) refresh.addEventListener('click', loadOverview);
    root.addEventListener('click', function (ev) {
      var btn = ev.target && ev.target.closest ? ev.target.closest('[data-kill-run]') : null;
      if (!btn || !window.Api || typeof window.Api.post !== 'function') return;
      var runId = btn.getAttribute('data-kill-run');
      if (!runId) return;
      btn.disabled = true;
      window.Api.post('/api/v1/swarm/runs/' + encodeURIComponent(runId) + '/cancel', {}).then(loadOverview).catch(function () { btn.disabled = false; });
    });
    loadOverview();
    setInterval(function () { if (!document.hidden) loadOverview(); }, 10000);
  });
})();
