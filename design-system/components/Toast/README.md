# Toast

Aviso curto e temporário no rodapé da tela, em `dark-surface`.

## Props

- PHP (mensagem do servidor): `UI::toast(['message', 'tone' => 'neutral'|'success'|'error', 'action' => ['label','href']])`, dentro de `UI::toastRegion()`.
- JS: `ALista.toast('Mensagem', {tone: 'success', timeout: 4000})`.

Tipos completos: `ToastProps` em `components/index.d.ts`.

## Regras

- Uma frase, sem título. Some em 4 s; ação de desfazer quando a ação for destrutiva.
- Texto `surface` sobre `dark-surface` (15,6:1); ícone em `brand-blush`.

## Em PHP

```php
echo UI::toastRegion(['inline' => true, 'items' => [
    ['message' => 'Link copiado.', 'tone' => 'success'],
    ['message' => 'Desejo removido.', 'action' => ['label' => 'Desfazer', 'href' => '#']],
]]);
echo '<div style="margin-top:12px">' . UI::button(['label' => 'Mostrar aviso', 'variant' => 'secondary', 'attrs' => ['onclick' => "ALista.toast('Reservado. Só você sabe que vai dar esse presente.', {tone: 'success'})"]]) . '</div>';
```

Classes CSS: `components/bundle.css` (prefixo `al-`). Comportamento: `components/bundle.js` (`window.ALista`).
