<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Task extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_REVIEW = 'review';
    public const STATUS_BLOCKED = 'blocked';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_IN_PROGRESS,
        self::STATUS_REVIEW,
        self::STATUS_BLOCKED,
        self::STATUS_COMPLETED,
        self::STATUS_CANCELLED,
    ];

    public const PRIORITIES = ['low', 'medium', 'high', 'urgent'];

    protected $fillable = [
        'company_id', 'project_id', 'title', 'description', 'assigned_to', 'assigned_by',
        'updated_by', 'status', 'priority', 'start_date', 'due_date', 'completed_at',
    ];

    protected $casts = [
        'company_id' => 'integer', 'project_id' => 'integer', 'assigned_to' => 'integer',
        'assigned_by' => 'integer', 'updated_by' => 'integer', 'start_date' => 'date',
        'due_date' => 'date', 'completed_at' => 'datetime', 'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function project(): BelongsTo { return $this->belongsTo(Project::class); }
    public function assignee(): BelongsTo { return $this->belongsTo(User::class, 'assigned_to'); }
    public function assigner(): BelongsTo { return $this->belongsTo(User::class, 'assigned_by'); }
    public function updater(): BelongsTo { return $this->belongsTo(User::class, 'updated_by'); }
    public function comments(): HasMany { return $this->hasMany(TaskComment::class); }
    public function attachments(): HasMany { return $this->hasMany(TaskAttachment::class); }

    public function scopeVisibleTo($query, User $user)
    {
        if ($user->hasPermissionTo('tasks.view.all', 'api')) return $query;
        return $query->where('assigned_to', $user->id);
    }
}
