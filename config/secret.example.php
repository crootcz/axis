<?php declare(strict_types=1);

return [
    'database' => [
        'driver'   => 'mysql',      // mysql | pgsql | sqlite
        'host'     => 'localhost',
        'port'     => 3306,
        'dbname'   => 'my_database',
        'username' => 'root',
        'password' => '',
        'charset'  => 'utf8mb4',    // pouze mysql
        // 'options' => [],         // volitelné PDO options
    ],
];
