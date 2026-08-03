<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    private const GUARD = 'api';

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permissions = [
            // Companies
            'companies.view', 'companies.switch', 'companies.create',
            'companies.manage.settings', 'companies.deactivate',
            // Clients
            'clients.view', 'clients.view.company', 'clients.create', 'clients.edit',
            'clients.archive', 'clients.restore', 'clients.export',
            // Documents
            'documents.view', 'documents.view.own', 'documents.view.company',
            'documents.generate', 'documents.edit.own', 'documents.edit.company',
            'documents.download', 'documents.approve', 'documents.archive',
            'documents.restore', 'documents.force-delete',
            // Templates
            'templates.view', 'templates.create', 'templates.edit',
            'templates.archive', 'templates.restore', 'templates.force-delete',
            'templates.duplicate', 'templates.publish',
            // Analytics / reports
            'analytics.view', 'analytics.view.department', 'analytics.view.company',
            'reports.export',
            // Users
            'users.view', 'users.create', 'users.edit', 'users.deactivate',
            'users.reactivate', 'users.force-delete', 'roles.assign',
            // Tasks
            'tasks.view.all', 'tasks.view.own', 'tasks.create', 'tasks.edit',
            'tasks.update.status', 'tasks.delete',
            // Security / audit
            'audit-logs.view',
            // Backwards-compatible aliases used by the original frontend
            'documents.delete', 'templates.delete', 'users.delete', 'companies.manage',
        ];

        foreach ($permissions as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => self::GUARD]);
        }

        $all = Permission::where('guard_name', self::GUARD)->pluck('name')->all();

        $matrix = [
            'super-admin' => $all,
            'admin' => [
                'companies.view', 'companies.switch', 'companies.manage.settings',
                'clients.view', 'clients.view.company', 'clients.create', 'clients.edit', 'clients.archive', 'clients.restore', 'clients.export',
                'documents.view', 'documents.view.own', 'documents.view.company', 'documents.generate', 'documents.edit.own', 'documents.edit.company', 'documents.download', 'documents.approve', 'documents.archive', 'documents.restore',
                'templates.view', 'templates.create', 'templates.edit', 'templates.archive', 'templates.restore', 'templates.duplicate', 'templates.publish',
                'analytics.view', 'analytics.view.company', 'reports.export',
                'users.view', 'users.create', 'users.edit', 'users.deactivate', 'users.reactivate', 'roles.assign',
                'tasks.view.all', 'tasks.view.own', 'tasks.create', 'tasks.edit', 'tasks.update.status', 'tasks.delete',
                'audit-logs.view',
                'documents.delete', 'templates.delete',
            ],
            'hr-manager' => [
                'companies.view', 'companies.switch',
                'clients.view', 'clients.view.company', 'clients.create', 'clients.edit',
                'documents.view', 'documents.view.own', 'documents.view.company', 'documents.generate', 'documents.edit.own', 'documents.download', 'documents.approve',
                'templates.view',
                'analytics.view', 'analytics.view.department',
                'users.view', 'users.create', 'users.edit', 'users.deactivate', 'users.reactivate', 'roles.assign',
                'tasks.view.all', 'tasks.view.own', 'tasks.create', 'tasks.edit', 'tasks.update.status',
            ],
            'office-manager' => [
                'companies.view', 'companies.switch',
                'clients.view', 'clients.view.company', 'clients.create', 'clients.edit',
                'documents.view', 'documents.view.own', 'documents.view.company', 'documents.generate', 'documents.edit.own', 'documents.download',
                'templates.view', 'templates.create', 'templates.edit', 'templates.duplicate',
                'analytics.view', 'analytics.view.department',
                'tasks.view.all', 'tasks.view.own', 'tasks.create', 'tasks.edit', 'tasks.update.status',
            ],
            'employee' => [
                'companies.view', 'companies.switch',
                'clients.view',
                'documents.view', 'documents.view.own', 'documents.generate', 'documents.edit.own', 'documents.download',
                'templates.view',
                'tasks.view.own', 'tasks.update.status',
            ],
        ];

        foreach ($matrix as $roleName => $rolePermissions) {
            $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => self::GUARD]);
            $role->syncPermissions($rolePermissions);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->command?->info('CRM Professional V2 roles and granular permissions seeded.');
    }
}
