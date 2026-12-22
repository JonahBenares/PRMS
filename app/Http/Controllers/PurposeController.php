<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\Models\Purpose;

class PurposeController extends Controller
{
    // Get all purposes (all roles)
    public function index(Request $request)
    {
        $search  = trim((string) $request->query('search', ''));
        $perPage = min(max((int) $request->query('per_page', 10), 1), 100);
        $sortBy  = (string) $request->query('sort_by', '');
        $sortDir = $request->query('sort_dir') === 'desc' ? 'desc' : 'asc';

        $query = Purpose::query();

        if ($search !== '') {
            $query->where('purpose_name', 'like', '%' . addcslashes($search, '%_\\') . '%');
        }

        // only whitelisted columns can be sorted
        if (in_array($sortBy, ['purpose_name'], true)) {
            $query->orderBy($sortBy, $sortDir);
        }

        return $query->orderByDesc('id')->paginate($perPage);
    }

    // Store new purpose (admin, power user)
    public function store(Request $request)
    {
        $purpose = Purpose::create($this->validated($request));

        return response()->json($purpose, 201);
    }

    // Update purpose (admin)
    public function update(Request $request, $id)
    {
        $purpose = Purpose::findOrFail($id);
        $purpose->update($this->validated($request, $purpose->id));

        return response()->json($purpose);
    }

    // Delete purpose (admin)
    public function destroy($id)
    {
        Purpose::findOrFail($id)->delete();

        return response()->json(['message' => 'Deleted successfully']);
    }

    private function validated(Request $request, $ignoreId = null): array
    {
        return $request->validate([
            'purpose_name' => ['required', 'string', 'max:255', Rule::unique('purposes', 'purpose_name')->ignore($ignoreId)],
        ], [
            'purpose_name.unique' => 'This purpose already exists. Please enter a unique purpose.',
        ]);
    }
}