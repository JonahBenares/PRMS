<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class EmployeeSeeder extends Seeder
{
    public function run(): void
    {
        $employees = [
            [
                'employee_name' => 'Glenn Paul Toledo',
                'position' => 'Full-Stack Developer Supervisor',
                'department_id' => '3',
                'department_name' => 'IT',
                'username' => 'glenn',
                'role' => 'Admin',
                'password' => 'password123',
            ],
            [
                'employee_name' => 'Hennelen Tanan',
                'position' => 'Systems & Multimedia Specialist',
                'department_id' => '3',
                'department_name' => 'IT',
                'username' => 'henne',
                'role' => 'Admin',
                'password' => 'password123',
            ],
            [
                'employee_name' => 'Kyzzer Lanz Jallorina',
                'position' => 'Software Developer Trainee',
                'department_id' => '3',
                'department_name' => 'IT',
            ],
            [
                'employee_name' => 'Ma. Beverly Esparilla',
                'position' => 'IT Support Assistant',
                'department_id' => '3',
                'department_name' => 'IT',
            ],
        ];

        foreach ($employees as $employee) {

            $data = [
                'employee_name' => $employee['employee_name'],
                'position' => $employee['position'],
                'department_id' => $employee['department_id'],
                'department_name' => $employee['department_name'],
                'updated_at' => now(),
            ];

            if (isset($employee['username'])) {
                $data['username'] = $employee['username'];
                $data['role'] = $employee['role'];
                $data['password'] = Hash::make($employee['password']);
            } else {
                $data['username'] = null;
                $data['role'] = null;
                $data['password'] = null;
            }

            DB::table('employees')->updateOrInsert(
                [
                    'employee_name' => $employee['employee_name'],
                ],
                $data + [
                    'created_at' => now(),
                ]
            );
        }
    }
}