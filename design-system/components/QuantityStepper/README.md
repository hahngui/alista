# QuantityStepper

Campo de quantidade com botões − e +, de 1 a 99 unidades.

## Props

- `name`, `value`, `label` (padrão “Quantidade”).
- `min` (padrão 1) e `max` (padrão 99, limite do PRD 8.1).
- `help`, `error`, `disabled`.

Tipos completos: `QuantityStepperProps` em `components/index.d.ts`.

## Regras

- Sem JavaScript continua um `input type=number` com min e max; o servidor valida de novo.
- Os botões têm 48 px e nome acessível (“Diminuir”, “Aumentar”). O botão fica desabilitado no limite.
- Use para quantidade pedida (dono) e para quantas unidades reservar (familiar).

## Em PHP

```php
echo '<div style="max-width:390px">' . UI::quantityStepper(['name' => 'quantidade', 'value' => 2, 'help' => 'De 1 a 99 unidades.']) . '</div>';
```

Classes CSS: `components/bundle.css` (prefixo `al-`). Comportamento: `components/bundle.js` (`window.ALista`).
