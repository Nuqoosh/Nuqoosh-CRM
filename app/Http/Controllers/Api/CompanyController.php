<?php

namespace App\Http\Controllers\Api;

use App\Models\Company;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CompanyController extends ApiController
{
    public function __construct(private readonly ActivityLogger $activities) {}

    public function index(Request $request)
    {
        $companies = $request->user()->companies()
            ->where('companies.is_active', true)
            ->orderBy('companies.name')
            ->get();

        return $this->success([
            'companies' => $companies,
            'active_company_id' => $request->user()->active_company_id,
        ], 'Companies retrieved successfully.');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:companies,name'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:1000'],
            'country' => ['nullable', 'string', 'max:100'],
            'tax_number' => ['nullable', 'string', 'max:100'],
            'website' => ['nullable', 'url', 'max:255'],
            'currency' => ['nullable', 'string', 'size:3'],
            'timezone' => ['nullable', 'timezone'],
            'document_prefix' => ['nullable', 'alpha_dash', 'max:12'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:3072'],
        ]);

        $user = $request->user();
        $company = DB::transaction(function () use ($request, $validated, $user) {
            $data = collect($validated)->except('logo')->all();
            if ($request->hasFile('logo')) {
                $data['logo_path'] = $request->file('logo')->store('company-logos', 'public');
            }

            $company = Company::create($data);
            $user->companies()->attach($company->id, ['role' => 'admin']);
            if (!$user->active_company_id) {
                $user->forceFill(['active_company_id' => $company->id])->save();
            }
            return $company;
        });

        $this->activities->log($request, 'company.created', "Created company {$company->name}.", $company, [], $company->toArray(), $company->id);

        return $this->success([
            'company' => $company,
            'active_company_id' => $user->fresh()->active_company_id,
        ], 'Company created successfully.', 201);
    }

    public function show(Request $request, Company $company)
    {
        if (!$request->user()->belongsToCompany($company->id)) {
            return $this->failure('Company not found or access denied.', 404);
        }

        return $this->success([
            'company' => $company,
            'user_role' => $request->user()->getCompanyRole($company->id),
        ], 'Company retrieved successfully.');
    }

    public function update(Request $request, Company $company)
    {
        if (!$request->user()->belongsToCompany($company->id)) {
            return $this->failure('Company not found or access denied.', 404);
        }

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255', Rule::unique('companies', 'name')->ignore($company->id)],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:1000'],
            'country' => ['nullable', 'string', 'max:100'],
            'tax_number' => ['nullable', 'string', 'max:100'],
            'website' => ['nullable', 'url', 'max:255'],
            'currency' => ['nullable', 'string', 'size:3'],
            'timezone' => ['nullable', 'timezone'],
            'document_prefix' => ['nullable', 'alpha_dash', 'max:12'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:3072'],
        ]);

        $old = $company->toArray();
        $data = collect($validated)->except('logo')->all();
        if ($request->hasFile('logo')) {
            $data['logo_path'] = $request->file('logo')->store('company-logos', 'public');
        }
        $company->update($data);
        $this->activities->log($request, 'company.updated', "Updated company {$company->name}.", $company, $old, $company->fresh()->toArray(), $company->id);

        return $this->success($company->fresh(), 'Company settings updated successfully.');
    }

    public function select(Request $request)
    {
        $validated = $request->validate([
            'company_id' => ['required', 'integer', Rule::exists('companies', 'id')->where('is_active', true)],
        ]);

        $user = $request->user();
        $companyId = (int) $validated['company_id'];
        if (!$user->belongsToCompany($companyId)) {
            return $this->failure('You do not have access to this company.', 403);
        }

        $user->forceFill(['active_company_id' => $companyId])->save();
        $company = Company::findOrFail($companyId);
        $this->activities->log($request, 'company.switched', "Switched active company to {$company->name}.", $company, [], [], $companyId);

        return $this->success([
            'active_company_id' => $companyId,
            'company' => $company,
        ], 'Company selected successfully.');
    }

    public function deactivate(Request $request, Company $company)
    {
        if ($request->user()->active_company_id === $company->id) {
            return $this->failure('Switch to another company before deactivating this company.', 422);
        }

        $company->update(['is_active' => false]);
        $this->activities->log($request, 'company.deactivated', "Deactivated company {$company->name}.", $company, ['is_active' => true], ['is_active' => false], $company->id);

        return $this->success(null, 'Company deactivated successfully.');
    }
}
