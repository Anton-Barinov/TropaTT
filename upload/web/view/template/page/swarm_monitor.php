<?php
declare(strict_types=1);
?>
<div class="container-fluid py-3" id="swarmMonitorRoot">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <div>
            <h1 class="h4 mb-1" data-i18n="swarm.monitor.title">Swarm Monitor</h1>
            <p class="text-muted small mb-0" data-i18n="swarm.monitor.subtitle">Active runs, worker roster, path claims, arbitration decisions, and triage queue.</p>
        </div>
        <button type="button" class="btn btn-sm btn-outline-secondary" id="swarmMonitorRefreshBtn" data-i18n="common.refresh">Refresh</button>
    </div>

    <div class="alert alert-warning py-2 px-3 small d-none mb-3" id="swarmLegacyAuditBanner"></div>

    <div class="row g-3 mb-3">
        <div class="col-6 col-lg-3">
            <div class="card border h-100">
                <div class="card-body py-2 px-3">
                    <div class="text-muted small" data-i18n="swarm.monitor.active_runs">Active runs</div>
                    <div class="fs-4 fw-semibold" id="swarmStatActiveRuns">—</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card border h-100">
                <div class="card-body py-2 px-3">
                    <div class="text-muted small" data-i18n="swarm.monitor.online_workers">Online workers</div>
                    <div class="fs-4 fw-semibold" id="swarmStatOnlineWorkers">—</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card border h-100">
                <div class="card-body py-2 px-3">
                    <div class="text-muted small" data-i18n="swarm.monitor.open_decisions">Open decisions</div>
                    <div class="fs-4 fw-semibold" id="swarmStatOpenDecisions">—</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card border h-100">
                <div class="card-body py-2 px-3">
                    <div class="text-muted small" data-i18n="swarm.monitor.triage_queue">Needs triage</div>
                    <div class="fs-4 fw-semibold" id="swarmStatTriageQueue">—</div>
                </div>
            </div>
        </div>
    </div>

    <div class="card border mb-3">
        <div class="card-header bg-transparent fw-semibold" data-i18n="swarm.monitor.runs_heading">Swarm runs</div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-sm table-hover mb-0 align-middle">
                    <thead>
                        <tr>
                            <th data-i18n="swarm.monitor.col_run">Run</th>
                            <th data-i18n="swarm.monitor.col_repo">Repo scope</th>
                            <th data-i18n="swarm.monitor.col_status">Status</th>
                            <th data-i18n="swarm.monitor.col_cost">Cost (USD)</th>
                            <th class="text-end" data-i18n="common.actions">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="swarmMonitorRunsBody">
                        <tr><td colspan="5" class="text-muted small text-center py-3" data-i18n="common.empty">No active swarm runs.</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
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
</div>
