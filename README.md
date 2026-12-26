# luany/lphp — PHP em português (experimental)

[![Packagist](https://img.shields.io/packagist/v/luany/lphp)](https://packagist.org/packages/luany/lphp) [![CI](https://github.com/luany-ecosystem/luany-lphp/actions/workflows/ci.yml/badge.svg)](https://github.com/luany-ecosystem/luany-lphp/actions/workflows/ci.yml) [![PHP](https://img.shields.io/packagist/dependency-v/luany/lphp/php)](https://packagist.org/packages/luany/lphp) [![License](https://img.shields.io/packagist/l/luany/lphp)](LICENSE)

**Documentação:** [docs.luany.dev](https://docs.luany.dev/pt) (português · English)

> **Experimental (0.x).** É a camada L4 do "Luany em Português": um modo de ensino e aprendizagem. O vocabulário ainda pode crescer; a L4 só passa a oficial com a extensão do VS Code integrada e o guia escrito.

**O essencial, antes de tudo:**

1. **Cada `.lphp` gera um `.php` ao lado** (`SessaoControlador.lphp` → `SessaoControlador.php`). O PHP, o Composer, o editor e o depurador trabalham sobre esse `.php`.
2. **O `.php` gerado vai para o git e não se edita.** Assim o deploy por `git pull` ou FTP funciona sem nenhum passo de compilação no servidor. A linha 1 de cada ficheiro gerado diz `/* @lphp … — gerado a partir do .lphp, não editar */`; uma edição feita à mão perde-se na compilação seguinte.
3. **Um hook de pre-commit protege quem não tem CI:** recusa o commit se algum `.php` gerado estiver desatualizado, vazio ou em falta. O `luany compilar` instala-o; também se instala com `lphp hook`.

```php
<?php

namespace App\Controllers;

classe Encomenda estende Controller
{
    publico funcao total(array $itens): float
    {
        $total = 0.0;
        paracada ($itens como $item) {
            se ($item['qtd'] <= 0) {
                continuar;
            }
            $total += $item['preco'] * $item['qtd'];
        }

        retornar $total;
    }
}
```

## Instalar

```bash
composer require luany/lphp
```

Com a [Luany CLI](https://github.com/luany-ecosystem/luany-cli): `luany compilar` compila o projeto e o `luany dev` compila cada `.lphp` ao gravar. Sem a CLI:

```bash
vendor/bin/lphp compile app routes          # compila (só o que mudou)
vendor/bin/lphp compile --check app routes  # para o CI: falha se algum .php estiver desatualizado, vazio ou em falta
vendor/bin/lphp watch app                   # recompila a cada gravação
vendor/bin/lphp hook                        # instala o pre-commit
```

## Como funciona

- O compilador lê o `.lphp` com o tokenizer do próprio PHP (`token_get_all`) e troca só as palavras portuguesas pela palavra-chave do PHP. Strings, comentários, heredocs e palavras-chave inglesas ficam intactos — o inglês continua válido dentro de um `.lphp`.
- **Nenhuma linha muda de sítio:** os erros do PHP, o PHPStan e o Xdebug apontam para a mesma linha do `.lphp`. As mensagens de compilação usam as palavras escritas (`unexpected token "retornar", expecting "funcao"`).
- Maiúsculas e acentos não contam: `senão`, `SENAO` e `senao` são a mesma palavra.
- **Nunca se traduz** depois de `->`, `?->`, `::` ou `como`, antes de `::` (um nome de classe — exceto `estatico::`, que é `static::`), como nome declarado por `funcao`, `constante`, `classe`… nem como argumento nomeado (`f(novo: 1)`).
- As palavras do vocabulário passam a ser **reservadas** dentro de um `.lphp`.

## Vocabulário

| PHP | Português | | PHP | Português |
|---|---|---|---|---|
| `if` / `elseif` / `else` | `se` / `senaose` / `senao` | | `class` | `classe` |
| `foreach` … `as` | `paracada` … `como` | | `extends` / `implements` | `estende` / `implementa` |
| `for` / `while` / `do` | `para` / `enquanto` / `fazer` | | `new` | `novo` |
| `switch` / `case` / `default` | `escolher` / `caso` / `padrao` | | `public` / `protected` / `private` | `publico` / `protegido` / `privado` |
| `break` / `continue` | `interromper` / `continuar` | | `static` / `abstract` | `estatico` / `abstrato` |
| `return` | `retornar` | | `const` | `constante` |
| `function` | `funcao` | | `use` | `usar` |
| `match` | `corresponder` | | `echo` | `escrever` |
| `try` / `catch` / `finally` | `tentar` / `capturar` / `finalmente` | | `instanceof` | `instanciade` |
| `throw` | `lancar` | | `readonly` | `apenasleitura` (ou `somenteleitura`) |
| `__construct` | `__construtor` | | | |

Ficam em inglês: `true`, `false`, `null`, os tipos (`int`, `string`, `array`…), `fn`, `final`, `interface`, `trait`, `namespace` e os outros métodos mágicos (`__toString`, `__get`…). Um método começado por `__` que o PHP não conhece dá um aviso.

## Produção

- **Caminho oficial:** o `.php` gerado vai para o git (acima). O `luany compilar --check` no CI é a segunda barreira, depois do hook.
- **Alternativa para equipas com CI/CD:** deixar os `.php` gerados fora do git e compilar no deploy (`vendor/bin/lphp compile app routes` no passo de build). Exige um passo de build em todos os ambientes.

## Windows

O hook corre no Git que fizer o commit. No Git do Windows (por exemplo, os commits feitos no VS Code), se o `php` não estiver no PATH, o hook **avisa e deixa passar** o commit sem verificar. Para a proteção completa, junte a pasta do PHP ao PATH do Windows (por exemplo `C:\xampp\php`). A extensão do VS Code compila ao gravar, por isso na prática o `.php` fica atualizado; o CI continua a ser a barreira final.

## Licença

MIT

---

**English:** `luany/lphp` compiles `.lphp` files (PHP with Portuguese keywords) into the `.php` file next to them, token by token, keeping every line in place. The generated `.php` is committed and never edited by hand; a pre-commit hook refuses commits with an outdated, empty or missing one. Experimental (0.x).
