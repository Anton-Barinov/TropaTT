<?php
declare(strict_types=1);

namespace Api\System\Library\Module;

/**
 * Normalizes Font Awesome icon names declared by module manifests.
 *
 * The bundled icon set is Font Awesome Free 7. Module authors often still use
 * Font Awesome 5/Pro names (for example "sparkles", which only exists in the
 * Pro set). Those classes render an empty <i>, so the menu item loses its
 * icon. Known legacy names are mapped to their free equivalents; anything
 * else is sanitized to a safe class suffix.
 */
final class MenuIcon
{
    private const ALIASES = [
        // Pro-only
        'sparkles' => 'wand-magic-sparkles',
        // Font Awesome 5 names removed from the free 7 CSS
        'send' => 'paper-plane',
        'upload-cloud' => 'cloud-arrow-up',
        'life-buoy' => 'life-ring',
        'chat-dots' => 'comment-dots',
        'input-cursor-text' => 'i-cursor',
    ];

    public static function normalize(string $icon): string
    {
        $name = strtolower(trim($icon));
        if ($name === '') {
            return '';
        }
        if (str_starts_with($name, 'fa-')) {
            $name = substr($name, 3);
        }
        $name = (string)preg_replace('/[^a-z0-9-]/', '', $name);
        if ($name === '') {
            return '';
        }

        return self::ALIASES[$name] ?? $name;
    }
}
