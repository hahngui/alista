# PriceHistory

Preço atual, variação e histórico observado de uma oferta acompanhada.

## Props

- `points`: `[{date, amount|null}]`, do mais antigo ao mais novo; `null` marca falha de leitura.
- `currency` (padrão BRL, sem conversão), `target`, `store`, `checkedAt`.
- `stale`, `unavailable`, `paused`.

Tipos completos: `PriceHistoryProps` em `components/index.d.ts`.

## Regras

- Acompanhamento é privado: nunca aparece para o destinatário (PRD 14).
- Falha de leitura não apaga o último preço; marca desatualização.
- A tabela em “Ver histórico” é a informação acessível; o gráfico é decorativo.
- Formate valores com `UI::money($valor, $moeda)`.

## Em PHP

```php
echo '<div style="max-width:390px">' . UI::priceHistory(['points' => [['date' => '01/12', 'amount' => 420], ['date' => '03/12', 'amount' => 410], ['date' => '05/12', 'amount' => null], ['date' => '07/12', 'amount' => 399], ['date' => '09/12', 'amount' => 349]], 'store' => 'Loja A', 'checkedAt' => 'hoje às 9h', 'target' => 350]) . '</div>';
```

Classes CSS: `components/bundle.css` (prefixo `al-`). Comportamento: `components/bundle.js` (`window.ALista`).
