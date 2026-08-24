<?php

namespace App\Http\Controllers\Api;

use App\Models\Project;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\CrmNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ProjectController extends ApiController
{
    public function __construct(
        private readonly ActivityLogger $activities,
        private readonly CrmNotificationService $notifications,
    ) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $companyId = (int) $user->active_company_id;
        if (!$companyId) return $this->failure('No active company selected.', 400);

        $perPage = min(max((int) $request->integer('per_page', 20), 5), 100);
        $query = Project::query()
            ->forCompany($companyId)
            ->visibleTo($user)
            ->with(['client:id,name', 'manager:id,name,email', 'members:id,name,email,designation'])
            ->withCount(['tasks', 'tasks as completed_tasks_count' => fn ($q) => $q->where('status', 'completed')])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('priority'), fn ($q) => $q->where('priority', $request->string('priority')))
            ->when($request->filled('search'), function ($q) use ($request) {
                $search = $request->string('search')->trim()->toString();
                $q->where(fn ($inner) => $inner->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhereHas('client', fn ($client) => $client->where('name', 'like', "%{$search}%")));
            })
            ->orderByRaw("FIELD(status, 'in_progress','planning','on_hold','completed','cancelled')")
            ->orderByRaw('due_date IS NULL, due_date ASC')
            ->latest();

        return $this->paginated($query->paginate($perPage), 'Projects retrieved successfully.');
    }

    public function show(Request $request, int $id)
    {
        $project = $this->findVisible($request, $id);
        if (!$project) return $this->failure('Project not found.', 404);

        $project->load([
            'client:id,name,email,phone', 'manager:id,name,email,designation',
            'members:id,name,email,designation,department',
            'tasks' => fn ($q) => $q->with(['assignee:id,name', 'assigner:id,name'])->latest(),
        ])->loadCount('tasks');

        return $this->success($project, 'Project retrieved successfully.');
    }

    public function store(Request $request)
    {
        $actor = $request->user();
        $companyId = (int) $actor->active_company_id;
        if (!$companyId) return $this->failure('No active company selected.', 400);

        $validated = $request->validate([
            'name' => ['required','string','max:255'],
            'description' => ['nullable','string','max:10000'],
            'client_id' => ['nullable','integer','exists:clients,id'],
            'project_manager_id' => ['nullable','integer','exists:users,id'],
            'status' => ['nullable', Rule::in(Project::STATUSES)],
            'priority' => ['nullable', Rule::in(Project::PRIORITIES)],
            'start_date' => ['nullable','date'],
            'due_date' => ['nullable','date','after_or_equal:start_date'],
            'budget' => ['nullable','numeric','min:0','max:999999999999.99'],
            'member_ids' => ['nullable','array'],
            'member_ids.*' => ['integer','exists:users,id'],
        ]);

        if (isset($validated['client_id']) && !DB::table('clients')->where('id', $validated['client_id'])->where('company_id', $companyId)->exists()) {
            return $this->failure('Selected client is not part of the active company.', 422);
        }

        $memberIds = collect($validated['member_ids'] ?? [])->map(fn ($id) => (int) $id)->unique()->values();
        if (!empty($validated['project_manager_id'])) $memberIds->push((int) $validated['project_manager_id']);
        if (!$this->usersBelongToCompany($memberIds->all(), $companyId)) return $this->failure('All project members must belong to the active company.', 422);

        $project = DB::transaction(function () use ($validated, $companyId, $actor, $memberIds) {
            $project = Project::create([
                'company_id' => $companyId,
                'client_id' => $validated['client_id'] ?? null,
                'project_manager_id' => $validated['project_manager_id'] ?? null,
                'created_by' => $actor->id,
                'code' => $this->nextCode($companyId),
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'status' => $validated['status'] ?? 'planning',
                'priority' => $validated['priority'] ?? 'medium',
                'start_date' => $validated['start_date'] ?? null,
                'due_date' => $validated['due_date'] ?? null,
                'budget' => $validated['budget'] ?? null,
            ]);

            $pivot = [];
            foreach ($memberIds->unique() as $userId) {
                $pivot[$userId] = [
                    'project_role' => ((int) ($validated['project_manager_id'] ?? 0) === (int) $userId) ? 'Project Manager' : null,
                    'can_manage' => ((int) ($validated['project_manager_id'] ?? 0) === (int) $userId),
                    'joined_at' => now(),
                ];
            }
            if ($pivot) $project->members()->sync($pivot);
            return $project;
        });

        $this->notifyNewMembers($project, $memberIds->all(), $actor->id);
        $this->activities->log($request, 'project.created', "Created project {$project->code} - {$project->name}.", $project, [], $project->toArray());

        return $this->success($project->load(['manager:id,name', 'members:id,name']), 'Project created successfully.', 201);
    }

    public function update(Request $request, int $id)
    {
        $project = $this->findManageable($request, $id);
        if (!$project) return $this->failure('Project not found or access denied.', 404);

        $validated = $request->validate([
            'name' => ['sometimes','required','string','max:255'],
            'description' => ['sometimes','nullable','string','max:10000'],
            'client_id' => ['sometimes','nullable','integer','exists:clients,id'],
            'project_manager_id' => ['sometimes','nullable','integer','exists:users,id'],
            'status' => ['sometimes', Rule::in(Project::STATUSES)],
            'priority' => ['sometimes', Rule::in(Project::PRIORITIES)],
            'progress' => ['sometimes','integer','min:0','max:100'],
            'start_date' => ['sometimes','nullable','date'],
            'due_date' => ['sometimes','nullable','date'],
            'budget' => ['sometimes','nullable','numeric','min:0','max:999999999999.99'],
        ]);

        $companyId = (int) $project->company_id;
        if (array_key_exists('client_id', $validated) && $validated['client_id'] && !DB::table('clients')->where('id',$validated['client_id'])->where('company_id',$companyId)->exists()) {
            return $this->failure('Selected client is not part of this company.', 422);
        }
        if (array_key_exists('project_manager_id', $validated) && $validated['project_manager_id'] && !$this->usersBelongToCompany([(int)$validated['project_manager_id']], $companyId)) {
            return $this->failure('Project manager must belong to this company.', 422);
        }

        $old = $project->toArray();
        $project->fill($validated);
        if (($validated['status'] ?? null) === 'completed') {
            $project->progress = 100;
            $project->completed_date = now()->toDateString();
        } elseif (array_key_exists('status', $validated) && $validated['status'] !== 'completed') {
            $project->completed_date = null;
        }
        $project->save();

        if (array_key_exists('project_manager_id', $validated) && $validated['project_manager_id']) {
            $project->members()->syncWithoutDetaching([
                (int) $validated['project_manager_id'] => ['project_role'=>'Project Manager','can_manage'=>true,'joined_at'=>now()],
            ]);
            if ((int)$validated['project_manager_id'] !== (int)$request->user()->id) {
                $this->notifications->send((int)$validated['project_manager_id'], 'project.assigned', 'Project assigned', "You are now managing {$project->name}.", '/projects', ['project_id'=>$project->id], $companyId);
            }
        }

        $this->activities->log($request, 'project.updated', "Updated project {$project->code}.", $project, $old, $project->fresh()->toArray());
        return $this->success($project->fresh()->load(['manager:id,name','members:id,name']), 'Project updated successfully.');
    }

    public function syncMembers(Request $request, int $id)
    {
        $project = $this->findManageable($request, $id);
        if (!$project) return $this->failure('Project not found or access denied.', 404);

        $validated = $request->validate([
            'members' => ['required','array'],
            'members.*.user_id' => ['required','integer','exists:users,id'],
            'members.*.project_role' => ['nullable','string','max:100'],
            'members.*.can_manage' => ['nullable','boolean'],
        ]);

        $ids = collect($validated['members'])->pluck('user_id')->map(fn($v)=>(int)$v)->unique()->values()->all();
        if (!$this->usersBelongToCompany($ids, (int)$project->company_id)) return $this->failure('All project members must belong to this company.', 422);

        $before = $project->members()->pluck('users.id')->all();
        $pivot = [];
        foreach ($validated['members'] as $row) {
            $pivot[(int)$row['user_id']] = [
                'project_role' => $row['project_role'] ?? null,
                'can_manage' => (bool)($row['can_manage'] ?? false),
                'joined_at' => now(),
            ];
        }
        if ($project->project_manager_id) {
            $pivot[(int)$project->project_manager_id] = ['project_role'=>'Project Manager','can_manage'=>true,'joined_at'=>now()];
        }
        $project->members()->sync($pivot);

        $added = array_values(array_diff(array_keys($pivot), $before));
        $this->notifyNewMembers($project, $added, $request->user()->id);
        $this->activities->log($request, 'project.team.updated', "Updated project team for {$project->code}.", $project, ['member_ids'=>$before], ['member_ids'=>array_keys($pivot)]);

        return $this->success($project->fresh()->load('members:id,name,email,designation'), 'Project team updated successfully.');
    }

    public function destroy(Request $request, int $id)
    {
        $project = $this->findManageable($request, $id);
        if (!$project) return $this->failure('Project not found or access denied.', 404);
        $project->delete();
        $this->activities->log($request, 'project.archived', "Archived project {$project->code}.", $project);
        return $this->success(null, 'Project archived successfully.');
    }

    public function assignableUsers(Request $request)
    {
        $companyId = (int) $request->user()->active_company_id;
        $users = User::where('is_active', true)
            ->whereHas('companies', fn($q) => $q->where('companies.id', $companyId))
            ->with('roles:id,name')
            ->orderBy('name')->get(['id','name','email','designation','department'])
            ->map(fn(User $u) => [
                'id'=>$u->id,'name'=>$u->name,'email'=>$u->email,'designation'=>$u->designation,
                'department'=>$u->department,'role'=>$u->getRoleNames()->first(),
            ]);
        return $this->success($users, 'Assignable project users retrieved.');
    }

    private function findVisible(Request $request, int $id): ?Project
    {
        $companyId = (int)$request->user()->active_company_id;
        return Project::forCompany($companyId)->visibleTo($request->user())->find($id);
    }

    private function findManageable(Request $request, int $id): ?Project
    {
        $project = Project::forCompany((int)$request->user()->active_company_id)->find($id);
        if (!$project) return null;
        $user = $request->user();
        if ($user->hasPermissionTo('projects.update.all', 'api') || $user->isSystemAdministrator()) return $project;
        if ($project->project_manager_id === $user->id) return $project;
        $canManage = DB::table('project_user')->where('project_id',$project->id)->where('user_id',$user->id)->where('can_manage',true)->exists();
        return $canManage ? $project : null;
    }

    private function usersBelongToCompany(array $ids, int $companyId): bool
    {
        if (!$ids) return true;
        $count = User::whereIn('id', array_unique($ids))->whereHas('companies', fn($q)=>$q->where('companies.id',$companyId))->count();
        return $count === count(array_unique($ids));
    }

    private function nextCode(int $companyId): string
    {
        $year = now()->year;
        $next = Project::withTrashed()->where('company_id',$companyId)->whereYear('created_at',$year)->count()+1;
        return 'PRJ-'.$year.'-'.str_pad((string)$next,4,'0',STR_PAD_LEFT);
    }

    private function notifyNewMembers(Project $project, array $ids, int $actorId): void
    {
        foreach (array_unique($ids) as $id) {
            if ((int)$id === $actorId) continue;
            $this->notifications->send((int)$id, 'project.assigned', 'Project assigned', "You were added to {$project->name}.", '/projects', ['project_id'=>$project->id], (int)$project->company_id);
        }
    }
}
