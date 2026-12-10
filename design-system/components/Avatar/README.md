# Avatar

Avatar com inicial (ou foto autorizada) em três tamanhos.

## Props

- `name` (gera a inicial e o rótulo), `initial`, `image`, `size`: `sm` (32) | `md` (44) | `lg` (64), `decorative`.
- Empilhe com `<span class="al-avatars">`.

Tipos completos: `AvatarProps` em `components/index.d.ts`.

## Regras

- Fundo `brand-blush`, letra `brand-plum` peso 700.
- Nunca mostre o avatar de quem reservou um desejo, nem pilhas de avatares ao lado de desejos.

## Em PHP

```php
echo '<div style="display:flex;gap:16px;align-items:center">';
echo UI::avatar(['name' => 'Marina', 'size' => 'sm']) . UI::avatar(['name' => 'Marina']) . UI::avatar(['name' => 'Família Oliveira', 'size' => 'lg']);
echo '<span class="al-avatars">' . UI::avatar(['name' => 'Ana', 'size' => 'sm']) . UI::avatar(['name' => 'Bruno', 'size' => 'sm']) . UI::avatar(['name' => 'Carla', 'size' => 'sm']) . '</span>';
echo '</div>';
```

Classes CSS: `components/bundle.css` (prefixo `al-`). Comportamento: `components/bundle.js` (`window.ALista`).
