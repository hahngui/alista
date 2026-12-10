# A Lista

Seu app de desejos e presentes. Desejos compartilhados. Surpresas preservadas.

Web responsiva e PWA em **PHP 8.3 + MariaDB 11.4**, publicada no servidor SABRE (Windows/WAMP, Apache 2.4)
**sem Node, Composer ou build**: o que está no repositório é o que roda. Produto definido no PRD v2.0
(`PRD_A_Lista_v2_Produto_Completo.md`, fora do repo) e identidade visual **Afeto** (`design-system/`).

## Rodar localmente

```bash
cp config/local.example.php config/local.php   # ajuste o banco
php bin/migrate.php                            # aplica as migrações
php -S 127.0.0.1:8080 -t public public/router-dev.php
php bin/test.php                               # testes (usa o banco testing.db, padrão alista_test)
```

Requisitos: PHP 8.3 com `pdo_mysql`, `mbstring`, `intl`, `sodium`; MariaDB 10.11+ (alvo 11.4.9).

## Estrutura

| Pasta | Conteúdo |
|---|---|
| `public/` | DocumentRoot. `index.php` (entrada única), `.htaccess`, `app.css`, `alista/` (DS Afeto: tokens, CSS, JS, fontes, marca) |
| `app/Core/` | Núcleo: Config, Database (PDO), Router, Request/Response, View, Session, Migrator, Logger, App (kernel) |
| `app/Controllers/` | Só orquestram a requisição |
| `app/Services/` | Regras de negócio e transações |
| `app/Repositories/` | Todo o SQL, sempre parametrizado |
| `app/Policies/` | Autorização (quem pode ver ou fazer o quê) |
| `app/Projections/` | Saída de dados por papel (privacidade de reservas) |
| `app/ALista.php` | Componentes PHP do DS (`ALista\UI`, `ALista\Mask`) |
| `views/` | Templates PHP: `layouts/`, `pages/`, `errors/` |
| `config/` | `config.php` (padrões sem segredos), `routes.php`, `services.php`, `local.example.php` |
| `database/migrations/` | `NNNN_nome.php`, numeradas e retomáveis |
| `bin/` | `migrate.php`, `test.php` (e futuras tarefas do Agendador do Windows) |
| `tests/` | `Unit/`, `Database/` (MariaDB real) |
| `design-system/` | Material de referência do DS (READMEs, `index.d.ts`, previews, assets originais) |
| `storage/` | Só desenvolvimento; em produção os dados ficam em `C:/wamp64/data/alista` |

Convenções detalhadas para quem vai construir as etapas E1 a E7: [docs/convencoes.md](docs/convencoes.md).

## Publicação no SABRE

Instalação inicial (PowerShell como Administrador, no SABRE):

```powershell
git clone https://github.com/hahngui/alista.git C:\wamp64\www\alista
powershell -ExecutionPolicy Bypass -File C:\wamp64\www\alista\install\install.ps1
```

O instalador (`install/install.ps1`) confere WAMP/PHP/MariaDB/Apache, cria `C:/wamp64/data/alista`, pergunta as chaves
(Resend, OpenAI, Anthropic, operadores) e gera o resto, cria banco e usuário, aplica as migrações, cria o VirtualHost,
emite o certificado com o simple-acme (`C:\simple-acme`), agenda o worker a cada 5 minutos e confere `/saude` e `/_diag`. Pode ser rodado de novo:
só faz o que falta. `-Reconfigure` refaz as perguntas das chaves. Detalhes em [install/README.md](install/README.md).

DocumentRoot em `C:/wamp64/www/alista/public`. Configuração real em `C:/wamp64/data/alista/config.php`,
apontada pela variável de ambiente `ALISTA_CONFIG` (Apache: `SetEnv ALISTA_CONFIG ...`; CLI e Agendador: variável do sistema).
O atualizador roda `php bin/migrate.php` depois de avançar o código. Enquanto o banco não estiver na versão do código,
o app responde 503 de manutenção e `/saude` responde `unavailable`.
