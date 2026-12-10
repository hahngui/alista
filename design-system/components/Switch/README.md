# Switch

Interruptor para preferências que valem na hora, sem botão de salvar.

## Props

- `label`, `name`, `checked`, `help`, `disabled`. É um checkbox com `role="switch"`.

Tipos completos: `SwitchProps` em `components/index.d.ts`.

## Regras

- Ligado: trilho `brand-plum` e bolinha `surface`; desligado: contorno e bolinha em `text-secondary`.
- Use para configurações. Para aceitar algo dentro de um formulário, `Checkbox`.

## Em PHP

```php
echo '<div style="max-width:440px">';
echo UI::switch(['label' => 'Mostrar faixa de preço', 'name' => 'mostrar_preco', 'checked' => true, 'help' => 'Ajuda quem vai presentear a escolher.']);
echo UI::switch(['label' => 'Avisar quando a lista for vista', 'name' => 'avisos']);
echo '</div>';
```

Classes CSS: `components/bundle.css` (prefixo `al-`). Comportamento: `components/bundle.js` (`window.ALista`).
