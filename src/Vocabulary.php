<?php

namespace Luany\Lphp;

/**
 * Palavras-chave da L4 (spec §9.3). Comparadas na forma ASCII canónica:
 * minúsculas e sem acentos — senão, Senao e SENÃO são a mesma palavra.
 */
final class Vocabulary
{
    public const VERSION = 1;

    /** forma canónica => palavra-chave do PHP */
    public const WORDS = [
        'se'            => 'if',
        'senaose'       => 'elseif',
        'senao'         => 'else',
        'paracada'      => 'foreach',
        'como'          => 'as',
        'para'          => 'for',
        'enquanto'      => 'while',
        'fazer'         => 'do',
        'escolher'      => 'switch',
        'caso'          => 'case',
        'padrao'        => 'default',
        'interromper'   => 'break',
        'continuar'     => 'continue',
        'retornar'      => 'return',
        'funcao'        => 'function',
        'corresponder'  => 'match',
        'tentar'        => 'try',
        'capturar'      => 'catch',
        'finalmente'    => 'finally',
        'classe'        => 'class',
        'estende'       => 'extends',
        'implementa'    => 'implements',
        'novo'          => 'new',
        'publico'       => 'public',
        'protegido'     => 'protected',
        'privado'       => 'private',
        'estatico'      => 'static',
        'abstrato'      => 'abstract',
        'constante'     => 'const',
        'usar'          => 'use',
        'escrever'      => 'echo',
        'instanciade'   => 'instanceof',
        'lancar'        => 'throw',
        'apenasleitura' => 'readonly',
        'somenteleitura'=> 'readonly',
    ];

    /** Magic method names with a Portuguese form (decided 2026-12-03). */
    public const MAGIC = [
        '__construtor' => '__construct',
    ];

    /** PHP's magic methods: any other __name declared in a .lphp gets a warning. */
    public const PHP_MAGIC = [
        '__construct', '__destruct', '__call', '__callstatic', '__get', '__set', '__isset', '__unset',
        '__sleep', '__wakeup', '__serialize', '__unserialize', '__tostring', '__invoke', '__set_state',
        '__clone', '__debuginfo',
    ];

    /** The PHP magic method for a Portuguese name (__construtor → __construct), or null. */
    public static function magic(string $written): ?string
    {
        return self::MAGIC[self::canonical($written)] ?? null;
    }

    /** The PHP keyword for a written word, or null. */
    public static function keyword(string $written): ?string
    {
        return self::WORDS[self::canonical($written)] ?? null;
    }

    /** Lowercase ASCII form: SENÃO → senao, Lançar → lancar. */
    public static function canonical(string $word): string
    {
        $word = mb_strtolower($word, 'UTF-8');

        return strtr($word, [
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i',
            'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ü' => 'u', 'ç' => 'c',
        ]);
    }

    /** Hash of the table: part of the compiled-file cache key. */
    public static function signature(): string
    {
        return substr(hash('sha256', self::VERSION . json_encode(self::WORDS) . json_encode(self::MAGIC)), 0, 16);
    }
}
