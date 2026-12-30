<?php

namespace Luany\Lphp\Tests;

use Luany\Lphp\Builder;
use Luany\Lphp\CompileError;
use Luany\Lphp\Compiler;
use Luany\Lphp\Errors;
use Luany\Lphp\Vocabulary;
use PHPUnit\Framework\TestCase;

class CompilerTest extends TestCase
{
    private const FIXTURE = __DIR__ . '/fixtures/app/EncomendaControlador.lphp';

    private string $tmp;

    protected function setUp(): void
    {
        $this->tmp = sys_get_temp_dir() . '/lphp-' . bin2hex(random_bytes(4));
        mkdir($this->tmp);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->tmp));
    }

    private function compile(string $source): string
    {
        return (new Compiler())->compile($source, 'x.lphp')->php;
    }

    private static function withoutMarker(string $php): string
    {
        return (string) preg_replace('#^<\?php /\* @lphp .*? \*/#', '<?php', $php);
    }

    /** Criteria 1 and 2: the generated PHP is exactly the hand-written English file. */
    public function test_real_controller_compiles_to_the_english_php(): void
    {
        $php = (new Compiler())->compile((string) file_get_contents(self::FIXTURE), 'EncomendaControlador.lphp')->php;

        $this->assertSame((string) file_get_contents(__DIR__ . '/fixtures/expected/EncomendaControlador.php'), self::withoutMarker($php));
    }

    /**
     * Criterion 1 with the starter's own SessaoControlador (luany-starter 1.0):
     * the .lphp version compiles to the shipped file, byte for byte. The
     * starter's test suite also passes with the compiled file in place.
     */
    public function test_starter_controller_compiles_to_the_shipped_file(): void
    {
        $php = (new Compiler())->compile((string) file_get_contents(__DIR__ . '/fixtures/starter/SessaoControlador.lphp'), 'SessaoControlador.lphp')->php;

        $this->assertSame((string) file_get_contents(__DIR__ . '/fixtures/starter/SessaoControlador.expected.php'), self::withoutMarker($php));
    }

    /** Criterion 1: same behaviour as the English version. */
    public function test_same_result_as_the_php_version(): void
    {
        (new Builder())->toBuild(dirname(self::FIXTURE), $this->tmp . '/build');
        require_once dirname(self::FIXTURE) . '/Base.php';
        \Luany\Lphp\Autoloader::register($this->tmp . '/build');

        $c = new \Loja\Controllers\EncomendaControlador([
            ['nome' => 'Café', 'preco' => 100.0, 'qtd' => 2],
            ['nome' => 'Água', 'preco' => 50.0, 'qtd' => 0],
        ]);

        $this->assertSame(228.0, $c->total());
        $this->assertSame('pago', $c->estado(1));
        $this->assertSame('cancelado', $c->estado(3));
        $this->assertSame('Café, Água | 2 itens | 3 | Total: 228 — novo resumo, se quiser', $c->resumo());
        $this->assertTrue($c->com());
        $this->assertStringStartsWith('erro: Quantidade a mais', (new \Loja\Controllers\EncomendaControlador([['nome' => 'x', 'preco' => 1.0, 'qtd' => 500]]))->resumo());
    }

    /** Criterion 2: strings, comments, heredocs and names are never translated. */
    public function test_strings_comments_and_names_stay(): void
    {
        $php = $this->compile(<<<'LPHP'
<?php
// se novo retornar
/* paracada */
$a = 'se novo';
$b = "retornar {$x->novo()}";
$c = <<<TXT
se novo
TXT;
$d = $obj->novo() ?? $obj?->se ?? Classe::novo() ?? Classe::constante;
funcao novo() {}
funcao &se() {}
f(novo: 1, se: 2);
constante PARA = 1;
LPHP);

        foreach (["// se novo retornar", "/* paracada */", "'se novo'", '"retornar {$x->novo()}"', "se novo\nTXT", '$obj->novo()', '$obj?->se', 'Classe::novo()', 'Classe::constante', 'function novo()', 'function &se()', 'f(novo: 1, se: 2)', 'const PARA = 1'] as $kept) {
            $this->assertStringContainsString($kept, $php);
        }
    }

    /** Criterion 9 and the English-still-works rule. */
    public function test_an_anonymous_class_such_as_a_migration(): void
    {
        $php = $this->compile("<?php\nretornar novo classe estende Migration implementa A {\n};\n\$x = novo classe implementa A {};\n\$y = novo #[B] classe(1) estende C {};");
        $this->assertStringContainsString('return new class extends Migration implements A {', $php);
        $this->assertStringContainsString('new class implements A {}', $php);
        $this->assertStringContainsString('new #[B] class(1) extends C {}', $php);
        $this->assertStringContainsString('class Estende {}', $this->compile("<?php\nclasse Estende {}"));
        $this->assertStringContainsString('class Estende extends B {}', $this->compile("<?php\nclasse Estende estende B {}"));
    }

    /** Taken as an alias, "como protegido" would leave the method public. */
    public function test_a_trait_method_changes_its_visibility(): void
    {
        foreach (['publico' => 'public', 'Protegido' => 'protected', 'privado' => 'private'] as $word => $keyword) {
            $php = $this->compile("<?php\nclasse A { usar T { segredo como {$word}; T::outro como {$word} novo; } }");
            $this->assertStringContainsString("use T { segredo as {$keyword}; T::outro as {$keyword} novo; }", $php);
        }
        eval(substr($this->compile("<?php\ntrait LphpT { publico funcao segredo() {} }\nclasse LphpA { usar LphpT { segredo como protegido; } }"), 5));
        $this->assertTrue((new \ReflectionMethod('LphpA', 'segredo'))->isProtected());
        $this->assertFalse(method_exists('LphpA', 'protegido'));

        $this->expectException(CompileError::class); // seen, not silent
        $this->compile("<?php\nusar App\\X como Privado;");
    }

    public function test_a_keyword_after_a_member_with_the_name_of_a_keyword(): void
    {
        $php = $this->compile("<?php\nse (\$no->class instanciade Nome) {}\nparacada (\$a->as como \$b) {}\n\$c = \$d->function ?? novo E();\nescrever F::class; retornar;");
        $this->assertStringContainsString('if ($no->class instanceof Nome)', $php);
        $this->assertStringContainsString('foreach ($a->as as $b)', $php);
        $this->assertStringContainsString('$d->function ?? new E()', $php);
        $this->assertStringContainsString('echo F::class; return;', $php);
        $this->assertStringContainsString('as static::$x)', $this->compile("<?php\nparacada (\$a como estatico::\$x) {}"));
    }

    public function test_the_cases_of_an_enum_may_be_words_of_the_vocabulary(): void
    {
        $php = $this->compile("<?php\nenum Estado: string { caso Novo = 'n'; caso Privado = 'p'; }\nenum Cor { caso Padrao; }\nescolher (\$x) { caso Estado::Novo: interromper; caso novo A(): interromper; padrao: }");
        foreach (["case Novo = 'n';", "case Privado = 'p';", 'case Padrao;', 'case Estado::Novo: break;', 'case new A(): break;', 'default:'] as $part) {
            $this->assertStringContainsString($part, $php);
        }
    }

    /** Real PHP, written with every Portuguese word, compiles back to itself. */
    public function test_real_php_makes_the_round_trip(): void
    {
        $portuguese = [];
        foreach (Vocabulary::WORDS as $word => $keyword) {
            $portuguese[$keyword] ??= $word;
        }
        $keywords = array_map(static fn (string $k): int => constant('T_' . strtoupper($k)), array_keys($portuguese));
        $root     = dirname(__DIR__);
        $files    = 0;
        foreach (["{$root}/src", "{$root}/vendor/nikic/php-parser/lib", "{$root}/vendor/phpunit/phpunit/src"] as $directory) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)) as $file) {
                $source = (string) file_get_contents((string) $file);
                if (!str_ends_with((string) $file, '.php') || !str_starts_with($source, '<?php')) {
                    continue;
                }
                $written  = '';
                $reserved = false;
                $before   = '';
                foreach (token_get_all($source, TOKEN_PARSE) as $token) {
                    [$id, $text] = is_array($token) ? $token : [0, $token];
                    $reserved = $reserved || ($id === T_STRING && Vocabulary::keyword($text) !== null);
                    $written .= in_array($id, $keywords, true) && $before !== '::' && strtolower($text) === $text ? $portuguese[$text] : $text;
                    $before   = $text;
                }
                if (!$reserved) {
                    $this->assertSame($source, self::withoutMarker($this->compile($written)), (string) $file);
                    $files++;
                }
            }
        }
        $this->assertGreaterThan(300, $files);
    }

    public function test_case_accents_variants_and_english_keywords(): void
    {
        $expected = $this->compile("<?php\nif (\$a) { return 1; } else { return 2; }\n");

        foreach ([
            "<?php\nse (\$a) { retornar 1; } senao { retornar 2; }\n",
            "<?php\nSE (\$a) { RETORNAR 1; } SENÃO { Retornar 2; }\n",
            "<?php\nse (\$a) { return 1; } else { retornar 2; }\n",
        ] as $source) {
            $this->assertSame(self::withoutMarker($expected), self::withoutMarker($this->compile($source)));
        }
        $this->assertStringContainsString('readonly', $this->compile("<?php class A { somenteleitura int \$x; }"));
    }

    public function test_construtor_is_the_constructor_and_other_magic_names_warn(): void
    {
        $result = (new Compiler())->compile(
            "<?php\nclasse A estende B {\n    publico funcao __construtor() { pai(); parent::__construtor(); }\n    publico funcao __paraTexto(): string { retornar ''; }\n    publico funcao __toString(): string { retornar ''; }\n}\n",
            'a.lphp'
        );

        $this->assertStringContainsString('public function __construct()', $result->php);
        $this->assertStringContainsString('parent::__construct()', $result->php);
        $this->assertCount(1, $result->warnings, '__paraTexto warns, __toString does not');
        $this->assertSame(4, $result->warnings[0]['line']);
        $this->assertStringContainsString('__paraTexto()', $result->warnings[0]['message']);
    }

    /** Criterion 3: lines never move; errors point to the .lphp. */
    public function test_errors_point_to_the_lphp_line(): void
    {
        $source = (string) file_get_contents(self::FIXTURE);
        $php    = (new Compiler())->compile($source, 'EncomendaControlador.lphp')->php;
        $this->assertSame(substr_count($source, "\n"), substr_count($php, "\n"));

        copy(self::FIXTURE, $this->tmp . '/EncomendaControlador.lphp');
        (new Builder())->siblings($this->tmp);
        require_once dirname(self::FIXTURE) . '/Base.php';

        $code = (string) file_get_contents($this->tmp . '/EncomendaControlador.php');
        $code = str_replace('class EncomendaControlador', 'class EncomendaControladorSiblings', $code);
        file_put_contents($this->tmp . '/EncomendaControlador.php', $code);
        require $this->tmp . '/EncomendaControlador.php';

        $throwLine = 0;
        foreach (explode("\n", $source) as $n => $line) {
            if (str_contains($line, "'rebentou'")) {
                $throwLine = $n + 1;
            }
        }

        try {
            (new \Loja\Controllers\EncomendaControladorSiblings())->rebentar();
            $this->fail('no exception');
        } catch (\RuntimeException $e) {
            Errors::rewrite($e);
            $this->assertSame($this->tmp . '/EncomendaControlador.lphp', $e->getFile());
            $this->assertSame($throwLine, $e->getLine());
            $this->assertStringContainsString('EncomendaControlador.lphp(', Errors::trace(new \RuntimeException('x', 0, $e)) . $e->getFile() . '(');
        }
    }

    public function test_syntax_errors_report_the_lphp_line(): void
    {
        try {
            (new Compiler())->compile("<?php\n\nse (\$a)) {\n}\n", 'conta.lphp');
            $this->fail('no error');
        } catch (CompileError $e) {
            $this->assertSame('conta.lphp', $e->sourcePath);
            $this->assertSame(3, $e->sourceLine);
        }
    }

    public function test_syntax_errors_name_the_portuguese_word(): void
    {
        try {
            (new Compiler())->compile("<?php\nclasse A {\n    retornar \$x;\n}\n", 'a.lphp');
            $this->fail('no error');
        } catch (CompileError $e) {
            $this->assertStringContainsString('"retornar"', $e->getMessage());
            $this->assertStringNotContainsString('"return"', $e->getMessage());
            $this->assertStringContainsString('"funcao"', $e->getMessage(), 'the expected keyword in Portuguese too');
            $this->assertSame(3, $e->sourceLine);
        }
    }

    /** Criterion 6, option (a): sibling .php, cache, and no overwriting hand-written files. */
    public function test_sibling_autoload_cache_and_collision_guard(): void
    {
        file_put_contents($this->tmp . '/A.lphp', "<?php\nclasse A {}\n");
        $builder = new Builder();

        $this->assertCount(1, $builder->siblings($this->tmp));
        $this->assertSame([], $builder->siblings($this->tmp), 'unchanged: not recompiled');
        file_put_contents($this->tmp . '/A.lphp', "<?php\nclasse A { publico int \$x = 1; }\n");
        $this->assertCount(1, $builder->siblings($this->tmp), 'changed: recompiled');

        file_put_contents($this->tmp . '/E.php', '');
        file_put_contents($this->tmp . '/E.lphp', "<?php\nclasse E {}\n");
        $builder->siblings($this->tmp);
        $this->assertStringContainsString('class E', (string) file_get_contents($this->tmp . '/E.php'), 'an empty .php is regenerated');

        file_put_contents($this->tmp . '/B.php', "<?php class B {}\n");
        file_put_contents($this->tmp . '/B.lphp', "<?php\nclasse B {}\n");
        $this->expectException(CompileError::class);
        $builder->siblings($this->tmp);
    }

    public function test_check_mode_finds_stale_files_without_writing(): void
    {
        file_put_contents($this->tmp . '/A.lphp', "<?php\nclasse A {}\n");
        $builder = new Builder();

        $this->assertSame([$this->tmp . '/A.lphp'], $builder->stale($this->tmp), 'missing .php');
        $this->assertFileDoesNotExist($this->tmp . '/A.php');
        $builder->siblings($this->tmp);
        $this->assertSame([], $builder->stale($this->tmp));
        file_put_contents($this->tmp . '/A.lphp', "<?php\nclasse A { publico int \$x = 1; }\n");
        $this->assertCount(1, $builder->stale($this->tmp), 'changed .lphp');
    }

    public function test_a_hand_edited_generated_php_is_stale_and_gets_replaced(): void
    {
        file_put_contents($this->tmp . '/A.lphp', "<?php\nclasse A { publico funcao x(): int { retornar 1; } }\n");
        $builder = new Builder();
        $builder->siblings($this->tmp);
        $generated = (string) file_get_contents($this->tmp . '/A.php');

        file_put_contents($this->tmp . '/A.php', str_replace('return 1;', 'return 2;', $generated));
        $this->assertSame([$this->tmp . '/A.lphp'], $builder->stale($this->tmp), 'edited body, same marker');

        $this->assertSame([$this->tmp . '/A.lphp'], $builder->siblings($this->tmp), 'recompiled');
        $this->assertSame($generated, file_get_contents($this->tmp . '/A.php'), 'the hand edit is gone');
        $this->assertSame([], $builder->stale($this->tmp));

        // Only the PHP version in the marker differs (another machine): still up to date.
        file_put_contents($this->tmp . '/A.php', preg_replace('/"php":"[0-9.]+"/', '"php":"7.0"', $generated));
        $this->assertSame([], $builder->stale($this->tmp));
        $this->assertSame([], $builder->siblings($this->tmp));
    }

    public function test_check_treats_an_empty_php_as_stale(): void
    {
        file_put_contents($this->tmp . '/A.lphp', "<?php\nclasse A {}\n");
        file_put_contents($this->tmp . '/A.php', '');

        $this->assertSame([$this->tmp . '/A.lphp'], (new Builder())->stale($this->tmp));
    }

    public function test_pre_commit_hook_is_installed_once_and_keeps_an_existing_hook(): void
    {
        $this->assertSame('no-git', \Luany\Lphp\Hook::install($this->tmp));

        mkdir($this->tmp . '/.git/hooks', 0777, true);
        file_put_contents($this->tmp . '/.git/hooks/pre-commit', "#!/bin/sh\nnpm test\n");

        $this->assertSame('installed', \Luany\Lphp\Hook::install($this->tmp));
        $this->assertSame('unchanged', \Luany\Lphp\Hook::install($this->tmp));

        $hook = (string) file_get_contents($this->tmp . '/.git/hooks/pre-commit');
        $this->assertStringContainsString('npm test', $hook, 'the existing hook is kept');
        $this->assertSame(1, substr_count($hook, \Luany\Lphp\Hook::BEGIN));
        $this->assertStringContainsString('compile --check .', $hook);
    }

    /** Criterion 6, option (b): build directory + classmap. */
    public function test_build_directory_classmap(): void
    {
        mkdir($this->tmp . '/src/Sub', 0777, true);
        file_put_contents($this->tmp . '/src/Sub/C.lphp', "<?php\nnamespace App\\Sub;\nclasse C { publico funcao ola(): string { retornar 'olá'; } }\n");

        $map = (new Builder())->toBuild($this->tmp . '/src', $this->tmp . '/build');
        $this->assertArrayHasKey('App\\Sub\\C', $map);
        $this->assertFileExists($this->tmp . '/build/Sub/C.php');
        $this->assertFileDoesNotExist($this->tmp . '/src/Sub/C.php', 'source tree untouched');

        \Luany\Lphp\Autoloader::register($this->tmp . '/build');
        $this->assertSame('olá', (new \App\Sub\C())->ola());
    }

    public function test_column_map_for_the_editor(): void
    {
        $result = (new Compiler())->compile("<?php\nse (\$a) { retornar \$b; }\n", 'x.lphp');

        // "se ($a) { retornar $b; }": se → if keeps the length, retornar → return is 2 shorter.
        $this->assertSame(5, $result->toPhpColumn(2, 5), '$a does not move');
        $this->assertSame(11, $result->toPhpColumn(2, 11), 'the keyword itself starts at the same column');
        $this->assertSame(18, $result->toPhpColumn(2, 20), '$b moves 2 columns left');
    }
}
