<?php

namespace App\Http\Controllers\Api;

use App\Models\RoleProfile;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\CrmEmailNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

class UserController extends ApiController
{
    private const GUARD='api';

    public function __construct(
        private readonly ActivityLogger $activities,
        private readonly CrmEmailNotificationService $emails,
    ) {}

    public function index(Request $request)
    {
        $actor=$request->user();
        $query=User::with(['companies:id,name','roles:id,name']);
        if(!$actor->isSystemAdministrator()){
            $companyIds=$actor->companies()->pluck('companies.id');
            $query->whereHas('companies',fn($q)=>$q->whereIn('companies.id',$companyIds));
        }
        $query->when($request->filled('search'),function($q)use($request){$s=$request->string('search')->trim()->toString();$q->where(fn($i)=>$i->where('name','like',"%{$s}%")->orWhere('email','like',"%{$s}%")->orWhere('designation','like',"%{$s}%")->orWhere('department','like',"%{$s}%"));});
        $users=$query->orderBy('name')->get()->map(fn(User $u)=>$this->serialize($u));
        return $this->success($users,'Users retrieved successfully.');
    }

    public function assignableRoles(Request $request)
    {
        $actor=$request->user();
        $roles=Role::where('guard_name',self::GUARD)->orderBy('name')->get()->filter(function(Role $role)use($actor){
            $profile=RoleProfile::where('role_id',$role->id)->first();
            if($profile && !$profile->is_active)return false;
            if(in_array($role->name,['system-administrator','super-admin'],true) && !$actor->isSystemAdministrator())return false;
            return true;
        })->map(function(Role $role){$profile=RoleProfile::where('role_id',$role->id)->first();return ['id'=>$role->id,'name'=>$role->name,'display_name'=>$profile?->display_name??str($role->name)->headline()->toString(),'description'=>$profile?->description];})->values();
        return $this->success($roles,'Assignable roles retrieved successfully.');
    }

    public function store(Request $request)
    {
        $actor=$request->user();
        $v=$request->validate([
            'name'=>['required','string','max:255'],'email'=>['required','email','max:255','unique:users,email'],'password'=>['required','string','min:8'],
            'phone'=>['nullable','string','max:40'],'designation'=>['nullable','string','max:120'],'department'=>['nullable','string','max:120'],
            'role'=>['required','string',Rule::exists('roles','name')->where('guard_name',self::GUARD)],
            'company_ids'=>['required','array','min:1'],'company_ids.*'=>['integer','exists:companies,id'],
        ]);
        if(!$this->canAssignRole($actor,$v['role']))return $this->failure('You are not allowed to assign this role.',403);
        if(!$this->companiesAllowed($actor,$v['company_ids']))return $this->failure('You can only assign users to companies you manage.',403);
        $user=User::create(['name'=>$v['name'],'email'=>$v['email'],'password'=>Hash::make($v['password']),'phone'=>$v['phone']??null,'designation'=>$v['designation']??null,'department'=>$v['department']??null,'active_company_id'=>$v['company_ids'][0],'is_active'=>true]);
        $user->companies()->attach($v['company_ids']);$user->assignRole(Role::findByName($v['role'],self::GUARD));
        $this->activities->log($request,'user.created',"Created user {$user->name}.",$user,[],['role'=>$v['role'],'company_ids'=>$v['company_ids']]);
        $this->emails->sendWelcome($user, $v['role'], $user->companies()->get(['companies.id','companies.name']));
        return $this->success($this->serialize($user->load(['companies:id,name','roles:id,name'])),'User created successfully.',201);
    }

    public function update(Request $request,int $id)
    {
        $actor=$request->user();$target=User::withTrashed()->find($id);
        if(!$target)return $this->failure('User not found.',404);
        if($actor->id===$target->id)return $this->failure('Use profile settings to edit your own account.',403);
        if(!$this->canManageUser($actor,$target))return $this->failure('You are not allowed to manage this user.',403);
        $v=$request->validate([
            'name'=>['sometimes','required','string','max:255'],'email'=>['sometimes','required','email','max:255',Rule::unique('users','email')->ignore($target->id)],'password'=>['sometimes','nullable','string','min:8'],
            'phone'=>['sometimes','nullable','string','max:40'],'designation'=>['sometimes','nullable','string','max:120'],'department'=>['sometimes','nullable','string','max:120'],
            'role'=>['sometimes','required','string',Rule::exists('roles','name')->where('guard_name',self::GUARD)],
            'company_ids'=>['sometimes','required','array','min:1'],'company_ids.*'=>['integer','exists:companies,id'],
        ]);
        if(isset($v['role'])&&!$this->canAssignRole($actor,$v['role']))return $this->failure('You are not allowed to assign this role.',403);
        if(isset($v['company_ids'])&&!$this->companiesAllowed($actor,$v['company_ids']))return $this->failure('You can only assign users to companies you manage.',403);
        $old=$this->serialize($target->load(['companies:id,name','roles:id,name']));
        foreach(['name','email','phone','designation','department'] as $field)if(array_key_exists($field,$v))$target->{$field}=$v[$field];
        if(!empty($v['password']))$target->password=Hash::make($v['password']);
        $target->save();
        if(isset($v['company_ids'])){$target->companies()->sync($v['company_ids']);if(!in_array((int)$target->active_company_id,array_map('intval',$v['company_ids']),true))$target->update(['active_company_id'=>$v['company_ids'][0]]);}
        if(isset($v['role']))$target->syncRoles([Role::findByName($v['role'],self::GUARD)]);
        $fresh=$target->fresh()->load(['companies:id,name','roles:id,name']);
        $this->activities->log($request,'user.updated',"Updated user {$target->name}.",$target,$old,$this->serialize($fresh));
        return $this->success($this->serialize($fresh),'User updated successfully.');
    }

    public function destroy(Request $request,int $id)
    {
        $actor=$request->user();$target=User::find($id);
        if(!$target)return $this->failure('User not found.',404);
        if($actor->id===$target->id)return $this->failure('You cannot deactivate your own account.',403);
        if(!$this->canManageUser($actor,$target))return $this->failure('You are not allowed to manage this user.',403);
        $target->update(['is_active'=>false]);$target->tokens()->delete();$target->delete();
        $this->activities->log($request,'user.deactivated',"Deactivated user {$target->name}.",$target);
        return $this->success(null,'User deactivated successfully.');
    }

    public function restore(Request $request,int $id)
    {
        $actor=$request->user();$target=User::withTrashed()->find($id);
        if(!$target)return $this->failure('User not found.',404);
        if(!$this->canManageUser($actor,$target))return $this->failure('You are not allowed to manage this user.',403);
        $target->restore();$target->update(['is_active'=>true]);
        $this->activities->log($request,'user.reactivated',"Reactivated user {$target->name}.",$target);
        return $this->success($this->serialize($target->fresh()->load(['companies:id,name','roles:id,name'])),'User reactivated successfully.');
    }

    private function serialize(User $u):array
    {
        $role=$u->getRoleNames()->first();$roleModel=$role?Role::where('guard_name',self::GUARD)->where('name',$role)->first():null;$profile=$roleModel?RoleProfile::where('role_id',$roleModel->id)->first():null;
        return ['id'=>$u->id,'name'=>$u->name,'email'=>$u->email,'phone'=>$u->phone,'designation'=>$u->designation,'department'=>$u->department,'role'=>$role,'role_display_name'=>$profile?->display_name??($role?str($role)->headline()->toString():null),'companies'=>$u->relationLoaded('companies')?$u->companies->map(fn($c)=>['id'=>$c->id,'name'=>$c->name])->values():[],'active_company_id'=>$u->active_company_id,'is_active'=>(bool)$u->is_active,'last_login_at'=>$u->last_login_at,'created_at'=>$u->created_at];
    }

    private function canAssignRole(User $actor,string $roleName):bool
    {
        if(!$actor->hasPermissionTo('roles.assign','api')&&!$actor->isSystemAdministrator())return false;
        if(in_array($roleName,['system-administrator','super-admin'],true)&&!$actor->isSystemAdministrator())return false;
        $role=Role::where('guard_name',self::GUARD)->where('name',$roleName)->first();if(!$role)return false;
        $profile=RoleProfile::where('role_id',$role->id)->first();return !$profile||$profile->is_active;
    }

    private function canManageUser(User $actor,User $target):bool
    {
        if($target->isSystemAdministrator()&&!$actor->isSystemAdministrator())return false;
        if($actor->isSystemAdministrator())return true;
        if(!$actor->hasPermissionTo('users.edit','api')&&!$actor->hasPermissionTo('users.deactivate','api'))return false;
        $ids=$actor->companies()->pluck('companies.id');return $target->companies()->whereIn('companies.id',$ids)->exists();
    }

    private function companiesAllowed(User $actor,array $companyIds):bool
    {
        if($actor->isSystemAdministrator())return true;$allowed=$actor->companies()->pluck('companies.id')->map(fn($id)=>(int)$id)->all();return empty(array_diff(array_map('intval',$companyIds),$allowed));
    }
}
