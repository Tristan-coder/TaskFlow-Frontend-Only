<?php

declare(strict_types=1);

use App\Models\User;
use App\Queries\Tenant;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$config = config('database.connections.pgsql');
if (! $app->environment('local') || config('database.default') !== 'pgsql'
    || ! in_array($config['host'], ['127.0.0.1', 'localhost'], true)
    || ! str_starts_with((string) $config['database'], 'taskflow_bench_')
    || ! empty($config['url'])) {
    throw new RuntimeException('Run this check on an isolated seeded taskflow_bench_* database.');
}
$actor = User::query()->where('email', 'bench-1@example.test')->firstOrFail();
$tenant = app(Tenant::class);
$peer = new PDO("pgsql:host={$config['host']};port={$config['port']};dbname={$config['database']}", $config['username'], $config['password']);
$peer->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

function verifyLockConflict(PDO $peer, string $statement): void
{
    $peer->beginTransaction();
    try {
        $peer->query($statement)->fetchColumn();
        throw new RuntimeException('A conflicting lock was acquired.');
    } catch (PDOException $exception) {
        if ($exception->getCode() !== '55P03') {
            throw $exception;
        }
    } finally {
        $peer->rollBack();
    }
}

DB::beginTransaction();
try {
    $workspace = $tenant->workspaceForProjectWrite($actor, 1);
    $tenant->project($actor, $workspace, 1, true);

    $peer->beginTransaction();
    try {
        if ((int) $peer->query('SELECT id FROM workspaces WHERE id = 1 FOR SHARE NOWAIT')->fetchColumn() !== 1
            || (int) $peer->query('SELECT id FROM projects WHERE workspace_id = 1 AND id = 2 FOR UPDATE NOWAIT')->fetchColumn() !== 2) {
            throw new RuntimeException('Peer workspace or project missing.');
        }
    } finally {
        $peer->rollBack();
    }
    verifyLockConflict($peer, 'SELECT id FROM projects WHERE workspace_id = 1 AND id = 1 FOR UPDATE NOWAIT');
    verifyLockConflict($peer, 'SELECT id FROM workspaces WHERE id = 1 FOR UPDATE NOWAIT');
} finally {
    DB::rollBack();
}
echo "Separate PostgreSQL connections verified: another project can proceed, the same project serializes, and workspace-wide permission/archive writes wait.\n";
