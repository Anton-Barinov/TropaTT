<?php declare(strict_types=1); ?>
<?php $title = $t('agent_experience.title', 'TropaTT — Опыт агентов'); ?>
<body data-page="agent-experience" data-protected="1" data-ajax="1">
<div class="crm-app">
  <aside class="crm-sidebar">
    <div class="crm-brand"><span class="crm-brand-mark"></span> <?= htmlspecialchars($t('app.name', 'TropaTT'), ENT_QUOTES, 'UTF-8') ?></div>
    <nav class="nav flex-column crm-nav"></nav>
  </aside>
  <div class="crm-main-wrap">
    <header class="crm-topbar py-2"><div class="container-fluid d-flex align-items-center gap-2">
      <button class="btn crm-btn-secondary d-xl-none" id="sidebarToggle" type="button" aria-label="<?= htmlspecialchars($t('agent_experience.nav_toggle', 'Открыть меню'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-aria-label="agent_experience.nav_toggle"><i class="fa-solid fa-bars" aria-hidden="true"></i></button>
      <div class="ms-auto d-flex gap-2" data-global-actions="1"><button class="btn crm-btn-ghost crm-btn-icon" type="button" data-global-notifications data-bs-toggle="popover" data-bs-html="true" data-bs-content="<div class='text-muted small'><?= htmlspecialchars($t('agent_experience.loading', 'Загрузка...'), ENT_QUOTES, 'UTF-8') ?></div>" aria-label="<?= htmlspecialchars($t('agent_experience.notifications', 'Уведомления'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-aria-label="agent_experience.notifications"><i class="fa-regular fa-bell" aria-hidden="true"></i></button></div>
    </div></header>
    <main class="crm-content crm-experience-page">
      <?php
      $actionsHtml = '<button class="btn crm-btn-secondary btn-sm" type="button" id="expRefreshBtn" title="' . htmlspecialchars($t('agent_experience.btn_refresh', 'Обновить'), ENT_QUOTES, 'UTF-8') . '" aria-label="' . htmlspecialchars($t('agent_experience.btn_refresh', 'Обновить'), ENT_QUOTES, 'UTF-8') . '" data-i18n-title="agent_experience.btn_refresh" data-i18n-aria-label="agent_experience.btn_refresh"><i class="fa-solid fa-arrows-rotate" aria-hidden="true"></i></button>'
        . '<button class="btn crm-btn-primary btn-sm" type="button" id="expNewBtn" data-i18n="agent_experience.btn_new"><i class="fa-solid fa-plus" aria-hidden="true"></i> ' . htmlspecialchars($t('agent_experience.btn_new', 'Добавить эпизод'), ENT_QUOTES, 'UTF-8') . '</button>';
      crm_page_head(
          [
              ['label' => $t('page.home', 'Главная'), 'href' => 'index.php?route=dashboard'],
              ['label' => $t('agent_experience.page_title', 'Опыт агентов'), 'active' => true],
          ],
          $t('agent_experience.page_title', 'Опыт агентов'),
          $t('agent_experience.subtitle', 'Структурированные уроки и эпизоды опыта, накопленные вашими агентами через MCP: контекст, действие, результат, переносимость и оценка применимости.'),
          $actionsHtml
      );
      ?>

      <section class="crm-experience-stats" id="expStats" aria-live="polite" aria-label="<?= htmlspecialchars($t('agent_experience.stats_aria', 'Статистика опыта агентов'), ENT_QUOTES, 'UTF-8') ?>">
        <div class="crm-experience-stat"><span class="crm-experience-stat-label" data-i18n="agent_experience.stat_total"><?= htmlspecialchars($t('agent_experience.stat_total', 'Эпизодов'), ENT_QUOTES, 'UTF-8') ?></span><strong class="crm-experience-stat-value" id="expStatTotal">—</strong></div>
        <div class="crm-experience-stat"><span class="crm-experience-stat-label" data-i18n="agent_experience.stat_success_rate"><?= htmlspecialchars($t('agent_experience.stat_success_rate', 'Полезность'), ENT_QUOTES, 'UTF-8') ?></span><strong class="crm-experience-stat-value" id="expStatSuccessRate">—</strong></div>
        <div class="crm-experience-stat"><span class="crm-experience-stat-label" data-i18n="agent_experience.stat_applied"><?= htmlspecialchars($t('agent_experience.stat_applied', 'Оценок применимости'), ENT_QUOTES, 'UTF-8') ?></span><strong class="crm-experience-stat-value" id="expStatApplied">—</strong></div>
        <div class="crm-experience-stat"><span class="crm-experience-stat-label" data-i18n="agent_experience.stat_contexts"><?= htmlspecialchars($t('agent_experience.stat_contexts', 'Контекстов'), ENT_QUOTES, 'UTF-8') ?></span><strong class="crm-experience-stat-value" id="expStatContexts">—</strong></div>
      </section>

      <div class="crm-card crm-section-card crm-experience-filters" id="expFilters">
        <div class="crm-experience-search">
          <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
          <input id="expSearchInput" class="form-control form-control-sm" type="search" maxlength="500" autocomplete="off" placeholder="<?= htmlspecialchars($t('agent_experience.search_placeholder', 'Поиск по ситуации, действию, уроку или transfer key'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-placeholder="agent_experience.search_placeholder" aria-label="<?= htmlspecialchars($t('agent_experience.search_placeholder', 'Поиск по ситуации, действию, уроку или transfer key'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-aria-label="agent_experience.search_placeholder">
        </div>
        <select id="expContextFilter" class="form-select form-select-sm" aria-label="<?= htmlspecialchars($t('agent_experience.context_type_label', 'Тип контекста'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-aria-label="agent_experience.context_type_label">
          <option value="" data-i18n="agent_experience.filter_context_all"><?= htmlspecialchars($t('agent_experience.filter_context_all', 'Все контексты'), ENT_QUOTES, 'UTF-8') ?></option>
        </select>
        <select id="expOutcomeFilter" class="form-select form-select-sm" aria-label="<?= htmlspecialchars($t('agent_experience.outcome_label', 'Исход'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-aria-label="agent_experience.outcome_label">
          <option value="" data-i18n="agent_experience.filter_outcome_all"><?= htmlspecialchars($t('agent_experience.filter_outcome_all', 'Все исходы'), ENT_QUOTES, 'UTF-8') ?></option>
          <option value="success" data-i18n="agent_experience.outcome_success"><?= htmlspecialchars($t('agent_experience.outcome_success', 'Успех'), ENT_QUOTES, 'UTF-8') ?></option>
          <option value="failure" data-i18n="agent_experience.outcome_failure"><?= htmlspecialchars($t('agent_experience.outcome_failure', 'Неудача'), ENT_QUOTES, 'UTF-8') ?></option>
          <option value="partial" data-i18n="agent_experience.outcome_partial"><?= htmlspecialchars($t('agent_experience.outcome_partial', 'Частично'), ENT_QUOTES, 'UTF-8') ?></option>
          <option value="reverted" data-i18n="agent_experience.outcome_reverted"><?= htmlspecialchars($t('agent_experience.outcome_reverted', 'Откатили'), ENT_QUOTES, 'UTF-8') ?></option>
        </select>
        <input id="expTagFilter" class="form-control form-control-sm" type="text" maxlength="48" autocomplete="off" placeholder="<?= htmlspecialchars($t('agent_experience.filter_tag_placeholder', 'Тег'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-placeholder="agent_experience.filter_tag_placeholder" aria-label="<?= htmlspecialchars($t('agent_experience.filter_tag_placeholder', 'Тег'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-aria-label="agent_experience.filter_tag_placeholder">
        <button class="btn crm-btn-secondary btn-sm" type="button" id="expResetFiltersBtn" data-i18n="agent_experience.filter_reset"><?= htmlspecialchars($t('agent_experience.filter_reset', 'Сбросить'), ENT_QUOTES, 'UTF-8') ?></button>
      </div>

      <div class="crm-experience-section-head">
        <h2 class="h6 mb-0" data-i18n="agent_experience.episodes_heading"><?= htmlspecialchars($t('agent_experience.episodes_heading', 'Эпизоды опыта'), ENT_QUOTES, 'UTF-8') ?></h2>
        <span class="crm-experience-source-hint" data-i18n="agent_experience.source_hint"><?= htmlspecialchars($t('agent_experience.source_hint', 'MCP: crm_agent_experience · prompts: experience_transfer'), ENT_QUOTES, 'UTF-8') ?></span>
      </div>
      <div id="expList" class="crm-experience-list" aria-live="polite"></div>

      <div class="crm-experience-pagination" id="expPagination">
        <button class="btn crm-btn-secondary btn-sm" type="button" id="expPrevBtn" data-i18n="agent_experience.prev_page"><?= htmlspecialchars($t('agent_experience.prev_page', 'Назад'), ENT_QUOTES, 'UTF-8') ?></button>
        <span id="expPageInfo" class="crm-experience-page-info"></span>
        <button class="btn crm-btn-secondary btn-sm" type="button" id="expNextBtn" data-i18n="agent_experience.next_page"><?= htmlspecialchars($t('agent_experience.next_page', 'Вперёд'), ENT_QUOTES, 'UTF-8') ?></button>
      </div>
    </main>
  </div>
</div>

<div id="expToast" class="crm-experience-toast" role="status" aria-live="polite"></div>

<datalist id="expContextHints">
  <option value="general"></option>
  <option value="backend"></option>
  <option value="frontend"></option>
  <option value="mysql"></option>
  <option value="mcp"></option>
  <option value="testing"></option>
  <option value="security"></option>
  <option value="architecture"></option>
</datalist>

<!-- Create/Edit episode modal -->
<div class="modal fade" id="expEditorModal" tabindex="-1" aria-hidden="true" aria-labelledby="expEditorTitle">
  <div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content">
    <div class="modal-header">
      <h2 class="modal-title h5" id="expEditorTitle" data-i18n="agent_experience.new_title"><?= htmlspecialchars($t('agent_experience.new_title', 'Новый эпизод опыта'), ENT_QUOTES, 'UTF-8') ?></h2>
      <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= htmlspecialchars($t('agent_experience.cancel', 'Отмена'), ENT_QUOTES, 'UTF-8') ?>"></button>
    </div>
    <div class="modal-body">
      <form id="expEditorForm" novalidate>
        <input type="hidden" name="public_id" value="">
        <input type="hidden" name="row_version" value="">
        <div class="row g-3 mb-3">
          <div class="col-md-4">
            <label class="form-label" for="expFieldContext" data-i18n="agent_experience.context_type_label"><?= htmlspecialchars($t('agent_experience.context_type_label', 'Тип контекста'), ENT_QUOTES, 'UTF-8') ?></label>
            <input id="expFieldContext" name="context_type" class="form-control" maxlength="64" list="expContextHints" autocomplete="off" placeholder="<?= htmlspecialchars($t('agent_experience.context_type_placeholder', 'general, backend, mysql, mcp…'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-placeholder="agent_experience.context_type_placeholder">
          </div>
          <div class="col-md-8">
            <label class="form-label" for="expFieldTransferKey" data-i18n="agent_experience.transfer_key_label"><?= htmlspecialchars($t('agent_experience.transfer_key_label', 'Ключ переноса (transfer key)'), ENT_QUOTES, 'UTF-8') ?></label>
            <input id="expFieldTransferKey" name="transfer_key" class="form-control" maxlength="160" autocomplete="off" placeholder="<?= htmlspecialchars($t('agent_experience.transfer_key_placeholder', 'Например: mysql:transaction:retry'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-placeholder="agent_experience.transfer_key_placeholder">
          </div>
        </div>
        <div class="row g-3 mb-3">
          <div class="col-md-4">
            <label class="form-label" for="expFieldOutcome" data-i18n="agent_experience.outcome_label"><?= htmlspecialchars($t('agent_experience.outcome_label', 'Исход'), ENT_QUOTES, 'UTF-8') ?></label>
            <select id="expFieldOutcome" name="outcome" class="form-select">
              <option value="success" data-i18n="agent_experience.outcome_success"><?= htmlspecialchars($t('agent_experience.outcome_success', 'Успех'), ENT_QUOTES, 'UTF-8') ?></option>
              <option value="failure" data-i18n="agent_experience.outcome_failure"><?= htmlspecialchars($t('agent_experience.outcome_failure', 'Неудача'), ENT_QUOTES, 'UTF-8') ?></option>
              <option value="partial" data-i18n="agent_experience.outcome_partial"><?= htmlspecialchars($t('agent_experience.outcome_partial', 'Частично'), ENT_QUOTES, 'UTF-8') ?></option>
              <option value="reverted" data-i18n="agent_experience.outcome_reverted"><?= htmlspecialchars($t('agent_experience.outcome_reverted', 'Откатили'), ENT_QUOTES, 'UTF-8') ?></option>
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label" for="expFieldConfidence" data-i18n="agent_experience.confidence_label"><?= htmlspecialchars($t('agent_experience.confidence_label', 'Уверенность'), ENT_QUOTES, 'UTF-8') ?></label>
            <select id="expFieldConfidence" name="confidence" class="form-select">
              <option value="1" data-i18n="agent_experience.confidence_1"><?= htmlspecialchars($t('agent_experience.confidence_1', '1 — низкая'), ENT_QUOTES, 'UTF-8') ?></option>
              <option value="2" data-i18n="agent_experience.confidence_2"><?= htmlspecialchars($t('agent_experience.confidence_2', '2 — ниже средней'), ENT_QUOTES, 'UTF-8') ?></option>
              <option value="3" selected data-i18n="agent_experience.confidence_3"><?= htmlspecialchars($t('agent_experience.confidence_3', '3 — средняя'), ENT_QUOTES, 'UTF-8') ?></option>
              <option value="4" data-i18n="agent_experience.confidence_4"><?= htmlspecialchars($t('agent_experience.confidence_4', '4 — высокая'), ENT_QUOTES, 'UTF-8') ?></option>
              <option value="5" data-i18n="agent_experience.confidence_5"><?= htmlspecialchars($t('agent_experience.confidence_5', '5 — максимальная'), ENT_QUOTES, 'UTF-8') ?></option>
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label" for="expFieldTags" data-i18n="agent_experience.tags_label"><?= htmlspecialchars($t('agent_experience.tags_label', 'Теги (через запятую)'), ENT_QUOTES, 'UTF-8') ?></label>
            <input id="expFieldTags" name="tags" class="form-control" maxlength="400" autocomplete="off" placeholder="<?= htmlspecialchars($t('agent_experience.tags_placeholder', 'mysql, retry, transaction'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-placeholder="agent_experience.tags_placeholder">
          </div>
        </div>
        <div class="mb-3">
          <label class="form-label" for="expFieldSituation" data-i18n="agent_experience.situation_label"><?= htmlspecialchars($t('agent_experience.situation_label', 'Ситуация / контекст'), ENT_QUOTES, 'UTF-8') ?> *</label>
          <textarea id="expFieldSituation" name="situation" class="form-control" rows="3" maxlength="4000" required></textarea>
        </div>
        <div class="mb-3">
          <label class="form-label" for="expFieldAction" data-i18n="agent_experience.action_taken_label"><?= htmlspecialchars($t('agent_experience.action_taken_label', 'Что было сделано'), ENT_QUOTES, 'UTF-8') ?> *</label>
          <textarea id="expFieldAction" name="action_taken" class="form-control" rows="3" maxlength="4000" required></textarea>
        </div>
        <div class="row g-3 mb-3">
          <div class="col-md-6">
            <label class="form-label" for="expFieldExpected" data-i18n="agent_experience.expected_result_label"><?= htmlspecialchars($t('agent_experience.expected_result_label', 'Ожидаемый результат'), ENT_QUOTES, 'UTF-8') ?></label>
            <textarea id="expFieldExpected" name="expected_result" class="form-control" rows="2" maxlength="2000"></textarea>
          </div>
          <div class="col-md-6">
            <label class="form-label" for="expFieldActual" data-i18n="agent_experience.actual_result_label"><?= htmlspecialchars($t('agent_experience.actual_result_label', 'Фактический результат'), ENT_QUOTES, 'UTF-8') ?></label>
            <textarea id="expFieldActual" name="actual_result" class="form-control" rows="2" maxlength="2000"></textarea>
          </div>
        </div>
        <div class="mb-3">
          <label class="form-label" for="expFieldLesson" data-i18n="agent_experience.lesson_label"><?= htmlspecialchars($t('agent_experience.lesson_label', 'Вывод / урок'), ENT_QUOTES, 'UTF-8') ?> *</label>
          <textarea id="expFieldLesson" name="lesson" class="form-control" rows="3" maxlength="4000" required></textarea>
        </div>
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label" for="expFieldProject" data-i18n="agent_experience.project_label"><?= htmlspecialchars($t('agent_experience.project_label', 'ID проекта (prj_…)'), ENT_QUOTES, 'UTF-8') ?></label>
            <input id="expFieldProject" name="project_public_id" class="form-control" maxlength="64" autocomplete="off" placeholder="prj_…">
          </div>
          <div class="col-md-6">
            <label class="form-label" for="expFieldTask" data-i18n="agent_experience.task_label"><?= htmlspecialchars($t('agent_experience.task_label', 'ID задачи (tsk_…)'), ENT_QUOTES, 'UTF-8') ?></label>
            <input id="expFieldTask" name="task_public_id" class="form-control" maxlength="64" autocomplete="off" placeholder="tsk_…">
          </div>
        </div>
      </form>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn crm-btn-secondary" data-bs-dismiss="modal" data-i18n="agent_experience.cancel"><?= htmlspecialchars($t('agent_experience.cancel', 'Отмена'), ENT_QUOTES, 'UTF-8') ?></button>
      <button type="button" class="btn crm-btn-primary" id="expEditorSaveBtn" data-i18n="agent_experience.save"><?= htmlspecialchars($t('agent_experience.save', 'Сохранить'), ENT_QUOTES, 'UTF-8') ?></button>
    </div>
  </div></div>
</div>

<!-- Episode details modal -->
<div class="modal fade" id="expDetailModal" tabindex="-1" aria-hidden="true" aria-labelledby="expDetailTitle">
  <div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content">
    <div class="modal-header">
      <h2 class="modal-title h5" id="expDetailTitle" data-i18n="agent_experience.details_title"><?= htmlspecialchars($t('agent_experience.details_title', 'Эпизод опыта'), ENT_QUOTES, 'UTF-8') ?></h2>
      <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= htmlspecialchars($t('agent_experience.close', 'Закрыть'), ENT_QUOTES, 'UTF-8') ?>"></button>
    </div>
    <div class="modal-body" id="expDetailBody"></div>
    <div class="modal-footer">
      <button type="button" class="btn crm-btn-ghost text-danger me-auto" id="expDetailDeleteBtn" data-i18n="agent_experience.delete"><?= htmlspecialchars($t('agent_experience.delete', 'Удалить'), ENT_QUOTES, 'UTF-8') ?></button>
      <button type="button" class="btn crm-btn-secondary" data-bs-dismiss="modal" data-i18n="agent_experience.close"><?= htmlspecialchars($t('agent_experience.close', 'Закрыть'), ENT_QUOTES, 'UTF-8') ?></button>
      <button type="button" class="btn crm-btn-primary" id="expDetailEditBtn" data-i18n="agent_experience.edit"><?= htmlspecialchars($t('agent_experience.edit', 'Редактировать'), ENT_QUOTES, 'UTF-8') ?></button>
    </div>
  </div></div>
</div>

<!-- Confirm modal -->
<div class="modal fade" id="expConfirmModal" tabindex="-1" aria-hidden="true" aria-labelledby="expConfirmTitle">
  <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
    <div class="modal-header">
      <h2 class="modal-title h5" id="expConfirmTitle" data-i18n="agent_experience.delete_confirm_title"><?= htmlspecialchars($t('agent_experience.delete_confirm_title', 'Удалить эпизод опыта?'), ENT_QUOTES, 'UTF-8') ?></h2>
      <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= htmlspecialchars($t('agent_experience.cancel', 'Отмена'), ENT_QUOTES, 'UTF-8') ?>"></button>
    </div>
    <div class="modal-body"><p id="expConfirmBody" class="mb-0"></p></div>
    <div class="modal-footer">
      <button type="button" class="btn crm-btn-secondary" data-bs-dismiss="modal" data-i18n="agent_experience.cancel"><?= htmlspecialchars($t('agent_experience.cancel', 'Отмена'), ENT_QUOTES, 'UTF-8') ?></button>
      <button type="button" class="btn crm-btn-danger" id="expConfirmBtn" data-i18n="agent_experience.confirm_delete_btn"><?= htmlspecialchars($t('agent_experience.confirm_delete_btn', 'Удалить'), ENT_QUOTES, 'UTF-8') ?></button>
    </div>
  </div></div>
</div>
