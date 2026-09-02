<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__).'/vendor/autoload.php';

$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$database = (string) env('DB_DATABASE', 'rentora');
if (! preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $database)) {
    fwrite(STDERR, "El nombre de la base de datos no es válido.\n");
    exit(1);
}

config(['database.connections.pgsql.database' => 'postgres']);
DB::purge('pgsql');
$connection = DB::connection('pgsql');

if ($connection->selectOne('select 1 from pg_database where datname = ?', [$database])) {
    fwrite(STDOUT, "La base {$database} ya existe.\n");
    exit(0);
}

$connection->unprepared(sprintf('CREATE DATABASE "%s"', $database));
fwrite(STDOUT, "Base {$database} creada correctamente.\n");
