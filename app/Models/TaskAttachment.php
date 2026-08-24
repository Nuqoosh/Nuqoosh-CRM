<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class TaskAttachment extends Model
{
    protected $fillable = ['task_id', 'uploaded_by', 'original_name', 'path', 'mime_type', 'size'];
    protected $casts = ['size' => 'integer'];
    protected $appends = ['download_url'];
    public function task(): BelongsTo { return $this->belongsTo(Task::class); }
    public function uploader(): BelongsTo { return $this->belongsTo(User::class, 'uploaded_by'); }
    public function getDownloadUrlAttribute(): ?string { return $this->path ? Storage::disk('public')->url($this->path) : null; }
}
