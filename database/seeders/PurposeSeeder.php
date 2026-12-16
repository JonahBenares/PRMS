<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PurposeSeeder extends Seeder
{
    public function run(): void
    {
        DB::table('purposes')->insert([
            ['purpose_name' => 'Purchase of Supplies'],
            ['purpose_name' => 'Purchase of Materials'],
            ['purpose_name' => 'Purchase of Equipment'],
            ['purpose_name' => 'Replacement of Defective Items'],
            ['purpose_name' => 'Repair and Maintenance'],
            ['purpose_name' => 'Construction'],
            ['purpose_name' => 'Installation'],
            ['purpose_name' => 'Improvement'],
            ['purpose_name' => 'Replenishment of Stock'],
            ['purpose_name' => 'Emergency Purchase'],
        ]);
    }
}