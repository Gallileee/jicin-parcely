<?php

declare(strict_types=1);

namespace Parcely;

/**
 * Defers creating an expensive dependency (the DB connection) until a route needs it,
 * so cached responses and 404s never open a connection.
 *
 * @template T
 */
final class Lazy
{
    /** @var T|null */
    private mixed $value = null;

    /** @param \Closure(): T $factory */
    public function __construct(private readonly \Closure $factory)
    {
    }

    /** @return T */
    public function get(): mixed
    {
        return $this->value ??= ($this->factory)();
    }
}
