<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\Models\Qualifier;

class QualifierController extends Controller
{
    private const SORTABLE = ['qualifier_name'];

    // Get all qualifiers (all roles)
    public function index(Request $request)
    {
        $search  = trim((string) $request->query('search', ''));
        $perPage = min(max((int) $request->query('per_page', 10), 1), 100);
        $sortBy  = (string) $request->query('sort_by', '');
        $sortDir = $request->query('sort_dir') === 'desc' ? 'desc' : 'asc';

        $query = Qualifier::query();

        if ($search !== '') {
            $query->where('qualifier_name', 'like', '%' . addcslashes($search, '%_\\') . '%');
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
        $qualifier = Qualifier::create($this->validated($request));

        return response()->json($qualifier, 201);
    }

    // Update (admin)
    public function update(Request $request, $id)
    {
        $qualifier = Qualifier::findOrFail($id);
        $qualifier->update($this->validated($request, $qualifier->id));

        return response()->json($qualifier);
    }

    // Delete (admin)
    public function destroy($id)
    {
        Qualifier::findOrFail($id)->delete();

        return response()->json(['message' => 'Qualifier deleted']);
    }

    private function validated(Request $request, $ignoreId = null): array
    {
        return $request->validate([
            'qualifier_name' => ['required', 'string', 'max:255', Rule::unique('qualifiers', 'qualifier_name')->ignore($ignoreId)],
        ], [
            'qualifier_name.unique' => 'This qualifier already exists. Please enter a unique qualifier.',
        ]);
    }
}