# Logo

Marca do A Lista renderizada a partir dos SVG exatos do brand kit, em todas as assinaturas e versões de cor.

## Props

- `layout`: `horizontal` (padrão), `vertical`, `descritor` (com “Seu app de desejos e presentes”), `simbolo` ou `micro` (24–32 px).
- `tone`: `cor` (padrão), `negativa`, `negativa-cor`, `mono-ameixa`, `mono-preto`. Vertical e descritor só existem em `cor`.
- `width` em px (ou unidade CSS). `label` para o texto alternativo (padrão “A Lista”); `label: null` deixa decorativo.
- `inline: false` troca o SVG embutido por `<img>` apontando para `assets/`.

Tipos completos: `LogoProps` em `components/index.d.ts`.

## Regras

- Versões `cor` e `mono-*` sobre `background` ou `surface`; versões `negativa*` só sobre `brand-plum` ou `dark-surface`.
- Largura mínima da horizontal: `logo-min-width` (138 px). Símbolo a partir de `symbol-min` (48 px); menor que isso, `micro`.
- Área de proteção de 20% da altura do símbolo em todos os lados. Não esticar, recolorir, aplicar sombra ou degradê.

## Em PHP

```php
echo '<div style="display:grid;grid-template-columns:1fr 1fr;gap:16px">';
echo '<div style="display:flex;flex-wrap:wrap;gap:28px;align-items:center;padding:24px;background:var(--background);border:1px solid var(--border);border-radius:var(--radius-card)">';
echo UI::logo(['layout' => 'horizontal']);
echo UI::logo(['layout' => 'simbolo']);
echo UI::logo(['layout' => 'micro']);
echo UI::logo(['layout' => 'vertical', 'width' => 96]);
echo UI::logo(['layout' => 'horizontal', 'tone' => 'mono-ameixa', 'width' => 138]);
echo '</div>';
echo '<div style="display:flex;flex-wrap:wrap;gap:28px;align-items:center;padding:24px;background:var(--brand-plum);border-radius:var(--radius-card)">';
echo UI::logo(['layout' => 'horizontal', 'tone' => 'negativa-cor']);
echo UI::logo(['layout' => 'horizontal', 'tone' => 'negativa']);
echo UI::logo(['layout' => 'simbolo', 'tone' => 'negativa-cor']);
echo UI::logo(['layout' => 'simbolo', 'tone' => 'negativa']);
echo '</div></div>';
echo '<div style="margin-top:16px">' . UI::logo(['layout' => 'descritor']) . '</div>';
```

Classes CSS: `components/bundle.css` (prefixo `al-`). Comportamento: `components/bundle.js` (`window.ALista`).
