
<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use App\Models\Items;
use App\Models\ItemVariants;
use App\Models\SubCategory;

class ItemSeeder extends Seeder
{
    private int $count = 5000;   // how many items to create
    private int $chunk = 500;    // items inserted per batch

    public function run(): void
    {
        $subs = SubCategory::with('categories')->get()->filter(fn ($s) => $s->categories);

        if ($subs->isEmpty()) {
            $this->command->error('No sub categories (with a category) found. Create some first.');
            return;
        }

        $itemsTable    = (new Items)->getTable();
        $variantsTable = (new ItemVariants)->getTable();
        $now           = now();

        // Used later for cleanup
        $startId = (int) DB::table($itemsTable)->max('id');

        // Continue item code series after the highest existing code
        $maxCode = (int) DB::table($itemsTable)
            ->whereNotNull('item_code')
            ->where('item_code', '!=', '')
            ->selectRaw('MAX(CAST(item_code AS UNSIGNED)) as m')
            ->value('m');

        // Existing descriptions (lowercased) to prevent duplicates
        $usedDescriptions = DB::table($itemsTable)
            ->pluck('item_description')
            ->mapWithKeys(fn ($d) => [mb_strtolower(trim((string) $d)) => true])
            ->all();

        // Sample data pools
        $names = [
            'Hex Bolt', 'Flat Washer', 'Lock Nut', 'Steel Pipe', 'PVC Elbow',
            'Gate Valve', 'Ball Valve', 'Copper Wire', 'Circuit Breaker',
            'LED Bulb', 'Extension Cord', 'Safety Helmet', 'Work Gloves',
            'Safety Goggles', 'Welding Rod', 'Angle Bar', 'Plywood Sheet',
            'Concrete Nail', 'Paint Brush', 'Roller Cover', 'Sandpaper',
            'Cutting Disc', 'Drill Bit', 'Hacksaw Blade', 'Measuring Tape',
            'Padlock', 'Door Hinge', 'Cable Tie', 'Electrical Tape',
            'Hose Clamp', 'Bearing', 'V-Belt', 'Hydraulic Oil',
            'Grease Cartridge', 'Spark Plug', 'Air Filter', 'Fuel Filter',
            'Wire Rope', 'Chain Sling', 'Padeye Bolt',
        ];

        $specs = [
            'Heavy Duty', 'Standard', 'Industrial Grade', 'Commercial',
            'Galvanized', 'Stainless', 'Reinforced', 'Grade 8', 'Type A',
            'Type B', 'Premium', 'Economy', 'Weatherproof', 'High Temp',
            'Low Profile', 'Extra Long', 'Compact', 'Pro Series',
            'Utility', 'Marine Grade',
        ];

        $uses = [
            'for Pumps', 'for Motors', 'for Pipelines', 'for Construction',
            'for Workshop', 'for Electrical', 'for Plumbing', 'for Vehicles',
            'for Machinery', 'for General Use',
        ];

        $types = [
            'Standard', 'Heavy Duty', 'Light Duty',
            'Industrial', 'Commercial', 'Premium', 'Economy',
        ];

        $sizes = [
            '6mm', '8mm', '10mm', '12mm', '16mm', '20mm',
            '25mm', '32mm', '1/2 in', '3/4 in', '1 in', '2 in',
        ];

        $colors = [
            'Black', 'White', 'Red', 'Blue', 'Green',
            'Yellow', 'Gray', 'Orange', 'Silver', 'Brown',
        ];

        $materials = [
            'Steel', 'Stainless Steel', 'Aluminum', 'Brass',
            'Copper', 'PVC', 'Rubber', 'Nylon', 'Cast Iron',
        ];

        $ratings = [
            '150 PSI', '200 PSI', '300 PSI', '10A', '15A',
            '20A', '30A', '220V', '110V', 'IP54', 'IP65',
        ];

        $created = 0;
        $number  = $maxCode;

        while ($created < $this->count) {

            $batch = min($this->chunk, $this->count - $created);

            $itemRows = [];
            $variantsByCode = [];

            for ($i = 0; $i < $batch; $i++) {

                $number++;

                $code = str_pad($number, 4, '0', STR_PAD_LEFT);
                $sub  = $subs->random();

                // Generate unique description
                $base = $names[array_rand($names)] . ' '
                    . $specs[array_rand($specs)] . ' '
                    . $uses[array_rand($uses)];

                $desc = $base;
                $n = 1;

                while (isset($usedDescriptions[mb_strtolower($desc)])) {
                    $n++;
                    $desc = "{$base} ({$n})";
                }

                $usedDescriptions[mb_strtolower($desc)] = true;

                $itemRows[] = [
                    'item_code'        => $code,
                    'category_id'      => $sub->category_id,
                    'category_name'    => $sub->categories->category_name,
                    'sub_cat_id'       => $sub->id,
                    'sub_cat_name'     => $sub->sub_cat_name,
                    'item_description' => $desc,

                    'is_approved'      => 1,

                    'created_at'       => $now,
                    'updated_at'       => $now,
                ];

                // Generate 1 to 5 variants
                $variantCount = random_int(1, 5);

                $off = [
                    'type'     => array_rand($types),
                    'size'     => array_rand($sizes),
                    'color'    => array_rand($colors),
                    'material' => array_rand($materials),
                    'rating'   => array_rand($ratings),
                ];

                for ($v = 0; $v < $variantCount; $v++) {

                    $variantNumber = str_pad($v + 1, 2, '0', STR_PAD_LEFT);

                    $vr = [
                        'variant_item_code' => $code . '-' . str_pad($v + 1, 3, '0', STR_PAD_LEFT),

                        // Main Part Number
                        'part_no' => 'PN-' . $code . '-' . $variantNumber,

                        // Additional Part Numbers
                        'part_no_semt' => random_int(0, 2) === 0
                            ? null
                            : 'SEMT-' . $code . '-' . $variantNumber,

                        'part_no_nkk' => random_int(0, 2) === 0
                            ? null
                            : 'NKK-' . $code . '-' . $variantNumber,

                        'part_no_niigata' => random_int(0, 2) === 0
                            ? null
                            : 'NIIGATA-' . $code . '-' . $variantNumber,

                        'type' => $types[($off['type'] + $v) % count($types)],

                        'model' => 'M' . strtoupper(substr(md5($code . $v), 0, 5)),

                        'size' => $sizes[($off['size'] + $v) % count($sizes)],

                        'color' => $colors[($off['color'] + $v) % count($colors)],

                        'material' => $materials[($off['material'] + $v) % count($materials)],

                        'rating' => $ratings[($off['rating'] + $v) % count($ratings)],

                        'other_specs' => random_int(0, 2) === 0
                            ? null
                            : "Sample specification for {$desc}, variant " . ($v + 1) . '.',

                        'img1' => null,
                        'img2' => null,
                        'img3' => null,

                        'is_approved' => 1,

                        'created_at' => $now,
                        'updated_at' => $now,
                    ];

                    // Some optional fields can be blank
                    foreach ([
                        'type',
                        'size',
                        'color',
                        'material',
                        'rating'
                    ] as $f) {

                        if (random_int(1, 5) === 1) {
                            $vr[$f] = null;
                        }
                    }

                    $variantsByCode[$code][] = $vr;
                }
            }

            DB::transaction(function () use (
                $itemsTable,
                $variantsTable,
                $itemRows,
                $variantsByCode
            ) {

                // Insert items
                DB::table($itemsTable)->insert($itemRows);

                // Get IDs of newly inserted items
                $ids = DB::table($itemsTable)
                    ->whereIn('item_code', array_keys($variantsByCode))
                    ->pluck('id', 'item_code');

                $variantRows = [];

                foreach ($variantsByCode as $code => $rows) {

                    foreach ($rows as $r) {

                        $r['item_id'] = $ids[$code];

                        $variantRows[] = $r;
                    }
                }

                // Insert variants in batches
                foreach (array_chunk($variantRows, 1000) as $part) {
                    DB::table($variantsTable)->insert($part);
                }
            });

            $created += $batch;

            $this->command->info(
                "Seeded {$created} / {$this->count} items"
            );
        }

        $this->command->info('Done.');

        $this->command->warn(
            "To remove the sample data later, delete items with id > {$startId} (and their variants)."
        );
    }
}
