import { Head } from '@inertiajs/react';
import {
    ActionLink,
    Badge,
    Field,
    PageShell,
    Pagination,
    Panel,
    Select,
    Submit,
    workspacePath,
} from '@/components/taskflow/ui';
import type { Named, Page } from '@/components/taskflow/ui';
type Member = Named & { role: string };
type Invite = { id: number; email: string; role: string; expires_at: string };
export default function Members({
    workspace,
    members,
    invites,
    canManage,
    role,
}: {
    workspace: Named & { owner_id: number };
    members: Page<Member>;
    invites: Page<Invite> | null;
    canManage: boolean;
    role: string;
}) {
    const base = workspacePath(workspace.id);
    return (
        <>
            <Head title="Workspace members" />
            <PageShell
                eyebrow={workspace.name}
                title="Workspace members"
                actions={<ActionLink href={base}>Overview</ActionLink>}
            >
                <div className="grid gap-5 xl:grid-cols-[1.4fr_1fr]">
                    <Panel title="Team directory">
                        <ul className="grid gap-3">
                            {members.data.map((m) => {
                                const owner = m.id === workspace.owner_id;
                                return (
                                    <li key={m.id} className="rounded-lg border p-3">
                                        <div className="flex items-center gap-2">
                                            <strong>{m.name}</strong>
                                            <Badge>{owner ? 'Owner' : m.role}</Badge>
                                        </div>
                                        {!owner && canManage && (
                                            <div className="mt-3 flex flex-wrap gap-4">
                                                {role === 'owner' && (
                                                    <Submit
                                                        action={base + '/members/' + m.id}
                                                        method="patch"
                                                        label="Save role"
                                                    >
                                                        <Select
                                                            name="role"
                                                            label={'Role for ' + m.name}
                                                            value={m.role}
                                                        >
                                                            <option value="member">Member</option>
                                                            <option value="admin">Administrator</option>
                                                        </Select>
                                                    </Submit>
                                                )}
                                                {(role === 'owner' || m.role !== 'admin') && (
                                                    <Submit
                                                        action={base + '/members/' + m.id}
                                                        method="delete"
                                                        label={'Remove ' + m.name}
                                                        confirmMessage={
                                                            'Remove ' +
                                                            m.name +
                                                            ' from this workspace and clear their task assignments?'
                                                        }
                                                    />
                                                )}
                                            </div>
                                        )}
                                    </li>
                                );
                            })}
                        </ul>
                        <Pagination page={members} label="Team directory pages" />
                    </Panel>
                    {canManage && (
                        <div className="grid gap-5">
                            <Panel title="Invite a teammate">
                                <p className="mb-3 text-sm text-muted-foreground">
                                    A one-use link is sent to the specified address. The recipient must verify
                                    the same email.
                                </p>
                                <Submit
                                    action={base + '/invitations'}
                                    label="Send invitation"
                                    success="Invitation submitted to the mail service."
                                    reset
                                >
                                    <Field
                                        label="Teammate email"
                                        name="email"
                                        type="email"
                                        maxLength={254}
                                        required
                                    />
                                    <Select label="Workspace role" name="role">
                                        <option value="member">Member</option>
                                        {role === 'owner' && <option value="admin">Administrator</option>}
                                    </Select>
                                </Submit>
                            </Panel>
                            <Panel title="Outstanding invitations">
                                {invites?.data.length ? (
                                    <ul className="grid gap-3">
                                        {invites.data.map((i) => (
                                            <li
                                                className="grid gap-2 rounded-lg border p-3 text-sm"
                                                key={i.id}
                                            >
                                                <span className="[overflow-wrap:anywhere]">
                                                    {i.email} · {i.role}
                                                </span>
                                                <span className="text-muted-foreground">
                                                    Expires {new Date(i.expires_at).toLocaleString()}
                                                </span>
                                                <Submit
                                                    action={base + '/invitations/' + i.id + '/revoke'}
                                                    label="Revoke invitation"
                                                    confirmMessage="Revoke this invitation? The existing link will stop working."
                                                />
                                            </li>
                                        ))}
                                    </ul>
                                ) : (
                                    <p className="text-sm text-muted-foreground">
                                        {invites?.total
                                            ? 'No invitations on this page.'
                                            : 'No pending invitations.'}
                                    </p>
                                )}
                                {invites && <Pagination page={invites} label="Invitation pages" />}
                            </Panel>
                        </div>
                    )}
                </div>
            </PageShell>
        </>
    );
}
