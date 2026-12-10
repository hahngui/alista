# NovoDesejo

Tela de cadastro de desejo montada só com componentes do sistema: TextField (com máscara de moeda e data), Select, Chip em grupo de escolha única, TextArea com contador, Switch e Button. Ao salvar, um Toast confirma.

Use como modelo de qualquer formulário: rótulos permanentes, “(opcional)” no que não é obrigatório, máscara em todo campo formatado e um único botão primário no fim.

## Em PHP

```php
$form = '<form style="display:grid;gap:18px" onsubmit="event.preventDefault();ALista.toast(\'Desejo adicionado.\',{tone:\'success\'})">'
    . UI::textField(['label' => 'Nome do desejo', 'name' => 'nome', 'placeholder' => 'Ex.: fone de ouvido', 'required' => true])
    . UI::textField(['label' => 'Link do produto', 'name' => 'link', 'type' => 'url', 'placeholder' => 'https://', 'optional' => true])
    . '<div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">'
    . UI::textField(['label' => 'Preço de', 'name' => 'preco_min', 'mask' => 'moeda', 'optional' => true])
    . UI::textField(['label' => 'até', 'name' => 'preco_max', 'mask' => 'moeda', 'optional' => true]) . '</div>'
    . UI::select(['label' => 'Ocasião', 'name' => 'ocasiao', 'placeholder' => 'Escolha', 'options' => ['aniversario' => 'Aniversário', 'natal' => 'Natal', 'casamento' => 'Casamento', 'outro' => 'Outro']])
    . UI::textField(['label' => 'Data', 'name' => 'data', 'mask' => 'data', 'optional' => true])
    . '<div class="al-field"><span class="al-label">Categoria</span>' . UI::chips(['label' => 'Categoria', 'single' => true, 'items' => [
          ['label' => 'Produto', 'selected' => true], ['label' => 'Experiência'], ['label' => 'Livro'], ['label' => 'Outro']]]) . '</div>'
    . UI::textArea(['label' => 'Observações', 'name' => 'obs', 'placeholder' => 'Cor, tamanho, onde encontrar…', 'maxlength' => 280, 'optional' => true])
    . UI::switch(['label' => 'Mostrar faixa de preço', 'name' => 'mostrar_preco', 'checked' => true])
    . UI::button(['label' => 'Salvar desejo', 'type' => 'submit', 'block' => true])
    . '</form>';
echo UI::screen([
    'header' => UI::appHeader(['title' => 'Novo desejo', 'backHref' => '#']),
    'content' => $form,
    'nav' => UI::bottomNav(['current' => 'Minha lista']),
]);
```
