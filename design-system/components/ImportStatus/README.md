# ImportStatus

Situação da importação: processando, resultado parcial, vários candidatos, bloqueio, falha recuperável ou pronto.

## Props

- `state`: `processing`, `partial`, `multiple`, `blocked`, `failed` ou `done`.
- `title`, `message` substituem os textos padrão.
- `retryHref` (em `failed` e `blocked`) e `manualHref`.

Tipos completos: `ImportStatusProps` em `components/index.d.ts`.

## Regras

- Sempre ofereça um caminho: tentar de novo ou preencher à mão.
- `processing` usa `role=status` e avisa que o rascunho fica salvo.
- Não prometa preço ou disponibilidade: a IA não inventa ofertas (PRD 6).

## Em PHP

```php
echo '<div style="display:grid;gap:12px;max-width:390px">' . UI::importStatus(['state' => 'processing']) . UI::importStatus(['state' => 'partial']) . UI::importStatus(['state' => 'failed', 'retryHref' => '#', 'manualHref' => '#']) . '</div>';
```

Classes CSS: `components/bundle.css` (prefixo `al-`). Comportamento: `components/bundle.js` (`window.ALista`).
