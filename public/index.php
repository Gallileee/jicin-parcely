<?php

declare(strict_types=1);

use Parcely\App;
use Parcely\Http\ErrorHandler;
use Parcely\Http\Request;

require __DIR__ . '/../vendor/autoload.php';

try {
    $response = App::build()->dispatch(Request::fromGlobals());
} catch (\Throwable $e) {
    $response = ErrorHandler::toResponse($e);
}

$response->send();
