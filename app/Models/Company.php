<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Company extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name', 'email', 'phone', 'address', 'country', 'tax_number',
        'logo_path', 'website', 'is_active', 'currency', 'timezone',
        'document_prefix',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    protected $appends = ['logo_url'];

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'company_user')
            ->withPivot('role')
            ->withTimestamps();
    }

    public function clients(): HasMany { return $this->hasMany(Client::class); }
    public function templates(): HasMany { return $this->hasMany(DocumentTemplate::class); }
    public function documents(): HasMany { return $this->hasMany(Document::class); }
    public function tasks(): HasMany { return $this->hasMany(Task::class); }
    public function projects(): HasMany { return $this->hasMany(Project::class); }
    public function meetings(): HasMany { return $this->hasMany(Meeting::class); }
    public function followUps(): HasMany { return $this->hasMany(FollowUp::class); }
    public function customerRequests(): HasMany { return $this->hasMany(CustomerRequest::class); }

    public function getLogoUrlAttribute(): ?string
    {
        return $this->logo_path ? asset('storage/' . $this->logo_path) : null;
    }

    public function getSlugAttribute(): string
    {
        return strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $this->name));
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
