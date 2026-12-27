<?php
declare(strict_types=1);

namespace Filebox\Repositories;

use Filebox\Database;
use Filebox\Http\HttpException;

final class MetadataRepository
{
    private const LOCK = 'filebox_media_lookup';

    public function __construct(private readonly Database $database)
    {
    }

    /** Video files with no saved lookup (or, when $retry, ones that found no match), in ID order after $after. */
    public function pending(?int $driveId, bool $retry, int $after, int $limit): array
    {
        [$condition, $params] = $this->pendingCondition($driveId, $retry, $after);
        return $this->database->connection()->execute_query(
            'SELECT f.id, f.relative_path FROM drive_files f LEFT JOIN drive_file_media m ON m.drive_file_id = f.id'
            . $condition . sprintf(' ORDER BY f.id LIMIT %d', $limit), $params
        )->fetch_all(MYSQLI_ASSOC);
    }

    public function countPending(?int $driveId, bool $retry, int $after): int
    {
        [$condition, $params] = $this->pendingCondition($driveId, $retry, $after);
        return (int) $this->database->connection()->execute_query(
            'SELECT COUNT(*) FROM drive_files f LEFT JOIN drive_file_media m ON m.drive_file_id = f.id' . $condition, $params
        )->fetch_column();
    }

    public function findVideo(int $fileId): array
    {
        $row = $this->database->connection()->execute_query(
            "SELECT id, relative_path FROM drive_files WHERE id = ? AND kind = 'video'", [$fileId]
        )->fetch_assoc();
        return $row ?: throw new HttpException('This video is no longer in the drive catalog. Rescan the drive to refresh it.', 404);
    }

    public function titleId(string $type, int $tmdbId): ?int
    {
        $id = $this->database->connection()->execute_query(
            'SELECT id FROM media_titles WHERE tmdb_type = ? AND tmdb_id = ?', [$type, $tmdbId]
        )->fetch_column();
        return $id === false ? null : (int) $id;
    }

    public function saveTitle(array $title): int
    {
        $connection = $this->database->connection();
        $connection->execute_query(
            'INSERT INTO media_titles (tmdb_type, tmdb_id, title, year, overview, genres, runtime, rating, poster) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id), title = VALUES(title), year = VALUES(year), overview = VALUES(overview),
                genres = VALUES(genres), runtime = VALUES(runtime), rating = VALUES(rating), poster = VALUES(poster)',
            [$title['type'], $title['tmdb_id'], $title['title'], $title['year'], $title['overview'], $title['genres'],
                $title['runtime'], $title['rating'], $title['poster']]
        );
        return (int) $connection->insert_id;
    }

    public function link(int $fileId, ?int $titleId, string $status, ?int $season = null, ?int $episode = null,
        ?string $episodeTitle = null, ?string $episodeOverview = null): void
    {
        $this->database->connection()->execute_query(
            'INSERT INTO drive_file_media (drive_file_id, title_id, status, season, episode, episode_title, episode_overview) VALUES (?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE title_id = VALUES(title_id), status = VALUES(status), season = VALUES(season), episode = VALUES(episode),
                episode_title = VALUES(episode_title), episode_overview = VALUES(episode_overview), looked_up_at = CURRENT_TIMESTAMP',
            [$fileId, $titleId, $status, $season, $episode, $episodeTitle, $episodeOverview]
        );
    }

    /** Deletes titles no file points at any more. @return list<string> their poster file names */
    public function pruneTitles(): array
    {
        $connection = $this->database->connection();
        $orphans = $connection->query(
            'SELECT id, poster FROM media_titles t WHERE NOT EXISTS (SELECT 1 FROM drive_file_media m WHERE m.title_id = t.id)'
        )->fetch_all(MYSQLI_ASSOC);
        foreach (array_chunk(array_column($orphans, 'id'), 500) as $ids) {
            $connection->execute_query('DELETE FROM media_titles WHERE id IN (' . implode(', ', array_fill(0, count($ids), '?')) . ')', $ids);
        }
        return array_values(array_filter(array_column($orphans, 'poster')));
    }

    /** Lookups and pruning are serialized so a title is never pruned between being saved and linked. */
    public function lock(int $waitSeconds): bool
    {
        return (int) $this->database->connection()->execute_query('SELECT GET_LOCK(?, ?)', [self::LOCK, $waitSeconds])->fetch_column() === 1;
    }

    public function unlock(): void
    {
        $this->database->connection()->execute_query('SELECT RELEASE_LOCK(?)', [self::LOCK]);
    }

    /** @return array{0: string, 1: list<int>} */
    private function pendingCondition(?int $driveId, bool $retry, int $after): array
    {
        $condition = " WHERE f.kind = 'video' AND f.id > ? AND (m.drive_file_id IS NULL" . ($retry ? " OR m.status = 'none')" : ')');
        $params = [$after];
        if ($driveId !== null) {
            $condition .= ' AND f.drive_id = ?';
            $params[] = $driveId;
        }
        return [$condition, $params];
    }
}
