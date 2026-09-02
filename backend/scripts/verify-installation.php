<?php

use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;

require dirname(__DIR__).'/vendor/autoload.php';

$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(ConsoleKernel::class)->bootstrap();
$kernel = $app->make(HttpKernel::class);

$email = (string) env('RENTORA_ADMIN_EMAIL', 'admin@rentora.local');
$password = (string) env('RENTORA_ADMIN_PASSWORD');
if ($password === '') {
    fwrite(STDERR, "RENTORA_ADMIN_PASSWORD no está configurada.\n");
    exit(1);
}

$loginRequest = Request::create('/api/v1/auth/login', 'POST', [
    'email' => $email,
    'password' => $password,
], server: ['HTTP_ACCEPT' => 'application/json']);
$loginResponse = $kernel->handle($loginRequest);
$loginData = json_decode($loginResponse->getContent(), true);
$kernel->terminate($loginRequest, $loginResponse);

if ($loginResponse->getStatusCode() !== 200 || empty($loginData['access_token'])) {
    fwrite(STDERR, "El inicio de sesión falló con estado {$loginResponse->getStatusCode()}.\n");
    exit(1);
}

$meRequest = Request::create('/api/v1/auth/me', 'GET', server: [
    'HTTP_ACCEPT' => 'application/json',
    'HTTP_AUTHORIZATION' => 'Bearer '.$loginData['access_token'],
]);
$meResponse = $kernel->handle($meRequest);
$meData = json_decode($meResponse->getContent(), true);
$kernel->terminate($meRequest, $meResponse);

if ($meResponse->getStatusCode() !== 200 || ($meData['data']['email'] ?? null) !== $email) {
    fwrite(STDERR, "La verificación del token JWT falló.\n");
    exit(1);
}

fwrite(STDOUT, "Instalación verificada: administrador y autenticación JWT operativos.\n");
