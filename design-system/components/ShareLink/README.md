# ShareLink

Link do convite com botão Copiar; ao copiar, um toast confirma.

## Props

- `url`, `label` (padrão “Link do convite”), `help`, `buttonLabel` (padrão “Copiar”), `copiedMessage` (padrão “Link copiado.”).

Tipos completos: `ShareLinkProps` em `components/index.d.ts`.

## Regras

- Convites não mostram desejos nem dados privados; o texto de ajuda reforça isso.
- O campo é somente leitura em `state-neutral`.

## Em PHP

```php
echo '<div style="max-width:480px">' . UI::shareLink(['label' => 'Link do convite', 'url' => 'https://alista.com.br/c/familia-oliveira', 'help' => 'Quem entrar pelo link vê a lista, nunca as reservas.']) . '</div>';
```

Classes CSS: `components/bundle.css` (prefixo `al-`). Comportamento: `components/bundle.js` (`window.ALista`).
