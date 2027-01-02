<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use PDO;
use Throwable;

/**
 * Internal CODEOWNERS-style policy check for protected repository path prefixes.
 */
final class RepoPathPolicyService
{
    public function __construct(private readonly PDO $pdo) {}

    /**
     * @param list<string> $paths
     * @return array{allowed:bool,protected_paths:list<string>,required_role:?string,require_human_approval:bool}
     */
    public function checkPaths(int $organizationId, string $repoScope, array $paths): array
    {
        if ($organizationId < 1 || $paths === []) {
            return ['allowed' => true, 'protected_paths' => [], 'required_role' => null, 'require_human_approval' => false];
        }
        try {
            $stmt = $this->pdo->prepare(
                'SELECT path_prefix, required_role, require_human_approval
                 FROM repo_path_policies
                 WHERE organization_id = :org AND (repo_scope = :scope OR repo_scope = \'\')'
            );
            $stmt->execute(['org' => $organizationId, 'scope' => $repoScope]);
            $policies = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {
            return ['allowed' => true, 'protected_paths' => [], 'required_role' => null, 'require_human_approval' => false];
        }

        $protected = [];
        $requiredRole = null;
        $requireApproval = false;
        foreach ($paths as $rawPath) {
            $path = ltrim(str_replace('\\', '/', strtolower(trim((string)$rawPath))), '/');
            foreach ($policies as $policy) {
                $prefix = ltrim(str_replace('\\', '/', strtolower(trim((string)($policy['path_prefix'] ?? '')))), '/');
                if ($prefix !== '' && str_starts_with($path, $prefix)) {
                    $protected[] = (string)$rawPath;
                    if (!empty($policy['required_role'])) {
                        $requiredRole = (string)$policy['required_role'];
                    }
                    if (!empty($policy['require_human_approval'])) {
                        $requireApproval = true;
                    }
                }
            }
        }

        $protected = array_values(array_unique($protected));
        return [
            'allowed' => $protected === [],
            'protected_paths' => $protected,
            'required_role' => $requiredRole,
            'require_human_approval' => $requireApproval,
        ];
    }
}
