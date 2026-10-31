<?php
declare(strict_types=1);

namespace Filebox\Http;

final class Router
{
    private array $routes = [];

    public function add(array $methods, string $pattern, callable $handler): void
    {
        $this->routes[] = [$methods, $pattern, $handler];
    }

    public function dispatch(Request $request): void
    {
        $allowed = [];
        foreach ($this->routes as [$methods, $pattern, $handler]) {
            if (!preg_match($pattern, $request->path, $matches)) {
                continue;
            }
            if (in_array($request->method, $methods, true)) {
                if (!in_array($request->method, ['GET', 'HEAD'], true)) {
                    Session::verify();
                }
                $handler(...array_slice($matches, 1));
                return;
            }
            $allowed = array_merge($allowed, $methods);
        }
        if ($allowed) {
            header('Allow: ' . implode(', ', array_unique($allowed)));
            throw new HttpException('This HTTP method is not allowed for this route.', 405);
        }
        throw new HttpException('This page or endpoint does not exist.', 404);
    }
}
