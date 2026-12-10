# PerspectiveSwitch

Grupo de botões para escolher uma entre poucas opções, como a perspectiva de uma lista.

## Props

- `options` (`[valor => rótulo]`), `value` selecionado, `label` do grupo.

Tipos completos: `PerspectiveSwitchProps` em `components/index.d.ts`.

## Regras

- Selecionado em `brand-plum` com texto `surface`; demais em `surface` com borda `border`.
- Altura `touch-target`, raio `radius-control`. Para visões e filtros, não para navegação.

## Em PHP

```php
echo UI::perspectiveSwitch(['label' => 'Perspectiva', 'value' => 'owner', 'options' => ['owner' => 'Quem recebe', 'giver' => 'Familiar', 'mine' => 'Quem reservou']]);
```

Classes CSS: `components/bundle.css` (prefixo `al-`). Comportamento: `components/bundle.js` (`window.ALista`).
