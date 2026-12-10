<?php
/**
 * Preferências por categoria e canal (PRD 15.1). Segurança e códigos de acesso sempre chegam.
 * Variáveis: $prefs, $settings, $devices, $pushKey, $csrf.
 */
use ALista\UI;
use App\Services\CommunicationService;

$hours = [];
for ($h = 6; $h <= 22; $h++) { $hours[(string) $h] = sprintf('%02d:00', $h); }
?>
<header class="al-page-head">
  <?= UI::button(['label' => 'Avisos', 'variant' => 'ghost', 'icon' => 'arrow-left', 'href' => '/avisos']) ?>
</header>
<h1 class="al-page-title">Preferências de avisos</h1>
<p class="al-section__text">Tudo continua aparecendo na central de avisos. Aqui você escolhe o que também chega por e-mail e no aparelho.</p>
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
      <?= UI::switch(['label' => 'E-mail', 'name' => 'email[' . $cat . ']', 'checked' => $prefs[$cat]['email']]) ?>
    <?php endif ?>
    <?= UI::switch(['label' => 'Notificação no aparelho', 'name' => 'push[' . $cat . ']', 'checked' => $prefs[$cat]['push']]) ?>
  </fieldset>
  <?php endforeach ?>
  <fieldset class="al-fieldset">
    <legend>Resumo</legend>
    <?= UI::switch(['label' => 'Juntar os e-mails num resumo diário', 'name' => 'digest', 'checked' => $settings['email_digest'], 'help' => 'Convites de amigo-secreto continuam chegando na hora.']) ?>
    <?= UI::select(['label' => 'Horário do resumo', 'name' => 'digest_hour', 'value' => (string) $settings['digest_hour'], 'options' => $hours]) ?>
  </fieldset>
  <?= UI::switch(['label' => 'Pausar todos os e-mails opcionais', 'name' => 'emails_off', 'checked' => $settings['emails_off'], 'help' => 'Códigos de acesso e avisos de segurança continuam chegando.']) ?>
  <?= UI::button(['label' => 'Salvar preferências', 'type' => 'submit']) ?>
</form>

<section class="al-section" id="aparelhos" aria-labelledby="aparelhos-titulo">
  <h2 id="aparelhos-titulo">Notificações neste aparelho</h2>
  <div data-al-push data-al-push-key="<?= $e($pushKey) ?>">
    <p class="al-section__text" data-al-push-status><?= $pushKey === '' ? 'As notificações no aparelho ainda não estão disponíveis.' : 'Ative para receber avisos mesmo com o app fechado.' ?></p>
    <?php if ($pushKey !== ''): ?>
      <?= UI::button(['label' => 'Ativar neste aparelho', 'variant' => 'secondary', 'icon' => 'bell', 'attrs' => ['data-al-push-enable' => true, 'hidden' => true]]) ?>
      <?= UI::button(['label' => 'Desativar neste aparelho', 'variant' => 'ghost', 'attrs' => ['data-al-push-disable' => true, 'hidden' => true]]) ?>
    <?php endif ?>
  </div>
  <?php if ($devices !== []): ?>
    <p class="al-help"><?= count($devices) === 1 ? '1 aparelho ativado.' : count($devices) . ' aparelhos ativados.' ?></p>
  <?php endif ?>
</section>
