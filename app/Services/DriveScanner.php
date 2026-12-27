<?php
declare(strict_types=1);

namespace Filebox\Services;

use Generator;

/** Read-only directory walker that lists files without following links or junctions. */
final class DriveScanner
{
    private const SKIPPED_FOLDERS = ['$recycle.bin', 'recycler', 'system volume information', '$windows.~bt', '$windows.~ws', 'found.000'];
    // Windows thumbnail caches and folder settings, not user files.
    private const SKIPPED_FILES = ['thumbs.db', 'ehthumbs.db', 'ehthumbs_vista.db', 'desktop.ini'];

    public int $unreadableFolders = 0;
    public int $skippedFiles = 0;

    /** @return Generator<array{0: string, 1: string, 2: string, 3: int, 4: int}> [relative path, name, kind, size, mtime] */
    public function walk(string $directory): Generator
    {
        $this->unreadableFolders = 0;
        $this->skippedFiles = 0;
        $stack = [['', $directory]];
        while ($stack) {
            [$relative, $absolute] = array_pop($stack);
            $handle = @opendir($absolute);
            if ($handle === false) {
                $this->unreadableFolders++;
                continue;
            }
            $folders = [];
            try {
                while (($entry = readdir($handle)) !== false) {
                    if ($entry === '.' || $entry === '..' || str_starts_with($entry, '.')) {
                        continue;
                    }
                    $childRelative = $relative === '' ? $entry : $relative . '/' . $entry;
                    $childAbsolute = $absolute . DIRECTORY_SEPARATOR . $entry;
                    $stat = @lstat($childAbsolute);
                    if ($stat === false) {
                        $this->skippedFiles++;
                        continue;
                    }
                    $type = $stat['mode'] & 0170000;
                    if ($type === 0040000) {
                        if (!in_array(strtolower($entry), self::SKIPPED_FOLDERS, true)) {
                            $folders[] = [$childRelative, $childAbsolute];
                        }
                        continue;
                    }
                    if ($type !== 0100000 || in_array(strtolower($entry), self::SKIPPED_FILES, true)) {
                        continue;
                    }
                    if (strlen($childRelative) > 4096 || !preg_match('//u', $childRelative)) {
                        $this->skippedFiles++;
                        continue;
                    }
                    preg_match('/^.{0,255}/us', $entry, $shortName);
                    yield [$childRelative, $shortName[0], MediaType::classify($entry)[0], (int) $stat['size'], (int) $stat['mtime']];
                }
            } finally {
                closedir($handle);
            }
            // Reverse so folders are visited in directory order from the stack.
            array_push($stack, ...array_reverse($folders));
        }
    }
}
