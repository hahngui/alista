# Icon

Ícones de linha de 24 px com traço de 2 px e pontas redondas (Lucide 0.460.0), mais as ilustrações de produto do kit.

## Props

- `name`: um dos ícones listados (nomes Lucide) ou `produto-fone`, `produto-livro`, `produto-caneca`, `produto-presente`.
- `size` em px (padrão 24), `stroke` (padrão 2), `label` quando o ícone carrega sentido sozinho; sem `label` ele é decorativo.
- A cor vem do texto (`currentColor`).

Tipos completos: `IconProps` em `components/index.d.ts`.

## Regras

- Ícone sempre acompanha texto, exceto em `IconButton`, que exige `label`.
- Grade de 24 px (`icon-size`), traço 2 px; nas ilustrações de produto o traço sobe para 2,2 dentro de `al-thumb`.
- Precisa de outro ícone? Use o Lucide 0.460.0 (mesmo desenho) e acrescente em `UI::ICONS`.

## Em PHP

```php
$nomes = ['house', 'heart', 'users', 'plus', 'share-2', 'gift', 'link', 'check', 'x', 'chevron-right', 'chevron-left', 'chevron-down', 'search', 'lock', 'eye', 'eye-off', 'pencil', 'trash-2', 'bell', 'user', 'copy', 'calendar', 'settings', 'log-out', 'external-link', 'info', 'circle-check', 'triangle-alert', 'circle-alert', 'mail', 'message-circle', 'ellipsis', 'list', 'image', 'shopping-bag', 'arrow-left', 'filter'];
echo '<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(92px,1fr));gap:4px">';
foreach ($nomes as $n) {
    echo '<div style="display:grid;justify-items:center;gap:6px;padding:10px 4px;color:var(--brand-plum)">' . UI::icon($n)
       . '<span style="font-size:11px;line-height:14px;color:var(--text-secondary)">' . UI::e($n) . '</span></div>';
}
echo '</div>';
echo '<div style="display:flex;gap:12px;margin-top:12px">';
foreach (['produto-fone', 'produto-livro', 'produto-caneca', 'produto-presente'] as $n) {
    echo '<div class="al-thumb">' . UI::icon($n) . '</div>';
}
echo '</div>';
```

Classes CSS: `components/bundle.css` (prefixo `al-`). Comportamento: `components/bundle.js` (`window.ALista`).
