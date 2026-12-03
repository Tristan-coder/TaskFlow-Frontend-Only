<?php

namespace App\Queries;

use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class MemberOptions
{
    /** @return array{data: list<array{id: int, name: string}>, more: bool, page: int} */
    public function search(User $actor, Workspace $workspace, ?Project $project = null, string $search = '', int $page = 1): array
    {
        $query = DB::table('workspace_members as m')
            ->join('users as u', 'u.id', '=', 'm.user_id')->where('m.workspace_id', $workspace->id);

        if ($project === null) {
            $query->where('u.id', '!=', $actor->id)->whereNotNull('u.email_verified_at');
        } elseif (Gate::forUser($actor)->denies('manage', $workspace)) {
            $query->whereNotIn('u.id', DB::table('project_members')->where('project_id', $project->id)
                ->where('role', 'manager')->select('user_id'));
        }

        return $this->page($query, $search, $page);
    }

    /** @return array{data: list<array{id: int, name: string}>, more: bool, page: int} */
    public function projectMembers(Project $project, string $search = '', int $page = 1): array
    {
        return $this->page($this->projectRoster($project), $search, $page);
    }

    /** @return array{id: int, name: string}|null */
    public function assignee(Project $project, ?int $user): ?array
    {
        if ($user === null) {
            return null;
        }

        $member = $this->projectRoster($project)->where('m.user_id', $user)->first(['u.id', 'u.name']);

        return $member ? ['id' => (int) $member->id, 'name' => (string) $member->name] : null;
    }

    private function projectRoster(Project $project): Builder
    {
        return DB::table('project_members as m')->join('users as u', 'u.id', '=', 'm.user_id')
            ->where('m.project_id', $project->id);
    }

    /** @return array{data: list<array{id: int, name: string}>, more: bool, page: int} */
    private function page(Builder $query, string $search, int $page): array
    {
        $choices = $query->when($search !== '', fn ($q) => $q->whereRaw('strpos(lower(u.name), lower(?)) > 0', [$search]))
            ->orderBy('u.name')->orderBy('u.id')->offset(($page - 1) * 30)->limit(31)->get(['u.id', 'u.name']);

        return [
            'data' => array_values($choices->take(30)->map(fn ($member) => [
                'id' => (int) $member->id, 'name' => (string) $member->name,
            ])->all()),
            'more' => $choices->count() > 30,
            'page' => $page,
        ];
    }
}
