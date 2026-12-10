# Link

Link de ação curto em ameixa, com seta opcional, como o “Ver detalhes ›” do cartão.

## Props

- `label`, `href`; `chevron` (padrão `true`).

Tipos completos: `LinkProps` em `components/index.d.ts`.

## Regras

- 14 px peso 600 em `brand-plum`; sublinha no hover.
- Para navegar. Ações que mudam dados usam `Button`.

## Em PHP

```php
echo '<div style="display:flex;gap:24px">' . UI::link(['label' => 'Ver detalhes']) . UI::link(['label' => 'Editar lista', 'chevron' => false]) . '</div>';
```

Classes CSS: `components/bundle.css` (prefixo `al-`). Comportamento: `components/bundle.js` (`window.ALista`).
