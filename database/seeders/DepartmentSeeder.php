<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\CompanyLocation;
use App\Models\Department;
use Illuminate\Database\Seeder;

class DepartmentSeeder extends Seeder
{
    public function run(): void
    {
        // company_code => [location => code suffix]
        $targets = [
            'CNPR' => ['Bacolod' => 'B', 'Bago' => 'S'],
            'NES'  => ['Bacolod' => 'B'],
            'ABC'  => ['Main Office' => 'B'],
        ];

        // department_code => department_name
        $departments = [
            'EMG'  => 'EMG',
            'PUR'  => 'Purchasing/ Logistics',
            'IT'   => 'IT',
            'ACC'  => 'Accounting',
            'FIN'  => 'Finance',
            'HRAD' => 'HR & Admin',
            'OGM'  => 'OGM',
        ];

        foreach ($targets as $companyCode => $locations) {
            $company = Company::where('company_code', $companyCode)->first();

            if (!$company) {
                $this->command?->warn("Company not found: {$companyCode}");
                continue;
            }

            foreach ($locations as $locationName => $suffix) {
                $location = CompanyLocation::where('company_id', $company->id)
                    ->where('location', $locationName)
                    ->first();

                if (!$location) {
                    $this->command?->warn("Location not found: {$companyCode} - {$locationName}");
                    continue;
                }

                foreach ($departments as $code => $name) {
                    Department::updateOrCreate(
                        [
                            'company_id'          => $company->id,
                            'company_location_id' => $location->id,
                            'department_name'     => $name,
                        ],
                        ['department_code' => "{$code}{$suffix}"]
                    );
                }
            }
        }
    }
}