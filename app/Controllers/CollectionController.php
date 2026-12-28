<?php
declare(strict_types=1);

namespace Filebox\Controllers;

use Filebox\Http\HttpException;
use Filebox\Http\Request;
use Filebox\Http\Response;
use Filebox\Repositories\CollectionRepository;

final class CollectionController
{
    public function __construct(private readonly Request $request, private readonly CollectionRepository $collections)
    {
    }

    public function index(): void
    {
        Response::json(['success' => true, 'collections' => $this->collections->all()]);
    }

    public function create(): void
    {
        $id = $this->collections->create(self::name($this->request->input()['name'] ?? null));
        Response::json(['success' => true, 'id' => $id], 201);
    }

    public function update(string $id): void
    {
        $this->collections->rename(ItemController::id($id), self::name($this->request->input()['name'] ?? null));
        Response::json(['success' => true]);
    }

    public function delete(string $id): void
    {
        $this->collections->delete(ItemController::id($id));
        Response::json(['success' => true]);
    }

    public function file(string $id, string $fileId): void
    {
        $action = $this->request->input()['action'] ?? null;
        if (!in_array($action, ['add', 'remove', 'up', 'down'], true)) {
            throw new HttpException('Invalid collection action.');
        }
        $this->collections->changeFile(ItemController::id($id), ItemController::id($fileId), $action);
        Response::json(['success' => true]);
    }

    public function state(string $id): void
    {
        $input = $this->request->input();
        $fileId = ItemController::id($id);
        if (array_key_exists('favorite', $input) && count($input) === 1 && is_bool($input['favorite'])) {
            $this->collections->favorite($fileId, $input['favorite']);
        } elseif (array_key_exists('progress', $input) && count($input) === 1
            && (is_int($input['progress']) || is_float($input['progress']))
            && is_finite((float) $input['progress']) && $input['progress'] >= 0 && $input['progress'] <= 604800) {
            $this->collections->progress($fileId, (float) $input['progress']);
        } else {
            throw new HttpException('Invalid favorite or playback progress.');
        }
        Response::json(['success' => true]);
    }

    private static function name(mixed $value): string
    {
        if (!is_string($value) || trim($value) === '' || !preg_match('//u', $value)
            || preg_match('/[\x00-\x1f\x7f]/', $value) || preg_match_all('/./us', trim($value)) > 100) {
            throw new HttpException('Enter a collection name of up to 100 characters.');
        }
        return trim($value);
    }
}
