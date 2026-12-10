# Instalador do SABRE

`install.ps1` prepara o servidor SABRE (Windows 10 + WAMP) para rodar A Lista. Roda como Administrador, a partir do clone:

```powershell
git clone https://github.com/hahngui/alista.git C:\wamp64\www\alista
powershell -ExecutionPolicy Bypass -File C:\wamp64\www\alista\install\install.ps1
```

## O que ele faz

| Passo | Resultado |
|---|---|
| Pré-requisitos | PHP 8.3 do WAMP com `pdo_mysql`, `mbstring`, `intl`, `sodium`, `curl`, `openssl`, `gd`; Apache com `mod_rewrite` e `mod_headers`; cliente MariaDB. |
| Pastas | `C:\wamp64\data\alista\{logs,private,cache,sessions,backups,apache,certs}`, fora de `public` e da substituição de código. |
| Configuração | `C:\wamp64\data\alista\config.php` (só Administradores, SYSTEM e a conta do Apache leem). Pergunta Resend (chave, segredo do webhook, remetente), OpenAI, Anthropic e operadores do `/operacao`. Gera `app.key`, senha do banco, token do `/_diag` e chaves VAPID. Variável de sistema `ALISTA_CONFIG`. |
| Banco | `alista` (utf8mb4) e usuário `alista` com acesso só a ele, em 127.0.0.1:3307. A senha do root é pedida e não é guardada. Aplica `bin/migrate.php`. |
| VirtualHost | Arquivo próprio `C:\wamp64\data\alista\apache\alista.conf`, incluído por uma linha no fim do `httpd-vhosts.conf` (com cópia de segurança). `httpd -t` antes de reiniciar; se falhar, restaura. |
| Certificado | win-acme (baixa para `C:\win-acme` se não houver), validação por arquivo, PEM em `C:\wamp64\data\alista\certs`, renovação automática que recarrega o Apache. |
| Worker | Tarefa "A Lista - worker" a cada 5 minutos, como SYSTEM, log em `logs\worker.log`. |
| Conferência | Testa as chaves nas APIs, `/saude` e `/_diag`, e lista as pendências. |

O Apache é reiniciado só depois de perguntar, porque os outros sites do SABRE ficam alguns segundos fora.

## Opções

| Parâmetro | Padrão | Uso |
|---|---|---|
| `-Domain` | `alista.com.br` | Domínio principal (`www` redireciona para ele). |
| `-WampDir` | `C:\wamp64` | Raiz do WAMP. |
| `-DataDir` | `C:\wamp64\data\alista` | Dados e configuração. |
| `-DbPort` | `3307` | Porta do MariaDB. |
| `-WacsPath` | detecta | Caminho do `wacs.exe`, se o win-acme já estiver em outro lugar. |
| `-AcmeEmail` | pergunta | E-mail de avisos do Let's Encrypt. |
| `-Reconfigure` | | Refaz as perguntas das chaves (Enter mantém a atual). |
| `-SkipCertificate`, `-SkipTask` | | Pula o certificado ou a tarefa agendada. |
| `-Yes` | | Não pergunta antes de reiniciar o Apache nem de baixar o win-acme. |

## Depois de instalar

- Resend: domínio verificado e webhook `https://alista.com.br/webhooks/resend` com os eventos `email.*`. Se o segredo do webhook ficou em branco, rode de novo com `-Reconfigure`.
- Atualizador do SABRE: depois de avançar o código, rodar `php bin\migrate.php` com `ALISTA_CONFIG` definido, e nunca apagar `C:\wamp64\data\alista`.
- Incluir o banco `alista` na rotina de backup.

`config-tool.php` é o ajudante em PHP que lê e grava o `config.php` (os segredos passam por STDIN, nunca pela linha de comando).
