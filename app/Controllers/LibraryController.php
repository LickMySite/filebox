<?php
declare(strict_types=1);

namespace Filebox\Controllers;

use Filebox\Http\Request;

final class LibraryController
{
    public function __construct(private readonly string $viewDirectory, private readonly Request $request)
    {
    }

    public function index(): void
    {
        $this->render('library.php', 'library');
    }

    public function drives(): void
    {
        $this->render('drives.php', 'drives');
    }

    private function render(string $view, string $page): void
    {
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        header("Content-Security-Policy: default-src 'self'; img-src 'self' blob:; media-src 'self'; style-src 'self'; script-src 'self'; font-src 'self'; frame-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'");
        if ($this->request->method === 'HEAD') {
            return;
        }
        $basePath = $this->request->basePath;
        $url = fn (string $path = '/') => htmlspecialchars($this->request->url($path), ENT_QUOTES, 'UTF-8');
        require $this->viewDirectory . DIRECTORY_SEPARATOR . $view;
    }
}
