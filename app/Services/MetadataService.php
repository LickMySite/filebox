<?php
declare(strict_types=1);

namespace Filebox\Services;

use Filebox\Http\HttpException;
use Filebox\Repositories\MetadataRepository;

/**
 * Matches cataloged videos to TMDB movies/TV episodes. Details and posters are
 * saved locally so they stay available when the drive is unplugged.
 *
 * Lookup statuses: matched (automatic), manual (chosen by the user), none (no
 * TMDB result; retried with --retry), skipped (samples/unreadable names), ignored (user said "not a movie").
 */
final class MetadataService
{
    private array $searches = [];
    private array $seasons = [];

    public function __construct(
        private readonly MetadataRepository $media,
        private readonly TmdbClient $tmdb,
        private readonly string $posterDirectory,
    ) {
    }

    public function configured(): bool
    {
        return $this->tmdb->configured();
    }

    public function pending(?int $driveId, bool $retry = false): int
    {
        return $this->media->countPending($driveId, $retry, 0);
    }

    /**
     * Looks up pending videos (in ID order after $after) until $limit files are done or $seconds pass.
     *
     * @return array{processed: int, matched: int, unmatched: int, last_id: int, remaining: int}
     */
    public function lookup(?int $driveId, bool $retry, int $after, int $limit, float $seconds, ?callable $progress = null): array
    {
        if (!$this->tmdb->configured()) {
            throw new HttpException(TmdbClient::NOT_CONFIGURED, 503);
        }
        $started = microtime(true);
        $result = ['processed' => 0, 'matched' => 0, 'unmatched' => 0, 'last_id' => $after];
        $this->locked(30, function () use ($driveId, $retry, $after, $limit, $seconds, $started, $progress, &$result): void {
            foreach ($this->media->pending($driveId, $retry, $after, $limit) as $file) {
                $parsed = TitleParser::parse($file['relative_path']);
                $match = $parsed ? $this->match($parsed) : null;
                if ($match) {
                    $this->media->link((int) $file['id'], $match['title_id'], 'matched', $match['season'], $match['episode'],
                        $match['episode_title'], $match['episode_overview']);
                    $result['matched']++;
                } else {
                    $this->media->link((int) $file['id'], null, $parsed ? 'none' : 'skipped');
                    $result['unmatched']++;
                }
                $result['processed']++;
                $result['last_id'] = (int) $file['id'];
                if ($progress) {
                    $progress($file['relative_path'], $match['label'] ?? null);
                }
                if (microtime(true) - $started >= $seconds) {
                    break;
                }
            }
        });
        $result['remaining'] = $this->media->countPending($driveId, $retry, $result['last_id']);
        return $result;
    }

    /** Links a video to a TMDB movie or show the user picked. TV season/episode default to the file name's. */
    public function identify(int $fileId, string $type, int $tmdbId, ?int $season, ?int $episode): void
    {
        $file = $this->media->findVideo($fileId);
        if ($type === 'tv') {
            $parsed = TitleParser::parse($file['relative_path']);
            $season ??= $parsed['season'] ?? null;
            $episode ??= $parsed['episode'] ?? null;
        } else {
            $season = $episode = null;
        }
        $this->locked(30, function () use ($fileId, $type, $tmdbId, $season, $episode): void {
            $match = $this->attach($type, $tmdbId, $season, $episode, '')
                ?? throw new HttpException('TMDB has no ' . ($type === 'tv' ? 'TV show' : 'movie') . ' with that ID.', 404);
            $this->media->link($fileId, $match['title_id'], 'manual', $season, $episode, $match['episode_title'], $match['episode_overview']);
        });
    }

    public function ignore(int $fileId): void
    {
        $this->media->findVideo($fileId);
        $this->media->link($fileId, null, 'ignored');
    }

    /** @return list<array{id: int, title: string, year: ?int, overview: string}> */
    public function search(string $type, string $query, ?int $year): array
    {
        $results = $type === 'tv' ? $this->tmdb->searchTv($query, $year) : $this->tmdb->searchMovie($query, $year);
        $found = [];
        foreach (array_slice(array_filter($results, static fn ($row) => is_array($row) && is_int($row['id'] ?? null)), 0, 12) as $row) {
            $found[] = [
                'id' => $row['id'],
                'title' => self::text($row['title'] ?? $row['name'] ?? '', 255),
                'year' => self::year($row['release_date'] ?? $row['first_air_date'] ?? null),
                'overview' => self::text($row['overview'] ?? '', 300),
            ];
        }
        return $found;
    }

    /** Removes details and posters that no cataloged file uses any more. Skipped while a lookup is running. */
    public function prune(): int
    {
        if (!$this->media->lock(0)) {
            return 0;
        }
        try {
            $posters = $this->media->pruneTitles();
        } finally {
            $this->media->unlock();
        }
        foreach ($posters as $poster) {
            $path = $this->posterDirectory . DIRECTORY_SEPARATOR . basename($poster);
            if (is_file($path) && !unlink($path)) {
                error_log('Could not delete unused poster: ' . $path);
            }
        }
        return count($posters);
    }

    private function match(array $parsed): ?array
    {
        $found = $this->best($parsed['type'], $parsed['title'], $parsed['year']);
        if ($found === null) {
            return null;
        }
        $label = self::text($found['title'] ?? $found['name'] ?? '', 255);
        $year = self::year($found['release_date'] ?? $found['first_air_date'] ?? null);
        $label .= $parsed['type'] === 'tv' ? sprintf(' S%02dE%02d', $parsed['season'], $parsed['episode']) : ($year ? " ($year)" : '');
        return $this->attach($parsed['type'], $found['id'], $parsed['season'], $parsed['episode'], $label);
    }

    private function best(string $type, string $title, ?int $year): ?array
    {
        $key = $type . '|' . $year . '|' . $title;
        if (!array_key_exists($key, $this->searches)) {
            $search = fn (?int $year) => $type === 'tv' ? $this->tmdb->searchTv($title, $year) : $this->tmdb->searchMovie($title, $year);
            $results = $search($year);
            if (!$results && $year !== null) {
                $results = $search(null);
            }
            $wanted = self::normalize($title);
            $best = null;
            foreach ($results as $row) {
                if (!is_array($row) || !is_int($row['id'] ?? null)) {
                    continue;
                }
                $best ??= $row;
                // TMDB ranks by popularity; an exact title match beats a more popular near-match.
                if (in_array($wanted, [self::normalize($row['title'] ?? $row['name'] ?? ''),
                    self::normalize($row['original_title'] ?? $row['original_name'] ?? '')], true)) {
                    $best = $row;
                    break;
                }
            }
            $this->searches[$key] = $best;
        }
        return $this->searches[$key];
    }

    /** @return array{title_id: int, season: ?int, episode: ?int, episode_title: ?string, episode_overview: ?string, label: string}|null */
    private function attach(string $type, int $tmdbId, ?int $season, ?int $episode, string $label): ?array
    {
        $titleId = $this->media->titleId($type, $tmdbId) ?? $this->fetchTitle($type, $tmdbId);
        if ($titleId === null) {
            return null;
        }
        $details = $type === 'tv' && $season !== null && $episode !== null ? $this->episode($tmdbId, $season, $episode) : null;
        return [
            'title_id' => $titleId,
            'season' => $type === 'tv' ? $season : null,
            'episode' => $type === 'tv' ? $episode : null,
            'episode_title' => $details['name'] ?? null,
            'episode_overview' => $details['overview'] ?? null,
            'label' => $label,
        ];
    }

    private function fetchTitle(string $type, int $tmdbId): ?int
    {
        $details = $this->tmdb->details($type, $tmdbId);
        if ($details === null) {
            return null;
        }
        $runtime = $type === 'tv' ? ($details['episode_run_time'][0] ?? null) : ($details['runtime'] ?? null);
        $genres = array_filter(array_map(static fn ($genre) => is_array($genre) ? self::text($genre['name'] ?? '', 40) : '', (array) ($details['genres'] ?? [])));
        return $this->media->saveTitle([
            'type' => $type,
            'tmdb_id' => $tmdbId,
            'title' => self::text($details['title'] ?? $details['name'] ?? '', 255) ?: 'Untitled',
            'year' => self::year($type === 'tv' ? ($details['first_air_date'] ?? null) : ($details['release_date'] ?? null)),
            'overview' => self::text($details['overview'] ?? '', 5000) ?: null,
            'genres' => self::text(implode(', ', $genres), 255),
            'runtime' => is_int($runtime) && $runtime > 0 && $runtime < 65535 ? $runtime : null,
            'rating' => is_numeric($details['vote_average'] ?? null) && ($details['vote_count'] ?? 0) > 0
                ? round(min(10, max(0, (float) $details['vote_average'])), 1) : null,
            'poster' => is_string($details['poster_path'] ?? null) ? $this->savePoster($type, $tmdbId, $details['poster_path']) : null,
        ]);
    }

    /** @return array{name: ?string, overview: ?string}|null */
    private function episode(int $showId, int $season, int $episode): ?array
    {
        $key = $showId . '|' . $season;
        if (!array_key_exists($key, $this->seasons)) {
            $this->seasons[$key] = [];
            foreach ((array) ($this->tmdb->season($showId, $season)['episodes'] ?? []) as $row) {
                if (is_array($row) && is_int($row['episode_number'] ?? null)) {
                    $this->seasons[$key][$row['episode_number']] = [
                        'name' => self::text($row['name'] ?? '', 255) ?: null,
                        'overview' => self::text($row['overview'] ?? '', 5000) ?: null,
                    ];
                }
            }
        }
        return $this->seasons[$key][$episode] ?? null;
    }

    private function savePoster(string $type, int $tmdbId, string $path): ?string
    {
        try {
            $image = $this->tmdb->poster($path);
        } catch (HttpException $error) {
            error_log('Poster download failed: ' . $error->getMessage());
            return null;
        }
        if ($image === null) {
            return null;
        }
        if (!is_dir($this->posterDirectory) && !mkdir($this->posterDirectory, 0755, true) && !is_dir($this->posterDirectory)) {
            throw new \RuntimeException('Poster folder is missing. Run php bin/setup.php.');
        }
        $name = $type . '-' . $tmdbId . '.' . $image[1];
        $target = $this->posterDirectory . DIRECTORY_SEPARATOR . $name;
        $temporary = $target . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (file_put_contents($temporary, $image[0]) !== strlen($image[0]) || !rename($temporary, $target)) {
            @unlink($temporary);
            throw new \RuntimeException('Could not save poster to ' . $this->posterDirectory);
        }
        return $name;
    }

    private function locked(int $wait, callable $work): void
    {
        if (!$this->media->lock($wait)) {
            throw new HttpException('Another movie lookup is busy. Try again in a moment.', 409);
        }
        try {
            $work();
        } finally {
            $this->media->unlock();
        }
    }

    private static function text(mixed $value, int $length): string
    {
        if (!is_string($value) || !preg_match('//u', $value)) {
            return '';
        }
        preg_match('/^.{0,' . $length . '}/us', trim($value), $match);
        return $match[0];
    }

    private static function year(mixed $date): ?int
    {
        return is_string($date) && preg_match('/^(\d{4})-/', $date, $match) && (int) $match[1] > 1800 ? (int) $match[1] : null;
    }

    private static function normalize(string $title): string
    {
        return strtolower(preg_replace('/[^\p{L}\p{N}]+/u', '', $title) ?? '');
    }
}
