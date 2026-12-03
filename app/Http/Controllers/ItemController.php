<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use App\Models\Items;
use App\Models\ItemVariants;
use App\Models\SubCategory;

class ItemController extends Controller
{
    /**
     * Variant fields that must be unique within one item
     * request key => [label, DB column]
     */
    private const UNIQUE_VARIANT_FIELDS = [
        'partNo'   => ['Part No',  'part_no'],
        'type'     => ['Type',     'type'],
        'model'    => ['Model',    'model'],
        'size'     => ['Size',     'size'],
        'color'    => ['Color',    'color'],
        'material' => ['Material', 'material'],
        'rating'   => ['Rating',   'rating'],
    ];

    /* ------------------- ROLE / APPROVAL HELPERS ------------------- */

    /**
     * ASSUMPTION: the logged-in user has a `role` attribute (same value /api/dashboard returns).
     * Adjust if your role lives elsewhere (e.g. $user->employee->role).
     */
    private function isAdmin(Request $request): bool
    {
        return strtolower((string) optional($request->user())->role) === 'admin';
    }

    /**
     * employees.id of the logged-in user (null if the user is not linked to an employee).
     *
     * ASSUMPTION: the users table has an `employee_id` column.
     * If you use a relation instead, replace the body with:
     *     return optional(optional($request->user())->employee)->id;
     */
    private function approverId(Request $request)
    {
        return optional($request->user())->id;
    }

    /**
     * Error response when the current user has no employee id (so approved_by would be empty).
     */
    private function noEmployeeResponse()
    {
        return response()->json([
            'status'  => 'error',
            'message' => 'Your account is not linked to an employee record, so it cannot approve.'
        ], 422);
    }

    /**
     * Approval columns for a newly created record:
     * admin (linked to an employee) = approved right away, anyone else = pending.
     */
    private function approvalFields(Request $request): array
    {
        $employeeId = $this->approverId($request);

        if ($this->isAdmin($request) && $employeeId) {
            return [
                'is_approved'   => 1,
                'approved_by'   => $employeeId,
                'approved_date' => now(),
            ];
        }

        return [
            'is_approved'   => 0,
            'approved_by'   => null,
            'approved_date' => null,
        ];
    }

    /**
     * Return all items with variants
     */
    public function index(Request $request)
    {
        $search  = trim((string) $request->query('search', ''));
        $perPage = min(max((int) $request->query('per_page', 10), 1), 100);

        $query = Items::query()
            ->with(['item_variants' => fn ($q) => $q->orderBy('id')]);

        // SEARCH (items + variants)
        if ($search !== '') {
            // escape % and _ so typing them searches for the literal character
            $like = '%' . addcslashes($search, '%_\\') . '%';

            $query->where(function ($q) use ($like) {

                // item fields
                $q->where('item_code', 'like', $like)
                ->orWhere('item_description', 'like', $like)
                ->orWhere('category_name', 'like', $like)
                ->orWhere('sub_cat_name', 'like', $like);

                // variant fields
                $q->orWhereHas('item_variants', function ($v) use ($like) {
                    $v->where('variant_item_code', 'like', $like)
                    ->orWhere('part_no', 'like', $like)
                    ->orWhere('type', 'like', $like)
                    ->orWhere('model', 'like', $like)
                    ->orWhere('size', 'like', $like)
                    ->orWhere('color', 'like', $like)
                    ->orWhere('material', 'like', $like)
                    ->orWhere('uom', 'like', $like)
                    ->orWhere('rating', 'like', $like)
                    ->orWhere('other_specs', 'like', $like);
                });
            });
        }

        // newest first
        $query->orderByDesc('id');

        // PAGINATE
        $items = $query->paginate($perPage);

        // TRANSFORM (keep nested)
        $items->getCollection()->transform(function ($item) {
            $pendingVariants = $item->item_variants->filter(fn ($v) => !(int) $v->is_approved)->count();

            return [
                'id' => $item->id,
                'item_code' => $item->item_code,
                'item_description' => $item->item_description,
                'category_name' => $item->category_name,
                'sub_cat_name' => $item->sub_cat_name,

                // approval info
                'is_approved' => (int) $item->is_approved,
                'approved_date' => $item->approved_date,
                'pending_variants' => $pendingVariants,
                // true when an admin still has something to approve on this item
                'has_pending' => !(int) $item->is_approved || $pendingVariants > 0,

                'item_variants' => $item->item_variants->map(function ($v) {
                    return [
                        'id' => $v->id,
                        'variant_item_code' => $v->variant_item_code,
                        'type' => $v->type,
                        'model' => $v->model,
                        'part_no' => $v->part_no,
                        'size' => $v->size,
                        'color' => $v->color,
                        'material' => $v->material,
                        'uom' => $v->uom,
                        'rating' => $v->rating,
                        'other_specs' => $v->other_specs,
                        'img1' => $v->img1,
                        'img2' => $v->img2,
                        'img3' => $v->img3,
                        'is_approved' => (int) $v->is_approved,
                    ];
                }),
            ];
        });

        // is_admin lets the list page show/hide the Approve buttons (checked by the server on every fetch)
        return response()->json($items->toArray() + [
            'is_admin' => $this->isAdmin($request),
        ]);
    }


    /**
     * Get subcategories with category info
     */
    public function subcategories()
    {
        $subcats = SubCategory::with('categories')->get();

        return $subcats->map(function ($sub) {
            return [
                'id' => $sub->id,
                'sub_cat_name' => $sub->sub_cat_name,
                'category_id' => $sub->categories?->id ?? '',
                'category_name' => $sub->categories?->category_name ?? ''
            ];
        });
    }

    /**
     * Get next item and variant code
     */
    public function getNextItemAndVariantCodes()
    {
        $maxItemCode = Items::whereNotNull('item_code')
            ->where('item_code', '!=', '')
            ->selectRaw('MAX(CAST(item_code AS UNSIGNED)) as max_code')
            ->first()
            ->max_code;

        $nextItemNumber = $maxItemCode ? ((int) $maxItemCode + 1) : 1;
        $nextItemCode = str_pad($nextItemNumber, 4, '0', STR_PAD_LEFT);
        $nextVariantCode = $nextItemCode . '-001';

        return response()->json([
            'item_code' => $nextItemCode,
            'first_variant_code' => $nextVariantCode
        ]);
    }

    /**
     * Real-time check: does an item with this description already exist?
     * Optional exclude_id for the edit page.
     */
    public function checkDescription(Request $request)
    {
        $desc = mb_strtolower(trim((string) $request->query('description', '')));

        $exists = $desc !== '' && Items::whereRaw('LOWER(TRIM(item_description)) = ?', [$desc])
            ->when($request->query('exclude_id'), fn ($q, $id) => $q->where('id', '!=', $id))
            ->exists();

        return response()->json(['exists' => $exists]);
    }


    /**
     * Store item + variants
     * Admin: saved as approved. Anyone else: saved as pending approval.
     */
    public function store(Request $request)
    {
        $request->validate([
            'sub_category_id'  => 'required',
            'item_description' => 'required',
            'variants'         => 'required|array|min:1',
        ]);

        // Duplicate item description
        $desc = mb_strtolower(trim($request->item_description));
        if (Items::whereRaw('LOWER(TRIM(item_description)) = ?', [$desc])->exists()) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Item description already exists.'
            ], 422);
        }

        // Empty / duplicate variant fields
        if ($error = $this->variantsError($request->variants)) {
            return response()->json(['status' => 'error', 'message' => $error], 422);
        }

        // admin = approved now, others = pending (same value for the item and all its variants)
        $approval = $this->approvalFields($request);

        DB::transaction(function () use ($request, $approval, &$item) {

            // Generate next item code
            $lastItem = Items::whereNotNull('item_code')->where('item_code', '!=', '')->orderBy('id', 'desc')->first();
            $nextItemNumber = 1;
            if ($lastItem && preg_match('/(\d{4})$/', $lastItem->item_code, $matches)) {
                $nextItemNumber = (int) $matches[1] + 1;
            }
            $itemCode = str_pad($nextItemNumber, 4, '0', STR_PAD_LEFT);

            // Get Subcategory + Category
            $sub = SubCategory::with('categories')->findOrFail($request->sub_category_id);

            // Create main item
            $item = Items::create([
                'item_code'         => $itemCode,
                'category_id'       => $sub->category_id,
                'category_name'     => $sub->categories->category_name,
                'sub_cat_id'        => $sub->id,
                'sub_cat_name'      => $sub->sub_cat_name,
                'item_description'  => trim($request->item_description),
            ] + $approval);

            // Handle variants
            foreach ($request->variants as $index => $variant) {
                $variantSeries = str_pad($index + 1, 3, '0', STR_PAD_LEFT);
                $variantCode = $itemCode . '-' . $variantSeries;

                $img1 = $img2 = $img3 = null;

                for ($i = 0; $i < 3; $i++) {
                    if ($request->hasFile("variants.$index.images.$i")) {

                        $file = $request->file("variants.$index.images.$i");

                        $cleanName = preg_replace('/[^A-Za-z0-9\-]/', '_', $item->item_description);
                        $filename = $cleanName . '_' . $variantCode . '_' . ($i + 1) . '.' . $file->getClientOriginalExtension();

                        $file->storeAs('items', $filename, 'public');

                        ${'img' . ($i + 1)} = $filename;
                    }
                }

                ItemVariants::create([
                    'item_id'           => $item->id,
                    'variant_item_code' => $variantCode,
                    'type'              => $variant['type'] ?? null,
                    'model'             => $variant['model'] ?? null,
                    'part_no'           => $variant['partNo'] ?? null,
                    'size'              => $variant['size'] ?? null,
                    'color'             => $variant['color'] ?? null,
                    'material'          => $variant['material'] ?? null,
                    'uom'               => $variant['uom'] ?? null,
                    'rating'            => $variant['rating'] ?? null,
                    'other_specs'       => $variant['otherSpecs'] ?? null,
                    'img1'              => $img1,
                    'img2'              => $img2,
                    'img3'              => $img3,
                ] + $approval);
            }
        });

        $approved = (int) $approval['is_approved'] === 1;

        return response()->json([
            'status' => 'success',
            'message' => $approved
                ? 'Item and variants saved successfully'
                : 'Item submitted. It will be available once an admin approves it.',
            'item_id' => $item->id,
            'is_approved' => $approved ? 1 : 0,
        ]);
    }

    /**
     * Show item details + variants (read-only)
     */
    public function show($id)
    {
        $item = Items::with('item_variants')->findOrFail($id);

        return response()->json($item);
    }

    /**
     * Add new variants to existing item
     * Admin: approved now. Anyone else: pending approval (and only if the item is already approved).
     */
    public function addVariants(Request $request, $id)
    {
        $item = Items::with('item_variants')->findOrFail($id);

        // non-admins can only add variants to an item that is already approved
        if (!$this->isAdmin($request) && !(int) $item->is_approved) {
            return response()->json([
                'status'  => 'error',
                'message' => 'This item is still pending approval. Variants can be added once it is approved.'
            ], 403);
        }

        $request->validate([
            'variants' => 'nullable|array',
            'variants.*.variant_item_code' => 'required|string',
        ]);

        // Empty / duplicate fields (also against variants already on this item)
        if ($error = $this->variantsError($request->variants ?? [], $item->item_variants)) {
            return response()->json(['status' => 'error', 'message' => $error], 422);
        }

        $approval = $this->approvalFields($request);

        DB::transaction(function () use ($request, $item, $approval) {
            foreach ($request->variants ?? [] as $index => $variantData) {

                $variantCode = $variantData['variant_item_code'];

                $img1 = $img2 = $img3 = null;

                for ($i = 0; $i < 3; $i++) {
                    if ($request->hasFile("variants.$index.images.$i")) {
                        $file = $request->file("variants.$index.images.$i");

                        $cleanName = preg_replace('/[^A-Za-z0-9\-]/', '_', $item->item_description);
                        $filename = $cleanName . '_' . $variantCode . '_' . ($i + 1) . '.' . $file->getClientOriginalExtension();

                        $file->storeAs('items', $filename, 'public');

                        ${'img' . ($i + 1)} = $filename;
                    }
                }

                ItemVariants::create([
                    'item_id' => $item->id,
                    'variant_item_code' => $variantCode,
                    'part_no' => $variantData['partNo'] ?? null,
                    'type' => $variantData['type'] ?? null,
                    'model' => $variantData['model'] ?? null,
                    'size' => $variantData['size'] ?? null,
                    'color' => $variantData['color'] ?? null,
                    'material' => $variantData['material'] ?? null,
                    'uom' => $variantData['uom'] ?? null,
                    'rating' => $variantData['rating'] ?? null,
                    'other_specs' => $variantData['otherSpecs'] ?? null,
                    'img1' => $img1,
                    'img2' => $img2,
                    'img3' => $img3,
                ] + $approval);
            }
        });

        return response()->json([
            'status' => 'success',
            'message' => (int) $approval['is_approved'] === 1
                ? 'New variants added successfully'
                : 'New variants submitted for admin approval',
        ]);
    }

    /**
     * Update existing variants (text fields + photos) - ADMIN ONLY
     */
    public function updateVariants(Request $request, $id)
    {
        if (!$this->isAdmin($request)) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Only an admin can edit existing variants.'
            ], 403);
        }

        $item = Items::with('item_variants')->findOrFail($id);

        $request->validate([
            'variants'            => 'required|array',
            'variants.*.id'       => 'required|integer',
            'variants.*.images.*' => 'nullable|image|max:5120',
        ]);

        // Empty / duplicate check against the other variants of this item
        if ($error = $this->updateVariantsError($request->variants, $item->item_variants)) {
            return response()->json(['status' => 'error', 'message' => $error], 422);
        }

        $clean = fn ($v) => ($v = trim((string) $v)) === '' ? null : $v;

        // request key => DB column
        $columns = [
            'partNo'     => 'part_no',
            'type'       => 'type',
            'model'      => 'model',
            'size'       => 'size',
            'color'      => 'color',
            'material'   => 'material',
            'uom'        => 'uom',
            'rating'     => 'rating',
            'otherSpecs' => 'other_specs',
        ];

        DB::transaction(function () use ($request, $item, $columns, $clean) {
            foreach ($request->variants as $index => $data) {
                $variant = $item->item_variants->firstWhere('id', (int) $data['id']);
                if (!$variant) continue;

                // text fields
                foreach ($columns as $key => $col) {
                    if (array_key_exists($key, $data)) {
                        $variant->$col = $clean($data[$key]);
                    }
                }

                // photos
                for ($i = 0; $i < 3; $i++) {
                    $col = 'img' . ($i + 1);

                    if ($request->hasFile("variants.$index.images.$i")) {
                        // replace: delete the old file, store the new one
                        if ($variant->$col) {
                            Storage::disk('public')->delete('items/' . $variant->$col);
                        }

                        $file = $request->file("variants.$index.images.$i");
                        $cleanName = preg_replace('/[^A-Za-z0-9\-]/', '_', $item->item_description);
                        // time() in the name avoids stale browser-cached images
                        $filename = $cleanName . '_' . $variant->variant_item_code . '_' . ($i + 1) . '_' . time() . '.' . $file->getClientOriginalExtension();

                        $file->storeAs('items', $filename, 'public');
                        $variant->$col = $filename;

                    } elseif (!empty($data['remove'][$i])) {
                        // remove only
                        if ($variant->$col) {
                            Storage::disk('public')->delete('items/' . $variant->$col);
                        }
                        $variant->$col = null;
                    }
                }

                $variant->save();
            }
        });

        return response()->json([
            'status'  => 'success',
            'message' => 'Variants updated successfully',
        ]);
    }

    /**
     * Approve an item - ADMIN ONLY
     * - approves the item itself if it is still pending
     * - approves every pending variant of the item
     */
    public function approve(Request $request, $id)
    {
        if (!$this->isAdmin($request)) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Only an admin can approve items.'
            ], 403);
        }

        // approved_by must be an employee id
        $employeeId = $this->approverId($request);
        if (!$employeeId) return $this->noEmployeeResponse();

        $item = Items::findOrFail($id);

        $stamp = [
            'is_approved'   => 1,
            'approved_by'   => $employeeId,
            'approved_date' => now(),
        ];

        $approvedSomething = false;

        DB::transaction(function () use ($item, $stamp, &$approvedSomething) {
            if (!(int) $item->is_approved) {
                Items::where('id', $item->id)->update($stamp);
                $approvedSomething = true;
            }

            $count = ItemVariants::where('item_id', $item->id)
                ->where('is_approved', 0)
                ->update($stamp);

            if ($count > 0) {
                $approvedSomething = true;
            }
        });

        if (!$approvedSomething) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Nothing to approve.'
            ], 422);
        }

        return response()->json([
            'status'  => 'success',
            'message' => 'Item approved successfully',
        ]);
    }

    /**
     * Approve ONE variant - ADMIN ONLY
     * The item itself must already be approved (otherwise approve the item instead).
     */
    public function approveVariant(Request $request, $id, $variantId)
    {
        if (!$this->isAdmin($request)) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Only an admin can approve variants.'
            ], 403);
        }

        // approved_by must be an employee id
        $employeeId = $this->approverId($request);
        if (!$employeeId) return $this->noEmployeeResponse();

        $item = Items::findOrFail($id);

        if (!(int) $item->is_approved) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Approve the item first.'
            ], 422);
        }

        $variant = ItemVariants::where('item_id', $item->id)->findOrFail($variantId);

        if ((int) $variant->is_approved) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Variant is already approved.'
            ], 422);
        }

        ItemVariants::where('id', $variant->id)->update([
            'is_approved'   => 1,
            'approved_by'   => $employeeId,
            'approved_date' => now(),
        ]);

        return response()->json([
            'status'  => 'success',
            'message' => 'Variant approved successfully',
        ]);
    }

    /**
     * Validate edits to existing variants: each edited variant needs at least one
     * value, and its unique fields must not match any OTHER variant of the item.
     * Variants that were not edited are never flagged (old data stays untouched).
     */
    private function updateVariantsError(array $submitted, $existing): ?string
    {
        $textFields = ['partNo', 'type', 'model', 'size', 'color', 'material', 'uom', 'rating', 'otherSpecs'];
        $codes = [];
        $final = [];

        // current saved values of every variant
        foreach ($existing as $ex) {
            $codes[(int) $ex->id] = $ex->variant_item_code;
            foreach (self::UNIQUE_VARIANT_FIELDS as $field => [$label, $col]) {
                $final[(int) $ex->id][$field] = mb_strtolower(trim((string) $ex->{$col}));
            }
        }

        // overlay the submitted values
        $changed = [];
        foreach ($submitted as $v) {
            $id = (int) ($v['id'] ?? 0);
            if (!isset($final[$id]) || !array_key_exists('partNo', $v)) continue;

            $hasValue = false;
            foreach ($textFields as $f) {
                if (trim((string) ($v[$f] ?? '')) !== '') {
                    $hasValue = true;
                    break;
                }
            }
            if (!$hasValue) {
                return "Variant {$codes[$id]} needs at least one field filled in.";
            }

            foreach (self::UNIQUE_VARIANT_FIELDS as $field => [$label]) {
                $final[$id][$field] = mb_strtolower(trim((string) ($v[$field] ?? '')));
            }
            $changed[] = $id;
        }

        // compare each edited variant against all the others
        foreach ($changed as $id) {
            foreach (self::UNIQUE_VARIANT_FIELDS as $field => [$label]) {
                $val = $final[$id][$field];
                if ($val === '') continue;

                foreach ($final as $otherId => $vals) {
                    if ((int) $otherId !== $id && ($vals[$field] ?? '') === $val) {
                        return "Variant {$codes[$id]}: {$label} is already used by variant {$codes[$otherId]}.";
                    }
                }
            }
        }

        return null;
    }

    /**
     * Validate variants: each needs at least one value, and the unique fields
     * must not repeat (within the request, or against existing variants).
     */
    private function variantsError(array $variants, $existingVariants = null): ?string
    {
        $textFields = ['partNo', 'type', 'model', 'size', 'color', 'material', 'uom', 'rating', 'otherSpecs'];
        $seen = [];

        // Edit page: values already saved on the item count as taken
        foreach (($existingVariants ?? []) as $ex) {
            foreach (self::UNIQUE_VARIANT_FIELDS as $field => [$label, $col]) {
                $val = mb_strtolower(trim((string) $ex->{$col}));
                if ($val !== '') {
                    $seen[$field][$val] = true;
                }
            }
        }

        foreach ($variants as $i => $v) {
            $hasValue = false;
            foreach ($textFields as $f) {
                if (trim((string) ($v[$f] ?? '')) !== '') {
                    $hasValue = true;
                    break;
                }
            }
            if (!$hasValue) {
                return 'Variant ' . ($i + 1) . ' needs at least one field filled in.';
            }

            foreach (self::UNIQUE_VARIANT_FIELDS as $field => [$label]) {
                $val = mb_strtolower(trim((string) ($v[$field] ?? '')));
                if ($val === '') continue;

                if (isset($seen[$field][$val])) {
                    return 'Variant ' . ($i + 1) . ": {$label} \"{$v[$field]}\" is already used in this item.";
                }
                $seen[$field][$val] = true;
            }
        }

        return null;
    }

}