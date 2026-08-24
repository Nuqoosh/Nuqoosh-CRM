<?php

namespace App\Http\Controllers\Api;

use App\Models\Client;
use App\Models\Company;
use App\Models\Document;
use App\Models\DocumentTemplate;
use App\Services\ActivityLogger;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class DocumentController extends ApiController
{
    public function __construct(private readonly ActivityLogger $activities) {}

    public function index(Request $request)
    {
        $companyId = (int) $request->user()->active_company_id;
        $perPage = min(max((int) $request->integer('per_page', 15), 5), 100);

        $query = Document::query()
            ->forCompany($companyId)
            ->with(['client:id,name,email', 'template:id,name,category,sub_category', 'creator:id,name', 'approver:id,name'])
            ->when(!$request->user()->can('documents.view.company'), fn ($q) => $q->where('created_by', $request->user()->id))
            ->when(!$request->user()->can('contracts.view'), function ($q) {
                $q->where(function ($doc) {
                    $doc->whereNull('document_type')->orWhere('document_type', '!=', 'contract');
                })->whereDoesntHave('template', function ($template) {
                    $template->whereRaw("LOWER(COALESCE(category,'')) LIKE '%contract%'")
                        ->orWhereRaw("LOWER(COALESCE(category,'')) IN ('nda','mnda')")
                        ->orWhereRaw("LOWER(COALESCE(type,'')) LIKE '%contract%'");
                });
            })
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('client_id'), fn ($q) => $q->where('client_id', $request->integer('client_id')))
            ->when($request->filled('search'), function ($q) use ($request) {
                $search = $request->string('search')->trim()->toString();
                $q->where(function ($inner) use ($search) {
                    $inner->where('contract_number', 'like', "%{$search}%")
                        ->orWhereHas('client', fn ($client) => $client->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('template', fn ($template) => $template->where('name', 'like', "%{$search}%"));
                });
            })
            ->when($request->boolean('archived'), fn ($q) => $q->onlyTrashed())
            ->latest();

        return $this->paginated($query->paginate($perPage), 'Documents retrieved successfully.');
    }

    public function show(Request $request, int $id)
    {
        $document = $this->findVisibleDocument($request, $id, true);
        return $document
            ? $this->success($document->load(['client', 'template', 'creator', 'approver']), 'Document retrieved successfully.')
            : $this->failure('Document not found.', 404);
    }

    public function generate(Request $request)
    {
        $validated = $request->validate([
            'client_id' => ['required', 'integer', 'exists:clients,id'],
            'template_id' => ['required', 'integer', 'exists:document_templates,id'],
            'amount' => ['required', 'numeric', 'min:0', 'max:9999999999.99'],
            'price' => ['nullable', 'string', 'max:100'],
            'client_address' => ['nullable', 'string', 'max:1000'],
            'contract_date' => ['nullable', 'date'],
            'delivery_date' => ['nullable', 'date', 'after_or_equal:contract_date'],
            'language' => ['nullable', Rule::in(['en', 'ar'])],
            'document_type' => ['nullable', Rule::in(['document', 'contract'])],
            'title' => ['nullable', 'string', 'max:255'],
            'effective_from' => ['nullable', 'date'],
            'effective_until' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'preview' => ['nullable', 'boolean'],
        ]);

        $companyId = (int) $request->user()->active_company_id;
        $company = Company::findOrFail($companyId);
        $client = Client::forCompany($companyId)->find($validated['client_id']);
        $template = DocumentTemplate::forCompany($companyId)->published()->find($validated['template_id']);
        if (!$client || !$template) {
            return $this->failure('The selected client or published template is not available in the active company.', 422);
        }

        $isContract = ($validated['document_type'] ?? null) === 'contract' || $this->isContractTemplate($template);
        if ($isContract && !$request->user()->can('contracts.create')) {
            return $this->failure('You are not authorized to create contracts.', 403);
        }

        if ($request->boolean('preview')) {
            $contractNumber = $this->nextContractNumber($company, $template);
            return $this->success([
                'contract_number' => $contractNumber,
                'content' => $this->renderDocumentContent($request, $validated, $company, $client, $template, $contractNumber),
            ], 'Document preview generated successfully.');
        }

        // Lock one company row while allocating the sequence. This prevents two
        // simultaneous requests from receiving the same contract number.
        $document = DB::transaction(function () use ($request, $validated, $companyId, $client, $template, $isContract) {
            $lockedCompany = Company::whereKey($companyId)->lockForUpdate()->firstOrFail();
            $contractNumber = $this->nextContractNumber($lockedCompany, $template);
            $content = $this->renderDocumentContent($request, $validated, $lockedCompany, $client, $template, $contractNumber);

            $document = Document::create([
                'company_id' => $lockedCompany->id,
                'client_id' => $client->id,
                'document_template_id' => $template->id,
                'content' => $content,
                'contract_number' => $contractNumber,
                'amount' => $validated['amount'],
                'created_by' => $request->user()->id,
                'status' => Document::STATUS_GENERATED,
                'document_type' => $isContract ? 'contract' : 'document',
                'title' => $validated['title'] ?? $template->name,
                'effective_from' => $validated['effective_from'] ?? ($validated['contract_date'] ?? null),
                'effective_until' => $validated['effective_until'] ?? ($validated['delivery_date'] ?? null),
            ]);

            $pdf = Pdf::loadView('pdf.document', [
                'client' => $client,
                'company' => $lockedCompany,
                'logo' => $this->resolveLogo($lockedCompany),
                'contractNumber' => $contractNumber,
                'clientAddress' => $validated['client_address'] ?? $client->address ?? '',
                'contractDate' => $validated['contract_date'] ?? now($lockedCompany->timezone)->toDateString(),
                'deliveryDate' => $validated['delivery_date'] ?? '',
                'amount' => $validated['amount'],
                'content' => $content,
                'documentTitle' => $template->name,
                'language' => $validated['language'] ?? 'en',
            ])->setPaper('A4', 'portrait');

            $path = 'documents/' . $lockedCompany->id . '/' . now($lockedCompany->timezone)->format('Y') . '/' . $contractNumber . '.pdf';
            Storage::disk('public')->put($path, $pdf->output());
            $document->update(['pdf_path' => $path]);

            return $document;
        }, 3);

        $this->activities->log($request, 'document.generated', "Generated document {$document->contract_number}.", $document, [], $document->toArray());

        return $this->success($document->load(['client', 'template', 'creator']), 'Document generated successfully.', 201);
    }

    public function download(Request $request, int $id)
    {
        $document = $this->findVisibleDocument($request, $id);
        if (!$document || !$document->pdf_path || !Storage::disk('public')->exists($document->pdf_path)) {
            return $this->failure('Document file not found.', 404);
        }

        $this->activities->log($request, 'document.downloaded', "Downloaded document {$document->contract_number}.", $document);
        return Storage::disk('public')->download($document->pdf_path, $document->contract_number . '.pdf');
    }

    public function approve(Request $request, int $id)
    {
        $document = Document::forCompany((int) $request->user()->active_company_id)->find($id);
        if (!$document) return $this->failure('Document not found.', 404);
        if ($document->status === Document::STATUS_ARCHIVED) return $this->failure('Archived documents cannot be approved.', 422);

        $document->update([
            'status' => Document::STATUS_APPROVED,
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
        ]);
        $this->activities->log($request, 'document.approved', "Approved document {$document->contract_number}.", $document);

        return $this->success($document->fresh()->load('approver:id,name'), 'Document approved successfully.');
    }

    public function destroy(Request $request, int $id)
    {
        $document = Document::forCompany((int) $request->user()->active_company_id)->find($id);
        if (!$document) return $this->failure('Document not found.', 404);

        $document->update(['status' => Document::STATUS_ARCHIVED, 'archived_at' => now()]);
        $document->delete();
        $this->activities->log($request, 'document.archived', "Archived document {$document->contract_number}.", $document);

        return $this->success(null, 'Document archived successfully.');
    }

    public function restore(Request $request, int $id)
    {
        $document = Document::onlyTrashed()->forCompany((int) $request->user()->active_company_id)->find($id);
        if (!$document) return $this->failure('Archived document not found.', 404);

        $document->restore();
        $document->update(['status' => Document::STATUS_GENERATED, 'archived_at' => null]);
        $this->activities->log($request, 'document.restored', "Restored document {$document->contract_number}.", $document);

        return $this->success($document->fresh(), 'Document restored successfully.');
    }

    private function findVisibleDocument(Request $request, int $id, bool $withTrashed = false): ?Document
    {
        $query = $withTrashed ? Document::withTrashed() : Document::query();
        $query->forCompany((int) $request->user()->active_company_id);
        if (!$request->user()->can('documents.view.company')) {
            $query->where('created_by', $request->user()->id);
        }
        $document = $query->with('template:id,name,type,category,sub_category')->find($id);
        if ($document && $this->isContractDocument($document) && !$request->user()->can('contracts.view')) {
            return null;
        }
        return $document;
    }

    private function isContractTemplate(DocumentTemplate $template): bool
    {
        $category = strtolower((string) $template->category);
        $type = strtolower((string) $template->type);
        return str_contains($category, 'contract') || in_array($category, ['nda', 'mnda'], true) || str_contains($type, 'contract');
    }

    private function isContractDocument(Document $document): bool
    {
        return $document->document_type === 'contract' || ($document->template && $this->isContractTemplate($document->template));
    }

    private function nextContractNumber(Company $company, DocumentTemplate $template): string
    {
        $prefix = $company->document_prefix ?: $this->legacyPrefix($company, $template);
        $year = now($company->timezone)->year;
        $next = Document::withTrashed()->where('company_id', $company->id)
            ->whereYear('created_at', $year)->count() + 1;
        return strtoupper($prefix) . '-' . $year . '-' . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    private function legacyPrefix(Company $company, DocumentTemplate $template): string
    {
        $slug = strtolower(trim($company->name));
        if ($slug === 'vmc') {
            return match (strtolower((string) $template->category)) {
                'nda' => 'VMC-NDA', 'mnda' => 'VMC-MNDA', default => 'VMC-CON',
            };
        }
        if ($slug === 'nuqoosh') {
            return match ((string) $template->sub_category) {
                'Website Only' => 'NQ-WE', 'Website + Branding' => 'NQ-WB', 'Branding Only' => 'NQ-BR', default => 'NQ-NDA',
            };
        }
        $clean = preg_replace('/[^A-Za-z0-9]/', '', $company->name) ?: 'DOC';
        return strtoupper(substr($clean, 0, 5));
    }

    private function renderDocumentContent(
        Request $request,
        array $validated,
        Company $company,
        Client $client,
        DocumentTemplate $template,
        string $contractNumber,
    ): string {
        return $this->replacePlaceholders($template->content, [
            'client_name' => $client->name,
            'client_email' => $client->email ?? '',
            'client_phone' => $client->phone ?? '',
            'client_address' => $validated['client_address'] ?? $client->address ?? '',
            'company_name' => $company->name,
            'company_email' => $company->email ?? '',
            'company_phone' => $company->phone ?? '',
            'company_address' => $company->address ?? '',
            'price' => $validated['price'] ?? number_format((float) $validated['amount'], 2) . ' ' . $company->currency,
            'amount' => number_format((float) $validated['amount'], 2),
            'currency' => $company->currency,
            'contract_number' => $contractNumber,
            'contract_date' => $validated['contract_date'] ?? now($company->timezone)->toDateString(),
            'delivery_date' => $validated['delivery_date'] ?? '',
            'date' => now($company->timezone)->format('d/m/Y'),
            'created_by' => $request->user()->name,
        ]);
    }

    private function replacePlaceholders(string $content, array $values): string
    {
        $replace = [];
        foreach ($values as $key => $value) {
            $replace['{{' . $key . '}}'] = e((string) $value);
        }
        return strtr($content, $replace);
    }

    private function resolveLogo(Company $company): string
    {
        if ($company->logo_path && Storage::disk('public')->exists($company->logo_path)) {
            return Storage::disk('public')->path($company->logo_path);
        }
        foreach (['png', 'jpg', 'jpeg', 'webp'] as $ext) {
            $path = public_path('logos/' . $company->slug . '.' . $ext);
            if (is_file($path)) return $path;
        }
        return '';
    }
}
