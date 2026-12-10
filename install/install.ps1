<#
.SYNOPSIS
    Instalador de A Lista no servidor SABRE (Windows 10 + WAMP).

.DESCRIPTION
    Roda a partir do clone do repositório (por exemplo C:\wamp64\www\alista) e deixa o sistema no ar:
      1. confere WAMP, PHP 8.3 (extensões), MariaDB e Apache;
      2. cria as pastas de dados fora de public (C:\wamp64\data\alista);
      3. pergunta as chaves (Resend, OpenAI, Anthropic, operadores) e grava o config.php,
         gerando sozinho app.key, senha do banco, token do diagnóstico e chaves VAPID;
      4. cria o banco e o usuário exclusivos no MariaDB e aplica as migrações;
      5. define ALISTA_CONFIG e cria o VirtualHost (arquivo próprio, incluído no httpd-vhosts.conf);
      6. emite o certificado Let's Encrypt com win-acme (baixa o win-acme se não houver) e ativa o HTTPS;
      7. agenda o worker a cada 5 minutos no Agendador de Tarefas;
      8. confere tudo no fim (/saude, /_diag, chaves das APIs).

    Pode ser rodado de novo quantas vezes precisar: o que já existe é mantido e só o que falta é feito.
    Não altera os outros sites do SABRE; o único efeito sobre eles é o reinício do Apache, que é perguntado antes.

.EXAMPLE
    powershell -ExecutionPolicy Bypass -File C:\wamp64\www\alista\install\install.ps1

.EXAMPLE
    # Refazer as perguntas das chaves (por exemplo, para trocar a chave da OpenAI)
    powershell -ExecutionPolicy Bypass -File C:\wamp64\www\alista\install\install.ps1 -Reconfigure
#>
[CmdletBinding()]
param(
    [string]$Domain = 'alista.com.br',
    [string]$WampDir = 'C:\wamp64',
    [string]$DataDir = 'C:\wamp64\data\alista',
    [int]$DbPort = 3307,
    [string]$DbName = 'alista',
    [string]$DbUser = 'alista',
    [string]$WacsPath = '',
    [string]$AcmeEmail = '',
    [switch]$Reconfigure,
    [switch]$SkipCertificate,
    [switch]$SkipTask,
    [switch]$Yes
)

Set-StrictMode -Version 2.0
$ErrorActionPreference = 'Stop'
$OutputEncoding = New-Object System.Text.UTF8Encoding($false)
[Console]::OutputEncoding = New-Object System.Text.UTF8Encoding($false)
[Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12

$AppDir     = Split-Path -Parent $PSScriptRoot
$PublicDir  = Join-Path $AppDir 'public'
$ConfigFile = Join-Path $DataDir 'config.php'
$ConfigFwd  = $ConfigFile -replace '\\', '/'
$CertDir    = Join-Path $DataDir 'certs'
$ApacheConf = Join-Path $DataDir 'apache\alista.conf'
$TaskName   = 'A Lista - worker'
$script:Warnings = New-Object System.Collections.Generic.List[string]

# ---------------------------------------------------------------- utilidades

function Step([string]$t) { Write-Host ''; Write-Host "==> $t" -ForegroundColor Cyan }
function Ok([string]$t)   { Write-Host "    OK  $t" -ForegroundColor Green }
function Info([string]$t) { Write-Host "        $t" }
function Warn([string]$t) { Write-Host "    !!  $t" -ForegroundColor Yellow; $script:Warnings.Add($t) }
function Fail([string]$t) { Write-Host ''; Write-Host "ERRO: $t" -ForegroundColor Red; Stop-Log; exit 1 }

function Confirm([string]$question, [bool]$default = $true) {
    if ($Yes) { return $true }
    $hint = if ($default) { '[S/n]' } else { '[s/N]' }
    $a = Read-Host "    $question $hint"
    if ([string]::IsNullOrWhiteSpace($a)) { return $default }
    return $a.Trim().ToLower().StartsWith('s') -or $a.Trim().ToLower().StartsWith('y')
}

function Ask([string]$label, [string]$current = '', [switch]$Secret) {
    if ($Secret) {
        $hint = if ($current) { ' (Enter mantém a atual)' } else { ' (Enter deixa em branco)' }
        $s = Read-Host "    $label$hint" -AsSecureString
        $b = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($s)
        try { return [Runtime.InteropServices.Marshal]::PtrToStringBSTR($b) } finally { [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($b) }
    }
    $hint = if ($current) { " [$current]" } else { '' }
    $v = Read-Host "    $label$hint"
    if ([string]::IsNullOrWhiteSpace($v)) { return $current }
    return $v.Trim()
}

function Newest([string]$pattern) {
    $items = @(Get-ChildItem -Path $pattern -Directory -ErrorAction SilentlyContinue |
        Sort-Object { [version](($_.Name -replace '^[a-zA-Z]+', '') -replace '[^0-9.].*$', '') } -Descending)
    if ($items.Count -eq 0) { return $null }
    return $items[0].FullName
}

# PowerShell 5.1 transforma o stderr de programas em erro quando ErrorActionPreference é Stop; aqui não queremos isso.
function Run-Php([string[]]$phpArgs, [string]$stdin = $null) {
    $ErrorActionPreference = 'Continue'
    if ($stdin) { $out = $stdin | & $script:Php @phpArgs 2>&1 } else { $out = & $script:Php @phpArgs 2>&1 }
    return @{ Code = $LASTEXITCODE; Out = (($out | ForEach-Object { "$_" }) -join "`n") }
}

$script:Logging = $false
function Stop-Log { if ($script:Logging) { try { Stop-Transcript | Out-Null } catch { } ; $script:Logging = $false } }

# ---------------------------------------------------------------- 0. pré-requisitos

Write-Host ''
Write-Host 'A Lista: instalador para o SABRE' -ForegroundColor Magenta
Write-Host "Código: $AppDir   Dados: $DataDir   Domínio: $Domain"

$principal = New-Object Security.Principal.WindowsPrincipal([Security.Principal.WindowsIdentity]::GetCurrent())
if (-not $principal.IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) {
    Fail 'Abra o PowerShell como Administrador e rode de novo.'
}
if (-not (Test-Path (Join-Path $PublicDir 'index.php'))) { Fail "Não achei $PublicDir\index.php. Rode o instalador de dentro do clone do repositório." }

foreach ($d in @($DataDir, "$DataDir\logs", "$DataDir\private", "$DataDir\cache", "$DataDir\sessions", "$DataDir\backups", "$DataDir\apache", $CertDir)) {
    if (-not (Test-Path $d)) { New-Item -ItemType Directory -Path $d -Force | Out-Null }
}
try { Start-Transcript -Path (Join-Path $DataDir ("logs\install-{0:yyyyMMdd-HHmmss}.log" -f (Get-Date))) | Out-Null; $script:Logging = $true } catch { }

Step 'Conferindo WAMP, PHP, MariaDB e Apache'
if (-not (Test-Path $WampDir)) { Fail "WAMP não encontrado em $WampDir (use -WampDir)." }

$phpDir = Newest "$WampDir\bin\php\php8.3*"
if (-not $phpDir) { Fail "Não achei PHP 8.3 em $WampDir\bin\php." }
$script:Php = Join-Path $phpDir 'php.exe'
$phpVer = (& $script:Php -r 'echo PHP_VERSION;')
if (-not $phpVer.StartsWith('8.3')) { Fail "PHP CLI em $script:Php é $phpVer; precisa ser 8.3." }
Ok "PHP CLI $phpVer ($script:Php)"

$mods = (& $script:Php -m) | ForEach-Object { $_.Trim().ToLower() }
$need = @('pdo_mysql', 'mbstring', 'intl', 'sodium', 'curl', 'openssl', 'gd')
$missing = @($need | Where-Object { $mods -notcontains $_ })
if ($missing.Count -gt 0) {
    Fail ("Extensões do PHP CLI ausentes: {0}. Ative no php.ini de $phpDir (linha extension=...) e rode de novo." -f ($missing -join ', '))
}
Ok ('Extensões do CLI: ' + ($need -join ', '))

$apacheDir = Newest "$WampDir\bin\apache\apache2.4*"
if (-not $apacheDir) { Fail "Não achei o Apache em $WampDir\bin\apache." }
$httpd = Join-Path $apacheDir 'bin\httpd.exe'
$vhostsFile = Join-Path $apacheDir 'conf\extra\httpd-vhosts.conf'
$httpdConf = Join-Path $apacheDir 'conf\httpd.conf'
Ok "Apache em $apacheDir"

# O módulo web do PHP usa outro php.ini (phpForApache.ini). Conferir as mesmas extensões lá.
$webIni = Join-Path $apacheDir 'bin\php.ini'
if (-not (Test-Path $webIni)) { $webIni = Join-Path $phpDir 'phpForApache.ini' }
if (Test-Path $webIni) {
    $iniText = Get-Content $webIni -Raw
    $webMissing = @($need | Where-Object { $iniText -notmatch "(?m)^\s*extension\s*=\s*(php_)?$_(\.dll)?\s*$" -and $_ -ne 'openssl' })
    if ($webMissing.Count -gt 0) {
        Warn ("No php.ini do Apache ($webIni) não achei ativas: {0}. Confira no menu do WAMP > PHP > Extensões." -f ($webMissing -join ', '))
    } else { Ok "Extensões do PHP do Apache conferidas ($webIni)" }
}

$mariaDir = Newest "$WampDir\bin\mariadb\mariadb11.4*"
if (-not $mariaDir) { $mariaDir = Newest "$WampDir\bin\mariadb\mariadb*" }
if (-not $mariaDir) { Fail "Não achei o MariaDB em $WampDir\bin\mariadb." }
$mariadb = Join-Path $mariaDir 'bin\mariadb.exe'
if (-not (Test-Path $mariadb)) { $mariadb = Join-Path $mariaDir 'bin\mysql.exe' }
Ok "Cliente MariaDB $mariadb (porta $DbPort)"

$apacheSvc = Get-Service -ErrorAction SilentlyContinue | Where-Object { $_.Name -like 'wampapache*' } | Select-Object -First 1
if (-not $apacheSvc) { Fail 'Serviço do Apache do WAMP (wampapache64) não encontrado.' }
Ok "Serviço do Apache: $($apacheSvc.Name) ($($apacheSvc.Status))"

# ---------------------------------------------------------------- 1. configuração e chaves

Step "Configuração e chaves ($ConfigFile)"
$st = (Run-Php @("$AppDir\install\config-tool.php", 'status', $ConfigFile)).Out | ConvertFrom-Json

function Prop($name) { $p = $st.PSObject.Properties[$name]; if ($null -eq $p) { return $null }; return $p.Value }
function Has($name) { return [bool](Prop $name) }
function Mark($name) { if (Has $name) { return '1' }; return '' }
function Val($name) { $v = Prop $name; if ($null -eq $v) { return '' }; if ($v -is [array]) { return ($v -join ', ') }; return [string]$v }

$answers = @{}
Info 'As chaves ficam só neste servidor, no config.php fora de public. Nada é enviado para fora além dos testes de validade no fim.'

if ($Reconfigure -or -not (Has 'resend.api_key')) {
    Info 'Resend > API Keys: chave "alista", Sending access, restrita ao domínio.'
    $answers['resend.api_key'] = Ask 'Chave do Resend (re_...)' -Secret -current (Mark 'resend.api_key')
}
if ($Reconfigure -or -not (Has 'resend.webhook_secret')) {
    Info "Resend > Webhooks: endpoint https://$Domain/webhooks/resend (eventos email.*). Pode deixar em branco e rodar de novo depois."
    $answers['resend.webhook_secret'] = Ask 'Signing secret do webhook (whsec_...)' -Secret -current (Mark 'resend.webhook_secret')
}
if ($Reconfigure -or -not (Val 'resend.from')) {
    $cur = Val 'resend.from'; if (-not $cur) { $cur = "A Lista <ola@$Domain>" }
    $answers['resend.from'] = Ask 'Remetente dos e-mails' -current $cur
}
if ($Reconfigure -or -not (Has 'ai.openai_key')) {
    Info 'OpenAI: crie um projeto "A Lista", uma chave do projeto e um limite de gasto.'
    $answers['ai.openai_key'] = Ask 'Chave da OpenAI (sk-...)' -Secret -current (Mark 'ai.openai_key')
}
if ($Reconfigure -or -not (Has 'ai.anthropic_key')) {
    Info 'Anthropic: crie um workspace "A Lista", uma chave nele e um limite de gasto.'
    $answers['ai.anthropic_key'] = Ask 'Chave da Anthropic (sk-ant-...)' -Secret -current (Mark 'ai.anthropic_key')
}
if ($Reconfigure -or -not (Val 'ops.operators')) {
    $answers['ops.operators'] = Ask 'E-mail(s) de quem pode abrir /operacao (separados por vírgula)' -current (Val 'ops.operators')
}

$opensslConf = ''
foreach ($c in @("$phpDir\extras\ssl\openssl.cnf", "$apacheDir\conf\openssl.cnf")) { if (Test-Path $c) { $opensslConf = $c; break } }

$payload = @{
    domain       = $Domain
    data_dir     = $DataDir
    db_port      = $DbPort
    db_name      = $DbName
    db_user      = $DbUser
    openssl_conf = $opensslConf
    answers      = $answers
} | ConvertTo-Json -Depth 4 -Compress

$w = Run-Php @("$AppDir\install\config-tool.php", 'write', $ConfigFile) $payload
if ($w.Code -ne 0) { Fail "Não consegui gravar o config.php: $($w.Out)" }
$written = $w.Out | ConvertFrom-Json
$dbPassword = [string]$written.db_password
$diagToken = [string]$written.diag_token
if ($written.push_warning) { Warn "Chaves de push não geradas: $($written.push_warning). Rode: php bin\vapid-keys.php `"$opensslConf`"" }
Ok 'config.php gravado (app.key, senha do banco, token do diagnóstico e VAPID gerados quando faltavam)'

# Só administradores, SYSTEM e a conta do serviço do Apache leem o config.php.
$svcAccount = (Get-CimInstance Win32_Service -Filter "Name='$($apacheSvc.Name)'").StartName
$acl = @('/inheritance:r', '/grant:r', '*S-1-5-18:(F)', '/grant:r', '*S-1-5-32-544:(F)')
if ($svcAccount -and $svcAccount -ne 'LocalSystem') { $acl += @('/grant:r', "${svcAccount}:(R)") }
& icacls $ConfigFile @acl | Out-Null
Ok "Permissões do config.php restritas (Administradores, SYSTEM$(if ($svcAccount -and $svcAccount -ne 'LocalSystem') { ", $svcAccount" }))"

[Environment]::SetEnvironmentVariable('ALISTA_CONFIG', $ConfigFwd, 'Machine')
$env:ALISTA_CONFIG = $ConfigFwd
Ok "Variável de sistema ALISTA_CONFIG = $ConfigFwd"

# ---------------------------------------------------------------- 2. banco

Step "Banco $DbName no MariaDB (127.0.0.1:$DbPort)"
$probe = & $script:Php -r "try { new PDO('mysql:host=127.0.0.1;port=$DbPort;dbname=$DbName', '$DbUser', '$dbPassword'); echo 'ok'; } catch (Throwable `$e) { echo 'no'; }"
if ($probe -eq 'ok') {
    Ok "Usuário $DbUser já entra no banco $DbName"
} else {
    Info "Vou criar o banco e o usuário. Preciso da senha do root do MariaDB (não é guardada)."
    $rootPass = Ask 'Senha do root do MariaDB' -Secret
    $sql = @"
CREATE DATABASE IF NOT EXISTS ``$DbName`` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '$DbUser'@'localhost' IDENTIFIED BY '$dbPassword';
CREATE USER IF NOT EXISTS '$DbUser'@'127.0.0.1' IDENTIFIED BY '$dbPassword';
ALTER USER '$DbUser'@'localhost' IDENTIFIED BY '$dbPassword';
ALTER USER '$DbUser'@'127.0.0.1' IDENTIFIED BY '$dbPassword';
GRANT ALL PRIVILEGES ON ``$DbName``.* TO '$DbUser'@'localhost';
GRANT ALL PRIVILEGES ON ``$DbName``.* TO '$DbUser'@'127.0.0.1';
FLUSH PRIVILEGES;
"@
    $env:MYSQL_PWD = $rootPass
    $ErrorActionPreference = 'Continue'
    try {
        $out = $sql | & $mariadb --protocol=TCP -h 127.0.0.1 -P $DbPort -u root 2>&1
        $code = $LASTEXITCODE
    } finally { $ErrorActionPreference = 'Stop'; Remove-Item Env:\MYSQL_PWD -ErrorAction SilentlyContinue; $rootPass = $null }
    if ($code -ne 0) { Fail "MariaDB recusou: $($out -join ' ')" }
    Ok "Banco $DbName e usuário $DbUser prontos (acesso só a esse banco)"
}

Step 'Migrações'
$m = Run-Php @("$AppDir\bin\migrate.php")
if ($m.Code -ne 0) { Fail "Migração falhou: $($m.Out)" }
Info $m.Out
$m = Run-Php @("$AppDir\bin\migrate.php", 'check')
if ($m.Code -ne 0) { Fail 'O banco não ficou na versão do código. Veja bin\migrate.php status.' }
Ok 'Banco na versão do código'

# ---------------------------------------------------------------- 3. VirtualHost

function Write-VhostConf([bool]$withTls) {
    $pub = $PublicDir -replace '\\', '/'
    $logs = ($DataDir -replace '\\', '/') + '/logs'
    $cert = ($CertDir -replace '\\', '/')
    $common = @"
    DocumentRoot "$pub"
    SetEnv ALISTA_CONFIG "$ConfigFwd"
    <Directory "$pub">
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>
    ErrorLog "$logs/apache-error.log"
    CustomLog "$logs/apache-access.log" combined
"@
    $text = @"
# A Lista ($Domain). Gerado por install\install.ps1; rode o instalador de novo em vez de editar.
<VirtualHost *:80>
    ServerName $Domain
    ServerAlias www.$Domain
$common
"@
    if ($withTls) {
        $text += @"

    # Validação do Let's Encrypt fica em HTTP; o resto vai para HTTPS.
    RewriteEngine On
    RewriteCond %{REQUEST_URI} !^/\.well-known/acme-challenge/
    RewriteRule ^ https://$Domain%{REQUEST_URI} [R=301,L]
</VirtualHost>

<VirtualHost *:443>
    ServerName $Domain
$common
    SSLEngine on
    SSLCertificateFile "$cert/alista-chain.pem"
    SSLCertificateKeyFile "$cert/alista-key.pem"
    Header always set Strict-Transport-Security "max-age=31536000"
    Header always set X-Content-Type-Options "nosniff"
    Header always set Referrer-Policy "same-origin"
</VirtualHost>

<VirtualHost *:443>
    ServerName www.$Domain
    SSLEngine on
    SSLCertificateFile "$cert/alista-chain.pem"
    SSLCertificateKeyFile "$cert/alista-key.pem"
    Redirect permanent / https://$Domain/
</VirtualHost>
"@
    } else {
        # O here-string termina sem quebra de linha: sem ela, </VirtualHost> grudaria na linha do CustomLog.
        $text += "`r`n</VirtualHost>`r`n"
    }
    [IO.File]::WriteAllText($ApacheConf, $text, (New-Object System.Text.UTF8Encoding($false)))
}

function Apply-Apache([string]$what) {
    $ErrorActionPreference = 'Continue'
    $t = & $httpd -t 2>&1
    $ErrorActionPreference = 'Stop'
    if ($LASTEXITCODE -ne 0) { return "configuração inválida: $($t -join ' ')" }
    if (-not (Confirm "Reiniciar o Apache agora para ${what}? Os outros sites ficam fora por alguns segundos.")) { return 'adiado' }
    Restart-Service -Name $apacheSvc.Name -Force
    Start-Sleep -Seconds 3
    if ((Get-Service -Name $apacheSvc.Name).Status -ne 'Running') { return 'o Apache não voltou' }
    return 'ok'
}

Step 'VirtualHost'
$httpdText = Get-Content $httpdConf -Raw
foreach ($mod in @('rewrite_module', 'headers_module', 'env_module')) {
    if ($httpdText -notmatch "(?m)^\s*LoadModule\s+$mod") { Fail "O módulo $mod do Apache está desligado em $httpdConf. Ative pelo menu do WAMP e rode de novo." }
}
$tlsReady = (Test-Path "$CertDir\alista-chain.pem") -and (Test-Path "$CertDir\alista-key.pem")
Write-VhostConf $tlsReady
Ok "Arquivo próprio: $ApacheConf"

$includeLine = "Include `"$($ApacheConf -replace '\\', '/')`""
$vhostsText = if (Test-Path $vhostsFile) { Get-Content $vhostsFile -Raw } else { '' }
$vhostsBackup = $null
if ($vhostsText -notmatch [regex]::Escape($includeLine)) {
    $vhostsBackup = "$vhostsFile.antes-alista-{0:yyyyMMddHHmmss}" -f (Get-Date)
    Copy-Item $vhostsFile $vhostsBackup
    Add-Content -Path $vhostsFile -Value "`r`n# A Lista`r`n$includeLine`r`n" -Encoding ASCII
    Ok "Incluído em $vhostsFile (cópia em $vhostsBackup)"
} else { Ok "Já incluído em $vhostsFile" }

$r = Apply-Apache 'ativar o site em HTTP'
if ($r -ne 'ok' -and $r -ne 'adiado') {
    # Tira a linha de inclusão de A Lista, para o Apache dos outros sites seguir válido.
    $clean = (Get-Content $vhostsFile) | Where-Object { $_ -ne $includeLine -and $_ -ne '# A Lista' }
    Set-Content -Path $vhostsFile -Value $clean -Encoding Default
    Info 'Inclusão de A Lista retirada do httpd-vhosts.conf; os outros sites seguem como estavam.'
    Fail "Apache: $r"
}
if ($r -eq 'adiado') { Warn 'Apache não reiniciado; o site e o certificado ficam para a próxima execução.' }

# ---------------------------------------------------------------- 4. certificado

Step "Certificado HTTPS ($Domain e www.$Domain)"
if ($SkipCertificate) {
    Info 'Pulado (-SkipCertificate).'
} elseif ($tlsReady) {
    Ok "Certificado já existe em $CertDir; o win-acme renova sozinho."
} elseif ($r -ne 'ok') {
    Warn 'Certificado não emitido porque o Apache não foi reiniciado.'
} else {
    $httpdAll = $httpdText + "`n" + $(if (Test-Path "$apacheDir\conf\extra\httpd-ssl.conf") { Get-Content "$apacheDir\conf\extra\httpd-ssl.conf" -Raw } else { '' }) + "`n" + (Get-Content $vhostsFile -Raw)
    $sslOn = $httpdText -match '(?m)^\s*LoadModule\s+ssl_module'
    $listen443 = $httpdAll -match '(?m)^\s*Listen\s+(\S+:)?443\b'
    if (-not $sslOn -or -not $listen443) {
        Warn 'O Apache não está com mod_ssl e Listen 443 ativos. Ative o SSL do Apache (como nos outros sites com HTTPS) e rode o instalador de novo.'
    } else {
        # DNS: o domínio precisa apontar para este servidor.
        try {
            $myIp = (Invoke-RestMethod -Uri 'https://api.ipify.org' -TimeoutSec 10).ToString().Trim()
            foreach ($h in @($Domain, "www.$Domain")) {
                $ips = @(Resolve-DnsName -Name $h -Type A -Server 8.8.8.8 -ErrorAction Stop | Where-Object { $_.Type -eq 'A' } | ForEach-Object { $_.IPAddress })
                if ($ips -contains $myIp) { Ok "$h aponta para este servidor ($myIp)" } else { Warn "$h aponta para $($ips -join ', '), e este servidor sai por $myIp. Se houver proxy/CDN na frente, ignore." }
            }
        } catch { Warn "Não consegui conferir o DNS: $($_.Exception.Message)" }

        if (-not $WacsPath) {
            foreach ($c in @('C:\win-acme\wacs.exe', 'C:\Program Files\win-acme\wacs.exe', 'C:\tools\win-acme\wacs.exe', "$WampDir\win-acme\wacs.exe")) { if (Test-Path $c) { $WacsPath = $c; break } }
        }
        if (-not $WacsPath -or -not (Test-Path $WacsPath)) {
            if (Confirm 'win-acme não encontrado. Baixar a versão mais recente do GitHub para C:\win-acme?') {
                $rel = Invoke-RestMethod -Uri 'https://api.github.com/repos/win-acme/win-acme/releases/latest' -Headers @{ 'User-Agent' = 'alista-installer' }
                $asset = $rel.assets | Where-Object { $_.name -match '\.x64\.trimmed\.zip$' } | Select-Object -First 1
                if (-not $asset) { $asset = $rel.assets | Where-Object { $_.name -match '\.x64\.pluggable\.zip$' } | Select-Object -First 1 }
                if (-not $asset) { Fail 'Não achei o pacote x64 do win-acme no GitHub. Baixe de https://www.win-acme.com e use -WacsPath.' }
                $zip = Join-Path $env:TEMP $asset.name
                Invoke-WebRequest -Uri $asset.browser_download_url -OutFile $zip -UseBasicParsing
                Expand-Archive -Path $zip -DestinationPath 'C:\win-acme' -Force
                $WacsPath = 'C:\win-acme\wacs.exe'
                Ok "win-acme $($rel.tag_name) instalado em C:\win-acme"
            }
        }
        if (-not $WacsPath -or -not (Test-Path $WacsPath)) {
            Warn 'Sem win-acme, o certificado não foi emitido. Rode de novo com -WacsPath.'
        } else {
            if (-not $AcmeEmail) { $AcmeEmail = Ask "E-mail para avisos do Let's Encrypt (vencimento)" }
            # Recarrega o Apache depois de cada renovação.
            $reload = Join-Path $DataDir 'apache\recarregar-apache.ps1'
            Set-Content -Path $reload -Encoding ASCII -Value @"
# Chamado pelo win-acme depois de emitir ou renovar o certificado de A Lista.
& "$httpd" -t
if (`$LASTEXITCODE -eq 0) { Restart-Service -Name '$($apacheSvc.Name)' -Force }
"@
            $wargs = @('--source', 'manual', '--host', "$Domain,www.$Domain", '--friendlyname', "A Lista ($Domain)",
                '--validation', 'filesystem', '--webroot', $PublicDir,
                '--store', 'pemfiles', '--pemfilespath', $CertDir, '--pemfilesname', 'alista',
                '--installation', 'script', '--script', $reload,
                '--accepttos', '--emailaddress', $AcmeEmail)
            & $WacsPath @wargs
            if (-not ((Test-Path "$CertDir\alista-chain.pem") -and (Test-Path "$CertDir\alista-key.pem"))) {
                Warn "O win-acme não gerou os arquivos em $CertDir. Veja a saída acima; o site segue só em HTTP."
            } else {
                Ok 'Certificado emitido; renovação automática agendada pelo win-acme'
                $tlsReady = $true
                Write-VhostConf $true
                $r2 = Apply-Apache 'ativar o HTTPS'
                if ($r2 -ne 'ok') {
                    Write-VhostConf $false
                    if ($r2 -ne 'adiado') { Restart-Service -Name $apacheSvc.Name -Force }
                    Warn "HTTPS não ativado ($r2). O site segue em HTTP; rode o instalador de novo."
                    $tlsReady = $false
                } else { Ok "HTTPS ativo em https://$Domain" }
            }
        }
    }
}

# ---------------------------------------------------------------- 5. worker agendado

Step "Agendador de Tarefas ($TaskName, a cada 5 minutos)"
if ($SkipTask) {
    Info 'Pulado (-SkipTask).'
} else {
    $cmdFile = Join-Path $DataDir 'worker.cmd'
    Set-Content -Path $cmdFile -Encoding ASCII -Value @"
@echo off
rem Gerado por install\install.ps1. Executado pelo Agendador de Tarefas a cada 5 minutos.
set ALISTA_CONFIG=$ConfigFwd
"$script:Php" "$AppDir\bin\worker.php" >> "$DataDir\logs\worker.log" 2>&1
"@
    $action = New-ScheduledTaskAction -Execute 'cmd.exe' -Argument "/c `"$cmdFile`""
    $trigger = New-ScheduledTaskTrigger -Once -At ((Get-Date).Date) -RepetitionInterval (New-TimeSpan -Minutes 5) -RepetitionDuration (New-TimeSpan -Days 3650)
    $settings = New-ScheduledTaskSettingsSet -MultipleInstances IgnoreNew -ExecutionTimeLimit (New-TimeSpan -Minutes 15) -StartWhenAvailable -DontStopIfGoingOnBatteries -AllowStartIfOnBatteries
    $taskPrincipal = New-ScheduledTaskPrincipal -UserId 'SYSTEM' -LogonType ServiceAccount -RunLevel Highest
    Register-ScheduledTask -TaskName $TaskName -Action $action -Trigger $trigger -Settings $settings -Principal $taskPrincipal -Force | Out-Null
    Start-ScheduledTask -TaskName $TaskName
    Ok "Tarefa registrada (roda como SYSTEM; log em $DataDir\logs\worker.log)"
}

# ---------------------------------------------------------------- 6. conferência final

Step 'Conferência final'
$c = Run-Php @("$AppDir\install\config-tool.php", 'check', $ConfigFile)
try {
    $chk = $c.Out | ConvertFrom-Json
    foreach ($n in @('resend', 'openai', 'anthropic')) {
        $x = $chk.$n
        if ($x.ok) { Ok "$n`: $($x.detail)" } else { Warn "$n`: $($x.detail)" }
    }
} catch { Warn "Teste das chaves falhou: $($c.Out)" }

$base = if ($tlsReady) { "https://$Domain" } else { "http://$Domain" }
try {
    $h = Invoke-WebRequest -Uri "$base/saude" -UseBasicParsing -TimeoutSec 15
    Ok "$base/saude respondeu $($h.StatusCode): $($h.Content)"
} catch { Warn "$base/saude não respondeu como esperado: $($_.Exception.Message)" }
try {
    $d = Invoke-RestMethod -Uri "$base/_diag" -Headers @{ 'X-Diag-Token' = $diagToken } -TimeoutSec 15
    foreach ($p in $d.checks.PSObject.Properties) {
        if ($p.Value.ok) { Ok "diag $($p.Name): $($p.Value.detail)" } else { Warn "diag $($p.Name): $($p.Value.detail)" }
    }
} catch { Warn "Diagnóstico restrito indisponível: $($_.Exception.Message)" }

Write-Host ''
Write-Host '------------------------------------------------------------' -ForegroundColor Magenta
if ($script:Warnings.Count -eq 0) {
    Write-Host "Pronto. A Lista está no ar em $base" -ForegroundColor Green
} else {
    Write-Host "Instalado com $($script:Warnings.Count) pendência(s):" -ForegroundColor Yellow
    foreach ($x in $script:Warnings) { Write-Host "  - $x" -ForegroundColor Yellow }
    Write-Host 'Resolva e rode o instalador de novo; ele só refaz o que falta.'
}
Write-Host ''
Write-Host 'Lembretes:'
Write-Host "  - Resend: domínio $Domain verificado e webhook em https://$Domain/webhooks/resend (eventos email.*)."
Write-Host "  - Atualizador do SABRE: depois de avançar o código, rodar  `"$script:Php`" `"$AppDir\bin\migrate.php`""
Write-Host "    (com ALISTA_CONFIG=$ConfigFwd) e nunca apagar $DataDir."
Write-Host "  - Banco ${DbName}: incluir na rotina de backup do SABRE."
Write-Host "  - Configuração: $ConfigFile   Log desta instalação: $DataDir\logs"
Stop-Log
