<?php
declare(strict_types=1);

namespace Filebox\Controllers;

use Filebox\Http\HttpException;
use Filebox\Repositories\ItemRepository;
use Filebox\Services\FileStorage;
use Filebox\Services\FileStreamer;
use Filebox\Services\FileType;

final class FileController
{
    public function __construct(
        private readonly ItemRepository $items,
        private readonly FileStorage $storage,
        private readonly FileStreamer $streamer,
    ) {
    }

    public function show(string $id, bool $download = false): void
    {
        session_write_close();
        $file = $this->items->find(ItemController::id($id));
        if (empty($file['file_path'])) {
            throw new HttpException('This item is a note, not a file.', 404);
        }
        $path = $this->storage->path($file['filename']);
        $mime = FileStorage::mime($path);
        $kind = FileType::preview($mime, $file['original_filename']);
        if ($kind === 'text') {
            $mime = 'text/plain; charset=utf-8';
        }
        $this->streamer->send($path, $mime, $file['original_filename'], !$download && $kind !== 'other');
    }
}