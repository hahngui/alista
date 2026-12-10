# Tabs

Abas para alternar seções da mesma tela, com navegação por setas.

## Props

- `items`: `[{label, content (HTML), selected}]`; `label` do conjunto; `id` base opcional.

Tipos completos: `TabsProps` em `components/index.d.ts`.

## Regras

- Aba ativa em `brand-plum` peso 700 com barra de 3 px; inativas em `text-secondary`.
- Setas, Home e End movem entre abas (alista.js). Use para 2 a 5 seções; para navegar entre telas, `BottomNav`.

## Em PHP

```php
echo UI::tabs(['label' => 'Seções da lista', 'items' => [
    ['label' => 'Desejos', 'selected' => true, 'content' => '<p class="small" style="color:var(--text-secondary)">12 desejos na lista.</p>'],
    ['label' => 'Grupos', 'content' => '<p class="small" style="color:var(--text-secondary)">Família Oliveira e Amigos da faculdade.</p>'],
    ['label' => 'Configurações', 'content' => '<p class="small" style="color:var(--text-secondary)">Privacidade e avisos.</p>'],
]]);
```

Classes CSS: `components/bundle.css` (prefixo `al-`). Comportamento: `components/bundle.js` (`window.ALista`).
