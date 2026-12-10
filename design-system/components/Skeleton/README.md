# Skeleton

Cartões de carregamento no formato do `WishCard`.

## Props

- `count` (padrão 3), `label` acessível (padrão “Carregando desejos”).

Tipos completos: `SkeletonProps` em `components/index.d.ts`.

## Regras

- Brilho em `state-neutral` → `brand-cream`; parado com `prefers-reduced-motion`.
- Mostre só se a espera passar de 300 ms.

## Em PHP

```php
echo '<div style="max-width:360px">' . UI::skeletonCard(['count' => 3]) . '</div>';
```

Classes CSS: `components/bundle.css` (prefixo `al-`). Comportamento: `components/bundle.js` (`window.ALista`).
