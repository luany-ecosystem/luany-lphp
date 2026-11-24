<?php

namespace Loja\Controllers;

use Loja\Models\Produto;

/**
 * Um controlador "real": se, paracada, funcao, retornar, novo,
 * tentar/capturar — e um comentário com as palavras se, novo e retornar.
 */
final class EncomendaControlador extends ControladorBase implements Resumivel
{
    public const IVA = 0.14;
    private readonly array $itens;

    public function __construct(array $itens = [])
    {
        $this->itens = $itens;
    }

    public static function novo(array $itens): static
    {
        return new static($itens);
    }

    public function total(): float
    {
        $total = 0.0;
        foreach ($this->itens as $item) {
            if ($item['qtd'] <= 0) {
                continue;
            } else if ($item['qtd'] > 100) {
                throw new \InvalidArgumentException("Quantidade a mais: se for preciso, divida a encomenda.");
            } else {
                $total += $item['preco'] * $item['qtd'];
            }
        }

        return round($total * (1 + static::IVA), 2);
    }

    public function estado(int $codigo): string
    {
        $texto = match (true) {
            $codigo === 1 => 'pago',
            $codigo === 2 => 'enviado',
            default        => 'pendente',
        };

        switch ($codigo) {
            case 3:
                $texto = 'cancelado';
                break;
            default:
                break;
        }

        return $texto;
    }

    public function resumo(): string
    {
        try {
            $total = $this->total();
        } catch (\InvalidArgumentException $e) {
            return 'erro: ' . $e->getMessage();
        } finally {
            $contados = count($this->itens);
        }

        $linhas = array_map(function (array $i) use ($total): string {
            return $i['nome'];
        }, $this->itens);

        $n = 0;
        do {
            $n++;
        } while ($n < 3);

        $html = <<<HTML
        <p>Total: {$total} — novo resumo, se quiser</p>
        HTML;

        return implode(', ', $linhas) . " | {$contados} itens | {$n} | " . trim(strip_tags($html));
    }

    public function com(): bool
    {
        // ->novo() e chamadas com argumentos nomeados ficam intactos
        return $this instanceof Resumivel && self::novo(itens: []) instanceof self;
    }

    public function rebentar(): void
    {
        throw new \RuntimeException('rebentou');
    }
}
