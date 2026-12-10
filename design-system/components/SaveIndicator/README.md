# SaveIndicator

Sinal de salvamento do rascunho: salvando, salvo, sem conexão ou erro.

## Props

- `state`: `saving`, `saved` (padrão), `offline` ou `error`.
- `text` substitui o texto.

Tipos completos: `SaveIndicatorProps` em `components/index.d.ts`.

## Regras

- `role=status` com `aria-live=polite`.
- Sem rede, diga que ainda não foi salvo (PRD 4.3); não guarde dados privados em cache compartilhado.

## Em PHP

```php
echo '<div style="display:grid;gap:8px">' . UI::saveIndicator(['state' => 'saving']) . UI::saveIndicator(['state' => 'saved']) . UI::saveIndicator(['state' => 'offline']) . UI::saveIndicator(['state' => 'error']) . '</div>';
```

Classes CSS: `components/bundle.css` (prefixo `al-`). Comportamento: `components/bundle.js` (`window.ALista`).
