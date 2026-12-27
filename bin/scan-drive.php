<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$usage = <<<'TEXT'
Usage:
  php bin/scan-drive.php <drive-or-folder> [--name="Display name"]   Add or rescan a drive, e.g. E:\
  php bin/scan-drive.php --all                                         Rescan every connected drive
  php bin/scan-drive.php --list                                        Show saved drives and their status

TEXT;

try {
    $root = dirname(__DIR__);
    require $root . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
    $config = require $root . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'app.php';
    $volumes = new Filebox\Services\VolumeLocator();
    $service = new Filebox\Services\DriveService(
        new Filebox\Repositories\DriveRepository(new Filebox\Database($config['database'])),
        $volumes,
        new Filebox\Services\DriveScanner(),
    );
    $arguments = array_slice($argv, 1);
    $name = null;
    $paths = [];
    foreach ($arguments as $argument) {
        if (str_starts_with($argument, '--name=')) {
            $name = substr($argument, 7);
        } else {
            $paths[] = $argument;
        }
    }
    set_time_limit(0);

    if ($paths === ['--list']) {
        foreach ($service->all() as $drive) {
            printf("#%d %s - %s - %d files, scanned %s\n", $drive['id'], $drive['name'],
                $drive['connected'] ? 'connected at ' . $drive['location'] : 'not connected',
                $drive['file_count'], $drive['scanned_at'] ?? 'never');
        }
        exit(0);
    }
    if ($paths === ['--all']) {
        $failed = false;
        foreach ($service->all() as $drive) {
            if (!$drive['connected']) {
                echo "Skipping {$drive['name']}: not connected.\n";
                continue;
            }
            echo "Scanning {$drive['name']} ({$drive['location']})...\n";
            try {
                echo '  ' . Filebox\Controllers\DriveController::summary($service->rescan($drive['id'])) . "\n";
            } catch (Throwable $error) {
                $failed = true;
                fwrite(STDERR, '  Failed: ' . $error->getMessage() . PHP_EOL);
            }
        }
        exit($failed ? 1 : 0);
    }
    if (count($paths) !== 1 || str_starts_with($paths[0], '--')) {
        fwrite(STDERR, $usage);
        exit(2);
    }
    echo "Scanning {$paths[0]}... large drives can take several minutes.\n";
    $result = $service->add($paths[0], $name);
    echo ($result['added'] ? 'Added' : 'Updated') . ' drive #' . $result['drive_id'] . '. '
        . Filebox\Controllers\DriveController::summary($result) . "\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'Scan failed: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
