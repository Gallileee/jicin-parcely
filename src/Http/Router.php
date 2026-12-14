<?php

declare(strict_types=1);

namespace Parcely\Http;

/**
 * Minimal router: GET routes with `{name}` placeholders matching one path segment
 * (anything except `/` and `.`), so `/tiles/{z}/{x}/{y}.pbf` works as expected.
 */
final class Router
{
    /** @var list<array{regex: string, handler: callable}> */
    private array $routes = [];

    public function get(string $pattern, callable $handler): void
    {
        $quoted = preg_quote($pattern, '#');
        $regex = preg_replace('#\\\\\{(\w+)\\\\\}#', '(?P<$1>[^/.]+)', $quoted);

        $this->routes[] = ['regex' => '#^' . $regex . '$#', 'handler' => $handler];
    }

    public function dispatch(Request $request): Response
    {
        if ($request->method === 'GET' || $request->method === 'HEAD') {
            foreach ($this->routes as $route) {
                if (preg_match($route['regex'], $request->path, $matches) === 1) {
                    $params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);

                    return ($route['handler'])($request, $params);
                }
            }
        }

        throw new HttpException(404, 'not_found');
    }
}
