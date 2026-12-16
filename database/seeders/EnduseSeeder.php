<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class EnduseSeeder extends Seeder
{
    public function run(): void
    {
        DB::table('enduses')->insert([
            ['enduse_name' => 'Office Use'],
            ['enduse_name' => 'Maintenance'],
            ['enduse_name' => 'Operations'],
            ['enduse_name' => 'Project Use'],
            ['enduse_name' => 'Safety and Protection'],
            ['enduse_name' => 'Repair and Rehabilitation'],
            ['enduse_name' => 'Warehouse Stock'],
            ['enduse_name' => 'Facility Improvement'],
        ]);
    }
}