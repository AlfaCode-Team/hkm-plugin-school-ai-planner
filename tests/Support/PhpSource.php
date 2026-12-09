<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Tests\Support;

/**
 * Source-level sweeps read the CODE, never the comments.
 *
 * Docblocks here quote the legacy's SQL and its file citations on purpose. A
 * sweep that matched a comment would fail for a reason that has nothing to do
 * with the code it is meant to check, so every sweep runs over codeOf().
 */
final class PhpSource
{
    public static function codeOf(string $file): string
    {
        $out = '';
        foreach (token_get_all((string) file_get_contents($file)) as $token) {
            if (is_array($token)) {
                if ($token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT) {
                    continue;
                }
                $out .= $token[1];
            } else {
                $out .= $token;
            }
        }
        return $out;
    }

    /** @return list<string> every .php file under a directory, relative to the plugin root */
    public static function filesUnder(string $dir): array
    {
        $root = dirname(__DIR__, 2);
        $out  = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $dir));
        foreach ($it as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $out[] = substr($file->getPathname(), strlen($root) + 1);
            }
        }
        sort($out);
        return $out;
    }

    public static function root(): string
    {
        return dirname(__DIR__, 2);
    }
}
