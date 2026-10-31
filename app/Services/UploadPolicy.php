<?php
declare(strict_types=1);

namespace Filebox\Services;

use Filebox\Http\HttpException;

final class UploadPolicy
{
    public function __construct(private readonly int $maximum)
    {
        if ($maximum < 1) {
            throw new \InvalidArgumentException('The application upload limit must be positive.');
        }
    }

    public function limit(): int
    {
        $parse = static function (string $value): int {
            $number = (int) $value;
            $unit = strtolower(substr(trim($value), -1));
            return $number * (['g' => 1073741824, 'm' => 1048576, 'k' => 1024][$unit] ?? 1);
        };
        $post = $parse(ini_get('post_max_size'));
        return min($this->maximum, $parse(ini_get('upload_max_filesize')), $post > 0 ? max(0, $post - 65536) : PHP_INT_MAX);
    }

    public static function notes(mixed $notes): string
    {
        if (!is_string($notes) || strlen($notes) > 65535 || !preg_match('//u', $notes)) {
            throw new HttpException('Notes must be UTF-8 text and cannot exceed 64 KB.');
        }
        return $notes;
    }

    public static function name(mixed $name): string
    {
        if (!is_string($name) || trim($name) === '' || strlen($name) > 255 || !preg_match('//u', $name)
            || preg_match('/[\/\\\\\x00-\x1f\x7f]/', $name)) {
            throw new HttpException('Enter a UTF-8 filename of up to 255 bytes, without slashes or control characters.');
        }
        return trim($name);
    }

    public function validate(?array $file): string
    {
        if (!$file || !isset($file['error']) || !is_int($file['error'])) {
            throw new HttpException('Choose a file to upload.');
        }
        $errors = [
            UPLOAD_ERR_INI_SIZE => 'The file exceeds the PHP upload limit.',
            UPLOAD_ERR_FORM_SIZE => 'The file exceeds the upload limit.',
            UPLOAD_ERR_PARTIAL => 'The upload was interrupted. Try again.',
            UPLOAD_ERR_NO_FILE => 'Choose a file to upload.',
            UPLOAD_ERR_NO_TMP_DIR => 'The server upload temporary directory is missing.',
            UPLOAD_ERR_CANT_WRITE => 'The server could not write the uploaded file.',
            UPLOAD_ERR_EXTENSION => 'A server extension stopped the upload.',
        ];
        if ($file['error'] !== UPLOAD_ERR_OK) {
            throw new HttpException($errors[$file['error']] ?? 'The upload failed.');
        }
        if ($file['size'] > $this->limit()) {
            throw new HttpException('The file exceeds the upload limit.', 413);
        }
        return self::name($file['name']);
    }
}
