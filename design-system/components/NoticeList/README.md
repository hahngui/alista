# NoticeList

Central de avisos: convites, ocasiões, preços, mudanças em desejos, coletivos, amigo-secreto e perguntas.

## Props

- `items`: `NoticeItemProps[]` (`title`, `text`, `category`, `unread`, `time`, `href`).
- `emptyTitle`, `emptyText` para o estado vazio.
- Item avulso: `UI::noticeItem()`.

Tipos completos: `NoticeListProps` em `components/index.d.ts`.

## Regras

- Aviso nunca revela reserva, coletivo ou sorteio ao destinatário. Recebimento diz só que “houve registro de recebimento” (PRD 8.4).
- Não lido tem ponto, ícone em rosa, título em ameixa e o texto oculto “Novo:” para leitor de tela.

## Em PHP

```php
echo '<div style="max-width:390px">' . UI::noticeList(['items' => [['title' => 'O preço do fone caiu', 'text' => 'Agora R$ 349,00 na Loja A.', 'category' => 'price', 'unread' => true, 'time' => 'Há 2 horas', 'href' => '#'], ['title' => 'Aniversário do Theo em 3 dias', 'category' => 'occasion', 'time' => 'Ontem', 'href' => '#'], ['title' => 'Ana aprovou sua entrada na Família Oliveira', 'category' => 'invite', 'time' => 'Segunda']]]) . '</div>';
```

Classes CSS: `components/bundle.css` (prefixo `al-`). Comportamento: `components/bundle.js` (`window.ALista`).
