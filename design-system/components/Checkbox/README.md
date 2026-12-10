# Checkbox

Caixa de seleção para opções independentes, como “Já comprei”.

## Props

- `label`, `name`, `value` (padrão `1`), `checked`, `help`, `disabled`.

Tipos completos: `CheckboxProps` em `components/index.d.ts`.

## Regras

- Contorno em `text-secondary` (5,93:1), marcada em `brand-plum`. A linha toda é clicável e tem 48 px de altura.
- “Já comprei” é visível só para quem reservou.

## Em PHP

```php
echo '<div style="max-width:440px">';
echo UI::checkbox(['label' => 'Já comprei', 'name' => 'comprado', 'help' => 'Só você vê essa marcação.']);
echo UI::checkbox(['label' => 'Aceito presentes usados em bom estado', 'name' => 'usados', 'checked' => true]);
echo '</div>';
```

Classes CSS: `components/bundle.css` (prefixo `al-`). Comportamento: `components/bundle.js` (`window.ALista`).
