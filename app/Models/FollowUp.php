<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FollowUp extends Model
{
    public const STATUSES = ['open','in_progress','completed','cancelled'];
    protected $fillable = ['company_id','client_id','project_id','assigned_to','created_by','subject','details','due_at','status','outcome','completed_at'];
    protected $casts = ['due_at'=>'datetime','completed_at'=>'datetime','created_at'=>'datetime','updated_at'=>'datetime'];
    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function client(): BelongsTo { return $this->belongsTo(Client::class); }
    public function project(): BelongsTo { return $this->belongsTo(Project::class); }
    public function assignee(): BelongsTo { return $this->belongsTo(User::class, 'assigned_to'); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function scopeForCompany($q, int $companyId) { return $q->where('company_id', $companyId); }
}
