<?php declare(strict_types=1); ?>
<?php $title = $t('project_detail.title', 'TropaTT — Карточка проекта'); ?>
<body data-page="projects" data-protected="1">
<div class="crm-app">
<aside class="crm-sidebar"><div class="crm-brand"><span class="crm-brand-mark"></span> <?= htmlspecialchars($t('app.name', 'TropaTT'), ENT_QUOTES, 'UTF-8') ?></div><nav class="nav flex-column crm-nav"></nav></aside>
<div class="crm-main-wrap"><header class="crm-topbar py-2"><div class="container-fluid"></div></header>
<main class="crm-content">

<div class="crm-page-head">
  <div>
    <ol class="breadcrumb mb-1">
      <li class="breadcrumb-item"><a href="index.php?route=projects" data-i18n="projects.breadcrumb"><?= htmlspecialchars($t('projects.breadcrumb', 'Проекты'), ENT_QUOTES, 'UTF-8') ?></a></li>
      <li class="breadcrumb-item active" id="projectBreadcrumbTitle" data-i18n="project_detail.breadcrumb"><?= htmlspecialchars($t('project_detail.breadcrumb', 'Карточка проекта'), ENT_QUOTES, 'UTF-8') ?></li>
    </ol>
    <h1 class="crm-page-title" data-i18n="project_detail.page_title"><?= htmlspecialchars($t('project_detail.page_title', 'Карточка проекта'), ENT_QUOTES, 'UTF-8') ?></h1>
    <p class="crm-subtitle" data-i18n="project_detail.loading_data"><?= htmlspecialchars($t('project_detail.loading_data', 'Загрузка данных проекта...'), ENT_QUOTES, 'UTF-8') ?></p>
    <div class="d-flex gap-2 flex-wrap mt-2">
      <span class="crm-chip" id="projectPublicIdChip" data-i18n="project_detail.label_id"><?= htmlspecialchars($t('project_detail.label_id', 'ID: —'), ENT_QUOTES, 'UTF-8') ?></span>
      <span class="crm-chip" id="projectRowVersionChip" data-i18n="project_detail.label_version"><?= htmlspecialchars($t('project_detail.label_version', 'Версия: —'), ENT_QUOTES, 'UTF-8') ?></span>
      <span class="crm-badge archived" id="projectStatusBadge">—</span>
    </div>
  </div>
  <div class="crm-page-actions">
    <button class="btn crm-btn-secondary" type="button" data-open-drawer="projectQuickPreviewDrawer" data-i18n="project_detail.btn_preview"><?= htmlspecialchars($t('project_detail.btn_preview', 'Предпросмотр'), ENT_QUOTES, 'UTF-8') ?></button>
    <?php if (empty($is_external_user)): // client portal: internal-only control ?><button class="btn crm-btn-primary" type="button" data-open-modal="projectEditModal" id="projectHeaderEditBtn" data-i18n="project_detail.btn_edit"><?= htmlspecialchars($t('project_detail.btn_edit', 'Редактировать'), ENT_QUOTES, 'UTF-8') ?></button>
    <div class="crm-pr-menu-wrap">
      <button class="btn crm-btn-secondary crm-pr-menu-btn" type="button" id="projectMoreBtn" aria-haspopup="menu" aria-expanded="false" aria-label="<?= htmlspecialchars($t('project_detail.btn_more', 'Ещё действия'), ENT_QUOTES, 'UTF-8') ?>"><span aria-hidden="true">⋯</span></button>
      <div class="crm-pr-menu" id="projectMoreMenu" role="menu">
        <a href="index.php?route=projects" role="menuitem" data-i18n="project_detail.link_back_to_projects"><?= htmlspecialchars($t('project_detail.link_back_to_projects', 'К списку проектов'), ENT_QUOTES, 'UTF-8') ?></a>
        <a href="index.php?route=companies" role="menuitem" data-i18n="project_detail.link_companies"><?= htmlspecialchars($t('project_detail.link_companies', 'Компании'), ENT_QUOTES, 'UTF-8') ?></a>
        <a href="index.php?route=contacts" role="menuitem" data-i18n="project_detail.link_contacts"><?= htmlspecialchars($t('project_detail.link_contacts', 'Контакты'), ENT_QUOTES, 'UTF-8') ?></a>
        <div class="crm-pr-menu-divider" role="separator"></div>
        <button type="button" id="projectArchiveMenuBtn" role="menuitem" class="crm-pr-menu-danger" data-i18n="project_detail.menu_archive_project"><?= htmlspecialchars($t('project_detail.menu_archive_project', 'Архивировать проект'), ENT_QUOTES, 'UTF-8') ?></button>
      </div><?php endif; ?>
    </div>
  </div>
</div>

<div class="crm-pr-rail-wrap" id="projectProgressRail">
  <div class="crm-pr-rail-label"><span data-i18n="project_detail.progress_rail_label"><?= htmlspecialchars($t('project_detail.progress_rail_label', 'Прогресс проекта'), ENT_QUOTES, 'UTF-8') ?></span><b id="projectProgressRailValue">0%</b></div>
  <div class="crm-pr-rail"><span id="projectProgressRailFill" style="width:0%"></span></div>
</div>

<div class="crm-pr-tabs" role="tablist" aria-label="<?= htmlspecialchars($t('project_detail.tabs_label', 'Разделы проекта'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-aria-label="project_detail.tabs_label">
  <button class="crm-pr-tab active" type="button" role="tab" aria-selected="true" data-project-tab="overview" id="projectTabOverview" data-i18n="project_detail.tab_overview"><?= htmlspecialchars($t('project_detail.tab_overview', 'Обзор'), ENT_QUOTES, 'UTF-8') ?></button>
  <button class="crm-pr-tab" type="button" role="tab" aria-selected="false" data-project-tab="tasks" id="projectTabTasks"><span data-i18n="project_detail.tab_tasks"><?= htmlspecialchars($t('project_detail.tab_tasks', 'Задачи'), ENT_QUOTES, 'UTF-8') ?></span> <span class="crm-pr-tab-count" id="projectTaskTabCount">0</span></button>
<?php if (empty($is_external_user)): ?>
  <button class="crm-pr-tab" type="button" role="tab" aria-selected="false" data-project-tab="files" id="projectTabFiles"><span data-i18n="project_detail.tab_files"><?= htmlspecialchars($t('project_detail.tab_files', 'Файлы'), ENT_QUOTES, 'UTF-8') ?></span> <span class="crm-pr-tab-count" id="projectFilesTabCount">0</span></button>
<?php endif; ?>
  <button class="crm-pr-tab" type="button" role="tab" aria-selected="false" data-project-tab="chat" id="projectTabChat" data-i18n="project_detail.tab_client_chat"><?= htmlspecialchars($t('project_detail.tab_client_chat', 'Чат'), ENT_QUOTES, 'UTF-8') ?></button>
<?php if (empty($is_external_user)): // client portal: internal-only block ?>
  <button class="crm-pr-tab" type="button" role="tab" aria-selected="false" data-project-tab="ai" id="projectTabAi" data-i18n="project_detail.tab_ai"><?= htmlspecialchars($t('project_detail.tab_ai', 'AI-инсайты'), ENT_QUOTES, 'UTF-8') ?></button>
<?php endif; ?>
<?php if (empty($is_external_user)): // client portal: internal-only block ?>
  <button class="crm-pr-tab" type="button" role="tab" aria-selected="false" data-project-tab="activity" id="projectTabActivity" data-i18n="project_detail.tab_activity"><?= htmlspecialchars($t('project_detail.tab_activity', 'Активность'), ENT_QUOTES, 'UTF-8') ?></button>
<?php endif; ?>
</div>

<!-- ============ OVERVIEW ============ -->
<div class="crm-pr-panel active" data-project-panel="overview" role="tabpanel">
  <section class="crm-card crm-pr-hero mb-3">
    <div class="crm-pr-hero-ring" id="projectProgressRing"></div>
    <div class="crm-pr-v-divider" aria-hidden="true"></div>
    <div class="crm-pr-hero-facts" id="projectMetricsList"><div class="text-muted" data-i18n="page.loading"><?= htmlspecialchars($t('page.loading', 'Загрузка'), ENT_QUOTES, 'UTF-8') ?></div></div>
  </section>

  <div class="crm-pr-cols">
    <div class="crm-pr-col-main">
      <section class="crm-card mb-3">
        <div class="crm-pr-card-head">
          <h2 class="h6 mb-0" data-i18n="project_detail.section_about"><?= htmlspecialchars($t('project_detail.section_about', 'О проекте'), ENT_QUOTES, 'UTF-8') ?></h2>
          <button class="crm-inline-icon-btn" type="button" data-open-modal="projectEditModal" aria-label="<?= htmlspecialchars($t('project_detail.btn_edit', 'Редактировать'), ENT_QUOTES, 'UTF-8') ?>" title="<?= htmlspecialchars($t('project_detail.btn_edit', 'Редактировать'), ENT_QUOTES, 'UTF-8') ?>"><i class="fa-solid fa-pen" aria-hidden="true"></i></button>
        </div>
        <div id="projectEditAccessNote" class="alert alert-secondary py-2" data-i18n="project_detail.edit_access_note"><?= htmlspecialchars($t('project_detail.edit_access_note', 'Права редактирования проверяются...'), ENT_QUOTES, 'UTF-8') ?></div>
        <div class="crm-pr-id-grid" id="projectAboutGrid"><div class="text-muted" data-i18n="project_detail.loading_parameters"><?= htmlspecialchars($t('project_detail.loading_parameters', 'Загрузка параметров проекта...'), ENT_QUOTES, 'UTF-8') ?></div></div>
      </section>

      <section class="crm-card mb-3" id="projectAiCompactCard">
        <div class="crm-pr-card-head">
          <div>
            <h2 class="h6 mb-0" data-i18n="project_detail.section_ai"><?= htmlspecialchars($t('project_detail.section_ai', 'AI по проекту'), ENT_QUOTES, 'UTF-8') ?></h2>
            <div class="small text-muted" id="projectAiCompactState" data-i18n="project_detail.ai_state_idle"><?= htmlspecialchars($t('project_detail.ai_state_idle', 'AI-сводка проекта не сформирована.'), ENT_QUOTES, 'UTF-8') ?></div>
          </div>
          <div class="crm-pr-segmented" role="tablist" aria-label="<?= htmlspecialchars($t('project_detail.ai_segment_label', 'Раздел AI'), ENT_QUOTES, 'UTF-8') ?>">
            <button type="button" class="active" data-ai-segment="summary" role="tab" aria-selected="true" data-i18n="project_detail.ai_segment_summary"><?= htmlspecialchars($t('project_detail.ai_segment_summary', 'Сводка'), ENT_QUOTES, 'UTF-8') ?></button>
            <button type="button" data-ai-segment="risks" role="tab" aria-selected="false" data-i18n="project_detail.ai_segment_risks"><?= htmlspecialchars($t('project_detail.ai_segment_risks', 'Риски'), ENT_QUOTES, 'UTF-8') ?></button>
          </div>
        </div>
        <div class="crm-pr-ai-compact-body">
          <div class="crm-pr-ai-compact-panel active" data-ai-panel="summary">
            <div class="crm-pr-ai-compact-text" id="projectAiCompactSummary" data-i18n="project_detail.ai_summary_empty"><?= htmlspecialchars($t('project_detail.ai_summary_empty', 'Нажмите «AI-сводка», чтобы получить AI-рекомендацию по проекту.'), ENT_QUOTES, 'UTF-8') ?></div>
          </div>
          <div class="crm-pr-ai-compact-panel" data-ai-panel="risks">
            <div class="crm-pr-ai-compact-list" id="projectAiCompactRisks">—</div>
          </div>
        </div>
        <div class="mt-2">
          <button class="btn btn-sm crm-btn-secondary" type="button" id="projectAiCompactOpenBtn" data-i18n="project_detail.ai_open_full"><?= htmlspecialchars($t('project_detail.ai_open_full', 'Открыть AI-инсайты'), ENT_QUOTES, 'UTF-8') ?></button>
        </div>
      </section>
    </div>

    <div class="crm-pr-col-side">
      <?= module_position('project.detail.sidebar', ['route' => $route ?? 'project-detail', 'project_public_id' => (string)($_GET['project_public_id'] ?? '')]) ?>
<?php if (empty($is_external_user)): // client portal: internal-only block ?>
      <section class="crm-card mb-3"><h2 class="h6" data-i18n="project_detail.section_team"><?= htmlspecialchars($t('project_detail.section_team', 'Команда'), ENT_QUOTES, 'UTF-8') ?></h2><div id="projectTeamList"><div class="text-muted" data-i18n="page.loading"><?= htmlspecialchars($t('page.loading', 'Загрузка...'), ENT_QUOTES, 'UTF-8') ?></div></div></section>
<?php endif; ?>
<?php if (empty($is_external_user)): // client portal: internal-only block ?>
      <section class="crm-card mb-3 d-none" id="projectRatesSection"><h2 class="h6" data-i18n="project_detail.section_rates"><?= htmlspecialchars($t('project_detail.section_rates', 'Прайс проекта'), ENT_QUOTES, 'UTF-8') ?></h2><div id="projectRatesBlock"><div class="text-muted" data-i18n="page.loading"><?= htmlspecialchars($t('page.loading', 'Загрузка...'), ENT_QUOTES, 'UTF-8') ?></div></div></section>
<?php endif; ?>
<?php if (empty($is_external_user)): // client portal: internal-only block ?>
      <section class="crm-card mb-3" id="projectKnowledgeSection"><h2 class="h6" data-i18n="project_detail.section_knowledge"><?= htmlspecialchars($t('project_detail.section_knowledge', 'База знаний'), ENT_QUOTES, 'UTF-8') ?></h2><div id="projectKnowledgeList"><div class="text-muted" data-i18n="page.loading"><?= htmlspecialchars($t('page.loading', 'Загрузка...'), ENT_QUOTES, 'UTF-8') ?></div></div><div class="mt-3 pt-3 border-top"><h3 class="h6 d-flex align-items-center gap-2 mb-2" data-i18n="project_detail.team_knowledge_title"><span class="crm-icon text-muted" aria-hidden="true"><i class="fa-solid fa-users" aria-hidden="true"></i></span><?= htmlspecialchars($t('project_detail.team_knowledge_title', 'Материалы команды'), ENT_QUOTES, 'UTF-8') ?></h3><div id="projectTeamKnowledgeList"><div class="text-muted small" data-i18n="page.loading"><?= htmlspecialchars($t('page.loading', 'Загрузка...'), ENT_QUOTES, 'UTF-8') ?></div></div></div><div class="mt-2 d-flex gap-2 flex-wrap"><a class="btn btn-sm crm-btn-primary" href="index.php?route=knowledge" data-i18n="project_detail.btn_knowledge"><?= htmlspecialchars($t('project_detail.btn_knowledge', 'Перейти в базу знаний'), ENT_QUOTES, 'UTF-8') ?></a><a id="projectCreateKnowledgeBtn" class="btn btn-sm crm-btn-secondary" href="index.php?route=knowledge" data-i18n="project_detail.btn_create_knowledge"><?= htmlspecialchars($t('project_detail.btn_create_knowledge', 'Создать связанную страницу'), ENT_QUOTES, 'UTF-8') ?></a></div></section>
<?php else: // client portal: external user sees client-visible knowledge pages ?>
      <section class="crm-card mb-3" id="projectClientKnowledgeSection"><h2 class="h6" data-i18n="project_detail.section_client_knowledge"><?= htmlspecialchars($t('project_detail.section_client_knowledge', 'Документы для клиента'), ENT_QUOTES, 'UTF-8') ?></h2><div id="projectClientKnowledgeList"><div class="text-muted" data-i18n="page.loading"><?= htmlspecialchars($t('page.loading', 'Загрузка...'), ENT_QUOTES, 'UTF-8') ?></div></div></section>
<?php endif; ?>
    </div>
  </div>
</div>

<!-- ============ TASKS ============ -->
<div class="crm-pr-panel" data-project-panel="tasks" role="tabpanel">
  <div class="crm-pr-toolbar">
    <div>
      <h2 class="h6 mb-1" data-i18n="project_detail.section_tasks_toolbar_title"><?= htmlspecialchars($t('project_detail.section_tasks_toolbar_title', 'Задачи проекта'), ENT_QUOTES, 'UTF-8') ?></h2>
      <p class="crm-subtitle mb-0" id="projectTasksSubtitle">0</p>
    </div>
    <div class="d-flex align-items-center gap-2 flex-wrap">
      <a class="btn crm-btn-secondary" id="projectOpenKanbanLink" href="index.php?route=kanban"><i class="fa-solid fa-table-columns me-1" aria-hidden="true"></i><?= htmlspecialchars($t('project_detail.btn_kanban', 'Канбан проекта'), ENT_QUOTES, 'UTF-8') ?></a>
      <?php if (empty($is_external_user)): ?>
      <button class="btn crm-btn-secondary" type="button" data-open-modal="projectStatusesModal" id="projectStatusesBtn"><i class="fa-solid fa-sliders me-1" aria-hidden="true"></i><?= htmlspecialchars($t('project_detail.btn_statuses', 'Статусы проекта'), ENT_QUOTES, 'UTF-8') ?></button>
      <?php endif; ?>
      <button class="btn crm-btn-primary" type="button" data-open-modal="projectCreateTaskModal" id="projectCreateTaskOpenBtn" data-i18n="project_detail.btn_new_task"><?= htmlspecialchars($t('project_detail.btn_new_task', '+ Новая задача'), ENT_QUOTES, 'UTF-8') ?></button>
    </div>
  </div>

  <section class="crm-card mb-3">
    <div class="table-responsive"><table class="table crm-table"><thead><tr><th data-i18n="project_detail.th_task"><?= htmlspecialchars($t('project_detail.th_task', 'Задача'), ENT_QUOTES, 'UTF-8') ?></th><th data-i18n="project_detail.th_assignee"><?= htmlspecialchars($t('project_detail.th_assignee', 'Исполнитель'), ENT_QUOTES, 'UTF-8') ?></th><th data-i18n="project_detail.th_status"><?= htmlspecialchars($t('project_detail.th_status', 'Статус'), ENT_QUOTES, 'UTF-8') ?></th><th data-i18n="project_detail.th_due"><?= htmlspecialchars($t('project_detail.th_due', 'Срок'), ENT_QUOTES, 'UTF-8') ?></th></tr></thead><tbody id="projectTasksTableBody"><tr><td colspan="4" class="text-muted" data-i18n="page.loading"><?= htmlspecialchars($t('page.loading', 'Загрузка...'), ENT_QUOTES, 'UTF-8') ?></td></tr></tbody></table></div>
  </section>

  <section class="crm-pr-acc" id="projectMilestonesAcc">
    <button class="crm-pr-acc-head" type="button" aria-expanded="false">
      <span class="crm-pr-acc-title">
        <span class="name" data-i18n="project_detail.section_milestones"><?= htmlspecialchars($t('project_detail.section_milestones', 'Этапы проекта'), ENT_QUOTES, 'UTF-8') ?></span>
        <span class="meta" id="projectMilestonesSummary"></span>
      </span>
      <span class="crm-pr-acc-caret" aria-hidden="true">▾</span>
    </button>
    <div class="crm-pr-acc-panel"><div class="crm-pr-acc-inner"><div class="crm-timeline" id="projectMilestonesList"><div class="crm-timeline-item" data-i18n="page.loading"><?= htmlspecialchars($t('page.loading', 'Загрузка...'), ENT_QUOTES, 'UTF-8') ?></div></div></div></div>
  </section>

  <?php if (empty($is_external_user)): // client portal: internal-only control ?><section class="crm-pr-acc" id="projectModulesAcc">
    <button class="crm-pr-acc-head" type="button" aria-expanded="false">
      <span class="crm-pr-acc-title">
        <span class="name" data-i18n="project_detail.section_modules"><?= htmlspecialchars($t('project_detail.section_modules', 'Модули проекта'), ENT_QUOTES, 'UTF-8') ?></span>
        <span class="meta" id="projectModulesSummary"></span>
      </span>
      <span class="crm-pr-acc-caret" aria-hidden="true">▾</span>
    </button>
    <div class="crm-pr-acc-panel"><div class="crm-pr-acc-inner">
      <div class="mb-2"><button class="btn btn-sm crm-btn-primary crm-btn-compact" type="button" id="projectModuleAddBtn" data-i18n="project_detail.btn_add_module"><?= htmlspecialchars($t('project_detail.btn_add_module', '+ Модуль'), ENT_QUOTES, 'UTF-8') ?></button></div>
      <div id="projectModulesList"><div class="text-muted" data-i18n="page.loading"><?= htmlspecialchars($t('page.loading', 'Загрузка...'), ENT_QUOTES, 'UTF-8') ?></div></div>
    </div></div>
  </section><?php endif; ?>
</div>

<?php if (empty($is_external_user)): ?>
<!-- ============ PROJECT FILES ============ -->
<div class="crm-pr-panel" data-project-panel="files" role="tabpanel">
  <section class="crm-card crm-section-card">
    <div class="crm-section-head">
      <div>
        <h2 class="h6 mb-0" data-i18n="project_detail.section_files"><?= htmlspecialchars($t('project_detail.section_files', 'Файлы проекта'), ENT_QUOTES, 'UTF-8') ?></h2>
        <div class="crm-section-note" data-i18n="project_detail.section_files_note"><?= htmlspecialchars($t('project_detail.section_files_note', 'Документы, макеты и материалы проекта.'), ENT_QUOTES, 'UTF-8') ?></div>
      </div>
      <div class="d-flex gap-2 align-items-center">
        <input type="file" id="projectFilesInput" class="d-none" multiple>
        <button type="button" class="btn btn-sm crm-btn-primary" id="projectFilesUploadBtn" data-i18n="project_detail.btn_upload_file"><?= htmlspecialchars($t('project_detail.btn_upload_file', 'Загрузить файл'), ENT_QUOTES, 'UTF-8') ?></button>
      </div>
    </div>
    <div id="projectFilesAlert" class="alert alert-danger py-2 small d-none" role="alert"></div>
    <div id="projectFilesList"><div class="text-muted small" data-i18n="page.loading"><?= htmlspecialchars($t('page.loading', 'Загрузка...'), ENT_QUOTES, 'UTF-8') ?></div></div>
  </section>
</div>
<?php endif; ?>

<!-- ============ CLIENT CHAT ============ -->
<!-- Rendered for everyone with access: external users chat with the team here,
     staff (project manager/admin) see the same conversation via project access. -->
<div class="crm-pr-panel crm-pr-panel--chat" data-project-panel="chat" role="tabpanel">
  <section class="crm-card crm-card--chat">
    <div class="crm-chat-conversation-head">
      <div class="crm-chat-head-main">
        <div class="crm-chat-conversation-type" data-i18n="project_detail.section_client_chat"><?= htmlspecialchars($t('project_detail.section_client_chat', 'Чат с командой'), ENT_QUOTES, 'UTF-8') ?></div>
        <h2 id="projectClientChatTitle"></h2>
        <button type="button" class="crm-chat-participants-link" id="projectClientChatParticipantsBtn"></button>
      </div>
    </div>
    <div id="projectClientChatMessages" class="crm-chat-messages" aria-live="polite"><div class="crm-chat-list-state" data-i18n="page.loading"><?= htmlspecialchars($t('page.loading', 'Загрузка...', ENT_QUOTES, 'UTF-8')) ?></div></div>
    <div id="projectClientChatEmpty" class="crm-chat-empty crm-chat-empty--small" style="display:none;">
      <i class="fa-solid fa-comments" aria-hidden="true"></i>
      <strong data-i18n="project_detail.client_chat_empty"><?= htmlspecialchars($t('project_detail.client_chat_empty', 'Чат ещё не создан. Администратор создаст его при необходимости.'), ENT_QUOTES, 'UTF-8') ?></strong>
    </div>
    <div class="crm-chat-compose" id="projectClientChatCompose" style="display:none;">
      <div class="text-danger small d-none" id="projectClientChatSendError" aria-live="polite"></div>
      <div class="crm-chat-reply-preview d-none" id="projectClientChatReplyPreview"></div>
      <div id="projectClientChatMentionPopup" class="crm-chat-mention-popup d-none" role="listbox" aria-label="<?= htmlspecialchars($t('chat.mention_popup_aria', 'Упомянуть участника'), ENT_QUOTES, 'UTF-8') ?>"></div>
      <div class="crm-chat-picker d-none" id="projectClientChatEmojiPicker"></div>
      <div class="crm-chat-compose-row">
        <button class="btn crm-icon-btn" type="button" id="projectClientChatAttachBtn" aria-label="<?= htmlspecialchars($t('chat.btn_attach_aria', 'Прикрепить файл'), ENT_QUOTES, 'UTF-8') ?>" title="<?= htmlspecialchars($t('chat.btn_attach_title', 'Прикрепить файл'), ENT_QUOTES, 'UTF-8') ?>"><i class="fa-solid fa-paperclip" aria-hidden="true"></i></button>
<?php if (empty($is_external_user)): ?>
        <button class="btn crm-icon-btn" type="button" id="projectClientChatKnowledgeBtn" aria-label="<?= htmlspecialchars($t('chat.btn_knowledge_aria', 'Вставить страницу базы знаний'), ENT_QUOTES, 'UTF-8') ?>" title="<?= htmlspecialchars($t('chat.btn_knowledge_title', 'База знаний'), ENT_QUOTES, 'UTF-8') ?>"><i class="fa-solid fa-book-open" aria-hidden="true"></i></button>
<?php endif; ?>
        <button class="btn crm-icon-btn" type="button" id="projectClientChatEmojiBtn" aria-label="<?= htmlspecialchars($t('chat.btn_emoji_aria', 'Эмоджи и стикеры'), ENT_QUOTES, 'UTF-8') ?>" title="<?= htmlspecialchars($t('chat.btn_emoji_title', 'Эмоджи и стикеры'), ENT_QUOTES, 'UTF-8') ?>" aria-expanded="false" aria-controls="projectClientChatEmojiPicker"><i class="fa-regular fa-face-smile" aria-hidden="true"></i></button>
        <input class="d-none" type="file" id="projectClientChatFileInput" accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,.txt,.csv,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.zip,image/jpeg,image/png,image/gif,image/webp,application/pdf,text/plain,text/csv,application/zip">
        <label class="visually-hidden" for="projectClientChatInput"><?= htmlspecialchars($t('chat.msg_input_label', 'Сообщение'), ENT_QUOTES, 'UTF-8') ?></label>
        <textarea class="form-control crm-chat-message-input" id="projectClientChatInput" rows="1" maxlength="4000" placeholder="<?= htmlspecialchars($t('chat.placeholder_message', 'Сообщение...'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-placeholder="chat.placeholder_message"></textarea>
        <button class="btn crm-btn-primary crm-chat-send-btn" type="button" id="projectClientChatSendBtn" disabled aria-label="<?= htmlspecialchars($t('chat.btn_send_aria', 'Отправить сообщение'), ENT_QUOTES, 'UTF-8') ?>" title="<?= htmlspecialchars($t('chat.btn_send_title', 'Отправить сообщение'), ENT_QUOTES, 'UTF-8') ?>"><i class="fa-solid fa-paper-plane" aria-hidden="true"></i></button>
      </div>
      <div class="crm-chat-compose-hint" data-i18n="chat.compose_hint"><?= htmlspecialchars($t('chat.compose_hint', 'Enter — отправить, Shift+Enter — новая строка. @логин — упоминание.'), ENT_QUOTES, 'UTF-8') ?></div>
    </div>
  </section>
</div>

<!-- ============ AI INSIGHTS ============ -->
<?php if (empty($is_external_user)): // client portal: internal-only block ?>
<div class="crm-pr-panel" data-project-panel="ai" role="tabpanel">
  <section class="crm-card" id="projectAiCard" data-requires-ai-use="1" data-ai-state="idle">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-2">
      <div>
        <h2 class="h6 mb-1" data-i18n="project_detail.section_ai"><?= htmlspecialchars($t('project_detail.section_ai', 'AI по проекту'), ENT_QUOTES, 'UTF-8') ?></h2>
        <div class="small text-muted" id="projectAiState" data-i18n="project_detail.ai_state_idle"><?= htmlspecialchars($t('project_detail.ai_state_idle', 'AI-сводка проекта не сформирована.'), ENT_QUOTES, 'UTF-8') ?></div>
      </div>
    </div>
    <div class="d-flex gap-2 mb-2 flex-wrap" id="projectAiPrimaryActions">
      <button type="button" class="btn btn-sm crm-btn-primary crm-btn-compact" id="projectAiSummaryBtn" data-i18n="project_detail.ai_summary_btn"><?= htmlspecialchars($t('project_detail.ai_summary_btn', 'AI-сводка'), ENT_QUOTES, 'UTF-8') ?></button>
      <button type="button" class="btn btn-sm crm-btn-secondary crm-btn-compact" id="projectAiRisksBtn" data-i18n="project_detail.ai_risks_btn"><?= htmlspecialchars($t('project_detail.ai_risks_btn', 'AI-риски'), ENT_QUOTES, 'UTF-8') ?></button>
      <button type="button" class="btn btn-sm crm-btn-secondary crm-btn-compact" id="projectAiClientReportBtn" data-i18n="project_detail.ai_client_report_btn"><?= htmlspecialchars($t('project_detail.ai_client_report_btn', 'Client report draft'), ENT_QUOTES, 'UTF-8') ?></button>
      <button type="button" class="btn btn-sm crm-btn-secondary crm-btn-compact" id="projectAiNextActionsBtn" data-i18n="project_detail.ai_next_actions_btn"><?= htmlspecialchars($t('project_detail.ai_next_actions_btn', 'Следующие действия'), ENT_QUOTES, 'UTF-8') ?></button>
    </div>
    <div class="d-flex gap-2 mb-2 flex-wrap" id="projectAiSecondaryActions">
      <button type="button" class="btn btn-sm crm-btn-secondary crm-btn-compact" id="projectAiPreviewBtn" disabled data-i18n="project_detail.ai_preview_btn"><?= htmlspecialchars($t('project_detail.ai_preview_btn', 'Предпросмотр'), ENT_QUOTES, 'UTF-8') ?></button>
      <button type="button" class="btn btn-sm crm-btn-muted crm-btn-compact" id="projectAiDismissBtn" disabled data-i18n="project_detail.ai_dismiss_btn"><?= htmlspecialchars($t('project_detail.ai_dismiss_btn', 'Отклонить'), ENT_QUOTES, 'UTF-8') ?></button>
    </div>
    <div class="crm-empty-state mb-3" id="projectAiSummaryText" data-i18n="project_detail.ai_summary_empty"><?= htmlspecialchars($t('project_detail.ai_summary_empty', 'Нажмите «AI-сводка», чтобы получить AI-рекомендацию по проекту.'), ENT_QUOTES, 'UTF-8') ?></div>

    <div class="crm-pr-ai-accs">
      <section class="crm-pr-acc d-none" id="projectAiReportDraftWrap">
        <button class="crm-pr-acc-head" type="button" aria-expanded="false">
          <span class="crm-pr-acc-title">
            <span class="name" data-i18n="project_detail.ai_report_draft_label"><?= htmlspecialchars($t('project_detail.ai_report_draft_label', 'Client report draft (read-only)'), ENT_QUOTES, 'UTF-8') ?></span>
          </span>
          <span class="crm-pr-acc-caret" aria-hidden="true">▾</span>
        </button>
        <div class="crm-pr-acc-panel"><div class="crm-pr-acc-inner">
          <div id="projectAiReportDraftText">—</div>
        </div></div>
      </section>

      <section class="crm-pr-acc" id="projectAiRisksAcc">
        <button class="crm-pr-acc-head" type="button" aria-expanded="false">
          <span class="crm-pr-acc-title">
            <span class="name" data-i18n="project_detail.ai_risks_label"><?= htmlspecialchars($t('project_detail.ai_risks_label', 'Риски и вопросы'), ENT_QUOTES, 'UTF-8') ?></span>
          </span>
          <span class="crm-pr-acc-caret" aria-hidden="true">▾</span>
        </button>
        <div class="crm-pr-acc-panel"><div class="crm-pr-acc-inner">
          <div id="projectAiRisksQuestions">—</div>
        </div></div>
      </section>

      <section class="crm-pr-acc" id="projectAiNextActionsAcc">
        <button class="crm-pr-acc-head" type="button" aria-expanded="false">
          <span class="crm-pr-acc-title">
            <span class="name" data-i18n="project_detail.ai_next_actions_label"><?= htmlspecialchars($t('project_detail.ai_next_actions_label', 'Следующие действия'), ENT_QUOTES, 'UTF-8') ?></span>
          </span>
          <span class="crm-pr-acc-caret" aria-hidden="true">▾</span>
        </button>
        <div class="crm-pr-acc-panel"><div class="crm-pr-acc-inner">
          <div id="projectAiNextActions">—</div>
        </div></div>
      </section>
    </div>
  </section>
</div>
<?php endif; ?>

<!-- ============ ACTIVITY ============ -->
<?php if (empty($is_external_user)): // client portal: internal-only block ?>
<div class="crm-pr-panel" data-project-panel="activity" role="tabpanel">
  <section class="crm-card mb-3"><h2 class="h6" data-i18n="project_detail.section_activity"><?= htmlspecialchars($t('project_detail.section_activity', 'Недавняя активность'), ENT_QUOTES, 'UTF-8') ?></h2><div class="crm-timeline" id="projectActivityList"><div class="crm-timeline-item" data-i18n="project_detail.loading_activity"><?= htmlspecialchars($t('project_detail.loading_activity', 'Данные загружаются...'), ENT_QUOTES, 'UTF-8') ?></div></div></section>

  <section class="crm-pr-acc" id="projectHistoryAcc">
    <button class="crm-pr-acc-head" type="button" aria-expanded="false">
      <span class="crm-pr-acc-title">
        <span class="name" data-i18n="project_detail.section_history"><?= htmlspecialchars($t('project_detail.section_history', 'История изменений полей'), ENT_QUOTES, 'UTF-8') ?></span>
        <span class="meta" data-i18n="project_detail.section_history_note"><?= htmlspecialchars($t('project_detail.section_history_note', 'Хронология изменений атрибутов проекта.'), ENT_QUOTES, 'UTF-8') ?></span>
      </span>
      <span class="crm-pr-acc-caret" aria-hidden="true">▾</span>
    </button>
    <div class="crm-pr-acc-panel"><div class="crm-pr-acc-inner">
      <div class="table-responsive"><table class="table table-sm crm-table mb-0"><thead><tr><th data-i18n="project_detail.th_date"><?= htmlspecialchars($t('project_detail.th_date', 'Дата'), ENT_QUOTES, 'UTF-8') ?></th><th data-i18n="project_detail.th_field"><?= htmlspecialchars($t('project_detail.th_field', 'Поле'), ENT_QUOTES, 'UTF-8') ?></th><th data-i18n="project_detail.th_was"><?= htmlspecialchars($t('project_detail.th_was', 'Было'), ENT_QUOTES, 'UTF-8') ?></th><th data-i18n="project_detail.th_became"><?= htmlspecialchars($t('project_detail.th_became', 'Стало'), ENT_QUOTES, 'UTF-8') ?></th><th data-i18n="project_detail.th_changed_by"><?= htmlspecialchars($t('project_detail.th_changed_by', 'Кем изменено'), ENT_QUOTES, 'UTF-8') ?></th></tr></thead><tbody id="projectHistoryList"><tr><td colspan="5" class="text-muted" data-i18n="page.loading"><?= htmlspecialchars($t('page.loading', 'Загрузка...'), ENT_QUOTES, 'UTF-8') ?></td></tr></tbody></table></div>
    </div></div>
  </section>
</div>
<?php endif; ?>

</main></div></div>

<!-- ===== Create task modal ===== -->
<div class="modal fade" id="projectCreateTaskModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" data-i18n="project_detail.modal_new_task_title"><?= htmlspecialchars($t('project_detail.modal_new_task_title', 'Новая задача'), ENT_QUOTES, 'UTF-8') ?></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= htmlspecialchars($t('page.close', 'Закрыть'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-aria-label="page.close"></button>
      </div>
      <form id="projectCreateTaskForm" novalidate>
        <div class="modal-body">
          <div class="row g-2">
            <div class="col-md-8">
              <label class="form-label" for="projectTaskTitleInput" data-i18n="project_detail.field_task_title"><?= htmlspecialchars($t('project_detail.field_task_title', 'Название задачи'), ENT_QUOTES, 'UTF-8') ?></label>
              <input class="form-control" id="projectTaskTitleInput" name="title" maxlength="255" required placeholder="<?= htmlspecialchars($t('project_detail.placeholder_task_title', 'Например: Подготовить релиз'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-placeholder="project_detail.placeholder_task_title">
            </div>
            <div class="col-md-4">
              <label class="form-label" for="projectTaskStatusInput" data-i18n="project_detail.field_status"><?= htmlspecialchars($t('project_detail.field_status', 'Статус'), ENT_QUOTES, 'UTF-8') ?></label>
              <select class="form-select" id="projectTaskStatusInput" name="status">
                <option value="new" data-i18n="projects.status_new"><?= htmlspecialchars($t('projects.status_new', 'К выполнению'), ENT_QUOTES, 'UTF-8') ?></option>
                <option value="in_progress" data-i18n="projects.status_in_progress"><?= htmlspecialchars($t('projects.status_in_progress', 'В работе'), ENT_QUOTES, 'UTF-8') ?></option>
                <option value="blocked" data-i18n="projects.status_blocked"><?= htmlspecialchars($t('projects.status_blocked', 'Блокирован'), ENT_QUOTES, 'UTF-8') ?></option>
                <option value="done" data-i18n="projects.status_done"><?= htmlspecialchars($t('projects.status_done', 'Завершен'), ENT_QUOTES, 'UTF-8') ?></option>
              </select>
            </div>
            <div class="col-md-4">
              <label class="form-label" for="projectTaskPriorityInput" data-i18n="project_detail.field_priority"><?= htmlspecialchars($t('project_detail.field_priority', 'Приоритет'), ENT_QUOTES, 'UTF-8') ?></label>
              <select class="form-select" id="projectTaskPriorityInput" name="priority">
                <option value="normal" data-i18n="priority.normal"><?= htmlspecialchars($t('priority.normal', 'Нормальный'), ENT_QUOTES, 'UTF-8') ?></option>
                <option value="low" data-i18n="priority.low"><?= htmlspecialchars($t('priority.low', 'Низкий'), ENT_QUOTES, 'UTF-8') ?></option>
                <option value="high" data-i18n="priority.high"><?= htmlspecialchars($t('priority.high', 'Высокий'), ENT_QUOTES, 'UTF-8') ?></option>
                <option value="urgent" data-i18n="priority.urgent"><?= htmlspecialchars($t('priority.urgent', 'Срочный'), ENT_QUOTES, 'UTF-8') ?></option>
              </select>
            </div>
            <div class="col-md-8">
              <label class="form-label" for="projectTaskDescriptionInput" data-i18n="project_detail.field_description"><?= htmlspecialchars($t('project_detail.field_description', 'Описание'), ENT_QUOTES, 'UTF-8') ?></label>
              <textarea class="form-control" id="projectTaskDescriptionInput" name="description" rows="3" placeholder="<?= htmlspecialchars($t('project_detail.placeholder_task_description', 'Что нужно сделать'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-placeholder="project_detail.placeholder_task_description" data-crm-visual-editor="1" data-richtext-off="1"></textarea>
            </div>
            <div class="col-md-4">
              <label class="form-label" for="projectTaskDueAtInput" data-i18n="project_detail.field_due_at"><?= htmlspecialchars($t('project_detail.field_due_at', 'Срок'), ENT_QUOTES, 'UTF-8') ?></label>
              <input class="form-control" id="projectTaskDueAtInput" name="due_at" type="datetime-local" min="<?= date('Y-m-d\\TH:i') ?>">
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn crm-btn-muted" id="projectCreateTaskResetBtn" data-i18n="project_detail.btn_clear"><?= htmlspecialchars($t('project_detail.btn_clear', 'Очистить'), ENT_QUOTES, 'UTF-8') ?></button>
          <button type="button" class="btn crm-btn-secondary" data-bs-dismiss="modal" data-i18n="page.cancel"><?= htmlspecialchars($t('page.cancel', 'Отмена'), ENT_QUOTES, 'UTF-8') ?></button>
          <button type="submit" class="btn crm-btn-primary" id="projectCreateTaskBtn" data-i18n="project_detail.btn_create_task"><?= htmlspecialchars($t('project_detail.btn_create_task', 'Создать задачу'), ENT_QUOTES, 'UTF-8') ?></button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- ===== Project statuses modal ===== -->
<div class="modal fade" id="projectStatusesModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title"><?= htmlspecialchars($t('project_detail.modal_statuses_title', 'Статусы и колонки Канбана проекта'), ENT_QUOTES, 'UTF-8') ?></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= htmlspecialchars($t('page.close', 'Закрыть'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-aria-label="page.close"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label fw-semibold"><?= htmlspecialchars($t('project_detail.statuses_mode_label', 'Режим статусов проекта'), ENT_QUOTES, 'UTF-8') ?></label>
          <div class="d-flex gap-3 flex-wrap">
            <div class="form-check">
              <input class="form-check-input" type="radio" name="projectStatusesMode" id="projectStatusesModeDefault" value="default" checked>
              <label class="form-check-label" for="projectStatusesModeDefault"><?= htmlspecialchars($t('project_detail.statuses_mode_default', 'Общие статусы системы'), ENT_QUOTES, 'UTF-8') ?></label>
            </div>
            <div class="form-check">
              <input class="form-check-input" type="radio" name="projectStatusesMode" id="projectStatusesModeCustom" value="custom">
              <label class="form-check-label" for="projectStatusesModeCustom"><?= htmlspecialchars($t('project_detail.statuses_mode_custom', 'Свой набор статусов для этого проекта'), ENT_QUOTES, 'UTF-8') ?></label>
            </div>
          </div>
          <div class="form-text"><?= htmlspecialchars($t('project_detail.statuses_mode_hint', 'В режиме своего набора на Канбане проекта и в его задачах отображаются только выбранные колонки в заданном порядке.'), ENT_QUOTES, 'UTF-8') ?></div>
        </div>

        <div id="projectStatusesListWrap" class="table-responsive mb-3">
          <table class="table table-sm crm-table align-middle mb-0">
            <thead>
              <tr>
                <th style="width:42px;"></th>
                <th><?= htmlspecialchars($t('project_detail.th_status_title', 'Название'), ENT_QUOTES, 'UTF-8') ?></th>
                <th style="width:90px;"><?= htmlspecialchars($t('project_detail.th_status_color', 'Цвет'), ENT_QUOTES, 'UTF-8') ?></th>
                <th style="width:110px;"><?= htmlspecialchars($t('project_detail.th_status_type', 'Тип'), ENT_QUOTES, 'UTF-8') ?></th>
                <th style="width:96px;" class="text-end"><?= htmlspecialchars($t('project_detail.th_status_order', 'Порядок'), ENT_QUOTES, 'UTF-8') ?></th>
              </tr>
            </thead>
            <tbody id="projectStatusesTableBody">
              <tr><td colspan="5" class="text-muted"><?= htmlspecialchars($t('page.loading', 'Загрузка...'), ENT_QUOTES, 'UTF-8') ?></td></tr>
            </tbody>
          </table>
        </div>

        <div class="border rounded p-3 bg-light-subtle">
          <div class="fw-semibold small mb-2"><?= htmlspecialchars($t('project_detail.add_project_status_heading', 'Создать новый статус только для этого проекта'), ENT_QUOTES, 'UTF-8') ?></div>
          <div class="row g-2 align-items-end">
            <div class="col-md-5">
              <label class="form-label form-label-sm mb-1" for="projectNewStatusTitle"><?= htmlspecialchars($t('project_detail.field_new_status_title', 'Название колонки'), ENT_QUOTES, 'UTF-8') ?></label>
              <input class="form-control form-control-sm" id="projectNewStatusTitle" maxlength="100" placeholder="<?= htmlspecialchars($t('project_detail.placeholder_new_status', 'Например: Согласование с 1С'), ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <div class="col-md-2">
              <label class="form-label form-label-sm mb-1" for="projectNewStatusColor"><?= htmlspecialchars($t('project_detail.th_status_color', 'Цвет'), ENT_QUOTES, 'UTF-8') ?></label>
              <input class="form-control form-control-sm form-control-color w-100" id="projectNewStatusColor" type="color" value="#3b82f6">
            </div>
            <div class="col-md-3">
              <div class="form-check mb-1">
                <input class="form-check-input" type="checkbox" id="projectNewStatusClosed">
                <label class="form-check-label small" for="projectNewStatusClosed"><?= htmlspecialchars($t('project_detail.field_new_status_closed', 'Закрывающий'), ENT_QUOTES, 'UTF-8') ?></label>
              </div>
            </div>
            <div class="col-md-2">
              <button type="button" class="btn btn-sm crm-btn-secondary w-100" id="projectNewStatusAddBtn"><?= htmlspecialchars($t('project_detail.btn_add_status', 'Добавить'), ENT_QUOTES, 'UTF-8') ?></button>
            </div>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn crm-btn-secondary" data-bs-dismiss="modal" data-i18n="page.cancel"><?= htmlspecialchars($t('page.cancel', 'Отмена'), ENT_QUOTES, 'UTF-8') ?></button>
        <button type="button" class="btn crm-btn-primary" id="projectStatusesSaveBtn"><?= htmlspecialchars($t('project_detail.btn_save_statuses', 'Сохранить статусы'), ENT_QUOTES, 'UTF-8') ?></button>
      </div>
    </div>
  </div>
</div>

<!-- ===== Edit project modal ===== -->
<div class="modal fade" id="projectEditModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" data-i18n="project_detail.modal_edit_title"><?= htmlspecialchars($t('project_detail.modal_edit_title', 'Редактировать проект'), ENT_QUOTES, 'UTF-8') ?></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= htmlspecialchars($t('page.close', 'Закрыть'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-aria-label="page.close"></button>
      </div>
      <form id="projectEditForm">
        <div class="modal-body">
          <div class="crm-pr-mtabs" role="tablist">
            <button type="button" class="active" role="tab" aria-selected="true" data-project-edit-tab="identity" data-i18n="project_detail.edit_tab_identity"><?= htmlspecialchars($t('project_detail.edit_tab_identity', 'Название и описание'), ENT_QUOTES, 'UTF-8') ?></button>
            <button type="button" role="tab" aria-selected="false" data-project-edit-tab="workflow" data-i18n="project_detail.edit_tab_workflow"><?= htmlspecialchars($t('project_detail.edit_tab_workflow', 'Статус и приоритет'), ENT_QUOTES, 'UTF-8') ?></button>
            <button type="button" role="tab" aria-selected="false" data-project-edit-tab="links" data-i18n="project_detail.edit_tab_links"><?= htmlspecialchars($t('project_detail.edit_tab_links', 'Связи проекта'), ENT_QUOTES, 'UTF-8') ?></button>
          </div>
          <div class="crm-pr-mpanel active" data-project-edit-panel="identity">
            <div class="mb-3">
              <label class="form-label" for="projectEditTitle" data-i18n="project_detail.field_name"><?= htmlspecialchars($t('project_detail.field_name', 'Название'), ENT_QUOTES, 'UTF-8') ?></label>
              <input class="form-control" id="projectEditTitle" name="title" maxlength="255">
            </div>
            <div class="mb-0">
              <label class="form-label" for="projectEditDescription" data-i18n="project_detail.field_description"><?= htmlspecialchars($t('project_detail.field_description', 'Описание'), ENT_QUOTES, 'UTF-8') ?></label>
              <textarea class="form-control" id="projectEditDescription" name="description" rows="5" data-crm-visual-editor="1" data-richtext-off="1"></textarea>
            </div>
          </div>
          <div class="crm-pr-mpanel" data-project-edit-panel="workflow">
            <div class="row g-3">
              <div class="col-6">
                <label class="form-label" for="projectEditStatus" data-i18n="project_detail.field_status"><?= htmlspecialchars($t('project_detail.field_status', 'Статус'), ENT_QUOTES, 'UTF-8') ?></label>
                <select class="form-select" id="projectEditStatus" name="status"></select>
              </div>
              <div class="col-6">
                <label class="form-label" for="projectEditPriority" data-i18n="project_detail.field_priority"><?= htmlspecialchars($t('project_detail.field_priority', 'Приоритет'), ENT_QUOTES, 'UTF-8') ?></label>
                <select class="form-select" id="projectEditPriority" name="priority"></select>
              </div>
              <div class="col-6">
                <label class="form-label" for="projectEditPlannedStart" data-i18n="project_detail.field_planned_start"><?= htmlspecialchars($t('project_detail.field_planned_start', 'Плановое начало'), ENT_QUOTES, 'UTF-8') ?></label>
                <input class="form-control" id="projectEditPlannedStart" name="planned_start_date" type="date">
              </div>
              <div class="col-6">
                <label class="form-label" for="projectEditPlannedEnd" data-i18n="project_detail.field_planned_end"><?= htmlspecialchars($t('project_detail.field_planned_end', 'Плановое завершение'), ENT_QUOTES, 'UTF-8') ?></label>
                <input class="form-control" id="projectEditPlannedEnd" name="planned_end_date" type="date">
              </div>
            </div>
          </div>
          <div class="crm-pr-mpanel" data-project-edit-panel="links">
            <div class="row g-3">
              <div class="col-md-4">
                <label class="form-label" for="projectEditClient" data-i18n="project_detail.summary_client"><?= htmlspecialchars($t('project_detail.summary_client', 'Клиент'), ENT_QUOTES, 'UTF-8') ?></label>
                <select class="form-select" id="projectEditClient" name="client_public_id"></select>
              </div>
              <div class="col-md-4">
                <label class="form-label" for="projectEditManager" data-i18n="project_detail.summary_manager"><?= htmlspecialchars($t('project_detail.summary_manager', 'Менеджер'), ENT_QUOTES, 'UTF-8') ?></label>
                <select class="form-select" id="projectEditManager" name="manager_user_public_id"></select>
              </div>
              <div class="col-md-4">
                <label class="form-label" for="projectEditTeam" data-i18n="project_detail.summary_team"><?= htmlspecialchars($t('project_detail.summary_team', 'Команда'), ENT_QUOTES, 'UTF-8') ?></label>
                <select class="form-select" id="projectEditTeam" name="team_public_id"></select>
              </div>
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn crm-btn-secondary" data-bs-dismiss="modal" data-i18n="page.cancel"><?= htmlspecialchars($t('page.cancel', 'Отмена'), ENT_QUOTES, 'UTF-8') ?></button>
          <button type="submit" class="btn crm-btn-primary" id="projectEditSaveBtn" data-i18n="project_detail.btn_save_changes"><?= htmlspecialchars($t('project_detail.btn_save_changes', 'Сохранить изменения'), ENT_QUOTES, 'UTF-8') ?></button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- ===== Create/Edit Module Modal ===== -->
<div class="modal fade" id="projectModuleModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="projectModuleModalTitle" data-i18n="project_modules.modal_create_title"><?= htmlspecialchars($t('project_modules.modal_create_title', 'Создать модуль'), ENT_QUOTES, 'UTF-8') ?></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= htmlspecialchars($t('page.close', 'Закрыть'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-aria-label="page.close"></button>
      </div>
      <form id="projectModuleForm">
        <input type="hidden" id="projectModulePublicId" value="">
        <div class="modal-body">
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label" for="projectModuleTitle" data-i18n="project_modules.field_title"><?= htmlspecialchars($t('project_modules.field_title', 'Название'), ENT_QUOTES, 'UTF-8') ?></label>
              <input class="form-control" id="projectModuleTitle" required maxlength="255" data-i18n-placeholder="project_modules.field_title_placeholder" placeholder="<?= htmlspecialchars($t('project_modules.field_title_placeholder', 'Например: Оплата'), ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <div class="col-md-6">
              <label class="form-label" for="projectModuleProject" data-i18n="project_modules.field_project"><?= htmlspecialchars($t('project_modules.field_project', 'Проект'), ENT_QUOTES, 'UTF-8') ?></label>
              <select class="form-select" id="projectModuleProject" required>
                <option value="" data-i18n="project_modules.option_select_project"><?= htmlspecialchars($t('project_modules.option_select_project', 'Выберите проект...'), ENT_QUOTES, 'UTF-8') ?></option>
              </select>
            </div>
            <div class="col-md-4">
              <label class="form-label" for="projectModuleStatus" data-i18n="project_modules.field_status"><?= htmlspecialchars($t('project_modules.field_status', 'Статус'), ENT_QUOTES, 'UTF-8') ?></label>
              <select class="form-select" id="projectModuleStatus">
                <option value="planned" data-i18n="project_modules.status_planned"><?= htmlspecialchars($t('project_modules.status_planned', 'Запланирован'), ENT_QUOTES, 'UTF-8') ?></option>
                <option value="in_progress" data-i18n="project_modules.status_in_progress"><?= htmlspecialchars($t('project_modules.status_in_progress', 'В работе'), ENT_QUOTES, 'UTF-8') ?></option>
                <option value="paused" data-i18n="project_modules.status_paused"><?= htmlspecialchars($t('project_modules.status_paused', 'Приостановлен'), ENT_QUOTES, 'UTF-8') ?></option>
                <option value="completed" data-i18n="project_modules.status_completed"><?= htmlspecialchars($t('project_modules.status_completed', 'Завершён'), ENT_QUOTES, 'UTF-8') ?></option>
                <option value="cancelled" data-i18n="project_modules.status_cancelled"><?= htmlspecialchars($t('project_modules.status_cancelled', 'Отменён'), ENT_QUOTES, 'UTF-8') ?></option>
              </select>
            </div>
            <div class="col-md-4">
              <label class="form-label" for="projectModuleLead" data-i18n="project_modules.field_lead"><?= htmlspecialchars($t('project_modules.field_lead', 'Ответственный'), ENT_QUOTES, 'UTF-8') ?></label>
              <select class="form-select" id="projectModuleLead">
                <option value="" data-i18n="project_modules.option_no_lead"><?= htmlspecialchars($t('project_modules.option_no_lead', 'Не назначен'), ENT_QUOTES, 'UTF-8') ?></option>
              </select>
            </div>
            <div class="col-md-4">
              <label class="form-label" for="projectModuleColor" data-i18n="project_modules.field_color"><?= htmlspecialchars($t('project_modules.field_color', 'Цвет'), ENT_QUOTES, 'UTF-8') ?></label>
              <input class="form-control" id="projectModuleColor" type="color" value="#0f8f72" style="height:38px;padding:3px">
            </div>
            <div class="col-md-6">
              <label class="form-label" for="projectModuleStartAt" data-i18n="project_modules.field_start_at"><?= htmlspecialchars($t('project_modules.field_start_at', 'Дата начала'), ENT_QUOTES, 'UTF-8') ?></label>
              <input class="form-control" id="projectModuleStartAt" type="date">
            </div>
            <div class="col-md-6">
              <label class="form-label" for="projectModuleTargetAt" data-i18n="project_modules.field_target_at"><?= htmlspecialchars($t('project_modules.field_target_at', 'Целевая дата'), ENT_QUOTES, 'UTF-8') ?></label>
              <input class="form-control" id="projectModuleTargetAt" type="date">
            </div>
            <div class="col-12">
              <label class="form-label" for="projectModuleDescription" data-i18n="project_modules.field_description"><?= htmlspecialchars($t('project_modules.field_description', 'Описание'), ENT_QUOTES, 'UTF-8') ?></label>
              <textarea class="form-control" id="projectModuleDescription" rows="3" maxlength="65535" data-crm-visual-editor="1" data-richtext-off="1"></textarea>
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn crm-btn-secondary" data-bs-dismiss="modal" data-i18n="page.cancel"><?= htmlspecialchars($t('page.cancel', 'Отмена'), ENT_QUOTES, 'UTF-8') ?></button>
          <button type="submit" class="btn crm-btn-primary" id="projectModuleSaveBtn" data-i18n="page.save"><?= htmlspecialchars($t('page.save', 'Сохранить'), ENT_QUOTES, 'UTF-8') ?></button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- ===== Archive Confirm Modal ===== -->
<div class="modal fade" id="projectModuleArchiveModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-sm">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" data-i18n="project_modules.archive_title"><?= htmlspecialchars($t('project_modules.archive_title', 'Архивировать модуль'), ENT_QUOTES, 'UTF-8') ?></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= htmlspecialchars($t('page.close', 'Закрыть'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-aria-label="page.close"></button>
      </div>
      <div class="modal-body">
        <p data-i18n="project_modules.archive_confirm"><?= htmlspecialchars($t('project_modules.archive_confirm', 'Архивировать этот модуль? Задачи модуля не будут удалены.'), ENT_QUOTES, 'UTF-8') ?></p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn crm-btn-secondary" data-bs-dismiss="modal" data-i18n="page.cancel"><?= htmlspecialchars($t('page.cancel', 'Отмена'), ENT_QUOTES, 'UTF-8') ?></button>
        <button type="button" class="btn crm-btn-primary" id="projectModuleArchiveConfirmBtn" data-i18n="project_modules.archive_btn"><?= htmlspecialchars($t('project_modules.archive_btn', 'Архивировать'), ENT_QUOTES, 'UTF-8') ?></button>
      </div>
    </div>
  </div>
</div>

<!-- ===== Project Archive Confirm Modal ===== -->
<div class="modal fade" id="projectArchiveModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-sm">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" data-i18n="project_detail.archive_modal_title"><?= htmlspecialchars($t('project_detail.archive_modal_title', 'Архивировать проект'), ENT_QUOTES, 'UTF-8') ?></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= htmlspecialchars($t('page.close', 'Закрыть'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-aria-label="page.close"></button>
      </div>
      <div class="modal-body">
        <p data-i18n="project_detail.archive_confirm_text"><?= htmlspecialchars($t('project_detail.archive_confirm_text', 'Архивировать этот проект? Проект будет скрыт из списка, но все его данные сохранятся.'), ENT_QUOTES, 'UTF-8') ?></p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn crm-btn-secondary" data-bs-dismiss="modal" data-i18n="page.cancel"><?= htmlspecialchars($t('page.cancel', 'Отмена'), ENT_QUOTES, 'UTF-8') ?></button>
        <button type="button" class="btn crm-btn-danger" id="projectArchiveConfirmBtn" data-i18n="project_detail.archive_btn"><?= htmlspecialchars($t('project_detail.archive_btn', 'Архивировать'), ENT_QUOTES, 'UTF-8') ?></button>
      </div>
    </div>
  </div>
</div>

<script nonce="<?= $csp_nonce ?>">
(function () {
  var projectId = null;
  var urlParams = new URLSearchParams(window.location.search);
  if (urlParams.get('route') === 'project-detail') projectId = urlParams.get('project_public_id');
  if (!projectId) return;
  var createKnowledgeBtn = document.getElementById('projectCreateKnowledgeBtn');
  if (createKnowledgeBtn) createKnowledgeBtn.href = 'index.php?route=knowledge&entity_type=project&entity_public_id=' + encodeURIComponent(projectId);

  function getApi() { return window.CRM && window.CRM.api && typeof window.CRM.api.request === 'function' ? window.CRM.api : null; }

  function waitForApi(cb, n) {
    if (getApi()) { cb(); return; }
    if ((n || 0) > 100) return;
    setTimeout(function () { waitForApi(cb, (n || 0) + 1); }, 100);
  }

  waitForApi(async function () {
    var api = getApi();
    var listEl = document.getElementById('projectKnowledgeList');
    if (listEl) {
      try {
        var envelope = await api.request('api/v1/knowledge/entities/project/' + encodeURIComponent(projectId) + '/pages', { method: 'GET' });
        var items = envelope.data && envelope.data.items || [];
        if (!items.length) {
          listEl.innerHTML = '<div class="text-muted small"><?= htmlspecialchars($t('project_detail.knowledge_empty', 'Связанных страниц нет'), ENT_QUOTES, 'UTF-8') ?></div>';
        } else {
          listEl.innerHTML = '<ul class="list-unstyled mb-0">' + items.map(function (p) {
            return '<li class="mb-1"><a href="index.php?route=knowledge-page&amp;id=' + encodeURIComponent(p.public_id) + '">' + escapeHtml(p.title || '') + '</a> <span class="text-muted small">(' + escapeHtml(p.relation_type || 'related') + ')</span></li>';
          }).join('') + '</ul>';
        }
      } catch (e) {
        listEl.innerHTML = '<div class="text-muted small">—</div>';
      }
    }

    var teamEl = document.getElementById('projectTeamKnowledgeList');
    if (teamEl && window.CRM && window.CRM.teamMaterials) {
      window.CRM.teamMaterials.render({
        container: teamEl,
        entityType: 'project',
        entityPublicId: projectId,
        api: api,
        texts: {
          searchPlaceholder: <?= json_encode($t('page.team_materials_search', 'Поиск по материалам...'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>,
          empty: <?= json_encode($t('project_detail.team_knowledge_empty', 'Нет материалов команды'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>,
          noMatch: <?= json_encode($t('page.team_materials_no_match', 'Ничего не найдено'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>,
          loading: <?= json_encode($t('page.loading', 'Загрузка...'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>
        }
      });
    }

    /* ---- Client portal: knowledge base for external users ---- */
    var clientKnowledgeEl = document.getElementById('projectClientKnowledgeList');
    if (clientKnowledgeEl) {
      try {
        var ckb = await api.request('api/v1/knowledge/project/' + encodeURIComponent(projectId) + '/client-pages', { method: 'GET' });
        var ckItems = ckb.data && ckb.data.items || [];
        if (!ckItems.length) {
          clientKnowledgeEl.innerHTML = '<div class="text-muted small"><?= htmlspecialchars($t('project_detail.client_knowledge_empty', 'Документов для клиента пока нет.'), ENT_QUOTES, 'UTF-8') ?></div>';
        } else {
          clientKnowledgeEl.innerHTML = '<ul class="list-unstyled mb-0">' + ckItems.map(function (p) {
            return '<li class="mb-2"><a href="index.php?route=knowledge-page&amp;id=' + encodeURIComponent(p.public_id) + '">' + escapeHtml(p.title || '') + '</a>' + (p.summary ? '<div class="text-muted small mt-1">' + escapeHtml(p.summary).substring(0, 120) + '</div>' : '') + '</li>';
          }).join('') + '</ul>';
        }
      } catch (e) {
        clientKnowledgeEl.innerHTML = '<div class="text-muted small">—</div>';
      }
    }

    /* ---- Client portal: chat (uses shared chat-widget.js) ---- */
    var chatMsgsEl = document.getElementById('projectClientChatMessages');
    var chatComposeEl = document.getElementById('projectClientChatCompose');
    var chatInputEl = document.getElementById('projectClientChatInput');
    var chatSendBtn = document.getElementById('projectClientChatSendBtn');
    var chatSendError = document.getElementById('projectClientChatSendError');
    var chatEmptyEl = document.getElementById('projectClientChatEmpty');
    var clientChatPublicId = null;
    var clientChatMessages = [];
    var chatW = window.CRM && window.CRM.chat;
    var clientChatDetail = null;
    var clientChatParticipants = [];
    var clientReplyTo = null;
    var clientEditingMessage = null;

    function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }

    function findClientMessage(id) {
      return clientChatMessages.find(function (m) { return String(m.public_id) === String(id); }) || null;
    }

    function setClientChatError(text) {
      if (!chatSendError) return;
      chatSendError.textContent = text || '';
      chatSendError.classList.toggle('d-none', !text);
    }

    function renderClientAssistantStatus(run) {
      var parent = chatSendError && chatSendError.parentElement;
      if (!parent) return;
      var banner = parent.querySelector('[data-project-ai-status]');
      if (!banner) { banner = document.createElement('div'); banner.className = 'small my-2'; banner.setAttribute('data-project-ai-status', ''); parent.appendChild(banner); }
      banner.replaceChildren();
      if (!run) return;
      if (run.status === 'waiting_confirmation' || (run.reply_chat_public_id && run.reply_chat_public_id !== clientChatPublicId)) {
        var link = document.createElement('a');
        link.href = 'index.php?route=chat&id=' + encodeURIComponent(run.status === 'waiting_confirmation' ? clientChatPublicId : run.reply_chat_public_id);
        link.textContent = window.CRM.i18n.t(run.status === 'waiting_confirmation' ? 'chat.ai_run_review' : 'chat.ai_run_private_reply', run.status === 'waiting_confirmation' ? 'Проверить изменения в чате' : 'Открыть личный ответ ассистента');
        banner.appendChild(link);
      } else if (['failed', 'paused', 'interrupted'].indexOf(run.status) >= 0) {
        banner.textContent = run.error || run.progress || '';
        var resume = document.createElement('a');
        resume.className = 'ms-2'; resume.href = 'index.php?route=chat&id=' + encodeURIComponent(clientChatPublicId);
        resume.textContent = window.CRM.i18n.t('chat.ai_run_resume', 'Продолжить'); banner.appendChild(resume);
      }
    }

    function renderClientReplyPreview() {
      var node = document.getElementById('projectClientChatReplyPreview');
      if (!node) return;
      node.classList.toggle('d-none', !clientReplyTo);
      if (!clientReplyTo) { node.innerHTML = ''; return; }
      node.innerHTML = '<div><strong><?= htmlspecialchars($t('project_detail.client_chat_reply', 'Ответ'), ENT_QUOTES, 'UTF-8') ?></strong><span>' + esc((clientReplyTo.text || '').substring(0, 120)) + '</span></div><button type="button" aria-label="<?= htmlspecialchars($t('project_detail.client_chat_cancel_reply', 'Отменить'), ENT_QUOTES, 'UTF-8') ?>"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>';
      var closeBtn = node.querySelector('button');
      if (closeBtn) closeBtn.addEventListener('click', function () { clientReplyTo = null; renderClientReplyPreview(); });
    }

    function projectChatInfoModal(title, bodyHtml) {
      var old = document.getElementById('projectChatInfoModal');
      if (old) old.remove();
      var modal = document.createElement('div');
      modal.id = 'projectChatInfoModal';
      modal.className = 'crm-chat-modal is-open';
      modal.innerHTML = '<div class="crm-chat-modal-panel crm-chat-info-panel"><div class="crm-chat-modal-head"><h2 class="h5 mb-0">' + chatW.esc(title) + '</h2><button class="btn-close" type="button" aria-label="' + chatW.esc(window.CRM.i18n.t('page.close_aria', 'Закрыть')) + '"></button></div>' + bodyHtml + '</div>';
      document.body.appendChild(modal);
      modal.querySelector('.btn-close').addEventListener('click', function () { modal.remove(); });
      modal.addEventListener('click', function (event) { if (event.target === modal) modal.remove(); });
    }

    function projectChatPlural(count, one, few, many) {
      var mod10 = count % 10, mod100 = count % 100;
      if (mod10 === 1 && mod100 !== 11) return one;
      if (mod10 >= 2 && mod10 <= 4 && (mod100 < 12 || mod100 > 14)) return few;
      return many;
    }

    function showProjectChatParticipants() {
      var list = Array.isArray(clientChatParticipants) ? clientChatParticipants : [];
      var html = '<div class="crm-chat-participants-list">' + list.map(function (user) {
        var role = String(user.role || '') === 'admin'
          ? window.CRM.i18n.t('chat.role_admin', 'Администратор')
          : window.CRM.i18n.t('chat.role_participant', 'Участник');
        return '<div><strong>' + chatW.esc(user.full_name || user.login || window.CRM.i18n.t('chat.default_sender', 'Пользователь')) + '</strong><span>' + chatW.esc(role + (user.login ? ' · @' + user.login : '')) + '</span></div>';
      }).join('') + '</div>';
      projectChatInfoModal(window.CRM.i18n.t('chat.modal_participants_title', 'Участники чата'), html);
    }

    function showProjectChatImage(url, name) {
      var title = name || window.CRM.i18n.t('chat.image_default', 'Изображение');
      projectChatInfoModal(title, '<img class="crm-chat-modal-image" src="' + chatW.esc(url) + '" alt="' + chatW.esc(title) + '">');
    }

    async function showProjectMessageHistory(messageId) {
      if (!clientChatPublicId || !messageId) return;
      var items = [];
      try {
        var env = await api.request('api/v1/chats/' + encodeURIComponent(clientChatPublicId) + '/messages/' + encodeURIComponent(messageId) + '/history', { method: 'GET' });
        items = (env && env.data && env.data.items) || [];
      } catch (e) { items = []; }
      var body;
      if (!items.length) {
        body = '<div class="crm-chat-history-empty">' + chatW.esc(window.CRM.i18n.t('chat.history_empty', 'Нет записей об изменении.')) + '</div>';
      } else {
        body = '<div class="crm-chat-history-list">' + items.map(function (entry) {
          var actor = entry.actor_name || entry.actor_login || window.CRM.i18n.t('chat.default_sender', 'Пользователь');
          return '<div class="crm-chat-history-item"><div class="crm-chat-history-meta"><strong>' + chatW.esc(actor) + '</strong><time>' + chatW.esc(entry.created_at || '') + '</time></div>'
            + (entry.before_text !== null && entry.before_text !== undefined ? '<div class="crm-chat-history-version"><span>' + window.CRM.i18n.t('chat.history_before', 'Было') + '</span><div class="crm-chat-message-text">' + chatW.renderMessageText(String(entry.before_text)) + '</div></div>' : '')
            + (entry.after_text !== null && entry.after_text !== undefined ? '<div class="crm-chat-history-version"><span>' + window.CRM.i18n.t('chat.history_after', 'Стало') + '</span><div class="crm-chat-message-text">' + chatW.renderMessageText(String(entry.after_text)) + '</div></div>' : '')
            + '</div>';
        }).join('') + '</div>';
      }
      projectChatInfoModal(window.CRM.i18n.t('chat.history_title', 'История изменений'), body);
    }

    var projectEmojiSet = ['👍', '👌', '🙏', '🔥', '✅', '⚡', '🙂', '🤝', '💡', '📌', '👀', '🚀'];
    var projectStickerSet = [
      { label: window.CRM.i18n.t('chat.sticker_done', 'Сделано'), text: '[стикер: сделано ✅]' },
      { label: window.CRM.i18n.t('chat.sticker_accepted', 'Принято'), text: '[стикер: принято 🤝]' },
      { label: window.CRM.i18n.t('chat.sticker_attention', 'Внимание'), text: '[стикер: нужно внимание 📌]' },
      { label: window.CRM.i18n.t('chat.sticker_great', 'Отлично'), text: '[стикер: отлично 🚀]' },
      { label: window.CRM.i18n.t('chat.sticker_gif_applause', 'GIF: аплодисменты'), text: '[gif: аплодисменты 👏]' },
      { label: window.CRM.i18n.t('chat.sticker_gif_in_progress', 'GIF: в работе'), text: '[gif: в работе ⚙️]' }
    ];

    function insertProjectChatText(text) {
      var input = document.getElementById('projectClientChatInput');
      if (!input) return;
      var start = input.selectionStart != null ? input.selectionStart : input.value.length;
      var end = input.selectionEnd != null ? input.selectionEnd : input.value.length;
      input.value = input.value.slice(0, start) + text + input.value.slice(end);
      input.focus();
      input.selectionStart = input.selectionEnd = start + text.length;
      input.dispatchEvent(new Event('input', { bubbles: true }));
    }

    function renderProjectEmojiPicker() {
      var picker = document.getElementById('projectClientChatEmojiPicker');
      if (!picker || picker.dataset.rendered === '1') return;
      picker.innerHTML = '<div class="crm-chat-picker-section" aria-label="' + chatW.esc(window.CRM.i18n.t('chat.picker_emoji_aria', 'Эмоджи')) + '">' + projectEmojiSet.map(function (item) {
        return '<button type="button" data-emoji="' + chatW.esc(item) + '" title="' + chatW.esc(window.CRM.i18n.t('chat.picker_add_emoji_title', 'Добавить эмоджи ') + item) + '" aria-label="' + chatW.esc(window.CRM.i18n.t('chat.picker_add_emoji_aria', 'Добавить эмоджи ') + item) + '">' + chatW.esc(item) + '</button>';
      }).join('') + '</div><div class="crm-chat-picker-section crm-chat-sticker-list" aria-label="' + chatW.esc(window.CRM.i18n.t('chat.picker_stickers_aria', 'Стикеры')) + '">' + projectStickerSet.map(function (item, index) {
        return '<button type="button" data-sticker="' + index + '" title="' + chatW.esc(window.CRM.i18n.t('chat.picker_send_sticker_title', 'Отправить ') + item.label) + '" aria-label="' + chatW.esc(window.CRM.i18n.t('chat.picker_send_sticker_aria', 'Отправить ') + item.label) + '">' + chatW.esc(item.label) + '</button>';
      }).join('') + '</div>';
      picker.dataset.rendered = '1';
      picker.querySelectorAll('[data-emoji]').forEach(function (btn) { btn.addEventListener('click', function () { insertProjectChatText(btn.getAttribute('data-emoji')); }); });
      picker.querySelectorAll('[data-sticker]').forEach(function (btn) {
        btn.addEventListener('click', function () {
          var item = projectStickerSet[Number(btn.getAttribute('data-sticker'))];
          var input = document.getElementById('projectClientChatInput');
          if (!item || !input) return;
          input.value = item.text;
          input.dispatchEvent(new Event('input', { bubbles: true }));
          picker.classList.add('d-none');
          var eb = document.getElementById('projectClientChatEmojiBtn');
          if (eb) eb.setAttribute('aria-expanded', 'false');
          sendClientChatMsg();
        });
      });
    }

    function toggleProjectEmojiPicker() {
      var picker = document.getElementById('projectClientChatEmojiPicker');
      var button = document.getElementById('projectClientChatEmojiBtn');
      if (!picker) return;
      renderProjectEmojiPicker();
      picker.classList.toggle('d-none');
      if (button) button.setAttribute('aria-expanded', String(!picker.classList.contains('d-none')));
    }

    function bindProjectMentionAutocomplete(input) {
      var popup = document.getElementById('projectClientChatMentionPopup');
      if (!input || !popup) return;
      var activeIdx = -1;
      var atPos = -1;

      function hidePopup() {
        popup.classList.add('d-none');
        activeIdx = -1;
        atPos = -1;
      }

      function getParticipants() {
        var list = Array.isArray(clientChatParticipants) ? clientChatParticipants.slice() : [];
        var me = window.CRM && window.CRM.api && typeof window.CRM.api.getUser === 'function' ? window.CRM.api.getUser() : null;
        var ownLogin = me ? String(me.login || '') : '';
        if (!ownLogin) return list;
        return list.filter(function (u) { return String(u.login || '') !== ownLogin; });
      }

      function insertMention(item) {
        var login = String(item.login || '').trim();
        if (!login || atPos < 0) return;
        var before = input.value.slice(0, atPos);
        var after = input.value.slice(input.selectionStart);
        var spaceBefore = before.length > 0 && !/\s$/.test(before) ? ' ' : '';
        input.value = before + spaceBefore + '@' + login + ' ' + after;
        input.focus();
        var cursor = (before + spaceBefore + '@' + login + ' ').length;
        input.selectionStart = input.selectionEnd = cursor;
        input.dispatchEvent(new Event('input', { bubbles: true }));
        hidePopup();
      }

      function showPopup(items) {
        if (!items.length) { hidePopup(); return; }
        activeIdx = 0;
        popup.innerHTML = items.map(function (u, i) {
          return '<button type="button" class="crm-chat-mention-item' + (i === 0 ? ' is-active' : '') + '" data-idx="' + i + '" role="option"><strong>@' + chatW.esc(u.login || '') + '</strong><span>' + chatW.esc(u.full_name || '') + '</span></button>';
        }).join('');
        popup.classList.remove('d-none');
        popup.querySelectorAll('[data-idx]').forEach(function (btn) {
          btn.addEventListener('mousedown', function (e) { e.preventDefault(); });
          btn.addEventListener('mouseenter', function () {
            activeIdx = parseInt(btn.getAttribute('data-idx'), 10);
            popup.querySelectorAll('[data-idx]').forEach(function (b, i) { b.classList.toggle('is-active', i === activeIdx); });
          });
          btn.addEventListener('click', function () { insertMention(items[activeIdx]); });
        });
      }

      input.addEventListener('input', function () {
        var val = input.value;
        var cursor = input.selectionStart != null ? input.selectionStart : val.length;
        var beforeCursor = val.slice(0, cursor);
        var atIdx = beforeCursor.lastIndexOf('@');
        if (atIdx === -1 || (beforeCursor.slice(atIdx + 1).indexOf(' ') !== -1)) { hidePopup(); return; }
        var filterText = beforeCursor.slice(atIdx + 1).toLowerCase();
        atPos = atIdx;
        var participants = getParticipants();
        if (filterText) {
          participants = participants.filter(function (u) {
            return String(u.login || '').toLowerCase().indexOf(filterText) === 0
              || String(u.full_name || '').toLowerCase().indexOf(filterText) !== -1;
          });
        }
        showPopup(participants.slice(0, 8));
      });

      input.addEventListener('keydown', function (e) {
        if (popup.classList.contains('d-none')) return;
        var items = popup.querySelectorAll('[data-idx]');
        if (!items.length) return;
        if (e.key === 'ArrowDown') {
          e.preventDefault(); activeIdx = Math.min(activeIdx + 1, items.length - 1);
        } else if (e.key === 'ArrowUp') {
          e.preventDefault(); activeIdx = Math.max(activeIdx - 1, 0);
        } else if (e.key === 'Enter' || e.key === 'Tab') {
          e.preventDefault();
          var participants = getParticipants().filter(function (u) {
            var filterText = input.value.slice(atPos + 1, input.selectionStart).toLowerCase();
            return !filterText || String(u.login || '').toLowerCase().indexOf(filterText) === 0
              || String(u.full_name || '').toLowerCase().indexOf(filterText) !== -1;
          });
          if (participants[activeIdx]) insertMention(participants[activeIdx]);
          return;
        } else if (e.key === 'Escape') {
          e.preventDefault(); hidePopup(); return;
        } else {
          return;
        }
        items.forEach(function (b, i) { b.classList.toggle('is-active', i === activeIdx); });
        if (items[activeIdx]) items[activeIdx].scrollIntoView({ block: 'nearest' });
      });
    }

    function createProjectKnowledgeFromMessage(messageId) {
      var message = findClientMessage(messageId);
      if (!message) return;
      var text = String(message.text || '').trim();
      var title = text.substring(0, 80);
      if (text.length > 80) title += '...';
      if (!title) title = window.CRM.i18n.t('chat.create_knowledge_default_title', 'Из сообщения');
      var modal = document.getElementById('projectCreateKnowledgeModal');
      if (!modal) {
        var html = '<div class="crm-chat-modal is-open" id="projectCreateKnowledgeModal" role="dialog" aria-modal="true"><div class="crm-chat-modal-panel"><div class="crm-chat-modal-head"><h2 class="h5 mb-0">' + chatW.esc(window.CRM.i18n.t('chat.create_knowledge_modal_title', 'Создать страницу из сообщения')) + '</h2><button class="btn-close" type="button" aria-label="' + chatW.esc(window.CRM.i18n.t('page.close_aria', 'Закрыть')) + '"></button></div>'
          + '<div class="row g-3"><div class="col-12"><label class="form-label" for="projectCreateKnowledgeTitleInput">' + chatW.esc(window.CRM.i18n.t('chat.create_knowledge_title_label', 'Название страницы')) + '</label><input type="text" class="form-control" id="projectCreateKnowledgeTitleInput" maxlength="255"></div>'
          + '<div class="col-12"><label class="form-label" for="projectCreateKnowledgeSpaceSelect">' + chatW.esc(window.CRM.i18n.t('chat.create_knowledge_space_label', 'Раздел')) + '</label><select class="form-select" id="projectCreateKnowledgeSpaceSelect"><option value="">' + chatW.esc(window.CRM.i18n.t('chat.create_knowledge_loading_spaces', 'Загрузка...')) + '</option></select></div></div>'
          + '<div class="text-danger small mb-2 d-none" id="projectCreateKnowledgeError"></div>'
          + '<div class="crm-chat-modal-actions"><button class="btn crm-btn-muted" type="button" id="projectCancelCreateKnowledge">' + chatW.esc(window.CRM.i18n.t('page.cancel', 'Отмена')) + '</button><button class="btn crm-btn-primary" type="button" id="projectSubmitCreateKnowledge" disabled>' + chatW.esc(window.CRM.i18n.t('chat.create_knowledge_create_btn', 'Создать')) + '</button></div></div></div>';
        var wrapper = document.createElement('div');
        wrapper.innerHTML = html;
        document.body.appendChild(wrapper.firstElementChild);
        modal = document.getElementById('projectCreateKnowledgeModal');
        modal.querySelector('.btn-close').addEventListener('click', function () { modal.remove(); });
        document.getElementById('projectCancelCreateKnowledge').addEventListener('click', function () { modal.remove(); });
        modal.addEventListener('click', function (event) { if (event.target === modal) modal.remove(); });
        document.getElementById('projectCreateKnowledgeTitleInput').addEventListener('input', function () {
          document.getElementById('projectSubmitCreateKnowledge').disabled = !this.value.trim() || !document.getElementById('projectCreateKnowledgeSpaceSelect').value;
        });
        document.getElementById('projectCreateKnowledgeSpaceSelect').addEventListener('change', function () {
          document.getElementById('projectSubmitCreateKnowledge').disabled = !this.value || !document.getElementById('projectCreateKnowledgeTitleInput').value.trim();
        });
        document.getElementById('projectSubmitCreateKnowledge').addEventListener('click', async function () {
          var btn = this;
          var pageTitle = document.getElementById('projectCreateKnowledgeTitleInput').value.trim();
          var spaceId = document.getElementById('projectCreateKnowledgeSpaceSelect').value;
          if (!pageTitle || !spaceId) return;
          btn.disabled = true;
          btn.textContent = window.CRM.i18n.t('chat.create_knowledge_creating', 'Создание...');
          document.getElementById('projectCreateKnowledgeError').classList.add('d-none');
          try {
            var env = await api.request('api/v1/knowledge/pages', { method: 'POST', body: { title: pageTitle, space_public_id: spaceId, status: 'draft', content_html: '<p>' + esc(text) + '</p>', content_text: text }, idempotent: true });
            var page = env && env.data && env.data.page;
            if (!page || !page.public_id) throw new Error('No page returned');
            try {
              await api.request('api/v1/knowledge/pages/' + encodeURIComponent(page.public_id) + '/links', { method: 'POST', body: { entity_type: 'chat', entity_public_id: clientChatPublicId, relation_type: 'related' }, idempotent: true });
            } catch (linkErr) {}
            modal.remove();
            projectChatInfoModal(window.CRM.i18n.t('chat.create_knowledge_success_title', 'Страница создана'), '<p>' + chatW.esc(window.CRM.i18n.t('chat.create_knowledge_success_text', 'Страница создана и привязана к чату.')) + '</p><a class="btn crm-btn-primary" href="index.php?route=knowledge-page&amp;id=' + encodeURIComponent(page.public_id) + '" target="_blank" rel="noopener">' + chatW.esc(window.CRM.i18n.t('chat.create_knowledge_open_btn', 'Открыть страницу')) + '</a>');
          } catch (err) {
            var errorEl = document.getElementById('projectCreateKnowledgeError');
            errorEl.textContent = window.CRM.i18n.t('chat.create_knowledge_error', 'Ошибка создания страницы. Попробуйте еще раз.');
            errorEl.classList.remove('d-none');
            btn.disabled = false;
            btn.textContent = window.CRM.i18n.t('chat.create_knowledge_create_btn', 'Создать');
          }
        });
      }
      document.getElementById('projectCreateKnowledgeTitleInput').value = title;
      document.getElementById('projectCreateKnowledgeError').classList.add('d-none');
      document.getElementById('projectSubmitCreateKnowledge').disabled = true;
      api.request('api/v1/knowledge/spaces', { method: 'GET' }).then(function (env) {
        var items = (env && env.data && env.data.items) || [];
        var select = document.getElementById('projectCreateKnowledgeSpaceSelect');
        select.innerHTML = '<option value="">' + chatW.esc(window.CRM.i18n.t('chat.create_knowledge_select_space', 'Выберите раздел')) + '</option>' + items.map(function (s) {
          return '<option value="' + chatW.esc(s.public_id || '') + '">' + chatW.esc(s.title || '') + '</option>';
        }).join('');
      }).catch(function () {
        var select = document.getElementById('projectCreateKnowledgeSpaceSelect');
        select.innerHTML = '<option value="">' + chatW.esc(window.CRM.i18n.t('chat.create_knowledge_load_error', 'Ошибка загрузки')) + '</option>';
      });
      modal.style.display = 'flex';
      modal.classList.add('is-open');
      modal.setAttribute('aria-hidden', 'false');
      var titleInput = document.getElementById('projectCreateKnowledgeTitleInput');
      titleInput.focus();
      titleInput.setSelectionRange(title.length, title.length);
    }

    function syncClientSendBtn() {
      if (!chatInputEl || !chatSendBtn) return;
      chatSendBtn.disabled = !chatInputEl.value.trim();
      chatInputEl.style.height = chatInputEl.value ? 'auto' : '';
      if (chatInputEl.value) chatInputEl.style.height = Math.min(Math.max(44, chatInputEl.scrollHeight), 120) + 'px';
      if (chatInputEl.value.trim()) setClientChatError('');
    }

    async function sendClientChatMsg() {
      if (!chatInputEl || !chatSendBtn) return;
      var text = chatInputEl.value.trim();
      if (!text) { setClientChatError('<?= htmlspecialchars($t('chat.error_write_message', 'Напишите сообщение.'), ENT_QUOTES, 'UTF-8') ?>'); return; }
      if (!clientChatPublicId) { setClientChatError('<?= htmlspecialchars($t('chat.error_select_chat', 'Выберите чат.'), ENT_QUOTES, 'UTF-8') ?>'); return; }
      chatInputEl.disabled = true;
      chatSendBtn.disabled = true;
      setClientChatError('');
      try {
        if (clientEditingMessage) {
          await api.request('api/v1/chats/' + encodeURIComponent(clientChatPublicId) + '/messages/' + encodeURIComponent(clientEditingMessage.public_id), { method: 'PATCH', body: { text: text } });
          clientEditingMessage = null;
        } else {
          var body = { text: text };
          if (clientReplyTo && clientReplyTo.public_id) body.reply_to_message_public_id = clientReplyTo.public_id;
          body.client_request_id = window.crypto && window.crypto.randomUUID ? window.crypto.randomUUID() : api.createIdempotencyKey('chat');
          var sent = await api.request('api/v1/chats/' + encodeURIComponent(clientChatPublicId) + '/messages', { method: 'POST', body: body });
          if (sent.data && sent.data.ai_run && window.CRM.chat.driveAssistant) {
            window.CRM.chat.driveAssistant(clientChatPublicId, sent.data.ai_run, function (run) {
              renderClientAssistantStatus(run);
              return loadClientChatMessages(api, clientChatPublicId, chatMsgsEl);
            }).catch(function () { setClientChatError('AI: ' + window.CRM.i18n.t('chat.open_error_text', 'Проверьте доступ или попробуйте позже.')); });
          }
          if (sent.data && sent.data.ai_unavailable) setClientChatError('AI: ' + window.CRM.i18n.t('chat.open_error_text', 'Проверьте доступ или попробуйте позже.'));
          clientReplyTo = null;
        }
        chatInputEl.value = '';
        chatInputEl.style.height = '';
        renderClientReplyPreview();
        await loadClientChatMessages(api, clientChatPublicId, chatMsgsEl);
      } catch (e) {
        setClientChatError('<?= htmlspecialchars($t('chat.error_send_failed', 'Не удалось отправить сообщение. Попробуйте еще раз.'), ENT_QUOTES, 'UTF-8') ?>');
      } finally {
        chatInputEl.disabled = false;
        chatInputEl.focus();
        syncClientSendBtn();
      }
    }

    async function uploadClientChatFile(event) {
      var fileInput = event.target;
      var file = fileInput.files && fileInput.files[0];
      if (!file || !clientChatPublicId) return;
      var data = new FormData();
      data.append('file', file);
      try {
        await api.request('api/v1/chats/' + encodeURIComponent(clientChatPublicId) + '/attachments', { method: 'POST', body: data });
        fileInput.value = '';
        await loadClientChatMessages(api, clientChatPublicId, chatMsgsEl);
      } catch (e) {
        setClientChatError('<?= htmlspecialchars($t('chat.error_file_upload', 'Не удалось отправить файл.'), ENT_QUOTES, 'UTF-8') ?>');
        fileInput.value = '';
      }
    }

    function renderClientChatMessages(msgs) {
      clientChatMessages = msgs;
      if (!chatMsgsEl || !chatW) return;
      if (!msgs.length) {
        chatMsgsEl.innerHTML = '<div class="crm-chat-empty crm-chat-message-text--small"><strong><?= htmlspecialchars($t('project_detail.client_chat_no_messages', 'Сообщений пока нет.'), ENT_QUOTES, 'UTF-8') ?></strong></div>';
        return;
      }
      chatMsgsEl.innerHTML = msgs.map(function (m) {
        return chatW.renderMessage(m, { findMessage: findClientMessage });
      }).join('');
      chatW.bindMessageActions(chatMsgsEl, {
        findMessage: findClientMessage,
        chatId: clientChatPublicId,
        copyText: function (text) { return navigator.clipboard.writeText(text); },
        onReply: function (message) {
          clientReplyTo = message;
          clientEditingMessage = null;
          renderClientReplyPreview();
          if (chatInputEl) chatInputEl.focus();
        },
        onEdit: function (message) {
          clientEditingMessage = message;
          clientReplyTo = null;
          renderClientReplyPreview();
          if (chatInputEl) {
            chatInputEl.value = message.text || '';
            chatInputEl.focus();
            syncClientSendBtn();
          }
        },
        showConfirmModal: function (opts) {
          return new Promise(function (resolve) {
            resolve(window.confirm(opts.title + '\n' + (opts.body || '')));
          });
        },
        request: function (route, opts) { return api.request(route, opts); },
        onAfterDelete: function () { loadClientChatMessages(api, clientChatPublicId, chatMsgsEl); },
        onCreateTask: function (messageId) {
          var msg = findClientMessage(messageId);
          if (!msg) return;
          var text = (msg.text || '').trim();
          var defaultTitle = text.substring(0, 120);
          if (text.length > 120) defaultTitle += '...';
          if (!defaultTitle) defaultTitle = '<?= htmlspecialchars($t('project_detail.client_chat_task_default', 'Задача из сообщения'), ENT_QUOTES, 'UTF-8') ?>';
          window._taskCreatePrefill = {
            title: defaultTitle,
            description: text ? '<p>' + text.replace(/\n/g, '<br>') + '</p>' : '',
            project_public_id: projectId || '',
            source_type: 'chat',
            source_id: clientChatPublicId || ''
          };
          var modalEl = document.getElementById('createTaskModal');
          if (modalEl && window.bootstrap && window.bootstrap.Modal) {
            modalEl.classList.remove('d-none');
            modalEl.removeAttribute('data-permission-hidden');
            modalEl.removeAttribute('aria-hidden');
            modalEl.style.display = '';
            window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
          }
        },
        onCreateKnowledge: function (messageId) { createProjectKnowledgeFromMessage(messageId); },
        showMessageHistory: function (messageId) { showProjectMessageHistory(messageId); },
        showImageModal: function (url, name) { showProjectChatImage(url, name); }
      });
      chatMsgsEl.scrollTop = chatMsgsEl.scrollHeight;
    }

    if (chatMsgsEl) {
      try {
        var chatResp = await api.request('api/v1/chats');
        var chatItems = chatResp.data && chatResp.data.items || [];
        var matchingChats = chatItems.filter(function (c) { return c.project_public_id === projectId; });
        if (matchingChats.length) {
          clientChatPublicId = matchingChats[0].public_id;
          await loadClientChatMessages(api, clientChatPublicId, chatMsgsEl);
          if (chatComposeEl) chatComposeEl.style.display = '';
          var detail = await api.request('api/v1/chats/' + encodeURIComponent(clientChatPublicId));
          clientChatDetail = detail && detail.data && detail.data.chat ? detail.data.chat : null;
          if (clientChatDetail) {
            var chatTitleEl = document.getElementById('projectClientChatTitle');
            if (chatTitleEl) chatTitleEl.textContent = clientChatDetail.title || '';
            clientChatParticipants = Array.isArray(clientChatDetail.participants) ? clientChatDetail.participants : [];
            var participantsBtn = document.getElementById('projectClientChatParticipantsBtn');
            if (participantsBtn) {
              var pCount = clientChatParticipants.length;
              var pLabel = pCount + ' ' + projectChatPlural(pCount,
                window.CRM.i18n.t('chat.participant_one', 'участник'),
                window.CRM.i18n.t('chat.participant_few', 'участника'),
                window.CRM.i18n.t('chat.participant_many', 'участников'));
              participantsBtn.textContent = pLabel;
              participantsBtn.title = window.CRM.i18n.t('chat.btn_participants_title', 'Показать участников чата');
              participantsBtn.setAttribute('aria-label', window.CRM.i18n.t('chat.btn_participants_aria', 'Показать участников чата'));
              participantsBtn.addEventListener('click', showProjectChatParticipants);
            }
          }
          if (detail.data && detail.data.chat && detail.data.chat.ai_assistant && detail.data.chat.ai_assistant.available && window.CRM.chat.driveAssistant) {
            var pending = await api.request('api/v1/chats/' + encodeURIComponent(clientChatPublicId) + '/ai-run');
            window.CRM.chat.driveAssistant(clientChatPublicId, pending.data.run, function (run) {
              renderClientAssistantStatus(run);
              return loadClientChatMessages(api, clientChatPublicId, chatMsgsEl);
            }).catch(function () { setClientChatError('AI: ' + window.CRM.i18n.t('chat.open_error_text', 'Проверьте доступ или попробуйте позже.')); });
          }
          /* bind composer events */
          if (chatInputEl) {
            chatInputEl.addEventListener('input', syncClientSendBtn);
            chatInputEl.addEventListener('keydown', function (ev) {
              if (ev.key === 'Enter' && !ev.shiftKey) { ev.preventDefault(); sendClientChatMsg(); }
            });
          }
          if (chatInputEl) bindProjectMentionAutocomplete(chatInputEl);
          var projectEmojiBtn = document.getElementById('projectClientChatEmojiBtn');
          if (projectEmojiBtn) projectEmojiBtn.addEventListener('click', toggleProjectEmojiPicker);
          if (chatSendBtn) chatSendBtn.addEventListener('click', sendClientChatMsg);
          var attachBtn = document.getElementById('projectClientChatAttachBtn');
          var fileInput = document.getElementById('projectClientChatFileInput');
          if (attachBtn && fileInput) {
            attachBtn.addEventListener('click', function () { fileInput.click(); });
            fileInput.addEventListener('change', uploadClientChatFile);
          }
<?php if (empty($is_external_user)): ?>
          var projectKnowledgeBtn = document.getElementById('projectClientChatKnowledgeBtn');
          if (projectKnowledgeBtn) projectKnowledgeBtn.addEventListener('click', openProjectKnowledgePicker);
<?php endif; ?>
          renderClientReplyPreview();
          syncClientSendBtn();
        } else {
          chatMsgsEl.style.display = 'none';
          if (chatEmptyEl) chatEmptyEl.style.display = '';
        }
      } catch (e) {
        chatMsgsEl.innerHTML = '<div class="text-muted small">—</div>';
      }
    }

<?php if (empty($is_external_user)): ?>
    /* ---- Project files ---- */
    var projectFilesListEl = document.getElementById('projectFilesList');
    var projectFilesCountEl = document.getElementById('projectFilesTabCount');
    var projectFilesAlertEl = document.getElementById('projectFilesAlert');
    var projectFilesInputEl = document.getElementById('projectFilesInput');
    var projectFilesUploadBtn = document.getElementById('projectFilesUploadBtn');

    function projectFileEsc(v) {
      return String(v == null ? '' : v).replace(/[&<>"']/g, function (ch) {
        return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[ch];
      });
    }

    function projectFileSize(bytes) {
      var n = Number(bytes || 0);
      if (n < 1024) return n + ' B';
      if (n < 1048576) return (n / 1024).toFixed(1) + ' KB';
      return (n / 1048576).toFixed(1) + ' MB';
    }

    function showProjectFilesError(msg) {
      if (!projectFilesAlertEl) return;
      if (!msg) {
        projectFilesAlertEl.textContent = '';
        projectFilesAlertEl.classList.add('d-none');
        return;
      }
      projectFilesAlertEl.textContent = msg;
      projectFilesAlertEl.classList.remove('d-none');
    }

    async function loadProjectFiles() {
      if (!projectFilesListEl) return;
      showProjectFilesError('');
      try {
        var env = await api.request('api/v1/projects/' + encodeURIComponent(projectId) + '/files', { method: 'GET' });
        var items = env && env.data && Array.isArray(env.data.items) ? env.data.items : [];
        if (projectFilesCountEl) projectFilesCountEl.textContent = String(items.length);
        if (!items.length) {
          projectFilesListEl.innerHTML = '<div class="text-muted small">' + projectFileEsc(<?= json_encode($t('project_detail.files_empty', 'Файлов пока нет'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>) + '</div>';
          return;
        }
        projectFilesListEl.innerHTML = '<div class="table-responsive"><table class="table table-sm crm-table mb-0"><thead><tr>'
          + '<th>' + projectFileEsc(<?= json_encode($t('project_detail.files_th_name', 'Файл'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>) + '</th>'
          + '<th>' + projectFileEsc(<?= json_encode($t('project_detail.files_th_size', 'Размер'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>) + '</th>'
          + '<th>' + projectFileEsc(<?= json_encode($t('project_detail.files_th_date', 'Дата'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>) + '</th>'
          + '<th class="text-end"></th>'
          + '</tr></thead><tbody>'
          + items.map(function (f) {
            var fid = String(f.public_id || '');
            var dlUrl = api.buildUrl('api/v1/files/' + encodeURIComponent(fid) + '/download');
            return '<tr>'
              + '<td><a href="' + projectFileEsc(dlUrl) + '" target="_blank" rel="noopener">' + projectFileEsc(f.original_name || fid) + '</a></td>'
              + '<td class="text-muted small">' + projectFileEsc(projectFileSize(f.size_bytes)) + '</td>'
              + '<td class="text-muted small">' + projectFileEsc(String(f.created_at || '').slice(0, 16).replace('T', ' ')) + '</td>'
              + '<td class="text-end">'
              + '<a class="btn btn-sm crm-btn-secondary me-1" href="' + projectFileEsc(dlUrl) + '" target="_blank" rel="noopener" title="' + projectFileEsc(<?= json_encode($t('common.download', 'Скачать'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>) + '"><i class="fa-solid fa-download" aria-hidden="true"></i></a>'
              + ((f.can_delete === true || f.can_delete === 1) ? '<button type="button" class="btn btn-sm crm-btn-danger" data-project-file-delete="' + projectFileEsc(fid) + '" title="' + projectFileEsc(<?= json_encode($t('common.delete', 'Удалить'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>) + '"><i class="fa-solid fa-trash" aria-hidden="true"></i></button>' : '')
              + '</td></tr>';
          }).join('')
          + '</tbody></table></div>';
      } catch (e) {
        showProjectFilesError(<?= json_encode($t('project_detail.files_load_error', 'Не удалось загрузить список файлов'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>);
        projectFilesListEl.innerHTML = '';
      }
    }

    if (projectFilesListEl) {
      projectFilesListEl.addEventListener('click', async function (ev) {
        var btn = ev.target && ev.target.closest ? ev.target.closest('[data-project-file-delete]') : null;
        if (!btn) return;
        var fileId = btn.getAttribute('data-project-file-delete');
        if (!fileId) return;
        btn.disabled = true;
        try {
          await api.request('api/v1/files/' + encodeURIComponent(fileId), { method: 'DELETE' });
          await loadProjectFiles();
        } catch (e) {
          showProjectFilesError(<?= json_encode($t('project_detail.files_delete_error', 'Не удалось удалить файл'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>);
          btn.disabled = false;
        }
      });
    }

    if (projectFilesUploadBtn && projectFilesInputEl) {
      projectFilesUploadBtn.addEventListener('click', function () {
        projectFilesInputEl.click();
      });
      projectFilesInputEl.addEventListener('change', async function () {
        if (!projectFilesInputEl.files || !projectFilesInputEl.files.length) return;
        showProjectFilesError('');
        projectFilesUploadBtn.disabled = true;
        try {
          for (var pfIdx = 0; pfIdx < projectFilesInputEl.files.length; pfIdx += 1) {
            var pfd = new FormData();
            pfd.append('entity_type', 'project');
            pfd.append('entity_public_id', projectId);
            pfd.append('file', projectFilesInputEl.files[pfIdx]);
            await api.request('api/v1/files', { method: 'POST', body: pfd });
          }
          await loadProjectFiles();
        } catch (e) {
          var pfErr = (e && e.envelope && e.envelope.message) ? e.envelope.message : <?= json_encode($t('project_detail.files_upload_error', 'Не удалось загрузить файл'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
          showProjectFilesError(pfErr);
        } finally {
          projectFilesInputEl.value = '';
          projectFilesUploadBtn.disabled = false;
        }
      });
      loadProjectFiles();
    }

    /* ---- Project chat: insert a knowledge base page ---- */
    var projectKnowledgeSearchTimer = null;

    function createProjectKnowledgePickerModal() {
      var html = '<div class="modal fade" id="projectKnowledgePickerModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><div class="modal-header"><h5 class="modal-title">' + projectFileEsc(window.CRM.i18n.t('chat.knowledge_modal_title', 'Вставить страницу')) + '</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="' + projectFileEsc(window.CRM.i18n.t('page.close', 'Закрыть')) + '"></button></div><div class="modal-body"><input id="projectKnowledgePickerSearch" class="form-control mb-2" placeholder="' + projectFileEsc(window.CRM.i18n.t('chat.knowledge_search_placeholder', 'Поиск страниц...')) + '"><div id="projectKnowledgePickerList" class="crm-knowledge-picker-list" style="max-height:300px;overflow-y:auto"><div class="text-muted small py-2">' + projectFileEsc(window.CRM.i18n.t('chat.knowledge_search_hint', 'Начните ввод для поиска...')) + '</div></div></div></div></div></div>';
      var wrapper = document.createElement('div');
      wrapper.innerHTML = html;
      document.body.appendChild(wrapper.firstElementChild);
      var input = document.getElementById('projectKnowledgePickerSearch');
      if (input) input.addEventListener('input', function () { debounceProjectKnowledgeSearch(input.value); });
    }

    function openProjectKnowledgePicker() {
      var modal = document.getElementById('projectKnowledgePickerModal');
      if (!modal) { createProjectKnowledgePickerModal(); modal = document.getElementById('projectKnowledgePickerModal'); }
      if (!modal || !window.bootstrap || !window.bootstrap.Modal) return;
      window.bootstrap.Modal.getOrCreateInstance(modal).show();
      setTimeout(function () {
        var input = document.getElementById('projectKnowledgePickerSearch');
        if (input) { input.value = ''; input.focus(); }
        var list = document.getElementById('projectKnowledgePickerList');
        if (list) list.innerHTML = '<div class="text-muted small py-2">' + projectFileEsc(window.CRM.i18n.t('chat.knowledge_search_hint', 'Начните ввод для поиска...')) + '</div>';
      }, 200);
    }

    function debounceProjectKnowledgeSearch(q) {
      if (projectKnowledgeSearchTimer) clearTimeout(projectKnowledgeSearchTimer);
      var list = document.getElementById('projectKnowledgePickerList');
      if (!q.trim()) {
        if (list) list.innerHTML = '<div class="text-muted small py-2">' + projectFileEsc(window.CRM.i18n.t('chat.knowledge_search_hint', 'Начните ввод для поиска...')) + '</div>';
        return;
      }
      projectKnowledgeSearchTimer = setTimeout(function () {
        api.request('api/v1/knowledge/search', { method: 'GET', query: { q: q.trim(), limit: 10 } }).then(function (env) {
          var items = env && env.data && env.data.items ? env.data.items : [];
          var listEl = document.getElementById('projectKnowledgePickerList');
          if (!listEl) return;
          if (!items.length) {
            listEl.innerHTML = '<div class="text-muted small py-2">' + projectFileEsc(window.CRM.i18n.t('chat.knowledge_no_results', 'Ничего не найдено')) + '</div>';
            return;
          }
          listEl.innerHTML = items.map(function (p) {
            return '<div class="crm-knowledge-picker-item" data-id="' + projectFileEsc(p.public_id) + '" data-title="' + projectFileEsc(p.title || '') + '" style="cursor:pointer;padding:6px 8px;border-radius:6px">'
              + '<div style="font-weight:500">' + projectFileEsc(p.title || '') + '</div>'
              + '<div class="text-muted small">' + projectFileEsc(p.space_title || '') + '</div>'
              + '</div>';
          }).join('');
          listEl.querySelectorAll('.crm-knowledge-picker-item').forEach(function (el) {
            el.addEventListener('click', function () {
              var id = el.getAttribute('data-id');
              var title = el.getAttribute('data-title');
              if (id) {
                insertProjectKnowledgePage(id, title);
                var modal = document.getElementById('projectKnowledgePickerModal');
                if (modal && window.bootstrap && window.bootstrap.Modal) window.bootstrap.Modal.getInstance(modal).hide();
              }
            });
          });
        }).catch(function () {
          var listEl = document.getElementById('projectKnowledgePickerList');
          if (listEl) listEl.innerHTML = '<div class="text-danger small py-2">' + projectFileEsc(window.CRM.i18n.t('chat.knowledge_search_error', 'Ошибка поиска')) + '</div>';
        });
      }, 300);
    }

    function insertProjectKnowledgePage(publicId, title) {
      var input = document.getElementById('projectClientChatInput');
      if (!input) return;
      var link = 'kb:' + publicId + ':' + (title || 'Page');
      var text = input.value;
      var start = input.selectionStart != null ? input.selectionStart : text.length;
      var end = input.selectionEnd != null ? input.selectionEnd : text.length;
      var prefix = (start > 0 && text[start - 1] !== '\n' && text[start - 1] !== ' ') ? '\n' : '';
      input.value = text.substring(0, start) + prefix + link + '\n' + text.substring(end);
      input.selectionStart = input.selectionEnd = start + prefix.length + link.length + 1;
      input.dispatchEvent(new Event('input', { bubbles: true }));
      input.focus();
    }
<?php endif; ?>

    async function loadClientChatMessages(api, chatId, container) {
      try {
        var resp = await api.request('api/v1/chats/' + encodeURIComponent(chatId) + '/messages');
        var msgs = resp.data && (resp.data.items || resp.data.messages) || [];
        renderClientChatMessages(msgs);
      } catch (e) {
        container.innerHTML = '<div class="text-muted small">—</div>';
      }
    }
  });
})();
</script>
</body>
