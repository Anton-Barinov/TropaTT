<?php declare(strict_types=1); ?>
<?php $title = $t('specs.title', 'TropaTT — Спецификации'); ?>
<body data-page="specs" data-protected="1" data-ajax="1">
<div class="crm-app">
  <aside class="crm-sidebar">
    <div class="crm-brand"><span class="crm-brand-mark"></span> <?= htmlspecialchars($t('app.name', 'TropaTT'), ENT_QUOTES, 'UTF-8') ?></div>
    <nav class="nav flex-column crm-nav"></nav>
  </aside>
  <div class="crm-main-wrap">
    <header class="crm-topbar py-2"><div class="container-fluid d-flex align-items-center gap-2">
      <button class="btn crm-btn-secondary d-xl-none" id="sidebarToggle" type="button" aria-label="<?= htmlspecialchars($t('specs.nav_toggle', 'Открыть меню'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-aria-label="specs.nav_toggle"><i class="fa-solid fa-bars" aria-hidden="true"></i></button>
      <div class="ms-auto d-flex gap-2" data-global-actions="1"><button class="btn crm-btn-ghost crm-btn-icon" type="button" data-global-notifications data-bs-toggle="popover" data-bs-html="true" data-bs-content="<div class='text-muted small'><?= htmlspecialchars($t('specs.loading', 'Загрузка...'), ENT_QUOTES, 'UTF-8') ?></div>" aria-label="<?= htmlspecialchars($t('specs.notifications', 'Уведомления'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-aria-label="specs.notifications"><i class="fa-regular fa-bell" aria-hidden="true"></i></button></div>
    </div></header>
    <main class="crm-content crm-specs-page">
      <?php
      $actionsHtml = '<button class="btn crm-btn-secondary btn-sm" type="button" id="specsRefreshBtn" title="' . htmlspecialchars($t('specs.btn_refresh', 'Обновить'), ENT_QUOTES, 'UTF-8') . '" aria-label="' . htmlspecialchars($t('specs.btn_refresh', 'Обновить'), ENT_QUOTES, 'UTF-8') . '" data-i18n-title="specs.btn_refresh" data-i18n-aria-label="specs.btn_refresh"><i class="fa-solid fa-arrows-rotate" aria-hidden="true"></i></button>'
        . '<button class="btn crm-btn-secondary btn-sm" type="button" id="specsImportBtn" data-spec-manage data-i18n="specs.btn_import_spec"><i class="fa-solid fa-file-import" aria-hidden="true"></i> ' . htmlspecialchars($t('specs.btn_import_spec', 'Импорт Markdown'), ENT_QUOTES, 'UTF-8') . '</button>'
        . '<button class="btn crm-btn-secondary btn-sm" type="button" id="specsNewSpecBtn" data-spec-manage data-i18n="specs.btn_new_spec"><i class="fa-regular fa-file-lines" aria-hidden="true"></i> ' . htmlspecialchars($t('specs.btn_new_spec', 'Новая спецификация'), ENT_QUOTES, 'UTF-8') . '</button>'
        . '<button class="btn crm-btn-primary btn-sm" type="button" id="specsNewChangeBtn" data-spec-manage data-i18n="specs.btn_new_change"><i class="fa-solid fa-plus" aria-hidden="true"></i> ' . htmlspecialchars($t('specs.btn_new_change', 'Новое изменение'), ENT_QUOTES, 'UTF-8') . '</button>';
      crm_page_head(
          [
              ['label' => $t('page.home', 'Главная'), 'href' => 'index.php?route=dashboard'],
              ['label' => $t('specs.page_title', 'Спецификации'), 'active' => true],
          ],
          $t('specs.page_title', 'Спецификации'),
          $t('specs.subtitle', 'Живые спецификации, предложения изменений и контролируемое архивирование по принципам spec-driven development.'),
          $actionsHtml
      );
      ?>

      <section class="crm-specs-stats" id="specsStats" aria-live="polite" aria-label="<?= htmlspecialchars($t('specs.stats_aria', 'Статистика спецификаций'), ENT_QUOTES, 'UTF-8') ?>">
        <div class="crm-specs-stat"><span class="crm-specs-stat-label" data-i18n="specs.stat_specs"><?= htmlspecialchars($t('specs.stat_specs', 'Спецификаций'), ENT_QUOTES, 'UTF-8') ?></span><strong class="crm-specs-stat-value" id="specsStatSpecs">—</strong></div>
        <div class="crm-specs-stat"><span class="crm-specs-stat-label" data-i18n="specs.stat_requirements"><?= htmlspecialchars($t('specs.stat_requirements', 'Требований'), ENT_QUOTES, 'UTF-8') ?></span><strong class="crm-specs-stat-value" id="specsStatRequirements">—</strong></div>
        <div class="crm-specs-stat"><span class="crm-specs-stat-label" data-i18n="specs.stat_active_changes"><?= htmlspecialchars($t('specs.stat_active_changes', 'Активных изменений'), ENT_QUOTES, 'UTF-8') ?></span><strong class="crm-specs-stat-value" id="specsStatChanges">—</strong></div>
        <div class="crm-specs-stat"><span class="crm-specs-stat-label" data-i18n="specs.stat_open_tasks"><?= htmlspecialchars($t('specs.stat_open_tasks', 'Задач в работе'), ENT_QUOTES, 'UTF-8') ?></span><strong class="crm-specs-stat-value" id="specsStatOpenTasks">—</strong></div>
        <div class="crm-specs-stat"><span class="crm-specs-stat-label" data-i18n="specs.stat_done_tasks"><?= htmlspecialchars($t('specs.stat_done_tasks', 'Задач выполнено'), ENT_QUOTES, 'UTF-8') ?></span><strong class="crm-specs-stat-value" id="specsStatDoneTasks">—</strong></div>
        <div class="crm-specs-stat"><span class="crm-specs-stat-label" data-i18n="specs.stat_archived"><?= htmlspecialchars($t('specs.stat_archived', 'В архиве'), ENT_QUOTES, 'UTF-8') ?></span><strong class="crm-specs-stat-value" id="specsStatArchived">—</strong></div>
      </section>

      <div class="crm-specs-tabs" id="specsTabs" role="tablist" aria-label="<?= htmlspecialchars($t('specs.tabs_aria', 'Разделы спецификаций'), ENT_QUOTES, 'UTF-8') ?>">
        <button type="button" role="tab" class="crm-specs-tab" data-specs-tab="board" id="specsTabBoard"><i class="fa-solid fa-table-columns" aria-hidden="true"></i> <span data-i18n="specs.tab_board"><?= htmlspecialchars($t('specs.tab_board', 'Доска изменений'), ENT_QUOTES, 'UTF-8') ?></span> <span class="crm-specs-tab-count" id="specsBoardCount">0</span></button>
        <button type="button" role="tab" class="crm-specs-tab" data-specs-tab="specs" id="specsTabSpecs"><i class="fa-regular fa-file-lines" aria-hidden="true"></i> <span data-i18n="specs.tab_specs"><?= htmlspecialchars($t('specs.tab_specs', 'Спецификации'), ENT_QUOTES, 'UTF-8') ?></span> <span class="crm-specs-tab-count" id="specsSpecsCount">0</span></button>
        <button type="button" role="tab" class="crm-specs-tab" data-specs-tab="archive" id="specsTabArchive"><i class="fa-solid fa-box-archive" aria-hidden="true"></i> <span data-i18n="specs.tab_archive"><?= htmlspecialchars($t('specs.tab_archive', 'Архив'), ENT_QUOTES, 'UTF-8') ?></span> <span class="crm-specs-tab-count" id="specsArchiveCount">0</span></button>
      </div>

      <div class="crm-card crm-section-card crm-specs-filters" id="specsFilters">
        <div class="crm-specs-search">
          <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
          <input id="specsSearchInput" class="form-control form-control-sm" type="search" maxlength="200" autocomplete="off" placeholder="<?= htmlspecialchars($t('specs.search_placeholder', 'Поиск по названию, описанию или slug'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-placeholder="specs.search_placeholder" aria-label="<?= htmlspecialchars($t('specs.search_placeholder', 'Поиск по названию, описанию или slug'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-aria-label="specs.search_placeholder">
        </div>
        <select id="specsStatusFilter" class="form-select form-select-sm" aria-label="<?= htmlspecialchars($t('specs.change_status_label', 'Статус'), ENT_QUOTES, 'UTF-8') ?>">
          <option value="" data-i18n="specs.filter_all_statuses"><?= htmlspecialchars($t('specs.filter_all_statuses', 'Все статусы'), ENT_QUOTES, 'UTF-8') ?></option>
          <option value="draft" data-i18n="specs.column_draft"><?= htmlspecialchars($t('specs.column_draft', 'Черновик'), ENT_QUOTES, 'UTF-8') ?></option>
          <option value="review" data-i18n="specs.column_review"><?= htmlspecialchars($t('specs.column_review', 'На проверке'), ENT_QUOTES, 'UTF-8') ?></option>
          <option value="approved" data-i18n="specs.column_approved"><?= htmlspecialchars($t('specs.column_approved', 'Согласовано'), ENT_QUOTES, 'UTF-8') ?></option>
          <option value="in_progress" data-i18n="specs.column_in_progress"><?= htmlspecialchars($t('specs.column_in_progress', 'В работе'), ENT_QUOTES, 'UTF-8') ?></option>
          <option value="done" data-i18n="specs.column_done"><?= htmlspecialchars($t('specs.column_done', 'Выполнено'), ENT_QUOTES, 'UTF-8') ?></option>
          <option value="cancelled" data-i18n="specs.column_cancelled"><?= htmlspecialchars($t('specs.column_cancelled', 'Отменено'), ENT_QUOTES, 'UTF-8') ?></option>
          <option value="archived" data-i18n="specs.badge_archived"><?= htmlspecialchars($t('specs.badge_archived', 'Архив'), ENT_QUOTES, 'UTF-8') ?></option>
          <option value="active" data-i18n="specs.spec_status_active"><?= htmlspecialchars($t('specs.spec_status_active', 'Активна'), ENT_QUOTES, 'UTF-8') ?></option>
          <option value="deprecated" data-i18n="specs.spec_status_deprecated"><?= htmlspecialchars($t('specs.spec_status_deprecated', 'Устарела'), ENT_QUOTES, 'UTF-8') ?></option>
        </select>
        <input id="specsLabelFilter" class="form-control form-control-sm" type="text" maxlength="40" autocomplete="off" placeholder="<?= htmlspecialchars($t('specs.filter_label_placeholder', 'Метка'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-placeholder="specs.filter_label_placeholder" aria-label="<?= htmlspecialchars($t('specs.filter_label_placeholder', 'Метка'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-aria-label="specs.filter_label_placeholder">
        <button class="btn crm-btn-secondary btn-sm" type="button" id="specsResetFiltersBtn" data-i18n="specs.filter_reset"><?= htmlspecialchars($t('specs.filter_reset', 'Сбросить'), ENT_QUOTES, 'UTF-8') ?></button>
      </div>

      <div id="specsView" class="crm-specs-view" aria-live="polite"></div>
    </main>
  </div>
</div>

<div id="specsToast" class="crm-specs-toast" role="status" aria-live="polite"></div>

<!-- Spec create/edit modal -->
<div class="modal fade" id="specEditorModal" tabindex="-1" aria-hidden="true" aria-labelledby="specEditorTitle">
  <div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content">
    <div class="modal-header"><h2 class="modal-title h5" id="specEditorTitle" data-i18n="specs.btn_new_spec"><?= htmlspecialchars($t('specs.btn_new_spec', 'Новая спецификация'), ENT_QUOTES, 'UTF-8') ?></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= htmlspecialchars($t('specs.cancel', 'Отмена'), ENT_QUOTES, 'UTF-8') ?>"></button></div>
    <div class="modal-body">
      <form id="specEditorForm" novalidate>
        <input type="hidden" name="spec_public_id" value="">
        <input type="hidden" name="row_version" value="">
        <div class="mb-3"><label class="form-label" for="specFieldTitle" data-i18n="specs.spec_title_label"><?= htmlspecialchars($t('specs.spec_title_label', 'Название'), ENT_QUOTES, 'UTF-8') ?> *</label><input id="specFieldTitle" name="title" class="form-control" maxlength="255" required></div>
        <div class="row g-3 mb-3">
          <div class="col-md-6" id="specSlugFieldWrap"><label class="form-label" for="specFieldSlug" data-i18n="specs.change_slug_label"><?= htmlspecialchars($t('specs.change_slug_label', 'Slug (необязательно)'), ENT_QUOTES, 'UTF-8') ?></label><input id="specFieldSlug" name="slug" class="form-control" maxlength="120" pattern="[a-z0-9][a-z0-9._-]*" autocomplete="off"></div>
          <div class="col-md-3"><label class="form-label" for="specFieldStatus" data-i18n="specs.change_status_label"><?= htmlspecialchars($t('specs.change_status_label', 'Статус'), ENT_QUOTES, 'UTF-8') ?></label><select id="specFieldStatus" name="status" class="form-select"><option value="active" data-i18n="specs.spec_status_active"><?= htmlspecialchars($t('specs.spec_status_active', 'Активна'), ENT_QUOTES, 'UTF-8') ?></option><option value="deprecated" data-i18n="specs.spec_status_deprecated"><?= htmlspecialchars($t('specs.spec_status_deprecated', 'Устарела'), ENT_QUOTES, 'UTF-8') ?></option></select></div>
          <div class="col-md-3"><label class="form-label" for="specFieldProject" data-i18n="specs.change_project_label"><?= htmlspecialchars($t('specs.change_project_label', 'Проект'), ENT_QUOTES, 'UTF-8') ?></label><select id="specFieldProject" name="project_public_id" class="form-select"><option value="" data-i18n="specs.change_no_project"><?= htmlspecialchars($t('specs.change_no_project', 'Без проекта'), ENT_QUOTES, 'UTF-8') ?></option></select></div>
        </div>
        <div class="mb-0"><label class="form-label" for="specFieldPurpose" data-i18n="specs.spec_purpose_label"><?= htmlspecialchars($t('specs.spec_purpose_label', 'Назначение (Markdown)'), ENT_QUOTES, 'UTF-8') ?></label><textarea id="specFieldPurpose" name="purpose_markdown" class="form-control crm-specs-textarea" rows="6" maxlength="200000"></textarea></div>
      </form>
    </div>
    <div class="modal-footer"><button type="button" class="btn crm-btn-secondary" data-bs-dismiss="modal" data-i18n="specs.cancel"><?= htmlspecialchars($t('specs.cancel', 'Отмена'), ENT_QUOTES, 'UTF-8') ?></button><button type="button" class="btn crm-btn-primary" id="specEditorSaveBtn" data-i18n="specs.save"><?= htmlspecialchars($t('specs.save', 'Сохранить'), ENT_QUOTES, 'UTF-8') ?></button></div>
  </div></div>
</div>

<!-- Spec import modal -->
<div class="modal fade" id="specImportModal" tabindex="-1" aria-hidden="true" aria-labelledby="specImportTitle">
  <div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content">
    <div class="modal-header"><h2 class="modal-title h5" id="specImportTitle" data-i18n="specs.spec_import_title"><?= htmlspecialchars($t('specs.spec_import_title', 'Импорт спецификации из Markdown'), ENT_QUOTES, 'UTF-8') ?></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= htmlspecialchars($t('specs.cancel', 'Отмена'), ENT_QUOTES, 'UTF-8') ?>"></button></div>
    <div class="modal-body">
      <form id="specImportForm" novalidate>
        <p class="text-muted small" data-i18n="specs.spec_import_hint"><?= htmlspecialchars($t('specs.spec_import_hint', 'Поддерживается формат # Title, ## Purpose, ### Requirement, #### Scenario и комментарий requirement-key.'), ENT_QUOTES, 'UTF-8') ?></p>
        <div class="mb-3"><label class="form-label" for="specImportMarkdown" data-i18n="specs.spec_import_label"><?= htmlspecialchars($t('specs.spec_import_label', 'Markdown спецификации'), ENT_QUOTES, 'UTF-8') ?> *</label><textarea id="specImportMarkdown" name="markdown" class="form-control crm-specs-textarea" rows="12" maxlength="524288" required placeholder="# Specification title&#10;&#10;## Purpose&#10;...&#10;&#10;## Requirements&#10;&#10;### Requirement: ...&#10;&lt;!-- requirement-key: ... --&gt;&#10;The system MUST ..."></textarea></div>
        <div class="row g-3">
          <div class="col-md-5"><label class="form-label" for="specImportTitleField" data-i18n="specs.spec_title_label"><?= htmlspecialchars($t('specs.spec_title_label', 'Название'), ENT_QUOTES, 'UTF-8') ?></label><input id="specImportTitleField" name="title" class="form-control" maxlength="255"></div>
          <div class="col-md-4"><label class="form-label" for="specImportSlug" data-i18n="specs.change_slug_label"><?= htmlspecialchars($t('specs.change_slug_label', 'Slug (необязательно)'), ENT_QUOTES, 'UTF-8') ?></label><input id="specImportSlug" name="slug" class="form-control" maxlength="120" pattern="[a-z0-9][a-z0-9._-]*" autocomplete="off"></div>
          <div class="col-md-3"><label class="form-label" for="specImportProject" data-i18n="specs.change_project_label"><?= htmlspecialchars($t('specs.change_project_label', 'Проект'), ENT_QUOTES, 'UTF-8') ?></label><select id="specImportProject" name="project_public_id" class="form-select"><option value="" data-i18n="specs.change_no_project"><?= htmlspecialchars($t('specs.change_no_project', 'Без проекта'), ENT_QUOTES, 'UTF-8') ?></option></select></div>
        </div>
      </form>
    </div>
    <div class="modal-footer"><button type="button" class="btn crm-btn-secondary" data-bs-dismiss="modal" data-i18n="specs.cancel"><?= htmlspecialchars($t('specs.cancel', 'Отмена'), ENT_QUOTES, 'UTF-8') ?></button><button type="button" class="btn crm-btn-primary" id="specImportSaveBtn" data-i18n="specs.save"><?= htmlspecialchars($t('specs.save', 'Сохранить'), ENT_QUOTES, 'UTF-8') ?></button></div>
  </div></div>
</div>

<!-- Change create/edit modal -->
<div class="modal fade" id="changeEditorModal" tabindex="-1" aria-hidden="true" aria-labelledby="changeEditorTitle">
  <div class="modal-dialog modal-xl modal-dialog-scrollable"><div class="modal-content">
    <div class="modal-header"><h2 class="modal-title h5" id="changeEditorTitle" data-i18n="specs.btn_new_change"><?= htmlspecialchars($t('specs.btn_new_change', 'Новое изменение'), ENT_QUOTES, 'UTF-8') ?></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= htmlspecialchars($t('specs.cancel', 'Отмена'), ENT_QUOTES, 'UTF-8') ?>"></button></div>
    <div class="modal-body">
      <form id="changeEditorForm" novalidate>
        <input type="hidden" name="change_public_id" value="">
        <input type="hidden" name="row_version" value="">
        <div class="row g-3 mb-3">
          <div class="col-md-8"><label class="form-label" for="changeFieldTitle" data-i18n="specs.change_title_label"><?= htmlspecialchars($t('specs.change_title_label', 'Название изменения'), ENT_QUOTES, 'UTF-8') ?> *</label><input id="changeFieldTitle" name="title" class="form-control" maxlength="255" required></div>
          <div class="col-md-4" id="changeSlugFieldWrap"><label class="form-label" for="changeFieldSlug" data-i18n="specs.change_slug_label"><?= htmlspecialchars($t('specs.change_slug_label', 'Slug (необязательно)'), ENT_QUOTES, 'UTF-8') ?></label><input id="changeFieldSlug" name="slug" class="form-control" maxlength="120" pattern="[a-z0-9][a-z0-9._-]*" autocomplete="off"></div>
        </div>
        <div class="row g-3 mb-3">
          <div class="col-md-3" id="changeStatusFieldWrap"><label class="form-label" for="changeFieldStatus" data-i18n="specs.change_status_label"><?= htmlspecialchars($t('specs.change_status_label', 'Статус'), ENT_QUOTES, 'UTF-8') ?></label><select id="changeFieldStatus" name="status" class="form-select"><option value="draft" data-i18n="specs.column_draft"><?= htmlspecialchars($t('specs.column_draft', 'Черновик'), ENT_QUOTES, 'UTF-8') ?></option><option value="review" data-i18n="specs.column_review"><?= htmlspecialchars($t('specs.column_review', 'На проверке'), ENT_QUOTES, 'UTF-8') ?></option><option value="approved" data-i18n="specs.column_approved"><?= htmlspecialchars($t('specs.column_approved', 'Согласовано'), ENT_QUOTES, 'UTF-8') ?></option><option value="in_progress" data-i18n="specs.column_in_progress"><?= htmlspecialchars($t('specs.column_in_progress', 'В работе'), ENT_QUOTES, 'UTF-8') ?></option><option value="done" data-i18n="specs.column_done"><?= htmlspecialchars($t('specs.column_done', 'Выполнено'), ENT_QUOTES, 'UTF-8') ?></option><option value="cancelled" data-i18n="specs.column_cancelled"><?= htmlspecialchars($t('specs.column_cancelled', 'Отменено'), ENT_QUOTES, 'UTF-8') ?></option></select></div>
          <div class="col-md-5"><label class="form-label" for="changeFieldLabels" data-i18n="specs.change_labels_label"><?= htmlspecialchars($t('specs.change_labels_label', 'Метки (через запятую)'), ENT_QUOTES, 'UTF-8') ?></label><input id="changeFieldLabels" name="labels" class="form-control" maxlength="400" autocomplete="off"></div>
          <div class="col-md-4"><label class="form-label" for="changeFieldProject" data-i18n="specs.change_project_label"><?= htmlspecialchars($t('specs.change_project_label', 'Проект'), ENT_QUOTES, 'UTF-8') ?></label><select id="changeFieldProject" name="project_public_id" class="form-select"><option value="" data-i18n="specs.change_no_project"><?= htmlspecialchars($t('specs.change_no_project', 'Без проекта'), ENT_QUOTES, 'UTF-8') ?></option></select></div>
        </div>
        <div class="mb-3"><label class="form-label" for="changeFieldSummary" data-i18n="specs.change_summary_label"><?= htmlspecialchars($t('specs.change_summary_label', 'Краткое описание'), ENT_QUOTES, 'UTF-8') ?></label><input id="changeFieldSummary" name="summary" class="form-control" maxlength="500"></div>
        <div class="mb-3"><label class="form-label" for="changeFieldIntent" data-i18n="specs.change_intent_label"><?= htmlspecialchars($t('specs.change_intent_label', 'Зачем это нужно (Intent)'), ENT_QUOTES, 'UTF-8') ?></label><textarea id="changeFieldIntent" name="intent" class="form-control crm-specs-textarea" rows="3" maxlength="200000"></textarea></div>
        <div class="row g-3 mb-3">
          <div class="col-md-6"><label class="form-label" for="changeFieldScopeIn" data-i18n="specs.change_scope_in_label"><?= htmlspecialchars($t('specs.change_scope_in_label', 'Входит в объём'), ENT_QUOTES, 'UTF-8') ?></label><textarea id="changeFieldScopeIn" name="scope_in" class="form-control crm-specs-textarea" rows="3" maxlength="200000"></textarea></div>
          <div class="col-md-6"><label class="form-label" for="changeFieldScopeOut" data-i18n="specs.change_scope_out_label"><?= htmlspecialchars($t('specs.change_scope_out_label', 'Не входит в объём'), ENT_QUOTES, 'UTF-8') ?></label><textarea id="changeFieldScopeOut" name="scope_out" class="form-control crm-specs-textarea" rows="3" maxlength="200000"></textarea></div>
        </div>
        <div class="mb-3"><label class="form-label" for="changeFieldApproach" data-i18n="specs.change_approach_label"><?= htmlspecialchars($t('specs.change_approach_label', 'Подход'), ENT_QUOTES, 'UTF-8') ?></label><textarea id="changeFieldApproach" name="approach" class="form-control crm-specs-textarea" rows="3" maxlength="200000"></textarea></div>
        <div class="mb-0"><label class="form-label" for="changeFieldDesign" data-i18n="specs.change_design_label"><?= htmlspecialchars($t('specs.change_design_label', 'Дизайн'), ENT_QUOTES, 'UTF-8') ?></label><textarea id="changeFieldDesign" name="design_markdown" class="form-control crm-specs-textarea" rows="5" maxlength="200000"></textarea></div>
      </form>
    </div>
    <div class="modal-footer"><button type="button" class="btn crm-btn-secondary" data-bs-dismiss="modal" data-i18n="specs.cancel"><?= htmlspecialchars($t('specs.cancel', 'Отмена'), ENT_QUOTES, 'UTF-8') ?></button><button type="button" class="btn crm-btn-primary" id="changeEditorSaveBtn" data-i18n="specs.save"><?= htmlspecialchars($t('specs.save', 'Сохранить'), ENT_QUOTES, 'UTF-8') ?></button></div>
  </div></div>
</div>

<!-- Target modal -->
<div class="modal fade" id="targetModal" tabindex="-1" aria-hidden="true" aria-labelledby="targetModalTitle">
  <div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content">
    <div class="modal-header"><h2 class="modal-title h5" id="targetModalTitle" data-i18n="specs.add_target"><?= htmlspecialchars($t('specs.add_target', 'Добавить цель'), ENT_QUOTES, 'UTF-8') ?></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= htmlspecialchars($t('specs.cancel', 'Отмена'), ENT_QUOTES, 'UTF-8') ?>"></button></div>
    <div class="modal-body">
      <form id="targetForm" novalidate>
        <input type="hidden" name="change_public_id" value="">
        <div class="mb-3"><label class="form-label" for="targetModeSelect" data-i18n="specs.target_title"><?= htmlspecialchars($t('specs.target_title', 'Целевая спецификация'), ENT_QUOTES, 'UTF-8') ?></label><select id="targetModeSelect" class="form-select"><option value="existing" data-i18n="specs.target_existing"><?= htmlspecialchars($t('specs.target_existing', 'Существующая спецификация'), ENT_QUOTES, 'UTF-8') ?></option><option value="new" data-i18n="specs.target_new"><?= htmlspecialchars($t('specs.target_new', 'Новая спецификация'), ENT_QUOTES, 'UTF-8') ?></option></select></div>
        <div id="targetExistingWrap" class="mb-3"><label class="form-label" for="targetSpecSelect" data-i18n="specs.target_title"><?= htmlspecialchars($t('specs.target_title', 'Целевая спецификация'), ENT_QUOTES, 'UTF-8') ?></label><select id="targetSpecSelect" class="form-select"></select></div>
        <div id="targetNewWrap" class="d-none">
          <div class="row g-3 mb-3">
            <div class="col-md-7"><label class="form-label" for="targetNewTitle" data-i18n="specs.spec_title_label"><?= htmlspecialchars($t('specs.spec_title_label', 'Название'), ENT_QUOTES, 'UTF-8') ?> *</label><input id="targetNewTitle" class="form-control" maxlength="255"></div>
            <div class="col-md-5"><label class="form-label" for="targetNewSlug" data-i18n="specs.target_slug_label"><?= htmlspecialchars($t('specs.target_slug_label', 'Slug цели'), ENT_QUOTES, 'UTF-8') ?></label><input id="targetNewSlug" class="form-control" maxlength="120" pattern="[a-z0-9][a-z0-9._-]*" autocomplete="off"></div>
          </div>
          <div class="mb-3"><label class="form-label" for="targetNewPurpose" data-i18n="specs.target_purpose_label"><?= htmlspecialchars($t('specs.target_purpose_label', 'Назначение цели (Markdown)'), ENT_QUOTES, 'UTF-8') ?></label><textarea id="targetNewPurpose" class="form-control crm-specs-textarea" rows="4" maxlength="200000"></textarea></div>
        </div>
      </form>
    </div>
    <div class="modal-footer"><button type="button" class="btn crm-btn-secondary" data-bs-dismiss="modal" data-i18n="specs.cancel"><?= htmlspecialchars($t('specs.cancel', 'Отмена'), ENT_QUOTES, 'UTF-8') ?></button><button type="button" class="btn crm-btn-primary" id="targetSaveBtn" data-i18n="specs.save"><?= htmlspecialchars($t('specs.save', 'Сохранить'), ENT_QUOTES, 'UTF-8') ?></button></div>
  </div></div>
</div>

<!-- Delta modal -->
<div class="modal fade" id="deltaModal" tabindex="-1" aria-hidden="true" aria-labelledby="deltaModalTitle">
  <div class="modal-dialog modal-xl modal-dialog-scrollable"><div class="modal-content">
    <div class="modal-header"><h2 class="modal-title h5" id="deltaModalTitle" data-i18n="specs.add_delta"><?= htmlspecialchars($t('specs.add_delta', 'Добавить дельту'), ENT_QUOTES, 'UTF-8') ?></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= htmlspecialchars($t('specs.cancel', 'Отмена'), ENT_QUOTES, 'UTF-8') ?>"></button></div>
    <div class="modal-body">
      <form id="deltaForm" novalidate>
        <input type="hidden" name="target_public_id" value="">
        <input type="hidden" name="delta_public_id" value="">
        <div class="row g-3 mb-3">
          <div class="col-md-3"><label class="form-label" for="deltaFieldOp" data-i18n="specs.delta_op"><?= htmlspecialchars($t('specs.delta_op', 'Операция'), ENT_QUOTES, 'UTF-8') ?></label><select id="deltaFieldOp" class="form-select"><option value="ADDED" data-i18n="specs.op_added"><?= htmlspecialchars($t('specs.op_added', 'Добавление'), ENT_QUOTES, 'UTF-8') ?></option><option value="MODIFIED" data-i18n="specs.op_modified"><?= htmlspecialchars($t('specs.op_modified', 'Изменение'), ENT_QUOTES, 'UTF-8') ?></option><option value="REMOVED" data-i18n="specs.op_removed"><?= htmlspecialchars($t('specs.op_removed', 'Удаление'), ENT_QUOTES, 'UTF-8') ?></option></select></div>
          <div class="col-md-4"><label class="form-label" for="deltaFieldKey" data-i18n="specs.delta_key"><?= htmlspecialchars($t('specs.delta_key', 'Ключ требования'), ENT_QUOTES, 'UTF-8') ?></label><input id="deltaFieldKey" class="form-control" maxlength="96" pattern="[a-z0-9][a-z0-9._-]*" autocomplete="off"></div>
          <div class="col-md-5"><label class="form-label" for="deltaFieldStrength" data-i18n="specs.delta_strength"><?= htmlspecialchars($t('specs.delta_strength', 'Уровень (RFC 2119)'), ENT_QUOTES, 'UTF-8') ?></label><select id="deltaFieldStrength" class="form-select"><option value="must" data-i18n="specs.strength_must"><?= htmlspecialchars($t('specs.strength_must', 'Обязательно'), ENT_QUOTES, 'UTF-8') ?></option><option value="should" data-i18n="specs.strength_should"><?= htmlspecialchars($t('specs.strength_should', 'Рекомендуется'), ENT_QUOTES, 'UTF-8') ?></option><option value="may" data-i18n="specs.strength_may"><?= htmlspecialchars($t('specs.strength_may', 'Допустимо'), ENT_QUOTES, 'UTF-8') ?></option></select></div>
        </div>
        <div class="mb-3"><label class="form-label" for="deltaFieldTitle" data-i18n="specs.delta_title"><?= htmlspecialchars($t('specs.delta_title', 'Название требования'), ENT_QUOTES, 'UTF-8') ?></label><input id="deltaFieldTitle" class="form-control" maxlength="255"></div>
        <div class="mb-3"><label class="form-label" for="deltaFieldStatement" data-i18n="specs.delta_statement"><?= htmlspecialchars($t('specs.delta_statement', 'Формулировка требования (Markdown)'), ENT_QUOTES, 'UTF-8') ?></label><textarea id="deltaFieldStatement" class="form-control crm-specs-textarea" rows="5" maxlength="200000"></textarea></div>
        <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
          <span class="form-label mb-0" data-i18n="specs.delta_scenarios"><?= htmlspecialchars($t('specs.delta_scenarios', 'Сценарии (GIVEN / WHEN / THEN)'), ENT_QUOTES, 'UTF-8') ?></span>
          <button type="button" class="btn crm-btn-secondary btn-sm" id="deltaAddScenarioBtn"><i class="fa-solid fa-plus" aria-hidden="true"></i> <span data-i18n="specs.add_scenario"><?= htmlspecialchars($t('specs.add_scenario', 'Добавить сценарий'), ENT_QUOTES, 'UTF-8') ?></span></button>
        </div>
        <div id="deltaScenarios" class="crm-specs-scenarios-editor"></div>
      </form>
    </div>
    <div class="modal-footer"><button type="button" class="btn crm-btn-secondary" data-bs-dismiss="modal" data-i18n="specs.cancel"><?= htmlspecialchars($t('specs.cancel', 'Отмена'), ENT_QUOTES, 'UTF-8') ?></button><button type="button" class="btn crm-btn-primary" id="deltaSaveBtn" data-i18n="specs.save"><?= htmlspecialchars($t('specs.save', 'Сохранить'), ENT_QUOTES, 'UTF-8') ?></button></div>
  </div></div>
</div>

<template id="scenarioRowTemplate">
  <div class="crm-specs-scenario-row">
    <div class="crm-specs-scenario-grid">
      <div><label class="form-label small" data-i18n="specs.scenario_name"><?= htmlspecialchars($t('specs.scenario_name', 'Название сценария'), ENT_QUOTES, 'UTF-8') ?></label><input class="form-control form-control-sm scenario-name" maxlength="255" data-i18n-placeholder="specs.scenario_name" placeholder="<?= htmlspecialchars($t('specs.scenario_name', 'Название сценария'), ENT_QUOTES, 'UTF-8') ?>"></div>
      <div><label class="form-label small" data-i18n="specs.scenario_given"><?= htmlspecialchars($t('specs.scenario_given', 'Дано (контекст)'), ENT_QUOTES, 'UTF-8') ?></label><input class="form-control form-control-sm scenario-given" maxlength="2000" data-i18n-placeholder="specs.scenario_given" placeholder="<?= htmlspecialchars($t('specs.scenario_given', 'Дано (контекст)'), ENT_QUOTES, 'UTF-8') ?>"></div>
      <div><label class="form-label small" data-i18n="specs.scenario_when"><?= htmlspecialchars($t('specs.scenario_when', 'Когда (действие)'), ENT_QUOTES, 'UTF-8') ?></label><input class="form-control form-control-sm scenario-when" maxlength="2000" data-i18n-placeholder="specs.scenario_when" placeholder="<?= htmlspecialchars($t('specs.scenario_when', 'Когда (действие)'), ENT_QUOTES, 'UTF-8') ?>"></div>
      <div><label class="form-label small" data-i18n="specs.scenario_then"><?= htmlspecialchars($t('specs.scenario_then', 'Тогда (результат)'), ENT_QUOTES, 'UTF-8') ?></label><input class="form-control form-control-sm scenario-then" maxlength="2000" data-i18n-placeholder="specs.scenario_then" placeholder="<?= htmlspecialchars($t('specs.scenario_then', 'Тогда (результат)'), ENT_QUOTES, 'UTF-8') ?>"></div>
    </div>
    <button type="button" class="btn crm-btn-ghost crm-btn-icon crm-specs-scenario-remove" data-i18n-title="specs.remove_scenario" data-i18n-aria-label="specs.remove_scenario" title="<?= htmlspecialchars($t('specs.remove_scenario', 'Удалить сценарий'), ENT_QUOTES, 'UTF-8') ?>" aria-label="<?= htmlspecialchars($t('specs.remove_scenario', 'Удалить сценарий'), ENT_QUOTES, 'UTF-8') ?>"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
  </div>
</template>

<!-- Task modal -->
<div class="modal fade" id="taskModal" tabindex="-1" aria-hidden="true" aria-labelledby="taskModalTitle">
  <div class="modal-dialog modal-dialog-scrollable"><div class="modal-content">
    <div class="modal-header"><h2 class="modal-title h5" id="taskModalTitle" data-i18n="specs.task_add"><?= htmlspecialchars($t('specs.task_add', 'Добавить задачу'), ENT_QUOTES, 'UTF-8') ?></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= htmlspecialchars($t('specs.cancel', 'Отмена'), ENT_QUOTES, 'UTF-8') ?>"></button></div>
    <div class="modal-body">
      <form id="taskForm" novalidate>
        <input type="hidden" name="change_public_id" value="">
        <input type="hidden" name="task_public_id" value="">
        <div class="mb-3"><label class="form-label" for="taskFieldTitle" data-i18n="specs.task_title_label"><?= htmlspecialchars($t('specs.task_title_label', 'Название задачи'), ENT_QUOTES, 'UTF-8') ?> *</label><input id="taskFieldTitle" class="form-control" maxlength="255" required></div>
        <div class="mb-3"><label class="form-label" for="taskFieldDetails" data-i18n="specs.task_details_label"><?= htmlspecialchars($t('specs.task_details_label', 'Детали'), ENT_QUOTES, 'UTF-8') ?></label><textarea id="taskFieldDetails" class="form-control" rows="3" maxlength="5000"></textarea></div>
        <div class="form-check d-none" id="taskDoneWrap"><input class="form-check-input" type="checkbox" id="taskFieldDone"><label class="form-check-label" for="taskFieldDone" data-i18n="specs.column_done"><?= htmlspecialchars($t('specs.column_done', 'Выполнено'), ENT_QUOTES, 'UTF-8') ?></label></div>
      </form>
    </div>
    <div class="modal-footer"><button type="button" class="btn crm-btn-secondary" data-bs-dismiss="modal" data-i18n="specs.cancel"><?= htmlspecialchars($t('specs.cancel', 'Отмена'), ENT_QUOTES, 'UTF-8') ?></button><button type="button" class="btn crm-btn-primary" id="taskSaveBtn" data-i18n="specs.save"><?= htmlspecialchars($t('specs.save', 'Сохранить'), ENT_QUOTES, 'UTF-8') ?></button></div>
  </div></div>
</div>

<!-- Confirm modal -->
<div class="modal fade" id="specsConfirmModal" tabindex="-1" aria-hidden="true" aria-labelledby="specsConfirmTitle">
  <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
    <div class="modal-header"><h2 class="modal-title h5" id="specsConfirmTitle" data-i18n="specs.confirm_delete_title"><?= htmlspecialchars($t('specs.confirm_delete_title', 'Подтвердите действие'), ENT_QUOTES, 'UTF-8') ?></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= htmlspecialchars($t('specs.cancel', 'Отмена'), ENT_QUOTES, 'UTF-8') ?>"></button></div>
    <div class="modal-body"><p id="specsConfirmBody" class="mb-0"></p></div>
    <div class="modal-footer"><button type="button" class="btn crm-btn-secondary" data-bs-dismiss="modal" data-i18n="specs.cancel"><?= htmlspecialchars($t('specs.cancel', 'Отмена'), ENT_QUOTES, 'UTF-8') ?></button><button type="button" class="btn crm-btn-primary" id="specsConfirmBtn" data-i18n="specs.confirm_btn"><?= htmlspecialchars($t('specs.confirm_btn', 'Подтвердить'), ENT_QUOTES, 'UTF-8') ?></button></div>
  </div></div>
</div>
