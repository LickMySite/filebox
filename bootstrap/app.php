<?php
declare(strict_types=1);

use Filebox\Application;

$root = dirname(__DIR__);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);
$autoload = $root . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
if (!is_file($autoload)) {
    throw new RuntimeException('Composer autoloader is missing. Run composer install.');
}
require $autoload;
$config = require $root . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'app.php';
if (!is_dir(dirname($config['log_path'])) || !is_writable(dirname($config['log_path']))) {
    throw new RuntimeException('Application log directory is missing or not writable. Run php bin/setup.php.');
}
ini_set('error_log', $config['log_path']);
return new Application($root, $config);
