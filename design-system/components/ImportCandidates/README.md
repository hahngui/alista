# ImportCandidates

Escolha entre vários produtos encontrados numa importação.

## Props

- `items`: `[{value, title, meta, image|thumb, checked}]`.
- `name` (padrão `candidato`), `label` (padrão “Qual destes?”).

Tipos completos: `ImportCandidatesProps` em `components/index.d.ts`.

## Regras

- Rádios nativos dentro de cartões; o cartão inteiro é clicável e mostra foco.
- `meta` traz preço na moeda de origem e loja; nunca converta moeda.

## Em PHP

```php
echo '<div style="max-width:390px">' . UI::importCandidates(['items' => [['title' => 'Fone sem fio, preto', 'meta' => 'R$ 399,00 · Loja A', 'thumb' => 'produto-fone', 'checked' => true], ['title' => 'Fone sem fio, branco', 'meta' => 'US$ 79,00 · Loja B', 'thumb' => 'produto-fone']]]) . '</div>';
```

Classes CSS: `components/bundle.css` (prefixo `al-`). Comportamento: `components/bundle.js` (`window.ALista`).
