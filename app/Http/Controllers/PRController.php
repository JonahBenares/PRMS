<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Company;
use App\Models\Department;
use App\Models\Employees;
use App\Models\Qualifier;
use App\Models\Purpose;
use App\Models\Enduse;
use App\Models\Items;
use App\Models\ItemVariants;
use App\Models\Uom;
use App\Models\Signatory;
use App\Models\PRSeries;
use App\Models\PRHead;
use App\Models\PRItems;
use App\Models\PRSignatory;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Shared\Date as XlDate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;

class PRController extends Controller
{
    // ===== LIST =====
    public function index(Request $request)
    {
        $search  = $request->query('search');
        $perPage = (int) $request->query('per_page', 10);
        $query   = PRHead::query();

        if ($search) {
            $query->where(function ($q) use ($search) {
                foreach (['pr_no', 'department_name', 'purpose_name', 'enduse_name', 'company_name', 'requestor_name'] as $col) {
                    $q->orWhere($col, 'like', "%{$search}%");
                }
                $q->orWhere('status', 'like', "%{$search}%");
            });
        }

        return $query->orderBy('date_prepared', 'desc')->paginate($perPage);
    }

    // ===== DROPDOWNS =====
    public function getCompaniesWithLocations()
    {
        return response()->json([
            'data' => Company::with(['companylocation:id,company_id,location'])
                ->select('id', 'company_name', 'company_code')
                ->orderBy('company_name')->get()
        ]);
    }

    public function getDepartments()
    {
        return response()->json(['data' => Department::select('id', 'department_name', 'department_code')->orderBy('department_name')->get()]);
    }

    public function getEmployees()
    {
        return response()->json(['data' => Employees::select('id', 'employee_name', 'position')->orderBy('employee_name')->get()]);
    }

    public function getUrgencies()
    {
        return response()->json(['data' => Qualifier::select('id', 'qualifier_name')->orderBy('qualifier_name')->get()]);
    }

    public function getPurposes()
    {
        return response()->json(['data' => Purpose::select('id', 'purpose_name')->orderBy('purpose_name')->get()]);
    }

    public function getEnduses()
    {
        return response()->json(['data' => Enduse::select('id', 'enduse_name')->orderBy('enduse_name')->get()]);
    }

    public function getUoms()
    {
        return response()->json(['data' => Uom::select('id', 'uom_name')->orderBy('uom_name')->get()]);
    }

    public function getCurrentUser(Request $request)
    {
        $user = $request->user();

        return response()->json([
            'data' => [
                'id'            => $user->id,
                'employee_name' => $user->employee_name,
                'position'      => $user->position,
                'is_admin'      => $this->isAdmin($request),
            ]
        ]);
    }

    private function isAdmin(Request $request): bool
    {
        return strtolower((string) optional($request->user())->role) === 'admin';
    }

    // ===== PR NUMBER =====
    private function nextSeries($companyId, $locationId, $year, $lock = false)
    {
        $query = PRSeries::where('year', $year)
            ->where('company_id', $companyId)
            ->where('company_location_id', $locationId);

        if ($lock) {
            $query->lockForUpdate();
        }

        return ((int) $query->max('series')) + 1;
    }

    private function buildPrNumber($company, $location, $department, $series, $year)
    {
        return $department->department_code . substr($year, -2)
            . '-' . str_pad($series, 4, '0', STR_PAD_LEFT)
            . '-' . $company->company_code
            . ($location->location_code ? '-' . $location->location_code : '');
    }

    public function getNextPRSeries(Request $request)
    {
        $company    = Company::find($request->query('company_id'));
        $locationId = $request->query('company_location_id');
        $department = Department::find($request->query('department_id'));

        if (!$company || !$locationId || !$department) {
            return response()->json(['pr_number' => '']);
        }

        // editing a PR with the same company/location/department keeps its own number
        $head = $request->filled('pr_id') ? PRHead::find($request->query('pr_id')) : null;
        if ($head && $head->company_id == $company->id && $head->company_location_id == $locationId && $head->department_id == $department->id) {
            return response()->json(['pr_number' => $head->pr_no]);
        }

        $location = $company->companylocation()->find($locationId);
        if (!$location) {
            return response()->json(['pr_number' => '']);
        }

        $year   = Carbon::now()->year;
        $series = $this->nextSeries($company->id, $location->id, $year);

        return response()->json(['pr_number' => $this->buildPrNumber($company, $location, $department, $series, $year)]);
    }

    // ===== SIGNATORIES =====
    public function getSignatories(Request $request)
    {
        $heads = Signatory::where('company_id', $request->query('company_id'))
            ->where('company_location_id', $request->query('company_location_id'))
            ->with(['employees' => function ($q) {
                $q->select('employees.id', 'employees.employee_name', 'employees.position')
                    ->orderBy('employees.employee_name');
            }])
            ->orderBy('order_no')
            ->get();

        $data = $heads->map(function ($head) {
            $default = $head->employees->first(fn($e) => (int) $e->pivot->default === 1);

            return [
                'signatory_name'      => $head->signatory_name,
                'order_no'            => $head->order_no,
                'default_employee_id' => $default?->id,
                'employees'           => $head->employees->unique('id')->map(fn($e) => [
                    'id'            => $e->id,
                    'employee_name' => $e->employee_name,
                    'position'      => $e->position,
                ])->values(),
            ];
        })->values();

        $user = $request->user();

        return response()->json([
            'data' => $data,
            'current_user' => [
                'id'            => $user->id,
                'employee_name' => $user->employee_name,
                'position'      => $user->position,
            ],
        ]);
    }

    // ===== ITEM SEARCH (one result per variant) =====
    public function searchItemVariants(Request $request)
    {
        $tokens = collect(preg_split('/\s+/', trim($request->query('q', '')), -1, PREG_SPLIT_NO_EMPTY))
            ->take(6)->values();

        if ($tokens->isEmpty()) {
            return response()->json(['data' => []]);
        }

        $itemTable    = (new Items)->getTable();
        $variantTable = (new ItemVariants)->getTable();

        $itemCols = array_values(array_intersect(
            ['item_code', 'item_description'],
            Schema::getColumnListing($itemTable)
        ));
        $variantCols = array_values(array_intersect(
            ['variant_item_code', 'part_no', 'type', 'model', 'size', 'color', 'material', 'rating', 'other_specs'],
            Schema::getColumnListing($variantTable)
        ));

        $itemApproved    = Schema::hasColumn($itemTable, 'is_approved');
        $variantApproved = Schema::hasColumn($variantTable, 'is_approved');

        $items = Items::query()
            ->when($itemApproved, fn($q) => $q->where(fn($w) => $w->where('is_approved', 1)->orWhereNull('is_approved')))
            ->where(function ($q) use ($tokens, $itemCols, $variantCols) {
                foreach ($tokens as $token) {
                    $like = '%' . addcslashes($token, '%_\\') . '%';

                    $q->where(function ($w) use ($like, $itemCols, $variantCols) {
                        foreach ($itemCols as $col) {
                            $w->orWhere($col, 'like', $like);
                        }
                        $w->orWhereHas('item_variants', function ($v) use ($like, $variantCols) {
                            $v->where(function ($x) use ($like, $variantCols) {
                                foreach ($variantCols as $col) {
                                    $x->orWhere($col, 'like', $like);
                                }
                            });
                        });
                    });
                }
            })
            ->with('item_variants')
            ->orderBy('item_description')
            ->limit(40)
            ->get();

        $results = [];

        foreach ($items as $item) {
            foreach ($item->item_variants as $v) {
                if ($variantApproved && $v->is_approved !== null && (int) $v->is_approved !== 1) {
                    continue;
                }

                $haystack = mb_strtolower(
                    collect($itemCols)->map(fn($c) => $item->{$c})
                        ->merge(collect($variantCols)->map(fn($c) => $v->{$c}))
                        ->implode(' ')
                );
                if ($tokens->contains(fn($t) => mb_strpos($haystack, mb_strtolower($t)) === false)) {
                    continue;
                }

                $results[] = [
                    'variant_id'       => $v->id,
                    'item_id'          => $item->id,
                    'item_code'        => $item->item_code,
                    'item_description' => $item->item_description,
                    'photos'           => $this->variantPhotoUrls($v),
                ] + $v->only(['variant_item_code', 'part_no', 'type', 'model', 'size', 'color', 'material', 'rating', 'other_specs']);

                if (count($results) >= 30) {
                    break 2;
                }
            }
        }

        return response()->json(['data' => $results]);
    }

    // always 3 slots: img1, img2, img3
    private function variantPhotoUrls($variant): array
    {
        return collect(['img1', 'img2', 'img3'])
            ->map(fn($c) => $variant->$c ? Storage::url('items/' . $variant->$c) : null)
            ->all();
    }

    // ===== SAVE (status: Saved or Draft; pr_id = update an existing PR) =====
    public function savePR(Request $request)
    {
        $isDraft = $request->status === 'Draft';
        $status  = $isDraft ? 'Draft' : 'Saved';
        $req     = $isDraft ? 'nullable' : 'required';

        $request->validate([
            'pr_id'                   => 'nullable|exists:pr_head,id',
            'company_id'              => 'required|exists:company,id',
            'company_location_id'     => 'required|exists:company_location,id',
            'department_id'           => 'required|exists:departments,id',
            'requestor_id'            => "$req|exists:employees,id",
            'qualifier_id'            => "$req|exists:qualifiers,id",
            'purpose_id'              => "$req|exists:purposes,id",
            'enduse_id'               => "$req|exists:enduses,id",
            'items'                   => $isDraft ? 'nullable|array' : 'required|array|min:1',
            'items.*.item_variant_id' => 'required|exists:' . ItemVariants::class . ',id',
            'items.*.qty'             => 'required|numeric|gt:0',
            'items.*.uom'             => "$req|string|max:50",
            'items.*.images.*'        => 'nullable|image|max:5120',
            'items.*.update_item'     => 'nullable|boolean',
            'signatories'             => 'nullable|array',
        ]);

        $disk     = Storage::disk('public');
        $isAdmin  = $this->isAdmin($request);
        $newFiles = $oldFiles = $used = [];

        DB::beginTransaction();

        try {
            $year = Carbon::now()->year;
            $head = $request->filled('pr_id') ? PRHead::with('pr_items')->findOrFail($request->pr_id) : null;

            if ($head && $head->user_id != auth('sanctum')->id() && !$isAdmin) {
                DB::rollBack();
                return response()->json(['success' => false, 'message' => 'You can only edit your own PR.'], 403);
            }

            $company    = Company::findOrFail($request->company_id);
            $location   = $company->companylocation()->findOrFail($request->company_location_id);
            $department = Department::findOrFail($request->department_id);
            $requestor  = $request->requestor_id ? Employees::findOrFail($request->requestor_id) : null;
            $qualifier  = $request->qualifier_id ? Qualifier::findOrFail($request->qualifier_id) : null;
            $purpose    = $request->purpose_id   ? Purpose::findOrFail($request->purpose_id)     : null;
            $enduse     = $request->enduse_id    ? Enduse::findOrFail($request->enduse_id)       : null;

            // same company + location + department: keep the PR number, otherwise a new series
            if ($head && $head->company_id == $company->id && $head->company_location_id == $location->id && $head->department_id == $department->id) {
                $prNo = $head->pr_no;
            } else {
                $series = $this->nextSeries($company->id, $location->id, $year, true);
                $prNo = $this->buildPrNumber($company, $location, $department, $series, $year);

                PRSeries::create([
                    'year' => $year, 'series' => $series,
                    'company_id' => $company->id, 'company_location_id' => $location->id,
                ]);
            }

            $data = [
                'pr_no'                 => $prNo,
                'company_id'            => $company->id,
                'company_name'          => $company->company_name,
                'company_location_id'   => $location->id,
                'company_location_name' => $location->location,
                'department_id'         => $department->id,
                'department_name'       => $department->department_name,
                'department_code'       => $department->department_code,
                'date_prepared'         => Carbon::now()->toDateString(), // always the date of the latest save
                // id columns are NOT NULL with default 0, so an empty draft field is saved as 0
                'requestor_id'          => $requestor?->id ?? 0,
                'requestor_name'        => $requestor?->employee_name,
                'purpose_id'            => $purpose?->id ?? 0,
                'purpose_name'          => $purpose?->purpose_name,
                'enduse_id'             => $enduse?->id ?? 0,
                'enduse_name'           => $enduse?->enduse_name,
                'qualifier_id'          => $qualifier?->id ?? 0,
                'qualifier_name'        => $qualifier?->qualifier_name,
                'notes'                 => $request->notes ?? '',
                'status'                => $status,
            ];

            if ($head) {
                $head->update($data);
                $oldByVariant = $head->pr_items->keyBy('item_variant_id');
                $prevFiles = $head->pr_items->flatMap(fn($p) => [$p->img1, $p->img2, $p->img3])
                    ->filter()->map(fn($f) => "pr_items/$f")->all();
                PRSignatory::where('pr_head_id', $head->id)->delete();
                PRItems::where('pr_head_id', $head->id)->delete();
                $prHead = $head;
            } else {
                $oldByVariant = collect();
                $prevFiles = [];
                $prHead = PRHead::create($data + ['user_id' => auth('sanctum')->id()]);
            }

            foreach ($request->input('signatories', []) as $sig) {
                $emp = !empty($sig['employee_id']) ? Employees::find($sig['employee_id']) : null;

                PRSignatory::create([
                    'pr_head_id'        => $prHead->id,
                    'order_no'          => $sig['order_no'],
                    'signatory_name'    => $sig['signatory_name'],
                    'employee_id'       => $emp?->id,
                    'employee_name'     => $emp?->employee_name,
                    'employee_position' => $emp?->position,
                ]);
            }

            foreach ($request->input('items', []) as $i => $item) {
                $variant = ItemVariants::findOrFail($item['item_variant_id']);
                $parent  = Items::findOrFail($variant->item_id);
                $prev    = $oldByVariant->get($variant->id);
                $update  = $isAdmin && !$isDraft && !empty($item['update_item']);
                $images  = [];

                for ($s = 0; $s < 3; $s++) {
                    $col     = 'img' . ($s + 1);
                    $old     = $variant->$col;
                    $file    = $request->file("items.$i.images.$s");
                    $removed = !empty($item['remove'][$s]);
                    $base    = preg_replace('/[^A-Za-z0-9\-]/', '_', "{$prNo}_{$variant->variant_item_code}")
                             . "_{$i}_{$col}_" . time();
                    $images[$col] = null;

                    if ($file) {
                        $name = $base . '.' . $file->extension();
                        $file->storeAs('pr_items', $name, 'public');
                        $images[$col] = $name;
                        $newFiles[] = "pr_items/$name";
                    } elseif (!$removed && $prev) {
                        $images[$col] = $prev->$col; // already in pr_items
                    } elseif (!$removed && $old && $disk->exists("items/$old")) {
                        $name = $base . '.' . pathinfo($old, PATHINFO_EXTENSION);
                        $disk->copy("items/$old", "pr_items/$name");
                        $images[$col] = $name;
                        $newFiles[] = "pr_items/$name";
                    }

                    if ($images[$col]) $used[] = "pr_items/{$images[$col]}";

                    // item masterfile is updated only if the admin said so (never from a draft)
                    if ($update && ($file || $removed)) {
                        if ($file) {
                            $disk->copy("pr_items/{$images[$col]}", "items/{$images[$col]}");
                            $newFiles[] = "items/{$images[$col]}";
                        }
                        if ($old) $oldFiles[] = "items/$old";
                        $variant->$col = $images[$col];
                    }
                }

                if ($variant->isDirty()) $variant->save();

                PRItems::create([
                    'pr_head_id'        => $prHead->id,
                    'qty'               => $item['qty'],
                    'uom'               => $item['uom'] ?? '',
                    'item_id'           => $parent->id,
                    'item_variant_id'   => $variant->id,
                    'item_description'  => $parent->item_description,
                    'other_description' => $item['other_description'] ?? null,
                    'show_photo'        => !empty($item['show_photo']) ? 1 : 0,
                    'wh_stocks'         => $item['whStock'] ?? '0',
                    'date_needed'       => $item['dateNeeded'] ?? null,
                ] + $variant->only(['type', 'model', 'part_no', 'size', 'color', 'material', 'rating', 'other_specs'])
                  + $images);
            }

            DB::commit();
            $disk->delete(array_merge($oldFiles, array_values(array_diff($prevFiles, $used))));

            return response()->json([
                'success' => true,
                'message' => $isDraft ? 'Draft saved successfully' : 'PR saved successfully',
                'pr_id'   => $prHead->id,
                'pr_no'   => $prNo,
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            $disk->delete($newFiles);

            return response()->json(['success' => false, 'message' => 'Failed to save PR: ' . $e->getMessage()], 500);
        }
    }

    // ===== VIEW ONE PR (print page + edit page) =====
    public function get_pr($prId)
    {
        try {
            $pr = PRHead::with(['company.companylocation', 'pr_items', 'pr_signatories'])->findOrFail($prId);

            $pr->pr_items->each(function ($item) {
                $item->photo_urls = collect(['img1', 'img2', 'img3'])
                    ->map(fn($c) => $item->$c ? Storage::url('pr_items/' . $item->$c) : null)->all();
            });

            $location = $pr->company->companylocation->firstWhere('id', $pr->company_location_id);

            return response()->json([
                'success'           => true,
                'data'              => $pr,
                'company_addresses' => $pr->company->companylocation->pluck('address')->toArray(),
                'first_telefax'     => $location?->telefax ?? '',
            ]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Failed to fetch PR: ' . $e->getMessage()], 500);
        }
    }

    // ===== EXPORT TO EXCEL (for the old purchasing system's "upload_excel_pr") =====
    // The old import reads fixed cells, so this layout must not move:
    //   C7 purchase request, C8 date prepared, C11 purpose, C12 end-use
    //   I7 department, I8 department code, I9 requestor, I10 urgency
    //   items from row 14: B qty, C uom, D part no, E description, I WH stock, J date needed

    // ===== EXPORT TO EXCEL (for the old purchasing system's "upload_excel_pr") =====
    // The old import reads fixed cells, so this layout must not move:
    //   C7 purchase request, C8 date prepared, C11 purpose, C12 end-use
    //   I7 department, I8 department code, I9 requestor, I10 urgency
    //   items from row 14: B qty, C uom, D part no, E description, I WH stock, J date needed
public function exportPR($prId)
    {
        // Same data the view page gets from GET /api/pr/{id}.
        $view = $this->get_pr($prId)->getData(true);
        $pr   = (object) $view['data'];

        $logo     = $view['data']['company']['company_logo'] ?? null;
        $logoPath = $logo ? storage_path('app/public/' . $logo) : '';

        $companyName = $view['data']['company']['company_name'] ?? '';
        $addresses   = array_filter($view['company_addresses'] ?? []);
        $telefax     = $view['first_telefax'] ?? '';
        $companyText = implode("\n", array_merge(
            array_values($addresses),
            $telefax ? ['Tel/Fax: ' . $telefax] : []
        ));

        $book  = new Spreadsheet();
        $book->getDefaultStyle()->getFont()->setName('Arial Narrow')->setSize(11);
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('Purchase Request');

        $thin   = \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN;
        $medium = \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_MEDIUM;
        $solid  = \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID;
        $string = \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING;

        $text = function (string $cell, $value) use ($sheet, $string) {
            $sheet->setCellValueExplicit($cell, (string) $value, $string);
        };
        $merge = function (string $range) use ($sheet) {
            $sheet->mergeCells($range);
            return $sheet->getStyle($range);
        };
        $fill = function (string $range, string $rgb) use ($sheet, $solid) {
            $sheet->getStyle($range)->getFill()->setFillType($solid)
                ->getStartColor()->setRGB($rgb);
        };

        foreach ([
            'A' => 10.5, 'B' => 11.5, 'C' => 10.5, 'D' => 10, 'E' => 10, 'F' => 10,
            'G' => 10, 'H' => 18, 'I' => 11, 'J' => 11, 'K' => 9,
        ] as $col => $width) {
            $sheet->getColumnDimension($col)->setWidth($width);
        }

        // ----- Header: logo | company details | PURCHASE REQUEST -----
        for ($r = 2; $r <= 5; $r++) {
            $sheet->getRowDimension($r)->setRowHeight(18);
        }
        $merge('A2:B5');

        if (is_file($logoPath)) {
            $logo = new \PhpOffice\PhpSpreadsheet\Worksheet\Drawing();
            $logo->setPath($logoPath);
            $logo->setResizeProportional(true);
            $logo->setWidthAndHeight(130, 70);
            $logo->setCoordinates('A2');
            $logo->setOffsetX(10);
            $logo->setOffsetY(10);
            $logo->setWorksheet($sheet);
        }

        $merge('C2:H2');
        $text('C2', $companyName);
        $sheet->getStyle('C2')->getFont()->setBold(true)->setSize(13);

        $merge('C3:H5');
        $text('C3', $companyText);
        $sheet->getStyle('C3')->getFont()->setSize(10);
        for ($r = 3; $r <= 5; $r++) {
            $sheet->getRowDimension($r)->setRowHeight(max(18, (count($addresses) + 1) * 5));
        }

        $merge('I2:K5');
        $text('I2', 'PURCHASE REQUEST' . (($pr->status ?? '') === 'Draft' ? ' (DRAFT)' : ''));
        $sheet->getStyle('I2')->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle('A2:K5')->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER)
            ->setVertical(Alignment::VERTICAL_CENTER)
            ->setWrapText(true);
        $sheet->getStyle('I2')->getAlignment()->setWrapText(false)->setShrinkToFit(true);
        $sheet->getStyle('I2:K5')->getBorders()->getLeft()->setBorderStyle($thin);
        $sheet->getStyle('A5:K5')->getBorders()->getBottom()->setBorderStyle($thin);

        // ----- PR details (same arrangement as the view) -----
        // The old system reads C7 (PR no.), C8, C11, C12 and I7-I10.
        $rows = [
            7  => ['Location:',        'Department:',      $pr->department_name ?? ''],
            8  => ['Date Prepared:',   'Department Code:', $pr->department_code ?? ''],
            9  => ['Date Issued:',     'Requestor:',       $pr->requestor_name ?? ''],
            10 => ['Purchase Number:', 'Urgency:',         $pr->qualifier_name ?? ''],
        ];

        foreach ($rows as $r => [$leftLabel, $rightLabel, $rightValue]) {
            $merge("A$r:B$r");
            $text("A$r", $leftLabel);
            $merge("F$r:H$r");
            $text("F$r", $rightLabel);
            $merge("I$r:K$r");
            $text("I$r", $rightValue);
        }

        // C7:E7 shows the location, but the stored value of C7 stays the PR no.
        // for the old system. The number format swaps the displayed text.
        $location = str_replace('"', "'", (string) ($pr->company_location_name ?? ''));
        $merge('C7:E7');
        $text('C7', $pr->pr_no);
        $sheet->getStyle('C7')->getNumberFormat()
            ->setFormatCode(';;;"' . mb_substr($location, 0, 200) . '"');

        $merge('C8:E8');
        $sheet->setCellValue('C8', XlDate::PHPToExcel(Carbon::parse($pr->date_prepared)));
        $sheet->getStyle('C8')->getNumberFormat()->setFormatCode('yyyy-mm-dd');

        $merge('C9:E9'); // Date Issued is left empty
        $merge('C10:E10');
        $text('C10', $pr->pr_no);

        foreach ([11 => ['Purpose:', $pr->purpose_name], 12 => ['End-use:', $pr->enduse_name]] as $r => [$label, $value]) {
            $merge("A$r:B$r");
            $text("A$r", $label);
            $merge("C$r:K$r");
            $text("C$r", $value);
        }

        // Border on every head detail
        foreach ([7, 8, 9, 10] as $r) {
            foreach (["A$r:B$r", "C$r:E$r", "F$r:H$r", "I$r:K$r"] as $box) {
                $sheet->getStyle($box)->getBorders()->getOutline()->setBorderStyle($thin);
            }
        }
        foreach ([11, 12] as $r) {
            foreach (["A$r:B$r", "C$r:K$r"] as $box) {
                $sheet->getStyle($box)->getBorders()->getOutline()->setBorderStyle($thin);
            }
        }

        $sheet->getStyle('A7:K12')->getAlignment()
            ->setVertical(Alignment::VERTICAL_CENTER)
            ->setShrinkToFit(true);
        $sheet->getStyle('C7:E10')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle('I7:K10')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle('C11:K12')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        foreach (['A7:B12', 'F7:H10'] as $range) {
            $sheet->getStyle($range)->getFont()->setBold(true);
            $sheet->getStyle($range)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        }

        // ----- Items table -----
        foreach ([
            'A13' => 'Item No.', 'B13' => 'Qty', 'C13' => 'UOM', 'D13' => 'Part No.',
            'E13' => 'Description', 'I13' => 'WH Stocks', 'J13' => 'Date Needed',
        ] as $cell => $label) {
            $text($cell, $label);
        }
        $merge('E13:H13');
        $merge('J13:K13');
        $sheet->getStyle('A13:K13')->getFont()->setBold(true);
        $sheet->getStyle('A13:K13')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $fill('A13:K13', 'BDD7EE');

        $labels = [
            'type' => 'Type', 'model' => 'Model', 'size' => 'Size', 'color' => 'Color',
            'material' => 'Material', 'rating' => 'Rating', 'other_specs' => 'Other Specs',
        ];

        $row = 14;

        foreach ($pr->pr_items as $n => $data) {
            $item = (object) $data;
            $name  = trim((string) $item->item_description);
            $parts = [];

            foreach ($labels as $col => $label) {
                $value = trim((string) ($item->$col ?? ''));
                if ($value !== '') {
                    $parts[] = "$label: $value";
                }
            }

            if (trim((string) ($item->other_description ?? '')) !== '') {
                $parts[] = 'Other: ' . trim((string) ($item->other_description ?? ''));
            }

            $name    = preg_replace('/\s+/u', ' ', $name);
            $details = preg_replace('/\s+/u', ' ', implode('; ', $parts));
            $description = $name . ($details !== '' ? "; $details" : '');

            // Item name bold, variant details regular
            $rich = new \PhpOffice\PhpSpreadsheet\RichText\RichText();
            $rich->createTextRun($name)->getFont()
                ->setName('Arial Narrow')->setSize(12)->setBold(true);
            if ($details !== '') {
                $rich->createTextRun("; $details")->getFont()
                    ->setName('Arial Narrow')->setSize(10);
            }

            $sheet->setCellValue("A$row", $n + 1);
            $sheet->setCellValue("B$row", (float) $item->qty);
            $text("C$row", $item->uom ?? '');
            $text("D$row", $item->part_no ?? '');
            $sheet->setCellValue("E$row", $rich);
            $merge("E$row:H$row");
            $text("I$row", $item->wh_stocks ?? '');
            $merge("J$row:K$row");

            if (!empty($item->date_needed)) {
                $sheet->setCellValue("J$row", XlDate::PHPToExcel(Carbon::parse($item->date_needed)));
                $sheet->getStyle("J$row")->getNumberFormat()->setFormatCode('yyyy-mm-dd');
            }

            $sheet->getStyle("A$row:K$row")->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_CENTER)
                ->setVertical(Alignment::VERTICAL_CENTER)
                ->setWrapText(true);

            // Excel does not auto-fit merged cells, so estimate the height
            $lines = max(1, (int) ceil(mb_strlen($description) / 48));
            $sheet->getRowDimension($row)->setRowHeight(max(33, $lines * 16 + 6));

            $row++;
        }

        $sheet->getStyle('A13:K' . ($row - 1))->getBorders()->getAllBorders()->setBorderStyle($thin);

        // ----- Note -----
        $notes = trim((string) ($pr->notes ?? ''));
        $labelRow = $row;

        // Label row (bold)
        $merge("A$row:K$row");
        $text("A$row", 'Notes:');
        $sheet->getStyle("A$row")->getFont()->setBold(true);
        $sheet->getRowDimension($row)->setRowHeight(18);
        $row++;

        // Notes row
        $merge("A$row:K$row");
        $text("A$row", $notes);
        $sheet->getStyle("A$row")->getAlignment()
            ->setVertical(Alignment::VERTICAL_TOP)->setWrapText(true);
        $noteLines = 0;
        foreach (explode("\n", $notes) as $line) {
            $noteLines += max(1, (int) ceil(mb_strlen($line) / 110));
        }
        $sheet->getRowDimension($row)->setRowHeight(max(20, $noteLines * 15 + 4));

        // One border around both rows
        $sheet->getStyle("A$labelRow:K$row")->getBorders()->getOutline()->setBorderStyle($thin);
        $row++;

        $merge("A$row:K$row");
        $text("A$row", '--- Nothing Follows ---');
        $sheet->getStyle("A$row")->getFont()->setBold(true);
        $sheet->getStyle("A$row")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $fill("A$row:K$row", 'F3F4F6');
        $sheet->getStyle("A$row:K$row")->getBorders()->getOutline()->setBorderStyle($thin);

        // ----- Signatories (same arrangement as the view page) -----
        $signatories = array_values($pr->pr_signatories ?? []);
        $count  = count($signatories);
        $perRow = $count <= 3 ? $count : min(4, (int) ceil($count / 2));
        $slots  = [
            1 => [['D', 'H']],
            2 => [['B', 'D'], ['G', 'J']],
            3 => [['A', 'C'], ['E', 'G'], ['I', 'K']],
            4 => [['A', 'B'], ['C', 'E'], ['F', 'H'], ['I', 'K']],
        ];

        $r = $row + 2;
        $last = $row;

        foreach ($count ? array_chunk($signatories, $perRow) : [] as $group) {
            foreach ($group as $i => $sig) {
                [$from, $to] = $slots[count($group)][$i];
                $lines = [
                    $r     => ($sig['signatory_name'] ?? '') . ':',
                    $r + 1 => $sig['employee_name'] ?? '',
                    $r + 2 => $sig['employee_position'] ?? '',
                ];
                foreach ($lines as $line => $value) {
                    $merge("$from$line:$to$line");
                    $text("$from$line", $value);
                    $sheet->getStyle("$from$line")->getAlignment()
                        ->setHorizontal($line === $r ? Alignment::HORIZONTAL_LEFT : Alignment::HORIZONTAL_CENTER)
                        ->setVertical(Alignment::VERTICAL_BOTTOM)
                        ->setShrinkToFit(true);
                }
                $sheet->getStyle("$from$r")->getFont()->setBold(true)->setSize(12);
                $name = $r + 1;
                $sheet->getStyle("$from$name:$to$name")->getBorders()->getBottom()->setBorderStyle($thin);
                $sheet->getStyle("$from" . ($r + 2))->getFont()->setSize(9);
                $sheet->getRowDimension($name)->setRowHeight(30);
            }
            $last = $r + 2;
            $r += 4;
        }
        $r2 = $last + 1;

        // Outer border and print setup
        $sheet->getStyle("A2:K$r2")->getBorders()->getOutline()->setBorderStyle($medium);
        $sheet->getPageSetup()
            ->setPrintArea("A2:K$r2")
            ->setPaperSize(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_LETTER)
            ->setFitToWidth(1)
            ->setFitToHeight(0);
        $sheet->getPageMargins()->setLeft(0.3)->setRight(0.15);

        // Hide the empty rows. Hidden (not deleted) so C7, I7, row 14, etc. stay put.
        $sheet->getRowDimension(1)->setVisible(false);
        $sheet->getRowDimension(6)->setVisible(false);

        // ----- Download -----
        $fileName = preg_replace('/[^A-Za-z0-9\-]/', '_', $pr->pr_no) . '.xlsx';

        $tmp = tempnam(sys_get_temp_dir(), 'pr_export_');

        if ($tmp === false) {
            throw new \RuntimeException('Unable to create temporary export file.');
        }

        try {
            (new Xlsx($book))->save($tmp);
            clearstatcache(true, $tmp);

            if (!file_exists($tmp) || filesize($tmp) === 0) {
                throw new \RuntimeException('Generated Excel file is empty.');
            }
        } catch (\Throwable $e) {
            if (file_exists($tmp)) {
                @unlink($tmp);
            }

            \Log::error('PR Excel export failed', ['pr_id' => $prId, 'error' => $e->getMessage()]);

            throw $e;
        } finally {
            $book->disconnectWorksheets();
        }

        return response()->download($tmp, $fileName, [
            'Content-Type'  => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
            'Pragma'        => 'no-cache',
        ])->deleteFileAfterSend(true);
    }

}