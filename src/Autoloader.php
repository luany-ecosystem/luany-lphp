<?php

namespace Luany\Lphp;

/** Option (b): load classes compiled to a build directory, from its classmap. */
final class Autoloader
{
    public static function register(string $buildDir): void
    {
        $file = rtrim($buildDir, '/') . '/classmap.php';
        /** @var array<string, string> $map */
        $map = is_file($file) ? require $file : [];

        spl_autoload_register(static function (string $class) use ($map): void {
            if (isset($map[$class])) {
                require $map[$class];
            }
        });
    }
}
