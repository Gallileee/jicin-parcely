<?php

declare(strict_types=1);

namespace Parcely\Http;

final readonly class Request
{
    /** @param array<string, mixed> $query */
    public function __construct(
        public string $method,
        public string $path,
        private array $query,
    ) {
    }

    public static function fromGlobals(): self
    {
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

        return new self(
            strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'),
            is_string($path) ? rawurldecode($path) : '/',
            $_GET,
        );
    }

    /** All query parameters are read here, so an array (?ku[]=1) or broken text never gets any further. */
    public function query(string $key): ?string
    {
        $value = $this->query[$key] ?? null;
        if ($value === null) {
            return null;
        }
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || str_contains($value, "\0")) {
            throw new HttpException(400, 'invalid_parameter');
        }

        return $value;
    }
}
