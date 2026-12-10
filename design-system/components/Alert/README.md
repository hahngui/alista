# Alert

Aviso dentro da página, em quatro tons: informativo, sucesso, atenção e erro.

## Props

- `message` (obrigatório), `title`, `tone`: `info` | `success` | `warning` | `error`, `dismissible`.

Tipos completos: `AlertProps` em `components/index.d.ts`.

## Regras

- Fundo suave (`state-neutral`, `success-soft`, `warning-soft`, `error-soft`) com ícone e título no tom; texto em `text`.
- Sempre ícone e palavra, nunca só cor. Erro e atenção usam `role="alert"`.
- Sem barra colorida lateral.

## Em PHP

```php
echo '<div style="display:grid;gap:10px;max-width:520px">';
echo UI::alert(['message' => 'Quem recebe a lista nunca vê o que já foi escolhido.']);
echo UI::alert(['tone' => 'success', 'title' => 'Desejo adicionado', 'message' => 'Ele já aparece para o seu grupo.']);
echo UI::alert(['tone' => 'warning', 'message' => 'Esse desejo está sem descrição. Detalhes ajudam a acertar no presente.']);
echo UI::alert(['tone' => 'error', 'title' => 'Não deu para salvar', 'message' => 'Confira sua conexão e tente de novo.', 'dismissible' => true]);
echo '</div>';
```

Classes CSS: `components/bundle.css` (prefixo `al-`). Comportamento: `components/bundle.js` (`window.ALista`).
