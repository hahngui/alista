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
