# FieldSource

Selo ao lado do rótulo dizendo de onde veio um valor preenchido automaticamente.

## Props

- `source`: `imported` (“Veio da loja”), `suggested` (“Sugestão, confira”) ou `check` (“Confira este campo”).
- `label` substitui o texto.

Tipos completos: `FieldSourceProps` em `components/index.d.ts`.

## Regras

- Use na revisão da importação, para o usuário corrigir o que veio errado (PRD 5.3).
- Ícone e palavra sempre juntos; nunca só cor.

## Em PHP

```php
echo '<p style="display:flex;gap:16px;flex-wrap:wrap">' . UI::fieldSource(['source' => 'imported']) . UI::fieldSource(['source' => 'suggested']) . UI::fieldSource(['source' => 'check']) . '</p>';
```

Classes CSS: `components/bundle.css` (prefixo `al-`). Comportamento: `components/bundle.js` (`window.ALista`).
