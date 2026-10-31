<?php
declare(strict_types=1);

namespace Filebox\Http;

use JsonException;

final class Request
{
    public readonly string $method;
    public readonly string $basePath;
    public readonly string $path;

    public function __construct()
    {
        $this->method = $_SERVER['REQUEST_METHOD'];
        $uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
        if (!is_string($uri)) {
            throw new HttpException('Invalid request URL.');
        }
        $directory = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME']));
        $directory = $directory === '/' ? '' : $directory;
        // The root Apache bridge internally adds /public; it is not part of the URL.
        if (str_ends_with($directory, '/public') && !str_starts_with($uri, $directory . '/')) {
            $directory = substr($directory, 0, -7);
        }
        $this->basePath = $directory;
        $this->path = substr($uri, strlen($directory)) ?: '/';
    }

    public function url(string $path = '/'): string
    {
        return $this->basePath . '/' . ltrim($path, '/');
    }

    public function input(): array
    {
        if ($this->method === 'POST' && empty($_POST) && empty($_FILES)
            && !str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')
            && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            throw new HttpException('The request exceeds the PHP upload limit.', 413);
        }
        if (str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) {
            try {
                $body = json_decode(file_get_contents('php://input'), false, 32, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                throw new HttpException('The request body must be valid JSON.');
            }
            if (!$body instanceof \stdClass) {
                throw new HttpException('The JSON body must be an object.');
            }
            return (array) $body;
        }
        return $_POST;
    }
}
