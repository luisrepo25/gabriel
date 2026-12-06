<?php

// Las pruebas nunca deben tocar PostgreSQL: las variables DB_* del contenedor
// (docker-compose) tienen prioridad sobre phpunit.xml, así que se fijan aquí.
foreach (['DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:', 'DB_URL' => ''] as $key => $value) {
    putenv("$key=$value");
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;
}

require __DIR__.'/../vendor/autoload.php';
