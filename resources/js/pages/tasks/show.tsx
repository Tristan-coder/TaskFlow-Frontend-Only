import { Head } from '@inertiajs/react';
import {
    ActionLink,
    ActivityList,
    Badge,
    Field,
    PageShell,
    Pagination,
    Panel,
    Select,
    statusNames,
    Submit,
    TextArea,
    workspacePath,
} from '@/components/taskflow/ui';
import type { Log, Named, Page, Task } from '@/components/taskflow/ui';
import { VersionedForm } from '@/components/taskflow/versioned-form';
import { MemberPicker } from '@/components/taskflow/member-picker';
import type { MemberOptions } from '@/components/taskflow/member-picker';

type Comment = {
    id: number;
    user_id: number;
    body: string;
    name: string;
    updated_at: string;
    version: number;
};
export default function TaskPage({
    workspace,
    project,
    task,
    canWrite,
    canManage,
    actor,
    assignee,
    assignmentOptions,
    comments,
    activity,
}: {
    workspace: Named;
    project: Named;
    task: Task & { description: string | null; archived_at: string | null };
    canWrite: boolean;
    canManage: boolean;
    actor: number;
    assignee: Named | null;
    assignmentOptions: MemberOptions | null;
    comments: Page<Comment>;
    activity: Log[];
}) {
    const projectUrl = workspacePath(workspace.id) + '/projects/' + project.id;
    const url = projectUrl + '/tasks/' + task.id;
    return (
        <>
            <Head title={task.title} />
            <PageShell
                eyebrow={project.name + ' / Task'}
                title={task.title}
                detail={task.archived_at ? 'Archived task.' : null}
                actions={<ActionLink href={projectUrl}>Board</ActionLink>}
            >
                <div className="mb-5 flex flex-wrap gap-2">
                    <Badge>{statusNames[task.status]}</Badge>
                    <Badge>{task.priority}</Badge>
                    <Badge>{task.due_date || 'No due date'}</Badge>
                    <Badge>{assignee?.name || 'Unassigned'}</Badge>
                </div>
                <div className="grid gap-5 xl:grid-cols-[1.6fr_1fr]">
                    <div className="grid content-start gap-5">
                        <Panel title="Task details" key={task.id}>
                            {canWrite ? (
                                <VersionedForm
                                    record={task}
                                    action={url}
                                    label="Save task"
                                    success="Task details saved."
                                >
                                    {(snapshot) => (
                                        <>
                                            <Field
                                                label="Task title"
                                                name="title"
                                                value={snapshot.title}
                                                maxLength={140}
                                                required
                                            />
                                            <TextArea
                                                label="Description"
                                                name="description"
                                                value={snapshot.description}
                                                maxLength={10000}
                                            />
                                            <Select
                                                label="Priority"
                                                name="priority"
                                                value={snapshot.priority}
                                            >
                                                {['LOW', 'MEDIUM', 'HIGH', 'URGENT'].map((p) => (
                                                    <option key={p}>{p}</option>
                                                ))}
                                            </Select>
                                            <Field
                                                label="Due date"
                                                name="due_date"
                                                type="date"
                                                value={snapshot.due_date}
                                            />
                                        </>
                                    )}
                                </VersionedForm>
                            ) : (
                                <p className="whitespace-pre-wrap [overflow-wrap:anywhere] text-sm">
                                    {task.description || 'No description.'}
                                </p>
                            )}
                        </Panel>
                        <Panel title="Comments">
                            {canWrite && (
                                <Submit
                                    action={url + '/comments'}
                                    label="Add comment"
                                    success="Comment posted."
                                    reset
                                >
                                    <TextArea label="Comment" name="body" maxLength={5000} required />
                                </Submit>
                            )}
                            {!comments.data.length && (
                                <p className="mt-3 text-sm text-muted-foreground">No comments yet.</p>
                            )}
                            <ul className="mt-4 grid gap-3">
                                {comments.data.map((c) => (
                                    <li className="grid gap-2 rounded-xl border p-3" key={c.id}>
                                        <div className="text-xs text-muted-foreground">
                                            {c.name} · {new Date(c.updated_at).toLocaleString()}
                                        </div>
                                        <p className="whitespace-pre-wrap [overflow-wrap:anywhere] text-sm">
                                            {c.body}
                                        </p>
                                        {canWrite && c.user_id === actor && (
                                            <details>
                                                <summary className="cursor-pointer text-xs">
                                                    Manage comment
                                                </summary>
                                                <div className="mt-2 grid gap-2">
                                                    <VersionedForm
                                                        record={c}
                                                        action={url + '/comments/' + c.id}
                                                        label="Save comment"
                                                    >
                                                        {(snapshot) => (
                                                            <TextArea
                                                                label="Edit comment"
                                                                name="body"
                                                                value={snapshot.body}
                                                                maxLength={5000}
                                                                required
                                                            />
                                                        )}
                                                    </VersionedForm>
                                                    <Submit
                                                        method="delete"
                                                        action={url + '/comments/' + c.id}
                                                        label="Delete comment"
                                                        confirmMessage="Delete this comment? It cannot be recovered."
                                                    />
                                                </div>
                                            </details>
                                        )}
                                    </li>
                                ))}
                            </ul>
                            <Pagination page={comments} />
                        </Panel>
                    </div>
                    <div className="grid content-start gap-5">
                        {canManage && canWrite && assignmentOptions && (
                            <Panel title="Assignment">
                                <VersionedForm
                                    record={task}
                                    action={url + '/assignee'}
                                    label="Save assignment"
                                    success="Assignment saved."
                                >
                                    {(snapshot) => (
                                        <MemberPicker
                                            endpoint={
                                                workspacePath(workspace.id) +
                                                '/member-options?scope=project&project_id=' +
                                                project.id
                                            }
                                            initial={assignmentOptions}
                                            initialAssignee={
                                                snapshot.assigned_to === assignee?.id ? assignee : null
                                            }
                                            label="Assignee"
                                            allowUnassigned
                                        />
                                    )}
                                </VersionedForm>
                            </Panel>
                        )}
                        <Panel title="Task history">
                            <ActivityList rows={activity} />
                        </Panel>
                        {canManage && (
                            <Panel title="Task archive">
                                <Submit
                                    action={url + (task.archived_at ? '/restore' : '/archive')}
                                    label={task.archived_at ? 'Restore task' : 'Archive task'}
                                />
                            </Panel>
                        )}
                    </div>
                </div>
            </PageShell>
        </>
    );
}
