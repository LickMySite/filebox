<?php
declare(strict_types=1);

namespace Filebox\Http;

final class Session
{
    public static function start(string $basePath): void
    {
        session_name('filebox_session');
        if (!session_start([
            'cookie_httponly' => true,
            'cookie_samesite' => 'Strict',
            'cookie_secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
            'cookie_path' => ($basePath ?: '') . '/',
            'use_strict_mode' => true,
        ])) {
            throw new \RuntimeException('Unable to start session.');
        }
        $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
    }

    public static function token(): string
    {
        return $_SESSION['csrf_token'];
    }

    public static function verify(): void
    {
        $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!hash_equals(self::token(), $token)) {
            throw new HttpException('Your session expired. Refresh the page and try again.', 403);
        }
    }
}
