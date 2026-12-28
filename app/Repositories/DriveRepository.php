<?php
declare(strict_types=1);

namespace Filebox\Repositories;

use Filebox\Database;
use Filebox\Http\HttpException;

final class DriveRepository
{
    private const SORTS = [
        'name' => 'f.name ASC, f.id ASC',
        'path' => 'f.drive_id ASC, f.relative_path ASC, f.id ASC',
        'size' => 'f.file_size DESC, f.id ASC',
        'newest' => 'f.modified_at DESC, f.id DESC',
        'oldest' => 'f.modified_at ASC, f.id ASC',
    ];

    public function __construct(private readonly Database $database)
    {
    }

    public function all(): array
    {
        return $this->database->connection()->query(
            "SELECT d.*, COUNT(f.id) AS file_count, COALESCE(SUM(f.file_size), 0) AS total_size,
                COALESCE(SUM(f.kind = 'image'), 0) AS images, COALESCE(SUM(f.kind = 'video'), 0) AS videos,
                COALESCE(SUM(f.kind = 'audio'), 0) AS audio, COALESCE(SUM(f.kind = 'other'), 0) AS others
             FROM drives d LEFT JOIN drive_files f ON f.drive_id = d.id
             GROUP BY d.id ORDER BY d.name, d.id"
        )->fetch_all(MYSQLI_ASSOC);
    }

    public function find(int $id): array
    {
        $row = $this->database->connection()->execute_query('SELECT * FROM drives WHERE id = ?', [$id])->fetch_assoc();
        if (!$row) {
            throw new HttpException('This drive is no longer in your catalog.', 404);
        }
        return $row;
    }

    public function findByLocation(string $serial, string $base): ?array
    {
        $rows = $this->database->connection()
            ->execute_query('SELECT * FROM drives WHERE volume_serial = ?', [$serial])->fetch_all(MYSQLI_ASSOC);
        foreach ($rows as $row) {
            // Windows paths are case-insensitive; compare in PHP to avoid collation surprises.
            if (strcasecmp($row['base_path'], $base) === 0) {
                return $row;
            }
        }
        return null;
    }

    public function create(string $name, string $serial, string $label, string $base, string $root): int
    {
        $connection = $this->database->connection();
        $connection->execute_query(
            'INSERT INTO drives (name, volume_serial, volume_label, base_path, last_root) VALUES (?, ?, ?, ?, ?)',
            [$name, $serial, $label, $base, $root]
        );
        return $connection->insert_id;
    }

    public function rename(int $id, string $name): void
    {
        $this->database->connection()->execute_query('UPDATE drives SET name = ? WHERE id = ?', [$name, $id]);
    }

    public function updateRoot(int $id, string $root): void
    {
        $this->database->connection()->execute_query('UPDATE drives SET last_root = ? WHERE id = ?', [$root, $id]);
    }

    public function delete(int $id): void
    {
        $this->database->connection()->execute_query('DELETE FROM drives WHERE id = ?', [$id]);
    }

    public function nextScanVersion(int $id): int
    {
        $connection = $this->database->connection();
        $connection->execute_query('UPDATE drives SET scan_version = scan_version + 1 WHERE id = ?', [$id]);
        return (int) $connection->execute_query('SELECT scan_version FROM drives WHERE id = ?', [$id])->fetch_column();
    }

    /** @param list<array{0: string, 1: string, 2: string, 3: int, 4: int}> $files [relative path, name, kind, size, mtime] */
    public function upsertFiles(int $driveId, int $version, array $files): void
    {
        if (!$files) {
            return;
        }
        $params = [];
        foreach ($files as [$path, $name, $kind, $size, $modified]) {
            array_push($params, $driveId, sha1($path, true), $path, $name, $kind, $size, $modified, $version);
        }
        $this->database->connection()->execute_query(
            'INSERT INTO drive_files (drive_id, path_hash, relative_path, name, kind, file_size, modified_at, scan_version) VALUES '
            . implode(', ', array_fill(0, count($files), '(?, ?, ?, ?, ?, ?, ?, ?)'))
            . ' ON DUPLICATE KEY UPDATE relative_path = VALUES(relative_path), name = VALUES(name), kind = VALUES(kind),
                file_size = VALUES(file_size), modified_at = VALUES(modified_at), scan_version = VALUES(scan_version)',
            $params
        );
    }

    public function removeStale(int $driveId, int $version): int
    {
        $connection = $this->database->connection();
        $connection->execute_query('DELETE FROM drive_files WHERE drive_id = ? AND scan_version <> ?', [$driveId, $version]);
        return $connection->affected_rows;
    }

    public function finishScan(int $id, string $root, string $label): void
    {
        $this->database->connection()->execute_query(
            'UPDATE drives SET last_root = ?, volume_label = ?, scanned_at = CURRENT_TIMESTAMP WHERE id = ?',
            [$root, $label, $id]
        );
    }

    /** @return array{0: list<array>, 1: int} Matching files and the total match count. */
    public function search(?int $driveId, ?string $kind, string $query, string $sort, int $offset, int $limit, array $filters = []): array
    {
        $where = [];
        $params = [];
        if ($driveId !== null) {
            $where[] = 'f.drive_id = ?';
            $params[] = $driveId;
        }
        if ($kind !== null) {
            $where[] = 'f.kind = ?';
            $params[] = $kind;
        }
        if ($filters['favorite'] ?? false) {
            $where[] = 's.favorite = 1';
        }
        if (($filters['genre'] ?? '') !== '') {
            $where[] = "FIND_IN_SET(?, REPLACE(t.genres, ', ', ',')) > 0";
            $params[] = $filters['genre'];
        }
        if (($filters['year'] ?? null) !== null) {
            $where[] = 't.year = ?';
            $params[] = $filters['year'];
        }
        if (($filters['rating'] ?? null) !== null) {
            $where[] = 't.rating >= ?';
            $params[] = $filters['rating'];
        }
        if (($filters['collection'] ?? null) !== null) {
            $where[] = 'cf.collection_id = ?';
            $params[] = $filters['collection'];
        }
        foreach (preg_split('/\s+/u', trim($query), -1, PREG_SPLIT_NO_EMPTY) as $term) {
            $like = '%' . strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $where[] = "(f.relative_path LIKE ? ESCAPE '!' OR t.title LIKE ? ESCAPE '!' OR t.genres LIKE ? ESCAPE '!' OR m.episode_title LIKE ? ESCAPE '!')";
            array_push($params, $like, $like, $like, $like);
        }
        $condition = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        $from = ' FROM drive_files f LEFT JOIN drive_file_media m ON m.drive_file_id = f.id LEFT JOIN media_titles t ON t.id = m.title_id
            LEFT JOIN drive_file_state s ON s.drive_file_id = f.id';
        if (($filters['collection'] ?? null) !== null) {
            $from .= ' INNER JOIN collection_files cf ON cf.drive_file_id = f.id';
        }
        $connection = $this->database->connection();
        $total = (int) $connection->execute_query('SELECT COUNT(*)' . $from . $condition, $params ?: null)->fetch_column();
        $rows = $connection->execute_query(
            'SELECT f.id, f.drive_id, f.relative_path, f.name, f.kind, f.file_size, f.modified_at, m.status AS media_status,
                m.season, m.episode, m.episode_title, m.episode_overview, t.tmdb_type, t.tmdb_id, t.title AS media_title,
                t.year AS media_year, t.overview AS media_overview, t.genres AS media_genres, t.runtime AS media_runtime,
                t.rating AS media_rating, t.poster AS media_poster, COALESCE(s.favorite, 0) AS favorite,
                COALESCE(s.progress_seconds, 0) AS progress_seconds'
            . $from . $condition . ' ORDER BY ' . (($filters['collection'] ?? null) !== null ? 'cf.position ASC, f.id ASC' : (self::SORTS[$sort] ?? self::SORTS['name'])) . sprintf(' LIMIT %d OFFSET %d', $limit, $offset),
            $params ?: null
        )->fetch_all(MYSQLI_ASSOC);
        return [$rows, $total];
    }

    public function filterOptions(): array
    {
        $rows = $this->database->connection()->query(
            'SELECT DISTINCT t.genres, t.year FROM media_titles t INNER JOIN drive_file_media m ON m.title_id = t.id'
        )->fetch_all(MYSQLI_ASSOC);
        $genres = [];
        $years = [];
        foreach ($rows as $row) {
            foreach (explode(', ', $row['genres']) as $genre) {
                if ($genre !== '') {
                    $genres[$genre] = true;
                }
            }
            if ($row['year'] !== null) {
                $years[(int) $row['year']] = true;
            }
        }
        $genres = array_keys($genres);
        $years = array_keys($years);
        natcasesort($genres);
        rsort($years, SORT_NUMERIC);
        return ['genres' => array_values($genres), 'years' => $years];
    }

    public function findFile(int $id): array
    {
        $row = $this->database->connection()->execute_query('SELECT * FROM drive_files WHERE id = ?', [$id])->fetch_assoc();
        if (!$row) {
            throw new HttpException('This file is no longer in the drive catalog. Rescan the drive to refresh it.', 404);
        }
        return $row;
    }

    /** Serializes scans so two catalogs are never rewritten at once. Released with releaseScanLock(). */
    public function acquireScanLock(): bool
    {
        return (int) $this->database->connection()->query("SELECT GET_LOCK('filebox_drive_scan', 0)")->fetch_column() === 1;
    }

    public function releaseScanLock(): void
    {
        $this->database->connection()->query("SELECT RELEASE_LOCK('filebox_drive_scan')");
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
