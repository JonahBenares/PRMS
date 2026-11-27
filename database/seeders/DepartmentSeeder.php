<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DepartmentSeeder extends Seeder
{
    public function run(): void
    {
        $departments = [
            [
                'department_code' => 'EMG',
                'department_name' => 'EMG',
            ],
            [
                'department_code' => 'PUR',
                'department_name' => 'Purchasing/ Logistics',
            ],
            [
                'department_code' => 'ITB',
                'department_name' => 'IT',
            ],
            [
                'department_code' => 'ACC',
                'department_name' => 'Accounting',
            ],
            [
                'department_code' => 'FIN',
                'department_name' => 'Finance',
            ],
            [
                'department_code' => 'HRAD',
                'department_name' => 'HR & Admin',
            ],
            [
                'department_code' => 'OGM',
                'department_name' => 'OGM',
            ],
        ];

        foreach ($departments as $department) {
            DB::table('departments')->updateOrInsert(
                ['department_code' => $department['department_code']],
                [
                    'department_name' => $department['department_name'],
                    'updated_at' => now(),
                    'created_at' => now(),
                ]
            );
        }
    }
}