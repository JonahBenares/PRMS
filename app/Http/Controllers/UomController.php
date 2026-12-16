<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Uom;

class UomController extends Controller
{
    // Get UOMs: ?all=1 for dropdowns, paginated for the masterfile
    public function index(Request $request)
    {
        $search  = $request->query('search');
        $perPage = (int) $request->query('per_page', 10);

        $query = Uom::query();

        if ($search) {
            $query->where('uom_name', 'like', "%{$search}%");
        }

        if ($request->boolean('all')) {
            return $query->orderBy('uom_name')->get();
        }

        // newest first
        $query->orderBy('id', 'desc');

        return $query->paginate($perPage);
    }

   // Store
    public function store(Request $request)
    {
        $validated = $request->validate([
            'uom_name' => 'required|string|max:255|unique:uom,uom_name',
        ], [
            'uom_name.unique' => 'This UOM already exists. Please enter a unique UOM.',
        ]);

        $uom = Uom::create($validated);

        return response()->json($uom, 201);
    }

    // Update
    public function update(Request $request, $id)
    {
        $uom = Uom::findOrFail($id);

        $validated = $request->validate([
            'uom_name' => 'required|string|max:255|unique:uom,uom_name,' . $id,
        ], [
            'uom_name.unique' => 'This UOM already exists. Please enter a unique UOM.',
        ]);

        $uom->update($validated);

        return response()->json($uom);
    }
}