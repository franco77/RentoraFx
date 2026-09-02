<?php

namespace Database\Seeders;

use App\Models\Organization;
use App\Models\User;
// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $password = env('RENTORA_ADMIN_PASSWORD');
        if (! $password) {
            $this->command?->warn('Se omite el administrador: define RENTORA_ADMIN_PASSWORD antes de ejecutar db:seed.');

            return;
        }

        $organization = Organization::firstOrCreate(
            ['name' => env('RENTORA_ORGANIZATION', 'Rentora Demo')],
            ['country' => 'ES', 'currency' => 'EUR', 'locale' => 'es-ES', 'timezone' => 'Europe/Madrid']
        );

        User::updateOrCreate(
            ['organization_id' => $organization->id, 'email' => env('RENTORA_ADMIN_EMAIL', 'admin@rentora.local')],
            ['name' => env('RENTORA_ADMIN_NAME', 'Administrador'), 'role' => 'admin', 'status' => 'active', 'password' => $password]
        );
    }
}
