# EmptyState

Tela sem conteúdo: símbolo em coral, título, uma frase e a ação primária.

## Props

- `title` (padrão “Sua lista começa aqui.”), `text`, `action` (props de `Button`).

Tipos completos: `EmptyStateProps` em `components/index.d.ts`.

## Regras

- Símbolo `simbolo_cor` a 76 px, decorativo. Título `h3` em `brand-plum`; frase `small` em `text-secondary`.
- Um único botão. Sem ilustrações extras nem emoji.

## Em PHP

```php
echo '<div style="max-width:360px;margin:auto;background:var(--surface);border:1px solid var(--border);border-radius:var(--radius-card)">'
   . UI::emptyState(['action' => ['label' => 'Novo desejo', 'icon' => 'plus']]) . '</div>';
```

Classes CSS: `components/bundle.css` (prefixo `al-`). Comportamento: `components/bundle.js` (`window.ALista`).
