<?php
declare(strict_types=1);

namespace Filebox;

use Filebox\Controllers\FileController;
use Filebox\Controllers\ItemController;
use Filebox\Controllers\LibraryController;
use Filebox\Http\HttpException;
use Filebox\Http\Request;
use Filebox\Http\Response;
use Filebox\Http\Router;
use Filebox\Http\Session;
use Filebox\Repositories\ItemRepository;
use Filebox\Services\FileStorage;
use Filebox\Services\ItemService;
use Filebox\Services\UploadPolicy;
use Throwable;

final class Application
{
    public function __construct(private readonly string $root, private readonly array $config)
    {
    }

    public function run(): void
    {
        $request = null;
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');
        try {
            $request = new Request();
            Session::start($request->basePath);
            $router = new Router();
            $library = new LibraryController($this->root . DIRECTORY_SEPARATOR . 'resources' . DIRECTORY_SEPARATOR . 'views', $request);
            $router->add(['GET', 'HEAD'], '~^/$~', $library->index(...));
            $repository = new ItemRepository(new Database($this->config['database']));
            $storage = new FileStorage($this->config['storage_path']);
            $policy = new UploadPolicy($this->config['upload_max_bytes']);
            $items = new ItemController($request, $repository, new ItemService($repository, $storage, $policy), $policy);
            $files = new FileController($request, $repository, $storage);
            $router->add(['GET'], '~^/api/items$~', $items->index(...));
            $router->add(['POST'], '~^/api/files$~', $items->upload(...));
            $router->add(['POST'], '~^/api/notes$~', $items->addNote(...));
            $router->add(['PATCH'], '~^/api/items/([^/]+)$~', $items->update(...));
            $router->add(['DELETE'], '~^/api/items/([^/]+)$~', $items->delete(...));
            $router->add(['GET', 'HEAD'], '~^/files/([^/]+)/download$~', fn (string $id) => $files->show($id, true));
            $router->add(['GET', 'HEAD'], '~^/files/([^/]+)$~', $files->show(...));
            $router->dispatch($request);
        } catch (Throwable $error) {
            if (!$error instanceof HttpException) {
                error_log((string) $error);
            }
            if (headers_sent()) {
                error_log('Response interrupted: ' . $error->getMessage());
                return;
            }
            header_remove('Content-Length');
            header_remove('Content-Range');
            header_remove('Content-Disposition');
            $status = $error instanceof HttpException ? $error->status : 500;
            $message = $error instanceof HttpException ? $error->getMessage()
                : 'The server could not complete this request. Check the database and application log.';
            if ($_SERVER['REQUEST_METHOD'] === 'HEAD') {
                http_response_code($status);
            } elseif ($request && !str_starts_with($request->path, '/api/') && !str_starts_with($request->path, '/files/')) {
                http_response_code($status);
                header('Content-Type: text/html; charset=utf-8');
                $url = htmlspecialchars($request->url(), ENT_QUOTES, 'UTF-8');
                require $this->root . DIRECTORY_SEPARATOR . 'resources' . DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR . 'error.php';
            } else {
                Response::json(['success' => false, 'message' => $message], $status);
            }
        }
    }
}
