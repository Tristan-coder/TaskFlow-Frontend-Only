<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Task extends Model
{
    protected $fillable = ['title', 'description', 'priority', 'due_date', 'status', 'position', 'created_by', 'assigned_to', 'version', 'completed_at', 'archived_at'];

    public const STATUSES = ['TODO', 'IN_PROGRESS', 'IN_REVIEW', 'DONE'];

    public const PRIORITIES = ['LOW', 'MEDIUM', 'HIGH', 'URGENT'];

    /** @return HasMany<TaskComment, $this> */
    public function comments(): HasMany
    {
        return $this->hasMany(TaskComment::class);
    }
}
