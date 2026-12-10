<?php
declare(strict_types=1);

namespace App\Services\Ai;

/**
 * OpenAI Responses API com saída estruturada (text.format json_schema strict) [PRD R4, R6].
 * Provedor primário. Modelo configurável em ai.openai_model.
 */
final class OpenAiProvider implements AiProvider
{
    public function __construct(private HttpJson $http, private string $apiKey, private string $model)
    {
    }

    public function name(): string { return 'openai'; }
    public function model(): string { return $this->model; }
    public function configured(): bool { return $this->apiKey !== '' && $this->model !== ''; }

    public function run(AiRequest $r, float $timeoutSeconds): AiResult
    {
        if (!$this->configured()) {
            throw new AiFailed('disabled', 'openai');
        }
        $content = [['type' => 'input_text', 'text' => "<dados_nao_confiaveis>\n" . $r->data . "\n</dados_nao_confiaveis>"]];
        if ($r->image) {
            $content[] = ['type' => 'input_image', 'image_url' => 'data:' . $r->image['mime'] . ';base64,' . $r->image['base64']];
        }
        $payload = [
            'model' => $this->model,
            'instructions' => $r->instructions,
            'input' => [['role' => 'user', 'content' => $content]],
            'max_output_tokens' => $r->maxOutputTokens,
            'store' => false,
            'text' => ['format' => ['type' => 'json_schema', 'name' => $r->schemaName, 'strict' => true, 'schema' => $r->schema]],
        ];
        if ($r->webSearch) {
            $payload['tools'] = [['type' => 'web_search']];
        }
        try {
            $res = $this->http->post('https://api.openai.com/v1/responses', ['Authorization' => 'Bearer ' . $this->apiKey], $payload, $timeoutSeconds);
        } catch (\RuntimeException $e) {
            throw new AiFailed($e->getMessage(), 'openai');
        }
        if ($res['status'] !== 200) {
            throw new AiFailed('http_' . $res['status'], 'openai');
        }
        $json = json_decode($res['body'], true);
        if (!is_array($json)) {
            throw new AiFailed('invalid_response', 'openai');
        }
        if (($json['status'] ?? '') !== 'completed') {
            throw new AiFailed(($json['status'] ?? '') === 'incomplete' ? 'incomplete' : 'not_completed', 'openai');
        }
        $text = null;
        $sources = [];
        foreach ($json['output'] ?? [] as $item) {
            if (($item['type'] ?? '') !== 'message') {
                continue;
            }
            foreach ($item['content'] ?? [] as $part) {
                if (($part['type'] ?? '') === 'refusal') {
                    throw new AiFailed('refusal', 'openai');
                }
                if (($part['type'] ?? '') === 'output_text') {
                    $text = ($text ?? '') . $part['text'];
                    foreach ($part['annotations'] ?? [] as $a) {
                        if (($a['type'] ?? '') === 'url_citation' && is_string($a['url'] ?? null)) {
                            $sources[] = ['url' => $a['url'], 'title' => $a['title'] ?? null];
                        }
                    }
                }
            }
        }
        $data = is_string($text) ? json_decode($text, true) : null;
        if (!is_array($data)) {
            throw new AiFailed('invalid_json', 'openai');
        }
        return new AiResult($data, 'openai', $this->model, (int) ($json['usage']['input_tokens'] ?? 0), (int) ($json['usage']['output_tokens'] ?? 0), $sources);
    }
}
