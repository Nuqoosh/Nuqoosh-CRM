<?php

namespace App\Http\Controllers\Api;

use App\Models\Client;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ClientController extends ApiController
{
    public function __construct(private readonly ActivityLogger $activities) {}

    public function index(Request $request)
    {
        $companyId = (int) $request->user()->active_company_id;
        $perPage = min(max((int) $request->integer('per_page', 15), 5), 100);

        $query = Client::query()
            ->forCompany($companyId)
            ->withCount('documents')
            ->search($request->string('search')->trim()->toString())
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->boolean('archived'), fn ($q) => $q->onlyTrashed())
            ->latest();

        return $this->paginated($query->paginate($perPage), 'Clients retrieved successfully.');
    }

    public function store(Request $request)
    {
        $companyId = (int) $request->user()->active_company_id;
        $validated = $this->validateClient($request, $companyId);

        $client = Client::create([
            ...$validated,
            'company_id' => $companyId,
            'created_by' => $request->user()->id,
            'is_active' => ($validated['status'] ?? 'active') === 'active',
        ]);

        $this->activities->log($request, 'client.created', "Created client {$client->name}.", $client, [], $client->toArray());
        return $this->success($client, 'Client created successfully.', 201);
    }

    public function show(Request $request, int $id)
    {
        $client = Client::withTrashed()
            ->forCompany((int) $request->user()->active_company_id)
            ->with(['documents' => fn ($q) => $q->latest()->limit(20)])
            ->find($id);

        if (!$client) {
            return $this->failure('Client not found.', 404);
        }

        return $this->success($client, 'Client retrieved successfully.');
    }

    public function update(Request $request, int $id)
    {
        $companyId = (int) $request->user()->active_company_id;
        $client = Client::forCompany($companyId)->find($id);
        if (!$client) {
            return $this->failure('Client not found.', 404);
        }

        $validated = $this->validateClient($request, $companyId, $client->id, true);
        $old = $client->toArray();
        if (array_key_exists('status', $validated)) {
            $validated['is_active'] = $validated['status'] === 'active';
        }
        $client->update($validated);
        $this->activities->log($request, 'client.updated', "Updated client {$client->name}.", $client, $old, $client->fresh()->toArray());

        return $this->success($client->fresh(), 'Client updated successfully.');
    }

    public function destroy(Request $request, int $id)
    {
        $client = Client::forCompany((int) $request->user()->active_company_id)->find($id);
        if (!$client) {
            return $this->failure('Client not found.', 404);
        }

        $client->update(['status' => 'archived', 'is_active' => false]);
        $client->delete();
        $this->activities->log($request, 'client.archived', "Archived client {$client->name}.", $client);

        return $this->success(null, 'Client archived successfully.');
    }

    public function restore(Request $request, int $id)
    {
        $client = Client::onlyTrashed()
            ->forCompany((int) $request->user()->active_company_id)
            ->find($id);

        if (!$client) {
            return $this->failure('Archived client not found.', 404);
        }

        $client->restore();
        $client->update(['status' => 'active', 'is_active' => true]);
        $this->activities->log($request, 'client.restored', "Restored client {$client->name}.", $client);

        return $this->success($client->fresh(), 'Client restored successfully.');
    }

    private function validateClient(Request $request, int $companyId, ?int $ignoreId = null, bool $partial = false): array
    {
        $required = $partial ? 'sometimes|required' : 'required';
        return $request->validate([
            'name' => [$required, 'string', 'max:255'],
            'email' => [
                'nullable', 'email', 'max:255',
                Rule::unique('clients', 'email')->where('company_id', $companyId)->ignore($ignoreId),
            ],
            'phone' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:1000'],
            'tax_number' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'status' => ['nullable', Rule::in(['active', 'inactive', 'lead'])],
            'source' => ['nullable', 'string', 'max:100'],
            'tags' => ['nullable', 'array', 'max:20'],
            'tags.*' => ['string', 'max:50'],
        ]);
    }
}
