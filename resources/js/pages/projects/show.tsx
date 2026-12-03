import { Head, Link } from '@inertiajs/react';
import { Board } from '@/components/taskflow/board';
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
    Submit,
    TextArea,
    statuses,
    workspacePath,
} from '@/components/taskflow/ui';
import type { Log, Named, Page, RecordInfo, Status, Task } from '@/components/taskflow/ui';
import { VersionedForm } from '@/components/taskflow/versioned-form';
import { MemberPicker } from '@/components/taskflow/member-picker';
import type { MemberOptions } from '@/components/taskflow/member-picker';
export default function ProjectPage({
    workspace,
    project,
    columns,
    filters,
    canWrite,
    canManage,
    canArchive,
    archivedTasks,
    members,
    boardMembers,
    eligible,
    activity,
}: {
    workspace: Named;
    project: RecordInfo & { board_version: number; version: number };
    columns: Record<Status, Page<Task>>;
    filters: { search: string; priority: string };
    canWrite: boolean;
    canManage: boolean;
    canArchive: boolean;
    archivedTasks: Page<Pick<Task, 'id' | 'title'>>;
    members: Pick<Page<Named & { role: string }>, 'data' | 'prev_page_url' | 'next_page_url'>;
    boardMembers: Named[];
    eligible: MemberOptions | null;
    activity: Log[];
}) {
    const home = workspacePath(workspace.id);
    const base = home + '/projects/' + project.id;
    const reorder =
        canWrite &&
        !filters.search &&
        !filters.priority &&
        statuses.every((s) => columns[s].total === columns[s].data.length);
    return (
        <>
            <Head title={project.name} />
            <PageShell
                eyebrow={workspace.name + ' / Project'}
                title={project.name}
                detail={project.archived_at ? 'Archived project. Tasks are read-only.' : project.description}
                actions={<ActionLink href={home}>Workspace</ActionLink>}
            >
                <Panel title="Kanban board">
                    <FilterForm action={base}>
                        <Field label="Search tasks" name="search" value={filters.search} maxLength={100} />
                        <Select label="Priority" name="priority" value={filters.priority}>
                            <option value="">All priorities</option>
                            {['LOW', 'MEDIUM', 'HIGH', 'URGENT'].map((priority) => (
                                <option key={priority}>{priority}</option>
                            ))}
                        </Select>
                    </FilterForm>
                    {canWrite && !reorder && (
                        <p className="mb-3 text-sm text-muted-foreground">
                            You can change a task’s status here. Dragging and reordering are available when
                            all columns are visible without filters or pagination.
                        </p>
                    )}
                    <Board
                        base={base}
                        version={project.board_version}
                        columns={columns}
                        members={boardMembers}
                        canMove={canWrite}
                        canReorder={reorder}
                    />
                </Panel>
                <div className="mt-5 grid gap-5 xl:grid-cols-3">
                    {canWrite && (
                        <Panel title="New task">
                            <Submit
                                action={base + '/tasks'}
                                label="Create task"
                                success="Task created."
                                reset
                            >
                                <Field name="title" label="Task title" maxLength={140} required />
                                <TextArea name="description" label="Description" maxLength={10000} />
                                <Select label="Priority" name="priority" value="MEDIUM">
                                    {['LOW', 'MEDIUM', 'HIGH', 'URGENT'].map((p) => (
                                        <option key={p}>{p}</option>
                                    ))}
                                </Select>
                                <Field name="due_date" label="Due date" type="date" />
                            </Submit>
                        </Panel>
                    )}
                    <Panel title="Project members">
                        <ul className="mb-3 grid gap-2">
                            {members.data.map((m) => (
                                <li key={m.id} className="grid gap-2 border-b pb-2">
                                    <div className="flex gap-2">
                                        <strong className="text-sm">{m.name}</strong>
                                        <Badge>{m.role}</Badge>
                                    </div>
                                    {canManage && (m.role !== 'manager' || canArchive) && (
                                        <Submit
                                            action={base + '/members'}
                                            method="delete"
                                            label={'Remove ' + m.name}
                                            confirmMessage={
                                                'Remove ' +
                                                m.name +
                                                ' from this project? Their task assignments in this project will be cleared.'
                                            }
                                        >
                                            <input type="hidden" name="user_id" value={m.id} />
                                        </Submit>
                                    )}
                                </li>
                            ))}
                        </ul>
                        <Pagination page={members} label="Project roster pages" />
                        {canManage && eligible && (
                            <Submit action={base + '/members'} label="Save project membership">
                                <MemberPicker
                                    key={base}
                                    endpoint={home + '/member-options?project_id=' + project.id}
                                    initial={eligible}
                                    label="Workspace teammate"
                                />
                                <Select label="Project role" name="role">
                                    <option value="member">Member</option>
                                    {canArchive && <option value="manager">Manager</option>}
                                </Select>
                            </Submit>
                        )}
                    </Panel>
                    <Panel title="Project activity">
                        <ActivityList rows={activity} />
                    </Panel>
                    {canManage && (
                        <Panel title="Project settings">
                            <VersionedForm record={project} action={base} label="Save project">
                                {(snapshot) => (
                                    <>
                                        <Field
                                            name="name"
                                            label="Project name"
                                            value={snapshot.name}
                                            maxLength={100}
                                            required
                                        />
                                        <TextArea
                                            name="description"
                                            label="Description"
                                            value={snapshot.description}
                                            maxLength={4000}
                                        />
                                    </>
                                )}
                            </VersionedForm>
                        </Panel>
                    )}
                    {canArchive && (
                        <Panel title="Project archive">
                            <Submit
                                action={base + (project.archived_at ? '/restore' : '/archive')}
                                label={project.archived_at ? 'Restore project' : 'Archive project'}
                            />
                        </Panel>
                    )}
                    <Panel title="Archived tasks">
                        {archivedTasks.data.length ? (
                            <ul className="grid gap-2">
                                {archivedTasks.data.map((t) => (
                                    <li key={t.id}>
                                        <Link className="text-sm underline" href={base + '/tasks/' + t.id}>
                                            {t.title}
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        ) : (
                            <p className="text-sm text-muted-foreground">No archived tasks.</p>
                        )}
                        <Pagination page={archivedTasks} />
                    </Panel>
                </div>
            </PageShell>
        </>
    );
}
