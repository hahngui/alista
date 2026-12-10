<?php
declare(strict_types=1);

namespace App\Services\Ai;

/**
 * Anthropic Messages API com saída estruturada (output_config.format json_schema) [PRD R5].
 * Alternativa configurável. Chamada HTTP direta porque o SABRE não roda Composer.
 * Modelo configurável em ai.anthropic_model (padrão claude-opus-5-5, esforço baixo para extração).
 */
final class AnthropicProvider implements AiProvider
{
    public function __construct(private HttpJson $http, private string $apiKey, private string $model, private string $effort = 'low')
    {
    }

    public function name(): string { return 'anthropic'; }
    public function model(): string { return $this->model; }
    public function configured(): bool { return $this->apiKey !== '' && $this->model !== ''; }

    public function run(AiRequest $r, float $timeoutSeconds): AiResult
    {
        if (!$this->configured()) {
            throw new AiFailed('disabled', 'anthropic');
        }
        $content = [];
        if ($r->image) {
            $content[] = ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $r->image['mime'], 'data' => $r->image['base64']]];
        }
        $content[] = ['type' => 'text', 'text' => "<dados_nao_confiaveis>\n" . $r->data . "\n</dados_nao_confiaveis>"];
        $payload = [
            'model' => $this->model,
            'max_tokens' => max(2000, $r->maxOutputTokens),
            'system' => $r->instructions,
            'messages' => [['role' => 'user', 'content' => $content]],
            'output_config' => ['effort' => $this->effort, 'format' => ['type' => 'json_schema', 'schema' => $r->schema]],
            'fallbacks' => 'default',
        ];
        if ($r->webSearch) {
            $payload['tools'] = [['type' => 'web_search_20260318', 'name' => 'web_search', 'max_uses' => 3]];
        }
        try {
            $res = $this->http->post('https://api.anthropic.com/v1/messages', [
                'x-api-key' => $this->apiKey,
                'anthropic-version' => '2026-10-21',
                'anthropic-beta' => 'server-side-fallback-2026-07-01',
            ], $payload, $timeoutSeconds);
        } catch (\RuntimeException $e) {
            throw new AiFailed($e->getMessage(), 'anthropic');
        }
        if ($res['status'] !== 200) {
            throw new AiFailed('http_' . $res['status'], 'anthropic');
        }
        $json = json_decode($res['body'], true);
        if (!is_array($json)) {
            throw new AiFailed('invalid_response', 'anthropic');
        }
        $stop = $json['stop_reason'] ?? '';
        if ($stop === 'refusal') {
            throw new AiFailed('refusal', 'anthropic');
        }
        if ($stop === 'max_tokens') {
            throw new AiFailed('incomplete', 'anthropic');
        }
        $text = null;
        $sources = [];
        foreach ($json['content'] ?? [] as $block) {
            $type = $block['type'] ?? '';
            if ($type === 'text') {
                $text = $block['text'];
                foreach ($block['citations'] ?? [] as $c) {
                    if (is_string($c['url'] ?? null)) {
                        $sources[] = ['url' => $c['url'], 'title' => $c['title'] ?? null];
                    }
                }
            } elseif ($type === 'web_search_tool_result' && array_is_list($block['content'] ?? null)) {
                foreach ($block['content'] as $hit) {
                    if (is_string($hit['url'] ?? null)) {
                        $sources[] = ['url' => $hit['url'], 'title' => $hit['title'] ?? null];
                    }
                }
            }
        }
        $data = is_string($text) ? json_decode($text, true) : null;
        if (!is_array($data)) {
            throw new AiFailed('invalid_json', 'anthropic');
        }
        return new AiResult($data, 'anthropic', (string) ($json['model'] ?? $this->model), (int) ($json['usage']['input_tokens'] ?? 0), (int) ($json['usage']['output_tokens'] ?? 0), $sources);
    }
}
