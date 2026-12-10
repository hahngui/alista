# Progress

Barra de progresso com o valor sempre escrito ao lado.

## Props

- `value`, `max`, `label` (nome acessível), `text` (ex.: “R$ 300,00 de R$ 500,00”).

Tipos completos: `ProgressProps` em `components/index.d.ts`.

## Regras

- `role=progressbar` com `aria-valuetext` quando houver `text`.
- Usada por CollectiveCard e SecretSantaCard; nunca mostre progresso de coletivo ao destinatário.

## Em PHP

```php
echo '<div style="max-width:390px">' . UI::progress(['label' => 'Combinado até agora', 'value' => 750, 'max' => 1200, 'text' => UI::money(750) . ' de ' . UI::money(1200)]) . '</div>';
```

Classes CSS: `components/bundle.css` (prefixo `al-`). Comportamento: `components/bundle.js` (`window.ALista`).
