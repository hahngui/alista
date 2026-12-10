# Chip

Chip de filtro ou categoria, alternável; em grupo com `UI::chips()`.

## Props

- `chip`: `label`, `selected`, `icon`, `name`, `value`, `single` (só um ligado por grupo).
- `chips`: `items` (lista de props de chip), `label` do grupo, `single`.

Tipos completos: `ChipProps` em `components/index.d.ts`.

## Regras

- Pílula (`radius-pill`), 40 px de altura com área de toque estendida a 48 px.
- Selecionado: `brand-plum` com texto `surface`. Filtros nunca escondem a regra de privacidade: não existe filtro “reservados” para o dono.

## Em PHP

```php
echo UI::chips(['label' => 'Filtrar desejos', 'items' => [
    ['label' => 'Todos', 'selected' => true],
    ['label' => 'Até R$ 100'],
    ['label' => 'Experiências'],
    ['label' => 'Livros'],
    ['label' => 'Favoritos', 'icon' => 'heart'],
]]);
```

Classes CSS: `components/bundle.css` (prefixo `al-`). Comportamento: `components/bundle.js` (`window.ALista`).
