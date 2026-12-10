# ReservationState

Selo que diz a quem presenteia se um desejo já foi escolhido.

## Props

- `state`: `chosen` (“Já foi escolhido”) | `mine` (compromisso de quem vê). `icon` opcional.
- `stage` (só `mine`): `reserved` (“Reservado por você”, padrão), `bought` (“Você marcou como comprado”), `delivered` (“Você marcou como entregue”). Com `stage`, o ícone aparece por padrão.
- `units` (só `mine`): acima de 1 acrescenta “· N unidades”.

Tipos completos: `ReservationStateProps` em `components/index.d.ts`.

## Regras

- **Quem recebe a lista nunca vê este componente.** Nenhum selo, contagem, avatar ou mudança de ordem que revele escolhas.
- Familiar autorizado: “Já foi escolhido”, em `state-neutral`, sem identidade de quem reservou.
- Quem reservou: “Reservado por você”, em `brand-blush`. Comprado e entregue são autodeclarados e privados de quem reservou (PRD 8.2); para os demais familiares continuam “Já foi escolhido”.
- O estado é garantido pelo backend e pela autorização. Esconder com CSS não protege nada.

## Em PHP

```php
echo '<div style="display:grid;gap:8px;max-width:320px">' . UI::reservationState(['state' => 'chosen']) . UI::reservationState(['state' => 'mine']) . UI::reservationState(['state' => 'mine', 'icon' => true]) . UI::reservationState(['state' => 'mine', 'stage' => 'bought', 'units' => 2]) . UI::reservationState(['state' => 'mine', 'stage' => 'delivered']) . '</div>';
```

Classes CSS: `components/bundle.css` (prefixo `al-`). Comportamento: `components/bundle.js` (`window.ALista`).
