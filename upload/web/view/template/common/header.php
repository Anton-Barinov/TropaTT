<?php
declare(strict_types=1);
$currentLocale = strtolower((string)($locale ?? 'ru-ru'));
$htmlLang = str_contains($currentLocale, '-') ? explode('-', $currentLocale, 2)[0] : $currentLocale;
$direction = strtolower((string)($direction ?? (\Web\System\I18n\I18n::resolveDirection($currentLocale))));
$isRtl = $direction === 'rtl';
$assetsVersion = trim((string)getenv('CRM_WEB_ASSETS_VERSION'));
$vapidPublicKey = trim((string)getenv('NOTIFICATIONS_PUSH_VAPID_PUBLIC_KEY'));
$realtimeTransport = strtolower(trim((string)getenv('CRM_REALTIME_TRANSPORT')));
// Long-lived SSE connections occupy a PHP-FPM worker. Polling is the safe default
// for ordinary shared hosting; SSE can be enabled explicitly on dedicated hosting.
if ($realtimeTransport !== 'sse') {
  $realtimeTransport = 'poll';
}
if ($assetsVersion === '') {
  $deployHashFile = dirname(__DIR__, 3) . '/DEPLOY_HASH';
  if (is_file($deployHashFile)) {
    $assetsVersion = trim((string)file_get_contents($deployHashFile));
  }
}

// Module updates don't change the core DEPLOY_HASH or core asset mtimes. The
// browser caches these scripts as immutable, so include the manifest content
// for each module whose assets are rendered on this page in the cache key.
$moduleAssetNames = [];
foreach ([
  $module_css_files ?? [],
  $module_js_files ?? [],
  array_values($module_css_routes ?? []),
  array_values($module_js_routes ?? []),
] as $moduleAssetList) {
  if (!is_array($moduleAssetList)) {
    continue;
  }
  foreach ($moduleAssetList as $moduleAssetPath) {
    if (!is_string($moduleAssetPath) || !str_starts_with($moduleAssetPath, 'modules/')) {
      continue;
    }
    $moduleParts = explode('/', substr($moduleAssetPath, strlen('modules/')), 2);
    $moduleName = $moduleParts[0] ?? '';
    if (preg_match('/^[A-Za-z0-9._-]+$/D', $moduleName) === 1) {
      $moduleAssetNames[$moduleName] = true;
    }
  }
}
$moduleManifestHashes = [];
$moduleRoot = dirname(__DIR__, 4) . '/modules';
foreach (array_keys($moduleAssetNames) as $moduleName) {
  $manifestPath = $moduleRoot . '/' . $moduleName . '/manifest.json';
  if (is_file($manifestPath)) {
    $manifestHash = @hash_file('sha256', $manifestPath);
    if (is_string($manifestHash)) {
      $moduleManifestHashes[] = $moduleName . ':' . $manifestHash;
    }
  }
}
sort($moduleManifestHashes, SORT_STRING);
$moduleAssetsVersion = $moduleManifestHashes !== []
  ? substr(hash('sha256', implode('|', $moduleManifestHashes)), 0, 16)
  : '';

// Always fold the newest asset mtime into the version. Assets are served with
// 'Cache-Control: immutable' (see web/.htaccess), so the query string is the
// ONLY thing that busts the browser cache. DEPLOY_HASH is regenerated only by
// deploy.sh, but updates applied through the in-CRM updater (update center) never
// touch it — without the mtime suffix browsers would keep serving the old JS/CSS
// for up to a year after an update.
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
if ($assetsVersion !== '') {
  $assetsVersion .= $assetsVersionMtime > 0 ? '-' . (string)$assetsVersionMtime : '';
  $assetsVersion .= $moduleAssetsVersion !== '' ? '-m' . $moduleAssetsVersion : '';
} else {
  $assetsVersion = $assetsVersionMtime > 0 ? (string)$assetsVersionMtime : '20260505-1';
  $assetsVersion .= $moduleAssetsVersion !== '' ? '-m' . $moduleAssetsVersion : '';
}
// URL directory of the web app, e.g. '/web/' when the CRM sits at the domain
// root or '/crm/web/' when it is installed in a subdirectory. The PWA client
// (pwa.js / notifications-push.js) derives the service worker URL and scope
// from this, so every install — on any domain or sub-path — gets its own
// correctly-scoped PWA without hardcoding '/web/'.
$webBase = '/';
$webScriptName = (string)($_SERVER['SCRIPT_NAME'] ?? '');
if ($webScriptName !== '') {
  $webBaseDir = rtrim(str_replace('index.php', '', $webScriptName), '/');
  $webBase = ($webBaseDir !== '' ? $webBaseDir : '') . '/';
}
// URL base of the install root that holds modules/. Modules live one
// directory above the web app, so the base is '/' at the domain root and
// '/crm/' in a subdirectory install — the same sibling relationship the API
// entry point has with the web app. Module asset paths already start with
// 'modules/', so prepending this base yields '/modules/...' or
// '/crm/modules/...'. Deriving it from SCRIPT_NAME keeps every install
// (domain root or any sub-path) pointing at its own modules/ directory
// instead of hardcoding '/modules/' (which silently breaks subdirectory
// installs).
$modulesBase = '/';
if (isset($webBaseDir) && $webBaseDir !== '') {
  $modulesBase = rtrim(dirname($webBaseDir), '/') . '/';
}
// URL of the API entry point relative to the site root. The API lives one
// directory above the web app ('/api/index.php' at the domain root,
// '/crm/api/index.php' in a subdirectory install). Exposed to the JS client
// (window.CRM.config.apiBaseUrl) so every install talks to ITS OWN API —
// without this a subdirectory copy would silently call the domain-root
// install's /api/index.php instead of its own.
$apiBase = '/api/index.php';
if ($webScriptName !== '') {
  $apiBaseDir = rtrim(dirname($webScriptName), '/');
  $apiBase = rtrim(dirname($apiBaseDir), '/') . '/api/index.php';
}
$jsOverridesPath = dirname(__DIR__, 3) . '/language/js_overrides.php';
if (is_file($jsOverridesPath)) {
  // Isolate the include scope: a bare require would let internal variables of
  // the data file (e.g. a $locale foreach key) leak into the shared template
  // scope and overwrite $locale — the active page locale — with the file's
  // last loop key (zh-cn). Requiring inside a closure keeps them contained.
  $jsOverrides = (static function (string $overridesFile) {
      return require $overridesFile;
  })($jsOverridesPath);
  if (is_array($jsOverrides)) {
    $fallbackLocale = str_starts_with($currentLocale, 'ru-') ? 'ru-ru' : 'en-gb';
    if (is_array($jsOverrides[$fallbackLocale] ?? null)) {
      $lang_messages = array_replace_recursive(is_array($lang_messages ?? null) ? $lang_messages : [], $jsOverrides[$fallbackLocale]);
    }
    if ($currentLocale !== 'ru-ru' && is_array($jsOverrides[$currentLocale] ?? null)) {
      $lang_messages = array_replace_recursive($lang_messages, $jsOverrides[$currentLocale]);
    }
  }
}
// Marketplace language packs ship their late fixes in a supplemental
// dictionary. The js_overrides merge above is a legacy layer applied at the
// template stage (it also delivers integration/migration namespaces the
// client payload filter drops), so without re-applying the pack layer here
// the en-gb fallback values from js_overrides would overwrite pack
// translations - e.g. common.cancel_btn - as soon as i18n.js applies
// data-i18n labels. This mirrors the web I18n loader order: js overrides
// first, pack supplemental last.
if (preg_match('/^[a-z]{2,3}(-[a-z0-9]{2,4})?$/', $currentLocale)) {
  $packSupplementalPath = dirname(__DIR__, 3) . '/language/supplemental/packs/' . $currentLocale . '.php';
  if (is_file($packSupplementalPath)) {
    $packSupplemental = (static function (string $packFile) {
        return require $packFile;
    })($packSupplementalPath);
    if (is_array($packSupplemental)) {
      $lang_messages = array_replace_recursive(is_array($lang_messages ?? null) ? $lang_messages : [], $packSupplemental);
    }
  }
}
?><!doctype html>
<html lang="<?= htmlspecialchars($htmlLang, ENT_QUOTES, 'UTF-8') ?>" dir="<?= htmlspecialchars($direction, ENT_QUOTES, 'UTF-8') ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= htmlspecialchars((string)($title ?? (($t ?? static fn($k, $d = '') => $d)('app.default_title', 'CRM'))), ENT_QUOTES, 'UTF-8') ?></title>
  <script nonce="<?= $csp_nonce ?>">
    (function () {
      var key = 'crm_sidebar_collapsed=';
      var parts = String(document.cookie || '').split(';');
      for (var i = 0; i < parts.length; i += 1) {
        var piece = String(parts[i] || '').trim();
        if (piece.indexOf(key) === 0 && piece.slice(key.length) === '1') {
          document.documentElement.classList.add('crm-sidebar-collapsed');
          break;
        }
      }
    })();
  </script>
  <script nonce="<?= $csp_nonce ?>">
    (function () {
      // Apply the user's saved theme before CSS paints to avoid a flash.
      // The canonical per-user value lives in profile preferences and is
      // mirrored into localStorage (crm_theme) by window.CRM.theme.
      var theme = 'light';
      var themePalette = '';
      try {
        var stored = localStorage.getItem('crm_theme');
        var paletteBase = { graphite: 'dark', indigo: 'dark', cobalt: 'light', azure: 'light', coral: 'light', emerald: 'light', evangelion: 'dark', evangelion_red: 'dark' };
        if (stored === 'dark' || stored === 'contrast' || stored === 'sepia' || stored === 'light') {
          theme = stored;
        } else if (paletteBase[stored]) {
          theme = paletteBase[stored];
          themePalette = stored;
        }
      } catch (e) {}
      document.documentElement.setAttribute('data-theme', theme);
      if (themePalette !== '') {
        document.documentElement.setAttribute('data-theme-palette', themePalette);
      }
    })();
  </script>
<?php if (!empty($brand_logo_url)): ?>
  <link rel="icon" type="<?= htmlspecialchars((string)($brand_logo_mime ?? 'image/png'), ENT_QUOTES, 'UTF-8') ?>" href="<?= htmlspecialchars((string)$brand_logo_url, ENT_QUOTES, 'UTF-8') ?>">
  <link rel="apple-touch-icon" href="<?= htmlspecialchars((string)$brand_logo_url, ENT_QUOTES, 'UTF-8') ?>">
<?php else: ?>
  <link rel="icon" type="image/x-icon" href="assets/favicon.ico">
  <link rel="icon" type="image/png" sizes="192x192" href="assets/icons/icon-192.png">
  <link rel="apple-touch-icon" href="assets/apple-touch-icon.png">
<?php endif; ?>
  <!-- PWA: manifest (localized per user locale, relative URLs keep this hosting-agnostic) + install meta -->
  <link rel="manifest" href="manifest.php">
  <meta name="theme-color" content="#0f8f72">
  <meta name="mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="default">
<?php if ($isRtl): ?>
  <link rel="stylesheet" href="assets/css/bootstrap.rtl.min.css?v=<?= urlencode($assetsVersion) ?>">
<?php else: ?>
  <link rel="stylesheet" href="assets/css/bootstrap.min.css?v=<?= urlencode($assetsVersion) ?>">
<?php endif; ?>
  <link rel="stylesheet" href="assets/vendor/fontawesome/css/all.min.css?v=<?= urlencode($assetsVersion) ?>">
  <link rel="stylesheet" href="assets/css/tokens.css?v=<?= urlencode($assetsVersion) ?>">
  <link rel="stylesheet" href="assets/css/layout.css?v=<?= urlencode($assetsVersion) ?>">
  <link rel="stylesheet" href="assets/css/components.css?v=<?= urlencode($assetsVersion) ?>">
  <link rel="stylesheet" href="assets/css/pages.css?v=<?= urlencode($assetsVersion) ?>">
<?php if (trim((string)($route ?? ($_GET['route'] ?? '')), '/') === 'specs'): ?>
  <link rel="stylesheet" href="assets/css/specs.css?v=<?= urlencode($assetsVersion) ?>">
<?php endif; ?>
<?php if (trim((string)($route ?? ($_GET['route'] ?? '')), '/') === 'agent-experience'): ?>
  <link rel="stylesheet" href="assets/css/agent-experience.css?v=<?= urlencode($assetsVersion) ?>">
<?php endif; ?>
<?php if (trim((string)($route ?? ($_GET['route'] ?? '')), '/') === 'admin-agent-playbooks'): ?>
  <link rel="stylesheet" href="assets/css/agent-playbooks.css?v=<?= urlencode($assetsVersion) ?>">
<?php endif; ?>
<?php if (trim((string)($route ?? ($_GET['route'] ?? '')), '/') === 'admin-agent-observability'): ?>
  <link rel="stylesheet" href="assets/css/agent-observability.css?v=<?= urlencode($assetsVersion) ?>">
<?php endif; ?>
<?php if (trim((string)($route ?? ($_GET['route'] ?? '')), '/') === 'project-lessons'): ?>
  <link rel="stylesheet" href="assets/css/project-lessons.css?v=<?= urlencode($assetsVersion) ?>">
<?php endif; ?>
  <link rel="stylesheet" href="assets/css/animations.css?v=<?= urlencode($assetsVersion) ?>">
  <link rel="stylesheet" href="assets/css/responsive.css?v=<?= urlencode($assetsVersion) ?>">
  <link rel="stylesheet" href="assets/css/ui.css?v=<?= urlencode($assetsVersion) ?>">
  <link rel="stylesheet" href="assets/css/visual-editor.css?v=<?= urlencode($assetsVersion) ?>">
  <link rel="stylesheet" href="assets/css/themes.css?v=<?= urlencode($assetsVersion) ?>">
<?php if (!empty($brand_logo_url)): ?>
  <?php // Owner-uploaded logo: swap the default sidebar/login mark via the CSS
        // custom property consumed by .crm-brand-mark. The nonce keeps it inside
        // the style-src allowlist (style-src has no 'unsafe-inline'). ?>
  <style nonce="<?= $csp_nonce ?>">:root{--crm-brand-image:url(<?= json_encode($brand_logo_url, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>)}</style>
<?php endif; ?>
<?php if ($isRtl): ?>
  <link rel="stylesheet" href="assets/css/rtl.css?v=<?= urlencode($assetsVersion) ?>">
<?php endif; ?>
  <?php
  $moduleAssetVersion = static function (string $relPath) use ($assetsVersion): string {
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
  <?php foreach (($module_css_files ?? []) as $cssFile): ?>
  <link rel="stylesheet" href="module-asset.php?f=<?= urlencode((string)$cssFile) ?>&amp;v=<?= urlencode($moduleAssetVersion((string)$cssFile)) ?>">
  <?php endforeach; ?>
  <?php
  $headerCurrentRoute = trim((string)($route ?? ($_GET['route'] ?? '')), '/');
  $moduleCssRouteFile = (isset($module_css_routes) && is_array($module_css_routes) && isset($module_css_routes[$headerCurrentRoute]))
      ? (string)$module_css_routes[$headerCurrentRoute]
      : '';
  ?>
  <?php if ($moduleCssRouteFile !== ''): ?>
  <link rel="stylesheet" href="module-asset.php?f=<?= urlencode($moduleCssRouteFile) ?>&amp;v=<?= urlencode($moduleAssetVersion($moduleCssRouteFile)) ?>">
  <?php endif; ?>
  <script nonce="<?= $csp_nonce ?>">
    window.CRM = window.CRM || {};
    window.CRM.locale = <?= json_encode($currentLocale, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    window.CRM.direction = <?= json_encode($direction, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    window.CRM.isRtl = <?= $isRtl ? 'true' : 'false' ?>;
    window.CRM.messages = <?= json_encode($lang_messages ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    window.CRM.i18n = window.CRM.i18n || (function () {
      function getByPath(obj, key) {
        var value = obj;
        var parts = String(key || '').split('.');
        for (var i = 0; i < parts.length; i += 1) {
          if (!value || typeof value !== 'object' || !Object.prototype.hasOwnProperty.call(value, parts[i])) {
            return undefined;
          }
          value = value[parts[i]];
        }
        return value;
      }
      function t(key, fallback) {
        var value = getByPath(window.CRM.messages || {}, key);
        if (typeof value === 'string') return value;
        if (typeof fallback === 'string' && fallback !== '') return fallback;
        return String(key || '');
      }
      function applyToDom() {}
      function init() {}
      return { t: t, applyToDom: applyToDom, init: init };
    })();
    window.CRM.config = window.CRM.config || {};
    window.CRM.config.cspNonce = <?= json_encode((string)($csp_nonce ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    window.CRM.config.assetsVersion = <?= json_encode($assetsVersion, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    window.CRM.config.pushVapidPublicKey = <?= json_encode($vapidPublicKey, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    window.CRM.config.realtimeTransport = <?= json_encode($realtimeTransport, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    window.CRM.config.webBase = <?= json_encode($webBase, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    window.CRM.config.apiBaseUrl = <?= json_encode($apiBase, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    window.CRM.config.authCookieName = <?= json_encode(trim((string)(getenv('CRM_API_SESSION_COOKIE') ?: 'crm_api_session')), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    window.CRM.config.csrfCookieName = <?= json_encode(trim((string)(getenv('CRM_CSRF_COOKIE') ?: 'crm_csrf_token')), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    window.CRM.config.brandName = <?= json_encode((string)($brand_name ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    window.CRM.config.brandLogoUrl = <?= json_encode((string)($brand_logo_url ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
  </script>
</head>
