<?php
declare(strict_types=1);

namespace Filebox;

use mysqli;

final class Database
{
    private ?mysqli $connection = null;

    public function __construct(private readonly array $config)
    {
    }

    public function connection(): mysqli
    {
        return $this->connection ??= self::connect($this->config);
    }

    public static function connect(array $config): mysqli
    {
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        $connection = new mysqli($config['host'], $config['user'], $config['password'], $config['name'], $config['port']);
        $connection->set_charset('utf8mb4');
        return $connection;
    }
}
