<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Workspace extends Model
{
    protected $fillable = ['name', 'description', 'slug', 'owner_id', 'archived_at'];

    /** @return HasMany<Project, $this> */
    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    public function roleFor(int $user): ?string
    {
        $role = DB::table('workspace_members')->where('workspace_id', $this->id)->where('user_id', $user)->value('role');

        return $role === null ? null : ((int) $this->owner_id === $user ? 'owner' : (string) $role);
    }
}
