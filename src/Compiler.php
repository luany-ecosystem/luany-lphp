<?php

namespace Luany\Lphp;

/**
 * .lphp → PHP, at token level (spec §9.1–9.2).
 *
 * PHP's own tokenizer reads the source: Portuguese keywords arrive as
 * T_STRING and are replaced 1:1 by the PHP keyword. Strings, comments,
 * heredocs and English keywords are other tokens and pass untouched. No
 * newline is added or removed, so every line of the .php is the same line
 * of the .lphp; a marker comment on line 1 names the source.
 *
 * Context rules: never translated after -> ?-> :: or as (except publico,
 * protegido and privado: usar T { f como protegido; }), nor before ::
 * (a class name — except estatico::), nor as the name declared by function /
 * const / class / interface / trait / enum / namespace, nor as a named
 * argument (novo: 1) or an enum case (caso Novo;).
 */
final class Compiler
{
    /** A change here compiles every .php again. Builder already does it for the files whose code changes. */
    public const VERSION = '0.1.0';
    public const MARKER  = '@lphp';

    /** After these (translated) tokens a word is a name, not a keyword. */
    private const NAME_CONTEXT = ['->', '?->', '::', 'as', 'function', 'fn', 'const', 'class', 'interface', 'trait', 'enum', 'namespace', 'goto'];

    private const VISIBILITY = ['public', 'protected', 'private'];

    /** What $prev holds for a member name: it says nothing about the next word. */
    private const NAME = '(name)';

    /**
     * @throws CompileError when the source does not start with <?php or the result is not valid PHP
     */
    public function compile(string $source, string $sourcePath = 'input.lphp'): Result
    {
        if (!str_starts_with(ltrim($source, "\xEF\xBB\xBF"), '<?php')) {
            throw new CompileError("{$sourcePath} must start with <?php.", $sourcePath, 1);
        }

        $tokens = token_get_all($source);
        $count  = count($tokens);
        $out    = '';
        $shifts = []; // line => list<array{column: int, from: string, to: string}>
        $line   = 1;
        $column = 1;
        $prev   = [];  // last two significant tokens (output form, lowercase)
        $warnings = []; // list<array{line: int, message: string}>

        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];
            $text  = is_array($token) ? $token[1] : $token;
            $emit  = $text;

            if (is_array($token) && $token[0] === T_OPEN_TAG && $i === 0) {
                $emit = $this->withMarker($text, $source, $sourcePath);
            } elseif (is_array($token) && $token[0] === T_STRING && ($magic = Vocabulary::magic($text)) !== null) {
                // __construtor → __construct, wherever it appears (declaration, parent::__construtor()).
                $emit = $magic;
                $shifts[$line][] = ['column' => $column, 'from' => $text, 'to' => $magic];
            } elseif (is_array($token) && $token[0] === T_STRING) {
                if (str_starts_with($text, '__') && in_array($prev[0] ?? '', ['function', 'fn'], true)
                    && !in_array(strtolower($text), Vocabulary::PHP_MAGIC, true)) {
                    $warnings[] = ['line' => $line, 'message' => "{$text}() não é um método mágico do PHP: o PHP nunca o chama sozinho. "
                        . 'Os métodos mágicos ficam em inglês (__toString, __get, __destruct…); o único em português é __construtor.'];
                }
                $keyword = Vocabulary::keyword($text);
                if ($keyword !== null && $this->isKeywordPosition($tokens, $i, $prev)) {
                    $emit = $keyword;
                    $shifts[$line][] = ['column' => $column, 'from' => $text, 'to' => $keyword];
                }
            }

            $out .= $emit;

            if (!(is_array($token) && in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true))) {
                // $x->class and Foo::class are names there, not the keyword.
                $isName = in_array($prev[0] ?? '', ['->', '?->', '::'], true);
                $prev   = [$isName ? self::NAME : strtolower($emit), $prev[0] ?? ''];
            }

            // Position in the source (for the editor's column map).
            $newlines = substr_count($text, "\n");
            if ($newlines > 0) {
                $line  += $newlines;
                $column = strlen($text) - (int) strrpos($text, "\n");
            } else {
                $column += strlen($text);
            }
        }

        $this->assertValid($out, $sourcePath, $shifts);

        return new Result($out, $shifts, $warnings);
    }

    /**
     * @param array<int, mixed>  $tokens
     * @param array<int, string> $prev
     */
    private function isKeywordPosition(array $tokens, int $i, array $prev): bool
    {
        $before = $prev[0] ?? '';
        $next   = $this->nextSignificant($tokens, $i);

        // novo classe estende X: an anonymous class has no name. After a real
        // name comes "{", "extends" or "implements", never another name.
        if ($before === 'class' && in_array(Vocabulary::keyword((string) $tokens[$i][1]), ['extends', 'implements'], true)) {
            return $next !== '{' && !in_array(Vocabulary::keyword($next) ?? strtolower($next), ['extends', 'implements'], true);
        }
        // usar T { segredo como protegido; }: as a name, it would be an alias
        // and the method would stay public without anyone noticing.
        if ($before === 'as' && in_array(Vocabulary::keyword((string) $tokens[$i][1]), self::VISIBILITY, true)) {
            return true;
        }
        // paracada ($a como estatico::$x)
        if ($before === 'as' && $next === '::' && Vocabulary::canonical((string) $tokens[$i][1]) === 'estatico') {
            return true;
        }
        // … como protegido novo: the new name.
        if (in_array($before, self::NAME_CONTEXT, true)
            || (($prev[1] ?? '') === 'as' && in_array($before, self::VISIBILITY, true))) {
            return false;
        }
        // function &novo()
        if ($before === '&' && in_array($prev[1] ?? '', ['function', 'fn'], true)) {
            return false;
        }
        // enum: caso Novo; caso Pago = 'pago';
        if ($before === 'case' && in_array($next, [';', '='], true)) {
            return false;
        }

        // Classe::novo() — a word before :: is a class name; only estatico::
        // (static::) is a keyword there.
        if ($next === '::' && Vocabulary::canonical((string) $tokens[$i][1]) !== 'estatico') {
            return false;
        }

        // Named argument: f(novo: 1) — but not "caso X:" or "padrao:".
        if ($next === ':' && in_array($before, ['(', ','], true)) {
            return false;
        }

        return true;
    }

    /** @param array<int, mixed> $tokens */
    private function nextSignificant(array $tokens, int $i): string
    {
        for ($j = $i + 1, $n = count($tokens); $j < $n; $j++) {
            $t = $tokens[$j];
            if (is_array($t) && in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            return is_array($t) ? $t[1] : $t;
        }

        return '';
    }

    /** "<?php\n" → "<?php /* @lphp … *\/\n" — same line, nothing shifts below. */
    private function withMarker(string $openTag, string $source, string $sourcePath): string
    {
        $meta = json_encode([
            'src'      => str_replace('\\', '/', $sourcePath),
            'hash'     => substr(hash('sha256', $source), 0, 16),
            'compiler' => self::VERSION,
            'words'    => Vocabulary::signature(),
            'php'      => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return '<?php /* ' . self::MARKER . ' ' . $meta . ' — gerado a partir do .lphp, não editar */'
            . substr($openTag, 5);
    }

    /**
     * @param array<int, list<array{column: int, from: string, to: string}>> $shifts
     */
    private function assertValid(string $php, string $sourcePath, array $shifts = []): void
    {
        try {
            // TOKEN_PARSE runs PHP's parser; only the ParseError matters.
            $tokens = token_get_all($php, TOKEN_PARSE);
            unset($tokens);
        } catch (\ParseError $e) {
            // PHP names its own keyword ("return"); show the word written in the .lphp ("retornar").
            $message = (string) preg_replace_callback('/"([a-z_]+)"/', function (array $m) use ($shifts, $e): string {
                foreach ($shifts[$e->getLine()] ?? [] as $shift) {
                    if ($shift['to'] === $m[1]) {
                        return '"' . $shift['from'] . '"';
                    }
                }
                // A keyword PHP expected ("function"): its Portuguese word ("funcao").
                $word = array_search($m[1], Vocabulary::WORDS, true);

                return is_string($word) ? '"' . $word . '"' : $m[0];
            }, $e->getMessage());

            throw new CompileError($message, $sourcePath, $e->getLine());
        }
    }

    /**
     * The marker of a compiled file, or null when the file was not generated.
     *
     * @return array{src: string, hash: string, compiler: string, words: string, php: string}|null
     */
    public static function markerOf(string $php): ?array
    {
        if (preg_match('#^<\?php /\* ' . preg_quote(self::MARKER, '#') . ' (\{.*?\}) — #', $php, $m) !== 1) {
            return null;
        }
        $meta = json_decode($m[1], true);
        if (!is_array($meta)) {
            return null;
        }
        foreach (['src', 'hash', 'compiler', 'words', 'php'] as $key) {
            if (!isset($meta[$key]) || !is_string($meta[$key])) {
                return null;
            }
        }

        /** @var array{src: string, hash: string, compiler: string, words: string, php: string} $meta */
        return $meta;
    }
}
