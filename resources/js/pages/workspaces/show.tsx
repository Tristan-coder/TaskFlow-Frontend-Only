import { Head, Link } from '@inertiajs/react';
import {
    ActionLink,
    ActivityList,
    Badge,
    Field,
    FilterForm,
    PageShell,
    Pagination,
    Panel,
    Select,
    statusNames,
    statuses,
    Submit,
    TextArea,
    workspacePath,
} from '@/components/taskflow/ui';
import type { Log, Page, RecordInfo, Status, Task } from '@/components/taskflow/ui';
type Project = RecordInfo & { total: number; done: number };
type Metrics = {
    projects: number;
    tasks: number;
    done: number;
    overdue: number;
    assigned: number;
    statuses: Record<Status, number>;
};
export default function Workspace({
    workspace,
    projects,
    mine,
    metrics,
    canManage,
    isOwner,
    activity,
    search,
    state,
    view,
    taskState,
}: {
    workspace: RecordInfo;
    projects: Page<Project> | null;
    mine: Page<Task & { project_id: number }> | null;
    metrics: Metrics | null;
    canManage: boolean;
    isOwner: boolean;
    activity: Log[];
    search: string;
    state: string;
    view: string;
    taskState: 'active' | 'completed';
}) {
    const base = workspacePath(workspace.id);
    const my = view === 'mine';
    return (
        <>
            <Head title={my ? 'My tasks' : workspace.name} />
            <PageShell
                eyebrow="TaskFlow / Workspace"
                title={my ? 'My tasks' : workspace.name}
                detail={
                    workspace.archived_at
                        ? 'This workspace is archived and read-only.'
                        : workspace.description
                }
                actions={
                    <>
                        <ActionLink href={my ? base : base + '/my-tasks'}>
                            {my ? 'Overview' : 'My tasks'}
                        </ActionLink>
                        <ActionLink href={base + '/members'}>Members</ActionLink>
                        {isOwner && <ActionLink href={base + '/settings'}>Settings</ActionLink>}
                    </>
                }
            >
                {!my && metrics && (
                    <div className="mb-6 grid grid-cols-2 gap-3 sm:grid-cols-5">
                        {(
                            [
                                ['Projects', metrics.projects],
                                ['Tasks', metrics.tasks],
                                ['Completed', metrics.done],
                                ['Overdue', metrics.overdue],
                                ['Assigned to me', metrics.assigned],
                            ] as const
                        ).map(([label, count]) => (
                            <div key={label} className="rounded-xl border bg-card p-4">
                                <p className="text-xs font-medium text-muted-foreground">{label}</p>
                                <p className="mt-1 text-2xl font-semibold">{count}</p>
                            </div>
                        ))}
                    </div>
                )}
                {!my && metrics && (
                    <div className="mb-6 flex flex-wrap gap-2">
                        {statuses.map((s) => (
                            <Badge key={s}>
                                {statusNames[s]} · {metrics.statuses[s]}
                            </Badge>
                        ))}
                    </div>
                )}
                <div className="grid gap-5 xl:grid-cols-[1.65fr_1fr]">
                    {my && mine ? (
                        <Panel title="Assigned to you">
                            <nav className="mb-4 flex flex-wrap gap-2" aria-label="Assignment status">
                                {(['active', 'completed'] as const).map((status) => (
                                    <Link
                                        key={status}
                                        href={base + '/my-tasks?task_state=' + status}
                                        aria-current={taskState === status ? 'page' : undefined}
                                        className={
                                            'rounded-lg border px-3 py-2 text-sm ' +
                                            (taskState === status
                                                ? 'bg-muted font-semibold'
                                                : 'hover:bg-muted')
                                        }
                                    >
                                        {status === 'active' ? 'Active' : 'Completed'}
                                    </Link>
                                ))}
                            </nav>
                            {!mine.data.length && (
                                <p className="text-sm text-muted-foreground">
                                    {taskState === 'completed'
                                        ? 'No completed assignments.'
                                        : 'No active assignments.'}
                                </p>
                            )}
                            <ul className="grid gap-2">
                                {mine.data.map((t) => (
                                    <li key={t.id} className="rounded-lg border p-3">
                                        <Link
                                            className="block font-medium [overflow-wrap:anywhere] hover:underline"
                                            href={base + '/projects/' + t.project_id + '/tasks/' + t.id}
                                        >
                                            {t.title}
                                        </Link>
                                        <p className="text-sm text-muted-foreground">
                                            {statusNames[t.status]} · {t.priority} ·{' '}
                                            {t.due_date || 'No due date'}
                                        </p>
                                    </li>
                                ))}
                            </ul>
                            <Pagination page={mine} />
                        </Panel>
                    ) : projects ? (
                        <Panel title="Projects">
                            <FilterForm action={base}>
                                <Field label="Search projects" name="search" value={search} maxLength={100} />
                                <Select label="Show" name="state" value={state}>
                                    <option value="active">Active</option>
                                    <option value="archived">Archived</option>
                                </Select>
                            </FilterForm>
                            {!projects.data.length && (
                                <p className="text-sm text-muted-foreground">
                                    No projects match. Private projects are visible only to authorized
                                    teammates.
                                </p>
                            )}
                            <ul className="grid gap-3">
                                {projects.data.map((p) => (
                                    <li key={p.id}>
                                        <Link
                                            className="block rounded-xl border p-3 hover:bg-muted"
                                            href={base + '/projects/' + p.id}
                                        >
                                            <strong>{p.name}</strong>
                                            <p className="text-sm text-muted-foreground">
                                                {p.description || 'No description'} · {p.done}/{p.total}{' '}
                                                completed
                                            </p>
                                            <progress
                                                className="mt-2 h-2 w-full accent-violet-600"
                                                aria-label={p.name + ' progress'}
                                                value={p.done}
                                                max={p.total || 1}
                                            />
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                            <Pagination page={projects} />
                        </Panel>
                    ) : null}
                    <div className="grid content-start gap-5">
                        {!my && canManage && (
                            <Panel title="New project">
                                <Submit action={base + '/projects'} label="Create project">
                                    <Field label="Project name" name="name" maxLength={100} required />
                                    <TextArea label="Description" name="description" maxLength={4000} />
                                </Submit>
                            </Panel>
                        )}
                        <Panel title="Recent activity">
                            <ActivityList rows={activity} />
                        </Panel>
                    </div>
                </div>
            </PageShell>
        </>
    );
}
