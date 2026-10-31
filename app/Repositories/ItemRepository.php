<?php
declare(strict_types=1);

namespace Filebox\Repositories;

use Filebox\Http\HttpException;
use Filebox\Database;

final class ItemRepository
{
    public function __construct(private readonly Database $database)
    {
    }

    public function all(): array
    {
        return $this->database->connection()->query('SELECT * FROM files ORDER BY created_at DESC, id DESC')->fetch_all(MYSQLI_ASSOC);
    }

    public function find(int $id, bool $lock = false): array
    {
        $statement = $this->database->connection()->prepare('SELECT * FROM files WHERE id = ?' . ($lock ? ' FOR UPDATE' : ''));
        $statement->bind_param('i', $id);
        $statement->execute();
        $row = $statement->get_result()->fetch_assoc();
        if (!$row) {
            throw new HttpException('This item no longer exists.', 404);
        }
        return $row;
    }

    public function create(string $filename, string $name, ?string $path, ?string $mime, int $size, string $notes): int
    {
        $statement = $this->database->connection()->prepare('INSERT INTO files (filename, original_filename, file_path, file_type, file_size, notes) VALUES (?, ?, ?, ?, ?, ?)');
        $statement->bind_param('ssssis', $filename, $name, $path, $mime, $size, $notes);
        $statement->execute();
        return $this->database->connection()->insert_id;
    }

    public function update(int $id, string $name, string $notes): void
    {
        $statement = $this->database->connection()->prepare('UPDATE files SET original_filename = ?, notes = ? WHERE id = ?');
        $statement->bind_param('ssi', $name, $notes, $id);
        $statement->execute();
    }

    public function delete(int $id): void
    {
        $statement = $this->database->connection()->prepare('DELETE FROM files WHERE id = ?');
        $statement->bind_param('i', $id);
        $statement->execute();
    }

    public function begin(): void
    {
        $this->database->connection()->begin_transaction();
    }

    public function commit(): void
    {
        $this->database->connection()->commit();
    }

    public function rollback(): void
    {
        $this->database->connection()->rollback();
    }
}
