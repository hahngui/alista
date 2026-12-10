# PrivacyNote

Nota curta com cadeado que lembra quem vê o quê.

## Props

- `text`.

Tipos completos: `PrivacyNoteProps` em `components/index.d.ts`.

## Regras

- 13 px em `text-secondary`, cadeado em `brand-plum`. Uma por tela, perto das ações de reserva.

## Em PHP

```php
echo UI::privacyNote(['text' => 'As escolhas não aparecem para Marina.']);
```

Classes CSS: `components/bundle.css` (prefixo `al-`). Comportamento: `components/bundle.js` (`window.ALista`).
