<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Employees;
use App\Models\Signatory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SignatoryController extends Controller
{
    // Role of the logged-in user (lowercase) - the same user /api/user returns
    private function role(Request $request): string
    {
        return strtolower(trim($request->user()?->role ?? ''));
    }

    private function isAdmin(Request $request): bool
    {
        return $this->role($request) === 'admin';
    }

    private function isSuperUser(Request $request): bool
    {
        return $this->role($request) === 'super user';
    }

    // Super User can only ADD employees to an existing signatory:
    // name, order, default employee must stay the same and no employee may be removed
    private function checkSuperUserUpdate(Request $request, Signatory $signatory)
    {
        $signatory->load('employees:employees.id');

        $currentIds     = $signatory->employees->pluck('id')->map(fn ($i) => (int) $i)->all();
        $currentDefault = $signatory->employees->first(fn ($e) => (int) $e->pivot->default === 1)?->id;
        $incomingIds    = collect($request->input('employee_ids', []))->map(fn ($i) => (int) $i)->all();

        if (trim((string) $request->signatory_name) !== $signatory->signatory_name
            || (int) $request->order_no !== (int) $signatory->order_no) {
            abort(403, 'You are not allowed to change the signatory name or order.');
        }

        if (array_diff($currentIds, $incomingIds)) {
            abort(403, 'You are not allowed to remove employees.');
        }

        if ((int) $request->default_employee_id !== (int) $currentDefault) {
            abort(403, 'You are not allowed to change the default employee.');
        }
    }

    // [employee_id => ['default' => 1|0]] for sync()
    private function employeeData(Request $request): array
    {
        $data = [];

        foreach ($request->employee_ids as $employeeId) {
            $data[$employeeId] = [
                'default' => (int) $employeeId === (int) $request->default_employee_id ? 1 : 0,
            ];
        }

        return $data;
    }

    // Name is unique per location, at least one employee, default must be one of the assigned
    private function validateForm(Request $request, $locationId, $ignoreId = null)
    {
        $request->validate([
            'signatory_name' => [
                'required', 'string', 'max:100',
                Rule::unique('signatories_head', 'signatory_name')
                    ->where('company_location_id', $locationId)
                    ->ignore($ignoreId),
            ],
            'order_no'            => 'required|integer|min:1',
            'employee_ids'        => 'required|array|min:1',
            'employee_ids.*'      => 'integer|distinct|exists:employees,id',
            'default_employee_id' => ['required', 'integer', Rule::in($request->input('employee_ids', []))],
        ], [
            'signatory_name.unique'       => 'This signatory name already exists.',
            'employee_ids.required'       => 'Assign at least one employee.',
            'employee_ids.min'            => 'Assign at least one employee.',
            'default_employee_id.required'=> 'Select a default employee.',
            'default_employee_id.in'      => 'The default employee must be one of the assigned employees.',
        ]);
    }

    // Order must not be used already and must not skip a number (e.g. 5 while 4 is missing)
    private function checkOrder($locationId, $orderNo, $ignoreId = null)
    {
        $orderNo = (int) $orderNo;

        $others = Signatory::where('company_location_id', $locationId)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->get(['signatory_name', 'order_no']);

        $clash = $others->firstWhere('order_no', $orderNo);

        if ($clash) {
            throw ValidationException::withMessages([
                'order_no' => "Order {$orderNo} is already used by \"{$clash->signatory_name}\".",
            ]);
        }

        $used    = $others->pluck('order_no')->push($orderNo)->unique();
        $missing = collect(range(1, $used->max()))->diff($used)->values();

        if ($missing->isNotEmpty()) {
            $list = $missing->implode(', ');
            $verb = $missing->count() > 1 ? 'are' : 'is';

            throw ValidationException::withMessages([
                'order_no' => "Order {$list} {$verb} missing. Use order {$missing->first()} first, or fill the gap before using {$orderNo}.",
            ]);
        }
    }

    // Close the gaps (1..n) after a delete
    private function renumber($locationId)
    {
        Signatory::where('company_location_id', $locationId)
            ->orderBy('order_no')
            ->orderBy('id')
            ->get(['id'])
            ->each(fn ($s, $i) => Signatory::where('id', $s->id)->update(['order_no' => $i + 1]));
    }

    // Companies with their locations (dropdown)
    public function all_company()
    {
        $company = Company::with('companylocation')->orderBy('company_name', 'ASC')->get();

        return response()->json([
            'company' => $company
        ], 200);
    }

    // Employees (dropdown)
    public function all_employee()
    {
        $employee = Employees::orderBy('employee_name', 'ASC')->get(['id', 'employee_name']);

        return response()->json([
            'employee' => $employee
        ], 200);
    }

    // Get all signatories of one company location, sorted by order
    public function index(Request $request)
    {
        return Signatory::with('employees:employees.id,employees.employee_name')
            ->where('company_location_id', $request->input('company_location_id'))
            ->orderBy('order_no', 'ASC')
            ->get();
    }

    public function store(Request $request)
    {
        if (!$this->isAdmin($request)) {
            abort(403, 'Only an Admin can add a signatory.');
        }

        $request->validate([
            'company_id'          => 'required|integer|exists:company,id',
            'company_location_id' => [
                'required', 'integer',
                Rule::exists('company_location', 'id')->where('company_id', $request->company_id),
            ],
        ]);

        $this->validateForm($request, $request->company_location_id);
        $this->checkOrder($request->company_location_id, $request->order_no);

        $data = $request->only('company_id', 'company_location_id', 'signatory_name', 'order_no');
        $data['signatory_name'] = trim($data['signatory_name']);

        $signatory = DB::transaction(function () use ($data, $request) {
            $signatory = Signatory::create($data);
            $signatory->employees()->sync($this->employeeData($request));

            return $signatory;
        });

        return response()->json($signatory->load('employees:employees.id,employees.employee_name'));
    }

    public function update(Request $request, $id)
    {
        $signatory = Signatory::findOrFail($id);

        if ($this->isSuperUser($request)) {
            $this->checkSuperUserUpdate($request, $signatory);
        } elseif (!$this->isAdmin($request)) {
            abort(403, 'You are not allowed to edit signatories.');
        }

        $this->validateForm($request, $signatory->company_location_id, $signatory->id);
        $this->checkOrder($signatory->company_location_id, $request->order_no, $signatory->id);

        $data = $request->only('signatory_name', 'order_no');
        $data['signatory_name'] = trim($data['signatory_name']);

        DB::transaction(function () use ($signatory, $data, $request) {
            $signatory->update($data);
            $signatory->employees()->sync($this->employeeData($request));
        });

        return response()->json($signatory->load('employees:employees.id,employees.employee_name'));
    }

    public function destroy(Request $request, $id)
    {
        if (!$this->isAdmin($request)) {
            abort(403, 'Only an Admin can delete a signatory.');
        }

        $signatory = Signatory::findOrFail($id);
        $locationId = $signatory->company_location_id;

        DB::transaction(function () use ($signatory, $locationId) {
            $signatory->employees()->detach(); // no foreign keys, so remove the child rows here
            $signatory->delete();
            $this->renumber($locationId);
        });

        return response()->json(['message' => 'Signatory deleted successfully.']);
    }

    // Drag & drop / "Fix order": ids = signatory ids in the new order, top to bottom
    public function reorder(Request $request)
    {
        if (!$this->isAdmin($request)) {
            abort(403, 'Only an Admin can change the order.');
        }

        $request->validate([
            'company_location_id' => 'required|integer|exists:company_location,id',
            'ids'                 => 'required|array|min:1',
            'ids.*'               => 'integer|distinct',
        ]);

        $existing = Signatory::where('company_location_id', $request->company_location_id)
            ->pluck('id')->map(fn ($i) => (int) $i)->sort()->values()->all();

        $incoming = collect($request->ids)->map(fn ($i) => (int) $i)->sort()->values()->all();

        if ($existing !== $incoming) {
            throw ValidationException::withMessages([
                'ids' => 'The list is out of date. Please refresh and try again.',
            ]);
        }

        DB::transaction(function () use ($request) {
            foreach ($request->ids as $index => $id) {
                Signatory::where('id', $id)->update(['order_no' => $index + 1]);
            }
        });

        return $this->index($request);
    }
}