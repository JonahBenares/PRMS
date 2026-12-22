<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\Models\Enduse;

class EnduseController extends Controller
{
    private const SORTABLE = ['enduse_name'];

    // Get all enduses
    public function index(Request $request)
    {
        $search  = trim((string) $request->query('search', ''));
        $perPage = min(max((int) $request->query('per_page', 10), 1), 100);
        $sortBy  = (string) $request->query('sort_by', '');
        $sortDir = $request->query('sort_dir') === 'desc' ? 'desc' : 'asc';

        $query = Enduse::query();

        if ($search !== '') {
            $query->where('enduse_name', 'like', '%' . addcslashes($search, '%_\\') . '%');
        }

        // only whitelisted columns can be sorted
        if (in_array($sortBy, self::SORTABLE, true)) {
            $query->orderBy($sortBy, $sortDir);
        }
        $query->orderByDesc('id');

        return $query->paginate($perPage);
    }

    // Store new enduse (admin, power user)
    public function store(Request $request)
    {
        $data = $this->validated($request);

        return response()->json(Enduse::create($data), 201);
    }

    // Update enduse (admin)
    public function update(Request $request, $id)
    {
        $enduse = Enduse::findOrFail($id);
        $enduse->update($this->validated($request, $enduse->id));

        return response()->json($enduse);
    }

    // Delete enduse (admin)
    public function destroy($id)
    {
        Enduse::findOrFail($id)->delete();

        return response()->json(['message' => 'Deleted successfully']);
    }

    private function validated(Request $request, $ignoreId = null): array
    {
        return $request->validate([
            'enduse_name' => ['required', 'string', 'max:255', Rule::unique('enduses', 'enduse_name')->ignore($ignoreId)],
        ], [
            'enduse_name.unique' => 'This enduse already exists. Please enter a unique enduse.',
        ]);
    }
}