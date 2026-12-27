<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$usage = <<<'TEXT'
Usage:
  php bin/lookup-media.php               Look up movie/TV details for videos that have none yet
  php bin/lookup-media.php --drive=ID    Only videos on one saved drive (see bin/scan-drive.php --list)
  php bin/lookup-media.php --retry       Also retry videos that previously found no match
  php bin/lookup-media.php --status      Show how many videos are waiting, without looking anything up

TEXT;

try {
    $root = dirname(__DIR__);
    require $root . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
    $config = require $root . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'app.php';
    $media = new Filebox\Services\MetadataService(
        new Filebox\Repositories\MetadataRepository(new Filebox\Database($config['database'])),
        new Filebox\Services\TmdbClient($config['tmdb']),
        $config['poster_path'],
    );
    $drive = null;
    $retry = false;
    $status = false;
    foreach (array_slice($argv, 1) as $argument) {
        if ($argument === '--retry') {
            $retry = true;
        } elseif ($argument === '--status') {
            $status = true;
        } elseif (preg_match('/^--drive=([1-9]\d{0,17})$/', $argument, $match)) {
            $drive = (int) $match[1];
        } else {
            fwrite(STDERR, $usage);
            exit(2);
        }
    }

    $pending = $media->pending($drive);
    $unmatched = $media->pending($drive, true) - $pending;
    if ($status) {
        echo "$pending video(s) not looked up yet, $unmatched without a match.\n";
        echo $media->configured() ? "TMDB key: configured.\n" : "TMDB key: missing (add it to config/local.php).\n";
        exit(0);
    }
    if (!$media->configured()) {
        fwrite(STDERR, Filebox\Services\TmdbClient::NOT_CONFIGURED . PHP_EOL);
        exit(1);
    }
    set_time_limit(0);
    $total = $media->pending($drive, $retry);
    echo "Looking up $total video(s)...\n";
    $after = 0;
    $done = $matched = 0;
    do {
        $result = $media->lookup($drive, $retry, $after, 200, 60.0,
            static function (string $path, ?string $label) use (&$done, $total): void {
                $done++;
                printf("[%d/%d] %s\n        %s\n", $done, $total, $path, $label ?? '(no match)');
            });
        $matched += $result['matched'];
        $after = $result['last_id'];
    } while ($result['processed'] > 0 && $result['remaining'] > 0);
    $removed = $media->prune();
    echo "Done: $matched of $done matched." . ($removed ? " Removed $removed unused title(s)." : '') . "\n";
    if ($done > $matched) {
        echo "Fix unmatched videos from the Drives page (Fix match), or rename them like \"Movie Title (2010).mkv\" and run with --retry.\n";
    }
} catch (Throwable $error) {
    fwrite(STDERR, 'Lookup failed: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
