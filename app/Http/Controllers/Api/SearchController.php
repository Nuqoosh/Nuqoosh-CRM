<?php

namespace App\Http\Controllers\Api;

use App\Models\Client;
use App\Models\Document;
use App\Models\DocumentTemplate;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Http\Request;

class SearchController extends ApiController
{
    public function __invoke(Request $request)
    {
        $validated=$request->validate(['q'=>['required','string','min:2','max:100']]);
        $q=$validated['q'];$user=$request->user();$companyId=(int)$user->active_company_id;

        $clients=$user->can('clients.view')?Client::forCompany($companyId)->where(fn($x)=>$x->where('name','like',"%{$q}%")->orWhere('email','like',"%{$q}%"))->limit(5)->get(['id','name','email']):collect();
        $templates=$user->can('templates.view')?DocumentTemplate::forCompany($companyId)->where('name','like',"%{$q}%")->limit(5)->get(['id','name','category']):collect();

        $documents=collect();
        if($user->can('documents.view')){
            $docQuery=Document::forCompany($companyId)->when(!$user->can('documents.view.company'),fn($x)=>$x->where('created_by',$user->id));
            if(!$user->can('contracts.view'))$docQuery->where(function($x){$x->whereNull('document_type')->orWhere('document_type','!=','contract');})->whereDoesntHave('template',fn($t)=>$t->whereRaw("LOWER(COALESCE(category,'')) LIKE '%contract%'")->orWhereRaw("LOWER(COALESCE(category,'')) IN ('nda','mnda')"));
            $documents=$docQuery->where('contract_number','like',"%{$q}%")->limit(5)->get(['id','contract_number','status','document_type']);
        }

        $projects=collect();
        if($user->can('projects.view.all')||$user->can('projects.view.assigned'))$projects=Project::forCompany($companyId)->visibleTo($user)->where(fn($x)=>$x->where('name','like',"%{$q}%")->orWhere('code','like',"%{$q}%"))->limit(5)->get(['id','code','name','status']);

        $tasks=collect();
        if($user->can('tasks.view.all')||$user->can('tasks.view.projects')||$user->can('tasks.view.assigned')||$user->can('tasks.view.own')){
            $taskQuery=Task::where('company_id',$companyId);
            if($user->can('tasks.view.projects')&&!$user->can('tasks.view.all')){
                $ids=Project::forCompany($companyId)->where(fn($x)=>$x->where('project_manager_id',$user->id)->orWhereHas('members',fn($m)=>$m->where('users.id',$user->id)->where('project_user.can_manage',true)))->pluck('id');$taskQuery->whereIn('project_id',$ids);
            }elseif(!$user->can('tasks.view.all'))$taskQuery->where('assigned_to',$user->id);
            $tasks=$taskQuery->where('title','like',"%{$q}%")->limit(5)->get(['id','project_id','title','status','priority']);
        }

        return $this->success(compact('clients','templates','documents','projects','tasks'),'Search completed successfully.');
    }
}
