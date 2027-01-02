<?php
declare(strict_types=1);
?>
<?php
$assetsVersion = isset($assetsVersion) ? (string)$assetsVersion : '';
if ($assetsVersion === '') {
  $assetsVersion = trim((string)getenv('CRM_WEB_ASSETS_VERSION'));
}
// URL base of the install root that holds modules/ (sibling of the web app).
// Fallback keeps the footer usable standalone (e.g. cron/CLI contexts) with
// the domain-root default; in the normal page flow header.php derives it
// from SCRIPT_NAME so subdirectory installs point at their own modules/
// directory. Module asset paths already start with 'modules/'.
$modulesBase = isset($modulesBase) && $modulesBase !== '' ? $modulesBase : '/';
if ($assetsVersion === '') {
  $deployHashFile = dirname(__DIR__, 3) . '/DEPLOY_HASH';
  if (is_file($deployHashFile)) {
    $assetsVersion = trim((string)file_get_contents($deployHashFile));
  }
}
if ($assetsVersion === '') {
  $assetsRoot = dirname(__DIR__, 3) . '/assets';
  $assetsVersionMtime = 0;
  foreach ([
    '/css/*.css',
    '/js/*.js',
    '/vendor/bootstrap/*.js',
    '/vendor/fontawesome/css/*.css',
  ] as $assetsPattern) {
    foreach (glob($assetsRoot . $assetsPattern) ?: [] as $assetsProbe) {
      $mtime = @filemtime($assetsProbe);
      if ($mtime !== false) {
        $assetsVersionMtime = max($assetsVersionMtime, (int)$mtime);
      }
    }
  }
  $assetsVersion = $assetsVersionMtime > 0 ? (string)$assetsVersionMtime : '20260505-1';
}
$currentRoute = trim((string)($route ?? ($_GET['route'] ?? '')), '/');
$skipAiClient = in_array($currentRoute, [
  'approvals',
  'chat',
  'gantt',
  'kanban',
  'notifications',
  'profile',
  'recurring',
  'specs',
  'teams',
], true);
$needsAiClient = !$skipAiClient;
$needsSortable = in_array($currentRoute, [
  'kanban',
  'dashboard',
], true) || !in_array($currentRoute, [
  'login',
  'password-reset-request',
  'password-reset-confirm',
  'invitation-accept',
], true);
$needsRichText = in_array($currentRoute, [
  'ideas',
  'idea-detail',
  'tasks',
  'task-detail',
  'projects',
  'project-detail',
  'calendar',
  'notifications',
], true);
$needsNotificationsPush = in_array($currentRoute, [
  'notifications',
  'profile',
  'admin',
  'admin-settings',
], true);
// PWA registration runs on every logged-in page (the service worker precaches
// the app shell and serves static assets from cache). Public pages (login,
// password reset, invitation accept) are excluded.
$needsPwa = !in_array($currentRoute, [
  'login',
  'password-reset-request',
  'password-reset-confirm',
  'invitation-accept',
], true);
$needsTaskActivity = in_array($currentRoute, [
  'task-detail',
], true);
$needsTaskSidebarBlocks = in_array($currentRoute, [
  'task-detail',
], true);
$needsStickyNotes = in_array($currentRoute, [
  '',
  'index',
  'dashboard',
], true);
$needsAdminEstimates = in_array($currentRoute, [
  'admin-estimates',
], true);
$needsAdminApiClients = in_array($currentRoute, [
  'admin-api-clients',
], true);
$needsTaskEstimates = in_array($currentRoute, [
  'task-detail',
], true);
$needsIntake = in_array($currentRoute, [
  'intake',
  'intake-detail',
], true);
$needsSpecs = in_array($currentRoute, [
  'specs',
], true);
$needsAgentExperience = in_array($currentRoute, [
  'agent-experience',
], true);
$needsAgentPlaybooks = in_array($currentRoute, [
  'admin-agent-playbooks',
], true);
$needsAgentObservability = in_array($currentRoute, [
  'admin-agent-observability',
], true);
$needsSwarmMonitor = in_array($currentRoute, [
  'swarm-monitor',
], true);
$needsProjectLessons = in_array($currentRoute, [
  'project-lessons',
], true);
$needsProjectModules = in_array($currentRoute, [
  'project-modules',
  'project-detail',
], true);
$needsPageApiBindings = !in_array($currentRoute, [
  'login',
  'password-reset-request',
  'password-reset-confirm',
  'invitation-accept',
  'chat',
  'ideas',
  'idea-detail',
  'docs',
  'admin-modules',
  'admin-module-detail',
  'admin-modules-install',
  'module-wip-limit',
  'specs',
  'agent-experience',
  'admin-agent-playbooks',
  'admin-agent-observability',
  'swarm-monitor',
  'project-lessons',
], true);
// WEB-TM-001: modals.js injects the global #createTaskModal, #createProjectModal,
// and #calendarEventModal on every route, and navigation.js renders the header
// quick-create buttons across the entire CRM. br1.js binds those modal flows,
// hydrates their project/client/user dictionaries, and handles task creation.
// Gating br1 behind a route whitelist left modals on non-task and module pages
// with empty dropdowns and unbound forms. br1 must load on all authenticated routes.
$publicAuthRoutes = [
  'login',
  'password-reset-request',
  'password-reset-confirm',
  'invitation-accept',
  'external-accept',
  'branding-logo',
];
$needsBr1 = !in_array($currentRoute, $publicAuthRoutes, true);
$needsBr1NotifyOnly = false;
// br1 is intentionally not loaded on public auth pages, so the invitation and
// password-reset forms need their own small handler bundle there.
$needsPublicAuthForms = in_array($currentRoute, [
  'password-reset-request',
  'password-reset-confirm',
  'invitation-accept',
], true);
// WEB-VE-001: the visual editor bundle is enqueued unconditionally below.
// modals.js runs on every route and injects the global create/edit-task modal
// with a `data-crm-visual-editor="1"` description field, so gating the bundle
// behind a route list left that field a plain textarea wherever the list was
// incomplete — reported three times (tasks, then six more routes, then
// projects/clients/counterparties/docs/intake/...). A route list can never be
// complete; visual_editor_routes_contract_unit.php now guards the opposite: the
// bundle must load for every route.
?>
<script defer src="assets/vendor/bootstrap/bootstrap.bundle.min.js?v=<?= urlencode($assetsVersion) ?>"></script>
<?php if ($needsSortable): ?>
<script defer src="assets/vendor/sortable/Sortable.min.js?v=<?= urlencode($assetsVersion) ?>"></script>
<?php endif; ?>
<script defer src="assets/js/api.js?v=<?= urlencode($assetsVersion) ?>"></script>
<?php if ($needsAiClient): ?>
<script defer src="assets/js/ai.js?v=<?= urlencode($assetsVersion) ?>"></script>
<?php endif; ?>
<script defer src="assets/js/i18n.js?v=<?= urlencode($assetsVersion) ?>"></script>
<script defer src="assets/js/tab-leader.js?v=<?= urlencode($assetsVersion) ?>"></script>
<script defer src="assets/js/navigation.js?v=<?= urlencode($assetsVersion) ?>"></script>
<script defer src="assets/js/ui.js?v=<?= urlencode($assetsVersion) ?>"></script>
<script defer src="assets/js/modals.js?v=<?= urlencode($assetsVersion) ?>"></script>
<script defer src="assets/js/drawers.js?v=<?= urlencode($assetsVersion) ?>"></script>
<script defer src="assets/js/tabs.js?v=<?= urlencode($assetsVersion) ?>"></script>
<script defer src="assets/js/filters.js?v=<?= urlencode($assetsVersion) ?>"></script>
<script defer src="assets/js/tables.js?v=<?= urlencode($assetsVersion) ?>"></script>
<script defer src="assets/js/text-utils.js?v=<?= urlencode($assetsVersion) ?>"></script>
<?php if ($currentRoute === 'chat' || $currentRoute === 'project-detail'): ?>
<script defer src="assets/js/chat-widget.js?v=<?= urlencode($assetsVersion) ?>"></script>
<?php endif; ?>
<script defer src="assets/js/error-utils.js?v=<?= urlencode($assetsVersion) ?>"></script>
<script defer src="assets/js/list-utils.js?v=<?= urlencode($assetsVersion) ?>"></script>
<script defer src="assets/js/notifications.js?v=<?= urlencode($assetsVersion) ?>"></script>
<?php if ($needsRichText): ?>
<script defer src="assets/js/richtext.js?v=<?= urlencode($assetsVersion) ?>"></script>
<?php endif; ?>
<script defer src="assets/js/visual-editor.js?v=<?= urlencode($assetsVersion) ?>"></script>
<?php if ($needsBr1): ?>
<script defer src="assets/js/br1.js?v=<?= urlencode($assetsVersion) ?>"></script>
<?php elseif ($needsBr1NotifyOnly): ?>
<script defer src="assets/js/br1-notify.js?v=<?= urlencode($assetsVersion) ?>"></script>
<?php endif; ?><?php if ($needsPageApiBindings):
?><script defer src="assets/js/page-api-bindings.js?v=<?= urlencode($assetsVersion) ?>"></script>
<?php endif;
?><?php if ($currentRoute === 'dashboard'): ?>
<script defer src="assets/js/dashboard-extra-widgets.js?v=<?= urlencode($assetsVersion) ?>"></script>
<?php endif; ?>
<?php if ($needsTaskActivity):
?><script defer src="assets/js/task/task-activity.js?v=<?= urlencode($assetsVersion) ?>"></script>
<?php endif;
?><?php if ($needsTaskSidebarBlocks):
?><script defer src="assets/js/task/task-sidebar-blocks.js?v=<?= urlencode($assetsVersion) ?>"></script>
<?php endif;
?>
<?php if ($needsNotificationsPush): ?>
<script defer src="assets/js/notifications-push.js?v=<?= urlencode($assetsVersion) ?>"></script>
<?php endif; ?>
<?php if ($needsPwa): ?>
<script defer src="assets/js/pwa.js?v=<?= urlencode($assetsVersion) ?>"></script>
<?php endif; ?>
<?php if ($needsStickyNotes): ?>
<script defer src="assets/js/sticky-notes.js?v=<?= urlencode($assetsVersion) ?>"></script>
<?php endif; ?>
<?php if ($needsAdminApiClients): ?>
<script defer src="assets/js/admin-api-clients.js?v=<?= urlencode($assetsVersion) ?>"></script>
<?php endif; ?>
<?php if ($needsAdminEstimates): ?>
<script defer src="assets/js/admin-estimates.js?v=<?= urlencode($assetsVersion) ?>"></script>
<?php endif; ?>
<?php if ($needsTaskEstimates): ?>
<script defer src="assets/js/task-estimates.js?v=<?= urlencode($assetsVersion) ?>"></script>
<?php endif; ?>
<?php if ($needsIntake): ?>
<script defer src="assets/js/intake.js?v=<?= urlencode($assetsVersion) ?>"></script>
<?php endif; ?>
<?php if ($needsSpecs): ?>
<script defer src="assets/js/specs.js?v=<?= urlencode($assetsVersion) ?>"></script>
<?php endif; ?>
<?php if ($needsAgentExperience): ?>
<script defer src="assets/js/agent-experience.js?v=<?= urlencode($assetsVersion) ?>"></script>
<?php endif; ?>
<?php if ($needsAgentPlaybooks): ?>
<script defer src="assets/js/agent-playbooks.js?v=<?= urlencode($assetsVersion) ?>"></script>
<?php endif; ?>
<?php if ($needsAgentObservability): ?>
<script defer src="assets/js/agent-observability.js?v=<?= urlencode($assetsVersion) ?>"></script>
<?php endif; ?>
<?php if ($needsSwarmMonitor): ?>
<script defer src="assets/js/page-swarm-monitor.js?v=<?= urlencode($assetsVersion) ?>"></script>
<?php endif; ?>
<?php if ($needsProjectLessons): ?>
<script defer src="assets/js/project-lessons.js?v=<?= urlencode($assetsVersion) ?>"></script>
<?php endif; ?>
<?php if ($needsProjectModules): ?>
<script defer src="assets/js/project-modules.js?v=<?= urlencode($assetsVersion) ?>"></script>
<?php endif; ?>
<script defer src="assets/js/app.js?v=<?= urlencode($assetsVersion) ?>"></script>
<?php if ($needsPublicAuthForms): ?>
<script defer src="assets/js/public-auth.js?v=<?= urlencode($assetsVersion) ?>"></script>
<?php endif; ?>
<?php
$footerModuleAssetVersion = static function (string $relPath) use ($assetsVersion): string {
  $full = dirname(__DIR__, 4) . '/' . ltrim($relPath, '/');
  if (!is_file($full)) {
    return (string)$assetsVersion;
  }
  $mtime = @filemtime($full);
  $hash = @hash_file('sha256', $full);
  $version = $mtime !== false ? (string)$mtime : (string)$assetsVersion;
  if (is_string($hash) && $hash !== '') {
    $version .= '-h' . substr($hash, 0, 12);
  }
  return $version;
};
?>
<?php foreach (($module_js_files ?? []) as $jsFile): ?>
<script defer src="module-asset.php?f=<?= urlencode((string)$jsFile) ?>&amp;v=<?= urlencode($footerModuleAssetVersion((string)$jsFile)) ?>"></script>
<?php endforeach; ?>
<?php
$currentModuleJsFile = '';
if (isset($module_js_routes) && is_array($module_js_routes) && isset($module_js_routes[$currentRoute])) {
  $currentModuleJsFile = (string)$module_js_routes[$currentRoute];
}
?>
<?php if ($currentModuleJsFile !== ''): ?>
<script defer src="module-asset.php?f=<?= urlencode($currentModuleJsFile) ?>&amp;v=<?= urlencode($footerModuleAssetVersion($currentModuleJsFile)) ?>"></script>
<?php endif; ?>
<?php if (isset($module_js_routes) && $module_js_routes !== []): ?>
<script nonce="<?= $csp_nonce ?>">
window.CRM.modules = window.CRM.modules || {};
window.CRM.modules.pageBindings = <?= json_encode($module_js_routes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
</script>
<?php endif; ?>

<?php
$footerEnglishPath = dirname(__DIR__, 3) . '/language/en-gb.php';
$footerEnglish = is_file($footerEnglishPath) ? (require $footerEnglishPath) : [];
$footerT = static function (string $key, string $default = '') use ($t, $footerEnglish): string {
  $value = $t('footer.' . $key, '__missing_footer_key__');
  if ($value !== '__missing_footer_key__') {
    return $value;
  }
  $english = is_array($footerEnglish['footer'] ?? null) ? $footerEnglish['footer'] : [];
  return is_string($english[$key] ?? null) ? $english[$key] : $default;
};
$footerVersionRaw = '1.0.0';
$installedCorePath = dirname(__DIR__, 4) . '/storage_api/updates/installed-core.json';
if (is_file($installedCorePath)) {
  $installedCore = json_decode((string)file_get_contents($installedCorePath), true);
  if (is_array($installedCore) && !empty($installedCore['core_build'])) {
    $footerVersionRaw = (string)$installedCore['core_build'];
  } elseif (is_array($installedCore) && !empty($installedCore['core_version'])) {
    $footerVersionRaw = (string)$installedCore['core_version'];
  }
}
if ($footerVersionRaw === '1.0.0' && file_exists(dirname(__DIR__, 3) . '/VERSION')) {
  $footerVersionRaw = trim((string)file_get_contents(dirname(__DIR__, 3) . '/VERSION'));
}
$footerVersion = htmlspecialchars($footerVersionRaw, ENT_QUOTES, 'UTF-8');
$footerUpdateBadgeTemplate = $footerT('update_available_badge', 'Update {version} is available');
?>
<footer class="crm-footer" aria-label="<?= htmlspecialchars($footerT('aria', 'System information'), ENT_QUOTES, 'UTF-8') ?>">
  <div class="crm-footer-inner">
    <div class="crm-footer-product">
      <strong><?= htmlspecialchars($t('app.name', 'TropaTT'), ENT_QUOTES, 'UTF-8') ?></strong>
      <span><?= htmlspecialchars($footerT('version', 'Version'), ENT_QUOTES, 'UTF-8') ?> <?= $footerVersion ?></span>
      <span>© <?= date('Y') ?></span>
    </div>
    <nav class="crm-footer-links" aria-label="<?= htmlspecialchars($footerT('links_aria', 'Footer links'), ENT_QUOTES, 'UTF-8') ?>">
      <a href="index.php?route=admin-updates" data-i18n="footer.updates_link"><?= htmlspecialchars($footerT('updates_link', 'Updates'), ENT_QUOTES, 'UTF-8') ?></a>
      <a href="https://github.com/Anton-Barinov/TropaTT" target="_blank" rel="noopener"><?= htmlspecialchars($footerT('github_link', 'GitHub'), ENT_QUOTES, 'UTF-8') ?></a>
      <a href="https://github.com/Anton-Barinov" target="_blank" rel="noopener"><?= htmlspecialchars($footerT('author_link', 'Developer'), ENT_QUOTES, 'UTF-8') ?></a>
      <span id="crmUpdateBadge" class="crm-footer-update-badge d-none"></span>
    </nav>
  </div>
</footer>

<script nonce="<?= $csp_nonce ?>">
(function () {
  try {
    if (document.body && document.body.getAttribute('data-page') === 'admin-updates') return;
    var badge = document.getElementById('crmUpdateBadge');
    if (!badge) return;
    var cached = sessionStorage.getItem('crm_update_check');
    if (cached) {
      try {
        var data = JSON.parse(cached);
        if (data && data.hasUpdate && data.latestVersion) {
          badge.textContent = <?= json_encode($footerUpdateBadgeTemplate, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>.replace('{version}', data.latestVersion);
          badge.classList.remove('d-none');
        }
      } catch (e) {}
      return;
    }
    // Use the current core update API. Keep this quiet: the footer badge is optional.
    var currentVersion = <?= json_encode($footerVersionRaw, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    // Derive the API entry point from the install (apiBaseUrl is exposed by
    // header.php from SCRIPT_NAME) so subdirectory installs poll their own
    // /<prefix>/api/index.php instead of the hardcoded domain-root path.
    var apiBase = window.CRM && window.CRM.config && window.CRM.config.apiBaseUrl
      ? String(window.CRM.config.apiBaseUrl)
      : '';
    if (!apiBase) {
      var wb = String((window.CRM && window.CRM.config && window.CRM.config.webBase) || '').trim().replace(/\/+$/, '').replace(/\/web$/, '');
      apiBase = (wb !== '' ? wb : '') + '/api/index.php';
    }
    // Use the shared API client for the protected probe. It serializes the
    // initial cookie-session hydration with every other page consumer and adds
    // the correct Bearer/CSRF headers on installations with any domain or
    // subdirectory. A direct XHR here used to race /auth/me and create a
    // needless 401 during the first page load.
    if (!window.CRM || !window.CRM.api || typeof window.CRM.api.request !== 'function') return;
    window.CRM.api.request('api/v1/core/updates/status', { timeoutMs: 5000 })
      .then(function (envelope) {
        var data = envelope && envelope.data || {};
        var installed = data.installed_core || {};
        var latestVersion = installed.core_build || installed.core_version;
        if (latestVersion && currentVersion && latestVersion !== currentVersion) {
          sessionStorage.setItem('crm_update_check', JSON.stringify({ hasUpdate: true, latestVersion: latestVersion }));
          badge.textContent = <?= json_encode($footerUpdateBadgeTemplate, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>.replace('{version}', latestVersion);
          badge.classList.remove('d-none');
        } else {
          sessionStorage.setItem('crm_update_check', JSON.stringify({ hasUpdate: false }));
        }
      })
      .catch(function () {});
  } catch (e) {}
})();
</script>

<div class="toast-container position-fixed top-0 end-0 p-3 crm-toast-container" aria-live="polite" aria-atomic="true">
  <div id="toastSuccess" class="toast" role="status" aria-live="polite" aria-atomic="true">
    <div class="d-flex"><div class="toast-body"></div><button type="button" class="btn-close me-2 m-auto" data-bs-dismiss="toast" aria-label="<?= htmlspecialchars($t('common.close_aria', 'Закрыть'), ENT_QUOTES, 'UTF-8') ?>"></button></div>
  </div>
</div>

<script nonce="<?= $csp_nonce ?>">
(function () {
  /* Responsive table cards reuse the server-rendered header text. This keeps
   * labels localized and prevents the mobile renderer from duplicating every
   * page's column names in CSS. */
  function labelResponsiveTables() {
    if (!document.body || window.innerWidth > 767) return;
    var page = document.body.getAttribute('data-page') || '';
    var pages = ['mentions', 'admin-jobs', 'admin-logs', 'admin-updates', 'admin-webhooks', 'admin-api-clients', 'time-analytics', 'admin-modules', 'admin-tags'];
    var tables = pages.indexOf(page) !== -1 ? document.querySelectorAll('.crm-table') : [];
    if (page === 'admin') tables = document.querySelectorAll('.crm-has-hscroll .crm-table');
    if (!tables.length) return;
    Array.prototype.forEach.call(tables, function (table) {
      var headers = Array.prototype.map.call(table.querySelectorAll('thead th'), function (th) {
        return String(th.textContent || '').replace(/\s+/g, ' ').trim();
      });
      table.querySelectorAll('tbody tr').forEach(function (row) {
        row.querySelectorAll('td').forEach(function (cell, index) {
          if (!cell.hasAttribute('data-label') && !cell.hasAttribute('colspan')) {
            cell.setAttribute('data-label', headers[index] || '');
          }
        });
      });
    });
  }
  labelResponsiveTables();
  window.addEventListener('resize', labelResponsiveTables, { passive: true });
  document.addEventListener('crm:table-rendered', labelResponsiveTables);
})();
</script>

<div class="modal fade" id="crmConfirmModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-sm">
    <div class="modal-content">
      <div class="modal-header border-0 pb-0">
        <h5 class="modal-title" id="crmConfirmTitle" data-i18n="common.confirm_title"><?= htmlspecialchars($t('common.confirm_title', 'Подтвердите действие'), ENT_QUOTES, 'UTF-8') ?></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= htmlspecialchars($t('common.close_aria', 'Закрыть'), ENT_QUOTES, 'UTF-8') ?>" data-i18n-aria-label="common.close_aria"></button>
      </div>
      <div class="modal-body" id="crmConfirmBody">
        <p data-i18n="common.confirm_body"><?= htmlspecialchars($t('common.confirm_body', 'Вы уверены?'), ENT_QUOTES, 'UTF-8') ?></p>
      </div>
      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn crm-btn-secondary" data-bs-dismiss="modal" data-i18n="common.cancel_btn"><?= htmlspecialchars($t('common.cancel_btn', 'Отмена'), ENT_QUOTES, 'UTF-8') ?></button>
        <button type="button" class="btn crm-btn-danger-soft" id="crmConfirmActionBtn" data-i18n="common.confirm_btn"><?= htmlspecialchars($t('common.confirm_btn', 'Подтвердить'), ENT_QUOTES, 'UTF-8') ?></button>
      </div>
    </div>
  </div>
</div>
</body>
</html>
