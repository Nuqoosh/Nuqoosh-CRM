<?php

namespace Database\Seeders;

use App\Models\RoleProfile;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    private const GUARD='api';

    public function run():void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permissions=[
            'dashboard.view',

            'companies.view','companies.switch','companies.create','companies.manage.settings','companies.deactivate',
            'clients.view','clients.view.company','clients.create','clients.edit','clients.archive','clients.restore','clients.export',

            'projects.view.all','projects.view.assigned','projects.create','projects.update.all','projects.update.assigned','projects.delete','projects.team.manage','projects.export',
            'tasks.view.all','tasks.view.projects','tasks.view.assigned','tasks.create','tasks.edit','tasks.manage.all','tasks.update.status','tasks.comment','tasks.attachments','tasks.delete',

            'contracts.view','contracts.create','contracts.edit','contracts.delete','contracts.download','contracts.approve','contracts.export',
            'documents.view','documents.view.own','documents.view.company','documents.generate','documents.edit.own','documents.edit.company','documents.download','documents.approve','documents.archive','documents.restore','documents.force-delete',
            'templates.view','templates.create','templates.edit','templates.archive','templates.restore','templates.force-delete','templates.duplicate','templates.publish',

            'meetings.view','meetings.create','meetings.edit','meetings.delete',
            'followups.view','followups.view.all','followups.create','followups.update','followups.update.all','followups.delete',
            'requests.view','requests.view.all','requests.create','requests.update','requests.update.all','requests.delete',

            'users.view','users.create','users.edit','users.deactivate','users.reactivate','users.force-delete',
            'roles.view','roles.manage','roles.assign',
            'analytics.view','analytics.view.department','analytics.view.company','reports.export',
            'audit-logs.view','notifications.view',

            // V2 compatibility aliases (kept so existing UI/API integrations do not break during upgrade).
            'tasks.view.own','documents.delete','templates.delete','users.delete','companies.manage',
        ];
        foreach($permissions as $name)Permission::firstOrCreate(['name'=>$name,'guard_name'=>self::GUARD]);
        $all=Permission::where('guard_name',self::GUARD)->pluck('name')->all();

        $admin=$all;
        $projectManager=[
            'dashboard.view','companies.view','companies.switch','clients.view','clients.view.company',
            'projects.view.assigned','projects.create','projects.update.assigned','projects.delete','projects.team.manage','projects.export',
            'tasks.view.projects','tasks.view.assigned','tasks.create','tasks.edit','tasks.update.status','tasks.comment','tasks.attachments','tasks.delete',
            'contracts.view','contracts.create','contracts.edit','contracts.download','contracts.approve','contracts.export',
            'documents.view','documents.view.company','documents.generate','documents.download','templates.view',
            'meetings.view','meetings.create','meetings.edit',
            'followups.view','followups.view.all','followups.create','followups.update','followups.update.all',
            'requests.view','requests.view.all','requests.create','requests.update','requests.update.all',
            'analytics.view','analytics.view.department','reports.export','notifications.view',
            'tasks.view.own',
        ];
        $secretary=[
            'dashboard.view','companies.view','companies.switch',
            'clients.view','clients.view.company','clients.create','clients.edit','clients.archive','clients.restore','clients.export',
            'projects.view.assigned','tasks.view.assigned','tasks.update.status','tasks.comment','tasks.attachments',
            'meetings.view','meetings.create','meetings.edit','meetings.delete',
            'followups.view','followups.view.all','followups.create','followups.update','followups.update.all','followups.delete',
            'requests.view','requests.view.all','requests.create','requests.update','requests.update.all','requests.delete',
            'notifications.view','tasks.view.own',
            // Contracts are deliberately NOT granted by default. Admin may grant contracts.view or CRUD permissions later.
        ];
        $teamMember=[
            'dashboard.view','companies.view','companies.switch','projects.view.assigned',
            'tasks.view.assigned','tasks.update.status','tasks.comment','tasks.attachments','notifications.view','tasks.view.own',
        ];

        $matrix=[
            'system-administrator'=>$admin,
            'super-admin'=>$admin,
            'admin'=>$admin,
            'project-manager'=>$projectManager,
            'secretary'=>$secretary,
            'developer'=>$teamMember,
            'front-end-developer'=>$teamMember,
            'back-end-developer'=>$teamMember,
            'graphic-designer'=>$teamMember,
            // Legacy roles retained for existing production users. They can be phased out from the UI later.
            'hr-manager'=>array_values(array_unique(array_merge($secretary,['users.view','users.create','users.edit','roles.assign','analytics.view','analytics.view.department']))),
            'office-manager'=>array_values(array_unique(array_merge($projectManager,['clients.create','clients.edit']))),
            'employee'=>$teamMember,
        ];

        foreach($matrix as $roleName=>$rolePermissions){
            $role=Role::firstOrCreate(['name'=>$roleName,'guard_name'=>self::GUARD]);
            $role->syncPermissions($rolePermissions);
        }

        if(Schema::hasTable('role_profiles')){
            $profiles=[
                'system-administrator'=>['System Administrator','Full system control, security, users, roles and all CRM modules.',true],
                'super-admin'=>['Super Administrator (Legacy)','Legacy full-access role retained for production compatibility.',true],
                'admin'=>['Administrator (Legacy)','Legacy administrator role retained for production compatibility.',true],
                'project-manager'=>['Project Manager','Manages assigned projects, teams, tasks, progress and authorized contracts.',true],
                'secretary'=>['Secretary','Manages customers, meetings, requests and follow-ups. Contract access is optional.',true],
                'developer'=>['Developer','Sees assigned projects/tasks and can update own work, comments and attachments.',true],
                'front-end-developer'=>['Front-End Developer','Assigned project and front-end task access only.',true],
                'back-end-developer'=>['Back-End Developer','Assigned project and back-end task access only.',true],
                'graphic-designer'=>['Graphic Designer','Assigned project and design task access only.',true],
                'hr-manager'=>['HR Manager (Legacy)','Legacy role retained for compatibility.',true],
                'office-manager'=>['Office Manager (Legacy)','Legacy role retained for compatibility.',true],
                'employee'=>['Employee (Legacy)','Legacy role retained for compatibility.',true],
            ];
            foreach($profiles as $name=>[$display,$description,$system]){
                $role=Role::where('name',$name)->where('guard_name',self::GUARD)->first();
                if($role)RoleProfile::updateOrCreate(['role_id'=>$role->id],['display_name'=>$display,'description'=>$description,'is_system'=>$system,'is_active'=>true]);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->command?->info('Nuqoosh CRM Professional V3 enterprise roles and permissions seeded.');
    }
}
