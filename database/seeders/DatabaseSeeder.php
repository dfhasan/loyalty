<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Demo businesses, accounts and 60 days of history: local development only.
        if (app()->isLocal()) {
            $this->call(DemoSeeder::class);
        }
    }
}
