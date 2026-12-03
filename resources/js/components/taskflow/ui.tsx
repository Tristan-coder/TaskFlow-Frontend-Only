import { Form, Link, useFormContext } from '@inertiajs/react';
import { Activity, ArrowUpRight, Layers3 } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

export type Named = { id: number; name: string };
export type RecordInfo = Named & { description?: string | null; archived_at?: string | null };
export type Page<T> = {
    data: T[];
    prev_page_url: string | null;
    next_page_url: string | null;
    total: number;
};
export type Log = { id: number; name: string; action: string; created_at: string };
export const statuses = ['TODO', 'IN_PROGRESS', 'IN_REVIEW', 'DONE'] as const;
export const statusNames = {
    TODO: 'To do',
    IN_PROGRESS: 'In progress',
    IN_REVIEW: 'In review',
    DONE: 'Done',
};
export type Status = keyof typeof statusNames;
export type Task = {
    id: number;
    title: string;
    status: Status;
    priority: string;
    version: number;
    due_date: string | null;
    assigned_to: number | null;
};
export const workspacePath = (id: number) => '/w/' + id;

export function PageShell({
    eyebrow,
    title,
    detail,
    actions,
    children,
}: {
    eyebrow: string;
    title: string;
    detail?: string | null;
    actions?: ReactNode;
    children: ReactNode;
}) {
    return (
        <div className="mx-auto w-full max-w-[1500px] p-4 sm:p-7 lg:p-9">
            <header className="mb-8 flex flex-wrap items-end justify-between gap-4">
                <div className="min-w-0 max-w-full">
                    <p className="mb-2 flex items-center gap-2 text-xs font-semibold uppercase tracking-widest text-violet-600 dark:text-violet-400">
                        <Layers3 size={15} />
                        {eyebrow}
                    </p>
                    <h1 className="text-3xl font-semibold tracking-tight [overflow-wrap:anywhere] sm:text-4xl">
                        {title}
                    </h1>
                    {detail && (
                        <p className="mt-2 max-w-2xl text-sm [overflow-wrap:anywhere] text-muted-foreground">
                            {detail}
                        </p>
                    )}
                </div>
                {actions && <div className="flex flex-wrap gap-2">{actions}</div>}
            </header>
            {children}
        </div>
    );
}

export function Panel({
    title,
    children,
    className = '',
}: {
    title: string;
    children: ReactNode;
    className?: string;
}) {
    return (
        <section className={'min-w-0 rounded-2xl border bg-card p-4 shadow-sm sm:p-5 ' + className}>
            <h2 className="mb-4 text-base font-semibold">{title}</h2>
            {children}
        </section>
    );
}
export function ActionLink({ href, children }: { href: string; children: ReactNode }) {
    return (
        <Button variant="outline" size="sm" asChild>
            <Link href={href}>
                {children}
                <ArrowUpRight size={14} />
            </Link>
        </Button>
    );
}
function useFieldStatus(name: string) {
    const id = useId();
    const error = useFormContext<Record<string, string>>()?.errors[name];
    return {
        id,
        error,
        errorId: id + '-error',
        attributes: {
            id,
            name,
            'aria-invalid': error ? (true as const) : undefined,
            'aria-describedby': error ? id + '-error' : undefined,
        },
    };
}

function FieldFrame({
    label,
    field,
    children,
}: {
    label: string;
    field: ReturnType<typeof useFieldStatus>;
    children: ReactNode;
}) {
    return (
        <div className="grid min-w-0 gap-2">
            <Label htmlFor={field.id}>{label}</Label>
            {children}
            {field.error && (
                <p id={field.errorId} className="text-sm text-red-700 dark:text-red-400">
                    {field.error}
                </p>
            )}
        </div>
    );
}

export function Field({
    label,
    name,
    value,
    type = 'text',
    required = false,
    maxLength,
}: {
    label: string;
    name: string;
    value?: string | number | null;
    type?: string;
    required?: boolean;
    maxLength?: number;
}) {
    const field = useFieldStatus(name);
    return (
        <FieldFrame label={label} field={field}>
            <Input
                {...field.attributes}
                type={type}
                defaultValue={value ?? ''}
                required={required}
                maxLength={maxLength}
            />
        </FieldFrame>
    );
}
export function Select({
    label,
    name,
    value,
    selected,
    onSelect,
    children,
    required,
}: {
    label: string;
    name: string;
    value?: string | number;
    selected?: string;
    onSelect?: (value: string) => void;
    children: ReactNode;
    required?: boolean;
}) {
    const field = useFieldStatus(name);
    return (
        <FieldFrame label={label} field={field}>
            <select
                {...field.attributes}
                className="h-9 w-full rounded-md border bg-background px-2 font-normal aria-invalid:border-red-500"
                defaultValue={selected === undefined ? value : undefined}
                value={selected}
                onChange={onSelect ? (event) => onSelect(event.target.value) : undefined}
                required={required}
            >
                {children}
            </select>
        </FieldFrame>
    );
}
export function TextArea({
    label,
    name,
    value,
    required,
    maxLength,
}: {
    label: string;
    name: string;
    value?: string | null;
    required?: boolean;
    maxLength?: number;
}) {
    const field = useFieldStatus(name);
    return (
        <FieldFrame label={label} field={field}>
            <textarea
                {...field.attributes}
                required={required}
                defaultValue={value ?? ''}
                maxLength={maxLength}
                className="min-h-20 w-full rounded-md border bg-background p-2 font-normal aria-invalid:border-red-500"
            />
        </FieldFrame>
    );
}

function FormError({
    errors,
    refresh,
    heading = 'Couldn’t save this form.',
}: {
    errors: string[];
    refresh: boolean;
    heading?: string;
}) {
    const ref = useRef<HTMLDivElement>(null);
    useEffect(() => {
        ref.current?.focus();
    }, []);
    return (
        <div
            ref={ref}
            role="alert"
            tabIndex={-1}
            className="rounded-lg border border-red-300 p-3 text-sm text-red-700 dark:border-red-900 dark:text-red-400"
        >
            <p className="font-semibold">{heading}</p>
            <ul className="mt-1 list-disc pl-4">
                {errors.map((message) => (
                    <li key={message}>{message}</li>
                ))}
            </ul>
            {refresh && (
                <p className="mt-2">
                    Copy any unsaved edits before refreshing.{' '}
                    <button
                        type="button"
                        className="font-medium underline"
                        onClick={() => window.location.reload()}
                    >
                        Reload page
                    </button>
                </p>
            )}
        </div>
    );
}

const requestErrors: Partial<Record<number, string>> = {
    401: 'Sign in again, then retry.',
    403: 'You no longer have permission to make this change.',
    404: 'This item is no longer available.',
    409: 'This item changed. Reload to get the latest version.',
    419: 'Your session expired. Reload before trying again.',
    429: 'Too many attempts. Wait a minute and try again.',
};

export function Submit({
    action,
    method = 'post',
    label,
    children,
    reset = false,
    success = 'Saved.',
    confirmMessage,
    onFieldChange,
    onSaved,
}: {
    action: string;
    method?: 'post' | 'patch' | 'delete';
    label: string;
    children?: ReactNode;
    reset?: boolean;
    success?: string;
    confirmMessage?: string;
    onFieldChange?: () => void;
    onSaved?: () => void;
}) {
    const [failure, setFailure] = useState<{ message: string; refresh: boolean } | null>(null);
    return (
        <Form
            action={action}
            method={method}
            errorBag={method + ':' + action + ':' + label}
            className="grid gap-3"
            options={{ preserveScroll: true }}
            resetOnSuccess={reset}
            disableWhileProcessing
            onChangeCapture={onFieldChange}
            onSuccess={onSaved}
            onBefore={() => !confirmMessage || window.confirm(confirmMessage)}
            onStart={() => setFailure(null)}
            onHttpException={(response) => {
                setFailure({
                    message:
                        requestErrors[response.status] ??
                        'The server could not confirm the save. Check the current record before retrying.',
                    refresh: response.status === 419 || response.status === 409,
                });
                return false;
            }}
            onNetworkError={() => {
                setFailure({
                    message: 'Connection lost. Check whether your change was saved before trying again.',
                    refresh: false,
                });
                return false;
            }}
        >
            {({ processing, errors, wasSuccessful }) => {
                const messages = Array.from(
                    new Set([...Object.values(errors).flat(), ...(failure ? [failure.message] : [])]),
                );
                const refresh = Boolean(errors.version || failure?.refresh);
                return (
                    <>
                        {children}
                        {messages.length > 0 && (
                            <FormError key={messages.join('|')} errors={messages} refresh={refresh} />
                        )}
                        {wasSuccessful && !messages.length && !processing && (
                            <p
                                role="status"
                                className="text-sm font-medium text-emerald-700 dark:text-emerald-400"
                            >
                                {success}
                            </p>
                        )}
                        <Button type="submit" size="sm" className="w-fit" disabled={processing || refresh}>
                            {processing ? 'Working…' : label}
                        </Button>
                    </>
                );
            }}
        </Form>
    );
}
export function FilterForm({ action, children }: { action: string; children: ReactNode }) {
    return (
        <Form
            action={action}
            method="get"
            errorBag={'filter:' + action}
            options={{ preserveState: 'errors', preserveScroll: 'errors' }}
            disableWhileProcessing
            className="mb-4 grid items-end gap-2"
        >
            {({ processing, errors }) => (
                <>
                    <div className="grid items-end gap-2 sm:grid-cols-[1fr_115px_auto]">
                        {children}
                        <Button type="submit" variant="outline" disabled={processing}>
                            {processing ? 'Filtering…' : 'Filter'}
                        </Button>
                    </div>
                    {Object.keys(errors).length > 0 && (
                        <FormError
                            key={Object.values(errors).join('|')}
                            errors={Object.values(errors).flat()}
                            refresh={false}
                            heading="Couldn’t apply the filter."
                        />
                    )}
                </>
            )}
        </Form>
    );
}

export function Pagination<T>({
    page,
    label = 'Pagination',
}: {
    page: Pick<Page<T>, 'prev_page_url' | 'next_page_url'>;
    label?: string;
}) {
    if (!page.prev_page_url && !page.next_page_url) return null;
    return (
        <nav aria-label={label} className="mt-3 flex flex-wrap gap-2">
            {page.prev_page_url && <ActionLink href={page.prev_page_url}>Previous</ActionLink>}
            {page.next_page_url && <ActionLink href={page.next_page_url}>Next</ActionLink>}
        </nav>
    );
}
export function ActivityList({ rows }: { rows: Log[] }) {
    return rows.length ? (
        <ul className="grid gap-3">
            {rows.map((row) => (
                <li key={row.id} className="flex gap-2 border-b pb-3 last:border-b-0">
                    <Activity size={15} className="mt-0.5 shrink-0 text-violet-500" />
                    <div>
                        <p className="text-sm font-medium">{row.action}</p>
                        <p className="text-xs text-muted-foreground">
                            {row.name} · {new Date(row.created_at).toLocaleString()}
                        </p>
                    </div>
                </li>
            ))}
        </ul>
    ) : (
        <p className="text-sm text-muted-foreground">No visible activity yet.</p>
    );
}
export function Badge({ children }: { children: ReactNode }) {
    return (
        <span className="inline-flex rounded-full bg-violet-100 px-2.5 py-1 text-xs font-medium text-violet-800 dark:bg-violet-950 dark:text-violet-200">
            {children}
        </span>
    );
}
