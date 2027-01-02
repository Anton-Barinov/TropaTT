<?php declare(strict_types=1); ?>
<?php $title = $t('swarm.monitor.title', 'TropaTT — Swarm Monitor'); ?>
<body data-page="swarm-monitor" data-protected="1" data-ajax="1">
<div class="crm-app">
  <aside class="crm-sidebar">
    <div class="crm-brand"><span class="crm-brand-mark"></span> <?= htmlspecialchars($t('app.name', 'TropaTT'), ENT_QUOTES, 'UTF-8') ?></div>
    <nav class="nav flex-column crm-nav"></nav>
  </aside>
  <div class="crm-main-wrap">
    <header class="crm-topbar py-2"><div class="container-fluid d-flex align-items-center gap-2">
      <button class="btn crm-btn-secondary d-xl-none" id="sidebarToggle" type="button" aria-label="Menu"><i class="fa-solid fa-bars" aria-hidden="true"></i></button>
      <div class="ms-auto d-flex gap-2" data-global-actions="1"></div>
    </div></header>
    <main class="crm-content" id="swarmMonitorRoot">
      <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <div>
          <h1 class="h4 mb-1" data-i18n="swarm.monitor.title"><?= htmlspecialchars($t('swarm.monitor.title', 'Swarm Monitor'), ENT_QUOTES, 'UTF-8') ?></h1>
          <p class="text-muted small mb-0" data-i18n="swarm.monitor.subtitle"><?= htmlspecialchars($t('swarm.monitor.subtitle', 'Active runs, worker roster, arbitration decisions, and triage queue.'), ENT_QUOTES, 'UTF-8') ?></p>
        </div>
        <button type="button" class="btn btn-sm btn-outline-secondary" id="swarmMonitorRefreshBtn" data-i18n="common.refresh"><?= htmlspecialchars($t('common.refresh', 'Refresh'), ENT_QUOTES, 'UTF-8') ?></button>
      </div>

      <div class="alert alert-warning py-2 px-3 small d-none mb-3" id="swarmLegacyAuditBanner"></div>
      <div class="alert alert-secondary py-2 px-3 small d-none mb-3" id="swarmMonitorNotice" role="status" aria-live="polite"></div>

      <div class="row g-3 mb-3">
        <div class="col-6 col-lg-3">
          <div class="card border h-100"><div class="card-body py-2 px-3">
            <div class="text-muted small" data-i18n="swarm.monitor.active_runs">Active runs</div>
            <div class="fs-4 fw-semibold" id="swarmStatActiveRuns">—</div>
          </div></div>
        </div>
        <div class="col-6 col-lg-3">
          <div class="card border h-100"><div class="card-body py-2 px-3">
            <div class="text-muted small" data-i18n="swarm.monitor.online_workers">Online workers</div>
            <div class="fs-4 fw-semibold" id="swarmStatOnlineWorkers">—</div>
          </div></div>
        </div>
        <div class="col-6 col-lg-3">
          <div class="card border h-100"><div class="card-body py-2 px-3">
            <div class="text-muted small" data-i18n="swarm.monitor.open_decisions">Open decisions</div>
            <div class="fs-4 fw-semibold" id="swarmStatOpenDecisions">—</div>
          </div></div>
        </div>
        <div class="col-6 col-lg-3">
          <div class="card border h-100"><div class="card-body py-2 px-3">
            <div class="text-muted small" data-i18n="swarm.monitor.triage_queue">Needs triage</div>
            <div class="fs-4 fw-semibold" id="swarmStatTriageQueue">—</div>
          </div></div>
        </div>
      </div>

      <div class="card border mb-3">
        <div class="card-header bg-transparent fw-semibold" data-i18n="swarm.monitor.runs_heading">Swarm runs</div>
        <div class="card-body p-0">
          <div class="table-responsive">
            <table class="table table-sm table-hover mb-0 align-middle">
              <thead>
                <tr>
                  <th class="ps-3" data-i18n="swarm.monitor.col_run">Run</th>
                  <th data-i18n="swarm.monitor.col_repo">Repo scope</th>
                  <th data-i18n="swarm.monitor.col_status">Status</th>
                  <th data-i18n="swarm.monitor.col_cost">Cost (USD)</th>
                  <th class="text-end pe-3" data-i18n="common.actions">Actions</th>
                </tr>
              </thead>
              <tbody id="swarmMonitorRunsBody">
                <tr><td colspan="5" class="text-muted small text-center py-3" data-i18n="common.empty">No active swarm runs.</td></tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <div class="card border mb-3 d-none" id="swarmRunDetailCard">
        <div class="card-header bg-transparent d-flex align-items-center justify-content-between gap-2">
          <span class="fw-semibold" id="swarmRunDetailTitle" data-i18n="swarm.monitor.run_detail_heading">Run details</span>
          <button type="button" class="btn-close" id="swarmRunDetailCloseBtn" aria-label="<?= htmlspecialchars($t('common.close', 'Close'), ENT_QUOTES, 'UTF-8') ?>"></button>
        </div>
        <div class="card-body small" id="swarmRunDetailBody"></div>
      </div>

      <div class="row g-3">
        <div class="col-12 col-lg-6">
          <div class="card border h-100">
            <div class="card-header bg-transparent fw-semibold" data-i18n="swarm.monitor.decisions_heading">Open decisions</div>
            <div class="card-body" id="swarmMonitorDecisionsBody">
              <div class="text-muted small" data-i18n="common.empty">No open decisions.</div>
            </div>
          </div>
        </div>
        <div class="col-12 col-lg-6">
          <div class="card border h-100">
            <div class="card-header bg-transparent fw-semibold" data-i18n="swarm.monitor.roster_heading">Worker roster</div>
            <div class="card-body" id="swarmMonitorRosterBody">
              <div class="text-muted small" data-i18n="common.empty">No registered workers.</div>
            </div>
          </div>
        </div>
      </div>
    </main>
  </div>
</div>
