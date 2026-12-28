<?php
declare(strict_types=1);

namespace Filebox\Services;

use Filebox\Http\HttpException;
use Filebox\Repositories\DriveRepository;
use Throwable;

final class DriveService
{
    private const BATCH = 500;

    public function __construct(
        private readonly DriveRepository $drives,
        private readonly VolumeLocator $volumes,
        private readonly DriveScanner $scanner,
    ) {
    }

    /** Adds a drive (or folder on a drive) to the catalog and scans it; re-adding a known location rescans it. */
    public function add(mixed $path, mixed $name = null): array
    {
        $location = $this->volumes->identify($path);
        $name = $name === null || (is_string($name) && trim($name) === '') ? null : self::name($name);
        return $this->locked(function () use ($location, $name): array {
            $existing = $this->drives->findByLocation($location['serial'], $location['base']);
            $label = $this->volumes->label($location['root']);
            if ($existing) {
                $id = (int) $existing['id'];
                if ($name !== null) {
                    $this->drives->rename($id, $name);
                }
            } else {
                $id = $this->drives->create($name ?? $this->defaultName($location, $label), $location['serial'], $label, $location['base'], $location['root']);
            }
            try {
                $result = $this->scan($id, $location['directory'], $location['serial'], $location['root'], $label);
            } catch (Throwable $error) {
                if (!$existing) {
                    $this->drives->delete($id);
                }
                throw $error;
            }
            return ['drive_id' => $id, 'added' => !$existing] + $result;
        });
    }

    public function rescan(int $id): array
    {
        $drive = $this->drives->find($id);
        $directory = $this->volumes->locate($drive) ?? throw new HttpException(
            sprintf('"%s" is not connected. Plug in the drive, then scan again.', $drive['name']), 409
        );
        return $this->locked(function () use ($drive, $directory): array {
            $root = $this->volumes->rootOf($directory);
            $result = $this->scan((int) $drive['id'], $directory, $drive['volume_serial'], $root, $this->volumes->label($root));
            return ['drive_id' => (int) $drive['id'], 'added' => false] + $result;
        });
    }

    public function rename(int $id, mixed $name): void
    {
        $this->drives->find($id);
        $this->drives->rename($id, self::name($name));
    }

    public function remove(int $id): void
    {
        $this->drives->find($id);
        $this->drives->delete($id);
    }

    /** @return list<array> Drives with live connection status. */
    public function all(): array
    {
        $drives = [];
        foreach ($this->drives->all() as $drive) {
            $directory = $this->volumes->locate($drive);
            if ($directory !== null && ($root = $this->volumes->rootOf($directory)) !== $drive['last_root']) {
                $this->drives->updateRoot((int) $drive['id'], $root);
            }
            $drives[] = [
                'id' => (int) $drive['id'],
                'name' => $drive['name'],
                'volume_label' => $drive['volume_label'],
                'folder' => $drive['base_path'],
                'connected' => $directory !== null,
                'location' => $directory,
                'scanned_at' => $drive['scanned_at'],
                'file_count' => (int) $drive['file_count'],
                'total_size' => (int) $drive['total_size'],
                'images' => (int) $drive['images'],
                'videos' => (int) $drive['videos'],
                'audio' => (int) $drive['audio'],
                'others' => (int) $drive['others'],
            ];
        }
        return $drives;
    }

    /** @return array{0: list<array>, 1: int} */
    public function files(?int $driveId, ?string $kind, string $query, string $sort, int $offset, int $limit, callable $url, array $filters = []): array
    {
        [$rows, $total] = $this->drives->search($driveId, $kind, $query, $sort, $offset, $limit, $filters);
        $connected = [];
        $files = [];
        foreach ($rows as $row) {
            $drive = (int) $row['drive_id'];
            $connected[$drive] ??= $this->volumes->locate($this->drives->find($drive)) !== null;
            $folder = dirname($row['relative_path']);
            $link = $connected[$drive] ? $url('drive-files/' . $row['id']) : null;
            $files[] = [
                'id' => (int) $row['id'],
                'drive_id' => $drive,
                'name' => $row['name'],
                'folder' => $folder === '.' ? '' : $folder,
                'kind' => $row['kind'],
                'file_size' => (int) $row['file_size'],
                'modified_at' => (int) $row['modified_at'],
                'available' => $connected[$drive],
                'url' => $link,
                'download_url' => $link ? $link . '/download' : null,
                'favorite' => (bool) $row['favorite'],
                'progress' => (float) $row['progress_seconds'],
                'media' => self::media($row, $url),
            ];
        }
        return [$files, $total];
    }

    public function filterOptions(): array
    {
        return $this->drives->filterOptions();
    }

    /** Saved movie/TV details for a video row, or null when it has none. */
    private static function media(array $row, callable $url): ?array
    {
        if ($row['kind'] !== 'video' || $row['media_status'] === null) {
            return null;
        }
        $info = ['status' => $row['media_status']];
        if ($row['media_title'] !== null) {
            $info += [
                'type' => $row['tmdb_type'],
                'tmdb_url' => sprintf('https://www.themoviedb.org/%s/%d', $row['tmdb_type'] === 'tv' ? 'tv' : 'movie', $row['tmdb_id']),
                'title' => $row['media_title'],
                'year' => $row['media_year'] === null ? null : (int) $row['media_year'],
                'overview' => $row['media_overview'],
                'genres' => $row['media_genres'] === '' ? [] : explode(', ', $row['media_genres']),
                'runtime' => $row['media_runtime'] === null ? null : (int) $row['media_runtime'],
                'rating' => $row['media_rating'] === null ? null : (float) $row['media_rating'],
                'poster_url' => $row['media_poster'] === null ? null : $url('posters/' . rawurlencode($row['media_poster'])),
                'season' => $row['season'] === null ? null : (int) $row['season'],
                'episode' => $row['episode'] === null ? null : (int) $row['episode'],
                'episode_title' => $row['episode_title'],
                'episode_overview' => $row['episode_overview'],
            ];
        }
        return $info;
    }

    /** @return array{path: string, mime: string, name: string, kind: string} */
    public function resolve(int $fileId): array
    {
        $file = $this->drives->findFile($fileId);
        $drive = $this->drives->find((int) $file['drive_id']);
        $directory = $this->volumes->locate($drive) ?? throw new HttpException(
            sprintf('"%s" is not connected. Plug in the drive to open this file.', $drive['name']), 404
        );
        $name = basename($file['relative_path']);
        [$kind, $mime] = MediaType::classify($name);
        $path = realpath($directory . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $file['relative_path']));
        if ($path === false || !is_file($path)
            || !str_starts_with($path, rtrim($directory, '\\/') . DIRECTORY_SEPARATOR)) {
            throw new HttpException('This file was not found on the drive. It may have been moved or deleted; rescan the drive to update the list.', 404);
        }
        return ['path' => $path, 'mime' => $mime, 'name' => $name, 'kind' => $kind];
    }

    public static function name(mixed $name): string
    {
        if (!is_string($name) || trim($name) === '' || !preg_match('//u', $name) || preg_match('/[\x00-\x1f\x7f]/', $name)
            || preg_match_all('/./us', trim($name)) > 100) {
            throw new HttpException('Enter a drive name of up to 100 characters.');
        }
        return trim($name);
    }

    private function scan(int $id, string $directory, string $serial, string $root, string $label): array
    {
        $this->drives->begin();
        try {
            $version = $this->drives->nextScanVersion($id);
            $counts = ['image' => 0, 'video' => 0, 'audio' => 0, 'other' => 0];
            $size = 0;
            $batch = [];
            foreach ($this->scanner->walk($directory) as $file) {
                $batch[] = $file;
                $counts[$file[2]]++;
                $size += $file[3];
                if (count($batch) === self::BATCH) {
                    $this->drives->upsertFiles($id, $version, $batch);
                    $batch = [];
                }
            }
            $this->drives->upsertFiles($id, $version, $batch);
            // A drive unplugged mid-scan looks like empty folders; never let that wipe the saved list.
            if ($this->volumes->serial($directory) !== $serial || !is_dir($directory)) {
                throw new HttpException('The drive was disconnected during the scan. The saved list was not changed.', 409);
            }
            $removed = $this->drives->removeStale($id, $version);
            $this->drives->finishScan($id, $root, $label);
            $this->drives->commit();
        } catch (Throwable $error) {
            $this->drives->rollback();
            throw $error;
        }
        return [
            'files' => array_sum($counts),
            'images' => $counts['image'],
            'videos' => $counts['video'],
            'audio' => $counts['audio'],
            'others' => $counts['other'],
            'total_size' => $size,
            'removed' => $removed,
            'unreadable_folders' => $this->scanner->unreadableFolders,
            'skipped_files' => $this->scanner->skippedFiles,
        ];
    }

    private function locked(callable $work): array
    {
        if (!$this->drives->acquireScanLock()) {
            throw new HttpException('Another drive scan is already running. Try again when it finishes.', 409);
        }
        try {
            return $work();
        } finally {
            $this->drives->releaseScanLock();
        }
    }

    private function defaultName(array $location, string $label): string
    {
        $drive = $label !== '' ? $label : (preg_match('/^[A-Z]:\\\\$/', $location['root'])
            ? 'Drive ' . substr($location['root'], 0, 2) : (basename($location['directory']) ?: $location['directory']));
        $name = $location['base'] === '' ? $drive : basename($location['base']) . ' (' . $drive . ')';
        preg_match('/^.{0,100}/us', $name, $match);
        return $match[0];
    }
}
