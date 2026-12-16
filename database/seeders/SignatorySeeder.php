<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use App\Models\Company;
use App\Models\CompanyLocation;
use App\Models\Employees;
use App\Models\Signatory;
use App\Models\SignatoryEmployee;

class SignatorySeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {

            // Get company
            $company = Company::where(
                'company_name',
                'Central Negros Power Reliability Inc.'
            )->first();

            if (!$company) {
                return;
            }

            // Get company locations
            $locations = CompanyLocation::where(
                'company_id',
                $company->id
            )->get();

            // Sample signatories (excluding Prepared by)
            $signatories = [
                [
                    'signatory_name' => 'Checked by',
                    'order_no' => 1,
                    'employee_name' => 'Hennelen Tanan',
                ],
                [
                    'signatory_name' => 'Recommended by',
                    'order_no' => 2,
                    'employee_name' => 'Kyzzer Lanz Jallorina',
                ],
                [
                    'signatory_name' => 'Approved by',
                    'order_no' => 3,
                    'employee_name' => 'Glenn Paul Toledo',
                ],
                [
                    'signatory_name' => 'Work Completion Verified by',
                    'order_no' => 4,
                    'employee_name' => 'Ma. Beverly Esparilla',
                ],
            ];

            foreach ($locations as $location) {

                foreach ($signatories as $data) {

                    // Create or update signatory head
                    $head = Signatory::updateOrCreate(
                        [
                            'company_id' => $company->id,
                            'company_location_id' => $location->id,
                            'signatory_name' => $data['signatory_name'],
                        ],
                        [
                            'order_no' => $data['order_no'],
                        ]
                    );

                    // Find employee
                    $employee = Employees::where(
                        'employee_name',
                        $data['employee_name']
                    )->first();

                    if ($employee) {

                        // Assign employee to signatory
                        SignatoryEmployee::updateOrCreate(
                            [
                                'signatories_head_id' => $head->id,
                                'employee_id' => $employee->id,
                            ],
                            [
                                'default' => 1,
                            ]
                        );

                    }
                }
            }
        });
    }
}
