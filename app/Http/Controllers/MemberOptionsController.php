<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Queries\MemberOptions;
use App\Queries\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class MemberOptionsController extends Controller
{
    public function __invoke(Request $request, int $workspace, Tenant $tenant, MemberOptions $options): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $w = $tenant->workspace($actor, $workspace);
        $query = $request->validate([
            'project_id' => ['nullable', 'integer', 'min:1', 'max_digits:18'],
            'scope' => ['nullable', 'in:workspace,project'],
            'search' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ]);

        $projectOnly = ($query['scope'] ?? '') === 'project';
        $project = isset($query['project_id']) ? $tenant->project($actor, $w, (int) $query['project_id']) : null;
        abort_if($projectOnly && $project === null, 422, 'Select a project.');
        if ($project) {
            Gate::authorize('manage', [$project, $w]);
        } else {
            Gate::authorize('own', $w);
            abort_if($w->archived_at !== null, 403);
        }

        $search = $query['search'] ?? '';
        $page = (int) ($query['page'] ?? 1);
        if ($projectOnly) {
            return response()->json($options->projectMembers($project, $search, $page));
        }

        return response()->json($options->search($actor, $w, $project, $search, $page));
    }
}
