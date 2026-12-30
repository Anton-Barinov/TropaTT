<?php
declare(strict_types=1);

namespace Web\System\Core;

use Web\System\I18n\I18n;

abstract class Controller
{
    /**
     * Translation namespaces used by the shared client-side scripts.
     *
     * Page templates are already rendered in the selected locale, so sending the
     * complete server dictionary to every browser only duplicates static text.
     * Keep the dynamic UI namespaces available while retaining server-rendered
     * text as the fallback for page-specific markup.
     *
     * @var array<int, string>
     */
    private const CLIENT_MESSAGE_NAMESPACES = [
        'js',
        'nav',
        'topbar',
        'priority',
        'page',
        'common',
        'richtext',
        'dashboard',
        'tasks',
        'task_detail',
        'time_analytics',
        'notifications',
        'footer',
        'admin_estimates',
        'project_modules',
        'cycles',
        'intake',
        'task_activity',
        'visual_editor',
        'chat',
        // External Users has dynamic invite/revoke and accept-page messages.
        // Keep these namespaces in the client payload; otherwise tp()/t() falls
        // back to English even when the server-rendered page is localized.
        'external_users',
        'external_accept',
        // contacts portal: invite/revoke/manage-project tooltips and confirmations
        'contacts',
        // admin_users: copy button labels in portal invite modal
        'admin_users',
        // admin_roles: finance permission group + per-permission hints (TZ 8.8)
        'admin_roles',
        // admin_logs: tab labels, filters, event names and drawer texts are
        // rendered client-side via tp() (tabbed log page)
        'admin_logs',
        // Client-side UI namespaces for dynamic pages and interactive views
        'kanban',
        'project_detail',
        'projects',
        'my_day',
        'my_week',
        'calendar',
        'gantt',
        'counterparties',
        'counterparty_detail',
        'clients',
        'client_detail',
        'client_cabinet',
        'companies',
        'departments',
        'teams',
        'organization',
        'organizations',
        'knowledge',
        'specs',
        'agent_experience',
        'project_lessons',
        'agent_playbooks',
        'agent_observability',
        'docs',
        'recurring',
        'recycle_bin',
        'approval',
        'approvals',
        'dependency',
        'sla',
        'tag',
        'template',
        'webhook',
        'workflow',
        'custom_field',
        'admin',
        'admin_ai',
        'admin_jobs',
        'admin_settings',
        'admin_api_clients',
        'admin_calendar',
        'admin_custom_fields',
        'admin_knowledge',
        'admin_module_detail',
        'admin_modules',
        'admin_modules_install',
        'admin_priorities',
        'admin_sla',
        'admin_statuses',
        'admin_tags',
        'admin_templates',
        'admin_webhooks',
        'admin_workflow',
        'admin_languages',
        'analytics',
        'my_earnings',
        'ideas',
        'global_search',
        'mentions',
        'profile',
        'task_estimates',
        'rate_cards',
        // Auth/session pages: login and password-reset forms translate client-side
        'app',
        'login',
        'password_reset_request',
        'password_reset_confirm',
        'invitation_accept',
        'oauth',
        'not_found',
    ];

    /** @var array<int, string>|null */
    private static ?array $moduleCssFiles = null;

    /** @var array<int, string>|null */
    private static ?array $moduleJsFiles = null;

    /** @var array<string, string>|null */
    private static ?array $moduleCssRoutes = null;

    /** @var array<string, string>|null */
    private static ?array $moduleJsRoutes = null;

    /** @var \Web\System\Hook\HookManager|null */
    private static ?\Web\System\Hook\HookManager $webHookManager = null;

    public function __construct(protected readonly string $baseDir)
    {
    }

    /**
     * @param array<int, string> $cssFiles
     * @param array<int, string> $jsFiles
     * @param array<string, string> $cssRoutes
     * @param array<string, string> $jsRoutes
     */
    public static function setModuleAssets(array $cssFiles, array $jsFiles, array $cssRoutes = [], array $jsRoutes = []): void
    {
        self::$moduleCssFiles = $cssFiles;
        self::$moduleJsFiles = $jsFiles;
        self::$moduleCssRoutes = $cssRoutes;
        self::$moduleJsRoutes = $jsRoutes;
    }

    public static function setWebHookManager(\Web\System\Hook\HookManager $hm): void
    {
        self::$webHookManager = $hm;
    }

    public static function resetModuleAssets(): void
    {
        self::$moduleCssFiles = null;
        self::$moduleJsFiles = null;
        self::$moduleCssRoutes = null;
        self::$moduleJsRoutes = null;
    }

    /** @param array<string, mixed> $data */
    protected function render(string $template, array $data = [], int $statusCode = 200): void
    {
        http_response_code($statusCode);

        $normalizedTemplate = str_replace('\\', '/', $template);
        $isAbsoluteTemplate = str_starts_with($template, '/')
            || (bool)preg_match('/^[A-Za-z]:[\\\\\/]/', $template)
            || str_starts_with($template, '\\\\');
        if ($isAbsoluteTemplate || str_contains($normalizedTemplate, 'modules/')) {
            $viewFile = $template;
        } else {
            $viewFile = $this->baseDir . '/view/template/' . $template . '.php';
        }

        $realViewFile = realpath($viewFile);
        $webTemplatesDir = realpath($this->baseDir . '/view/template');
        $modulesDir = realpath(dirname($this->baseDir) . '/modules');
        $fixtureModulesDir = realpath(dirname($this->baseDir) . '/api/tests/fixtures/modules');

        $isAllowed = false;
        if ($realViewFile !== false && str_ends_with($realViewFile, '.php')) {
            if ($webTemplatesDir !== false && str_starts_with($realViewFile, $webTemplatesDir . DIRECTORY_SEPARATOR)) {
                $isAllowed = true;
            } elseif ($modulesDir !== false && str_starts_with($realViewFile, $modulesDir . DIRECTORY_SEPARATOR)) {
                $isAllowed = true;
            } elseif ($fixtureModulesDir !== false && str_starts_with($realViewFile, $fixtureModulesDir . DIRECTORY_SEPARATOR)) {
                $isAllowed = true;
            }
        }

        if (!$isAllowed || !is_file($realViewFile)) {
            error_log('[Web\\Controller::render] Template not found or denied: ' . $template);
            http_response_code(500);
            echo 'Template not found';
            return;
        }
        $viewFile = $realViewFile;
        $i18n = I18n::fromRequest($this->baseDir);

        $data['route'] = $data['route'] ?? '';
        $routeKey = str_replace('-', '_', (string)$data['route']);
        $data['base_path'] = $data['base_path'] ?? rtrim(str_replace('index.php', '', str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '/index.php'))), '/');
        $data['locale'] = $data['locale'] ?? $i18n->locale();
        $data['direction'] = $data['direction'] ?? $i18n->direction();
        $data['i18n'] = $i18n;
        $data['module_css_files'] = self::$moduleCssFiles ?? [];
        $data['module_js_files'] = self::$moduleJsFiles ?? [];
        $data['module_css_routes'] = self::$moduleCssRoutes ?? [];
        $data['module_js_routes'] = self::$moduleJsRoutes ?? [];
        // SEC-004: Expose the per-request CSP nonce (set by web/index.php) so
        // templates can attach it to inline <script nonce="..."> and
        // <style nonce="..."> tags. Empty string when no nonce is in scope
        // (e.g., when Controller is rendered outside the web bootstrap, such
        // as a CLI test or cron context).
        $data['csp_nonce'] = (string)($GLOBALS['crm_csp_nonce'] ?? '');
        // Client-portal (external guest) flag, set by web/index.php. Templates use
        // it to skip internal-only page sections; see $externalAllowedRoutes there.
        $data['is_external_user'] = (bool)($GLOBALS['crm_is_external_user'] ?? false);
        // External guest role: 'observer' (read-only client) or 'executor'
        // (freelancer — may log worklogs/upload files). Empty for internal users.
        $data['external_role'] = (string)($GLOBALS['crm_external_role'] ?? '');

        if (self::$webHookManager !== null) {
            $moduleNames = [];
            foreach (self::$moduleCssFiles ?? [] as $css) {
                if (preg_match('#^modules/([a-z0-9]+\.[a-z0-9\-]+)/#', $css, $m)) {
                    $moduleNames[$m[1]] = true;
                }
            }
            foreach (self::$moduleCssRoutes ?? [] as $css) {
                if (preg_match('#^modules/([a-z0-9]+\.[a-z0-9\-]+)/#', $css, $m)) {
                    $moduleNames[$m[1]] = true;
                }
            }
            foreach (self::$moduleJsRoutes ?? [] as $js) {
                if (preg_match('#^modules/([a-z0-9]+\.[a-z0-9\-]+)/#', $js, $m)) {
                    $moduleNames[$m[1]] = true;
                }
            }
            foreach ($moduleNames as $modName => $_) {
                $parts = explode('.', $modName, 2);
                if (count($parts) === 2) {
                    $i18n->loadModuleTranslations($parts[0], $parts[1]);
                }
            }
        }

        $titleKey = str_starts_with($routeKey, 'module_') ? substr($routeKey, 7) : $routeKey;
        $titleTranslationKey = $titleKey . '.title';
        $routeTitle = $titleKey !== '' ? $i18n->t($titleTranslationKey, '') : '';
        // I18n::t() returns the key itself when a translation is missing and
        // the default is empty. Never expose that implementation fallback in
        // the document title; keep the controller-provided title instead.
        if ($routeTitle === $titleTranslationKey) {
            $routeTitle = '';
        }
        if (isset($data['custom_title']) && is_string($data['custom_title']) && trim($data['custom_title']) !== '') {
            $data['title'] = trim($data['custom_title']);
        } else {
            $data['title'] = $routeTitle !== '' ? $routeTitle : ($data['title'] ?? $i18n->t('app.default_title', 'CRM'));
        }
        $data['lang_messages'] = $this->clientMessages($i18n->all());
        $t = static fn(string $key, string $default = ''): string => $i18n->t($key, $default);

        // render.before runs before template variables are materialized, so a
        // hook can add or change data that the extraction below then exposes.
        if (self::$webHookManager !== null) {
            $hookContext = ['template' => $template, 'data' => &$data];
            self::$webHookManager->dispatch('render.before', $hookContext);
            $data = $hookContext['data'] ?? $data;
        }

        // Owner-configured branding (settings: branding.name / branding.logo).
        // The name overrides app.name for every server-rendered template AND the
        // client dictionary, so sidebar, footer and login all show one product
        // name without editing the ~70 templates that print $t('app.name').
        // Applied after render.before so a module hook sees the final values.
        $branding = Branding::get($this->baseDir);
        $brandName = $branding->name();
        $data['brand_name'] = $brandName;
        $data['brand_logo_url'] = $branding->logoUrl((string)($data['base_path'] ?? ''));
        $data['brand_logo_mime'] = $branding->logoMimeType();
        if ($brandName !== '') {
            $t = static function (string $key, string $default = '') use ($i18n, $brandName): string {
                if ($key === 'app.name' || $key === 'app.default_title') {
                    return $brandName;
                }
                $val = $i18n->t($key, $default);
                if (str_contains($val, 'TropaTT')) {
                    return str_replace('TropaTT', $brandName, $val);
                }
                return $val;
            };
            if (isset($data['title']) && is_string($data['title'])) {
                if (str_contains($data['title'], 'TropaTT')) {
                    $data['title'] = str_replace('TropaTT', $brandName, $data['title']);
                } elseif ($data['title'] === 'CRM' || $data['title'] === '') {
                    $data['title'] = $brandName;
                }
            }
            if (isset($data['lang_messages']) && is_array($data['lang_messages'])) {
                array_walk_recursive($data['lang_messages'], static function (mixed &$value) use ($brandName): void {
                    if (is_string($value) && str_contains($value, 'TropaTT')) {
                        $value = str_replace('TropaTT', $brandName, $value);
                    }
                });
                if (isset($data['lang_messages']['app']) && is_array($data['lang_messages']['app'])) {
                    $data['lang_messages']['app']['name'] = $brandName;
                    $data['lang_messages']['app']['default_title'] = $brandName;
                }
            }
        }

        // SEC: Replace extract() with explicit variable creation to prevent variable injection.
        // Preserve EXTR_SKIP semantics: do not overwrite existing locals or superglobals.
        $reservedSkip = ['_GET', '_POST', '_REQUEST', '_SERVER', '_SESSION', '_COOKIE', '_FILES', '_ENV', 'GLOBALS',
            'data', 'template', 'viewFile', 'i18n', 't', 'routeKey', 'routeTitle', 'statusCode', 'baseDir',
            'hookContext', 'this'];
        foreach ($data as $key => $value) {
            if (!is_string($key) || in_array($key, $reservedSkip, true)) {
                continue;
            }
            if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $key)) {
                continue;
            }
            if (isset(${$key})) {
                continue; // EXTR_SKIP behavior — keep existing local
            }
            ${$key} = $value;
        }

        // Buffer the rendered page so render.after hooks can append or replace
        // HTML (the hook receives the full document by reference).
        ob_start();
        require $this->baseDir . '/view/template/common/header.php';
        require_once $this->baseDir . '/view/template/common/page_head.php';
        require_once $this->baseDir . '/view/template/common/module_position.php';
        require $viewFile;
        require $this->baseDir . '/view/template/common/footer.php';
        $html = (string)ob_get_clean();

        if (self::$webHookManager !== null) {
            $hookContext = ['template' => $template, 'html' => $html];
            self::$webHookManager->dispatch('render.after', $hookContext);
            $html = (string)($hookContext['html'] ?? $html);
        }

        echo $html;
    }

    /** @param array<string, mixed> $messages
     *  @return array<string, mixed>
     */
    private function clientMessages(array $messages): array
    {
        $selected = [];
        foreach (self::CLIENT_MESSAGE_NAMESPACES as $namespace) {
            if (array_key_exists($namespace, $messages)) {
                $selected[$namespace] = $messages[$namespace];
            }
        }

        // Module translations use their own top-level namespace (e.g. "module_handover").
        // Include every loaded module namespace so the client-side applyToDom() can
        // resolve data-i18n keys that were server-rendered into the page HTML.
        foreach ($messages as $key => $value) {
            if (str_starts_with($key, 'module_') && is_array($value)) {
                $selected[$key] = $value;
            }
        }

        return $selected;
    }
}
