<?php

namespace App\Http\Controllers;

use App\Models\Department;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class DepartmentController extends Controller
{
    public function index(Request $request)
    {
        $search  = trim((string) $request->query('search', ''));
        $perPage = min(max((int) $request->query('per_page', 10), 1), 100);

        return Department::query()
            ->select('id', 'department_name', 'department_code')
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('department_name', 'like', "%{$search}%")
                      ->orWhere('department_code', 'like', "%{$search}%");
                });
            })
            ->latest('id')
            ->paginate($perPage);
    }

    public function store(Request $request): JsonResponse
    {
        $department = Department::create($this->validated($request));

        return response()->json($department, 201);
    }

    public function update(Request $request, $id): JsonResponse
    {
        $department = Department::findOrFail($id);

        $department->update($this->validated($request, $department->id));

        return response()->json($department);
    }

    public function destroy($id): Response
    {
        $department = Department::findOrFail($id);
        $department->delete();

        return response()->noContent();
    }

    // Shared validation for store and update
    private function validated(Request $request, ?int $id = null): array
    {
        // Trim first so "  HR " and "HR" count as the same value
        $request->merge([
            'department_name' => trim((string) $request->input('department_name')),
            'department_code' => trim((string) $request->input('department_code')),
        ]);

        return $request->validate([
            'department_name' => [
                'required', 'string', 'max:255',
                Rule::unique('departments', 'department_name')->ignore($id),
            ],
            'department_code' => [
                'required', 'string', 'max:10',
                Rule::unique('departments', 'department_code')->ignore($id),
            ],
        ]);
    }
}