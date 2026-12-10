# SecretSantaCard

Evento de amigo-secreto: convite, espera do sorteio, o próprio sorteado e o aviso de sorteio refeito.

## Props

- `title`, `state` (`invited`, `waiting`, `drawn`, `redrawn`), `date`, `budget`.
- `inviter`, `acceptBy`, `action` e `hidden` (convite vira form POST com `resposta=sim|nao`).
- `drawnName`, `drawnHref` (só o sorteado de quem vê); `organizer`, `confirmed`, `total`.

Tipos completos: `SecretSantaCardProps` em `components/index.d.ts`.

## Regras

- Cada pessoa vê só quem tirou; o organizador vê só quantos confirmaram, nunca a relação (PRD 12).
- O sorteado fica atrás de “Ver quem eu tirei” para não aparecer por cima do ombro.
- Sorteio refeito avisa que o resultado anterior não vale mais.

## Em PHP

```php
echo '<div style="display:grid;gap:16px;max-width:390px">' . UI::secretSantaCard(['title' => 'Natal da família', 'state' => 'invited', 'date' => '24/12', 'budget' => 'R$ 100,00', 'inviter' => 'Ana', 'acceptBy' => '15/12']) . UI::secretSantaCard(['title' => 'Natal da família', 'state' => 'drawn', 'date' => '24/12', 'drawnName' => 'Paulo', 'drawnHref' => '#', 'organizer' => true, 'confirmed' => 8, 'total' => 10]) . '</div>';
```

Classes CSS: `components/bundle.css` (prefixo `al-`). Comportamento: `components/bundle.js` (`window.ALista`).
