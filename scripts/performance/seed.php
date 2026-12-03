<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$root = $argv[1] ?? dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$connection = config('database.connections.pgsql');
if (! $app->environment('local') || config('database.default') !== 'pgsql'
    || ! in_array($connection['host'], ['127.0.0.1', 'localhost'], true)
    || ! str_starts_with((string) $connection['database'], 'taskflow_bench_')
    || ! empty($connection['url'])) {
    throw new RuntimeException('Benchmark seeding requires a disposable taskflow_bench_* database on loopback with APP_ENV=local.');
}
if (DB::table('users')->exists()) {
    throw new RuntimeException('Refusing to populate a non-empty database.');
}

// Synthetic credentials only. Low bcrypt cost is for fixture login setup, not app configuration.
$password = password_hash('Local-TaskFlow-Bench-Only!', PASSWORD_BCRYPT, ['cost' => 4]);
DB::transaction(function () use ($password): void {
    DB::insert("INSERT INTO users (id,name,email,password,email_verified_at,created_at,updated_at)
        SELECT i, 'Benchmark user '||i, 'bench-'||i||'@example.test', ?, now(), now(), now()
        FROM generate_series(1,1000) AS i", [$password]);

    DB::unprepared("INSERT INTO workspaces (id,owner_id,name,slug,created_at,updated_at)
        SELECT w, CASE WHEN w=1 THEN 1 ELSE 401+(w-2)*30 END, 'Benchmark workspace '||w, 'benchmark-'||w, now(), now()
        FROM generate_series(1,21) AS w;

        INSERT INTO workspace_members (workspace_id,user_id,role,created_at,updated_at)
        SELECT CASE WHEN i<=400 THEN 1 ELSE 2+(i-401)/30 END, i,
            CASE WHEN i=1 OR (i>=401 AND (i-401)%30=0) THEN 'admin' ELSE 'member' END, now(), now()
        FROM generate_series(1,1000) AS i;

        INSERT INTO projects (id,workspace_id,created_by,name,created_at,updated_at)
        SELECT j, CASE WHEN j<=24 THEN 1 ELSE 2+(j-25)/8 END,
            CASE WHEN j<=24 THEN 1 ELSE 401+((j-25)/8)*30 END, 'Benchmark project '||j, now(), now()
        FROM generate_series(1,184) AS j;

        INSERT INTO project_members (workspace_id,project_id,user_id,role,created_at,updated_at)
        SELECT p.workspace_id,p.id,m.user_id,CASE WHEN m.role='admin' THEN 'manager' ELSE 'member' END,now(),now()
        FROM projects p JOIN workspace_members m ON m.workspace_id=p.workspace_id;

        INSERT INTO tasks (project_id,created_by,assigned_to,title,priority,status,due_date,position,completed_at,archived_at,created_at,updated_at)
        SELECT p.id,p.created_by,p.created_by+((x-1)%CASE WHEN p.workspace_id=1 THEN 400 ELSE 30 END),
            'Benchmark task '||x,
            CASE WHEN x%7=0 THEN 'HIGH' ELSE 'MEDIUM' END,
            (ARRAY['TODO','IN_PROGRESS','IN_REVIEW','DONE'])[1+x%4],
            CASE WHEN x%9=0 THEN NULL ELSE current_date+(x%90-45) END,
            x*1024,CASE WHEN x%4=3 THEN now() ELSE NULL END,
            CASE WHEN x%21=0 THEN now() ELSE NULL END, now(),now()
        FROM projects p CROSS JOIN LATERAL generate_series(1, CASE WHEN p.workspace_id=1 THEN 1500 ELSE 150 END) AS x;

        INSERT INTO activity_logs (workspace_id,actor_id,project_id,subject_type,subject_id,action,created_at)
        SELECT p.workspace_id,p.created_by,t.project_id,'task',t.id, action,now()
        FROM tasks t JOIN projects p ON p.id=t.project_id CROSS JOIN (VALUES ('Task created'),('Task assigned')) a(action);

        INSERT INTO notifications (id,type,notifiable_type,notifiable_id,data,created_at,updated_at)
        SELECT md5('benchmark:'||t.id)::uuid, 'taskflow.task-details', 'App\\Models\\User', t.assigned_to,
            json_build_object('workspace',p.workspace_id,'project',p.id,'task',t.id)::text,now()-(t.id%300)*interval '1 minute',now()
        FROM tasks t JOIN projects p ON p.id=t.project_id;

        SELECT setval(pg_get_serial_sequence('users','id'),1000);
        SELECT setval(pg_get_serial_sequence('workspaces','id'),21);
        SELECT setval(pg_get_serial_sequence('projects','id'),184);");
});
DB::statement('ANALYZE');
foreach (['users', 'workspaces', 'projects', 'project_members', 'tasks', 'activity_logs', 'notifications'] as $table) {
    printf("%s: %d\n", $table, DB::table($table)->count());
}
