<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Templates PHP em views/. Escape com $e(), componentes com ALista\UI.
 * Uma página escolhe o layout com $layout = 'app' (padrão) ou 'public'.
 */
final class View
{
    /** Query string da requisição atual; usada por \$back() para respeitar ?volta= vindo de outra tela. */
    public array $query = [];

    public function __construct(private string $dir)
    {
    }

    /** @param array<string,mixed> $data */
    public function render(string $template, array $data = [], ?string $layout = 'app'): string
    {
        $content = $this->renderFile("$this->dir/$template.php", $data);
        if ($layout === null) {
            return $content;
        }
        return $this->renderFile("$this->dir/layouts/$layout.php", $data + ['content' => $content]);
    }

    /** @param array<string,mixed> $__data */
    private function renderFile(string $__file, array $__data): string
    {
        if (!is_file($__file)) {
            throw new \RuntimeException("View não encontrada: $__file");
        }
        $e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $__q = $this->query;
        /**
         * Destino do botão Voltar: o pai lógico da tela, ou ?volta= quando quem abriu a tela passou outro caminho
         * interno (a mesma tela pode ser aberta de lugares diferentes). Nunca usa o histórico do navegador.
         */
        $back = static function (string $default) use ($__q): string {
            $to = $__q['volta'] ?? '';
            return (is_string($to) && str_starts_with($to, '/') && !str_starts_with($to, '//') && !str_contains($to, '\\') && !preg_match('/[\r\n]/', $to)) ? $to : $default;
        };
        /** Rótulo do Voltar: o nome do pai lógico, ou "Voltar" quando ?volta= mandou para outro lugar. */
        $backLabel = static fn (string $label): string => $back("\0") === "\0" ? $label : 'Voltar';
        extract($__data, EXTR_SKIP);
        ob_start();
        try {
            require $__file;
            return (string) ob_get_clean();
        } catch (\Throwable $t) {
            ob_end_clean();
            throw $t;
        }
    }
}
