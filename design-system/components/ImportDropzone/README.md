# ImportDropzone

Entrada do cadastro: colar link, soltar ou escolher imagem, ou digitar à mão.

## Props

- `action`, `hidden` (CSRF e perfil), `manualHref`.
- `linkName` (padrão `link`), `fileName` (padrão `imagem`), `help`, `error`, `submitLabel`.

Tipos completos: `ImportDropzoneProps` em `components/index.d.ts`.

## Regras

- Um toque a partir de Minha lista (PRD 4.3). O formulário é `multipart/form-data` e funciona sem JS.
- O `alista.js` destaca a área ao arrastar, aceita arquivo solto e, se soltarem um link, preenche o campo de link.
- A busca acontece no servidor; o navegador nunca chama lojas nem APIs de IA.

## Em PHP

```php
echo '<div style="max-width:390px">' . UI::importDropzone(['manualHref' => '#']) . '</div>';
```

Classes CSS: `components/bundle.css` (prefixo `al-`). Comportamento: `components/bundle.js` (`window.ALista`).
