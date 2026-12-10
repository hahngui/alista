# TextField

Campo de texto com rótulo permanente, ajuda, erro e máscaras brasileiras (moeda, data, hora, telefone, CEP, CPF/CNPJ, cartão).

## Props

- `label` (obrigatório), `name`, `id`, `value`, `type`, `placeholder`, `required`, `optional` (mostra “(opcional)”), `disabled`, `readonly`.
- `help` ou `error` (erro substitui a ajuda e marca `aria-invalid`).
- `mask`: `moeda` (R$ 0.000,00), `data` (dd/mm/aaaa), `hora` (00:00), `telefone` (+55 editável, 8 ou 9 dígitos), `cep`, `cpf-cnpj` (CPF até 11 dígitos; CNPJ numérico ou alfanumérico), `cartao`. A máscara define `inputmode`, `placeholder`, `maxlength` e formata o `value` inicial.
- No servidor, `ALista\Mask` converte de volta: `Mask::moedaParaFloat()`, `Mask::dataParaIso()`, `Mask::digits()`, e valida com `Mask::cpfValido()` / `Mask::cnpjValido()`.

Tipos completos: `TextFieldProps` em `components/index.d.ts`.

## Regras

- Altura `control-height-lg` (52 px), raio `radius-control`, borda `border`, fundo `surface`.
- A borda `border` é decorativa (1,37:1): o campo é reconhecido pelo rótulo fixo e, no foco, pelo anel `brand-plum`.
- Erro: borda de 2 px em `error`, ícone e mensagem que diz o que fazer. Nunca só cor.
- Placeholder é exemplo, não rótulo. Todo campo formatado usa `mask`.

## Em PHP

```php
echo '<div style="display:grid;grid-template-columns:1fr 1fr;gap:20px 16px">';
echo UI::textField(['label' => 'Nome do desejo', 'name' => 'nome', 'placeholder' => 'Ex.: fone de ouvido', 'required' => true]);
echo UI::textField(['label' => 'Link do produto', 'name' => 'link', 'type' => 'url', 'value' => 'loja', 'error' => 'Cole um link completo, começando com https://', 'optional' => true]);
echo UI::textField(['label' => 'Faixa de preço', 'name' => 'preco', 'mask' => 'moeda', 'value' => 249.9, 'help' => 'Ajuda quem vai presentear.']);
echo UI::textField(['label' => 'Data do aniversário', 'name' => 'data', 'mask' => 'data', 'value' => '27091995']);
echo UI::textField(['label' => 'WhatsApp', 'name' => 'telefone', 'mask' => 'telefone', 'value' => '47999998888']);
echo UI::textField(['label' => 'CEP de entrega', 'name' => 'cep', 'mask' => 'cep', 'value' => '88010400', 'optional' => true]);
echo UI::textField(['label' => 'CPF ou CNPJ', 'name' => 'documento', 'mask' => 'cpf-cnpj', 'value' => '12ABC34501DE35']);
echo UI::textField(['label' => 'Horário da festa', 'name' => 'hora', 'mask' => 'hora', 'value' => '1930']);
echo '</div>';
```

Classes CSS: `components/bundle.css` (prefixo `al-`). Comportamento: `components/bundle.js` (`window.ALista`).
