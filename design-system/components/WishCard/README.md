# WishCard

Cartão de um desejo; o rodapé muda conforme quem está vendo, e a regra de privacidade fica dentro do componente.

## Props

- `title` (obrigatório), `description`, `thumb` (ícone `produto-*`) ou `image` (URL de foto própria/licenciada), `href`.
- `role`: `owner` (dono da lista) | `giver` (quem presenteia).
- `state` (só `giver`): `free` → botão “Vou dar esse!”, `chosen` → “Já foi escolhido”, `mine` → “Reservado por você”. Para `owner` o estado é **ignorado** e o rodapé é sempre “Ver detalhes ›”.
- Quantidades (PRD 8.1): `requested` (unidades pedidas). `owner` vê “N pedidas · M recebidas” com `received`, nunca disponibilidade. `giver` com `state: free` e `requested > 1` vê “Restam N unidades” a partir de `available` (calculado no servidor).
- `stage` e `units` (só `giver` com `state: mine`) repassam a etapa do compromisso para ReservationState.
- `favorite` (bool) liga o coração. `id` + `reserveName` fazem o botão enviar o formulário.
- `UI::wishList(['role', 'items'])` monta a lista (`<ul>`).

Tipos completos: `WishCardProps` em `components/index.d.ts`.

## Regras

- Contorno `border`, fundo `surface`, padding e gap `space-12`, cantos de 18 px (kit do produto).
- Nomes nunca truncados à força. A ordem da lista nunca muda por causa de reservas.
- Para o dono, nunca envie `available`, `stage` ou `units`: o componente ignora, mas o dado nem deve sair do servidor.
- Monte os dados no backend já filtrados pelo papel: o componente é a segunda barreira, não a primeira.

## Em PHP

```php
echo '<div style="max-width:360px">' . UI::wishList(['role' => 'giver', 'items' => [
    ['title' => 'Fone de ouvido', 'description' => 'Sem fio · cor neutra', 'thumb' => 'produto-fone', 'state' => 'mine'],
    ['title' => 'Livro', 'description' => 'Romance ou ficção', 'thumb' => 'produto-livro', 'state' => 'chosen'],
    ['title' => 'Caneca', 'description' => 'Cerâmica artesanal', 'thumb' => 'produto-caneca', 'favorite' => false, 'reserveAttrs' => ['data-al-reserve-demo' => true]],
]]) . '</div>';
```

Classes CSS: `components/bundle.css` (prefixo `al-`). Comportamento: `components/bundle.js` (`window.ALista`).
