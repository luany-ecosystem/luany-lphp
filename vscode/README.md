# Luany .lphp — prova de conceito

PHP com palavras-chave em português. O `.lphp` é compilado para o `.php` ao lado (enquanto escreve); o autocomplete, o "ir para a definição", as referências, o hover e os erros vêm do servidor de PHP que já usa (Intelephense ou Phpactor), sobre esse `.php`.

## No explorador

- Os `.lphp` têm ícone próprio: a marca Luany com "PT" em laranja.
- Os `.php` gerados ficam visíveis, em cinzento e com um "G": o servidor de linguagem de PHP (Intelephense, Phpactor) precisa de os indexar, e esconder ficheiros com `files.exclude` esconde-os também dele. Gravar uma edição feita à mão num `.php` gerado mostra um aviso: é reescrito a cada gravação do `.lphp`.
- No GitHub, `*.lphp linguist-language=PHP` no `.gitattributes` dá destaque de sintaxe de PHP aos `.lphp`.
