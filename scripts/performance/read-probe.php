<?php

declare(strict_types=1);

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\TaskController;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

$root = $argv[1] ?? dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$config = config('database.connections.pgsql');
if (! $app->environment('local') || config('database.default') !== 'pgsql'
    || ! in_array($config['host'], ['127.0.0.1', 'localhost'], true)
    || ! str_starts_with((string) $config['database'], 'taskflow_bench_')
    || ! empty($config['url'])) {
    throw new RuntimeException('Run the read probe against an isolated seeded taskflow_bench_* database.');
}
$actor = User::query()->where('email', 'bench-1@example.test')->firstOrFail();
Auth::setUser($actor);
$task = (int) DB::table('tasks')->where('project_id', 2)->whereNull('archived_at')->min('id');
$queries = 0;
DB::listen(function () use (&$queries): void {
    $queries++;
});
$output = [];
foreach ([
    'dashboard' => [DashboardController::class, 'show', '/w/1', ['workspace' => 1]],
    'my_tasks' => [DashboardController::class, 'show', '/w/1/my-tasks', ['workspace' => 1]],
    'board' => [ProjectController::class, 'show', '/w/1/projects/2', ['workspace' => 1, 'project' => 2]],
    'task_detail' => [TaskController::class, 'show', "/w/1/projects/2/tasks/$task", ['workspace' => 1, 'project' => 2, 'task' => $task]],
    'inbox' => [NotificationController::class, 'index', '/notifications', []],
] as $name => [$controller, $method, $url, $params]) {
    $elapsed = [];
    $queryCounts = [];
    $bytes = 0;
    $overview = null;
    for ($i = 0; $i < 65; $i++) {
        $begin = hrtime(true);
        $before = $queries;
        $request = Request::create($url, server: ['HTTP_X_INERTIA' => 'true', 'HTTP_ACCEPT' => 'application/json']);
        $request->setUserResolver(fn () => $actor);
        $app->instance('request', $request);
        $route = $app->make('router')->getRoutes()->match($request);
        $request->setRouteResolver(fn () => $route);
        $response = $app->call([$app->make($controller), $method], ['request' => $request] + $params)->toResponse($request);
        if ($response->getStatusCode() !== 200) {
            throw new RuntimeException('Unexpected probe response.');
        }
        $bytes = strlen((string) $response->getContent());
        if ($i >= 5) {
            $elapsed[] = (hrtime(true) - $begin) / 1_000_000;
            $queryCounts[] = $queries - $before;
        }
        if ($i === 64 && $name === 'dashboard') {
            $overview = json_decode((string) $response->getContent(), true, flags: JSON_THROW_ON_ERROR)['props']['metrics'];
        }
    }
    sort($elapsed);
    $output[$name] = ['query_count_range' => [min($queryCounts), max($queryCounts)], 'median_ms' => round($elapsed[29], 3),
        'p95_ms' => round($elapsed[56], 3), 'response_bytes' => $bytes];
    if ($overview !== null) {
        $output[$name]['metrics'] = $overview;
    }
}
echo json_encode($output, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
