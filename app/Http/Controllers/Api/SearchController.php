<?php

namespace App\Http\Controllers\Api;

use App\Models\Client;
use App\Models\Document;
use App\Models\DocumentTemplate;
use App\Models\Task;
use Illuminate\Http\Request;

class SearchController extends ApiController
{
    public function __invoke(Request $request)
    {
        $validated = $request->validate(['q' => ['required', 'string', 'min:2', 'max:100']]);
        $q = $validated['q'];
        $companyId = (int) $request->user()->active_company_id;

        $clients = Client::forCompany($companyId)
            ->where(fn ($query) => $query->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%"))
            ->limit(5)->get(['id', 'name', 'email']);

        $templates = DocumentTemplate::forCompany($companyId)
            ->where('name', 'like', "%{$q}%")
            ->limit(5)->get(['id', 'name', 'category']);

        $documents = Document::forCompany($companyId)
            ->when(!$request->user()->can('documents.view.company'), fn ($query) => $query->where('created_by', $request->user()->id))
            ->where('contract_number', 'like', "%{$q}%")
            ->limit(5)->get(['id', 'contract_number', 'status']);

        $tasks = Task::where('company_id', $companyId)
            ->when(!$request->user()->can('tasks.view.all'), fn ($query) => $query->where('assigned_to', $request->user()->id))
            ->where('title', 'like', "%{$q}%")
            ->limit(5)->get(['id', 'title', 'status']);

        return $this->success(compact('clients', 'templates', 'documents', 'tasks'), 'Search completed successfully.');
    }
}
