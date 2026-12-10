# Landing

Landing page do A Lista recomposta com o sistema: marca, LandingHero e três StepCard, com os textos oficiais do kit. Mantenha a nota de rodapé: o app organiza escolhas e não vende nada.

## Em PHP

```php
echo '<div style="display:grid;gap:56px;padding:8px">';
echo '<header style="display:flex;justify-content:space-between;align-items:center">' . UI::logo(['width' => 160]) . UI::button(['label' => 'Como funciona', 'href' => '#como-funciona', 'variant' => 'secondary']) . '</header>';
echo UI::landingHero();
echo '<section id="como-funciona"><div class="al-steps">'
   . UI::stepCard(['number' => 1, 'title' => 'Crie sua lista', 'text' => 'Adicione produtos, experiências e pequenas coisas que você adoraria ganhar.'])
   . UI::stepCard(['number' => 2, 'title' => 'Compartilhe', 'text' => 'Convide familiares e amigos para o seu grupo privado.'])
   . UI::stepCard(['number' => 3, 'title' => 'Preserve a surpresa', 'text' => 'Escolha um desejo. Os demais veem que ele já foi escolhido, sem saber por quem.'])
   . '</div><p class="caption" style="margin-top:20px;color:var(--text-secondary)">O aplicativo organiza escolhas; a compra é feita fora dele.</p></section>';
echo '</div>';
```
