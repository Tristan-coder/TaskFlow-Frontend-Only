import { Head, Link } from '@inertiajs/react';
import {
    Badge,
    Field,
    PageShell,
    Pagination,
    Panel,
    Submit,
    TextArea,
    workspacePath,
} from '@/components/taskflow/ui';
import type { Page, RecordInfo } from '@/components/taskflow/ui';
export default function Workspaces({ workspaces }: { workspaces: Page<RecordInfo> }) {
    return (
        <>
            <Head title="Workspaces" />
            <PageShell
                eyebrow="TaskFlow / Teams"
                title="Your workspaces"
                detail="Create a workspace or pick one to see its projects and progress."
            >
                <div className="grid gap-5 xl:grid-cols-[1.7fr_1fr]">
                    <Panel title="Workspace directory">
                        {workspaces.data.length === 0 && (
                            <p className="text-sm text-muted-foreground">
                                No workspaces yet. Create one or accept a teammate’s invitation.
                            </p>
                        )}
                        <div className="grid gap-3 sm:grid-cols-2">
                            {workspaces.data.map((w) => (
                                <Link
                                    className="grid gap-2 rounded-xl border p-4 hover:bg-muted"
                                    key={w.id}
                                    href={workspacePath(w.id)}
                                >
                                    <strong>{w.name}</strong>
                                    <span className="text-sm text-muted-foreground">
                                        {w.description || 'Team workspace'}
                                    </span>
                                    {w.archived_at && <Badge>Archived</Badge>}
                                </Link>
                            ))}
                        </div>
                        <Pagination page={workspaces} />
                    </Panel>
                    <Panel title="New workspace">
                        <Submit action="/workspaces" label="Create workspace">
                            <Field label="Workspace name" name="name" maxLength={100} required />
                            <TextArea label="Description" name="description" maxLength={4000} />
                        </Submit>
                    </Panel>
                </div>
            </PageShell>
        </>
    );
}
