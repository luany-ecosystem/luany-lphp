# Luany .lphp — prova de conceito

PHP com palavras-chave em português. O `.lphp` é compilado para o `.php` ao lado (enquanto escreve); o autocomplete, o "ir para a definição", as referências, o hover e os erros vêm do servidor de PHP que já usa (Intelephense ou Phpactor), sobre esse `.php`.

## No explorador

- Os `.lphp` têm ícone próprio: a marca Luany com "PT" em laranja.
- Os `.php` gerados ficam escondidos quando existe um `.lphp` com o mesmo nome (`files.exclude` com `"when": "$(basename).lphp"`). Continuam no disco para o PHP, o Composer e o servidor de linguagem. Não se editam à mão: são reescritos a cada gravação do `.lphp`.
- No GitHub, `*.lphp linguist-language=PHP` no `.gitattributes` dá destaque de sintaxe de PHP aos `.lphp`.
