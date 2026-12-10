# Dialog

Diálogo de confirmação sobre um véu, para decisões que mudam o que outras pessoas veem.

## Props

- `id`, `title`, `text` ou `content` (HTML), `confirm` (props de botão), `cancelLabel`, `action` (URL: envia por POST; sem ela, `method="dialog"`), `hidden` (inputs ocultos), `open`.
- Abra com `data-al-dialog-open="id"` em qualquer botão ou `ALista.open('id')`.

Tipos completos: `DialogProps` em `components/index.d.ts`.

## Regras

- Use para reservar, cancelar reserva e excluir. Não use para avisos: isso é `Alert` ou `Toast`.
- Título em `h3` `brand-plum`; botões lado a lado, confirmação à direita. Véu em `overlay`.
- O texto explica a consequência para as outras pessoas.

## Em PHP

```php
echo '<div class="al-dialog-demo">' . UI::dialog([
    'id' => 'confirmar-reserva', 'open' => true,
    'title' => 'Vou dar esse!',
    'text' => 'Fone de ouvido fica reservado por você. Marina não vai saber, e os outros familiares veem “Já foi escolhido”.',
    'confirm' => ['label' => 'Confirmar reserva'],
    'cancelLabel' => 'Agora não',
]) . '</div>';
```

Classes CSS: `components/bundle.css` (prefixo `al-`). Comportamento: `components/bundle.js` (`window.ALista`).
