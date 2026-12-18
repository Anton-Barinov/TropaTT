<?php declare(strict_types=1); ?>
<?php $title = $t('project_lessons.title', 'TropaTT — Уроки проектов'); ?>
<body data-page="project-lessons" data-protected="1" data-ajax="1">
<div class="crm-app">
  <aside class="crm-sidebar">
    <div class="crm-brand"><span class="crm-brand-mark"></span> <?= htmlspecialchars($t('app.name', 'TropaTT'), ENT_QUOTES, 'UTF-8') ?></div>
    <nav class="nav flex-column crm-nav"></nav>
  </aside>
  <div class="crm-main-wrap">
    <header class="crm-topbar py-2"><div class="container-fluid d-flex align-items-center gap-2">
      <button class="btn crm-btn-secondary d-xl-none" id="sidebarToggle" type="button" aria-label="<?= htmlspecialchars($t('project_lessons.nav_toggle', 'Открыть меню'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-aria-label="project_lessons.nav_toggle"><i class="fa-solid fa-bars" aria-hidden="true"></i></button>
      <div class="ms-auto d-flex gap-2" data-global-actions="1"><button class="btn crm-btn-ghost crm-btn-icon" type="button" data-global-notifications data-bs-toggle="popover" data-bs-html="true" data-bs-content="<div class='text-muted small'><?= htmlspecialchars($t('project_lessons.loading', 'Загрузка...'), ENT_QUOTES, 'UTF-8') ?></div>" aria-label="<?= htmlspecialchars($t('project_lessons.notifications', 'Уведомления'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-aria-label="project_lessons.notifications"><i class="fa-regular fa-bell" aria-hidden="true"></i></button></div>
    </div></header>
    <main class="crm-content crm-lessons-page">
      <?php
      $actionsHtml = '<button class="btn crm-btn-secondary btn-sm" type="button" id="plRefreshBtn" title="' . htmlspecialchars($t('project_lessons.btn_refresh', 'Обновить'), ENT_QUOTES, 'UTF-8') . '" aria-label="' . htmlspecialchars($t('project_lessons.btn_refresh', 'Обновить'), ENT_QUOTES, 'UTF-8') . '" data-i18n-title="project_lessons.btn_refresh" data-i18n-aria-label="project_lessons.btn_refresh"><i class="fa-solid fa-arrows-rotate" aria-hidden="true"></i></button>'
        . '<button class="btn crm-btn-primary btn-sm" type="button" id="plNewBtn" data-i18n="project_lessons.btn_new"><i class="fa-solid fa-plus" aria-hidden="true"></i> ' . htmlspecialchars($t('project_lessons.btn_new', 'Предложить урок'), ENT_QUOTES, 'UTF-8') . '</button>';
      crm_page_head(
          [
              ['label' => $t('page.home', 'Главная'), 'href' => 'index.php?route=dashboard'],
              ['label' => $t('project_lessons.page_title', 'Уроки проектов'), 'active' => true],
          ],
          $t('project_lessons.page_title', 'Уроки проектов'),
          $t('project_lessons.subtitle', 'Проверенные командные уроки проекта: участники и агенты предлагают выводы, модератор проекта одобряет их для всей команды.'),
          $actionsHtml
      );
      ?>
      <div class="crm-lessons-hint">
        <i class="fa-solid fa-shield-halved" aria-hidden="true"></i>
        <span data-i18n="project_lessons.hint"><?= htmlspecialchars($t('project_lessons.hint', 'Одобренные уроки видны всем участникам проекта. Предложения на модерации и отклонённые уроки видны только автору и модераторам проекта.'), ENT_QUOTES, 'UTF-8') ?></span>
      </div>

      <div class="crm-card crm-section-card crm-lessons-toolbar" id="plFilters">
        <div class="crm-lessons-project-wrap">
          <label class="form-label small mb-1" for="plProjectSelect" data-i18n="project_lessons.project_label"><?= htmlspecialchars($t('project_lessons.project_label', 'Проект'), ENT_QUOTES, 'UTF-8') ?></label>
          <select id="plProjectSelect" class="form-select form-select-sm" aria-label="<?= htmlspecialchars($t('project_lessons.project_label', 'Проект'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-aria-label="project_lessons.project_label"></select>
        </div>
        <div class="crm-lessons-filter-wrap">
          <label class="form-label small mb-1" for="plStatusFilter" data-i18n="project_lessons.status_label"><?= htmlspecialchars($t('project_lessons.status_label', 'Статус'), ENT_QUOTES, 'UTF-8') ?></label>
          <select id="plStatusFilter" class="form-select form-select-sm" aria-label="<?= htmlspecialchars($t('project_lessons.status_label', 'Статус'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-aria-label="project_lessons.status_label">
            <option value="approved" data-i18n="project_lessons.status_approved"><?= htmlspecialchars($t('project_lessons.status_approved', 'Одобренные'), ENT_QUOTES, 'UTF-8') ?></option>
            <option value="pending" data-i18n="project_lessons.status_pending"><?= htmlspecialchars($t('project_lessons.status_pending', 'На модерации'), ENT_QUOTES, 'UTF-8') ?></option>
            <option value="rejected" data-i18n="project_lessons.status_rejected"><?= htmlspecialchars($t('project_lessons.status_rejected', 'Отклонённые'), ENT_QUOTES, 'UTF-8') ?></option>
            <option value="all" data-i18n="project_lessons.status_all"><?= htmlspecialchars($t('project_lessons.status_all', 'Все'), ENT_QUOTES, 'UTF-8') ?></option>
          </select>
        </div>
        <div class="crm-lessons-search-wrap">
          <label class="form-label small mb-1" for="plSearchInput" data-i18n="project_lessons.search_label"><?= htmlspecialchars($t('project_lessons.search_label', 'Поиск'), ENT_QUOTES, 'UTF-8') ?></label>
          <input id="plSearchInput" class="form-control form-control-sm" type="search" maxlength="500" autocomplete="off" placeholder="<?= htmlspecialchars($t('project_lessons.search_placeholder', 'По названию, ситуации, уроку или ключу'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-placeholder="project_lessons.search_placeholder" aria-label="<?= htmlspecialchars($t('project_lessons.search_label', 'Поиск'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-aria-label="project_lessons.search_label">
        </div>
        <div class="crm-lessons-tag-wrap">
          <label class="form-label small mb-1" for="plTagFilter" data-i18n="project_lessons.filter_tag_label"><?= htmlspecialchars($t('project_lessons.filter_tag_label', 'Тег'), ENT_QUOTES, 'UTF-8') ?></label>
          <input id="plTagFilter" class="form-control form-control-sm" type="text" maxlength="48" autocomplete="off" placeholder="<?= htmlspecialchars($t('project_lessons.filter_tag_placeholder', 'Например: mysql'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-placeholder="project_lessons.filter_tag_placeholder" aria-label="<?= htmlspecialchars($t('project_lessons.filter_tag_label', 'Тег'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-aria-label="project_lessons.filter_tag_label">
        </div>
        <div class="crm-lessons-reset-wrap">
          <button class="btn crm-btn-secondary btn-sm" type="button" id="plResetFiltersBtn" data-i18n="project_lessons.filter_reset"><?= htmlspecialchars($t('project_lessons.filter_reset', 'Сбросить'), ENT_QUOTES, 'UTF-8') ?></button>
        </div>
      </div>

      <div class="crm-lessons-section-head">
        <h2 class="h6 mb-0" data-i18n="project_lessons.list_heading"><?= htmlspecialchars($t('project_lessons.list_heading', 'Уроки проекта'), ENT_QUOTES, 'UTF-8') ?></h2>
        <span class="crm-lessons-source-hint" data-i18n="project_lessons.source_hint"><?= htmlspecialchars($t('project_lessons.source_hint', 'MCP: crm_project_lesson · модерация руководителем проекта'), ENT_QUOTES, 'UTF-8') ?></span>
      </div>
      <div id="plList" class="crm-lessons-list" aria-live="polite"></div>

      <div class="crm-lessons-pagination" id="plPagination">
        <button class="btn crm-btn-secondary btn-sm" type="button" id="plPrevBtn" data-i18n="project_lessons.prev_page"><?= htmlspecialchars($t('project_lessons.prev_page', 'Назад'), ENT_QUOTES, 'UTF-8') ?></button>
        <span id="plPageInfo" class="crm-lessons-page-info"></span>
        <button class="btn crm-btn-secondary btn-sm" type="button" id="plNextBtn" data-i18n="project_lessons.next_page"><?= htmlspecialchars($t('project_lessons.next_page', 'Вперёд'), ENT_QUOTES, 'UTF-8') ?></button>
      </div>
    </main>
  </div>
</div>

<div id="plToast" class="crm-lessons-toast" role="status" aria-live="polite"></div>

<!-- Create/Edit proposal modal -->
<div class="modal fade" id="plEditorModal" tabindex="-1" aria-hidden="true" aria-labelledby="plEditorTitle">
  <div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content">
    <div class="modal-header">
      <h2 class="modal-title h5" id="plEditorTitle" data-i18n="project_lessons.new_title"><?= htmlspecialchars($t('project_lessons.new_title', 'Предложить урок проекта'), ENT_QUOTES, 'UTF-8') ?></h2>
      <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= htmlspecialchars($t('project_lessons.cancel', 'Отмена'), ENT_QUOTES, 'UTF-8') ?>"></button>
    </div>
    <div class="modal-body">
      <form id="plEditorForm" novalidate>
        <input type="hidden" name="public_id" value="">
        <input type="hidden" name="row_version" value="">
        <input type="hidden" name="project_public_id" value="">
        <input type="hidden" name="source_experience_public_id" value="">
        <div class="alert alert-light border small py-2 px-3 d-none align-items-center justify-content-between gap-2" id="plSourceHint" role="status">
          <span id="plSourceHintText"></span>
          <button type="button" class="btn crm-btn-ghost btn-sm px-1" id="plSourceClearBtn" data-i18n="project_lessons.source_experience_clear"><?= htmlspecialchars($t('project_lessons.source_experience_clear', 'Отвязать'), ENT_QUOTES, 'UTF-8') ?></button>
        </div>
        <div class="mb-3">
          <label class="form-label" for="plFieldTitle" data-i18n="project_lessons.title_field_label"><?= htmlspecialchars($t('project_lessons.title_field_label', 'Название урока'), ENT_QUOTES, 'UTF-8') ?> *</label>
          <input id="plFieldTitle" name="title" class="form-control" maxlength="200" autocomplete="off" placeholder="<?= htmlspecialchars($t('project_lessons.title_placeholder', 'Например: Не запускайте миграции без бэкапа'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-placeholder="project_lessons.title_placeholder" required>
        </div>
        <div class="mb-3">
          <label class="form-label" for="plFieldSituation" data-i18n="project_lessons.situation_label"><?= htmlspecialchars($t('project_lessons.situation_label', 'Когда применимо (контекст)'), ENT_QUOTES, 'UTF-8') ?></label>
          <textarea id="plFieldSituation" name="situation" class="form-control" rows="3" maxlength="4000" placeholder="<?= htmlspecialchars($t('project_lessons.situation_placeholder', 'Ситуация, симптом или условия, в которых урок помогает'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-placeholder="project_lessons.situation_placeholder"></textarea>
        </div>
        <div class="mb-3">
          <label class="form-label" for="plFieldLesson" data-i18n="project_lessons.body_label"><?= htmlspecialchars($t('project_lessons.body_label', 'Текст урока'), ENT_QUOTES, 'UTF-8') ?> *</label>
          <textarea id="plFieldLesson" name="lesson" class="form-control" rows="6" maxlength="4000" placeholder="<?= htmlspecialchars($t('project_lessons.body_placeholder', 'Что делать и чего избегать, чтобы команда повторила правильное решение'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-placeholder="project_lessons.body_placeholder" required></textarea>
        </div>
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label" for="plFieldTags" data-i18n="project_lessons.tags_label"><?= htmlspecialchars($t('project_lessons.tags_label', 'Теги (через запятую)'), ENT_QUOTES, 'UTF-8') ?></label>
            <input id="plFieldTags" name="tags" class="form-control" maxlength="400" autocomplete="off" placeholder="mysql, deployment, testing" data-i18n-placeholder="project_lessons.tags_placeholder">
          </div>
          <div class="col-md-6">
            <label class="form-label" for="plFieldTransferKey" data-i18n="project_lessons.transfer_key_label"><?= htmlspecialchars($t('project_lessons.transfer_key_label', 'Ключ переноса'), ENT_QUOTES, 'UTF-8') ?></label>
            <input id="plFieldTransferKey" name="transfer_key" class="form-control" maxlength="160" autocomplete="off" placeholder="mysql:migration:backup" data-i18n-placeholder="project_lessons.transfer_key_placeholder">
          </div>
        </div>
        <div class="form-text mt-3" data-i18n="project_lessons.editor_hint"><?= htmlspecialchars($t('project_lessons.editor_hint', 'Новый урок и изменения отклонённого урока попадают на модерацию к руководителю проекта. Не указывайте секреты и персональные данные.'), ENT_QUOTES, 'UTF-8') ?></div>
      </form>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn crm-btn-secondary" data-bs-dismiss="modal" data-i18n="project_lessons.cancel"><?= htmlspecialchars($t('project_lessons.cancel', 'Отмена'), ENT_QUOTES, 'UTF-8') ?></button>
      <button type="button" class="btn crm-btn-primary" id="plEditorSaveBtn" data-i18n="project_lessons.save"><?= htmlspecialchars($t('project_lessons.save', 'Сохранить'), ENT_QUOTES, 'UTF-8') ?></button>
    </div>
  </div></div>
</div>

<!-- Detail modal -->
<div class="modal fade" id="plDetailModal" tabindex="-1" aria-hidden="true" aria-labelledby="plDetailTitle">
  <div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content">
    <div class="modal-header">
      <h2 class="modal-title h5" id="plDetailTitle" data-i18n="project_lessons.details_title"><?= htmlspecialchars($t('project_lessons.details_title', 'Урок проекта'), ENT_QUOTES, 'UTF-8') ?></h2>
      <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= htmlspecialchars($t('project_lessons.close', 'Закрыть'), ENT_QUOTES, 'UTF-8') ?>"></button>
    </div>
    <div class="modal-body" id="plDetailBody"></div>
    <div class="modal-footer">
      <button type="button" class="btn crm-btn-secondary" data-bs-dismiss="modal" data-i18n="project_lessons.close"><?= htmlspecialchars($t('project_lessons.close', 'Закрыть'), ENT_QUOTES, 'UTF-8') ?></button>
    </div>
  </div></div>
</div>

<!-- Moderation decision modal -->
<div class="modal fade" id="plReviewModal" tabindex="-1" aria-hidden="true" aria-labelledby="plReviewTitle">
  <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
    <div class="modal-header">
      <h2 class="modal-title h5" id="plReviewTitle" data-i18n="project_lessons.review_title"><?= htmlspecialchars($t('project_lessons.review_title', 'Решение по уроку'), ENT_QUOTES, 'UTF-8') ?></h2>
      <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= htmlspecialchars($t('project_lessons.cancel', 'Отмена'), ENT_QUOTES, 'UTF-8') ?>"></button>
    </div>
    <div class="modal-body">
      <input type="hidden" id="plReviewAction" value="">
      <input type="hidden" id="plReviewLessonId" value="">
      <input type="hidden" id="plReviewRowVersion" value="">
      <p id="plReviewHelp" class="text-muted small"></p>
      <label class="form-label" for="plReviewNote" data-i18n="project_lessons.review_note_label"><?= htmlspecialchars($t('project_lessons.review_note_label', 'Комментарий модератора'), ENT_QUOTES, 'UTF-8') ?></label>
      <textarea id="plReviewNote" class="form-control" rows="3" maxlength="1000" placeholder="<?= htmlspecialchars($t('project_lessons.review_note_placeholder', 'Коротко объясните решение'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-placeholder="project_lessons.review_note_placeholder"></textarea>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn crm-btn-secondary" data-bs-dismiss="modal" data-i18n="project_lessons.cancel"><?= htmlspecialchars($t('project_lessons.cancel', 'Отмена'), ENT_QUOTES, 'UTF-8') ?></button>
      <button type="button" class="btn crm-btn-primary" id="plReviewConfirmBtn" data-i18n="project_lessons.review_confirm"><?= htmlspecialchars($t('project_lessons.review_confirm', 'Подтвердить'), ENT_QUOTES, 'UTF-8') ?></button>
    </div>
  </div></div>
</div>

<!-- Confirm modal -->
<div class="modal fade" id="plConfirmModal" tabindex="-1" aria-hidden="true" aria-labelledby="plConfirmTitle">
  <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
    <div class="modal-header">
      <h2 class="modal-title h5" id="plConfirmTitle" data-i18n="project_lessons.delete_confirm_title"><?= htmlspecialchars($t('project_lessons.delete_confirm_title', 'Удалить урок проекта?'), ENT_QUOTES, 'UTF-8') ?></h2>
      <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= htmlspecialchars($t('project_lessons.cancel', 'Отмена'), ENT_QUOTES, 'UTF-8') ?>"></button>
    </div>
    <div class="modal-body"><p id="plConfirmBody" class="mb-0"></p></div>
    <div class="modal-footer">
      <button type="button" class="btn crm-btn-secondary" data-bs-dismiss="modal" data-i18n="project_lessons.cancel"><?= htmlspecialchars($t('project_lessons.cancel', 'Отмена'), ENT_QUOTES, 'UTF-8') ?></button>
      <button type="button" class="btn crm-btn-danger" id="plConfirmBtn" data-i18n="project_lessons.confirm_delete_btn"><?= htmlspecialchars($t('project_lessons.confirm_delete_btn', 'Удалить'), ENT_QUOTES, 'UTF-8') ?></button>
    </div>
  </div></div>
</div>
