<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Run at every container start: a taxonomy is seeded only while its table is empty,
        // so the administrator's renames and deletions are never undone.
        $taxonomies = [
            'countries' => CountrySeeder::class,
            'specializations' => SpecializationSeeder::class,
            'languages' => LanguageSeeder::class,
            'school_levels' => SchoolLevelSeeder::class,
            'modalities' => ModalitySeeder::class,
        ];
        foreach ($taxonomies as $table => $seeder) {
            if (! DB::table($table)->exists()) {
                $this->call($seeder);
            }
        }

        $this->call(AdminUserSeeder::class);
    }
}
