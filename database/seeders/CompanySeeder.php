<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Company;
use App\Models\CompanyLocation;

class CompanySeeder extends Seeder
{
    public function run(): void
    {
        $companies = [
            [
                'company_name' => 'Central Negros Power Reliability Inc.',
                'company_code' => 'CNPR',
                'company_logo' => null,

                'locations' => [
                    [
                        'location' => 'Bacolod',
                        'address' => 'Bacolod City',
                        'telephone' => null,
                        'telefax' => null,
                    ],
                    [
                        'location' => 'Bago',
                        'address' => 'Bago City',
                        'telephone' => null,
                        'telefax' => null,
                    ],
                ],
            ],

            [
                'company_name' => 'Negros Engineering Services Inc.',
                'company_code' => 'NES',
                'company_logo' => null,

                'locations' => [
                    [
                        'location' => 'Bacolod',
                        'address' => 'Bacolod City',
                        'telephone' => null,
                        'telefax' => null,
                    ],
                ],
            ],

            [
                'company_name' => 'ABC Industrial Supply Inc.',
                'company_code' => 'ABC',
                'company_logo' => null,

                'locations' => [
                    [
                        'location' => 'Main Office',
                        'address' => 'Bacolod City',
                        'telephone' => null,
                        'telefax' => null,
                    ],
                ],
            ],
        ];

        foreach ($companies as $data) {

            $company = Company::updateOrCreate(
                [
                    'company_name' => $data['company_name'],
                ],
                [
                    'company_code' => $data['company_code'],
                    'company_logo' => $data['company_logo'],
                ]
            );

            foreach ($data['locations'] as $location) {

                $company->companylocation()->updateOrCreate(
                    [
                        'location' => $location['location'],
                    ],
                    [
                        'address' => $location['address'],
                        'telephone' => $location['telephone'],
                        'telefax' => $location['telefax'],
                    ]
                );

            }
        }
    }
}
