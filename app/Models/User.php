<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, HasRoles, Notifiable, SoftDeletes;

    protected $guard_name = 'api';

    protected $fillable = [
        'name', 'email', 'phone', 'designation', 'department', 'avatar_path',
        'password', 'active_company_id', 'is_active', 'last_login_at',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime', 'password' => 'hashed',
            'active_company_id' => 'integer', 'is_active' => 'boolean',
            'last_login_at' => 'datetime', 'deleted_at' => 'datetime',
        ];
    }

    public function companies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class, 'company_user')->withPivot('role')->withTimestamps();
    }

    public function activeCompany(): BelongsTo { return $this->belongsTo(Company::class, 'active_company_id'); }
    public function documents(): HasMany { return $this->hasMany(Document::class, 'created_by'); }
    public function assignedTasks(): HasMany { return $this->hasMany(Task::class, 'assigned_to'); }
    public function managedProjects(): HasMany { return $this->hasMany(Project::class, 'project_manager_id'); }
    public function projectMemberships(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'project_user')
            ->withPivot(['project_role', 'can_manage', 'joined_at'])->withTimestamps();
    }
    public function assignedFollowUps(): HasMany { return $this->hasMany(FollowUp::class, 'assigned_to'); }
    public function crmNotifications(): HasMany { return $this->hasMany(CrmNotification::class); }

    public function belongsToCompany(int $companyId): bool
    {
        return $this->companies()->where('companies.id', $companyId)->exists();
    }

    public function getCompanyRole(int $companyId): ?string
    {
        return $this->companies()->where('companies.id', $companyId)->first()?->pivot?->role;
    }

    public function isSystemAdministrator(): bool
    {
        return $this->hasAnyRole(['system-administrator', 'super-admin']);
    }

    public function isAdmin(): bool
    {
        return $this->hasAnyRole(['system-administrator', 'super-admin', 'admin']);
    }

    public function isProjectMember(int $projectId): bool
    {
        return $this->managedProjects()->whereKey($projectId)->exists()
            || $this->projectMemberships()->where('projects.id', $projectId)->exists();
    }

    public function canViewCompanyRecords(): bool
    {
        return $this->hasAnyPermission([
            'documents.view.company', 'clients.view.company', 'templates.view',
            'projects.view.all', 'contracts.view',
        ]) || $this->isAdmin();
    }
}
