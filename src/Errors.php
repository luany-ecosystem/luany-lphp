<?php

namespace Luany\Lphp;

/**
 * Errors and exceptions thrown by generated code point back to the .lphp.
 * Lines are already the same (the compiler never moves a line), so only the
 * file name changes: the generated file's marker names its source.
 */
final class Errors
{
    /** @var array<string, ?string> generated path => source path */
    private static array $sources = [];

    /** The .lphp behind a generated .php, or null. */
    public static function sourceOf(string $phpFile): ?string
    {
        if (!array_key_exists($phpFile, self::$sources)) {
            $head = is_file($phpFile) ? (string) file_get_contents($phpFile, false, null, 0, 512) : '';
            $meta = Compiler::markerOf($head);
            self::$sources[$phpFile] = $meta === null ? null : self::resolve($phpFile, $meta['src']);
        }

        return self::$sources[$phpFile];
    }

    /**
     * The throwable with its file (and its previous ones') moved to the .lphp.
     * The stack trace text is rewritten by trace().
     */
    public static function rewrite(\Throwable $e): \Throwable
    {
        for ($t = $e; $t !== null; $t = $t->getPrevious()) {
            $source = self::sourceOf($t->getFile());
            if ($source !== null) {
                $property = new \ReflectionProperty($t instanceof \Error ? \Error::class : \Exception::class, 'file');
                $property->setValue($t, $source);
            }
        }

        return $e;
    }

    /** getTraceAsString() with generated paths replaced by their .lphp. */
    public static function trace(\Throwable $e): string
    {
        return (string) preg_replace_callback('/(#\d+ )([^(]+\.php)\((\d+)\)/', function (array $m): string {
            $source = self::sourceOf($m[2]);

            return $m[1] . ($source ?? $m[2]) . '(' . $m[3] . ')';
        }, $e->getTraceAsString());
    }

    private static function resolve(string $phpFile, string $src): string
    {
        if (str_starts_with($src, '/') || preg_match('#^[A-Za-z]:/#', $src) === 1) {
            return $src;
        }

        return dirname($phpFile) . '/' . basename($src);
    }
}
