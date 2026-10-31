<?php
declare(strict_types=1);

try {
    $application = require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'bootstrap' . DIRECTORY_SEPARATOR . 'app.php';
    $application->run();
} catch (Throwable $error) {
    error_log((string) $error);
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo '{"success":false,"message":"Application setup failed. Check Composer dependencies, configuration, and the server log."}';
}
