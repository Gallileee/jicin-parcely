<?php

declare(strict_types=1);

namespace Parcely\Http;

/** An error the client caused or should know about; `errorCode` is a stable machine-readable identifier. */
final class HttpException extends \RuntimeException
{
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
    ) {
        parent::__construct($errorCode, $status);
    }
}
