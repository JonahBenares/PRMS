<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Employees;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class EmployeeController extends Controller
{
    // True when the request carries credential fields
    private function hasCredentials(Request $request): bool
    {
        return $request->hasAny(['username', 'email', 'password', 'role']);
    }

    public function all_department()
    {
        $department = Department::orderBy('department_name', 'ASC')->get()->unique('department_name');
        return response()->json([
            'department' => $department
        ], 200);
    }

    // Get all employees
    public function index(Request $request)
    {
        $search  = $request->query('search');
        $perPage = (int) $request->query('per_page', 10);

        $query = Employees::query();

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('employee_name', 'like', "%{$search}%")
                  ->orWhere('position', 'like', "%{$search}%")
                  ->orWhere('department_name', 'like', "%{$search}%");
            });
        }

        return $query->paginate($perPage);
    }

    public function store(Request $request)
    {
        $data = $request->only('employee_name', 'position', 'department_id', 'department_name', 'department_code');

        if ($this->hasCredentials($request)) {
            $data['username'] = trim($request->username);
            $data['email']    = trim($request->email);
            $data['role']     = $request->role;

            if ($request->filled('password')) {
                $data['password'] = Hash::make($request->password);
            }
        }

        $employee = Employees::create($data);

        return response()->json($employee);
    }

    public function update(Request $request, $id)
    {
        $employee = Employees::findOrFail($id);

        $data = $request->only('employee_name', 'position', 'department_id', 'department_name', 'department_code');

        if ($this->hasCredentials($request)) {
            $data['username'] = trim($request->username);
            $data['email']    = trim($request->email);
            $data['role']     = $request->role;

            // blank password = keep the current one
            if ($request->filled('password')) {
                $data['password'] = Hash::make($request->password);
            }
        }

        $employee->update($data);

        return response()->json($employee);
    }

    public function resetPassword(Request $request, Employees $employee)
    {
        $request->validate([
            'password' => 'required|string|min:8',
        ]);

        $employee->update([
            'password' => Hash::make($request->password),
        ]);

        return response()->json(['message' => 'Password reset successfully.']);
    }
}