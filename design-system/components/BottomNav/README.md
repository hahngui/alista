# BottomNav

Navegação inferior com Início, Desejos e Grupos.

## Props

- `items`: `[{label, icon, href, current}]` (padrão: Início, Desejos, Grupos). `current` pelo rótulo.

Tipos completos: `BottomNavProps` em `components/index.d.ts`.

## Regras

- Ativo em `brand-plum` peso 700 e traço 2,4; inativos em `text-secondary`. Rótulo sempre visível.
- Cada item com pelo menos 48×48 px.

## Em PHP

```php
echo '<div style="max-width:390px;border:1px solid var(--border);border-radius:var(--radius-card);overflow:hidden">' . UI::bottomNav(['current' => 'Desejos']) . '</div>';
```

Classes CSS: `components/bundle.css` (prefixo `al-`). Comportamento: `components/bundle.js` (`window.ALista`).
