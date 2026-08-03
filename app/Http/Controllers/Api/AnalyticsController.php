<?php

namespace App\Http\Controllers\Api;

use App\Models\Client;
use App\Models\Document;
use App\Models\DocumentTemplate;
use App\Models\Task;
use Carbon\Carbon;
use Illuminate\Http\Request;

class AnalyticsController extends ApiController
{
    public function index(Request $request)
    {
        $companyId = (int) $request->user()->active_company_id;
        $from = now()->subMonths(5)->startOfMonth();

        $documents = Document::forCompany($companyId)
            ->where('created_at', '>=', $from)
            ->with('client:id,name')
            ->get(['id', 'client_id', 'amount', 'status', 'created_at']);

        $months = collect(range(5, 0))->map(fn ($i) => now()->subMonths($i)->format('Y-m'));
        $monthly = $documents->groupBy(fn ($document) => $document->created_at->format('Y-m'));

        $revenueByMonth = $months->map(fn ($month) => [
            'month' => Carbon::createFromFormat('Y-m', $month)->format('M Y'),
            'revenue' => (float) $monthly->get($month, collect())->sum('amount'),
        ])->values();

        $documentsByMonth = $months->map(fn ($month) => [
            'month' => Carbon::createFromFormat('Y-m', $month)->format('M Y'),
            'count' => $monthly->get($month, collect())->count(),
        ])->values();

        $topClients = $documents->groupBy('client_id')
            ->map(fn ($rows) => [
                'client_name' => $rows->first()?->client?->name ?? 'Unknown client',
                'document_count' => $rows->count(),
                'total_amount' => (float) $rows->sum('amount'),
            ])
            ->sortByDesc('document_count')
            ->take(5)
            ->values();

        $summary = [
            'clients_total' => Client::forCompany($companyId)->count(),
            'clients_active' => Client::forCompany($companyId)->where('status', 'active')->count(),
            'templates_total' => DocumentTemplate::forCompany($companyId)->count(),
            'documents_total' => Document::forCompany($companyId)->count(),
            'documents_approved' => Document::forCompany($companyId)->where('status', Document::STATUS_APPROVED)->count(),
            'tasks_open' => Task::where('company_id', $companyId)->where('status', '!=', Task::STATUS_COMPLETED)->count(),
            'tasks_overdue' => Task::where('company_id', $companyId)->where('status', '!=', Task::STATUS_COMPLETED)->whereDate('due_date', '<', today())->count(),
            'revenue_total' => (float) Document::forCompany($companyId)->sum('amount'),
        ];

        return $this->success([
            'summary' => $summary,
            'revenue_by_month' => $revenueByMonth,
            'documents_by_month' => $documentsByMonth,
            'top_clients' => $topClients,
            'recent_documents' => Document::forCompany($companyId)
                ->with(['client:id,name', 'template:id,name'])
                ->latest()->limit(6)->get(),
            'upcoming_tasks' => Task::where('company_id', $companyId)
                ->with('assignee:id,name')
                ->where('status', '!=', Task::STATUS_COMPLETED)
                ->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END')
                ->orderBy('due_date')->limit(6)->get(),
        ], 'Dashboard analytics retrieved successfully.');
    }
}
