# Button

Botão de ação: primário em coral de ação ou secundário com contorno ameixa.

## Props

- `label` (obrigatório), `variant`: `primary` | `secondary`.
- `size`: `md` | `compact` (44 px, dentro de cartões). `block` para largura total.
- `icon` / `iconEnd`: nome de ícone. `href` vira link com cara de botão. `type`, `name`, `value`, `disabled`, `attrs`.

Tipos completos: `ButtonProps` em `components/index.d.ts`.

## Regras

- Primário sempre em `brand-action` com texto `surface` (5,66:1); hover em `brand-action-hover`. Nunca `brand-coral` como fundo.
- Um primário por bloco. Rótulos curtos, com verbo: “Adicione um desejo”, “Vou dar esse!”.
- Altura mínima `touch-target`; raio `radius-control`; texto no estilo `button`.
- “Vou dar esse!” só aparece para quem presenteia, nunca para o dono da lista.

## Em PHP

```php
echo '<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">';
echo UI::button(['label' => 'Vou dar esse!']);
echo UI::button(['label' => 'Ver detalhes', 'variant' => 'secondary']);
echo UI::button(['label' => 'Compartilhar', 'variant' => 'secondary', 'icon' => 'share-2']);
echo UI::button(['label' => 'Indisponível', 'disabled' => true]);
echo '</div><div style="max-width:340px;margin-top:12px">';
echo UI::button(['label' => 'Novo desejo', 'icon' => 'plus', 'block' => true]);
echo '</div>';
```

Classes CSS: `components/bundle.css` (prefixo `al-`). Comportamento: `components/bundle.js` (`window.ALista`).
