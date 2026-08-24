<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerRequest extends Model
{
    public const STATUSES = ['new','in_progress','waiting','resolved','closed'];
    public const PRIORITIES = ['low','medium','high','urgent'];
    protected $fillable = ['company_id','client_id','assigned_to','created_by','subject','details','priority','status','follow_up_at'];
    protected $casts = ['follow_up_at'=>'datetime','created_at'=>'datetime','updated_at'=>'datetime'];
    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function client(): BelongsTo { return $this->belongsTo(Client::class); }
    public function assignee(): BelongsTo { return $this->belongsTo(User::class, 'assigned_to'); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function scopeForCompany($q, int $companyId) { return $q->where('company_id', $companyId); }
}
