<?php
declare(strict_types=1);

namespace Filebox\Controllers;

use Filebox\Http\HttpException;
use Filebox\Http\Request;
use Filebox\Repositories\ItemRepository;
use Filebox\Services\FileStorage;
use Filebox\Services\FileType;
use RuntimeException;

final class FileController
{
    public function __construct(
        private readonly Request $request,
        private readonly ItemRepository $items,
        private readonly FileStorage $storage,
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
        $inline = !$download && $kind !== 'other';
        if ($kind === 'text') {
            $mime = 'text/plain; charset=utf-8';
        }
        $size = filesize($path);
        if ($size === false) {
            throw new RuntimeException('Unable to read file size.');
        }
        $start = 0;
        $end = $size - 1;
        if ($this->request->method === 'GET' && isset($_SERVER['HTTP_RANGE'])) {
            $range = $_SERVER['HTTP_RANGE'];
            if (!preg_match('/^bytes=(\d*)-(\d*)$/', $range, $matches) || $size === 0 || ($matches[1] === '' && $matches[2] === '')) {
                $this->invalidRange($size);
                return;
            }
            if ($matches[1] === '') {
                $start = max(0, $size - (int) $matches[2]);
            } else {
                $start = (int) $matches[1];
                $end = $matches[2] === '' ? $end : min($end, (int) $matches[2]);
            }
            if ($start > $end || $start >= $size) {
                $this->invalidRange($size);
                return;
            }
            http_response_code(206);
            header("Content-Range: bytes $start-$end/$size");
        }
        $stream = fopen($path, 'rb');
        if ($stream === false) {
            throw new RuntimeException('Unable to open stored file.');
        }
        $length = max(0, $end - $start + 1);
        header('Content-Type: ' . $mime);
        header("Content-Security-Policy: sandbox; default-src 'none'");
        header('Cache-Control: private, no-store');
        header('Accept-Ranges: bytes');
        $name = preg_replace('/[\x00-\x1f\x7f]/', '', $file['original_filename']);
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="download"; filename*=UTF-8\'\'' . rawurlencode($name));
        header('Content-Length: ' . $length);
        try {
            if ($this->request->method === 'HEAD') {
                return;
            }
            if (fseek($stream, $start) !== 0) {
                throw new RuntimeException('Unable to seek file stream.');
            }
            while ($length > 0 && !connection_aborted()) {
                $chunk = fread($stream, min(65536, $length));
                if ($chunk === false || $chunk === '') {
                    throw new RuntimeException('Unable to read complete file stream for item ' . $id);
                }
                echo $chunk;
                $length -= strlen($chunk);
            }
        } finally {
            fclose($stream);
        }
    }

    private function invalidRange(int $size): void
    {
        http_response_code(416);
        header('Content-Range: bytes */' . $size);
        header('Content-Length: 0');
    }
}
