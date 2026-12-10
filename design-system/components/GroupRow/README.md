# GroupRow

Linha de pessoa ou grupo com avatar, nome e contexto.

## Props

- `name`, `meta`, `image`, `href` (vira link com seta).

Tipos completos: `GroupRowProps` em `components/index.d.ts`.

## Regras

- Exemplos do kit (Marina, Família Oliveira) são fictícios; não use dados reais em materiais.

## Em PHP

```php
echo '<div style="display:grid;gap:4px;max-width:360px">';
echo UI::groupRow(['name' => 'Família Oliveira', 'meta' => 'Grupo privado · 6 pessoas', 'href' => '#']);
echo UI::groupRow(['name' => 'Marina', 'meta' => 'Lista com 12 desejos']);
echo '</div>';
```

Classes CSS: `components/bundle.css` (prefixo `al-`). Comportamento: `components/bundle.js` (`window.ALista`).
