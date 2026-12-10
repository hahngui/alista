# TextArea

Campo de texto longo com contador de caracteres.

## Props

- `label`, `name`, `value`, `placeholder`, `rows` (padrão 4), `maxlength` (liga o contador), `help`, `error`, `required`, `optional`.

Tipos completos: `TextAreaProps` em `components/index.d.ts`.

## Regras

- Mesmo visual do `TextField`; altura mínima de 112 px, redimensionável na vertical.
- O contador mostra uso/limite à direita da ajuda.

## Em PHP

```php
echo '<div style="max-width:440px">' . UI::textArea(['label' => 'Observações', 'name' => 'obs', 'placeholder' => 'Cor, tamanho, onde encontrar…', 'maxlength' => 280, 'help' => 'Visível para quem vai presentear.', 'value' => 'Prefiro na cor areia.']) . '</div>';
```

Classes CSS: `components/bundle.css` (prefixo `al-`). Comportamento: `components/bundle.js` (`window.ALista`).
