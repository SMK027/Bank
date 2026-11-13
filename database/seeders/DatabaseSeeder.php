<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Jeu de données de développement (voir DevSeeder).
     */
    public function run(): void
    {
        $this->call(DevSeeder::class);
    }
}
