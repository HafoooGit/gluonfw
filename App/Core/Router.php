<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Router for processing and matching HTTP paths.
 */
final class Router
{
    private const PLACEHOLDER = '#\(:([a-z]+):([a-zA-Z_][a-zA-Z0-9_]*)\)#';

    public function __construct(private array $routes) {}

    /**
     * Finds the matching controller and method for the given request.
     *
     * @return array [controllerClass, method, params]
     * @throws HttpException 404 if the path does not exist
     */
    public function match(Request $request): array
    {
        $method = $request->method();
        $path   = $request->path();

        $map = $this->routes[$method] ?? [];

        // Exact match
        if (isset($map[$path])) {
            [$class, $action] = $map[$path];
            return [$class, $action, []];
        }

        // Parameterized routes
        foreach ($map as $route => $handler) {
            if (!str_contains($route, '(:')) {
                continue;
            }

            [$pattern, $paramNames] = $this->compile($route);

            if (preg_match($pattern, $path, $matches)) {
                array_shift($matches);
                return [$handler[0], $handler[1], array_combine($paramNames, $matches)];
            }
        }

        throw new HttpException(404, '404 – Page Not Found');
    }

    /**
     * Converts a route definition to a regular expression.
     *
     * Only the literal parts are quoted, so the placeholders stay recognizable.
     *
     * @return array{0: string, 1: list<string>} [regex, parameter names]
     */
    private function compile(string $route): array
    {
        $parts = preg_split(self::PLACEHOLDER, $route, -1, PREG_SPLIT_DELIM_CAPTURE);
        $regex = '';
        $names = [];

        // preg_split returns: literal, type, name, literal, type, name, ...
        foreach ($parts as $i => $part) {
            match ($i % 3) {
                0 => $regex .= preg_quote($part, '#'),
                1 => $regex .= $part === 'num' ? '([0-9]+)' : '([^/]+)',
                2 => $names[] = $part,
            };
        }

        return ['#^' . $regex . '\z#', $names];
    }
}
