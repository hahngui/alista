# BottomNav

Navegação inferior com as cinco áreas do PRD: Início, Família, Minha lista, Vou presentear e Meu perfil.

## Props

- `hrefs`: `['Início' => '/', 'Família' => '/familia', ...]`, URL de cada área.
- `current`: rótulo da área atual.
- `items`: substitui as cinco áreas. Evite; a navegação principal é fixa (PRD 4.1). A lista oficial está em `UI::NAV_AREAS`.

Tipos completos: `BottomNavProps` em `components/index.d.ts`.

## Regras

- Ativo em `brand-plum` peso 700 e traço 2,4; inativos em `text-secondary`. Rótulo sempre visível.
- Cada item com pelo menos 48 px de altura; os cinco dividem a largura. Em 320 px o rótulo cai para 11 px e “Minha lista”/“Meu perfil” quebram em duas linhas, sem cortar palavra.
- Ícones: `house`, `users`, `list`, `gift`, `user`.
- O protótipo da marca tinha três abas (Início, Desejos, Grupos); o produto usa estas cinco.

## Em PHP

```php
echo '<div style="max-width:390px;border:1px solid var(--border);border-radius:var(--radius-card);overflow:hidden">' . UI::bottomNav(['current' => 'Minha lista', 'hrefs' => ['Início' => '/', 'Família' => '/familia', 'Minha lista' => '/lista', 'Vou presentear' => '/presentes', 'Meu perfil' => '/perfil']]) . '</div>';
```

Classes CSS: `components/bundle.css` (prefixo `al-`). Comportamento: `components/bundle.js` (`window.ALista`).
