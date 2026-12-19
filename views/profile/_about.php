<?php
/**
 * "Sobre" de um perfil: nome, aniversário, gostos e tamanhos escritos como texto, sem cara de formulário.
 * Cada campo salva sozinho ao sair dele (public/app.js, data-al-about-form); sem JavaScript, o botão Salvar
 * aparece e grava tudo de uma vez. Variáveis: $profile, $prefs, $csrf, $nameLabel, $whose ('você' ou o nome).
 */
use ALista\UI;
use App\Core\Form;

$pid = (int) $profile['id'];
$you = $whose === 'você';
$days = ['' => 'dia'] + array_combine(range(1, 31), array_map('strval', range(1, 31)));
$months = ['' => 'mês', 1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
$opts = static function (array $list, mixed $current) use ($e): string {
    $html = '';
    foreach ($list as $v => $label) {
        $sel = (string) $v === (string) ($current ?? '') ? ' selected' : '';
        $html .= '<option value="' . $e((string) $v) . '"' . $sel . '>' . $e($label) . '</option>';
    }
    return $html;
};
$prefs ??= [];
$sizes = $prefs['sizes'] ?? [];
$sizeText = static fn (array $s): string => trim(($s['brand'] ?? '') . (($s['brand'] ?? '') && ($s['note'] ?? '') ? ' · ' : '') . ($s['note'] ?? ''));
?>
<section class="al-about" id="sobre" aria-labelledby="sobre-titulo">
  <h2 id="sobre-titulo" class="al-about__title"><?= $you ? 'Para a família acertar no presente' : 'Para acertar no presente' ?></h2>

  <form method="post" action="/meu-perfil/sobre/<?= $pid ?>" class="al-about__form" data-al-about-form>
    <?= Form::csrf($csrf) ?>

    <div class="al-about__item">
      <label class="al-inline-label" for="sobre-nome"><?= $e($nameLabel) ?></label>
      <input class="al-inline al-inline--name" id="sobre-nome" name="name" value="<?= $e($profile['display_name']) ?>" maxlength="80" required autocomplete="off">
    </div>

    <fieldset class="al-about__item al-about__birthday">
      <legend class="al-inline-label">Aniversário</legend>
      <div class="al-inline-row">
        <select class="al-inline al-inline--select al-inline--day" name="birth_day" aria-label="Dia do aniversário"><?= $opts($days, $profile['birth_day'] ?? '') ?></select>
        <span class="al-inline-prefix">de</span>
        <select class="al-inline al-inline--select" name="birth_month" aria-label="Mês do aniversário"><?= $opts($months, $profile['birth_month'] ?? '') ?></select>
      </div>
      <small class="al-about__hint">Sem o ano. A família recebe um lembrete perto da data.</small>
    </fieldset>

    <div class="al-about__item">
      <label class="al-inline-label" for="sobre-gosta"><?= $you ? 'Você gosta de' : 'Gosta de' ?></label>
      <textarea class="al-inline" id="sobre-gosta" name="likes" rows="1" maxlength="1000" placeholder="Café, livros, plantas, viagens…"><?= $e($prefs['likes'] ?? '') ?></textarea>
    </div>

    <div class="al-about__item">
      <label class="al-inline-label" for="sobre-evitar">Prefere não ganhar</label>
      <textarea class="al-inline" id="sobre-evitar" name="avoid" rows="1" maxlength="1000" placeholder="Perfume forte, lã, enfeites…"><?= $e($prefs['avoid'] ?? '') ?></textarea>
    </div>

    <div class="al-about__item">
      <label class="al-inline-label" for="sobre-cores">Cores preferidas</label>
      <input class="al-inline" id="sobre-cores" name="colors" maxlength="300" placeholder="Verde, tons terrosos…" value="<?= $e($prefs['colors'] ?? '') ?>" autocomplete="off">
    </div>

    <div class="al-about__item">
      <label class="al-inline-label" for="sobre-notas">Algo mais?</label>
      <textarea class="al-inline" id="sobre-notas" name="notes" rows="1" maxlength="1000" placeholder="Coleciona canecas, já tem air fryer…"><?= $e($prefs['notes'] ?? '') ?></textarea>
    </div>

    <p class="al-about__status" data-al-about-status role="status" aria-live="polite"></p>
    <div class="al-about__save" data-al-about-fallback>
      <?= UI::button(['label' => 'Salvar', 'type' => 'submit', 'variant' => 'secondary', 'attrs' => ['data-al-busy' => 'Salvando…']]) ?>
    </div>
  </form>

  <div class="al-about__item al-about__sizes" id="tamanhos">
    <h3 class="al-inline-label" id="tamanhos-titulo">Tamanhos</h3>
    <ul class="al-size-chips" data-al-sizes aria-labelledby="tamanhos-titulo">
      <?php foreach ($sizes as $s): ?>
      <li class="al-size-chip">
        <span class="al-size-chip__text"><?= $e($s['item']) ?> <strong><?= $e($s['size']) ?></strong><?php if ($sizeText($s) !== ''): ?> <small><?= $e($sizeText($s)) ?></small><?php endif ?></span>
        <form method="post" action="/meu-perfil/tamanhos/<?= $pid ?>/<?= (int) $s['id'] ?>/remover" class="al-size-chip__remove" data-al-size-remove>
          <?= Form::csrf($csrf) ?>
          <button type="submit" aria-label="Tirar <?= $e($s['item'] . ' ' . $s['size']) ?>"><?= UI::icon('x', ['size' => 18]) ?></button>
        </form>
      </li>
      <?php endforeach ?>
    </ul>
    <form method="post" action="/meu-perfil/tamanhos/<?= $pid ?>" class="al-size-add" data-al-size-add>
      <?= Form::csrf($csrf) ?>
      <input class="al-inline al-size-add__item" name="item" maxlength="60" required placeholder="Peça (camiseta, calça, sapato…)" aria-label="Peça" autocomplete="off">
      <input class="al-inline al-size-add__size" name="size" maxlength="30" required placeholder="Tamanho" aria-label="Tamanho" autocomplete="off">
      <input class="al-inline al-size-add__brand" name="brand" maxlength="60" placeholder="Marca, se fizer diferença" aria-label="Marca (opcional)" autocomplete="off">
      <?= UI::button(['label' => 'Adicionar', 'type' => 'submit', 'variant' => 'secondary', 'size' => 'compact', 'icon' => 'plus', 'class' => 'al-size-add__btn']) ?>
    </form>
  </div>

  <p class="al-about__privacy"><?= UI::icon('lock', ['size' => 16]) ?> Só quem está num grupo com <?= $e($whose) ?> vê isso. Tudo é opcional.</p>
</section>
