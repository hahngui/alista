# StepCard

Cartão de passo para landing e onboarding.

## Props

- `number`, `title`, `text`. Agrupe em `<div class="al-steps">`.

Tipos completos: `StepCardProps` em `components/index.d.ts`.

## Regras

- Número em círculo `brand-blush`; título `h3` em `brand-plum`.
- Textos da landing oficial; mantenha três passos.

## Em PHP

```php
echo '<div class="al-steps">';
echo UI::stepCard(['number' => 1, 'title' => 'Crie sua lista', 'text' => 'Adicione produtos, experiências e pequenas coisas que você adoraria ganhar.']);
echo UI::stepCard(['number' => 2, 'title' => 'Compartilhe', 'text' => 'Convide familiares e amigos para o seu grupo privado.']);
echo UI::stepCard(['number' => 3, 'title' => 'Preserve a surpresa', 'text' => 'Escolha um desejo. Os demais veem que ele já foi escolhido, sem saber por quem.']);
echo '</div>';
```

Classes CSS: `components/bundle.css` (prefixo `al-`). Comportamento: `components/bundle.js` (`window.ALista`).
