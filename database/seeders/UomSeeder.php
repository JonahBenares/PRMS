<?php

namespace Database\Seeders;

use App\Models\Uom;
use Illuminate\Database\Seeder;

class UomSeeder extends Seeder
{
    public function run(): void
    {
        $uoms = [
            'pc', 'set', 'unit', 'pair', 'lot', 'box', 'pack', 'roll', 'ream', 'bundle',
            'bag', 'sack', 'can', 'bottle', 'gallon', 'pail', 'drum', 'liter', 'kg', 'meter',
            'length', 'sheet', 'tube', 'dozen',
        ];

        foreach ($uoms as $name) {
            Uom::firstOrCreate(['uom_name' => $name]);
        }
    }
}