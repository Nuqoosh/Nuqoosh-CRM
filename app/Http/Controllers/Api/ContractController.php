<?php

namespace App\Http\Controllers\Api;

use App\Models\Document;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ContractController extends ApiController
{
    public function __construct(private readonly ActivityLogger $activities) {}

    public function index(Request $request)
    {
        $companyId=(int)$request->user()->active_company_id;
        $perPage=min(max((int)$request->integer('per_page',20),5),100);
        $query=$this->baseQuery($companyId)
            ->with(['client:id,name,email,phone','template:id,name,category,sub_category','creator:id,name','approver:id,name'])
            ->when($request->filled('status'),fn($q)=>$q->where('status',$request->string('status')))
            ->when($request->filled('client_id'),fn($q)=>$q->where('client_id',$request->integer('client_id')))
            ->when($request->filled('search'),function($q)use($request){$s=$request->string('search')->trim()->toString();$q->where(function($i)use($s){$i->where('contract_number','like',"%{$s}%")->orWhere('title','like',"%{$s}%")->orWhereHas('client',fn($c)=>$c->where('name','like',"%{$s}%"));});})
            ->latest();
        return $this->paginated($query->paginate($perPage),'Contracts retrieved successfully.');
    }

    public function show(Request $request,int $id)
    {
        $contract=$this->baseQuery((int)$request->user()->active_company_id)->with(['client','template','creator:id,name','approver:id,name'])->find($id);
        return $contract?$this->success($contract,'Contract retrieved successfully.'):$this->failure('Contract not found.',404);
    }

    public function update(Request $request,int $id)
    {
        $contract=$this->baseQuery((int)$request->user()->active_company_id)->find($id);
        if(!$contract)return $this->failure('Contract not found.',404);
        $v=$request->validate([
            'title'=>['sometimes','nullable','string','max:255'],'content'=>['sometimes','required','string'],
            'amount'=>['sometimes','numeric','min:0','max:9999999999.99'],'status'=>['sometimes',Rule::in([Document::STATUS_GENERATED,Document::STATUS_APPROVED,Document::STATUS_ARCHIVED])],
            'effective_from'=>['sometimes','nullable','date'],'effective_until'=>['sometimes','nullable','date','after_or_equal:effective_from'],
        ]);
        $old=$contract->toArray();
        $contract->fill($v);$contract->document_type='contract';$contract->save();
        $this->activities->log($request,'contract.updated',"Updated contract {$contract->contract_number}.",$contract,$old,$contract->fresh()->toArray());
        return $this->success($contract->fresh()->load(['client:id,name','template:id,name','creator:id,name']),'Contract updated successfully.');
    }

    public function approve(Request $request,int $id)
    {
        $contract=$this->baseQuery((int)$request->user()->active_company_id)->find($id);
        if(!$contract)return $this->failure('Contract not found.',404);
        $contract->update(['document_type'=>'contract','status'=>Document::STATUS_APPROVED,'approved_by'=>$request->user()->id,'approved_at'=>now()]);
        $this->activities->log($request,'contract.approved',"Approved contract {$contract->contract_number}.",$contract);
        return $this->success($contract->fresh(),'Contract approved successfully.');
    }

    public function destroy(Request $request,int $id)
    {
        $contract=$this->baseQuery((int)$request->user()->active_company_id)->find($id);
        if(!$contract)return $this->failure('Contract not found.',404);
        $contract->update(['document_type'=>'contract','status'=>Document::STATUS_ARCHIVED,'archived_at'=>now()]);$contract->delete();
        $this->activities->log($request,'contract.deleted',"Archived contract {$contract->contract_number}.",$contract);
        return $this->success(null,'Contract archived successfully.');
    }

    private function baseQuery(int $companyId)
    {
        return Document::query()->forCompany($companyId)->where(function($q){
            $q->where('document_type','contract')->orWhereHas('template',function($t){
                $t->whereRaw("LOWER(COALESCE(category,'')) LIKE '%contract%'")
                    ->orWhereRaw("LOWER(COALESCE(category,'')) IN ('nda','mnda')")
                    ->orWhereRaw("LOWER(COALESCE(type,'')) LIKE '%contract%'");
            });
        });
    }
}
