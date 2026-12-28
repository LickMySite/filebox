<?php
declare(strict_types=1);

namespace Filebox;

use Filebox\Controllers\DriveController;
use Filebox\Controllers\CollectionController;
use Filebox\Controllers\FileController;
use Filebox\Controllers\ItemController;
use Filebox\Controllers\LibraryController;
use Filebox\Controllers\MetadataController;
use Filebox\Http\HttpException;
use Filebox\Http\Request;
use Filebox\Http\Response;
use Filebox\Http\Router;
use Filebox\Http\Session;
use Filebox\Repositories\DriveRepository;
use Filebox\Repositories\CollectionRepository;
use Filebox\Repositories\ItemRepository;
use Filebox\Repositories\MetadataRepository;
use Filebox\Services\DriveScanner;
use Filebox\Services\DriveService;
use Filebox\Services\FileStorage;
use Filebox\Services\FileStreamer;
use Filebox\Services\ItemService;
use Filebox\Services\MetadataService;
use Filebox\Services\TmdbClient;
use Filebox\Services\UploadPolicy;
use Filebox\Services\VolumeLocator;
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
            $router->add(['GET', 'HEAD'], '~^/drives$~', $library->drives(...));
            $database = new Database($this->config['database']);
            $repository = new ItemRepository($database);
            $storage = new FileStorage($this->config['storage_path']);
            $policy = new UploadPolicy($this->config['upload_max_bytes']);
            $items = new ItemController($request, $repository, new ItemService($repository, $storage, $policy), $policy);
            $streamer = new FileStreamer($request);
            $files = new FileController($repository, $storage, $streamer);
            $volumes = new VolumeLocator();
            $media = new MetadataService(new MetadataRepository($database), new TmdbClient($this->config['tmdb']), $this->config['poster_path']);
            $drives = new DriveController($request, new DriveService(new DriveRepository($database), $volumes, new DriveScanner()),
                $volumes, $streamer, $media, (bool) ($this->config['drives_allow_remote_add'] ?? false));
            $metadata = new MetadataController($request, $media, $this->config['poster_path']);
            $collections = new CollectionController($request, new CollectionRepository($database));
            $router->add(['GET'], '~^/api/items$~', $items->index(...));
            $router->add(['POST'], '~^/api/files$~', $items->upload(...));
            $router->add(['POST'], '~^/api/notes$~', $items->addNote(...));
            $router->add(['PATCH'], '~^/api/items/([^/]+)$~', $items->update(...));
            $router->add(['DELETE'], '~^/api/items/([^/]+)$~', $items->delete(...));
            $router->add(['GET', 'HEAD'], '~^/files/([^/]+)/download$~', fn (string $id) => $files->show($id, true));
            $router->add(['GET', 'HEAD'], '~^/files/([^/]+)$~', $files->show(...));
            $router->add(['GET'], '~^/api/drives$~', $drives->index(...));
            $router->add(['POST'], '~^/api/drives$~', $drives->add(...));
            $router->add(['GET'], '~^/api/volumes$~', $drives->volumes(...));
            $router->add(['GET'], '~^/api/drive-files$~', $drives->files(...));
            $router->add(['GET'], '~^/api/drive-filters$~', $drives->filters(...));
            $router->add(['PATCH'], '~^/api/drive-files/([^/]+)/state$~', $collections->state(...));
            $router->add(['GET'], '~^/api/collections$~', $collections->index(...));
            $router->add(['POST'], '~^/api/collections$~', $collections->create(...));
            $router->add(['PATCH'], '~^/api/collections/([^/]+)$~', $collections->update(...));
            $router->add(['DELETE'], '~^/api/collections/([^/]+)$~', $collections->delete(...));
            $router->add(['POST'], '~^/api/collections/([^/]+)/files/([^/]+)$~', $collections->file(...));
            $router->add(['POST'], '~^/api/drives/([^/]+)/scan$~', $drives->rescan(...));
            $router->add(['PATCH'], '~^/api/drives/([^/]+)$~', $drives->update(...));
            $router->add(['DELETE'], '~^/api/drives/([^/]+)$~', $drives->delete(...));
            $router->add(['GET', 'HEAD'], '~^/drive-files/([^/]+)/download$~', fn (string $id) => $drives->stream($id, true));
            $router->add(['GET', 'HEAD'], '~^/drive-files/([^/]+)$~', $drives->stream(...));
            $router->add(['GET'], '~^/api/media/status$~', $metadata->status(...));
            $router->add(['POST'], '~^/api/media/lookup$~', $metadata->lookup(...));
            $router->add(['GET'], '~^/api/media/search$~', $metadata->search(...));
            $router->add(['POST'], '~^/api/drive-files/([^/]+)/media$~', $metadata->identify(...));
            $router->add(['GET', 'HEAD'], '~^/posters/([^/]+)$~', $metadata->poster(...));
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
                : ($error instanceof \mysqli_sql_exception && $error->getCode() === 1146
                    ? 'The database is missing tables for this version of Filebox. Run php bin/setup.php.'
                    : 'The server could not complete this request. Check the database and application log.');
            if ($_SERVER['REQUEST_METHOD'] === 'HEAD') {
                http_response_code($status);
            } elseif ($request && !str_starts_with($request->path, '/api/') && !str_starts_with($request->path, '/files/')
                && !str_starts_with($request->path, '/drive-files/') && !str_starts_with($request->path, '/posters/')) {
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
