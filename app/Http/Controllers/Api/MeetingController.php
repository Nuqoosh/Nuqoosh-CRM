<?php

namespace App\Http\Controllers\Api;

use App\Models\Meeting;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\CrmNotificationService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MeetingController extends ApiController
{
    public function __construct(private readonly ActivityLogger $activities, private readonly CrmNotificationService $notifications) {}

    public function index(Request $request)
    {
        $companyId = (int)$request->user()->active_company_id;
        $perPage = min(max((int)$request->integer('per_page',25),5),100);
        $query = Meeting::forCompany($companyId)
            ->with(['client:id,name','project:id,name,code','creator:id,name','attendees:id,name,email,designation'])
            ->when($request->filled('status'), fn($q)=>$q->where('status',$request->string('status')))
            ->when($request->filled('from'), fn($q)=>$q->where('starts_at','>=',$request->date('from')))
            ->when($request->filled('to'), fn($q)=>$q->where('starts_at','<=',$request->date('to')))
            ->when($request->filled('search'), function($q) use($request){
                $s=$request->string('search')->trim()->toString();
                $q->where(fn($i)=>$i->where('title','like',"%{$s}%")->orWhere('location','like',"%{$s}%")
                    ->orWhereHas('client',fn($c)=>$c->where('name','like',"%{$s}%")));
            })
            ->orderBy('starts_at');
        return $this->paginated($query->paginate($perPage),'Meetings retrieved successfully.');
    }

    public function show(Request $request, int $id)
    {
        $meeting=Meeting::forCompany((int)$request->user()->active_company_id)->with(['client','project','creator:id,name','attendees:id,name,email,designation'])->find($id);
        return $meeting ? $this->success($meeting,'Meeting retrieved successfully.') : $this->failure('Meeting not found.',404);
    }

    public function store(Request $request)
    {
        $companyId=(int)$request->user()->active_company_id;
        $v=$request->validate([
            'title'=>['required','string','max:255'],'agenda'=>['nullable','string','max:10000'],
            'client_id'=>['nullable','integer','exists:clients,id'],'project_id'=>['nullable','integer','exists:projects,id'],
            'starts_at'=>['required','date'],'ends_at'=>['nullable','date','after_or_equal:starts_at'],
            'location'=>['nullable','string','max:255'],'meeting_url'=>['nullable','url','max:1000'],
            'status'=>['nullable',Rule::in(Meeting::STATUSES)],'notes'=>['nullable','string','max:10000'],
            'attendee_ids'=>['nullable','array'],'attendee_ids.*'=>['integer','exists:users,id'],
        ]);
        if (!empty($v['client_id']) && !\DB::table('clients')->where('id',$v['client_id'])->where('company_id',$companyId)->exists()) return $this->failure('Client does not belong to active company.',422);
        if (!empty($v['project_id']) && !\DB::table('projects')->where('id',$v['project_id'])->where('company_id',$companyId)->exists()) return $this->failure('Project does not belong to active company.',422);
        if (!$this->usersBelong($v['attendee_ids']??[],$companyId)) return $this->failure('All attendees must belong to active company.',422);

        $meeting=Meeting::create([
            'company_id'=>$companyId,'client_id'=>$v['client_id']??null,'project_id'=>$v['project_id']??null,'created_by'=>$request->user()->id,
            'title'=>$v['title'],'agenda'=>$v['agenda']??null,'starts_at'=>$v['starts_at'],'ends_at'=>$v['ends_at']??null,'location'=>$v['location']??null,
            'meeting_url'=>$v['meeting_url']??null,'status'=>$v['status']??'scheduled','notes'=>$v['notes']??null,
        ]);
        if (!empty($v['attendee_ids'])) $meeting->attendees()->sync($v['attendee_ids']);
        foreach (($v['attendee_ids']??[]) as $uid) if ((int)$uid!==$request->user()->id) $this->notifications->send((int)$uid,'meeting.scheduled','Meeting scheduled',$meeting->title,'/meetings',['meeting_id'=>$meeting->id,'starts_at'=>$meeting->starts_at],$companyId);
        $this->activities->log($request,'meeting.created',"Scheduled meeting {$meeting->title}.",$meeting,[],$meeting->toArray());
        return $this->success($meeting->load(['client:id,name','project:id,name,code','attendees:id,name,email']),'Meeting scheduled successfully.',201);
    }

    public function update(Request $request, int $id)
    {
        $meeting=Meeting::forCompany((int)$request->user()->active_company_id)->find($id);
        if(!$meeting) return $this->failure('Meeting not found.',404);
        $v=$request->validate([
            'title'=>['sometimes','required','string','max:255'],'agenda'=>['sometimes','nullable','string','max:10000'],
            'client_id'=>['sometimes','nullable','integer','exists:clients,id'],'project_id'=>['sometimes','nullable','integer','exists:projects,id'],
            'starts_at'=>['sometimes','date'],'ends_at'=>['sometimes','nullable','date'],'location'=>['sometimes','nullable','string','max:255'],
            'meeting_url'=>['sometimes','nullable','url','max:1000'],'status'=>['sometimes',Rule::in(Meeting::STATUSES)],
            'notes'=>['sometimes','nullable','string','max:10000'],'attendee_ids'=>['sometimes','array'],'attendee_ids.*'=>['integer','exists:users,id'],
        ]);
        $companyId=(int)$meeting->company_id;
        if(isset($v['attendee_ids'])&&!$this->usersBelong($v['attendee_ids'],$companyId)) return $this->failure('All attendees must belong to this company.',422);
        $old=$meeting->toArray();
        $meeting->fill(collect($v)->except('attendee_ids')->all())->save();
        if(isset($v['attendee_ids'])) $meeting->attendees()->sync($v['attendee_ids']);
        $this->activities->log($request,'meeting.updated',"Updated meeting {$meeting->title}.",$meeting,$old,$meeting->fresh()->toArray());
        return $this->success($meeting->fresh()->load(['client:id,name','project:id,name,code','attendees:id,name,email']),'Meeting updated successfully.');
    }

    public function destroy(Request $request,int $id)
    {
        $meeting=Meeting::forCompany((int)$request->user()->active_company_id)->find($id);
        if(!$meeting)return $this->failure('Meeting not found.',404);
        $meeting->delete();
        $this->activities->log($request,'meeting.deleted',"Deleted meeting {$meeting->title}.",$meeting);
        return $this->success(null,'Meeting deleted successfully.');
    }

    private function usersBelong(array $ids,int $companyId):bool
    {
        if(!$ids)return true;
        $unique=array_values(array_unique(array_map('intval',$ids)));
        return User::whereIn('id',$unique)->whereHas('companies',fn($q)=>$q->where('companies.id',$companyId))->count()===count($unique);
    }
}
