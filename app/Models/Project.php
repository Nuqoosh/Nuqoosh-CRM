<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Project extends Model
{
    use HasFactory, SoftDeletes;

    public const STATUSES = ['planning', 'in_progress', 'on_hold', 'completed', 'cancelled'];
    public const PRIORITIES = ['low', 'medium', 'high', 'urgent'];

    protected $fillable = [
        'company_id', 'client_id', 'project_manager_id', 'created_by', 'code', 'name',
        'description', 'status', 'priority', 'progress', 'start_date', 'due_date',
        'completed_date', 'budget',
    ];

    protected $casts = [
        'company_id' => 'integer', 'client_id' => 'integer', 'project_manager_id' => 'integer',
        'created_by' => 'integer', 'progress' => 'integer', 'start_date' => 'date',
        'due_date' => 'date', 'completed_date' => 'date', 'budget' => 'decimal:2',
        'created_at' => 'datetime', 'updated_at' => 'datetime', 'deleted_at' => 'datetime',
    ];

    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function client(): BelongsTo { return $this->belongsTo(Client::class); }
    public function manager(): BelongsTo { return $this->belongsTo(User::class, 'project_manager_id'); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function tasks(): HasMany { return $this->hasMany(Task::class); }
    public function meetings(): HasMany { return $this->hasMany(Meeting::class); }
    public function followUps(): HasMany { return $this->hasMany(FollowUp::class); }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'project_user')
            ->withPivot(['project_role', 'can_manage', 'joined_at'])
            ->withTimestamps();
    }

    public function scopeForCompany($query, int $companyId)
    {
        return $query->where('company_id', $companyId);
    }

    public function scopeVisibleTo($query, User $user)
    {
        if ($user->hasPermissionTo('projects.view.all', 'api')) return $query;
        return $query->where(function ($q) use ($user) {
            $q->where('project_manager_id', $user->id)
                ->orWhereHas('members', fn ($m) => $m->where('users.id', $user->id));
        });
    }
}
