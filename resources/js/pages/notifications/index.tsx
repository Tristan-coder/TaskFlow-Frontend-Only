import { Head, Link } from '@inertiajs/react';
import { Badge, PageShell, Pagination, Panel, Submit } from '@/components/taskflow/ui';
import type { Page } from '@/components/taskflow/ui';
type Item = {
    id: string;
    title: string;
    kind: string;
    href: string;
    read_at: string | null;
    created_at: string;
};
export default function Notifications({ items }: { items: Page<Item> }) {
    return (
        <>
            <Head title="Notifications" />
            <PageShell
                eyebrow="TaskFlow / Inbox"
                title="Notifications"
                detail="Assignments, task changes, comments, and deadline reminders for your assigned tasks."
            >
                <Panel title="Inbox">
                    {items.data.length ? (
                        <>
                            <Submit
                                action="/notifications/read-all"
                                label="Mark all read"
                                success="All visible notifications marked as read."
                            />
                            <ul className="mt-4 grid gap-3">
                                {items.data.map((n) => (
                                    <li
                                        key={n.id}
                                        className="flex flex-wrap items-center justify-between gap-3 rounded-xl border p-3"
                                    >
                                        <div className="min-w-0 max-w-full">
                                            <Link
                                                className="block font-medium [overflow-wrap:anywhere] hover:underline"
                                                href={n.href}
                                            >
                                                {n.title}
                                            </Link>
                                            <p className="text-xs text-muted-foreground">
                                                {n.kind} · {new Date(n.created_at).toLocaleString()}
                                            </p>
                                        </div>
                                        {!n.read_at ? (
                                            <>
                                                <Badge>Unread</Badge>
                                                <Submit
                                                    action={'/notifications/' + n.id + '/read'}
                                                    method="patch"
                                                    label="Mark read"
                                                />
                                            </>
                                        ) : (
                                            <Badge>Read</Badge>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        </>
                    ) : (
                        <p className="text-sm text-muted-foreground">
                            You’re all caught up. New updates and reminders will appear here.
                        </p>
                    )}
                    <Pagination page={items} />
                </Panel>
            </PageShell>
        </>
    );
}
