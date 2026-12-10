<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Templates PHP em views/. Escape com $e(), componentes com ALista\UI.
 * Uma página escolhe o layout com $layout = 'app' (padrão) ou 'public'.
 */
final class View
{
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
