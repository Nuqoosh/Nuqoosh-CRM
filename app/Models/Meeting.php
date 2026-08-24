<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Meeting extends Model
{
    use SoftDeletes;
    public const STATUSES = ['scheduled', 'completed', 'cancelled'];
    protected $fillable = ['company_id','client_id','project_id','created_by','title','agenda','starts_at','ends_at','location','meeting_url','status','notes'];
    protected $casts = ['starts_at'=>'datetime','ends_at'=>'datetime','created_at'=>'datetime','updated_at'=>'datetime','deleted_at'=>'datetime'];
    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function client(): BelongsTo { return $this->belongsTo(Client::class); }
    public function project(): BelongsTo { return $this->belongsTo(Project::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function attendees(): BelongsToMany { return $this->belongsToMany(User::class, 'meeting_user')->withPivot('attendance_status')->withTimestamps(); }
    public function scopeForCompany($q, int $companyId) { return $q->where('company_id', $companyId); }
}
