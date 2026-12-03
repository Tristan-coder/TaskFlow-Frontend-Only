import { Head, Link, usePage } from '@inertiajs/react';
import { ActionLink, Panel, Submit } from '@/components/taskflow/ui';
export default function Invite({ pending }: { pending: boolean }) {
    const { auth } = usePage<{ auth: { user: { id: number } | null } }>().props;
    return (
        <main className="mx-auto mt-14 max-w-lg p-4">
            <Head title="Workspace invitation" />
            <Panel title="Workspace invitation">
                {!pending ? (
                    <p>Open the invitation link from your email to start.</p>
                ) : auth.user ? (
                    <Submit action="/invite/accept" label="Accept invitation" />
                ) : (
                    <div className="grid gap-3">
                        <p>
                            Sign in with the email address that received this invitation, then return here to
                            accept it.
                        </p>
                        <div className="flex gap-2">
                            <ActionLink href="/login">Sign in</ActionLink>
                            <ActionLink href="/register">Create account</ActionLink>
                        </div>
                        <Link href="/invite" className="text-sm underline">
                            Return to invitation
                        </Link>
                    </div>
                )}
            </Panel>
        </main>
    );
}
