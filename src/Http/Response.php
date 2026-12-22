<?php

declare(strict_types=1);

namespace Parcely\Http;

final readonly class Response
{
    /** @param array<string, string> $headers */
    private function __construct(
        public int $status,
        public string|\Closure $body,
        public array $headers,
    ) {
    }

    public static function json(mixed $data, int $status = 200): self
    {
        $body = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return new self($status, $body, ['Content-Type' => 'application/json; charset=utf-8']);
    }

    /** @param array<string, string> $headers */
    public static function binary(string $body, string $contentType, int $status = 200, array $headers = []): self
    {
        return new self($status, $body, ['Content-Type' => $contentType] + $headers);
    }

    /**
     * A large body written straight to the output instead of being built in memory first.
     *
     * @param \Closure(): void        $write
     * @param array<string, string> $headers
     */
    public static function stream(\Closure $write, string $contentType, array $headers = []): self
    {
        return new self(200, $write, ['Content-Type' => $contentType] + $headers);
    }

    public static function empty(int $status): self
    {
        return new self($status, '', []);
    }

    public function withHeader(string $name, string $value): self
    {
        return new self($this->status, $this->body, [$name => $value] + $this->headers);
    }

    public function send(): void
    {
        http_response_code($this->status);
        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value);
        }
        if ($this->body instanceof \Closure) {
            ($this->body)();
        } else {
            echo $this->body;
        }
    }
}
