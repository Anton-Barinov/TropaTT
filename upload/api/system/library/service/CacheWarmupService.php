<?php
declare(strict_types=1);

namespace Api\System\Library\Service;

use Throwable;

/**
 * Atomic, OPcache-friendly cache warmup for shared hosting without SSH post-deploy.
 * Uses flock(LOCK_EX | LOCK_NB) + tempnam() + rename() for safe concurrent writes.
 */
final class CacheWarmupService
{
    /**
     * @param callable():array<string,mixed> $builder
     */
    public function warmPhpArrayCache(string $cachePath, callable $builder): bool
    {
        $dir = dirname($cachePath);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return false;
        }
        $lockPath = $cachePath . '.lock';
        $lockHandle = @fopen($lockPath, 'c');
        if (!is_resource($lockHandle)) {
            return false;
        }
        try {
            if (!flock($lockHandle, LOCK_EX | LOCK_NB)) {
                return false;
            }
            $data = $builder();
            $content = "<?php\nreturn " . var_export($data, true) . ";\n";
            $tmp = tempnam($dir, 'warm_');
            if ($tmp === false) {
                return false;
            }
            if (file_put_contents($tmp, $content, LOCK_EX) === false) {
                @unlink($tmp);
                return false;
            }
            @chmod($tmp, 0644);
            if (!@rename($tmp, $cachePath)) {
                @unlink($tmp);
                return false;
            }
            return true;
        } catch (Throwable) {
            return false;
        } finally {
            flock($lockHandle, LOCK_UN);
            fclose($lockHandle);
        }
    }
}
