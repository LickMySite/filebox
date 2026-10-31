<?php
declare(strict_types=1);

namespace Filebox\Controllers;

use Filebox\Http\HttpException;
use Filebox\Http\Request;
use Filebox\Http\Response;
use Filebox\Http\Session;
use Filebox\Repositories\ItemRepository;
use Filebox\Services\FileType;
use Filebox\Services\ItemService;
use Filebox\Services\UploadPolicy;

final class ItemController
{
    public function __construct(
        private readonly Request $request,
        private readonly ItemRepository $items,
        private readonly ItemService $service,
        private readonly UploadPolicy $uploads,
    ) {
    }

    public function index(): void
    {
        $files = $this->items->all();
        foreach ($files as &$file) {
            $file['id'] = (int) $file['id'];
            $file['file_size'] = (int) $file['file_size'];
            $file['kind'] = empty($file['file_path']) ? 'note' : FileType::preview($file['file_type'] ?? '', $file['original_filename']);
            $file['url'] = empty($file['file_path']) ? null : $this->request->url('files/' . $file['id']);
            $file['download_url'] = $file['url'] ? $file['url'] . '/download' : null;
            // Storage details are internal; API consumers only receive controlled URLs.
            unset($file['filename'], $file['file_path']);
        }
        unset($file);
        Response::json(['success' => true, 'files' => $files, 'csrf_token' => Session::token(), 'upload_limit' => $this->uploads->limit()]);
    }

    public function upload(): void
    {
        $input = $this->request->input();
        $id = $this->service->upload($_FILES['file'] ?? null, array_key_exists('notes', $input) ? $input['notes'] : '');
        Response::json(['success' => true, 'message' => 'File uploaded.', 'id' => $id], 201);
    }

    public function addNote(): void
    {
        $input = $this->request->input();
        $id = $this->service->addNote(array_key_exists('notes', $input) ? $input['notes'] : '');
        Response::json(['success' => true, 'message' => 'Note created.', 'id' => $id], 201);
    }

    public function update(string $id): void
    {
        $this->service->update(self::id($id), $this->request->input());
        Response::json(['success' => true, 'message' => 'Changes saved.']);
    }

    public function delete(string $id): void
    {
        $message = $this->service->delete(self::id($id));
        Response::json(['success' => true, 'message' => $message]);
    }

    public static function id(string $id): int
    {
        $value = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);
        if ($value === false) {
            throw new HttpException('Invalid item ID.');
        }
        return $value;
    }
}
