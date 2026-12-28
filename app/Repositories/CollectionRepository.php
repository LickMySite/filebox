<?php
declare(strict_types=1);

namespace Filebox\Repositories;

use Filebox\Database;
use Filebox\Http\HttpException;
use Throwable;

final class CollectionRepository
{
    public function __construct(private readonly Database $database)
    {
    }

    public function all(): array
    {
        $rows = $this->database->connection()->query(
            'SELECT c.id, c.name, COUNT(cf.drive_file_id) AS file_count FROM collections c
             LEFT JOIN collection_files cf ON cf.collection_id = c.id GROUP BY c.id ORDER BY c.name, c.id'
        )->fetch_all(MYSQLI_ASSOC);
        return array_map(static fn (array $row) => [
            'id' => (int) $row['id'], 'name' => $row['name'], 'file_count' => (int) $row['file_count'],
        ], $rows);
    }

    public function create(string $name): int
    {
        $db = $this->database->connection();
        $db->execute_query('INSERT INTO collections (name) VALUES (?)', [$name]);
        return $db->insert_id;
    }

    public function rename(int $id, string $name): void
    {
        $this->find($id);
        $this->database->connection()->execute_query('UPDATE collections SET name = ? WHERE id = ?', [$name, $id]);
    }

    public function delete(int $id): void
    {
        $this->find($id);
        $this->database->connection()->execute_query('DELETE FROM collections WHERE id = ?', [$id]);
    }

    public function find(int $id, bool $lock = false): void
    {
        $sql = 'SELECT id FROM collections WHERE id = ?' . ($lock ? ' FOR UPDATE' : '');
        if (!$this->database->connection()->execute_query($sql, [$id])->fetch_assoc()) {
            throw new HttpException('This collection no longer exists.', 404);
        }
    }

    public function changeFile(int $collectionId, int $fileId, string $action): void
    {
        $db = $this->database->connection();
        $db->begin_transaction();
        try {
            $this->find($collectionId, true);
            $file = $db->execute_query('SELECT kind FROM drive_files WHERE id = ?', [$fileId])->fetch_assoc();
            if (!$file || !in_array($file['kind'], ['video', 'audio', 'image'], true)) {
                throw new HttpException('This media file is no longer in the catalog.', 404);
            }
            if ($action === 'add') {
                $db->execute_query(
                    'INSERT INTO collection_files (collection_id, drive_file_id, position)
                     SELECT ?, ?, COALESCE(MAX(position), 0) + 1 FROM collection_files WHERE collection_id = ?
                     ON DUPLICATE KEY UPDATE drive_file_id = VALUES(drive_file_id)',
                    [$collectionId, $fileId, $collectionId]
                );
            } elseif ($action === 'remove') {
                $db->execute_query('DELETE FROM collection_files WHERE collection_id = ? AND drive_file_id = ?', [$collectionId, $fileId]);
            } else {
                $row = $db->execute_query('SELECT position FROM collection_files WHERE collection_id = ? AND drive_file_id = ?', [$collectionId, $fileId])->fetch_assoc();
                if (!$row) {
                    throw new HttpException('This file is not in the collection.', 404);
                }
                $comparison = $action === 'up' ? '<' : '>';
                $order = $action === 'up' ? 'DESC' : 'ASC';
                $other = $db->execute_query(
                    "SELECT drive_file_id, position FROM collection_files WHERE collection_id = ? AND position $comparison ? ORDER BY position $order LIMIT 1",
                    [$collectionId, $row['position']]
                )->fetch_assoc();
                if ($other) {
                    $db->execute_query('UPDATE collection_files SET position = ? WHERE collection_id = ? AND drive_file_id = ?', [$other['position'], $collectionId, $fileId]);
                    $db->execute_query('UPDATE collection_files SET position = ? WHERE collection_id = ? AND drive_file_id = ?', [$row['position'], $collectionId, $other['drive_file_id']]);
                }
            }
            $db->commit();
        } catch (Throwable $error) {
            $db->rollback();
            throw $error;
        }
    }

    public function favorite(int $fileId, bool $favorite): void
    {
        $this->ensureFile($fileId);
        $this->database->connection()->execute_query(
            'INSERT INTO drive_file_state (drive_file_id, favorite) VALUES (?, ?) ON DUPLICATE KEY UPDATE favorite = VALUES(favorite)',
            [$fileId, (int) $favorite]
        );
    }

    public function progress(int $fileId, float $seconds): void
    {
        $this->ensureFile($fileId, true);
        $this->database->connection()->execute_query(
            'INSERT INTO drive_file_state (drive_file_id, progress_seconds) VALUES (?, ?) ON DUPLICATE KEY UPDATE progress_seconds = VALUES(progress_seconds)',
            [$fileId, $seconds]
        );
    }

    private function ensureFile(int $id, bool $videoOnly = false): void
    {
        $row = $this->database->connection()->execute_query('SELECT kind FROM drive_files WHERE id = ?', [$id])->fetch_assoc();
        if (!$row || ($videoOnly && $row['kind'] !== 'video')) {
            throw new HttpException('This file is no longer in the catalog.', 404);
        }
    }
}
