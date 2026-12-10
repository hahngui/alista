# ActingAs

Faixa que mostra em nome de qual perfil a pessoa está atuando, com o atalho para trocar. Substitui o seletor de papéis fictício.

## Props

- `name`: nome do perfil em uso.
- `kind`: `personal` (padrão) ou `managed` (perfil administrado).
- `responsible`: quem administra, só em `managed`.
- `switchHref` / `switchLabel`: página de troca de perfil (padrão “Trocar”).

Tipos completos: `ActingAsProps` em `components/index.d.ts`.

## Regras

- O papel de quem vê (dono, familiar, quem reservou) vem da autorização no servidor, nunca de um botão na tela. Por isso não existe mais seletor de perspectiva (PRD 4.1).
- Use no topo de Minha lista, do formulário de desejo e de qualquer ação feita em nome de um perfil administrado.
- Perfil administrado usa fundo creme para diferenciar sem depender só da cor: o texto “Perfil administrado por …” sempre aparece.

## Em PHP

```php
echo '<div style="display:grid;gap:12px;max-width:390px">' . UI::actingAs(['name' => 'Marina', 'switchHref' => '#']) . UI::actingAs(['name' => 'Theo', 'kind' => 'managed', 'responsible' => 'você', 'switchHref' => '#']) . '</div>';
```

Classes CSS: `components/bundle.css` (prefixo `al-`). Comportamento: `components/bundle.js` (`window.ALista`).
