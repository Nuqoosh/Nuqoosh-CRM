<?php

namespace App\Http\Controllers\Api;

use App\Models\CustomerRequest;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\CrmNotificationService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CustomerRequestController extends ApiController
{
    public function __construct(private readonly ActivityLogger $activities, private readonly CrmNotificationService $notifications) {}

    public function index(Request $request)
    {
        $user=$request->user();
        $companyId=(int)$user->active_company_id;
        $perPage=min(max((int)$request->integer('per_page',25),5),100);
        $query=CustomerRequest::forCompany($companyId)
            ->with(['client:id,name,email,phone','assignee:id,name,email,designation','creator:id,name'])
            ->when(!$user->hasPermissionTo('requests.view.all','api'),fn($q)=>$q->where('assigned_to',$user->id))
            ->when($request->filled('status'),fn($q)=>$q->where('status',$request->string('status')))
            ->when($request->filled('priority'),fn($q)=>$q->where('priority',$request->string('priority')))
            ->when($request->filled('search'),function($q)use($request){$s=$request->string('search')->trim()->toString();$q->where(fn($i)=>$i->where('subject','like',"%{$s}%")->orWhere('details','like',"%{$s}%"));})
            ->orderByRaw("FIELD(priority,'urgent','high','medium','low')")
            ->orderByRaw("FIELD(status,'new','in_progress','waiting','resolved','closed')")
            ->latest();
        return $this->paginated($query->paginate($perPage),'Customer requests retrieved successfully.');
    }

    public function store(Request $request)
    {
        $companyId=(int)$request->user()->active_company_id;
        $v=$request->validate([
            'client_id'=>['nullable','integer','exists:clients,id'],'assigned_to'=>['nullable','integer','exists:users,id'],
            'subject'=>['required','string','max:255'],'details'=>['nullable','string','max:10000'],
            'priority'=>['nullable',Rule::in(CustomerRequest::PRIORITIES)],'status'=>['nullable',Rule::in(CustomerRequest::STATUSES)],
            'follow_up_at'=>['nullable','date'],
        ]);
        if(!empty($v['client_id'])&&!\DB::table('clients')->where('id',$v['client_id'])->where('company_id',$companyId)->exists())return $this->failure('Client does not belong to active company.',422);
        if(!empty($v['assigned_to'])&&!User::find($v['assigned_to'])?->belongsToCompany($companyId))return $this->failure('Assignee must belong to active company.',422);
        $row=CustomerRequest::create([
            'company_id'=>$companyId,'client_id'=>$v['client_id']??null,'assigned_to'=>$v['assigned_to']??$request->user()->id,'created_by'=>$request->user()->id,
            'subject'=>$v['subject'],'details'=>$v['details']??null,'priority'=>$v['priority']??'medium','status'=>$v['status']??'new','follow_up_at'=>$v['follow_up_at']??null,
        ]);
        if($row->assigned_to && (int)$row->assigned_to!==$request->user()->id)$this->notifications->send((int)$row->assigned_to,'request.assigned','Customer request assigned',$row->subject,'/requests',['request_id'=>$row->id],$companyId);
        $this->activities->log($request,'request.created',"Created customer request {$row->subject}.",$row,[],$row->toArray());
        return $this->success($row->load(['client:id,name','assignee:id,name']),'Customer request created successfully.',201);
    }

    public function update(Request $request,int $id)
    {
        $user=$request->user();
        $row=CustomerRequest::forCompany((int)$user->active_company_id)->find($id);
        if(!$row)return $this->failure('Customer request not found.',404);
        if(!$user->hasPermissionTo('requests.update.all','api')&&(int)$row->assigned_to!==$user->id)return $this->failure('You can only update requests assigned to you.',403);
        $v=$request->validate([
            'client_id'=>['sometimes','nullable','integer','exists:clients,id'],'assigned_to'=>['sometimes','nullable','integer','exists:users,id'],
            'subject'=>['sometimes','required','string','max:255'],'details'=>['sometimes','nullable','string','max:10000'],
            'priority'=>['sometimes',Rule::in(CustomerRequest::PRIORITIES)],'status'=>['sometimes',Rule::in(CustomerRequest::STATUSES)],'follow_up_at'=>['sometimes','nullable','date'],
        ]);
        if(isset($v['assigned_to'])&&$v['assigned_to']&&!User::find($v['assigned_to'])?->belongsToCompany((int)$row->company_id))return $this->failure('Assignee must belong to this company.',422);
        $old=$row->toArray();$row->fill($v)->save();
        $this->activities->log($request,'request.updated',"Updated customer request {$row->subject}.",$row,$old,$row->fresh()->toArray());
        return $this->success($row->fresh()->load(['client:id,name','assignee:id,name']),'Customer request updated successfully.');
    }

    public function destroy(Request $request,int $id)
    {
        $row=CustomerRequest::forCompany((int)$request->user()->active_company_id)->find($id);
        if(!$row)return $this->failure('Customer request not found.',404);
        $row->delete();$this->activities->log($request,'request.deleted',"Deleted customer request {$row->subject}.",$row);
        return $this->success(null,'Customer request deleted successfully.');
    }
}
