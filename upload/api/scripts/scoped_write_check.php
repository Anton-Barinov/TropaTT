<?php
declare(strict_types=1);

use Api\Controller\Mcp\McpController;
use Api\Controller\Rate\RateCardController;
use Api\Model\Agent\AgentPlaybookRepository;
use Api\Model\Common\UserRepository;
use Api\Model\Sticky\StickyNoteRepository;
use Api\Model\Subtask\SubtaskRepository;
use Api\System\Library\Container;
use Api\System\Library\Database\Migration\AgentPlaybookMigration;
use Api\System\Library\Database\Migration\KnowledgeLifecycleMigration;
use Api\System\Library\Http\Request;
use Api\System\Library\Language\LanguageManager;
use Api\System\Library\Logger\JsonLogger;
use Api\System\Library\Service\AgentObservabilityService;
use Api\System\Library\Service\AgentPlaybookAdminService;
use Api\System\Library\Service\McpLedgerService;
use Api\System\Library\Service\McpSafetyPolicyService;
use Api\System\Library\Support\Autoloader;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$api = dirname(__DIR__);
require_once $api . '/system/library/support/Autoloader.php';
(new Autoloader($api))->register();

function expectContract(bool $ok, string $test): void
{
    if (!$ok) {
        throw new RuntimeException($test);
    }
}

putenv('CRM_AGENT_PROFILE=agent-hardened');
putenv('CRM_MCP_DENY_ROOT=0');
putenv('CRM_REST_REQUIRE_ROW_VERSION=0');
$pdo = new PDO('sqlite::memory:');
$pdo->exec("CREATE TABLE users (id INTEGER PRIMARY KEY, full_name TEXT, row_version INTEGER);
    INSERT INTO users VALUES (1, 'fixture', 1);
    CREATE TABLE tasks (public_id TEXT, title TEXT, row_version INTEGER, updated_at TEXT, deleted_at TEXT);
    INSERT INTO tasks VALUES ('child', 'first', 1, NULL, NULL);
    CREATE TABLE sticky_notes (public_id TEXT, organization_id INTEGER, body TEXT, updated_at TEXT, deleted_at TEXT, archived_at TEXT, row_version INTEGER);
    INSERT INTO sticky_notes VALUES ('note', 7, 'first', NULL, NULL, NULL, 1);
    CREATE TABLE rate_cards (id INTEGER PRIMARY KEY, public_id TEXT, organization_id INTEGER, title TEXT, is_default INTEGER, updated_at TEXT, deleted_at TEXT, row_version INTEGER);
    INSERT INTO rate_cards VALUES (1, 'card', 7, 'first', 0, NULL, NULL, 1), (2, 'other', 7, 'default', 1, NULL, NULL, 1)");
(new UserRepository($pdo))->updateById(1, ['full_name' => 'changed']);
expectContract((int)$pdo->query('SELECT row_version FROM users')->fetchColumn() === 2, 'user version');
$child = new SubtaskRepository($pdo);
expectContract($child->updateTaskByPublicId('child', ['title' => 'second'], 1), 'child write');
expectContract(!$child->softDeleteTaskByPublicId('child', gmdate('c'), 1), 'stale child delete');
$notes = new StickyNoteRepository($pdo);
expectContract(!$notes->updateByPublicId('note', ['body' => 'foreign'], 8, 1), 'tenant isolation');
expectContract($notes->updateByPublicId('note', ['body' => 'second'], 7, 1), 'note write');
expectContract(!$notes->archiveByPublicId('note', gmdate('c'), 7, 1), 'stale archive');
expectContract($notes->archiveByPublicId('note', gmdate('c'), 7, 2), 'archive');
expectContract(!$notes->softDeleteByPublicId('note', gmdate('c'), 7, 2), 'stale delete');

$lang = new LanguageManager($api . '/language');
$lang->setLocale('en-gb');
$fixture = static function (array $body, int $org = 7, bool $root = false) use ($pdo, $lang): Container {
    $container = new Container();
    $container->set('db.pdo', $pdo);
    $container->set('lang', $lang);
    $container->set('auth_user', ['user' => ['id' => 1, 'organization_id' => $org, 'is_root' => $root, 'api_key_public_id' => 'fixture']]);
    $container->set('request', new Request('PATCH', '/', '/', [], [], [], [], [], [], json_encode($body, JSON_THROW_ON_ERROR), 'r', 'c', 'en-gb'));
    return $container;
};
$write = static fn(array $body, int $org = 7): int => (new RateCardController($fixture($body, $org)))
    ->update(['public_id' => 'card'])->status();
expectContract($write(['title' => 'missing']) === 428, 'missing precondition');
expectContract($write(['row_version' => 1, 'expected_row_version' => 2]) === 400, 'ambiguous version');
expectContract($write(['row_version' => 1], 8) === 404, 'foreign card');
expectContract($write(['title' => 'second', 'expected_row_version' => 1]) === 200, 'valid alias');
expectContract($write(['row_version' => 1, 'is_default' => true]) === 409, 'lost update');
expectContract((int)$pdo->query('SELECT is_default FROM rate_cards WHERE id=2')->fetchColumn() === 1, 'no stale cascade');
expectContract($write(['row_version' => 2, 'is_default' => true]) === 200, 'new default');
expectContract((int)$pdo->query('SELECT row_version FROM rate_cards WHERE id=2')->fetchColumn() === 2, 'previous default version');

$controller = new McpController($fixture([], 7, true));
expectContract((new ReflectionMethod($controller, 'mcpRootAccessDenied'))->invoke($controller), 'root override');
expectContract(!(new ReflectionMethod($controller, 'moduleMcpEnabled'))->invoke($controller), 'module isolation');
$policy = new McpSafetyPolicyService();
foreach (['crm_delete_subtask' => [], 'crm_task' => ['action' => 'delete_subtask']] as $tool => $args) {
    $expected = $policy->actionArgumentsHash($tool, $args + ['expected_row_version' => 3]);
    expectContract($expected === $policy->actionArgumentsHash($tool, $args + ['row_version' => 3]), 'version alias');
    expectContract($expected !== $policy->actionArgumentsHash($tool, $args + ['row_version' => 4]), 'version binding');
}
foreach (['crm_execute_ai_action' => [], 'crm_ai' => ['action' => 'execute_action'], 'crm_admin' => ['action' => 'export_agent_telemetry']] as $tool => $args) {
    expectContract($policy->requiresApproval($tool, $args), $tool);
    expectContract($policy->actionArgumentsHash($tool, $args) !== $policy->actionArgumentsHash($tool, $args + ['hours' => 1]), 'approval binding');
}

(new AgentPlaybookMigration())->up($pdo, 'sqlite');
(new KnowledgeLifecycleMigration())->up($pdo, 'sqlite');
$admin = new AgentPlaybookAdminService(new AgentPlaybookRepository($pdo), new JsonLogger([]), 'fixture');
$input = ['name' => 'sample', 'title' => 'Test', 'description' => 'Test', 'body_markdown' => 'Check', 'is_enabled' => true];
$unsafe = $admin->create(7, 1, ['body_markdown' => 'Bearer ' . str_repeat('x', 30)] + $input);
expectContract(($unsafe['error'] ?? '') === 'INVALID_PLAYBOOK_SECRET', 'secret rejection');
$draft = $admin->create(7, 1, $input)['playbook'];
$id = $draft['public_id'];
expectContract(!$draft['is_enabled'] && !$admin->get(8, $id), 'draft isolation');
expectContract(($admin->update(7, 1, $id, 1, $input)['error'] ?? '') === 'INVALID_PLAYBOOK_SELF_APPROVAL', 'self review');
expectContract($admin->update(7, 2, $id, 1, $input)['playbook']['is_enabled'], 'independent review');
expectContract(!$admin->update(7, 2, $id, 2, ['title' => 'Edited'] + $input)['playbook']['is_enabled'], 'edit requires review');

$pdo->exec("CREATE TABLE mcp_action_ledger (created_at TEXT, organization_public_id TEXT, result_code TEXT, error_code TEXT, is_error INTEGER, approval_public_id TEXT, dry_run INTEGER);
    INSERT INTO mcp_action_ledger VALUES (datetime('now'), 'own', 'ROW_VERSION_CONFLICT', NULL, 1, NULL, 0), (datetime('now'), 'foreign', 'OK', NULL, 0, NULL, 0)");
$metrics = new AgentObservabilityService($pdo, new McpLedgerService($pdo));
$actor = ['organization_public_id' => 'own', 'organization_id' => 7];
$text = $metrics->export($actor, ['format' => 'prometheus'])['content'];
expectContract(str_contains($text, "tropatt_mcp_calls 1\n") && str_contains($text, "tropatt_mcp_row_conflicts 1\n"), 'metric scope');
$json = json_decode($metrics->export($actor, ['format' => 'otlp'])['content'], true, 32, JSON_THROW_ON_ERROR);
expectContract(isset($json['resourceMetrics'][0]['scopeMetrics'][0]['metrics'][0]['gauge']['dataPoints'][0]['asDouble']), 'OTLP gauge');
echo "[OK] SQLite scoped writes, version conflicts, approval policy, playbook review and telemetry\n";
