# FavoriteButton

Coração de favorito pessoal: contorno quando desligado, preenchido quando ligado.

## Props

- `itemName` (entra no rótulo acessível “Favoritar …”), `pressed`, `name`/`value` para enviar em formulário.

Tipos completos: `FavoriteButtonProps` em `components/index.d.ts`.

## Regras

- Favorito é pessoal e **não significa reserva**.
- Área de toque 48 px, ícone 24 px em `brand-plum`; o estado vem de `aria-pressed`.

## Em PHP

```php
echo '<div style="display:flex;gap:8px">' . UI::favoriteButton(['itemName' => 'Fone de ouvido']) . UI::favoriteButton(['itemName' => 'Livro', 'pressed' => true]) . '</div>';
```

Classes CSS: `components/bundle.css` (prefixo `al-`). Comportamento: `components/bundle.js` (`window.ALista`).
