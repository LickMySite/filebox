<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

try {
    $root = dirname(__DIR__);
    require $root . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
    $config = require $root . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'app.php';
    foreach ([$config['storage_path'], dirname($config['log_path']), $config['poster_path']] as $directory) {
        if (!is_dir($directory) && !mkdir($directory, 0755, true)) {
            throw new RuntimeException('Could not create directory: ' . $directory);
        }
        if (!is_writable($directory)) {
            throw new RuntimeException('Directory is not writable: ' . $directory);
        }
    }
    $name = $config['database']['name'];
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $name)) {
        throw new RuntimeException('Database name may only contain letters, numbers, and underscores.');
    }
    $database = $config['database'];
    $database['name'] = '';
    $connection = \Filebox\Database::connect($database);
    $connection->query("CREATE DATABASE IF NOT EXISTS `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $connection->select_db($name);
    $sql = file_get_contents($root . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'schema.sql');
    if ($sql === false) {
        throw new RuntimeException('Database schema is missing.');
    }
    $connection->multi_query($sql);
    do {
        $connection->store_result();
    } while ($connection->more_results() && $connection->next_result());
    echo "Filebox setup complete. Existing database records were not removed.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'Setup failed: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
