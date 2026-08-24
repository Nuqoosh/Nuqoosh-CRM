<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CrmNotification extends Model
{
    protected $fillable = ['user_id','company_id','type','title','message','action_url','data','read_at'];
    protected $casts = ['data'=>'array','read_at'=>'datetime','created_at'=>'datetime','updated_at'=>'datetime'];
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
}
