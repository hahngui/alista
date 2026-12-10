# IconButton

Botão só com ícone, para ações secundárias em barras e cartões.

## Props

- `icon` e `label` (obrigatórios; o label vira `aria-label`).
- `variant`: `plain` (padrão), `outline`, `filled`. `pressed` para botões liga/desliga.

Tipos completos: `IconButtonProps` em `components/index.d.ts`.

## Regras

- Área de toque de 48 px, círculo (`radius-pill`), ícone em `brand-plum`.
- Use só quando o ícone é inequívoco; na dúvida, `Button` com texto.

## Em PHP

```php
echo '<div style="display:flex;gap:8px;align-items:center">';
echo UI::iconButton(['icon' => 'share-2', 'label' => 'Compartilhar lista']);
echo UI::iconButton(['icon' => 'pencil', 'label' => 'Editar desejo', 'variant' => 'outline']);
echo UI::iconButton(['icon' => 'plus', 'label' => 'Novo desejo', 'variant' => 'filled']);
echo UI::iconButton(['icon' => 'bell', 'label' => 'Avisos']);
echo UI::iconButton(['icon' => 'ellipsis', 'label' => 'Mais opções']);
echo '</div>';
```

Classes CSS: `components/bundle.css` (prefixo `al-`). Comportamento: `components/bundle.js` (`window.ALista`).
