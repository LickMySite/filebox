<?php
declare(strict_types=1);

namespace Filebox\Services;

use Filebox\Http\HttpException;

/**
 * Identifies drives by volume serial number (PHP reports it as stat()['dev'] on
 * Windows), so a catalog follows its drive even when the drive letter changes.
 */
final class VolumeLocator
{
    private readonly bool $windows;

    public function __construct(?bool $windows = null)
    {
        $this->windows = $windows ?? PHP_OS_FAMILY === 'Windows';
    }

    /** @return array{serial: string, root: string, base: string, directory: string} */
    public function identify(mixed $path): array
    {
        if (!is_string($path) || trim($path) === '' || strlen($path) > 1024 || preg_match('/[\x00-\x1f\x7f]/', $path)) {
            throw new HttpException('Enter the drive or folder path to scan, for example E:\\');
        }
        $path = trim($path);
        if ($this->windows && preg_match('/^[A-Za-z]:$/', $path)) {
            // "E:" alone means the current directory on drive E, not its root.
            $path .= '\\';
        }
        $directory = realpath($path);
        if ($directory === false || !is_dir($directory) || !is_readable($directory)) {
            throw new HttpException('That drive or folder was not found or cannot be read. Check that the drive is plugged in.');
        }
        $serial = $this->serial($directory);
        if ($serial === null) {
            throw new HttpException('Unable to identify the drive for that path.');
        }
        if ($this->windows && preg_match('/^([A-Za-z]:\\\\)(.*)$/s', $directory, $parts)) {
            return ['serial' => $serial, 'root' => strtoupper($parts[1]), 'base' => trim(str_replace('\\', '/', $parts[2]), '/'), 'directory' => $directory];
        }
        return ['serial' => $serial, 'root' => $directory, 'base' => '', 'directory' => $directory];
    }

    /** Returns the drive's current directory, or null when the drive is not connected. */
    public function locate(array $drive): ?string
    {
        foreach ($this->candidateRoots($drive['last_root']) as $root) {
            if ($this->serial($root) !== $drive['volume_serial']) {
                continue;
            }
            $directory = $drive['base_path'] === '' ? $root
                : rtrim($root, '\\/') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $drive['base_path']);
            $real = realpath($directory);
            if ($real !== false && is_dir($real)) {
                return $real;
            }
        }
        return null;
    }

    /** Returns the volume root (for example "E:\") of a directory returned by locate() or identify(). */
    public function rootOf(string $directory): string
    {
        return $this->windows && preg_match('/^[A-Za-z]:\\\\/', $directory) ? strtoupper(substr($directory, 0, 3)) : $directory;
    }

    /** @return list<array{root: string, serial: string, label: string}> Connected drive letters, excluding the Windows drive. */
    public function connected(): array
    {
        if (!$this->windows) {
            return [];
        }
        $system = strtoupper(substr((string) getenv('SystemDrive'), 0, 1));
        $volumes = [];
        foreach (range('C', 'Z') as $letter) {
            $root = $letter . ':\\';
            if ($letter === $system || ($serial = $this->serial($root)) === null) {
                continue;
            }
            $volumes[] = ['root' => $root, 'serial' => $serial, 'label' => $this->label($root)];
        }
        return $volumes;
    }

    /** Windows volume label via the built-in "vol" command; empty when unavailable. */
    public function label(string $root): string
    {
        if (!$this->windows || !preg_match('/^[A-Z]:\\\\$/', $root) || !function_exists('exec')) {
            return '';
        }
        $output = [];
        @exec('cmd /d /c "chcp 65001 >nul & vol ' . substr($root, 0, 2) . '"', $output, $status);
        if ($status !== 0 || !isset($output[0])) {
            return '';
        }
        // English output: " Volume in drive E is MyDrive" or "... has no label."
        if (preg_match('/^\s*Volume in drive [A-Z] is (.+)$/u', $output[0], $match)) {
            return trim($match[1]);
        }
        return '';
    }

    public function serial(string $path): ?string
    {
        $stat = @stat($path);
        return $stat === false ? null : (string) $stat['dev'];
    }

    /** @return list<string> */
    private function candidateRoots(string $lastRoot): array
    {
        $roots = [$lastRoot];
        if ($this->windows) {
            foreach (range('C', 'Z') as $letter) {
                $roots[] = $letter . ':\\';
            }
        }
        return array_values(array_unique($roots));
    }
}
