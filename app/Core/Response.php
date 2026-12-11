<?php
declare(strict_types=1);

namespace App\Core;

final class Response
{
    /** @var array<string,array{value:string,maxAge:int,secure:bool}> cookies a gravar (ver Cookies) */
    public array $cookies = [];

    /** @param array<string,string> $headers */
    public function __construct(
        public string $body = '',
        public int $status = 200,
        public array $headers = [],
    ) {
        $this->headers += ['Content-Type' => 'text/html; charset=utf-8'];
    }

    public static function html(string $html, int $status = 200): self
    {
        return new self($html, $status);
    }

    public static function json(mixed $data, int $status = 200): self
    {
        return new self(
            json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            $status,
            ['Content-Type' => 'application/json; charset=utf-8'],
        );
    }

    public static function redirect(string $to, int $status = 303): self
    {
        return new self('', $status, ['Location' => $to]);
    }

    public function withHeader(string $name, string $value): self
    {
        $this->headers[$name] = $value;
        return $this;
    }

    public function send(): void
    {
        http_response_code($this->status);
        foreach ($this->headers as $k => $v) {
            header("$k: $v");
        }
        foreach ($this->cookies as $name => $c) {
            setcookie($name, $c['value'], [
                'expires'  => $c['maxAge'] > 0 ? time() + $c['maxAge'] : 1,
                'path'     => '/',
                'secure'   => $c['secure'],
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        echo $this->body;
    }
}
