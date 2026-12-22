<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Department;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DepartmentController extends Controller
{
    private const SORTABLE = ['company_name', 'location', 'department_name', 'department_code'];

    // Get all departments (all roles)
    public function index(Request $request)
    {
        $search  = trim((string) $request->query('search', ''));
        $perPage = min(max((int) $request->query('per_page', 10), 1), 100);
        $sortBy  = (string) $request->query('sort_by', '');
        $sortDir = $request->query('sort_dir') === 'desc' ? 'desc' : 'asc';

        $query = Department::query()
            ->select('id', 'company_id', 'company_location_id', 'department_name', 'department_code')
            ->with(['company:id,company_name', 'location:id,location'])
            ->when($search !== '', function ($query) use ($search) {
                $like = '%' . addcslashes($search, '%_\\') . '%';

                $query->where(function ($q) use ($like) {
                    $q->where('department_name', 'like', $like)
                      ->orWhere('department_code', 'like', $like)
                      ->orWhereHas('company', fn ($c) => $c->where('company_name', 'like', $like))
                      ->orWhereHas('location', fn ($l) => $l->where('location', 'like', $like));
                });
            });

        // only whitelisted columns can be sorted
        if (in_array($sortBy, self::SORTABLE, true)) {
            $column = match ($sortBy) {
                // related columns are sorted through a subquery
                'company_name' => DB::table('company')
                    ->select('company_name')
                    ->whereColumn('company.id', 'departments.company_id'),
                'location' => DB::table('company_location')
                    ->select('location')
                    ->whereColumn('company_location.id', 'departments.company_location_id'),
                default => $sortBy,
            };

            $query->orderBy($column, $sortDir);
        }
        $query->orderByDesc('id');

        return $query->paginate($perPage);
    }

    // Company and location options for the modal
    public function companies()
    {
        return Company::with('companylocation:id,company_id,location')
            ->orderBy('company_name')
            ->get(['id', 'company_name']);
    }

    // Store new department (admin)
    public function store(Request $request): JsonResponse
    {
        $department = Department::create($this->validated($request));

        return response()->json($department, 201);
    }

    // Update department (admin)
    public function update(Request $request, $id): JsonResponse
    {
        $department = Department::findOrFail($id);

        $department->update($this->validated($request, $department->id));

        return response()->json($department);
    }

    // Delete department (admin)
    public function destroy($id): Response
    {
        Department::findOrFail($id)->delete();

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

        // Name: unique per company + location. Code: unique per company (all locations)
        $sameScope = fn ($q) => $q
            ->where('company_id', $request->input('company_id'))
            ->where('company_location_id', $request->input('company_location_id'));

        return $request->validate([
            'company_id' => ['required', 'integer', Rule::exists('company', 'id')],
            'company_location_id' => [
                'required', 'integer',
                Rule::exists('company_location', 'id')->where('company_id', $request->input('company_id')),
            ],
            'department_name' => [
                'required', 'string', 'max:255',
                Rule::unique('departments', 'department_name')->where($sameScope)->ignore($id),
            ],
            'department_code' => [
                'required', 'string', 'max:10',
                Rule::unique('departments', 'department_code')
                    ->where('company_id', $request->input('company_id'))
                    ->ignore($id),
            ],
        ], [
            'company_id.required' => 'Company is required.',
            'company_location_id.required' => 'Location is required.',
            'department_name.unique' => 'This department name already exists in this location.',
            'department_code.unique' => 'This department code already exists in this company.',
        ]);
    }
}