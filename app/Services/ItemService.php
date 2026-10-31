<?php
declare(strict_types=1);

namespace Filebox\Services;

use Filebox\Http\HttpException;
use Filebox\Repositories\ItemRepository;
use RuntimeException;
use Throwable;

final class ItemService
{
    public function __construct(
        private readonly ItemRepository $items,
        private readonly FileStorage $storage,
        private readonly UploadPolicy $uploads,
    ) {
    }

    public function upload(?array $file, mixed $notes): int
    {
        $notes = UploadPolicy::notes($notes);
        $name = $this->uploads->validate($file);
        $mime = FileStorage::mime($file['tmp_name']);
        $filename = $this->storage->store($file['tmp_name']);
        try {
            return $this->items->create($filename, $name, $filename, $mime, (int) $file['size'], $notes);
        } catch (Throwable $error) {
            if (!unlink($this->storage->path($filename))) {
                error_log('Could not remove failed upload: ' . $filename);
            }
            throw $error;
        }
    }

    public function addNote(mixed $notes): int
    {
        $notes = UploadPolicy::notes($notes);
        if (trim($notes) === '') {
            throw new HttpException('Write something before saving your note.');
        }
        return $this->items->create('', '', null, null, 0, $notes);
    }

    public function update(int $id, array $input): void
    {
        if (!array_key_exists('new_name', $input) && !array_key_exists('notes', $input)) {
            throw new HttpException('Provide a filename or notes to update.');
        }
        $this->items->begin();
        try {
            $row = $this->items->find($id, true);
            $notes = UploadPolicy::notes(array_key_exists('notes', $input) ? $input['notes'] : ($row['notes'] ?? ''));
            $name = $row['original_filename'];
            if (!empty($row['file_path']) && array_key_exists('new_name', $input)) {
                $name = UploadPolicy::name($input['new_name']);
            }
            if (empty($row['file_path']) && trim($notes) === '') {
                throw new HttpException('A standalone note cannot be empty.');
            }
            $this->items->update($id, $name, $notes);
            $this->items->commit();
        } catch (Throwable $error) {
            $this->items->rollback();
            throw $error;
        }
    }

    public function delete(int $id): string
    {
        $staged = null;
        $path = null;
        $this->items->begin();
        try {
            $row = $this->items->find($id, true);
            $path = empty($row['file_path']) ? null : $this->storage->path($row['filename'], true);
            $staged = $path ? $path . '.deleting-' . bin2hex(random_bytes(6)) : null;
            $this->items->delete($id);
            if ($path && !rename($path, $staged)) {
                throw new RuntimeException('Unable to remove stored file.');
            }
            $this->items->commit();
        } catch (Throwable $error) {
            $this->items->rollback();
            if ($staged && is_file($staged) && !rename($staged, $path)) {
                error_log('Unable to restore staged file after failed deletion.');
            }
            throw $error;
        }
        if ($staged && !unlink($staged)) {
            throw new RuntimeException('The item was removed, but server storage cleanup failed: ' . basename($staged));
        }
        return !empty($row['file_path']) && !$path
            ? 'Item deleted. Its stored file was already missing.'
            : 'Item deleted.';
    }
}
