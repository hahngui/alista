<?php
/**
 * Preferências por categoria e canal (PRD 15.1). Segurança e códigos de acesso sempre chegam.
 * Variáveis: $prefs, $settings, $devices, $pushKey, $csrf.
 */
use ALista\UI;
use App\Core\Form;
use App\Services\CommunicationService;

$hours = [];
for ($h = 6; $h <= 22; $h++) { $hours[(string) $h] = sprintf('%02d:00', $h); }
?>
<header class="al-page-head">
  <?= UI::button(['label' => $backLabel('Avisos'), 'variant' => 'ghost', 'icon' => 'arrow-left', 'href' => $back('/avisos'), 'class' => 'al-back']) ?>
</header>
<h1 class="al-page-title">Preferências de avisos</h1>
<p class="al-section__text">Tudo continua aparecendo na central de avisos. Aqui você escolhe o que também chega por e-mail e no aparelho.</p>

<section class="al-section" id="aparelhos" aria-labelledby="aparelhos-titulo">
  <h2 id="aparelhos-titulo">Notificações neste aparelho</h2>
  <div data-al-push data-al-push-key="<?= $e($pushKey) ?>">
    <p class="al-section__text" data-al-push-status role="status" aria-live="polite"><?= $pushKey === '' ? 'As notificações no aparelho ainda não estão disponíveis. Os avisos continuam aqui na central e por e-mail.' : 'Ative para receber avisos mesmo com o app fechado. O texto é sempre genérico, sem nome de presente ou de pessoa.' ?></p>
    <?php if ($pushKey !== ''): ?>
      <p class="al-help" data-al-push-ios hidden>No iPhone e no iPad, primeiro adicione A Lista à Tela de Início: toque em Compartilhar e depois em Adicionar à Tela de Início. Abra pelo ícone e volte aqui.</p>
      <?= UI::button(['label' => 'Ativar neste aparelho', 'variant' => 'secondary', 'icon' => 'bell', 'attrs' => ['data-al-push-enable' => true, 'hidden' => true]]) ?>
      <?= UI::button(['label' => 'Desativar neste aparelho', 'variant' => 'secondary', 'attrs' => ['data-al-push-disable' => true, 'hidden' => true]]) ?>
    <?php endif ?>
  </div>
  <?php if ($devices !== []): ?>
    <h3>Aparelhos com notificação ativada</h3>
    <ul class="al-rows">
      <?php foreach ($devices as $d): ?>
        <li class="al-row al-row--stack">
          <span><?= $e($d['label'] ?: 'Aparelho') ?> <span class="al-help">desde <?= $e(Form::when($d['created_at'])) ?></span></span>
          <?= Form::post('/avisos/aparelhos/' . (int) $d['id'] . '/remover', $csrf, ['label' => 'Remover', 'variant' => 'secondary', 'size' => 'compact']) ?>
        </li>
      <?php endforeach ?>
    </ul>
  <?php endif ?>
</section>

<section class="al-section" aria-labelledby="o-que-chega">
<h2 id="o-que-chega">O que chega para você</h2>
<form method="post" action="/avisos/preferencias" class="al-form">
  <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
  <?php foreach (CommunicationService::CATEGORIES as $cat => [$label, $help]): ?>
  <fieldset class="al-fieldset al-pref">
    <legend><?= $e($label) ?></legend>
    <p class="al-help"><?= $e($help) ?></p>
    <?php if ($cat === 'price'): ?>
      <p class="al-help">O e-mail de preço é escolhido em cada acompanhamento.</p>
      <input type="hidden" name="email[price]" value="1">
    <?php else: ?>
      <?= UI::switch(['label' => 'E-mail', 'name' => 'email[' . $cat . ']', 'checked' => $prefs[$cat]['email'], 'attrs' => ['aria-label' => 'E-mail: ' . $label]]) ?>
    <?php endif ?>
    <?php if ($pushKey !== ''): ?>
      <?= UI::switch(['label' => 'Notificação no aparelho', 'name' => 'push[' . $cat . ']', 'checked' => $prefs[$cat]['push'], 'attrs' => ['aria-label' => 'Notificação no aparelho: ' . $label]]) ?>
    <?php elseif ($prefs[$cat]['push']): ?>
      <input type="hidden" name="push[<?= $e($cat) ?>]" value="1">
    <?php endif ?>
  </fieldset>
  <?php endforeach ?>
  <fieldset class="al-fieldset al-pref">
    <legend>Resumo</legend>
    <?= UI::switch(['label' => 'Juntar os e-mails num resumo diário', 'name' => 'digest', 'checked' => $settings['email_digest'], 'help' => 'Convites de amigo-secreto continuam chegando na hora.']) ?>
    <div data-al-show-when="digest"><?= UI::select(['label' => 'Horário do resumo', 'name' => 'digest_hour', 'value' => (string) $settings['digest_hour'], 'options' => $hours]) ?></div>
  </fieldset>
  <?= UI::switch(['label' => 'Pausar todos os e-mails opcionais', 'name' => 'emails_off', 'checked' => $settings['emails_off'], 'help' => 'Códigos de acesso, avisos de segurança e convites de amigo-secreto continuam chegando. A central de avisos continua mostrando tudo.']) ?>
  <?= UI::button(['label' => 'Salvar preferências', 'type' => 'submit']) ?>
</form>
</section>

