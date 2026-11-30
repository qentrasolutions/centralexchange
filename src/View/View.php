<?php

declare(strict_types=1);

namespace CentralExchange\View;

use RuntimeException;

/**
 * Schlanke PHP-Templates. Jede Ausgabe läuft über e() (XSS-Schutz, NF-SEC-07).
 */
final class View
{
    /** @var array<string, mixed> */
    private array $shared = [];

    public function __construct(private readonly string $templateDir)
    {
    }

    public function share(string $key, mixed $value): void
    {
        $this->shared[$key] = $value;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function render(string $template, array $data = [], ?string $layout = null): string
    {
        $content = $this->renderFile($template, $data);
        if ($layout === null) {
            return $content;
        }

        return $this->renderFile($layout, ['content' => $content] + $data);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function partial(string $template, array $data = []): string
    {
        return $this->renderFile($template, $data);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function renderFile(string $template, array $data): string
    {
        if (!preg_match('/^[a-z0-9_\/-]+$/', $template)) {
            throw new RuntimeException('Ungültiger Template-Name');
        }
        $file = $this->templateDir . '/' . $template . '.php';
        if (!is_file($file)) {
            throw new RuntimeException("Template {$template} fehlt");
        }

        $view = $this;
        extract($this->shared + $data, EXTR_SKIP);
        ob_start();
        try {
            include $file;
        } finally {
            $output = (string) ob_get_clean();
        }

        return $output;
    }

    public static function escape(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
