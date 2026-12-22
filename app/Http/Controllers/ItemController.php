<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use App\Models\Items;
use App\Models\ItemVariants;
use App\Models\SubCategory;

class ItemController extends Controller
{
    /** is_approved values (items and item_variants) */
    private const STATUS_PENDING  = 0;
    private const STATUS_APPROVED = 1;
    private const STATUS_DECLINED = 2;

    /** Declined records are permanently deleted after this many days */
    public const DECLINED_KEEP_DAYS = 7;

    /** request key => [label, DB column] */
    private const UNIQUE_VARIANT_FIELDS = [
        'partNo'        => ['Part No',         'part_no'],
        'partNoSemt'    => ['Part No SEMT',    'part_no_semt'],
        'partNoNkk'     => ['Part No NKK',     'part_no_nkk'],
        'partNoNiigata' => ['Part No Niigata', 'part_no_niigata'],
        'type'          => ['Type',            'type'],
        'model'         => ['Model',           'model'],
        'size'          => ['Size',            'size'],
        'color'         => ['Color',           'color'],
        'material'      => ['Material',        'material'],
        'rating'        => ['Rating',          'rating'],
        'otherSpecs'    => ['Other Specs',     'other_specs'],
    ];

    /** May also repeat between two colored variants when the colors differ */
    private const COLOR_SCOPED_FIELDS = ['type', 'model'];

    /* ===================== HELPERS ===================== */

    /** ASSUMPTION: the logged-in user has a `role` attribute */
    private function isAdmin(Request $request): bool
    {
        return strtolower((string) optional($request->user())->role) === 'admin';
    }

    /** Value saved in approved_by */
    private function approverId(Request $request)
    {
        return optional($request->user())->id;
    }

    private function error(string $message, int $code = 422)
    {
        return response()->json(['status' => 'error', 'message' => $message], $code);
    }

    private function success(string $message, array $extra = [])
    {
        return response()->json(['status' => 'success', 'message' => $message] + $extra);
    }

    private function pendingFields(): array
    {
        return [
            'is_approved'   => self::STATUS_PENDING,
            'approved_by'   => null,
            'approved_date' => null,
        ];
    }

    /** Admin = approved right away, anyone else = pending */
    private function approvalFields(Request $request): array
    {
        $approver = $this->approverId($request);

        if ($this->isAdmin($request) && $approver) {
            return [
                'is_approved'   => self::STATUS_APPROVED,
                'approved_by'   => $approver,
                'approved_date' => now(),
            ];
        }

        return $this->pendingFields();
    }

    /** Stamp for an approve / decline decision. approved_date = date of the decision */
    private function decisionStamp(Request $request, int $status): array
    {
        return [
            'is_approved'   => $status,
            'approved_by'   => $this->approverId($request),
            'approved_date' => now(),
            'remarks'       => $status === self::STATUS_DECLINED ? trim($request->remarks) : null,
        ];
    }

    private function validateRemarks(Request $request): void
    {
        $request->validate(
            ['remarks' => 'required|string|max:500'],
            ['remarks.required' => 'Please enter the reason for declining.']
        );
    }

    /** Date a declined record will be permanently deleted (null if not declined) */
    private function deleteOn($record): ?string
    {
        if ((int) $record->is_approved !== self::STATUS_DECLINED || !$record->approved_date) {
            return null;
        }

        return Carbon::parse($record->approved_date)
            ->addDays(self::DECLINED_KEEP_DAYS)
            ->toIso8601String();
    }

    /** Filename: variantcode_mmddyy_slot.ext */
    private function storeImage($file, string $variantCode, int $slot): string
    {
        $filename = $variantCode . '_' . now()->format('mdy') . '_' . $slot . '.' . $file->extension();
        $file->storeAs('items', $filename, 'public');

        return $filename;
    }

    private function deleteImage(?string $filename): void
    {
        if ($filename) {
            Storage::disk('public')->delete('items/' . $filename);
        }
    }

    /** Declined items don't block a new request with the same description */
    private function descriptionTaken(string $description, $excludeId = null): bool
    {
        return Items::whereRaw('LOWER(TRIM(item_description)) = ?', [mb_strtolower(trim($description))])
            ->where('is_approved', '!=', self::STATUS_DECLINED)
            ->when($excludeId, fn ($q) => $q->where('id', '!=', $excludeId))
            ->exists();
    }

    private function nextItemCode(): string
    {
        $max = Items::whereNotNull('item_code')
            ->where('item_code', '!=', '')
            ->selectRaw('MAX(CAST(item_code AS UNSIGNED)) as max_code')
            ->value('max_code');

        return str_pad(((int) $max) + 1, 4, '0', STR_PAD_LEFT);
    }

    private function createVariant(Request $request, int $index, Items $item, string $code, array $data, array $approval): void
    {
        $images = [];
        for ($i = 0; $i < 3; $i++) {
            $images['img' . ($i + 1)] = $request->hasFile("variants.$index.images.$i")
                ? $this->storeImage($request->file("variants.$index.images.$i"), $code, $i + 1)
                : null;
        }

        $fields = [];
        foreach (self::UNIQUE_VARIANT_FIELDS as $key => [$label, $column]) {
            $fields[$column] = $data[$key] ?? null;
        }

        ItemVariants::create([
            'item_id'           => $item->id,
            'variant_item_code' => $code,
        ] + $fields + $images + $approval);
    }

    /* ===================== LIST / READ ===================== */

    public function index(Request $request)
    {
        $search  = trim((string) $request->query('search', ''));
        $status  = (string) $request->query('status', 'all');
        $perPage = min(max((int) $request->query('per_page', 10), 1), 100);

        $sortable = ['item_code', 'item_description', 'category_name', 'sub_cat_name'];
        $sortBy   = (string) $request->query('sort_by', '');
        $sortDir  = $request->query('sort_dir') === 'desc' ? 'desc' : 'asc';

        $query = Items::query()
            ->with(['item_variants' => fn ($q) => $q->orderBy('id')]);

        if ($search !== '') {
            $like = '%' . addcslashes($search, '%_\\') . '%';

            $query->where(function ($q) use ($like) {
                $q->where('item_code', 'like', $like)
                    ->orWhere('item_description', 'like', $like)
                    ->orWhere('category_name', 'like', $like)
                    ->orWhere('sub_cat_name', 'like', $like)
                    ->orWhereHas('item_variants', function ($v) use ($like) {
                        $v->where(function ($w) use ($like) {
                            $w->where('variant_item_code', 'like', $like);
                            foreach (self::UNIQUE_VARIANT_FIELDS as [$label, $column]) {
                                $w->orWhere($column, 'like', $like);
                            }
                        });
                    });
            });
        }

        $codes = ['pending' => self::STATUS_PENDING, 'declined' => self::STATUS_DECLINED];

        if (isset($codes[$status])) {
            $code = $codes[$status];

            $query->where(function ($q) use ($code) {
                $q->where('is_approved', $code)
                    ->orWhereHas('item_variants', fn ($v) => $v->where('is_approved', $code));
            });
        }

        if (in_array($sortBy, $sortable, true)) {
            $query->orderBy($sortBy, $sortDir);
        }
        $query->orderByDesc('id');

        $items = $query->paginate($perPage);

        $items->getCollection()->transform(function ($item) {
            return [
                'id'               => $item->id,
                'item_code'        => $item->item_code,
                'item_description' => $item->item_description,
                'category_name'    => $item->category_name,
                'sub_cat_name'     => $item->sub_cat_name,
                'is_approved'      => (int) $item->is_approved,
                'remarks'          => $item->remarks,
                'delete_on'        => $this->deleteOn($item),
                'pending_variants' => $item->item_variants->where('is_approved', self::STATUS_PENDING)->count(),
                'declined_variants' => $item->item_variants->where('is_approved', self::STATUS_DECLINED)->count(),
                'item_variants'    => $item->item_variants->map(fn ($v) => array_merge($v->toArray(), [
                    'is_approved' => (int) $v->is_approved,
                    'delete_on'   => $this->deleteOn($v),
                ])),
            ];
        });

        return response()->json($items->toArray() + ['is_admin' => $this->isAdmin($request)]);
    }

    public function subcategories()
    {
        return SubCategory::with('categories')->get()->map(fn ($sub) => [
            'id'            => $sub->id,
            'sub_cat_name'  => $sub->sub_cat_name,
            'category_id'   => $sub->categories?->id ?? '',
            'category_name' => $sub->categories?->category_name ?? '',
        ]);
    }

    public function getNextItemAndVariantCodes()
    {
        $code = $this->nextItemCode();

        return response()->json([
            'item_code'          => $code,
            'first_variant_code' => $code . '-001',
        ]);
    }

    public function checkDescription(Request $request)
    {
        $desc = trim((string) $request->query('description', ''));

        return response()->json([
            'exists' => $desc !== '' && $this->descriptionTaken($desc, $request->query('exclude_id')),
        ]);
    }

    public function show($id)
    {
        $item = Items::with(['item_variants' => fn ($q) => $q->orderBy('id')])->findOrFail($id);

        $data = $item->toArray();
        $data['delete_on'] = $this->deleteOn($item);
        $data['item_variants'] = $item->item_variants->map(
            fn ($v) => $v->toArray() + ['delete_on' => $this->deleteOn($v)]
        );

        return response()->json($data);
    }

    /* ===================== CREATE / UPDATE ===================== */

    public function store(Request $request)
    {
        $request->validate([
            'sub_category_id'     => 'required',
            'item_description'    => 'required|string',
            'variants'            => 'required|array|min:1',
            'variants.*.images.*' => 'nullable|image|max:5120',
        ]);

        if ($this->descriptionTaken($request->item_description)) {
            return $this->error('Item description already exists.');
        }

        if ($message = $this->variantsError($request->variants)) {
            return $this->error($message);
        }

        $approval = $this->approvalFields($request);
        $item = null;

        DB::transaction(function () use ($request, $approval, &$item) {
            $sub = SubCategory::with('categories')->findOrFail($request->sub_category_id);
            $itemCode = $this->nextItemCode();

            $item = Items::create([
                'item_code'        => $itemCode,
                'category_id'      => $sub->category_id,
                'category_name'    => $sub->categories->category_name,
                'sub_cat_id'       => $sub->id,
                'sub_cat_name'     => $sub->sub_cat_name,
                'item_description' => trim($request->item_description),
            ] + $approval);

            foreach (array_values($request->variants) as $index => $data) {
                $code = $itemCode . '-' . str_pad($index + 1, 3, '0', STR_PAD_LEFT);
                $this->createVariant($request, $index, $item, $code, $data, $approval);
            }
        });

        $approved = (int) $approval['is_approved'] === self::STATUS_APPROVED;

        return $this->success(
            $approved
                ? 'Item and variants saved successfully'
                : 'Item submitted. It will be available once an admin approves it.',
            ['item_id' => $item->id, 'is_approved' => $approved ? 1 : 0]
        );
    }

    /** Edit the item itself - ADMIN ONLY, only while it is pending */
    public function updateItem(Request $request, $id)
    {
        if (!$this->isAdmin($request)) {
            return $this->error('Only an admin can edit items.', 403);
        }

        $item = Items::findOrFail($id);

        if ((int) $item->is_approved !== self::STATUS_PENDING) {
            return $this->error('Only a pending item can be edited.');
        }

        $request->validate([
            'sub_category_id'  => 'required',
            'item_description' => 'required|string',
        ]);

        if ($this->descriptionTaken($request->item_description, $item->id)) {
            return $this->error('Item description already exists.');
        }

        $sub = SubCategory::with('categories')->findOrFail($request->sub_category_id);

        $item->update([
            'category_id'      => $sub->category_id,
            'category_name'    => $sub->categories->category_name,
            'sub_cat_id'       => $sub->id,
            'sub_cat_name'     => $sub->sub_cat_name,
            'item_description' => trim($request->item_description),
        ]);

        return $this->success('Item updated successfully');
    }

    public function addVariants(Request $request, $id)
    {
        $item = Items::with('item_variants')->findOrFail($id);
        $itemStatus = (int) $item->is_approved;

        if ($itemStatus === self::STATUS_DECLINED) {
            return $this->error('This item was declined. Variants cannot be added.', 403);
        }

        if (!$this->isAdmin($request) && $itemStatus !== self::STATUS_APPROVED) {
            return $this->error('This item is still pending approval. Variants can be added once it is approved.', 403);
        }

        $request->validate([
            'variants'            => 'required|array',
            'variants.*.images.*' => 'nullable|image|max:5120',
        ]);

        if ($message = $this->variantsError($request->variants, $item->item_variants)) {
            return $this->error($message);
        }

        // a variant can never be approved before its item is
        $approval = $itemStatus === self::STATUS_APPROVED
            ? $this->approvalFields($request)
            : $this->pendingFields();

        DB::transaction(function () use ($request, $item, $approval) {
            $series = $item->item_variants
                ->map(fn ($v) => (int) substr(strrchr($v->variant_item_code, '-'), 1))
                ->max() ?? 0;

            foreach (array_values($request->variants) as $index => $data) {
                $code = $item->item_code . '-' . str_pad(++$series, 3, '0', STR_PAD_LEFT);
                $this->createVariant($request, $index, $item, $code, $data, $approval);
            }
        });

        return $this->success(
            (int) $approval['is_approved'] === self::STATUS_APPROVED
                ? 'New variants added successfully'
                : 'New variants submitted for admin approval'
        );
    }

    /** Update existing variants (text + photos) - ADMIN ONLY */
    public function updateVariants(Request $request, $id)
    {
        if (!$this->isAdmin($request)) {
            return $this->error('Only an admin can edit existing variants.', 403);
        }

        $item = Items::with('item_variants')->findOrFail($id);

        if ((int) $item->is_approved === self::STATUS_DECLINED) {
            return $this->error('This item was declined and can no longer be edited.');
        }

        $request->validate([
            'variants'            => 'required|array',
            'variants.*.id'       => 'required|integer',
            'variants.*.images.*' => 'nullable|image|max:5120',
        ]);

        if ($message = $this->updateVariantsError($request->variants, $item->item_variants)) {
            return $this->error($message);
        }

        $clean = fn ($v) => ($v = trim((string) $v)) === '' ? null : $v;

        DB::transaction(function () use ($request, $item, $clean) {
            foreach ($request->variants as $index => $data) {
                $variant = $item->item_variants->firstWhere('id', (int) $data['id']);
                if (!$variant || (int) $variant->is_approved === self::STATUS_DECLINED) continue;

                foreach (self::UNIQUE_VARIANT_FIELDS as $key => [$label, $column]) {
                    if (array_key_exists($key, $data)) {
                        $variant->$column = $clean($data[$key]);
                    }
                }

                for ($i = 0; $i < 3; $i++) {
                    $column = 'img' . ($i + 1);

                    if ($request->hasFile("variants.$index.images.$i")) {
                        // delete first: a same-day replacement can reuse the same filename
                        $this->deleteImage($variant->$column);
                        $variant->$column = $this->storeImage(
                            $request->file("variants.$index.images.$i"),
                            $variant->variant_item_code,
                            $i + 1
                        );
                    } elseif (!empty($data['remove'][$i])) {
                        $this->deleteImage($variant->$column);
                        $variant->$column = null;
                    }
                }

                // makes the image cache-buster change even if the filename did not
                $variant->updated_at = now();
                $variant->save();
            }
        });

        return $this->success('Variants updated successfully');
    }

    /* ===================== APPROVE / DECLINE ===================== */

    /** Approve a pending item + all its pending variants */
    public function approve(Request $request, $id)
    {
        if (!$this->isAdmin($request)) {
            return $this->error('Only an admin can approve items.', 403);
        }

        $item = Items::with('item_variants')->findOrFail($id);

        if ((int) $item->is_approved !== self::STATUS_PENDING) {
            return $this->error('Only a pending item can be approved.');
        }

        if ($item->item_variants->where('is_approved', '!=', self::STATUS_DECLINED)->isEmpty()) {
            return $this->error('All variants of this item were declined. Add a variant or decline the item.');
        }

        $stamp = $this->decisionStamp($request, self::STATUS_APPROVED);

        DB::transaction(function () use ($item, $stamp) {
            $item->update($stamp);

            ItemVariants::where('item_id', $item->id)
                ->where('is_approved', self::STATUS_PENDING)
                ->update($stamp);
        });

        return $this->success('Item approved successfully');
    }

    /** Decline a pending item + all its variants */
    public function decline(Request $request, $id)
    {
        if (!$this->isAdmin($request)) {
            return $this->error('Only an admin can decline items.', 403);
        }

        $this->validateRemarks($request);
        $item = Items::findOrFail($id);

        if ((int) $item->is_approved !== self::STATUS_PENDING) {
            return $this->error('Only a pending item can be declined.');
        }

        $stamp = $this->decisionStamp($request, self::STATUS_DECLINED);

        DB::transaction(function () use ($item, $stamp) {
            $item->update($stamp);

            // variants declined earlier keep their own reason and date
            ItemVariants::where('item_id', $item->id)
                ->where('is_approved', '!=', self::STATUS_DECLINED)
                ->update($stamp);
        });

        return $this->success('Item declined');
    }

    /** Approve ONE variant - the item must already be approved */
    public function approveVariant(Request $request, $id, $variantId)
    {
        if (!$this->isAdmin($request)) {
            return $this->error('Only an admin can approve variants.', 403);
        }

        $item = Items::findOrFail($id);

        if ((int) $item->is_approved !== self::STATUS_APPROVED) {
            return $this->error('Approve the item first.');
        }

        $variant = ItemVariants::where('item_id', $item->id)->findOrFail($variantId);

        if ((int) $variant->is_approved !== self::STATUS_PENDING) {
            return $this->error('Only a pending variant can be approved.');
        }

        $variant->update($this->decisionStamp($request, self::STATUS_APPROVED));

        return $this->success('Variant approved successfully');
    }

    /** Decline ONE variant (item pending or approved) */
    public function declineVariant(Request $request, $id, $variantId)
    {
        if (!$this->isAdmin($request)) {
            return $this->error('Only an admin can decline variants.', 403);
        }

        $this->validateRemarks($request);
        $item = Items::findOrFail($id);

        if ((int) $item->is_approved === self::STATUS_DECLINED) {
            return $this->error('This item was declined.');
        }

        $variant = ItemVariants::where('item_id', $item->id)->findOrFail($variantId);

        if ((int) $variant->is_approved !== self::STATUS_PENDING) {
            return $this->error('Only a pending variant can be declined.');
        }

        $variant->update($this->decisionStamp($request, self::STATUS_DECLINED));

        return $this->success('Variant declined');
    }

    /* ===================== VARIANT VALIDATION ===================== */

    /** Do two variants clash on this field? Both arrays are normalized (lowercase, trimmed) */
    private function clashes(string $field, array $a, array $b): bool
    {
        $val = $a[$field] ?? '';
        if ($val === '' || $val !== ($b[$field] ?? '')) return false;

        $colorA = $a['color'] ?? '';
        $colorB = $b['color'] ?? '';

        // one has a color and the other doesn't: they may share the same details
        if (($colorA === '') !== ($colorB === '')) return false;

        // Type / Model may also repeat when the colors differ
        if (in_array($field, self::COLOR_SCOPED_FIELDS, true)) return $colorA === $colorB;

        return true;
    }

    private function scopeNote(string $field): string
    {
        return in_array($field, self::COLOR_SCOPED_FIELDS, true)
            ? ' (allowed only with a different color)'
            : '';
    }

    private function normSubmitted(array $v): array
    {
        $vals = [];
        foreach (self::UNIQUE_VARIANT_FIELDS as $field => [$label]) {
            $vals[$field] = mb_strtolower(trim((string) ($v[$field] ?? '')));
        }
        return $vals;
    }

    private function normSaved($ex): array
    {
        $vals = [];
        foreach (self::UNIQUE_VARIANT_FIELDS as $field => [$label, $column]) {
            $vals[$field] = mb_strtolower(trim((string) $ex->{$column}));
        }
        return $vals;
    }

    private function updateVariantsError(array $submitted, $existing): ?string
    {
        $codes = [];
        $final = [];

        foreach ($existing->where('is_approved', '!=', self::STATUS_DECLINED) as $ex) {
            $codes[(int) $ex->id] = $ex->variant_item_code;
            $final[(int) $ex->id] = $this->normSaved($ex);
        }

        $saved = $final;
        $changed = [];

        foreach ($submitted as $v) {
            $id = (int) ($v['id'] ?? 0);
            if (!isset($final[$id]) || !array_key_exists('partNo', $v)) continue;

            $vals = $this->normSubmitted($v);
            if (implode('', $vals) === '') {
                return "Variant {$codes[$id]} needs at least one field filled in.";
            }

            $final[$id] = $vals;
            $changed[] = $id;
        }

        foreach ($changed as $id) {
            foreach (self::UNIQUE_VARIANT_FIELDS as $field => [$label]) {
                // only check what was edited, so old data doesn't block a photo update
                $touched = $final[$id][$field] !== $saved[$id][$field]
                    || $final[$id]['color'] !== $saved[$id]['color'];

                if (!$touched) continue;

                foreach ($final as $otherId => $vals) {
                    if ((int) $otherId !== $id && $this->clashes($field, $final[$id], $vals)) {
                        return "Variant {$codes[$id]}: {$label} is already used by variant {$codes[$otherId]}"
                            . $this->scopeNote($field) . '.';
                    }
                }
            }
        }

        return null;
    }

    private function variantsError(array $variants, $existing = null): ?string
    {
        // declined variants don't block a new request
        $others = ($existing ?? collect())
            ->where('is_approved', '!=', self::STATUS_DECLINED)
            ->map(fn ($ex) => $this->normSaved($ex))
            ->values()
            ->all();

        foreach (array_values($variants) as $i => $v) {
            $vals = $this->normSubmitted($v);

            if (implode('', $vals) === '') {
                return 'Variant ' . ($i + 1) . ' needs at least one field filled in.';
            }

            foreach (self::UNIQUE_VARIANT_FIELDS as $field => [$label]) {
                foreach ($others as $other) {
                    if ($this->clashes($field, $vals, $other)) {
                        return 'Variant ' . ($i + 1) . ": {$label} \"" . trim((string) $v[$field])
                            . '" is already used in this item' . $this->scopeNote($field) . '.';
                    }
                }
            }

            $others[] = $vals;
        }

        return null;
    }
}