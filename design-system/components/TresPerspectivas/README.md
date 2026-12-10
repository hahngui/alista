# TresPerspectivas

Tela de referência com a mesma lista vista por três papéis: AppHeader, WishCard, ReservationState, PrivacyNote, Button e BottomNav, montados por `UI::screen()`.

- **Quem recebe** vê os próprios desejos com “Ver detalhes ›” e “Novo desejo”. Nenhum sinal de reserva.
- **Familiar** vê “Vou dar esse!” nos livres e “Já foi escolhido” nos reservados, mais a nota de privacidade.
- **Quem reservou** vê “Reservado por você” no item que escolheu.

É documentação, não tela do app: no produto não existe seletor de papel. Cada pessoa vê só a própria visão, decidida pela autorização no servidor (PRD 4.1 e 17).

Use esta tela como contrato visual das regras de privacidade ao desenhar qualquer fluxo novo. Clique em “Vou dar esse!” para ver a troca de estado.

## Em PHP

```php
$itens = [
    ['title' => 'Fone de ouvido', 'description' => 'Sem fio · cor neutra', 'thumb' => 'produto-fone'],
    ['title' => 'Livro', 'description' => 'Romance ou ficção', 'thumb' => 'produto-livro'],
    ['title' => 'Caneca', 'description' => 'Cerâmica artesanal', 'thumb' => 'produto-caneca'],
];
$familiar = [['state' => 'free'], ['state' => 'chosen'], ['state' => 'free']];
$reservou = [['state' => 'mine'], ['state' => 'chosen'], ['state' => 'free']];
$mescla = fn (array $estados) => array_map(fn ($i, $e) => $i + $e + ['reserveAttrs' => ['data-al-reserve-demo' => true]], $itens, $estados);
$nota = UI::privacyNote(['text' => 'As escolhas não aparecem para Marina.']);
echo '<div style="display:grid;grid-template-columns:repeat(3,1fr);gap:24px">';
echo '<div>' . UI::eyebrow('Quem recebe') . '<div style="height:10px"></div>' . UI::screen(['title' => 'Minha lista', 'description' => 'Meus desejos e ideias de presente.',
    'content' => UI::wishList(['role' => 'owner', 'items' => $itens]) . '<div style="margin-top:16px">' . UI::button(['label' => 'Novo desejo', 'icon' => 'plus', 'block' => true]) . '</div>']) . '</div>';
echo '<div>' . UI::eyebrow('Familiar') . '<div style="height:10px"></div>' . UI::screen(['title' => 'Lista da Marina', 'description' => 'Ideias de presente para ela.',
    'content' => UI::wishList(['role' => 'giver', 'items' => $mescla($familiar)]) . '<div style="margin-top:16px">' . $nota . '</div>']) . '</div>';
echo '<div>' . UI::eyebrow('Quem reservou') . '<div style="height:10px"></div>' . UI::screen(['title' => 'Lista da Marina', 'description' => 'Ideias de presente para ela.',
    'content' => UI::wishList(['role' => 'giver', 'items' => $mescla($reservou)]) . '<div style="margin-top:16px">' . $nota . '</div>']) . '</div>';
echo '</div>';
```
