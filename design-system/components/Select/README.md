# Select

Lista de opções nativa, com o mesmo visual dos campos.

## Props

- `label`, `name`, `options` (`[valor => rótulo]` ou lista de rótulos), `value`, `placeholder` (opção vazia desativada), `help`, `error`, `required`.

Tipos completos: `SelectProps` em `components/index.d.ts`.

## Regras

- Use para 4 a 12 opções. Até 3 opções visíveis, prefira `Chip` com `single`; mais de 12, um campo de busca.
- Seta em `brand-plum` desenhada no fundo; o controle continua nativo para leitores de tela e teclado.

## Em PHP

```php
echo '<div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;max-width:620px">';
echo UI::select(['label' => 'Ocasião', 'name' => 'ocasiao', 'placeholder' => 'Escolha', 'options' => ['aniversario' => 'Aniversário', 'natal' => 'Natal', 'casamento' => 'Casamento', 'outro' => 'Outro']]);
echo UI::select(['label' => 'Prioridade', 'name' => 'prioridade', 'value' => 'media', 'options' => ['alta' => 'Quero muito', 'media' => 'Gostaria', 'baixa' => 'Se sobrar']]);
echo '</div>';
```

Classes CSS: `components/bundle.css` (prefixo `al-`). Comportamento: `components/bundle.js` (`window.ALista`).
