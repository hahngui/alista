# CollectiveCard

Presente coletivo visto pelo coordenador, por um participante ou por um membro que ainda não participa.

## Props

- `title`, `role` (`coordinator`, `participant`, `member`), `status`, `recipient`, `deadline`.
- `goal` e `committed` em BRL; `mine` (participante); `participants` (coordenador); `coordinator` (nome).
- `pending` (pendência de devolução ou confirmação), `href`, `joinHref`, `privacy`.

Tipos completos: `CollectiveCardProps` em `components/index.d.ts`.

## Regras

- O destinatário nunca recebe este componente, nem por API (PRD 11.1). Administrador do grupo também não, se não participa.
- Participante vê a própria parte e quem coordena; a lista nominal dos outros não aparece.
- Dinheiro é registro manual: o app não processa pagamento.

## Em PHP

```php
echo '<div style="display:grid;gap:16px;max-width:390px">' . UI::collectiveCard(['title' => 'Bicicleta', 'role' => 'coordinator', 'recipient' => 'Marina', 'goal' => 1200, 'committed' => 750, 'participants' => 5, 'deadline' => '20/12', 'href' => '#']) . UI::collectiveCard(['title' => 'Bicicleta', 'role' => 'participant', 'recipient' => 'Marina', 'goal' => 1200, 'committed' => 750, 'mine' => 150, 'coordinator' => 'Ana', 'href' => '#']) . UI::collectiveCard(['title' => 'Bicicleta', 'role' => 'member', 'recipient' => 'Marina', 'coordinator' => 'Ana', 'joinHref' => '#']) . '</div>';
```

Classes CSS: `components/bundle.css` (prefixo `al-`). Comportamento: `components/bundle.js` (`window.ALista`).
