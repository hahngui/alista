# Uso em PHP

`php/ALista.php` gera o HTML de todos os componentes do sistema em PHP puro, sem framework e sem dependências. Funciona em PHP 8.1 ou superior e foi testado em 8.3, a versão de produção. Cada método recebe um array com as mesmas chaves de `components/index.d.ts` e devolve HTML já escapado.

## Arquivos para o site

Monte esta estrutura dentro da pasta pública do projeto:

| Do design system | Para o site |
|---|---|
| `project/tokens.css` | `public/alista/tokens.css` |
| `project/fonts/inter-latin-opsz-normal.woff2` e `inter-latin-ext-opsz-normal.woff2` | `public/alista/fonts/` |
| `project/components/bundle.css` | `public/alista/alista.css` |
| `project/components/bundle.js` | `public/alista/alista.js` |
| Assets: `favicon.svg`, `favicon_32px.png`, `app_quadrado_180px.png`, `app_arredondado.svg` (e os logos, se usar `inline: false`) | `public/alista/assets/` |
| `project/php/ALista.php` | `app/ALista.php` (fora da pasta pública) |

## Página mínima

```php
<?php
declare(strict_types=1);
require __DIR__ . '/../app/ALista.php';

use ALista\UI;

UI::configure(['base' => '/alista']);
?>
<!doctype html>
<html lang="pt-BR" data-theme="light">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Minha lista · A Lista</title>
<?= UI::head() ?>
</head>
<body class="al-root" style="margin:0;background:var(--background)">
<?= UI::screen([
    'title' => 'Minha lista',
    'description' => 'Meus desejos e ideias de presente.',
    'content' => UI::wishList(['role' => 'owner', 'items' => [
        ['title' => 'Fone de ouvido', 'description' => 'Sem fio · cor neutra', 'thumb' => 'produto-fone'],
    ]]),
]) ?>
</body>
</html>
```

`UI::head()` imprime o preload da fonte, os dois CSS, os favicons, a cor do navegador e o `alista.js` com `defer`.

## Formulários e máscaras

```php
use ALista\UI;
use ALista\Mask;

echo UI::textField(['label' => 'Faixa de preço', 'name' => 'preco', 'mask' => 'moeda', 'value' => $desejo['preco']]); // 249.9 → R$ 249,90
echo UI::textField(['label' => 'WhatsApp', 'name' => 'telefone', 'mask' => 'telefone']);                          // +55 (47) 99999-8888

// No POST:
$preco = Mask::moedaParaFloat($_POST['preco'] ?? null);   // "R$ 1.234,56" → 1234.56
$data  = Mask::dataParaIso($_POST['data'] ?? null);       // "25/12/2026" → "2026-12-25" ou null
$doc   = $_POST['documento'] ?? '';
$ok    = Mask::cpfValido($doc) || Mask::cnpjValido($doc); // CNPJ numérico ou alfanumérico
```

A máscara digitada no navegador (`alista.js`) e a do servidor (`Mask::apply`) dão o mesmo resultado. Valores numéricos vindos do banco (`249.9`, `"1234.50"`) são lidos como reais; texto já mascarado é lido como centavos.

## Privacidade

Monte os dados por papel no servidor antes de chamar os componentes. Para o dono da lista, não envie `state`, não gere diálogos de reserva e não inclua contagens. `UI::wishCard()` ignora `state` quando `role` é `owner`, mas isso é a segunda barreira. A página `php/exemplo.php` mostra o fluxo completo, com reserva confirmada por diálogo e POST.

## Rodar localmente (Mac, Homebrew)

```bash
/opt/homebrew/opt/php@8.4/bin/php -l /opt/homebrew/var/www/alista/app/ALista.php
/opt/homebrew/opt/php@8.4/bin/php -S 127.0.0.1:8080 -t /opt/homebrew/var/www/alista/public
```

O código não usa nada exclusivo do 8.4, então o que roda no Mac roda no servidor.

## Produção (SABRE, WAMP)

```bat
C:\wamp64\bin\php\php8.3.28\php.exe -l C:\wamp64\www\alista\app\ALista.php
```

Copie a pasta `public\alista` para `C:\wamp64\www\alista\public\alista` e o `ALista.php` para `C:\wamp64\www\alista\app\`, ou publique pelo server-updater.

## Referência rápida

| Grupo | Métodos |
|---|---|
| Base | `configure`, `head`, `e`, `attrs`, `asset`, `id` |
| Marca | `logo`, `icon` |
| Ações | `button`, `iconButton`, `link`, `favoriteButton` |
| Formulários | `textField`, `textArea`, `select`, `checkbox`, `switch`, `shareLink` |
| Seleção | `chip`, `chips`, `tabs`, `perspectiveSwitch` |
| Feedback | `alert`, `toast`, `toastRegion`, `dialog`, `skeletonCard` |
| Privacidade e lista | `reservationState`, `privacyNote`, `wishCard`, `wishList`, `emptyState` |
| Pessoas | `avatar`, `groupRow` |
| Navegação e telas | `appHeader`, `bottomNav`, `screen` |
| Comunicação | `eyebrow`, `stepCard`, `landingHero` |
| Máscaras (`ALista\Mask`) | `apply`, `digits`, `moedaParaFloat`, `dataParaIso`, `cpfValido`, `cnpjValido` |
