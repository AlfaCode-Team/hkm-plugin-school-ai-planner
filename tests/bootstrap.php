<?php

declare(strict_types=1);

/**
 * Test bootstrap.
 *
 * This plugin has no vendor/ of its own, so its PSR-4 map is registered by hand,
 * as school-grading does. The KERNEL autoloader supplies the kernel, PHPShots
 * (bind-it), LetMigrate, and the Ground fakes (`AlfacodeTeam\Ground\Fakes`).
 * `Plugins\SchoolCurriculum` and `Plugins\SchoolClasses` are NOT loaded: this
 * module reads neither of them (see docs/PORT.md §3).
 *
 * Absent the kernel, the integration suite cannot run; the unit suite still can,
 * which is why the two are kept apart.
 */
$kernel = '/Users/user/Documents/HKMCODE/PHP/vendor/autoload.php';
if (is_file($kernel)) {
    require $kernel;
}

spl_autoload_register(static function (string $class): void {
    foreach ([
        'Plugins\\SchoolAiPlanner\\Tests\\' => __DIR__ . '/',
        'Plugins\\SchoolAiPlanner\\'        => dirname(__DIR__) . '/',
    ] as $prefix => $base) {
        if (! str_starts_with($class, $prefix)) {
            continue;
        }
        $file = $base . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;
            return;
        }
    }
});
