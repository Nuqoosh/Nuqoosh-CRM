<?php

namespace App\Http\Controllers\Api;

use App\Models\FollowUp;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\CrmNotificationService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FollowUpController extends ApiController
{
    public function __construct(private readonly ActivityLogger $activities, private readonly CrmNotificationService $notifications) {}

    public function index(Request $request)
    {
        $user=$request->user();
        $companyId=(int)$user->active_company_id;
        $perPage=min(max((int)$request->integer('per_page',25),5),100);
        $query=FollowUp::forCompany($companyId)
            ->with(['client:id,name,email,phone','project:id,name,code','assignee:id,name,email,designation','creator:id,name'])
            ->when(!$user->hasPermissionTo('followups.view.all','api'), fn($q)=>$q->where('assigned_to',$user->id))
            ->when($request->filled('status'),fn($q)=>$q->where('status',$request->string('status')))
            ->when($request->filled('client_id'),fn($q)=>$q->where('client_id',$request->integer('client_id')))
            ->when($request->filled('search'),function($q)use($request){$s=$request->string('search')->trim()->toString();$q->where(fn($i)=>$i->where('subject','like',"%{$s}%")->orWhere('details','like',"%{$s}%"));})
            ->orderByRaw("FIELD(status,'open','in_progress','completed','cancelled')")
            ->orderByRaw('due_at IS NULL, due_at ASC')->latest();
        return $this->paginated($query->paginate($perPage),'Follow-ups retrieved successfully.');
    }

    public function store(Request $request)
    {
        $companyId=(int)$request->user()->active_company_id;
        $v=$request->validate([
            'client_id'=>['nullable','integer','exists:clients,id'],'project_id'=>['nullable','integer','exists:projects,id'],
            'assigned_to'=>['nullable','integer','exists:users,id'],'subject'=>['required','string','max:255'],'details'=>['nullable','string','max:10000'],
            'due_at'=>['nullable','date'],'status'=>['nullable',Rule::in(FollowUp::STATUSES)],'outcome'=>['nullable','string','max:10000'],
        ]);
        if(!empty($v['assigned_to'])&&!User::find($v['assigned_to'])?->belongsToCompany($companyId))return $this->failure('Assignee must belong to the active company.',422);
        if(!empty($v['client_id'])&&!\DB::table('clients')->where('id',$v['client_id'])->where('company_id',$companyId)->exists())return $this->failure('Client does not belong to active company.',422);
        if(!empty($v['project_id'])&&!\DB::table('projects')->where('id',$v['project_id'])->where('company_id',$companyId)->exists())return $this->failure('Project does not belong to active company.',422);

        $follow=FollowUp::create([
            'company_id'=>$companyId,'client_id'=>$v['client_id']??null,'project_id'=>$v['project_id']??null,'assigned_to'=>$v['assigned_to']??$request->user()->id,
            'created_by'=>$request->user()->id,'subject'=>$v['subject'],'details'=>$v['details']??null,'due_at'=>$v['due_at']??null,'status'=>$v['status']??'open','outcome'=>$v['outcome']??null,
        ]);
        if($follow->assigned_to && (int)$follow->assigned_to!==$request->user()->id)$this->notifications->send((int)$follow->assigned_to,'followup.assigned','Follow-up assigned',$follow->subject,'/follow-ups',['follow_up_id'=>$follow->id],$companyId);
        $this->activities->log($request,'followup.created',"Created follow-up {$follow->subject}.",$follow,[],$follow->toArray());
        return $this->success($follow->load(['client:id,name','project:id,name,code','assignee:id,name']),'Follow-up created successfully.',201);
    }

    public function update(Request $request,int $id)
    {
        $user=$request->user();
        $follow=FollowUp::forCompany((int)$user->active_company_id)->find($id);
        if(!$follow)return $this->failure('Follow-up not found.',404);
        if(!$user->hasPermissionTo('followups.update.all','api') && (int)$follow->assigned_to!==$user->id)return $this->failure('You can only update your assigned follow-ups.',403);
        $v=$request->validate([
            'client_id'=>['sometimes','nullable','integer','exists:clients,id'],'project_id'=>['sometimes','nullable','integer','exists:projects,id'],
            'assigned_to'=>['sometimes','nullable','integer','exists:users,id'],'subject'=>['sometimes','required','string','max:255'],'details'=>['sometimes','nullable','string','max:10000'],
            'due_at'=>['sometimes','nullable','date'],'status'=>['sometimes',Rule::in(FollowUp::STATUSES)],'outcome'=>['sometimes','nullable','string','max:10000'],
        ]);
        if(isset($v['assigned_to'])&&$v['assigned_to']&&!User::find($v['assigned_to'])?->belongsToCompany((int)$follow->company_id))return $this->failure('Assignee must belong to this company.',422);
        $old=$follow->toArray();
        $follow->fill($v);
        if(($v['status']??null)==='completed')$follow->completed_at=now();
        elseif(isset($v['status']))$follow->completed_at=null;
        $follow->save();
        $this->activities->log($request,'followup.updated',"Updated follow-up {$follow->subject}.",$follow,$old,$follow->fresh()->toArray());
        return $this->success($follow->fresh()->load(['client:id,name','project:id,name,code','assignee:id,name']),'Follow-up updated successfully.');
    }

    public function destroy(Request $request,int $id)
    {
        $follow=FollowUp::forCompany((int)$request->user()->active_company_id)->find($id);
        if(!$follow)return $this->failure('Follow-up not found.',404);
        $follow->delete();
        $this->activities->log($request,'followup.deleted',"Deleted follow-up {$follow->subject}.",$follow);
        return $this->success(null,'Follow-up deleted successfully.');
    }
}
