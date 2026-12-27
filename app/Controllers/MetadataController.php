<?php
declare(strict_types=1);

namespace Filebox\Controllers;

use Filebox\Http\HttpException;
use Filebox\Http\Request;
use Filebox\Http\Response;
use Filebox\Services\MetadataService;

final class MetadataController
{
    private const POSTER_TYPES = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];

    public function __construct(
        private readonly Request $request,
        private readonly MetadataService $media,
        private readonly string $posterDirectory,
    ) {
    }

    public function status(): void
    {
        $drive = self::drive($_GET['drive'] ?? null);
        $pending = $this->media->pending($drive);
        Response::json(['success' => true, 'configured' => $this->media->configured(), 'pending' => $pending,
            'unmatched' => $this->media->pending($drive, true) - $pending]);
    }

    /** Processes one short batch; the browser keeps calling until "remaining" reaches zero. */
    public function lookup(): void
    {
        session_write_close();
        set_time_limit(120);
        $input = $this->request->input();
        $after = filter_var($input['after'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($after === false) {
            throw new HttpException('Invalid lookup position.');
        }
        $result = $this->media->lookup(self::drive($input['drive'] ?? null), ($input['retry'] ?? false) === true, $after, 40, 8.0);
        Response::json(['success' => true] + $result);
    }

    public function search(): void
    {
        $type = $_GET['type'] ?? 'movie';
        $query = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
        $year = ($_GET['year'] ?? '') === '' ? null
            : filter_var($_GET['year'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1870, 'max_range' => 2200]]);
        if (!in_array($type, ['movie', 'tv'], true) || $query === '' || strlen($query) > 200 || !preg_match('//u', $query) || $year === false) {
            throw new HttpException('Enter a title to search for (and an optional 4-digit year).');
        }
        Response::json(['success' => true, 'results' => $this->media->search($type, $query, $year)]);
    }

    public function identify(string $id): void
    {
        $fileId = ItemController::id($id);
        $input = $this->request->input();
        if (($input['ignore'] ?? false) === true) {
            $this->media->ignore($fileId);
            Response::json(['success' => true, 'message' => 'Marked as not a movie or show.']);
            return;
        }
        $type = $input['type'] ?? null;
        $tmdbId = filter_var($input['tmdb_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $number = static fn (mixed $value) => $value === null || $value === '' ? null
            : filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 9999]]);
        $season = $number($input['season'] ?? null);
        $episode = $number($input['episode'] ?? null);
        if (!in_array($type, ['movie', 'tv'], true) || $tmdbId === false || $season === false || $episode === false) {
            throw new HttpException('Choose a movie or show from the search results.');
        }
        $this->media->identify($fileId, $type, $tmdbId, $season, $episode);
        Response::json(['success' => true, 'message' => 'Details saved.']);
    }

    public function poster(string $name): void
    {
        if (!preg_match('/^(?:movie|tv)-\d{1,10}\.(jpg|png|webp)$/', $name, $match)
            || !is_file($path = $this->posterDirectory . DIRECTORY_SEPARATOR . $name)) {
            throw new HttpException('Poster not found.', 404);
        }
        session_write_close();
        header('Content-Type: ' . self::POSTER_TYPES[$match[1]]);
        header('Cache-Control: private, max-age=604800');
        header('Content-Length: ' . filesize($path));
        if ($this->request->method !== 'HEAD') {
            readfile($path);
        }
    }

    private static function drive(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        return ItemController::id((string) (is_scalar($value) ? $value : ''));
    }
}
