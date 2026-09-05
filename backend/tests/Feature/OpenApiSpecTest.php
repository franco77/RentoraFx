<?php

namespace Tests\Feature;

use Symfony\Component\Yaml\Yaml;
use Tests\TestCase;

class OpenApiSpecTest extends TestCase
{
    public function test_openapi_spec_is_valid_and_covers_the_public_api_routes(): void
    {
        $spec = Yaml::parseFile(base_path('../docs/openapi.yaml'));

        $this->assertSame('3.1.0', $spec['openapi']);
        $this->assertArrayHasKey('bearerAuth', $spec['components']['securitySchemes']);

        $documented = collect(array_keys($spec['paths']))
            ->map(fn (string $path) => 'api/v1'.$path)
            ->all();
        $routes = collect(app('router')->getRoutes()->getRoutes())
            ->map(fn ($route) => $route->uri())
            ->filter(fn (string $uri) => str_starts_with($uri, 'api/v1/'))
            ->unique()
            ->values();

        foreach ($routes as $route) {
            $normalized = preg_replace('/\{[^}]+\}/', '{id}', $route);
            $matches = collect($documented)->contains(fn (string $path) => preg_replace('/\{[^}]+\}/', '{id}', $path) === $normalized);
            $this->assertTrue($matches, "La ruta {$route} debe aparecer en docs/openapi.yaml.");
        }
    }
}
