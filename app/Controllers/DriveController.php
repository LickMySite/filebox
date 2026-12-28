<?php
declare(strict_types=1);

namespace Filebox\Controllers;

use Filebox\Http\HttpException;
use Filebox\Http\Request;
use Filebox\Http\Response;
use Filebox\Http\Session;
use Filebox\Services\DriveService;
use Filebox\Services\FileStreamer;
use Filebox\Services\MetadataService;
use Filebox\Services\VolumeLocator;

final class DriveController
{
    public function __construct(
        private readonly Request $request,
        private readonly DriveService $drives,
        private readonly VolumeLocator $volumes,
        private readonly FileStreamer $streamer,
        private readonly MetadataService $media,
        private readonly bool $allowRemoteAdd,
    ) {
    }

    public function index(): void
    {
        Response::json(['success' => true, 'drives' => $this->drives->all(), 'csrf_token' => Session::token(), 'can_add' => $this->canAdd()]);
    }

    public function volumes(): void
    {
        $registered = [];
        foreach ($this->drives->all() as $drive) {
            if ($drive['connected'] && $drive['folder'] === '') {
                $registered[$this->volumes->rootOf($drive['location'])] = $drive['id'];
            }
        }
        $volumes = array_map(static fn (array $volume) => [
            'root' => $volume['root'],
            'label' => $volume['label'],
            'drive_id' => $registered[$volume['root']] ?? null,
        ], $this->canAdd() ? $this->volumes->connected() : []);
        Response::json(['success' => true, 'volumes' => $volumes]);
    }

    public function files(): void
    {
        $drive = is_string($_GET['drive'] ?? null) && $_GET['drive'] !== '' ? ItemController::id($_GET['drive']) : null;
        $kind = $_GET['kind'] ?? '';
        if (!in_array($kind, ['', 'image', 'video', 'audio', 'other'], true)) {
            throw new HttpException('Unknown file type.');
        }
        $query = is_string($_GET['q'] ?? null) ? $_GET['q'] : '';
        if (strlen($query) > 200 || !preg_match('//u', $query)) {
            throw new HttpException('Search text must be UTF-8 and at most 200 bytes.');
        }
        $sort = is_string($_GET['sort'] ?? null) ? $_GET['sort'] : 'name';
        $offset = filter_var($_GET['offset'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 100000000]]);
        $limit = filter_var($_GET['limit'] ?? 200, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 500]]);
        if ($offset === false || $limit === false) {
            throw new HttpException('Invalid page.');
        }
        $genre = $_GET['genre'] ?? '';
        $year = ($_GET['year'] ?? '') === '' ? null
            : filter_var($_GET['year'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1870, 'max_range' => 2200]]);
        $rating = ($_GET['rating'] ?? '') === '' ? null : filter_var($_GET['rating'], FILTER_VALIDATE_FLOAT);
        $favorite = $_GET['favorite'] ?? '';
        $collectionValue = $_GET['collection'] ?? '';
        if (!is_string($collectionValue)) {
            throw new HttpException('Invalid collection filter.');
        }
        $collection = $collectionValue === '' ? null : ItemController::id($collectionValue);
        if (!is_string($genre) || strlen($genre) > 255 || !preg_match('//u', $genre) || $year === false
            || $rating === false || ($rating !== null && ($rating < 0 || $rating > 10))
            || !in_array($favorite, ['', '1'], true)) {
            throw new HttpException('Invalid catalog filter.');
        }
        [$files, $total] = $this->drives->files($drive, $kind === '' ? null : $kind, $query, $sort, $offset, $limit,
            $this->request->url(...), ['genre' => $genre, 'year' => $year, 'rating' => $rating,
                'favorite' => $favorite === '1', 'collection' => $collection]);
        Response::json(['success' => true, 'files' => $files, 'total' => $total, 'offset' => $offset]);
    }

    public function filters(): void
    {
        Response::json(['success' => true] + $this->drives->filterOptions());
    }

    public function add(): void
    {
        if (!$this->canAdd()) {
            throw new HttpException('New drives can only be added from the computer running Filebox.', 403);
        }
        $input = $this->request->input();
        $this->prepareScan();
        $result = $this->drives->add($input['path'] ?? null, $input['name'] ?? null);
        Response::json(['success' => true, 'message' => self::summary($result)] + $result, $result['added'] ? 201 : 200);
    }

    public function rescan(string $id): void
    {
        $this->prepareScan();
        $result = $this->drives->rescan(ItemController::id($id));
        $this->prune();
        Response::json(['success' => true, 'message' => self::summary($result)] + $result);
    }

    public function update(string $id): void
    {
        $this->drives->rename(ItemController::id($id), $this->request->input()['name'] ?? null);
        Response::json(['success' => true, 'message' => 'Drive renamed.']);
    }

    public function delete(string $id): void
    {
        $this->drives->remove(ItemController::id($id));
        $this->prune();
        Response::json(['success' => true, 'message' => 'Drive removed from your catalog. Nothing on the drive was changed.']);
    }

    public function stream(string $id, bool $download = false): void
    {
        session_write_close();
        $file = $this->drives->resolve(ItemController::id($id));
        $this->streamer->send($file['path'], $file['mime'], $file['name'], !$download && $file['kind'] !== 'other');
    }

    public static function summary(array $result): string
    {
        $count = static fn (int $n, string $word) => $n . ' ' . $word . ($n === 1 ? '' : 's');
        $message = sprintf('Found %s (%s, %d audio, %s, %s).', $count($result['files'], 'file'), $count($result['videos'], 'video'),
            $result['audio'], $count($result['images'], 'picture'), $count($result['others'], 'other file'));
        if ($result['removed'] > 0) {
            $message .= sprintf(' Removed %d that are no longer on the drive.', $result['removed']);
        }
        if ($result['unreadable_folders'] > 0) {
            $message .= sprintf(' %d folder%s could not be read.', $result['unreadable_folders'], $result['unreadable_folders'] === 1 ? '' : 's');
        }
        return $message;
    }

    private function prepareScan(): void
    {
        // Large drives can take minutes; finish (or roll back) even if the browser disconnects.
        session_write_close();
        ignore_user_abort(true);
        set_time_limit(0);
    }

    private function canAdd(): bool
    {
        $address = $_SERVER['REMOTE_ADDR'] ?? '';
        return $this->allowRemoteAdd || in_array($address, ['::1', '127.0.0.1', '::ffff:127.0.0.1'], true) || str_starts_with($address, '127.');
    }

    private function prune(): void
    {
        try {
            $this->media->prune();
        } catch (\Throwable $error) {
            error_log('Could not clean up unused movie details: ' . $error->getMessage());
        }
    }
}
