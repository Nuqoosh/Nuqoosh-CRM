<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Permission\Models\Role;

class RoleProfile extends Model
{
    protected $fillable = ['role_id','display_name','description','is_system','is_active'];
    protected $casts = ['is_system'=>'boolean','is_active'=>'boolean'];
    public function role(): BelongsTo { return $this->belongsTo(Role::class); }
}
