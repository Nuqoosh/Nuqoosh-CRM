<?php

namespace App\Http\Controllers\Api;

use App\Models\RoleProfile;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionController extends ApiController
{
    private const GUARD = 'api';
    private const PROTECTED = ['system-administrator', 'super-admin'];

    public function __construct(private readonly ActivityLogger $activities) {}

    public function index(Request $request)
    {
        $roles = Role::where('guard_name', self::GUARD)
            ->with('permissions:id,name,guard_name')
            ->orderBy('name')
            ->get()
            ->map(function (Role $role) {
                $profile = RoleProfile::where('role_id', $role->id)->first();
                return [
                    'id' => $role->id,
                    'name' => $role->name,
                    'display_name' => $profile?->display_name ?? Str::headline($role->name),
                    'description' => $profile?->description,
                    'is_system' => (bool) ($profile?->is_system ?? in_array($role->name, self::PROTECTED, true)),
                    'is_active' => (bool) ($profile?->is_active ?? true),
                    'permissions' => $role->permissions->pluck('name')->sort()->values(),
                    'users_count' => DB::table(config('permission.table_names.model_has_roles', 'model_has_roles'))
                        ->where('role_id', $role->id)->count(),
                ];
            });

        return $this->success([
            'roles' => $roles,
            'modules' => $this->permissionCatalog(),
        ], 'Roles and permissions retrieved successfully.');
    }

    public function permissions()
    {
        return $this->success($this->permissionCatalog(), 'Permission catalog retrieved successfully.');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'display_name' => ['required', 'string', 'max:120'],
            'name' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
            'permissions' => ['array'],
            'permissions.*' => ['string', Rule::exists('permissions', 'name')->where('guard_name', self::GUARD)],
        ]);

        $slug = Str::slug($validated['name'] ?? $validated['display_name']);
        if (!$slug) return $this->failure('A valid role name is required.', 422);
        if (Role::where('guard_name', self::GUARD)->where('name', $slug)->exists()) {
            return $this->failure('A role with this name already exists.', 422);
        }

        $role = DB::transaction(function () use ($validated, $slug) {
            $role = Role::create(['name' => $slug, 'guard_name' => self::GUARD]);
            RoleProfile::create([
                'role_id' => $role->id,
                'display_name' => $validated['display_name'],
                'description' => $validated['description'] ?? null,
                'is_system' => false,
                'is_active' => true,
            ]);
            $role->syncPermissions($validated['permissions'] ?? []);
            return $role;
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->activities->log($request, 'role.created', "Created role {$validated['display_name']}.", null, [], [
            'role' => $slug, 'permissions' => $validated['permissions'] ?? [],
        ]);

        return $this->success(['id' => $role->id, 'name' => $role->name], 'Role created successfully.', 201);
    }

    public function update(Request $request, int $id)
    {
        $role = Role::where('guard_name', self::GUARD)->find($id);
        if (!$role) return $this->failure('Role not found.', 404);

        $validated = $request->validate([
            'display_name' => ['sometimes', 'required', 'string', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
            'permissions' => ['sometimes', 'array'],
            'permissions.*' => ['string', Rule::exists('permissions', 'name')->where('guard_name', self::GUARD)],
        ]);

        $old = [
            'display_name' => RoleProfile::where('role_id', $role->id)->value('display_name'),
            'permissions' => $role->permissions()->pluck('name')->sort()->values()->all(),
        ];

        DB::transaction(function () use ($role, $validated) {
            $profile = RoleProfile::firstOrCreate(
                ['role_id' => $role->id],
                ['display_name' => Str::headline($role->name), 'is_system' => in_array($role->name, self::PROTECTED, true), 'is_active' => true],
            );

            $profile->fill(collect($validated)->only(['display_name', 'description', 'is_active'])->all())->save();

            // System administrator is always full-access by design.
            if (array_key_exists('permissions', $validated)) {
                if (in_array($role->name, self::PROTECTED, true)) {
                    $role->syncPermissions(Permission::where('guard_name', self::GUARD)->pluck('name'));
                } else {
                    $role->syncPermissions($validated['permissions']);
                }
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->activities->log($request, 'role.updated', "Updated role {$role->name}.", null, $old, [
            'display_name' => $validated['display_name'] ?? null,
            'permissions' => $validated['permissions'] ?? $old['permissions'],
        ]);

        return $this->success(null, 'Role updated successfully.');
    }

    public function destroy(Request $request, int $id)
    {
        $role = Role::where('guard_name', self::GUARD)->find($id);
        if (!$role) return $this->failure('Role not found.', 404);
        if (in_array($role->name, self::PROTECTED, true) || RoleProfile::where('role_id', $role->id)->value('is_system')) {
            return $this->failure('System roles cannot be deleted.', 422);
        }

        $assigned = DB::table(config('permission.table_names.model_has_roles', 'model_has_roles'))->where('role_id', $role->id)->exists();
        if ($assigned) return $this->failure('This role is assigned to users. Reassign those users first.', 422);

        $name = $role->name;
        $role->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->activities->log($request, 'role.deleted', "Deleted role {$name}.");

        return $this->success(null, 'Role deleted successfully.');
    }

    private function permissionCatalog(): array
    {
        $labels = [
            'dashboard' => 'Dashboard', 'companies' => 'Companies', 'clients' => 'Clients',
            'projects' => 'Projects', 'tasks' => 'Tasks', 'contracts' => 'Contracts',
            'documents' => 'Documents', 'templates' => 'Templates', 'meetings' => 'Meetings',
            'followups' => 'Follow-ups', 'requests' => 'Customer Requests', 'users' => 'Users',
            'roles' => 'Roles & Permissions', 'analytics' => 'Analytics', 'reports' => 'Reports',
            'audit-logs' => 'Audit Trail', 'notifications' => 'Notifications',
        ];

        $permissions = Permission::where('guard_name', self::GUARD)->orderBy('name')->pluck('name');
        return $permissions->groupBy(fn (string $name) => explode('.', $name)[0])
            ->map(function ($items, $module) use ($labels) {
                return [
                    'module' => $module,
                    'label' => $labels[$module] ?? Str::headline($module),
                    'permissions' => $items->values(),
                ];
            })->values()->all();
    }
}
