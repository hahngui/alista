<?php
declare(strict_types=1);

namespace App\Services\Mcp;

/**
 * Protocolo MCP sobre Streamable HTTP, sem estado, só com respostas JSON (sem SSE).
 *
 * Fala as duas eras do protocolo:
 *  - 2026-07-28: sem initialize, versão e capacidades em params._meta a cada pedido, server/discover,
 *    cabeçalhos MCP-Protocol-Version / Mcp-Method / Mcp-Name conferidos com o corpo;
 *  - 2025-03-26 a 2025-11-25: handshake initialize, sem Mcp-Session-Id (o servidor não cria sessão).
 */
final class McpServer
{
    public const array MODERN = ['2026-07-28'];
    public const array LEGACY = ['2025-11-25', '2025-06-18', '2025-03-26'];
    public const string NAME = 'a-lista';
    public const string VERSION = '1.0.0';
    private const string META_VERSION = 'io.modelcontextprotocol/protocolVersion';

    public const string INSTRUCTIONS = 'A Lista é a lista de presentes da família. Use ver_familia para descobrir as pessoas e os ids, '
        . 'ver_minha_lista e adicionar_desejo para a lista de quem está conectado, ver_lista_de e reservar_presente para presentear alguém. '
        . 'Regra principal: o dono de uma lista nunca sabe o que foi reservado para ele; não tente descobrir nem contar. '
        . 'Desejo novo aparece para todos os grupos da pessoa, a não ser que ela peça outra coisa. Confirme com a pessoa antes de reservar ou liberar um presente. Responda em português simples.';

    public function __construct(private McpTools $tools)
    {
    }

    /**
     * @param mixed $msg corpo JSON já decodificado
     * @param array<string,string> $headers cabeçalhos em minúsculas
     * @return array{0:int,1:array|null} status HTTP e corpo (null = sem corpo)
     */
    public function handle(mixed $msg, array $headers, int $accountId): array
    {
        if (is_array($msg) && array_is_list($msg) && $msg !== []) {
            // Lote JSON-RPC (só 2025-03-26 permitia). Responde aos pedidos, ignora notificações.
            $out = [];
            foreach ($msg as $m) {
                [, $body] = $this->one($m, $headers, $accountId, false);
                if ($body !== null) {
                    $out[] = $body;
                }
            }
            return $out === [] ? [202, null] : [200, $out];
        }
        return $this->one($msg, $headers, $accountId, true);
    }

    /** @return array{0:int,1:array|null} */
    private function one(mixed $msg, array $headers, int $accountId, bool $checkHeaders): array
    {
        if (!is_array($msg) || ($msg['jsonrpc'] ?? null) !== '2.0') {
            return [400, self::error(null, -32600, 'Pedido JSON-RPC inválido.')];
        }
        if (!isset($msg['method'])) {
            return [202, null]; // resposta do cliente a algo que não pedimos: só aceita
        }
        $method = $msg['method'];
        $hasId = array_key_exists('id', $msg);
        $id = $msg['id'] ?? null;
        if (!is_string($method) || ($hasId && !is_string($id) && !is_int($id))) {
            return [400, self::error($hasId ? $id : null, -32600, 'Pedido JSON-RPC inválido.')];
        }
        if (!$hasId) {
            return [202, null]; // notificações (initialized, cancelled...) não exigem nada aqui
        }
        $params = $msg['params'] ?? [];
        if (!is_array($params)) {
            return [200, self::error($id, -32602, 'params precisa ser um objeto.')];
        }

        try {
            if ($method === 'initialize') {
                return [200, self::ok($id, $this->initialize($params))];
            }
            $modern = $this->modernVersion($params, $headers, $method, $checkHeaders);
            $result = $this->dispatch($method, $params, $accountId, $modern);
            if ($modern !== null) {
                $result = ['resultType' => 'complete'] + $result;
                $result['_meta'] = ($result['_meta'] ?? []) + ['io.modelcontextprotocol/serverInfo' => self::serverInfo()];
            }
            return [200, self::ok($id, $result)];
        } catch (McpError $e) {
            return [$e->httpStatus, self::error($id, $e->getCode(), $e->getMessage(), $e->data)];
        }
    }

    /** Handshake das versões 2025-x. Devolve a versão pedida se suportada, senão a mais nova. */
    private function initialize(array $params): array
    {
        $asked = (string) ($params['protocolVersion'] ?? '');
        $version = in_array($asked, self::LEGACY, true) ? $asked : self::LEGACY[0];
        return [
            'protocolVersion' => $version,
            'capabilities' => ['tools' => ['listChanged' => false]],
            'serverInfo' => self::serverInfo(),
            'instructions' => self::INSTRUCTIONS,
        ];
    }

    /**
     * Versão moderna em uso (2026-07-28) ou null para as anteriores. Confere cabeçalhos contra o corpo.
     * @throws McpError
     */
    private function modernVersion(array $params, array $headers, string $method, bool $checkHeaders): ?string
    {
        $meta = is_array($params['_meta'] ?? null) ? $params['_meta'] : [];
        $bodyVersion = isset($meta[self::META_VERSION]) ? (string) $meta[self::META_VERSION] : null;
        $header = $headers['mcp-protocol-version'] ?? null;
        $version = $bodyVersion ?? $header;

        if ($version === null || in_array($version, self::LEGACY, true)) {
            return null;
        }
        if (!in_array($version, self::MODERN, true)) {
            throw new McpError(-32022, 'Versão do protocolo não suportada: ' . $version, 400, [
                'supported' => array_merge(self::MODERN, self::LEGACY), 'requested' => $version,
            ]);
        }
        if ($checkHeaders) {
            if ($bodyVersion !== null && $header !== $bodyVersion) {
                throw new McpError(-32020, 'Header mismatch: MCP-Protocol-Version não confere com _meta.', 400);
            }
            if (($headers['mcp-method'] ?? null) !== $method) {
                throw new McpError(-32020, 'Header mismatch: Mcp-Method ausente ou diferente do corpo.', 400);
            }
            if (in_array($method, ['tools/call', 'resources/read', 'prompts/get'], true)) {
                $name = (string) ($params['name'] ?? $params['uri'] ?? '');
                if (self::decodeHeader($headers['mcp-name'] ?? null) !== $name) {
                    throw new McpError(-32020, 'Header mismatch: Mcp-Name ausente ou diferente do corpo.', 400);
                }
            }
        }
        return $version;
    }

    private function dispatch(string $method, array $params, int $accountId, ?string $modern): array
    {
        $cache = $modern !== null ? ['ttlMs' => 3_600_000, 'cacheScope' => 'private'] : [];
        return match ($method) {
            'server/discover' => [
                'supportedVersions' => array_merge(self::MODERN, self::LEGACY),
                'capabilities' => ['tools' => new \stdClass()],
                'instructions' => self::INSTRUCTIONS,
                'ttlMs' => 3_600_000, 'cacheScope' => 'public',
            ],
            'ping', 'logging/setLevel' => [],
            'tools/list' => ['tools' => $this->tools->definitions()] + $cache,
            'tools/call' => $this->callTool($params, $accountId),
            // Sem recursos nem prompts; responde vazio para clientes que perguntam assim mesmo.
            'resources/list' => ['resources' => []] + $cache,
            'resources/templates/list' => ['resourceTemplates' => []] + $cache,
            'prompts/list' => ['prompts' => []] + $cache,
            default => throw new McpError(-32601, 'Método não encontrado: ' . $method, $modern !== null ? 404 : 200),
        };
    }

    private function callTool(array $params, int $accountId): array
    {
        $name = $params['name'] ?? null;
        if (!is_string($name) || $name === '') {
            throw new McpError(-32602, 'Informe o nome da ferramenta.');
        }
        $args = $params['arguments'] ?? [];
        if (!is_array($args)) {
            throw new McpError(-32602, 'arguments precisa ser um objeto.');
        }
        return $this->tools->call($name, $args, $accountId);
    }

    /** Valor de cabeçalho com a codificação =?base64?...?= decodificada. */
    public static function decodeHeader(?string $v): ?string
    {
        if ($v !== null && preg_match('/^=\?base64\?([A-Za-z0-9+\/=]*)\?=$/', $v, $m)) {
            $d = base64_decode($m[1], true);
            return $d === false ? null : $d;
        }
        return $v;
    }

    /** @return array{name:string,title:string,version:string} */
    public static function serverInfo(): array
    {
        return ['name' => self::NAME, 'title' => 'A Lista', 'version' => self::VERSION];
    }

    private static function ok(mixed $id, array $result): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result === [] ? new \stdClass() : $result];
    }

    public static function error(mixed $id, int $code, string $message, mixed $data = null): array
    {
        $err = ['code' => $code, 'message' => $message];
        if ($data !== null) {
            $err['data'] = $data;
        }
        return ['jsonrpc' => '2.0', 'id' => $id, 'error' => $err];
    }
}
