# ReservationState

Selo que diz a quem presenteia se um desejo já foi escolhido.

## Props

- `state`: `chosen` (“Já foi escolhido”) | `mine` (“Reservado por você”). `icon` opcional.

Tipos completos: `ReservationStateProps` em `components/index.d.ts`.

## Regras

- **Quem recebe a lista nunca vê este componente.** Nenhum selo, contagem, avatar ou mudança de ordem que revele escolhas.
- Familiar autorizado: “Já foi escolhido”, em `state-neutral`, sem identidade de quem reservou.
- Quem reservou: “Reservado por você”, em `brand-blush`.
- O estado é garantido pelo backend e pela autorização. Esconder com CSS não protege nada.

## Em PHP

```php
echo '<div style="display:grid;gap:8px;max-width:320px">' . UI::reservationState(['state' => 'chosen']) . UI::reservationState(['state' => 'mine']) . UI::reservationState(['state' => 'mine', 'icon' => true]) . '</div>';
```

Classes CSS: `components/bundle.css` (prefixo `al-`). Comportamento: `components/bundle.js` (`window.ALista`).
