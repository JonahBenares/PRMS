<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\CompanyLocation;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class CompanyController extends Controller
{
    private const SORTABLE = ['company_name', 'company_code'];

    // Server-side pagination + search + sorting (all roles can view)
    public function index(Request $request)
    {
        $search  = trim((string) $request->query('search', ''));
        $perPage = min(max((int) $request->query('per_page', 10), 1), 100);
        $sortBy  = (string) $request->query('sort_by', '');
        $sortDir = $request->query('sort_dir') === 'desc' ? 'desc' : 'asc';

        $query = Company::with('companylocation');

        if ($search !== '') {
            $like = '%' . addcslashes($search, '%_\\') . '%';

            $query->where(function ($q) use ($like) {
                $q->where('company_name', 'like', $like)
                    ->orWhere('company_code', 'like', $like)
                    ->orWhereHas('companylocation', function ($lq) use ($like) {
                        $lq->where(function ($w) use ($like) {
                            $w->where('location', 'like', $like)
                                ->orWhere('location_code', 'like', $like);
                        });
                    });
            });
        }

        // only whitelisted columns can be sorted
        if (in_array($sortBy, self::SORTABLE, true)) {
            $query->orderBy($sortBy, $sortDir);
        }
        $query->orderByDesc('id');

        return $query->paginate($perPage);
    }

    // Create Company (admin)
    public function store_company(Request $request)
    {
        $data = $request->validate([
            'company_name' => 'required|string|unique:company,company_name',
            'company_code' => 'required|string|unique:company,company_code',
            'company_logo' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
        ], $this->companyMessages());

        if ($request->hasFile('company_logo')) {
            $data['company_logo'] = $this->storeLogo($request->file('company_logo'), $data['company_code']);
        }

        return Company::create($data);
    }

    // Update Company (admin)
    public function update_company(Request $request, $id)
    {
        $company = Company::findOrFail($id);

        $data = $request->validate([
            // ignore() skips this company's own row in the unique check
            'company_name' => ['required', 'string', Rule::unique('company', 'company_name')->ignore($company->id)],
            'company_code' => ['required', 'string', Rule::unique('company', 'company_code')->ignore($company->id)],
            'company_logo' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
            'default_location_ids'   => 'nullable|array',
            'default_location_ids.*' => 'integer',
        ], $this->companyMessages());

        unset($data['company_logo'], $data['default_location_ids']);

        $oldLogo = $company->company_logo;

        if ($request->hasFile('company_logo')) {
            // New logo: companycode_date updated
            $data['company_logo'] = $this->storeLogo($request->file('company_logo'), $data['company_code']);

            if ($oldLogo && $oldLogo !== $data['company_logo']) {
                Storage::disk('public')->delete('logos/' . $oldLogo);
            }
        } elseif (
            $oldLogo
            && $company->company_code !== $data['company_code']
            && Storage::disk('public')->exists('logos/' . $oldLogo)
        ) {
            // Code changed only: rename the existing logo to match
            $newName = $this->logoName($data['company_code'], pathinfo($oldLogo, PATHINFO_EXTENSION));
            Storage::disk('public')->move('logos/' . $oldLogo, 'logos/' . $newName);
            $data['company_logo'] = $newName;
        }

        $company->update($data);

        // The flag lets "uncheck all" work, since an empty array is not sent
        if ($request->boolean('sync_defaults')) {
            $company->companylocation()->update(['is_default' => 0]);
            $company->companylocation()
                ->whereIn('id', $request->input('default_location_ids', []))
                ->update(['is_default' => 1]);
        }

        return response()->json([
            'success' => true,
            'company' => $company->load('companylocation'),
        ]);
    }

    // Create Location (admin)
    public function storeLocation(Request $request)
    {
        $data = $request->validate([
            'company_id' => 'required|integer|exists:company,id',
            'location'   => 'required|string',
            'location_code' => ['required', 'string', Rule::unique('company_location', 'location_code')
                ->where('company_id', $request->input('company_id'))],
            'address'    => 'required|string',
            'telephone'  => 'nullable|string',
            'telefax'    => 'nullable|string',
            'is_default' => 'sometimes|boolean',
        ]);

        return CompanyLocation::create($data);
    }

    // Update Location (admin)
    public function updateLocation(Request $request, $id)
    {
        $location = CompanyLocation::findOrFail($id);

        $data = $request->validate([
            'location'   => 'required|string',
            'location_code' => ['required', 'string', Rule::unique('company_location', 'location_code')
                ->where('company_id', $location->company_id)->ignore($location->id)],
            'address'    => 'required|string',
            'telephone'  => 'nullable|string',
            'telefax'    => 'nullable|string',
            'is_default' => 'sometimes|boolean',
        ]);

        $location->update($data);

        return $location;
    }

    // companycode_YYYYMMDD_HHMMSS.ext
    private function logoName(string $code, string $extension): string
    {
        $code = preg_replace('/[^a-z0-9_-]+/', '-', strtolower($code));

        return $code . '_' . now()->format('Ymd_His') . '.' . strtolower($extension);
    }

    private function storeLogo(UploadedFile $file, string $code): string
    {
        $filename = $this->logoName($code, $file->getClientOriginalExtension());
        $file->storeAs('logos', $filename, 'public');

        return $filename;
    }

    private function companyMessages(): array
    {
        return [
            'company_name.unique' => 'This company name already exists. Please enter a unique name.',
            'company_code.unique' => 'This company code already exists. Please enter a unique code.',
        ];
    }
}