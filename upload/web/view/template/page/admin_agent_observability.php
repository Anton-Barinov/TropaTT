<?php declare(strict_types=1); ?>
<?php $title = $t('agent_observability.title', 'TropaTT — MCP observability'); ?>
<body data-page="admin-agent-observability" data-protected="1" data-ajax="1">
<div class="crm-app">
  <aside class="crm-sidebar">
    <div class="crm-brand"><span class="crm-brand-mark"></span> <?= htmlspecialchars($t('app.name', 'TropaTT'), ENT_QUOTES, 'UTF-8') ?></div>
    <nav class="nav flex-column crm-nav"></nav>
  </aside>
  <div class="crm-main-wrap">
    <header class="crm-topbar py-2"><div class="container-fluid d-flex align-items-center gap-2">
      <button class="btn crm-btn-secondary d-xl-none" id="sidebarToggle" type="button" aria-label="<?= htmlspecialchars($t('agent_observability.nav_toggle', 'Открыть меню'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-aria-label="agent_observability.nav_toggle"><i class="fa-solid fa-bars" aria-hidden="true"></i></button>
      <div class="ms-auto d-flex gap-2" data-global-actions="1"><button class="btn crm-btn-ghost crm-btn-icon" type="button" data-global-notifications data-bs-toggle="popover" data-bs-html="true" data-bs-content="<div class='text-muted small'><?= htmlspecialchars($t('agent_observability.loading', 'Загрузка...'), ENT_QUOTES, 'UTF-8') ?></div>" aria-label="<?= htmlspecialchars($t('agent_observability.notifications', 'Уведомления'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-aria-label="agent_observability.notifications"><i class="fa-regular fa-bell" aria-hidden="true"></i></button></div>
    </div></header>
    <main class="crm-content crm-observability-page">
      <?php
      $actionsHtml = '<button class="btn crm-btn-secondary btn-sm" type="button" id="obsRefreshBtn" title="' . htmlspecialchars($t('agent_observability.btn_refresh', 'Обновить'), ENT_QUOTES, 'UTF-8') . '" aria-label="' . htmlspecialchars($t('agent_observability.btn_refresh', 'Обновить'), ENT_QUOTES, 'UTF-8') . '" data-i18n-title="agent_observability.btn_refresh" data-i18n-aria-label="agent_observability.btn_refresh"><i class="fa-solid fa-arrows-rotate" aria-hidden="true"></i></button>'
        . '<button class="btn crm-btn-secondary btn-sm" type="button" id="obsExportJsonBtn" data-i18n="agent_observability.btn_export_json"><i class="fa-solid fa-file-code" aria-hidden="true"></i> ' . htmlspecialchars($t('agent_observability.btn_export_json', 'Экспорт JSON'), ENT_QUOTES, 'UTF-8') . '</button>'
        . '<button class="btn crm-btn-secondary btn-sm" type="button" id="obsExportCsvBtn" data-i18n="agent_observability.btn_export_csv"><i class="fa-solid fa-file-csv" aria-hidden="true"></i> ' . htmlspecialchars($t('agent_observability.btn_export_csv', 'Экспорт CSV'), ENT_QUOTES, 'UTF-8') . '</button>';
      crm_page_head(
          [
              ['label' => $t('nav.admin', 'Администрирование'), 'href' => 'index.php?route=admin'],
              ['label' => $t('agent_observability.page_title', 'Наблюдаемость MCP'), 'active' => true],
          ],
          $t('agent_observability.page_title', 'Наблюдаемость MCP'),
          $t('agent_observability.subtitle', 'Запуски MCP, конфликты оптимистической блокировки, стоимость AI-токенов и экспорт телеметрии.'),
          $actionsHtml
      );
      ?>
      <div class="crm-observability-hint">
        <i class="fa-solid fa-chart-line" aria-hidden="true"></i>
        <span data-i18n="agent_observability.hint"><?= htmlspecialchars($t('agent_observability.hint', 'Показаны только безопасные метаданные: без промптов, аргументов, секретов и персональных данных. Нерушинные пользователи видят своё рабочее пространство.'), ENT_QUOTES, 'UTF-8') ?></span>
      </div>
      <div class="crm-card crm-section-card crm-observability-toolbar">
        <label class="form-label small mb-1" for="obsHoursSelect" data-i18n="agent_observability.window_label"><?= htmlspecialchars($t('agent_observability.window_label', 'Окно'), ENT_QUOTES, 'UTF-8') ?></label>
        <select id="obsHoursSelect" class="form-select form-select-sm" aria-label="<?= htmlspecialchars($t('agent_observability.window_label', 'Окно'), ENT_QUOTES, 'UTF-8') ?>">
          <option value="1">1 h</option>
          <option value="6">6 h</option>
          <option value="24" selected>24 h</option>
          <option value="72">72 h</option>
          <option value="168">168 h</option>
        </select>
        <span id="obsScopeLabel" class="crm-observability-scope"></span>
      </div>
      <div id="obsStatus" class="crm-observability-status" aria-live="polite"></div>
      <div class="row g-3 mb-3 crm-observability-kpis">
        <div class="col"><div class="crm-card crm-kpi-card"><small data-i18n="agent_observability.kpi_mcp_calls">MCP-вызовы</small><div id="obsKpiMcp" class="h4 crm-kpi-value">—</div></div></div>
        <div class="col"><div class="crm-card crm-kpi-card"><small data-i18n="agent_observability.kpi_errors">Ошибки</small><div id="obsKpiErrors" class="h4 crm-kpi-value">—</div></div></div>
        <div class="col"><div class="crm-card crm-kpi-card"><small data-i18n="agent_observability.kpi_conflicts">Конфликты</small><div id="obsKpiConflicts" class="h4 crm-kpi-value">—</div></div></div>
        <div class="col"><div class="crm-card crm-kpi-card"><small data-i18n="agent_observability.kpi_ai_requests">AI-запросы</small><div id="obsKpiAi" class="h4 crm-kpi-value">—</div></div></div>
        <div class="col"><div class="crm-card crm-kpi-card"><small data-i18n="agent_observability.kpi_tokens">Токены</small><div id="obsKpiTokens" class="h4 crm-kpi-value">—</div></div></div>
        <div class="col"><div class="crm-card crm-kpi-card"><small data-i18n="agent_observability.kpi_cost">Оценка стоимости</small><div id="obsKpiCost" class="h4 crm-kpi-value">—</div></div></div>
      </div>
      <div class="crm-observability-grid">
        <details class="crm-card crm-section-card crm-observability-panel" open>
          <summary data-i18n="agent_observability.runs_title"><?= htmlspecialchars($t('agent_observability.runs_title', 'Последние запуски MCP'), ENT_QUOTES, 'UTF-8') ?></summary>
          <div class="table-responsive"><table class="table crm-table mb-0"><thead><tr>
            <th data-i18n="agent_observability.th_request"><?= htmlspecialchars($t('agent_observability.th_request', 'Запрос'), ENT_QUOTES, 'UTF-8') ?></th>
            <th data-i18n="agent_observability.th_calls"><?= htmlspecialchars($t('agent_observability.th_calls', 'Вызовы'), ENT_QUOTES, 'UTF-8') ?></th>
            <th data-i18n="agent_observability.th_errors"><?= htmlspecialchars($t('agent_observability.th_errors', 'Ошибки'), ENT_QUOTES, 'UTF-8') ?></th>
            <th data-i18n="agent_observability.th_duration"><?= htmlspecialchars($t('agent_observability.th_duration', 'Длительность, мс'), ENT_QUOTES, 'UTF-8') ?></th>
            <th data-i18n="agent_observability.th_tools"><?= htmlspecialchars($t('agent_observability.th_tools', 'Инструменты'), ENT_QUOTES, 'UTF-8') ?></th>
            <th data-i18n="agent_observability.th_started"><?= htmlspecialchars($t('agent_observability.th_started', 'Начало'), ENT_QUOTES, 'UTF-8') ?></th>
          </tr></thead><tbody id="obsRunsBody"></tbody></table></div>
        </details>
        <details class="crm-card crm-section-card crm-observability-panel" open>
          <summary data-i18n="agent_observability.tools_title"><?= htmlspecialchars($t('agent_observability.tools_title', 'Топ инструментов'), ENT_QUOTES, 'UTF-8') ?></summary>
          <div class="table-responsive"><table class="table crm-table mb-0"><thead><tr>
            <th data-i18n="agent_observability.th_tool"><?= htmlspecialchars($t('agent_observability.th_tool', 'Инструмент'), ENT_QUOTES, 'UTF-8') ?></th>
            <th data-i18n="agent_observability.th_calls"><?= htmlspecialchars($t('agent_observability.th_calls', 'Вызовы'), ENT_QUOTES, 'UTF-8') ?></th>
            <th data-i18n="agent_observability.th_errors"><?= htmlspecialchars($t('agent_observability.th_errors', 'Ошибки'), ENT_QUOTES, 'UTF-8') ?></th>
          </tr></thead><tbody id="obsToolsBody"></tbody></table></div>
          <div class="crm-observability-subtitle" data-i18n="agent_observability.conflicts_title"><?= htmlspecialchars($t('agent_observability.conflicts_title', 'Конфликты блокировки'), ENT_QUOTES, 'UTF-8') ?></div>
          <div class="table-responsive"><table class="table crm-table mb-0"><thead><tr>
            <th data-i18n="agent_observability.th_code"><?= htmlspecialchars($t('agent_observability.th_code', 'Код'), ENT_QUOTES, 'UTF-8') ?></th>
            <th data-i18n="agent_observability.th_count"><?= htmlspecialchars($t('agent_observability.th_count', 'Количество'), ENT_QUOTES, 'UTF-8') ?></th>
          </tr></thead><tbody id="obsConflictsBody"></tbody></table></div>
        </details>
        <details class="crm-card crm-section-card crm-observability-panel" open>
          <summary data-i18n="agent_observability.cost_title"><?= htmlspecialchars($t('agent_observability.cost_title', 'AI-стоимость по провайдерам'), ENT_QUOTES, 'UTF-8') ?></summary>
          <div class="table-responsive"><table class="table crm-table mb-0"><thead><tr>
            <th data-i18n="agent_observability.th_provider"><?= htmlspecialchars($t('agent_observability.th_provider', 'Провайдер'), ENT_QUOTES, 'UTF-8') ?></th>
            <th data-i18n="agent_observability.th_requests"><?= htmlspecialchars($t('agent_observability.th_requests', 'Запросы'), ENT_QUOTES, 'UTF-8') ?></th>
            <th data-i18n="agent_observability.th_tokens"><?= htmlspecialchars($t('agent_observability.th_tokens', 'Токены'), ENT_QUOTES, 'UTF-8') ?></th>
            <th data-i18n="agent_observability.th_cost"><?= htmlspecialchars($t('agent_observability.th_cost', 'Стоимость, USD'), ENT_QUOTES, 'UTF-8') ?></th>
          </tr></thead><tbody id="obsCostBody"></tbody></table></div>
          <div class="crm-observability-subtitle" data-i18n="agent_observability.async_title"><?= htmlspecialchars($t('agent_observability.async_title', 'Асинхронные задачи MCP'), ENT_QUOTES, 'UTF-8') ?></div>
          <div class="table-responsive"><table class="table crm-table mb-0"><thead><tr>
            <th data-i18n="agent_observability.th_status"><?= htmlspecialchars($t('agent_observability.th_status', 'Статус'), ENT_QUOTES, 'UTF-8') ?></th>
            <th data-i18n="agent_observability.th_count"><?= htmlspecialchars($t('agent_observability.th_count', 'Количество'), ENT_QUOTES, 'UTF-8') ?></th>
          </tr></thead><tbody id="obsAsyncBody"></tbody></table></div>
        </details>
      </div>
      <details class="crm-card crm-section-card crm-observability-panel mt-3" open>
        <summary data-i18n="agent_observability.durable_runs_title"><?= htmlspecialchars($t('agent_observability.durable_runs_title', 'Длительные запуски агентов'), ENT_QUOTES, 'UTF-8') ?></summary>
        <div class="d-flex flex-wrap align-items-center gap-2 p-2 border-bottom">
          <select id="obsRunsStatusFilter" class="form-select form-select-sm w-auto" aria-label="<?= htmlspecialchars($t('agent_observability.th_status', 'Статус'), ENT_QUOTES, 'UTF-8') ?>">
            <option value="" data-i18n="agent_observability.runs_filter_all"><?= htmlspecialchars($t('agent_observability.runs_filter_all', 'Все статусы'), ENT_QUOTES, 'UTF-8') ?></option>
            <option value="pending">pending</option>
            <option value="running">running</option>
            <option value="waiting_approval">waiting_approval</option>
            <option value="completed">completed</option>
            <option value="failed">failed</option>
            <option value="cancelled">cancelled</option>
          </select>
          <button id="obsRunsRefreshBtn" class="btn btn-sm crm-btn-secondary" type="button" data-i18n="agent_observability.runs_refresh"><?= htmlspecialchars($t('agent_observability.runs_refresh', 'Обновить'), ENT_QUOTES, 'UTF-8') ?></button>
          <span id="obsRunsNotice" class="small text-muted"></span>
        </div>
        <div class="table-responsive"><table class="table crm-table mb-0"><thead><tr>
          <th data-i18n="agent_observability.th_run"><?= htmlspecialchars($t('agent_observability.th_run', 'Запуск'), ENT_QUOTES, 'UTF-8') ?></th>
          <th data-i18n="agent_observability.th_status"><?= htmlspecialchars($t('agent_observability.th_status', 'Статус'), ENT_QUOTES, 'UTF-8') ?></th>
          <th data-i18n="agent_observability.th_steps"><?= htmlspecialchars($t('agent_observability.th_steps', 'Шаг'), ENT_QUOTES, 'UTF-8') ?></th>
          <th data-i18n="agent_observability.th_error_code"><?= htmlspecialchars($t('agent_observability.th_error_code', 'Ошибка'), ENT_QUOTES, 'UTF-8') ?></th>
          <th data-i18n="agent_observability.th_updated"><?= htmlspecialchars($t('agent_observability.th_updated', 'Обновлён'), ENT_QUOTES, 'UTF-8') ?></th>
          <th data-i18n="agent_observability.th_actions"><?= htmlspecialchars($t('agent_observability.th_actions', 'Действия'), ENT_QUOTES, 'UTF-8') ?></th>
        </tr></thead><tbody id="obsDurableRunsBody"></tbody></table></div>
      </details>
      <details class="crm-card crm-section-card crm-observability-panel mt-3" open>
        <summary data-i18n="agent_observability.config_risks_title"><?= htmlspecialchars($t('agent_observability.config_risks_title', 'Риски конфигурации и API-ключей'), ENT_QUOTES, 'UTF-8') ?></summary>
        <div id="obsConfigHealthMeta" class="small text-muted px-2 pt-2"></div>
        <div class="table-responsive"><table class="table crm-table mb-0"><thead><tr>
          <th data-i18n="agent_observability.th_check"><?= htmlspecialchars($t('agent_observability.th_check', 'Проверка'), ENT_QUOTES, 'UTF-8') ?></th>
          <th data-i18n="agent_observability.th_value"><?= htmlspecialchars($t('agent_observability.th_value', 'Значение'), ENT_QUOTES, 'UTF-8') ?></th>
          <th data-i18n="agent_observability.th_status"><?= htmlspecialchars($t('agent_observability.th_status', 'Статус'), ENT_QUOTES, 'UTF-8') ?></th>
        </tr></thead><tbody id="obsConfigHealthBody"></tbody></table></div>
        <div id="obsConfigWarningsWrap" class="p-2 d-none"></div>
      </details>
    </main>
  </div>
</div>
