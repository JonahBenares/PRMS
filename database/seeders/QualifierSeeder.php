<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Qualifier;

class QualifierSeeder extends Seeder
{
    public function run(): void
    {
        $qualifiers = [
            'A day',
            'A week',
            'Two weeks',
            'Three weeks',
            'A month',
            'Two months',
            'Three months',
            'Six months',
            'One year',
            'As soon as possible',
        ];

        foreach ($qualifiers as $qualifier) {
            Qualifier::updateOrCreate(
                ['qualifier_name' => $qualifier]
            );
        }
    }
}