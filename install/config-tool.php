<?php
declare(strict_types=1);

/**
 * Ajudante do instalador (install/install.ps1). Lida com o config.php de produção em PHP,
 * para não depender de escapes do PowerShell. Segredos entram por STDIN (JSON) e nunca pela linha de comando.
 *
 *   php install/config-tool.php status <config.php>        JSON: o que já está preenchido (sem revelar segredos)
 *   php install/config-tool.php write  <config.php>        lê JSON do STDIN, mescla, gera o que falta e grava;
 *                                                          responde JSON com a senha do banco e o token do diagnóstico
 *   php install/config-tool.php check  <config.php>        testa as chaves de Resend, OpenAI e Anthropic
 *
 * Gerados automaticamente quando ausentes: app.key, db.password, diagnostics.token e o par VAPID (push).
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$cmd  = $argv[1] ?? '';
$path = $argv[2] ?? '';
if ($cmd === '' || $path === '') {
    fwrite(STDERR, "Uso: php config-tool.php status|write|check <config.php>\n");
    exit(2);
}

/** @return array<string,mixed> */
function load_config(string $path): array
{
    if (!is_file($path)) {
        return [];
    }
    $v = require $path;
    return is_array($v) ? $v : [];
}

function get(array $a, string $key, mixed $default = ''): mixed
{
    foreach (explode('.', $key) as $p) {
        if (!is_array($a) || !array_key_exists($p, $a)) {
            return $default;
        }
        $a = $a[$p];
    }
    return $a;
}

function set(array &$a, string $key, mixed $value): void
{
    $ref = &$a;
    foreach (explode('.', $key) as $p) {
        if (!isset($ref[$p]) || !is_array($ref[$p])) {
            $ref[$p] = $ref[$p] ?? [];
        }
        $ref = &$ref[$p];
    }
    $ref = $value;
}

function out(array $data): void
{
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), PHP_EOL;
}

/** Chaves que o instalador pergunta. true = segredo (só informa se está preenchido). */
const FIELDS = [
    'resend.api_key'        => true,
    'resend.webhook_secret' => true,
    'resend.from'           => false,
    'ai.openai_key'         => true,
    'ai.anthropic_key'      => true,
    'ops.operators'         => false,
    'push.subject'          => false,
];

$cfg = load_config($path);

switch ($cmd) {
    case 'status':
        $s = ['exists' => is_file($path)];
        foreach (FIELDS as $k => $secret) {
            $v = get($cfg, $k, '');
            $filled = is_array($v) ? $v !== [] : trim((string) $v) !== '';
            $s[$k] = $secret ? $filled : ($filled ? $v : null);
        }
        $s['generated'] = [
            'app.key'           => strlen((string) get($cfg, 'app.key')) >= 32,
            'db.password'       => (string) get($cfg, 'db.password') !== '',
            'diagnostics.token' => strlen((string) get($cfg, 'diagnostics.token')) >= 24,
            'push.keys'         => (string) get($cfg, 'push.public_key') !== '',
        ];
        out($s);
        exit(0);

    case 'write':
        $in = json_decode((string) stream_get_contents(STDIN), true);
        if (!is_array($in)) {
            fwrite(STDERR, "JSON inválido no STDIN.\n");
            exit(2);
        }
        $domain  = (string) ($in['domain'] ?? 'alista.com.br');
        $dataDir = rtrim(str_replace('\\', '/', (string) ($in['data_dir'] ?? 'C:/wamp64/data/alista')), '/');

        // Valores fixos do ambiente: sempre reescritos a partir dos parâmetros do instalador.
        set($cfg, 'app.env', 'production');
        set($cfg, 'app.debug', false);
        set($cfg, 'app.url', 'https://' . $domain);
        set($cfg, 'mail.driver', 'resend');
        set($cfg, 'db.host', '127.0.0.1');
        set($cfg, 'db.port', (int) ($in['db_port'] ?? 3307));
        set($cfg, 'db.database', (string) ($in['db_name'] ?? 'alista'));
        set($cfg, 'db.username', (string) ($in['db_user'] ?? 'alista'));
        set($cfg, 'paths.data', $dataDir);
        set($cfg, 'paths.logs', $dataDir . '/logs');
        set($cfg, 'paths.private', $dataDir . '/private');
        set($cfg, 'paths.cache', $dataDir . '/cache');

        // Respostas do usuário: só substituem quando vieram preenchidas.
        foreach (array_keys(FIELDS) as $k) {
            if (!array_key_exists($k, $in['answers'] ?? [])) {
                continue;
            }
            $v = $in['answers'][$k];
            if ($k === 'ops.operators') {
                $list = array_values(array_filter(array_map('trim', preg_split('/[,;\s]+/', (string) $v) ?: [])));
                if ($list !== []) {
                    set($cfg, $k, $list);
                }
                continue;
            }
            if (trim((string) $v) !== '') {
                set($cfg, $k, trim((string) $v));
            }
        }

        // Gerados quando faltam.
        if (strlen((string) get($cfg, 'app.key')) < 32) {
            set($cfg, 'app.key', bin2hex(random_bytes(32)));
        }
        if ((string) get($cfg, 'db.password') === '') {
            set($cfg, 'db.password', bin2hex(random_bytes(20)));
        }
        if (strlen((string) get($cfg, 'diagnostics.token')) < 24) {
            set($cfg, 'diagnostics.token', bin2hex(random_bytes(24)));
        }
        $opensslConf = (string) ($in['openssl_conf'] ?? '');
        if ($opensslConf !== '' && is_file($opensslConf)) {
            set($cfg, 'push.openssl_conf', str_replace('\\', '/', $opensslConf));
        }
        $pushWarning = null;
        if ((string) get($cfg, 'push.public_key') === '') {
            require dirname(__DIR__) . '/app/Services/Push/WebPush.php';
            try {
                $conf = (string) get($cfg, 'push.openssl_conf');
                $k = App\Services\Push\WebPush::generateKeys($conf !== '' ? $conf : null);
                if ($k['public'] !== '') {
                    set($cfg, 'push.public_key', $k['public']);
                    set($cfg, 'push.private_key', $k['private_pem']);
                }
            } catch (Throwable $e) {
                $pushWarning = $e->getMessage();
            }
        }
        if ((string) get($cfg, 'push.subject') === '') {
            $ops = get($cfg, 'ops.operators', []);
            set($cfg, 'push.subject', 'mailto:' . (is_array($ops) && $ops !== [] ? $ops[0] : 'ola@' . $domain));
        }

        $php = "<?php\n"
            . "// Configuração de produção de A Lista. Gerado por install/install.ps1 em " . gmdate('Y-m-d H:i') . " UTC.\n"
            . "// Contém segredos: não copie para o Git nem para public. Pode ser editado à mão; rode o instalador de novo para completar.\n"
            . 'return ' . var_export($cfg, true) . ";\n";
        $dir = dirname($path);
        if (!is_dir($dir) && !mkdir($dir, 0700, true)) {
            fwrite(STDERR, "Não consegui criar $dir\n");
            exit(1);
        }
        $tmp = $path . '.tmp';
        if (file_put_contents($tmp, $php) === false || !rename($tmp, $path)) {
            fwrite(STDERR, "Não consegui gravar $path\n");
            exit(1);
        }
        out([
            'db_password'  => get($cfg, 'db.password'),
            'diag_token'   => get($cfg, 'diagnostics.token'),
            'push_warning' => $pushWarning,
        ]);
        exit(0);

    case 'check':
        $res = [];
        $res['resend']    = probe('https://api.resend.com/domains', ['Authorization: Bearer ' . get($cfg, 'resend.api_key')], (string) get($cfg, 'resend.api_key'), 'resend');
        $res['openai']    = probe('https://api.openai.com/v1/models', ['Authorization: Bearer ' . get($cfg, 'ai.openai_key')], (string) get($cfg, 'ai.openai_key'), 'openai');
        $res['anthropic'] = probe('https://api.anthropic.com/v1/models', ['x-api-key: ' . get($cfg, 'ai.anthropic_key'), 'anthropic-version: 2023-06-01'], (string) get($cfg, 'ai.anthropic_key'), 'anthropic');
        out($res);
        exit(0);

    default:
        fwrite(STDERR, "Comando desconhecido: $cmd\n");
        exit(2);
}

/** @return array{ok:bool, detail:string} */
function probe(string $url, array $headers, string $key, string $kind): array
{
    if ($key === '') {
        return ['ok' => false, 'detail' => 'chave ausente'];
    }
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'detail' => 'extensão curl ausente'];
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_TIMEOUT        => 15,
    ]);
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err  = curl_error($ch);
    curl_close($ch);
    if ($body === false) {
        return ['ok' => false, 'detail' => 'sem conexão: ' . $err];
    }
    if ($code === 200) {
        if ($kind === 'resend') {
            $j = json_decode((string) $body, true);
            $names = array_column($j['data'] ?? [], 'status', 'name');
            return ['ok' => true, 'detail' => 'chave válida; domínios: ' . json_encode($names, JSON_UNESCAPED_SLASHES)];
        }
        return ['ok' => true, 'detail' => 'chave válida'];
    }
    // Chave do Resend restrita a envio não lista domínios, mas o 401 "restricted_api_key" prova que ela existe.
    if ($kind === 'resend' && $code === 401 && str_contains((string) $body, 'restricted_api_key')) {
        return ['ok' => true, 'detail' => 'chave válida (só envio)'];
    }
    return ['ok' => false, 'detail' => "HTTP $code"];
}
