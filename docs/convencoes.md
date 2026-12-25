# Convenções do código (E0)

Leia antes de construir qualquer etapa. Mantenha este arquivo atualizado quando criar uma convenção nova.

## Fluxo de uma requisição

`public/index.php` → `App\Core\App::handle()`:
1. casa a rota (`config/routes.php`);
2. confere se o banco está na versão do código (senão 503 de manutenção; `/saude` e `/_diag` são exceções);
3. inicia a sessão (`App\Core\Session`, regras do PRD 18.2);
4. exige CSRF em qualquer método que não seja GET/HEAD/OPTIONS (campo `_csrf` ou cabeçalho `X-CSRF-Token`),
   exceto prefixos em `App::CSRF_EXEMPT_PREFIXES` (webhooks assinados);
5. chama o controller e aplica cabeçalhos de segurança (`Cache-Control: private, no-store`, CSP, nosniff...).

## Criar uma tela ou endpoint

1. Rota em `config/routes.php`: `$r->get('/minha-lista', [MinhaListaController::class, 'index']);`
   Parâmetros: `/desejos/{id:\d+}` → `$request->param('id')`.
2. Controller em `app/Controllers/`, estendendo `Controller`. Recebe `Request`, devolve `Response`
   (`$this->view('pages/x', [...])`, `$this->json(...)`, `Response::redirect(...)`). Sem SQL e sem regra de negócio.
3. Serviços, repositórios e policies: classe em `app/Services|Repositories|Policies`, registrada em `config/services.php`,
   obtida com `$this->c->get(Classe::class)`.
4. View em `views/pages/x.php`. Use `$e($valor)` para escapar e `ALista\UI::*` para componentes.
   Layout `app` (padrão, com as cinco áreas do PRD 4.1; passe `area`, `user`, `actingAs`) ou `public`.
   Formulários: `<input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">`. JS lê `<meta name="csrf-token">`.
5. CSP: `script-src 'self'`, então nada de `<script>` inline nem `onclick=`. Comportamento vai em arquivo `.js` em `public/`.

## Banco

- `App\Core\Database`: `run`, `one`, `all`, `scalar`, `insert`, `transaction(fn)`. Sempre parâmetros, nunca concatenar valores.
  Conexão em UTC (`time_zone = +00:00`) e `sql_mode` estrito. Datas no banco em UTC, `DATETIME(6)`.
- IDs `BIGINT UNSIGNED AUTO_INCREMENT`; `utf8mb4_unicode_ci`; InnoDB; chaves estrangeiras explícitas.
- Grupos ficam na tabela **`family_groups`** (GROUPS é palavra reservada no MySQL 8).
- `wishes.content_updated_at` muda só com edição de conteúdo. Nada ligado a reserva pode alterar dados do desejo.
- Uma linha em `wish_units` por unidade; `reservations.active_unit_id` (coluna gerada + índice único) garante
  um compromisso bloqueante por unidade (PRD 18.3).

### Migrações

- Arquivo novo `database/migrations/NNNN_nome.php` (próximo número livre), que devolve uma **lista de comandos SQL**,
  um por item. Nunca edite um arquivo já aplicado: o runner recusa (checksum). Crie outro.
- `php bin/migrate.php` aplica, `status` mostra, `check` sai 1 se incompatível. Se um passo falhar, corrija e rode
  de novo: continua do passo que falhou (DDL faz commit implícito, não existe rollback de estrutura).
- Ao trabalhar em paralelo, faça `git pull --rebase` antes de escolher o número.

## Privacidade (regra do produto)

- Dado de desejo só sai pelo `App\Projections\WishProjection` (`forOwner` / `forGiver`), por lista branca.
- Consultas do dono nunca fazem JOIN com `reservations` (`WishRepository::listForOwner`).
- Ordem, contagem, datas e mensagens de erro do dono não mudam por reserva. Teste isso em toda tela nova
  (veja `tests/Database/WishPrivacyTest.php`).
- Provocações pelo WhatsApp (`TeaseService`, `TeaseController`): links públicos `/p/{d|l}{id}-{hmac}` assinados com
  `app.key`, sem tabela. Só saem nome do perfil, título e foto de desejos ativos e compartilhados; nunca preço, loja ou
  reserva. Quem presenteia usa só `/surpresa`, genérica. O partial `views/provocar/_botao.php` recebe `$tease`.
- Autorização em `app/Policies/`, sempre no servidor. `WishPolicy::canReserve` rejeita autorreserva antes de olhar disponibilidade.

## Testes

- `php bin/test.php [filtro]`. Classes em `tests/**/XxxTest.php`, namespace `Tests\...`, métodos `testAlgo()`.
- `Tests\TestCase` (asserções) e `Tests\DatabaseTestCase` (banco `testing.db`, recriado por execução e limpo
  entre testes; fábricas `makeAccount`, `makeGroup`, `shareWish`, `reserveUnit`...).
- CI no GitHub Actions com MariaDB 11.4 (`.github/workflows/tests.yml`).

## Configuração e segredos

- `config/config.php` tem só padrões. Segredos em `config/local.php` (dev, no .gitignore) ou no arquivo de
  `ALISTA_CONFIG` (produção). Leia com `$config->get('resend.api_key')`.
- Logs com `App\Core\Logger`; chaves como `code`, `token`, `secret`, `password` são mascaradas. Não logar conteúdo privado.

## Design system

- Arquivos servidos em `public/alista/` (tokens.css, alista.css, alista.js, fonts/, assets/), PHP em `app/ALista.php`,
  referência em `design-system/`. Siga `design-system/README.md`. Ajustes da app em `public/app.css`, só com tokens.

## Pessoas, sessão e autorização (E1)

- **Conta atual**: `App\Services\Auth` (`$this->auth()` no controller). `requireAccount($request)` (ou `$this->account($request)`)
  devolve o id ou lança `AuthRequiredException`, que o App converte em 303 para `/entrar?volta=<destino>` (401 em JSON).
  `actingProfileId()` é o perfil em nome de quem a pessoa atua (pessoal ou administrado); `setActingProfile()` troca.
- **Páginas autenticadas**: `$this->page('pasta/view', 'area-da-nav', [...])` já preenche `user`, `actingAs` e o aviso
  (`$this->flash()` / `$this->back($url, 'mensagem')`). Páginas públicas: `$this->publicPage(...)` (passe `noindex` em convites).
- **Sessão**: a sessão PHP guarda só `{sid, token}`; toda requisição confere a linha em `sessions` (revogação, 180 dias de
  inatividade, 400 dias absolutos, conta ativa; `session.*` na config). `revokeAll()` encerra os outros aparelhos na hora.
  O mesmo `{sid}.{token}` fica no cookie persistente `<session.name>_lembrar` (HttpOnly, Lax, renovado a cada hora de uso):
  se a sessão PHP sumir, `Auth` a reconstrói sem pedir código. O cookie de sessão também é persistente e o
  `gc_maxlifetime` acompanha a inatividade. Cookies novos: `App\Core\Cookies` (o App copia para a Response).
- **Policies**: `ProfilePolicy::canManage` (titular ou responsável), `canViewAsGiver` (grupo ativo em comum aprovado ou
  responsável; nunca o titular), `canViewPreferences`, `giftableProfiles`. `GroupPolicy::role|isMember|isAdmin|isOwner`
  (owner = responsável). Só participação `approved` em grupo `active` conta.
- **Grupos**: perfis que participam de um grupo ficam em `group_profiles` (o pessoal entra na aprovação; administrados
  entram por ação do responsável). Sair, ser removido ou encerrar o grupo apaga `wish_shares` daquele grupo.
- **Tokens de link** (convites, pedidos de perfil): `Secrets::token()` no link, só `Secrets::tokenHash()` no banco.
- **E-mail**: `App\Services\Mail\EmailService::send(categoria, chaveIdempotente, [to, subject, text])`. Registra em
  `email_messages` (sem corpo), usa Idempotency-Key no Resend. Driver por `mail.driver`: `resend`, `dev`
  (arquivos em storage/private/dev-mail) ou `memory` (testes). Código de acesso nunca vai para log nem fila.
  Monte o corpo com `EmailContent` (título, parágrafos, `code`, `button`, `note`, rodapé) e passe
  `$email->compose(to, subject, $content)`: sai texto simples e HTML com a marca (`EmailLayout`: tabelas, CSS inline,
  Inter com fallback, modo escuro, logo PNG de `public/alista/assets`). Mensagem só com `text` também recebe o layout.
  No `dev`, o HTML fica ao lado do .txt para conferir no navegador.
- **Avisos**: aprovação, recusa e pedidos de entrada também vão para a central (`NotificationService`, categoria `group`).
- **Robôs na entrada**: `BotGuard` confere todo `POST /entrar` antes de enviar código (selo assinado, tempo mínimo, campo
  armadilha e prova de navegador em `public/entrar.js`). Sinal ruim, e-mail com 3+ códigos não usados ou onda de códigos não
  usados pede uma soma, nunca bloqueia de vez. Contagens em `bot_blocks` e no `/operacao`, sem e-mail nem IP.
  Formulário novo que dispare e-mail para endereço digitado por visitante precisa passar por ele. O `Browser` dos testes já resolve a prova.
- **Testes HTTP**: `Tests\Support\Browser` simula um navegador (sessão, CSRF, e-mails em memória, `login($email)`).
- `app.key` (HMAC de códigos, IPs e tokens) é obrigatória em produção, fora do Git.

## MCP e assistentes (ChatGPT, Claude)

- Endpoint `POST /mcp` (Streamable HTTP, só respostas JSON, sem sessão). Fala 2026-07-28 (sem `initialize`, `_meta` por pedido,
  `server/discover`, cabeçalhos `Mcp-Method`/`Mcp-Name` conferidos) e 2025-03-26 a 2025-11-25 (`initialize`, sem `Mcp-Session-Id`).
- OAuth 2.1 próprio em `App\Services\Mcp\OAuthServer`: PKCE S256, `iss` na resposta (RFC 9207), clientes por CIMD (client_id URL)
  ou registro dinâmico, tokens opacos só como hash, refresh com rotação. Metadados em `/.well-known/oauth-*`.
- Ferramentas em `App\Services\Mcp\McpTools`: sempre pelos serviços, repositórios e projeções existentes. Lista do dono só por
  `searchForOwner` + `WishProjection::forOwner`; nada de reserva sai para o titular, também pelo MCP (teste em `tests/Database/McpTest.php`).
- `/mcp`, `/oauth/token|registrar|revogar` e `/.well-known/` não abrem sessão nem pedem CSRF (`App::SESSIONLESS_PREFIXES`).
- A pessoa vê e desconecta assistentes em `/meu-perfil/assistentes`; "desconectar todos os aparelhos" também derruba assistentes.

## Navegação e telas (revisão de UX, dez/2026)

- **Voltar** fica no topo da tela, acima do título: `UI::button(['label' => 'Pai', 'variant' => 'ghost', 'icon' => 'arrow-left', 'href' => $back('/pai'), 'class' => 'al-back'])`.
  Vai sempre para o pai lógico da tela, nunca para o histórico do navegador (que levava a formulários já enviados).
  Tela aberta de mais de um lugar: quem linka passa `?volta=/caminho`; `$back()` aceita só caminho interno e `$backLabel('Pai')` vira "Voltar".
- A marca no cabeçalho leva ao Início (`/inicio`; na landing, `/`).
- Público vai dos 18 aos 80+: uma ação principal por tela, rótulos em linguagem do dia a dia, alvos de 48 px, o raro em
  `<details class="al-more-details">` ("Mais detalhes", "Configurações do grupo", "Conta e segurança").
- Campo que a importação achou aparece como texto editável com sublinhado pontilhado (`.al-inline`, `.al-inline--found`), não como formulário.
- Layout: até 999 px menu embaixo; a partir de 1000 px menu lateral fixo e listas em grade (CSS no fim de `public/app.css`).

## Presentear: reservas, coletivos, amigo-secreto e ideias

- **Página em blocos**: envolva o conteúdo em `<div class="al-flow">`; ele cuida do respiro entre título, avisos, seções e botões.
- **Unidades iguais são um presente só** na tela (`ReservationService::grouped()`, com `units`). As ações mandam `quantos`
  e `transitionGroup()` muda até essa quantidade do mesmo desejo, situação e data. Botões em `views/vou-presentear/_acoes.php`.
- **Tudo que se marca por engano tem volta**: comprado volta a reservado, entregue volta a comprado (`desfazer`), etapa do coletivo
  volta sem avisar ninguém de novo, ideia arquivada reabre.
- **Regras do amigo-secreto** só invalidam o sorteio quando algo mudou de fato. Recusa de quem não estava no sorteio não invalida.
- **Coletivo encerrado** aparece em Entregues; com devolução pendente, continua em andamento.

## Entrada, pessoas e conta (revisão geral, 25/12/2026)

- **Passo do código** fora de `/entrar`: use `views/partials/codigo.php` (campo, reenviar com espera e cancelar). Código
  incompleto não gasta tentativa; vencido ou bloqueado esconde o campo e oferece um novo.
- `data-al-code-auto` no formulário envia sozinho, uma vez, quando o sexto número entra.
- Aviso de sucesso vindo do servidor some após 8 s (`data-al-autohide`); erro (`data-al-error`)
  passa, depois de 12 s, para uma faixa no topo da tela, para não cobrir botões nem se perder.
- Envio de formulário é tratado num lugar só (`app.js`, no `document`): sem internet avisa e não envia; toque duplo não envia
  duas vezes; `data-al-busy` mostra o progresso. Tela que cancela o envio usa `preventDefault` no próprio formulário.
- CSS e JS entram pelo endereço com versão: `Assets::url('/arquivo.css')`. O service worker guarda por versão; sem isso, quem já
  usa o app continua com o arquivo antigo por até 7 dias depois de publicar.
- Página de erro (`views/errors/error.php`) sempre oferece um próximo passo; 500 mostra um código que também vai no log (`ref`).
  `public/erro.html` é o último recurso, quando nem o app responde.
- Link com `#ancora` para algo dentro de `<details>` abre o bloco sozinho. Só aponte para âncora que exista para quem vê.
- Formulário vencido (CSRF) em `/entrar`, `/convite` e `/perfil-convite` volta à tela com um recado; no resto do app
  continua 419.
- `RecipientExit` é o único caminho para tirar uma pessoa da lista (excluir conta ou perfil administrado): encerra
  reservas e coletivos, arquiva desejos e avisa quem ia presentear, sem contar nada a quem excluiu.
- Grupo ativo nunca fica sem responsável. Criar grupo já gera o link de convite.

## Desejos: preço, link e foto
- Preço digitado sempre passa por `Import\Money::toCents` ("300" é R$ 300,00). Os campos com máscara `moeda` (coletivo, amigo-secreto,
  ocasião, ideia, filtros) seguem a mesma regra em `ALista\Mask::moedaParaFloat` e em `alista.js`, que só formata ao sair do campo.
- `wishes.price_check` marca preços antigos suspeitos (migração 0034). Só quem cuida da lista vê "Confira o preço", na lista e no desejo;
  "Está certo" ou salvar a edição tira a marca. Nunca leve essa marca para telas de quem presenteia.
- Link digitado ou colado passa por `WishInput::completeUrl`/`completeLinks` (aceita sem `https://`); `public/desejos.js` segue a mesma regra, sem *lookbehind* em regex (iPhone antigo).
- `wishes.source_url` só o dono vê; a loja que a família abre está em `offers`. `WishService::syncSourceOffer` mantém as duas iguais, e só uma oferta por desejo é `is_primary`.
- A política de segurança não aceita `blob:`: miniatura de foto é `data:`. Foto grande diminui no aparelho antes do envio.
