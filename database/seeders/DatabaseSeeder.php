<?php

namespace Database\Seeders;

// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // \App\Models\User::factory(10)->create();

        // \App\Models\User::factory()->create([
        //     'name' => 'Test User',
        //     'email' => 'test@example.com',
        // ]);
        $this->call([
            UserSeeder::class,
            DepartmentSeeder::class,
            EmployeeSeeder::class,
            CategorySeeder::class,
            SubCategorySeeder::class,
            ItemSeeder::class,
            EnduseSeeder::class,
            PurposeSeeder::class,
            CompanySeeder::class,
            SignatorySeeder::class,
            QualifierSeeder::class,
            UomSeeder::class,
        ]);
    }
}
