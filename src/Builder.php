<?php

namespace Luany\Lphp;

/**
 * Compiles every .lphp under a directory. Two autoload options (spec §9.1):
 *
 *   (a) siblings(): Produto.lphp → Produto.php next to it (ignored by git).
 *       Composer, PHPStan and the IDE see an ordinary class file.
 *   (b) toBuild(): the .php files go to a build directory with a classmap;
 *       the source tree only holds .lphp files.
 *
 * Writes are atomic (temp file + rename); an unchanged source is not
 * recompiled (the marker holds the source hash and the compiler and
 * vocabulary versions; the PHP version is recorded but does not change the
 * output, so it does not force a recompile). A hand edit of a generated
 * .php is stale and gets replaced; a hand-written .php (no marker) is never
 * overwritten.
 */
final class Builder
{
    public function __construct(private Compiler $compiler = new Compiler())
    {
    }

    /**
     * The .lphp files whose sibling .php is missing or out of date — nothing
     * is written (for CI: fail when someone forgot to compile).
     *
     * @return list<string>
     */
    public function stale(string $dir): array
    {
        $stale = [];
        foreach ($this->sources($dir) as $lphp) {
            $php = substr($lphp, 0, -5) . '.php';
            if (!is_file($php) || !$this->isUpToDate((string) file_get_contents($lphp), (string) file_get_contents($php), basename($lphp))) {
                $stale[] = $lphp;
            }
        }

        return $stale;
    }

    /**
     * True when $php (a generated file) is exactly what $source compiles to.
     * The marker says which source and compiler made it; the code below the
     * marker is compared too, so a hand edit of the generated file is stale:
     * --check and the hook refuse it, and the next compile replaces it.
     */
    private function isUpToDate(string $source, string $php, string $sourceName): bool
    {
        $meta = Compiler::markerOf($php);
        if ($meta === null
            || $meta['hash'] !== substr(hash('sha256', $source), 0, 16)
            || $meta['compiler'] !== Compiler::VERSION
            || $meta['words'] !== Vocabulary::signature()
        ) {
            return false;
        }

        try {
            $expected = $this->compiler->compile($source, $sourceName)->php;
        } catch (CompileError) {
            return false;
        }

        return self::afterMarker($expected) === self::afterMarker($php);
    }

    /** The file without its marker comment (which records the PHP version, so it may differ). */
    private static function afterMarker(string $php): string
    {
        $end = strpos($php, '*/');

        return $end === false ? $php : substr($php, $end + 2);
    }

    /** @return list<string> compiled .lphp files (skipped ones are not listed) */
    public function siblings(string $dir): array
    {
        $done = [];
        foreach ($this->sources($dir) as $lphp) {
            $php = substr($lphp, 0, -5) . '.php';
            if ($this->compileFile($lphp, $php, basename($lphp))) {
                $done[] = $lphp;
            }
        }

        return $done;
    }

    /**
     * @return array<string, string> classmap: class => compiled file
     */
    public function toBuild(string $dir, string $buildDir): array
    {
        $map = [];
        foreach ($this->sources($dir) as $lphp) {
            $relative = substr($lphp, strlen(rtrim($dir, '/')) + 1);
            $php = rtrim($buildDir, '/') . '/' . substr($relative, 0, -5) . '.php';
            $this->compileFile($lphp, $php, realpath($lphp) ?: $lphp);
            foreach (self::classesIn((string) file_get_contents($php)) as $class) {
                $map[$class] = realpath($php) ?: $php;
            }
        }

        $file = rtrim($buildDir, '/') . '/classmap.php';
        self::atomicWrite($file, '<?php return ' . var_export($map, true) . ";\n");

        return $map;
    }

    /** Compile one file; false when it was already up to date. */
    public function compileFile(string $lphp, string $php, string $sourceName): bool
    {
        $source = (string) file_get_contents($lphp);

        // An empty .php next to the .lphp (an interrupted write) is regenerated.
        if (is_file($php) && filesize($php) > 0) {
            $current = (string) file_get_contents($php);
            if (Compiler::markerOf($current) === null) {
                throw new CompileError("{$php} exists and was not generated from a .lphp — refusing to overwrite it", $lphp, 1);
            }
            if ($this->isUpToDate($source, $current, $sourceName)) {
                return false;
            }
        }

        if (!is_dir(dirname($php))) {
            mkdir(dirname($php), 0755, true);
        }
        self::atomicWrite($php, $this->compiler->compile($source, $sourceName)->php);

        return true;
    }

    /** @return list<string> */
    private function sources(string $dir): array
    {
        $files = [];
        $skip = static fn (\SplFileInfo $f): bool => !($f->isDir() && in_array($f->getFilename(), ['vendor', 'node_modules', 'storage', '.git'], true));
        $it = new \RecursiveIteratorIterator(new \RecursiveCallbackFilterIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            static fn (\SplFileInfo $f): bool => $skip($f)
        ));
        foreach ($it as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), '.lphp')) {
                $files[] = $file->getPathname();
            }
        }
        sort($files);

        return $files;
    }

    /** @return list<string> fully qualified class / interface / trait / enum names */
    public static function classesIn(string $php): array
    {
        $tokens = token_get_all($php);
        $namespace = '';
        $classes = [];
        for ($i = 0, $n = count($tokens); $i < $n; $i++) {
            $t = $tokens[$i];
            if (!is_array($t)) {
                continue;
            }
            if ($t[0] === T_NAMESPACE) {
                $namespace = '';
                for ($j = $i + 1; $j < $n && $tokens[$j] !== ';' && $tokens[$j] !== '{'; $j++) {
                    if (is_array($tokens[$j]) && in_array($tokens[$j][0], [T_STRING, T_NAME_QUALIFIED], true)) {
                        $namespace .= $tokens[$j][1];
                    }
                }
            }
            if (in_array($t[0], [T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM], true)) {
                $prev = $i > 0 ? $tokens[$i - 1] : null;
                for ($j = $i + 1; $j < $n && is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE; $j++);
                if (is_array($tokens[$j] ?? null) && $tokens[$j][0] === T_STRING && !(is_array($prev) && $prev[0] === T_DOUBLE_COLON)) {
                    $classes[] = ltrim($namespace . '\\' . $tokens[$j][1], '\\');
                }
            }
        }

        return $classes;
    }

    private static function atomicWrite(string $file, string $contents): void
    {
        $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
        file_put_contents($tmp, $contents);
        rename($tmp, $file);
    }
}
