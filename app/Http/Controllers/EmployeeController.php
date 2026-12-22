<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Employees;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class EmployeeController extends Controller
{
    private const SORTABLE = ['employee_name', 'position', 'department_name'];

    private function isAdmin(Request $request): bool
    {
        return strtolower(trim($request->user()?->role ?? '')) === 'admin';
    }

    // True when the request carries credential fields
    private function hasCredentials(Request $request): bool
    {
        return $request->hasAny(['username', 'email', 'password', 'role']);
    }

    // Departments with company and location (same names can exist in different companies)
    public function all_department()
    {
        $department = Department::with(['company:id,company_name', 'location:id,location'])
            ->orderBy('department_name')
            ->get(['id', 'company_id', 'company_location_id', 'department_name', 'department_code']);

        return response()->json([
            'department' => $department
        ], 200);
    }

    // Get all employees (all roles)
    public function index(Request $request)
    {
        $search  = trim((string) $request->query('search', ''));
        $perPage = min(max((int) $request->query('per_page', 10), 1), 100);
        $sortBy  = (string) $request->query('sort_by', '');
        $sortDir = $request->query('sort_dir') === 'desc' ? 'desc' : 'asc';
        $isAdmin = $this->isAdmin($request);

        $query = Employees::query();

        if ($search !== '') {
            $like = '%' . addcslashes($search, '%_\\') . '%';

            $query->where(function ($q) use ($like) {
                $q->where('employee_name', 'like', $like)
                  ->orWhere('position', 'like', $like)
                  ->orWhere('department_name', 'like', $like);
            });
        }

        // only admins see the Access column, so only they can sort by role
        $sortable = $isAdmin ? [...self::SORTABLE, 'role'] : self::SORTABLE;

        if (in_array($sortBy, $sortable, true)) {
            $query->orderBy($sortBy, $sortDir);
        }

        $employees = $query->orderByDesc('id')->paginate($perPage);

        // never send passwords; login details are for admins only
        $employees->getCollection()->makeHidden(
            $isAdmin ? ['password', 'remember_token'] : ['password', 'remember_token', 'username', 'email', 'role']
        );

        return $employees;
    }

    public function store(Request $request)
    {
        abort_unless($this->isAdmin($request), 403, 'Only an Admin can add an employee.');

        $employee = Employees::create($this->validated($request));

        return response()->json($employee->makeHidden(['password', 'remember_token']), 201);
    }

    public function update(Request $request, $id)
    {
        abort_unless($this->isAdmin($request), 403, 'Only an Admin can edit an employee.');

        $employee = Employees::findOrFail($id);
        $employee->update($this->validated($request, $employee));

        return response()->json($employee->makeHidden(['password', 'remember_token']));
    }

    public function resetPassword(Request $request, Employees $employee)
    {
        abort_unless($this->isAdmin($request), 403, 'Only an Admin can reset a password.');

        $request->validate([
            'password' => 'required|string|min:8',
        ]);

        $employee->update([
            'password' => Hash::make($request->password),
        ]);

        return response()->json(['message' => 'Password reset successfully.']);
    }

    // Shared validation for store and update
    private function validated(Request $request, ?Employees $employee = null): array
    {
        $unique = fn ($column) => Rule::unique(Employees::class, $column)->ignore($employee?->id);

        $rules = [
            'employee_name' => ['required', 'string', 'max:255', $unique('employee_name')],
            'position'      => ['required', 'string', 'max:255'],
            'department_id' => ['required', 'integer', Rule::exists(Department::class, 'id')],
        ];

        if ($this->hasCredentials($request)) {
            $rules += [
                'username' => ['required', 'string', 'max:255', $unique('username')],
                'email'    => ['nullable', 'email', 'max:255', $unique('email')],
                'role'     => ['required', Rule::in(['Admin', 'Power User', 'User'])],
                // blank password = keep the current one (only if a login already exists)
                'password' => [Rule::requiredIf(!$employee?->username), 'nullable', 'string', 'min:8'],
            ];
        }

        $data = $request->validate($rules);

        // take the name and code from the department itself
        $department = Department::findOrFail($data['department_id']);
        $data['department_name'] = $department->department_name;
        $data['department_code'] = $department->department_code;

        if (!empty($data['password'])) {
            $data['password'] = Hash::make($data['password']);
        } else {
            unset($data['password']);
        }

        return $data;
    }
}