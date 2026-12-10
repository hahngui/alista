# AppHeader

Cabeçalho do app: marca e avatar na raiz, ou voltar e título nas telas internas.

## Props

- Raiz: `user` (nome para o avatar) ou `end` (HTML à direita).
- Interna: `title` e `backHref` (sem ele, volta pelo histórico).

Tipos completos: `AppHeaderProps` em `components/index.d.ts`.

## Regras

- Fundo `surface`, divisor `border`, 72 px de altura. Marca horizontal a 138 px (`logo-min-width`).

## Em PHP

```php
echo '<div style="display:grid;gap:12px;max-width:390px">';
echo '<div style="border:1px solid var(--border);border-radius:var(--radius-card);overflow:hidden">' . UI::appHeader(['user' => 'Marina']) . '</div>';
echo '<div style="border:1px solid var(--border);border-radius:var(--radius-card);overflow:hidden">' . UI::appHeader(['title' => 'Novo desejo', 'backHref' => '#']) . '</div>';
echo '</div>';
```

Classes CSS: `components/bundle.css` (prefixo `al-`). Comportamento: `components/bundle.js` (`window.ALista`).
