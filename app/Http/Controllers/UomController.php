<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\Models\Uom;

class UomController extends Controller
{
    private const SORTABLE = ['uom_name'];

    // Get UOMs: ?all=1 for dropdowns, paginated for the masterfile
    public function index(Request $request)
    {
        $search  = trim((string) $request->query('search', ''));
        $perPage = min(max((int) $request->query('per_page', 10), 1), 100);
        $sortBy  = (string) $request->query('sort_by', '');
        $sortDir = $request->query('sort_dir') === 'desc' ? 'desc' : 'asc';

        $query = Uom::query();

        if ($search !== '') {
            $query->where('uom_name', 'like', '%' . addcslashes($search, '%_\\') . '%');
        }

        if ($request->boolean('all')) {
            return $query->orderBy('uom_name')->get();
        }

        // only whitelisted columns can be sorted
        if (in_array($sortBy, self::SORTABLE, true)) {
            $query->orderBy($sortBy, $sortDir);
        }

        // newest first by default
        return $query->orderByDesc('id')->paginate($perPage);
    }

    // Store (admin, power user)
    public function store(Request $request)
    {
        $uom = Uom::create($this->validated($request));

        return response()->json($uom, 201);
    }

    // Update (admin)
    public function update(Request $request, $id)
    {
        $uom = Uom::findOrFail($id);
        $uom->update($this->validated($request, $uom->id));

        return response()->json($uom);
    }

    private function validated(Request $request, $ignoreId = null): array
    {
        return $request->validate([
            'uom_name' => ['required', 'string', 'max:255', Rule::unique('uom', 'uom_name')->ignore($ignoreId)],
        ], [
            'uom_name.unique' => 'This UOM already exists. Please enter a unique UOM.',
        ]);
    }
}