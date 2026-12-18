<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * Public RBAC contract check (no database required).
 *
 * Verifies that every REST route points to an existing controller action and
 * declares either required_permissions or an explicit authz_note, and that MCP
 * permission/toolset/mega-action registries are fail-closed and in sync.
 */

use Api\Controller\Mcp\McpController;
use Api\System\Library\Container;
use Api\System\Library\Support\Autoloader;

require_once __DIR__ . '/../system/library/support/Autoloader.php';

$apiRoot = dirname(__DIR__);
(new Autoloader($apiRoot))->register();

$failures = [];
$check = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures[] = $message;
    }
};

try {
    $routes = require $apiRoot . '/config/routes.php';
    $check(is_array($routes) && $routes !== [], 'routes.php must return a non-empty array');
    $routeCount = 0;
    foreach ($routes as $index => $route) {
        $methods = $route['methods'] ?? [];
        $pattern = (string)($route['pattern'] ?? '');
        $controller = (string)($route['controller'] ?? '');
        $action = (string)($route['action'] ?? '');
        $auth = (bool)($route['auth'] ?? true);
        $label = $pattern !== '' ? $pattern : ('#' . $index);
        $check(is_array($methods) && $methods !== [], 'route has no HTTP methods: ' . $label);
        $check(str_starts_with($pattern, '/'), 'route pattern must start with /: ' . $label);
        $check($controller !== '' && class_exists($controller), 'route controller class does not exist: ' . $label . ' -> ' . $controller);
        if ($controller !== '' && class_exists($controller) && $action !== '') {
            $check(method_exists($controller, $action), 'route action does not exist: ' . $label . ' -> ' . $controller . '::' . $action);
        }
        if ($auth) {
            $permissions = $route['required_permissions'] ?? [];
            $note = trim((string)($route['authz_note'] ?? ''));
            $hasPermissions = is_array($permissions) && $permissions !== [];
            if ($hasPermissions) {
                foreach ($permissions as $permission) {
                    $check(is_string($permission) && trim($permission) !== '', 'route permission must be a non-empty code: ' . $label);
                }
            }
            $check($hasPermissions || $note !== '', 'authenticated route has neither required_permissions nor authz_note: ' . $label);
        } else {
            $check(trim((string)($route['authz_note'] ?? '')) !== '', 'public route must document why it is intentionally public: ' . $label);
        }
        $routeCount++;
    }

    $mcpPermissions = require $apiRoot . '/config/mcp_permissions.php';
    $controller = new McpController(new Container());
    $definitions = (new ReflectionMethod($controller, 'toolDefinitions'))->invoke($controller);
    $schemas = [];
    foreach ($definitions as $definition) {
        $name = (string)($definition['name'] ?? '');
        if ($name !== '') {
            $schemas[$name] = $definition;
        }
    }
    $missingDefinitions = array_values(array_diff(array_keys($mcpPermissions), array_keys($schemas)));
    $missingPermissions = array_values(array_diff(array_keys($schemas), array_keys($mcpPermissions)));
    foreach ($missingDefinitions as $name) {
        $failures[] = 'MCP permission registry lists tool without schema: ' . $name;
    }
    foreach ($missingPermissions as $name) {
        $failures[] = 'MCP tool has no fail-closed permission entry: ' . $name;
    }
    foreach ($mcpPermissions as $name => $entry) {
        $mode = (string)($entry['mode'] ?? '');
        $check(in_array($mode, ['all', 'any', 'self'], true), 'invalid MCP permission mode for ' . $name);
        $permissions = $entry['permissions'] ?? [];
        $check(is_array($permissions), 'invalid MCP permission list for ' . $name);
        if (in_array($mode, ['all', 'any'], true)) {
            $check(is_array($permissions) && $permissions !== [], 'MCP tool with empty permissions must fail closed: ' . $name);
        }
        foreach ((array)$permissions as $permission) {
            $check(is_string($permission) && trim($permission) !== '', 'empty MCP permission code for ' . $name);
        }
    }

    $toolsets = require $apiRoot . '/config/mcp_toolsets.php';
    foreach ($toolsets as $toolset => $definition) {
        $tools = (array)($definition['tools'] ?? []);
        $check($tools !== [], 'MCP toolset must not be empty: ' . $toolset);
        foreach ($tools as $tool) {
            $check(isset($mcpPermissions[$tool]), 'MCP toolset ' . $toolset . ' references unknown tool: ' . $tool);
        }
    }

    $megaPermissions = require $apiRoot . '/config/mcp_mega_action_permissions.php';
    foreach ($megaPermissions as $tool => $actions) {
        $check(isset($schemas[$tool]), 'mega permission registry references unknown mega-tool: ' . $tool);
        $enum = $schemas[$tool]['inputSchema']['properties']['action']['enum'] ?? [];
        $enum = is_array($enum) ? array_values($enum) : [];
        $duplicates = array_keys(array_filter(array_count_values($enum), static fn(int $n): bool => $n > 1));
        $check($duplicates === [], 'mega-tool schema has duplicate action values: ' . $tool . ' ' . implode(',', $duplicates));
        $registered = array_keys((array)$actions);
        foreach (array_diff($enum, $registered) as $action) {
            $failures[] = 'mega action has no permission entry: ' . $tool . '/' . $action;
        }
        foreach (array_diff($registered, $enum) as $action) {
            $failures[] = 'mega permission entry is not exposed in tool schema: ' . $tool . '/' . $action;
        }
        foreach ($actions as $action => $entry) {
            $mode = (string)($entry['mode'] ?? '');
            $permissions = (array)($entry['permissions'] ?? []);
            $check(in_array($mode, ['all', 'any', 'self'], true), 'invalid mega action permission mode: ' . $tool . '/' . $action);
            $check($permissions !== [], 'mega action has empty permission list: ' . $tool . '/' . $action);
        }
    }
} catch (Throwable $e) {
    $failures[] = 'RBAC contract crashed: ' . $e->getMessage();
}

if ($failures !== []) {
    fwrite(STDERR, "[FAIL] RBAC contract:\n");
    foreach (array_slice($failures, 0, 40) as $failure) {
        fwrite(STDERR, "  - {$failure}\n");
    }
    if (count($failures) > 40) {
        fwrite(STDERR, '  ... and ' . (count($failures) - 40) . " more\n");
    }
    exit(1);
}

echo "[OK] RBAC contract: {$routeCount} routes, " . count($mcpPermissions) . ' MCP tools, ' . count($toolsets) . ' toolsets and ' . count($megaPermissions) . " mega-tool action registries are consistent.\n";
exit(0);
