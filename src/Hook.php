<?php

namespace Luany\Lphp;

/**
 * Git pre-commit hook: refuse a commit when a generated .php is missing,
 * empty or out of date (option A: the generated .php is committed, so it
 * must match its .lphp — also for those who have no CI).
 *
 * Idempotent; an existing hook is kept and the check is appended to it.
 */
final class Hook
{
    public const BEGIN = '# >>> luany:lphp';
    public const END   = '# <<< luany:lphp';

    /** @return 'installed'|'updated'|'unchanged'|'no-git' */
    public static function install(string $projectRoot): string
    {
        $git = rtrim($projectRoot, '/\\') . '/.git';
        if (!is_dir($git)) {
            return 'no-git';
        }
        if (!is_dir($git . '/hooks')) {
            mkdir($git . '/hooks', 0755, true);
        }

        $file    = $git . '/hooks/pre-commit';
        $current = is_file($file) ? (string) file_get_contents($file) : "#!/bin/sh\n";
        $block   = self::block();

        if (str_contains($current, self::BEGIN)) {
            $updated = (string) preg_replace('/' . preg_quote(self::BEGIN, '/') . '.*?' . preg_quote(self::END, '/') . '\n?/s', $block, $current);
            if ($updated === $current) {
                return 'unchanged';
            }
            file_put_contents($file, $updated);
            chmod($file, 0755);

            return 'updated';
        }

        file_put_contents($file, rtrim($current, "\n") . "\n\n" . $block);
        chmod($file, 0755);

        return 'installed';
    }

    private static function block(): string
    {
        return self::BEGIN . "\n"
            . "# .lphp (PHP em português): o .php gerado vai para o git e tem de estar atualizado.\n"
            . "if [ -f vendor/luany/lphp/bin/lphp ]; then\n"
            . "    if command -v php >/dev/null 2>&1; then\n"
            . "        php vendor/luany/lphp/bin/lphp compile --check . || {\n"
            . "            echo \"Commit recusado: corra 'luany compilar' e junte os .php gerados ao commit.\" >&2\n"
            . "            exit 1\n"
            . "        }\n"
            . "    else\n"
            . "        echo \"Aviso: php não está no PATH — os .php gerados não foram verificados.\" >&2\n"
            . "    fi\n"
            . "fi\n"
            . self::END . "\n";
    }
}
