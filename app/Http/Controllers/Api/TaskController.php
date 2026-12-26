<?php

namespace App\Http\Controllers\Api;

use App\Models\Project;
use App\Models\Task;
use App\Models\TaskAttachment;
use App\Models\TaskComment;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\CrmNotificationService;
use App\Services\CrmEmailNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class TaskController extends ApiController
{
    public function __construct(
        private readonly ActivityLogger $activities,
        private readonly CrmNotificationService $notifications,
        private readonly CrmEmailNotificationService $emails,
    ) {}

    private function serialize(Task $task): array
    {
        return [
            'id' => $task->id,
            'company_id' => $task->company_id,
            'company_name' => $task->company?->name,
            'project_id' => $task->project_id,
            'project_name' => $task->project?->name,
            'project_code' => $task->project?->code,
            'title' => $task->title,
            'description' => $task->description,
            'assigned_to' => $task->assigned_to,
            'assignee_name' => $task->assignee?->name,
            'assignee_designation' => $task->assignee?->designation,
            'assigned_by' => $task->assigned_by,
            'assigner_name' => $task->assigner?->name,
            'status' => $task->status,
            'priority' => $task->priority,
            'start_date' => $task->start_date?->toDateString(),
            'due_date' => $task->due_date?->toDateString(),
            'completed_at' => $task->completed_at?->toIso8601String(),
            'comments_count' => $task->comments_count ?? $task->comments()->count(),
            'attachments_count' => $task->attachments_count ?? $task->attachments()->count(),
            'created_at' => $task->created_at?->toIso8601String(),
            'updated_at' => $task->updated_at?->toIso8601String(),
        ];
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $companyId = (int) $user->active_company_id;
        $perPage = min(max((int)$request->integer('per_page', 25), 5), 100);

        $query = Task::query()
            ->with(['company:id,name','project:id,name,code','assignee:id,name,designation','assigner:id,name'])
            ->withCount(['comments','attachments']);

        if ($user->hasPermissionTo('tasks.view.all', 'api')) {
            if (!$companyId) return $this->failure('No active company selected.', 400);
            $query->where('company_id', $companyId);
            if ($request->query('scope') === 'own') $query->where('assigned_to', $user->id);
        } elseif ($user->hasPermissionTo('tasks.view.projects', 'api')) {
            if (!$companyId) return $this->failure('No active company selected.', 400);
            $managedProjectIds = Project::forCompany($companyId)
                ->where(function ($q) use ($user) {
                    $q->where('project_manager_id', $user->id)
                        ->orWhereHas('members', fn ($m) => $m->where('users.id', $user->id)->where('project_user.can_manage', true));
                })->pluck('id');
            $query->where('company_id', $companyId)->whereIn('project_id', $managedProjectIds);
            if ($request->query('scope') === 'own') $query->where('assigned_to', $user->id);
        } else {
            $query->where('assigned_to', $user->id);
            if ($companyId) $query->where('company_id', $companyId);
        }

        $query->when($request->filled('project_id'), fn($q) => $q->where('project_id', $request->integer('project_id')))
            ->when($request->filled('status'), fn($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('priority'), fn($q) => $q->where('priority', $request->string('priority')))
            ->when($request->filled('search'), function($q) use ($request) {
                $search = $request->string('search')->trim()->toString();
                $q->where(fn($inner) => $inner->where('title','like',"%{$search}%")
                    ->orWhere('description','like',"%{$search}%")
                    ->orWhereHas('project', fn($p) => $p->where('name','like',"%{$search}%")));
            })
            ->orderByRaw("FIELD(status, 'blocked','in_progress','review','pending','completed','cancelled')")
            ->orderByRaw("FIELD(priority, 'urgent','high','medium','low')")
            ->orderByRaw('due_date IS NULL, due_date ASC')
            ->latest();

        $paginator = $query->paginate($perPage);
        $paginator->setCollection($paginator->getCollection()->map(fn(Task $t) => $this->serialize($t)));
        return $this->paginated($paginator, 'Tasks retrieved successfully.');
    }

    public function show(Request $request, int $id)
    {
        $task = $this->findVisible($request, $id);
        if (!$task) return $this->failure('Task not found.', 404);

        $task->load([
            'company:id,name','project:id,name,code,project_manager_id','assignee:id,name,email,designation',
            'assigner:id,name','comments.user:id,name,designation','attachments.uploader:id,name',
        ])->loadCount(['comments','attachments']);

        return $this->success([
            ...$this->serialize($task),
            'comments' => $task->comments->map(fn(TaskComment $c) => [
                'id'=>$c->id,'comment'=>$c->comment,'user_id'=>$c->user_id,'user_name'=>$c->user?->name,
                'user_designation'=>$c->user?->designation,'created_at'=>$c->created_at?->toIso8601String(),
            ]),
            'attachments' => $task->attachments->map(fn(TaskAttachment $a) => [
                'id'=>$a->id,'original_name'=>$a->original_name,'mime_type'=>$a->mime_type,'size'=>$a->size,
                'download_url'=>$a->download_url,'uploaded_by'=>$a->uploaded_by,'uploader_name'=>$a->uploader?->name,
                'created_at'=>$a->created_at?->toIso8601String(),
            ]),
        ], 'Task retrieved successfully.');
    }

    public function assignableUsers(Request $request)
    {
        $companyId = (int)$request->user()->active_company_id;
        $projectId = $request->integer('project_id');

        $query = User::where('is_active', true)
            ->whereHas('companies', fn($q) => $q->where('companies.id',$companyId));

        if ($projectId) {
            $query->where(function($q) use ($projectId) {
                $q->whereHas('projectMemberships', fn($m) => $m->where('projects.id',$projectId))
                    ->orWhereHas('managedProjects', fn($m) => $m->where('projects.id',$projectId));
            });
        }

        $users = $query->with('roles:id,name')->orderBy('name')->get(['id','name','email','designation','department'])
            ->map(fn(User $u) => ['id'=>$u->id,'name'=>$u->name,'email'=>$u->email,'designation'=>$u->designation,'department'=>$u->department,'role'=>$u->getRoleNames()->first()]);

        return $this->success($users, 'Assignable users retrieved successfully.');
    }

    public function store(Request $request)
    {
        $actor = $request->user();
        $companyId = (int)$actor->active_company_id;
        if (!$companyId) return $this->failure('No active company selected.', 400);

        $validated = $request->validate([
            'title' => ['required','string','max:255'],
            'description' => ['nullable','string','max:10000'],
            'project_id' => ['nullable','integer','exists:projects,id'],
            'assigned_to' => ['required','integer','exists:users,id'],
            'priority' => ['nullable', Rule::in(Task::PRIORITIES)],
            'start_date' => ['nullable','date'],
            'due_date' => ['nullable','date','after_or_equal:start_date'],
        ]);

        $project = null;
        if (!empty($validated['project_id'])) {
            $project = Project::forCompany($companyId)->find($validated['project_id']);
            if (!$project) return $this->failure('Project is not available in the active company.', 422);
            if (!$this->canManageProject($actor, $project) && !$actor->hasPermissionTo('tasks.manage.all','api')) {
                return $this->failure('You cannot create tasks for this project.', 403);
            }
        }

        $assignee = User::find($validated['assigned_to']);
        if (!$assignee?->belongsToCompany($companyId)) return $this->failure('Assignee must belong to the active company.', 422);
        if ($project && !$assignee->isProjectMember($project->id) && !$assignee->isSystemAdministrator()) {
            return $this->failure('Assignee must be a member of the selected project.', 422);
        }

        $task = Task::create([
            'company_id'=>$companyId,'project_id'=>$validated['project_id']??null,'title'=>$validated['title'],
            'description'=>$validated['description']??null,'assigned_to'=>$assignee->id,'assigned_by'=>$actor->id,
            'updated_by'=>$actor->id,'status'=>Task::STATUS_PENDING,'priority'=>$validated['priority']??'medium',
            'start_date'=>$validated['start_date']??null,'due_date'=>$validated['due_date']??null,
        ]);

        if ($project) $this->recalculateProjectProgress($project->id);
        $this->notifications->send($assignee, 'task.assigned', 'New task assigned', $task->title, '/tasks', ['task_id'=>$task->id,'project_id'=>$task->project_id], $companyId);
        $this->emails->sendTaskAssignment($assignee, $task, $actor, false);
        $this->activities->log($request,'task.created',"Created task {$task->title}.",$task,[],$task->toArray());

        $task->load(['company:id,name','project:id,name,code','assignee:id,name,designation','assigner:id,name'])->loadCount(['comments','attachments']);
        return $this->success($this->serialize($task),'Task created successfully.',201);
    }

    public function update(Request $request, int $id)
    {
        $task = $this->findVisible($request, $id);
        if (!$task) return $this->failure('Task not found.',404);
        if (!$this->canManageTask($request->user(), $task)) return $this->failure('You are not allowed to edit this task.',403);

        $validated = $request->validate([
            'title'=>['sometimes','required','string','max:255'],
            'description'=>['sometimes','nullable','string','max:10000'],
            'assigned_to'=>['sometimes','required','integer','exists:users,id'],
            'priority'=>['sometimes',Rule::in(Task::PRIORITIES)],
            'start_date'=>['sometimes','nullable','date'],
            'due_date'=>['sometimes','nullable','date'],
        ]);

        if (!empty($validated['assigned_to'])) {
            $assignee = User::find($validated['assigned_to']);
            if (!$assignee?->belongsToCompany((int)$task->company_id)) return $this->failure('Assignee must belong to this company.',422);
            if ($task->project_id && !$assignee->isProjectMember((int)$task->project_id) && !$assignee->isSystemAdministrator()) {
                return $this->failure('Assignee must be a project member.',422);
            }
        }

        $old = $task->toArray();
        $oldAssignee = $task->assigned_to;
        $task->fill($validated);
        $task->updated_by = $request->user()->id;
        $task->save();

        if (isset($validated['assigned_to']) && (int)$validated['assigned_to'] !== (int)$oldAssignee) {
            $this->notifications->send((int)$validated['assigned_to'],'task.assigned','Task reassigned to you',$task->title,'/tasks',['task_id'=>$task->id],(int)$task->company_id);
            $this->emails->sendTaskAssignment($assignee, $task, $request->user(), true);
        }
        $this->activities->log($request,'task.updated',"Updated task {$task->title}.",$task,$old,$task->fresh()->toArray());

        $task->load(['company:id,name','project:id,name,code','assignee:id,name,designation','assigner:id,name'])->loadCount(['comments','attachments']);
        return $this->success($this->serialize($task),'Task updated successfully.');
    }

    public function updateStatus(Request $request, int $id)
    {
        $task = $this->findVisible($request,$id);
        if (!$task) return $this->failure('Task not found.',404);

        $actor = $request->user();
        if ((int)$task->assigned_to !== (int)$actor->id && !$this->canManageTask($actor,$task)) {
            return $this->failure('You can only update status for tasks assigned to you.',403);
        }

        $validated = $request->validate(['status'=>['required',Rule::in(Task::STATUSES)]]);
        $old = ['status'=>$task->status,'completed_at'=>$task->completed_at];
        $task->status = $validated['status'];
        $task->updated_by = $actor->id;
        $task->completed_at = $validated['status']===Task::STATUS_COMPLETED ? now() : null;
        $task->save();
        if ($task->project_id) $this->recalculateProjectProgress((int)$task->project_id);

        if ($task->assigned_by && (int)$task->assigned_by !== (int)$actor->id) {
            $this->notifications->send((int)$task->assigned_by,'task.status','Task status updated',"{$task->title}: ".str_replace('_',' ',$task->status),'/tasks',['task_id'=>$task->id],(int)$task->company_id);
        }
        $this->activities->log($request,'task.status.updated',"Changed task status to {$task->status}.",$task,$old,['status'=>$task->status,'completed_at'=>$task->completed_at]);

        $task->load(['company:id,name','project:id,name,code','assignee:id,name,designation','assigner:id,name'])->loadCount(['comments','attachments']);
        return $this->success($this->serialize($task),'Task status updated successfully.');
    }

    public function addComment(Request $request, int $id)
    {
        $task = $this->findVisible($request,$id);
        if (!$task) return $this->failure('Task not found.',404);
        $validated = $request->validate(['comment'=>['required','string','max:5000']]);
        $comment = TaskComment::create(['task_id'=>$task->id,'user_id'=>$request->user()->id,'comment'=>$validated['comment']]);
        $comment->load('user:id,name,designation');

        $notify = collect([$task->assigned_to,$task->assigned_by])->filter()->unique()->reject(fn($id)=>(int)$id===(int)$request->user()->id);
        foreach ($notify as $userId) $this->notifications->send((int)$userId,'task.comment','New task comment',$task->title,'/tasks',['task_id'=>$task->id],(int)$task->company_id);
        $this->activities->log($request,'task.comment.added',"Commented on task {$task->title}.",$task);

        return $this->success([
            'id'=>$comment->id,'comment'=>$comment->comment,'user_id'=>$comment->user_id,'user_name'=>$comment->user?->name,
            'user_designation'=>$comment->user?->designation,'created_at'=>$comment->created_at?->toIso8601String(),
        ],'Comment added successfully.',201);
    }

    public function addAttachment(Request $request, int $id)
    {
        $task = $this->findVisible($request,$id);
        if (!$task) return $this->failure('Task not found.',404);
        $request->validate(['file'=>['required','file','max:20480','mimes:pdf,doc,docx,xls,xlsx,png,jpg,jpeg,webp,zip,txt,csv']]);
        $file = $request->file('file');
        $path = $file->store('task-attachments/'.$task->company_id.'/'.$task->id,'public');
        $attachment = TaskAttachment::create([
            'task_id'=>$task->id,'uploaded_by'=>$request->user()->id,'original_name'=>$file->getClientOriginalName(),
            'path'=>$path,'mime_type'=>$file->getMimeType(),'size'=>$file->getSize(),
        ]);
        $this->activities->log($request,'task.attachment.added',"Added attachment to task {$task->title}.",$task);
        return $this->success($attachment,'Attachment uploaded successfully.',201);
    }

    public function downloadAttachment(Request $request, int $taskId, int $attachmentId)
    {
        $task = $this->findVisible($request,$taskId);
        if (!$task) return $this->failure('Task not found.',404);
        $attachment = TaskAttachment::where('task_id',$task->id)->find($attachmentId);
        if (!$attachment || !Storage::disk('public')->exists($attachment->path)) return $this->failure('Attachment not found.',404);
        return Storage::disk('public')->download($attachment->path,$attachment->original_name);
    }

    public function destroy(Request $request, int $id)
    {
        $task = $this->findVisible($request,$id);
        if (!$task) return $this->failure('Task not found.',404);
        if (!$this->canManageTask($request->user(),$task)) return $this->failure('You are not allowed to delete this task.',403);
        $projectId = $task->project_id;
        $this->activities->log($request,'task.deleted',"Deleted task {$task->title}.",$task);
        $task->delete();
        if ($projectId) $this->recalculateProjectProgress((int)$projectId);
        return $this->success(null,'Task deleted successfully.');
    }

    private function findVisible(Request $request, int $id): ?Task
    {
        $user = $request->user();
        $query = Task::with(['company:id,name','project:id,name,code,project_manager_id','assignee:id,name,designation','assigner:id,name'])->withCount(['comments','attachments']);
        if ($user->hasPermissionTo('tasks.view.all','api')) {
            $query->where('company_id',(int)$user->active_company_id);
        } elseif ($user->hasPermissionTo('tasks.view.projects','api')) {
            $companyId = (int) $user->active_company_id;
            $managedProjectIds = Project::forCompany($companyId)
                ->where(function ($q) use ($user) {
                    $q->where('project_manager_id', $user->id)
                        ->orWhereHas('members', fn ($m) => $m->where('users.id', $user->id)->where('project_user.can_manage', true));
                })->pluck('id');
            $query->where('company_id',$companyId)->whereIn('project_id',$managedProjectIds);
        } else {
            $query->where('assigned_to',$user->id);
            if ($user->active_company_id) $query->where('company_id',(int)$user->active_company_id);
        }
        return $query->find($id);
    }

    private function canManageTask(User $user, Task $task): bool
    {
        if ($user->hasPermissionTo('tasks.manage.all','api') || $user->isSystemAdministrator()) return true;
        if (!$user->hasPermissionTo('tasks.edit','api') && !$user->hasPermissionTo('tasks.delete','api')) return false;
        if (!$task->project_id) return $user->hasPermissionTo('tasks.view.all','api');
        $project = Project::find($task->project_id);
        return $project ? $this->canManageProject($user,$project) : false;
    }

    private function canManageProject(User $user, Project $project): bool
    {
        if ($user->hasPermissionTo('projects.update.all','api') || $user->isSystemAdministrator()) return true;
        if ((int)$project->project_manager_id === (int)$user->id) return true;
        return DB::table('project_user')->where('project_id',$project->id)->where('user_id',$user->id)->where('can_manage',true)->exists();
    }

    private function recalculateProjectProgress(int $projectId): void
    {
        $project = Project::find($projectId);
        if (!$project) return;
        $total = Task::where('project_id',$projectId)->count();
        $done = Task::where('project_id',$projectId)->where('status',Task::STATUS_COMPLETED)->count();
        $progress = $total ? (int)round(($done/$total)*100) : 0;
        $project->update(['progress'=>$progress] + ($progress===100 && $project->status!=='cancelled' ? ['status'=>'completed','completed_date'=>now()->toDateString()] : []));
    }
}
