<?php
declare(strict_types=1);

namespace Filebox\Services;

use Filebox\Http\HttpException;

/** Minimal client for the TMDB v3 API (https://developer.themoviedb.org). */
final class TmdbClient
{
    public const NOT_CONFIGURED = 'Add your free TMDB API key to config/local.php to look up movie details. See the README for steps.';
    private const POSTER_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    public function __construct(private readonly array $config)
    {
    }

    public function configured(): bool
    {
        return trim((string) ($this->config['key'] ?? '')) !== '';
    }

    public function searchMovie(string $title, ?int $year): array
    {
        return $this->get('/search/movie', ['query' => $title, 'include_adult' => 'false'] + ($year ? ['year' => $year] : []))['results'] ?? [];
    }

    public function searchTv(string $title, ?int $year): array
    {
        return $this->get('/search/tv', ['query' => $title, 'include_adult' => 'false'] + ($year ? ['first_air_date_year' => $year] : []))['results'] ?? [];
    }

    public function details(string $type, int $id): ?array
    {
        return $this->get('/' . ($type === 'tv' ? 'tv' : 'movie') . '/' . $id, [], true);
    }

    public function season(int $showId, int $season): ?array
    {
        return $this->get("/tv/$showId/season/$season", [], true);
    }

    /** @return array{0: string, 1: string}|null [image bytes, file extension] */
    public function poster(string $path): ?array
    {
        if (!preg_match('~^/[A-Za-z0-9_-]+\.(?:jpe?g|png|webp)$~', $path)) {
            return null;
        }
        [$status, $body] = $this->send(rtrim($this->config['image_url'], '/') . '/w342' . $path, []);
        if ($status !== 200 || strlen($body) > 5 * 1024 * 1024) {
            return null;
        }
        $extension = self::POSTER_TYPES[(new \finfo(FILEINFO_MIME_TYPE))->buffer($body)] ?? null;
        return $extension ? [$body, $extension] : null;
    }

    private function get(string $path, array $query, bool $allowMissing = false): ?array
    {
        if (!$this->configured()) {
            throw new HttpException(self::NOT_CONFIGURED, 503);
        }
        $key = trim($this->config['key']);
        // Long keys are v4 "API Read Access Tokens"; short ones are v3 API keys.
        $headers = strlen($key) > 40 ? ['Authorization: Bearer ' . $key] : [];
        if (!$headers) {
            $query['api_key'] = $key;
        }
        $query['language'] = $this->config['language'] ?? 'en-US';
        $url = rtrim($this->config['api_url'], '/') . $path . '?' . http_build_query($query);
        for ($attempt = 1; ; $attempt++) {
            [$status, $body, $retryAfter] = $this->send($url, $headers);
            if ($status !== 429 || $attempt === 4) {
                break;
            }
            sleep(min(10, max(1, $retryAfter)));
        }
        if ($status === 404 && $allowMissing) {
            return null;
        }
        if ($status === 401) {
            throw new HttpException('TMDB rejected the API key. Check the tmdb key in config/local.php.', 502);
        }
        if ($status !== 200) {
            throw new HttpException(sprintf('TMDB is not responding normally (HTTP %d). Try again later.', $status), 502);
        }
        try {
            $data = json_decode($body, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new HttpException('TMDB returned an unreadable response. Try again later.', 502);
        }
        return is_array($data) ? $data : throw new HttpException('TMDB returned an unexpected response.', 502);
    }

    /** @return array{0: int, 1: string, 2: int} [status, body, Retry-After seconds] */
    private function send(string $url, array $headers): array
    {
        $retryAfter = 2;
        if (!extension_loaded('curl')) {
            return $this->sendWithStreams($url, $headers);
        }
        $curl = curl_init($url);
        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTPHEADER => ['Accept: application/json', ...$headers],
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP,
            CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$retryAfter): int {
                if (preg_match('/^retry-after:\s*(\d+)/i', $line, $match)) {
                    $retryAfter = (int) $match[1];
                }
                return strlen($line);
            },
        ];
        if (!empty($this->config['ca_file'])) {
            $options[CURLOPT_CAINFO] = $this->config['ca_file'];
        } elseif (PHP_OS_FAMILY === 'Windows') {
            // XAMPP ships without a CA bundle; trust the certificates Windows already trusts.
            $options[CURLOPT_SSL_OPTIONS] = CURLSSLOPT_NATIVE_CA;
        }
        curl_setopt_array($curl, $options);
        $body = curl_exec($curl);
        if ($body === false) {
            throw new HttpException('Could not reach TMDB: ' . curl_error($curl) . '. Check the internet connection.', 502);
        }
        return [(int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE), (string) $body, $retryAfter];
    }

    /**
     * Fallback for web servers that cannot load PHP's curl extension (e.g. XAMPP's Apache after a PHP upgrade).
     * On Windows, PHP verifies HTTPS certificates against the Windows certificate store when no CA file is set.
     *
     * @return array{0: int, 1: string, 2: int}
     */
    private function sendWithStreams(string $url, array $headers): array
    {
        if (!preg_match('~^https?://~i', $url)) {
            throw new HttpException('The TMDB address in the configuration must start with https://.', 503);
        }
        $ssl = ['verify_peer' => true, 'verify_peer_name' => true];
        if (!empty($this->config['ca_file'])) {
            $ssl['cafile'] = $this->config['ca_file'];
        }
        $context = stream_context_create([
            'http' => ['ignore_errors' => true, 'timeout' => 30, 'follow_location' => 0,
                'header' => implode("\r\n", ['Accept: application/json', ...$headers]) . "\r\n"],
            'ssl' => $ssl,
        ]);
        $body = @file_get_contents($url, false, $context, 0, 6 * 1024 * 1024);
        $responseHeaders = http_get_last_response_headers() ?? [];
        if ($body === false || !$responseHeaders || !preg_match('~^HTTP/\S+\s+(\d{3})~', $responseHeaders[0], $match)) {
            $error = error_get_last()['message'] ?? 'no response';
            throw new HttpException('Could not reach TMDB (' . preg_replace('/^.*?: /', '', $error) . '). Check the internet connection.', 502);
        }
        $retryAfter = 2;
        foreach ($responseHeaders as $line) {
            if (preg_match('/^retry-after:\s*(\d+)/i', $line, $seconds)) {
                $retryAfter = (int) $seconds[1];
            }
        }
        return [(int) $match[1], $body, $retryAfter];
    }
}
