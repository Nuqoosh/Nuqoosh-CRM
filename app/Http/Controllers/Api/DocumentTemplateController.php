<?php

namespace App\Http\Controllers\Api;

use App\Models\DocumentTemplate;
use App\Models\DocumentTemplateVersion;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DocumentTemplateController extends ApiController
{
    public function __construct(private readonly ActivityLogger $activities) {}

    public function index(Request $request)
    {
        $companyId = (int) $request->user()->active_company_id;
        $perPage = min(max((int) $request->integer('per_page', 20), 5), 100);

        $query = DocumentTemplate::query()
            ->forCompany($companyId)
            ->withCount('documents')
            ->when($request->filled('category'), fn ($q) => $q->where('category', $request->string('category')))
            ->when($request->filled('sub_category'), fn ($q) => $q->where('sub_category', $request->string('sub_category')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('search'), function ($q) use ($request) {
                $search = $request->string('search')->trim()->toString();
                $q->where(function ($inner) use ($search) {
                    $inner->where('name', 'like', "%{$search}%")
                        ->orWhere('category', 'like', "%{$search}%")
                        ->orWhere('sub_category', 'like', "%{$search}%");
                });
            })
            ->when($request->boolean('archived'), fn ($q) => $q->onlyTrashed())
            ->orderBy('name');

        return $this->paginated($query->paginate($perPage), 'Templates retrieved successfully.');
    }

    public function categories(Request $request)
    {
        $companyId = (int) $request->user()->active_company_id;
        $rows = DocumentTemplate::forCompany($companyId)
            ->whereNotNull('category')
            ->select(['category', 'sub_category'])
            ->orderBy('category')
            ->get()
            ->groupBy('category')
            ->map(fn ($items, $category) => [
                'category' => $category,
                'sub_categories' => $items->pluck('sub_category')->filter()->unique()->values(),
            ])->values();

        return $this->success($rows, 'Template categories retrieved successfully.');
    }

    public function store(Request $request)
    {
        $companyId = (int) $request->user()->active_company_id;
        $validated = $this->validateTemplate($request, $companyId);
        $validated['content'] = $this->sanitizeHtml($validated['content']);
        $validated['status'] = $validated['status'] ?? 'published';
        $validated['is_active'] = $validated['status'] === 'published';
        $validated['published_at'] = $validated['status'] === 'published' ? now() : null;

        $template = DocumentTemplate::create([
            ...$validated,
            'company_id' => $companyId,
            'created_by' => $request->user()->id,
            'version' => 1,
        ]);

        $this->recordVersion($template, $request->user()->id);
        $this->activities->log($request, 'template.created', "Created template {$template->name}.", $template, [], $template->toArray());
        return $this->success($template, 'Template created successfully.', 201);
    }

    public function show(Request $request, int $id)
    {
        $template = DocumentTemplate::withTrashed()
            ->forCompany((int) $request->user()->active_company_id)
            ->find($id);

        return $template
            ? $this->success($template, 'Template retrieved successfully.')
            : $this->failure('Template not found.', 404);
    }

    public function update(Request $request, int $id)
    {
        $companyId = (int) $request->user()->active_company_id;
        $template = DocumentTemplate::forCompany($companyId)->find($id);
        if (!$template) return $this->failure('Template not found.', 404);

        $validated = $this->validateTemplate($request, $companyId, $template->id, true);
        if (isset($validated['content'])) {
            $validated['content'] = $this->sanitizeHtml($validated['content']);
        }
        if (isset($validated['status'])) {
            $validated['is_active'] = $validated['status'] === 'published';
            $validated['published_at'] = $validated['status'] === 'published' ? now() : null;
        }
        $validated['version'] = $template->version + 1;

        $old = $template->toArray();
        $template->update($validated);
        $this->recordVersion($template->fresh(), $request->user()->id);
        $this->activities->log($request, 'template.updated', "Updated template {$template->name} to version {$template->version}.", $template, $old, $template->fresh()->toArray());

        return $this->success($template->fresh(), 'Template updated successfully.');
    }

    public function duplicate(Request $request, int $id)
    {
        $companyId = (int) $request->user()->active_company_id;
        $source = DocumentTemplate::forCompany($companyId)->find($id);
        if (!$source) return $this->failure('Template not found.', 404);

        $copy = $source->replicate(['created_at', 'updated_at', 'deleted_at']);
        $copy->name = $source->name . ' - Copy';
        $copy->created_by = $request->user()->id;
        $copy->version = 1;
        $copy->status = 'draft';
        $copy->is_active = false;
        $copy->published_at = null;
        $copy->save();
        $this->recordVersion($copy, $request->user()->id);

        $this->activities->log($request, 'template.duplicated', "Duplicated template {$source->name}.", $copy);
        return $this->success($copy, 'Template duplicated successfully.', 201);
    }

    public function versions(Request $request, int $id)
    {
        $template = DocumentTemplate::withTrashed()
            ->forCompany((int) $request->user()->active_company_id)
            ->find($id);
        if (!$template) return $this->failure('Template not found.', 404);

        return $this->success(
            $template->versions()->with('creator:id,name')->get(),
            'Template version history retrieved successfully.'
        );
    }

    public function destroy(Request $request, int $id)
    {
        $template = DocumentTemplate::forCompany((int) $request->user()->active_company_id)->find($id);
        if (!$template) return $this->failure('Template not found.', 404);

        $template->update(['status' => 'archived', 'is_active' => false]);
        $template->delete();
        $this->activities->log($request, 'template.archived', "Archived template {$template->name}.", $template);

        return $this->success(null, 'Template archived successfully.');
    }

    public function restore(Request $request, int $id)
    {
        $template = DocumentTemplate::onlyTrashed()
            ->forCompany((int) $request->user()->active_company_id)
            ->find($id);
        if (!$template) return $this->failure('Archived template not found.', 404);

        $template->restore();
        $template->update(['status' => 'draft', 'is_active' => false]);
        $this->activities->log($request, 'template.restored', "Restored template {$template->name}.", $template);

        return $this->success($template->fresh(), 'Template restored as draft.');
    }

    private function recordVersion(DocumentTemplate $template, ?int $userId): void
    {
        DocumentTemplateVersion::updateOrCreate(
            ['document_template_id' => $template->id, 'version' => $template->version],
            [
                'company_id' => $template->company_id,
                'name' => $template->name,
                'type' => $template->type,
                'category' => $template->category,
                'sub_category' => $template->sub_category,
                'content' => $template->content,
                'status' => $template->status,
                'created_by' => $userId,
            ]
        );
    }

    private function validateTemplate(Request $request, int $companyId, ?int $ignoreId = null, bool $partial = false): array
    {
        $required = $partial ? 'sometimes|required' : 'required';
        return $request->validate([
            'name' => [$required, 'string', 'max:255', Rule::unique('document_templates', 'name')->where('company_id', $companyId)->ignore($ignoreId)],
            'type' => [$required, 'string', 'max:100'],
            'content' => [$required, 'string', 'max:500000'],
            'category' => ['nullable', 'string', 'max:100'],
            'sub_category' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['draft', 'published'])],
        ]);
    }

    private function sanitizeHtml(string $html): string
    {
        $html = preg_replace('#<(script|iframe|object|embed)[^>]*>.*?</\\1>#is', '', $html) ?? $html;
        $html = preg_replace('/\\son[a-z]+\\s*=\\s*("[^"]*"|\'[^\']*\'|[^\\s>]+)/i', '', $html) ?? $html;
        $html = preg_replace('/javascript\\s*:/i', '', $html) ?? $html;
        return trim($html);
    }
}
