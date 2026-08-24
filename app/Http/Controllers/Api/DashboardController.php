<?php

namespace App\Http\Controllers\Api;

use App\Models\Activity;
use App\Models\Client;
use App\Models\Document;
use App\Models\FollowUp;
use App\Models\Meeting;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends ApiController
{
    public function index(Request $request)
    {
        $user=$request->user();
        $companyId=(int)$user->active_company_id;
        $roles=$user->getRoleNames()->values();

        $taskBase=Task::query()->when($companyId,fn($q)=>$q->where('company_id',$companyId));
        if ($user->hasPermissionTo('tasks.view.projects','api') && !$user->hasPermissionTo('tasks.view.all','api')) {
            $managedProjectIds = Project::forCompany($companyId)->where(function ($q) use ($user) {
                $q->where('project_manager_id', $user->id)
                    ->orWhereHas('members', fn ($m) => $m->where('users.id', $user->id)->where('project_user.can_manage', true));
            })->pluck('id');
            $taskBase->whereIn('project_id', $managedProjectIds);
        } elseif (!$user->hasPermissionTo('tasks.view.all','api')) {
            $taskBase->where('assigned_to',$user->id);
        }
        $taskCounts=(clone $taskBase)->select('status',DB::raw('COUNT(*) as total'))->groupBy('status')->pluck('total','status');

        $projectBase=Project::query()->when($companyId,fn($q)=>$q->where('company_id',$companyId))->visibleTo($user);
        $projectCounts=(clone $projectBase)->select('status',DB::raw('COUNT(*) as total'))->groupBy('status')->pluck('total','status');

        $data=[
            'role'=>$roles->first(),
            'roles'=>$roles,
            'scope'=>[
                'active_company_id'=>$companyId ?: null,
                'tasks'=>$user->hasPermissionTo('tasks.view.all','api')?'all':($user->hasPermissionTo('tasks.view.projects','api')?'managed-projects':'assigned'),
                'projects'=>$user->hasPermissionTo('projects.view.all','api')?'all':'assigned',
            ],
            'summary'=>[
                'projects_total'=>(clone $projectBase)->count(),
                'projects_active'=>(int)($projectCounts['in_progress']??0)+(int)($projectCounts['planning']??0),
                'tasks_total'=>(clone $taskBase)->count(),
                'tasks_due_today'=>(clone $taskBase)->whereDate('due_date',today())->whereNotIn('status',['completed','cancelled'])->count(),
                'tasks_overdue'=>(clone $taskBase)->whereDate('due_date','<',today())->whereNotIn('status',['completed','cancelled'])->count(),
                'tasks_completed'=>(int)($taskCounts['completed']??0),
            ],
            'project_status'=>$projectCounts,
            'task_status'=>$taskCounts,
            'my_tasks'=>(clone $taskBase)->with(['project:id,name,code'])->whereNotIn('status',['completed','cancelled'])->orderByRaw('due_date IS NULL, due_date ASC')->limit(8)->get(['id','project_id','title','status','priority','due_date']),
            'my_projects'=>(clone $projectBase)->with(['client:id,name','manager:id,name'])->orderByRaw('due_date IS NULL, due_date ASC')->limit(6)->get(['id','client_id','project_manager_id','code','name','status','priority','progress','due_date']),
        ];

        if($user->hasPermissionTo('clients.view','api')){
            $data['summary']['clients']=Client::forCompany($companyId)->count();
        }

        if($user->hasPermissionTo('contracts.view','api')){
            $contracts=Document::forCompany($companyId)->where(function($q){$q->where('document_type','contract')->orWhereHas('template',fn($t)=>$t->whereRaw("LOWER(COALESCE(category,'')) LIKE '%contract%'")->orWhereRaw("LOWER(COALESCE(category,'')) IN ('nda','mnda')"));});
            $data['summary']['contracts']=(clone $contracts)->count();
            $data['summary']['contract_value']=(float)(clone $contracts)->sum('amount');
        }

        if($user->hasPermissionTo('meetings.view','api')){
            $data['upcoming_meetings']=Meeting::forCompany($companyId)->with(['client:id,name','project:id,name'])->where('status','scheduled')->where('starts_at','>=',now())->orderBy('starts_at')->limit(6)->get(['id','client_id','project_id','title','starts_at','location']);
        }

        if($user->hasPermissionTo('followups.view','api')){
            $follow=FollowUp::forCompany($companyId)->whereNotIn('status',['completed','cancelled']);
            if(!$user->hasPermissionTo('followups.view.all','api'))$follow->where('assigned_to',$user->id);
            $data['follow_ups']=(clone $follow)->with('client:id,name')->orderByRaw('due_at IS NULL, due_at ASC')->limit(6)->get(['id','client_id','subject','status','due_at']);
            $data['summary']['followups_due']=(clone $follow)->where('due_at','<=',now()->addDay())->count();
        }

        if($user->hasPermissionTo('projects.team.manage','api')||$user->hasPermissionTo('tasks.view.all','api')){
            $data['team_workload']=Task::query()->where('tasks.company_id',$companyId)->whereNotIn('tasks.status',['completed','cancelled'])
                ->join('users','users.id','=','tasks.assigned_to')
                ->select('users.id','users.name','users.designation',DB::raw('COUNT(tasks.id) as open_tasks'),DB::raw("SUM(CASE WHEN tasks.due_date < CURDATE() THEN 1 ELSE 0 END) as overdue_tasks"))
                ->groupBy('users.id','users.name','users.designation')->orderByDesc('open_tasks')->limit(10)->get();
        }

        $activity=Activity::query()->when($companyId,fn($q)=>$q->where('company_id',$companyId));
        if(!$user->hasPermissionTo('audit-logs.view','api'))$activity->where('user_id',$user->id);
        $data['recent_activity']=$activity->with('user:id,name')->latest()->limit(8)->get(['id','company_id','user_id','action','description','created_at']);

        return $this->success($data,'Role-aware dashboard retrieved successfully.');
    }
}
