# LandingHero

Abertura da landing page com sobretítulo, título grande, texto, CTA e o ícone do app sobre ameixa.

## Props

- `eyebrow`, `title`, `text`, `cta` (props de `Button`), `image` (arquivo de `assets/`, padrão `app_arredondado.svg`), `imageAlt`.

Tipos completos: `LandingHeroProps` em `components/index.d.ts`.

## Regras

- Um título só, com o texto da marca. CTA em `brand-action`.
- Quadro visual em `brand-plum` com raio de 40 px (landing do kit); empilha abaixo de 760 px.

## Em PHP

```php
echo UI::landingHero();
```

Classes CSS: `components/bundle.css` (prefixo `al-`). Comportamento: `components/bundle.js` (`window.ALista`).
