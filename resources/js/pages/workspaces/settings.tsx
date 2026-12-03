import { Head } from '@inertiajs/react';
import {
    ActionLink,
    Field,
    PageShell,
    Panel,
    Submit,
    TextArea,
    workspacePath,
} from '@/components/taskflow/ui';
import type { RecordInfo } from '@/components/taskflow/ui';
import { VersionedForm } from '@/components/taskflow/versioned-form';
import { MemberPicker } from '@/components/taskflow/member-picker';
import type { MemberOptions } from '@/components/taskflow/member-picker';
export default function Settings({
    workspace,
    eligible,
}: {
    workspace: RecordInfo & { version: number };
    eligible: MemberOptions | null;
}) {
    const base = workspacePath(workspace.id);
    return (
        <>
            <Head title="Workspace settings" />
            <PageShell
                eyebrow={workspace.name}
                title="Workspace settings"
                actions={<ActionLink href={base}>Overview</ActionLink>}
            >
                <div className="grid gap-5 lg:grid-cols-2">
                    {!workspace.archived_at && (
                        <>
                            <Panel title="Workspace details">
                                <VersionedForm record={workspace} action={base} label="Save workspace">
                                    {(snapshot) => (
                                        <>
                                            <Field
                                                label="Workspace name"
                                                name="name"
                                                value={snapshot.name}
                                                maxLength={100}
                                                required
                                            />
                                            <TextArea
                                                label="Description"
                                                name="description"
                                                value={snapshot.description}
                                                maxLength={4000}
                                            />
                                        </>
                                    )}
                                </VersionedForm>
                            </Panel>
                            <Panel title="Transfer ownership">
                                <p className="mb-3 text-sm text-muted-foreground">
                                    The new owner must be a verified teammate. You will remain an
                                    administrator.
                                </p>
                                {eligible ? (
                                    <Submit
                                        action={base + '/ownership-transfer'}
                                        label="Transfer ownership"
                                        confirmMessage="Transfer workspace ownership to the selected teammate? You will become an administrator."
                                    >
                                        <MemberPicker
                                            key={base}
                                            endpoint={base + '/member-options'}
                                            initial={eligible}
                                            label="New owner"
                                        />
                                        <Field
                                            label="Your password"
                                            name="password"
                                            type="password"
                                            required
                                        />
                                    </Submit>
                                ) : (
                                    <p className="text-sm text-muted-foreground">
                                        Add a verified teammate first.
                                    </p>
                                )}
                            </Panel>
                        </>
                    )}
                    <Panel title="Workspace archive">
                        <p className="mb-3 text-sm text-muted-foreground">
                            Archiving makes the workspace read-only and preserves its data.
                        </p>
                        <Submit
                            action={base + (workspace.archived_at ? '/restore' : '/archive')}
                            label={workspace.archived_at ? 'Restore workspace' : 'Archive workspace'}
                        />
                    </Panel>
                </div>
            </PageShell>
        </>
    );
}
