import {
    DndContext,
    KeyboardSensor,
    PointerSensor,
    useDroppable,
    useSensor,
    useSensors,
} from '@dnd-kit/core';
import type { DragEndEvent } from '@dnd-kit/core';
import { SortableContext, useSortable, verticalListSortingStrategy } from '@dnd-kit/sortable';
import { Link, router } from '@inertiajs/react';
import { GripVertical } from 'lucide-react';
import { useState } from 'react';
import { Badge, Pagination, statusNames, statuses } from './ui';
import type { Named, Page, Status, Task } from './ui';

type Move = (task: Task, status: Status, before?: number) => void;
type Props = {
    base: string;
    version: number;
    columns: Record<Status, Page<Task>>;
    members: Named[];
    canMove: boolean;
    canReorder: boolean;
};
function Card({
    task,
    base,
    canMove,
    canReorder,
    member,
    busy,
    move,
    siblings,
}: {
    task: Task;
    base: string;
    canMove: boolean;
    canReorder: boolean;
    member?: string;
    busy: boolean;
    move: Move;
    siblings: Task[];
}) {
    const sortable = useSortable({ id: task.id, disabled: !canReorder || busy });
    const idx = siblings.findIndex((t) => t.id === task.id);
    const pos = sortable.transform;
    return (
        <li
            ref={sortable.setNodeRef}
            style={{
                transform: pos ? 'translate3d(' + pos.x + 'px,' + pos.y + 'px,0)' : undefined,
                transition: sortable.transition,
            }}
            className={
                'grid min-w-0 gap-2 rounded-xl border bg-card p-3 shadow-sm ' +
                (sortable.isDragging ? 'relative z-10 opacity-80 ring-2 ring-violet-500' : '')
            }
        >
            <div className="flex items-start gap-1">
                <Link
                    className="min-w-0 flex-1 [overflow-wrap:anywhere] text-sm font-semibold hover:underline"
                    href={base + '/tasks/' + task.id}
                >
                    {task.title}
                </Link>
                {canReorder && (
                    <button
                        type="button"
                        disabled={busy}
                        ref={sortable.setActivatorNodeRef}
                        {...sortable.attributes}
                        {...sortable.listeners}
                        className="touch-none rounded p-1 text-muted-foreground hover:bg-muted"
                        aria-label={'Drag ' + task.title}
                    >
                        <GripVertical size={17} />
                    </button>
                )}
            </div>
            <div className="flex flex-wrap items-center gap-2">
                <Badge>{task.priority}</Badge>
                {task.due_date && (
                    <time className="text-xs text-muted-foreground" dateTime={task.due_date}>
                        {task.due_date}
                    </time>
                )}
            </div>
            <p className="truncate text-xs text-muted-foreground">{member || 'Unassigned'}</p>
            {canMove && (
                <details className="text-xs">
                    <summary className="cursor-pointer">
                        {canReorder ? 'Move or reorder' : 'Change status'}
                        <span className="sr-only"> {task.title}</span>
                    </summary>
                    <div className="mt-1 grid gap-1">
                        <select
                            aria-label={'Move ' + task.title + ' to column'}
                            value={task.status}
                            disabled={busy}
                            onChange={(e) => move(task, e.target.value as Status)}
                            className="rounded-md border bg-background p-1"
                        >
                            {statuses.map((s) => (
                                <option key={s} value={s}>
                                    {statusNames[s]}
                                </option>
                            ))}
                        </select>
                        {canReorder && (
                            <div className="flex flex-wrap gap-1">
                                <button
                                    className="rounded border px-2 py-1 disabled:opacity-40"
                                    disabled={busy || idx < 1}
                                    onClick={() => move(task, task.status, siblings[idx - 1]?.id)}
                                >
                                    Move up
                                </button>
                                <button
                                    className="rounded border px-2 py-1 disabled:opacity-40"
                                    disabled={busy || idx >= siblings.length - 1}
                                    onClick={() => move(task, task.status, siblings[idx + 2]?.id)}
                                >
                                    Move down
                                </button>
                            </div>
                        )}
                    </div>
                </details>
            )}
        </li>
    );
}
function Column({
    status,
    page,
    base,
    canMove,
    canReorder,
    members,
    busy,
    move,
}: {
    status: Status;
    page: Page<Task>;
    base: string;
    canMove: boolean;
    canReorder: boolean;
    members: Map<number, string>;
    busy: boolean;
    move: Move;
}) {
    const { setNodeRef, isOver } = useDroppable({ id: status, disabled: !canReorder || busy });
    return (
        <section
            ref={setNodeRef}
            aria-label={statusNames[status]}
            className={
                'min-w-0 rounded-xl border bg-muted/35 p-2.5 ' + (isOver ? 'ring-2 ring-violet-400' : '')
            }
        >
            <h3 className="mb-3 flex justify-between gap-2 px-1 text-sm font-semibold">
                <span>{statusNames[status]}</span>
                <span className="text-muted-foreground">{page.total}</span>
            </h3>
            <SortableContext items={page.data.map((t) => t.id)} strategy={verticalListSortingStrategy}>
                <ul className="grid min-h-24 grid-cols-1 content-start gap-2">
                    {page.data.map((t) => (
                        <Card
                            key={t.id}
                            task={t}
                            base={base}
                            member={members.get(t.assigned_to ?? 0)}
                            canMove={canMove}
                            canReorder={canReorder}
                            move={move}
                            siblings={page.data}
                            busy={busy}
                        />
                    ))}
                </ul>
            </SortableContext>
            {!page.data.length && (
                <p className="px-1 text-xs text-muted-foreground">No tasks in this column.</p>
            )}
            <Pagination page={page} />
        </section>
    );
}
export function Board({ base, version, columns, members, canMove, canReorder }: Props) {
    const [busy, setBusy] = useState(false);
    const [message, setMessage] = useState('');
    const sensors = useSensors(
        useSensor(PointerSensor, { activationConstraint: { distance: 6 } }),
        useSensor(KeyboardSensor),
    );
    const people = new Map(members.map((m) => [m.id, m.name]));
    async function move(task: Task, status: Status, before?: number) {
        if (busy || !canMove || before === task.id || (!canReorder && status === task.status)) return;
        setBusy(true);
        setMessage('');
        try {
            const raw = document.cookie
                .split('; ')
                .find((c) => c.startsWith('XSRF-TOKEN='))
                ?.slice('XSRF-TOKEN='.length);
            const reply = await fetch(base + '/tasks/' + task.id + '/move', {
                method: 'PATCH',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': raw ? decodeURIComponent(raw) : '',
                },
                body: JSON.stringify({
                    status,
                    before: before ?? null,
                    version: task.version,
                    board_version: version,
                }),
            });
            setMessage(
                reply.ok
                    ? task.title + ' moved to ' + statusNames[status] + '.'
                    : reply.status === 409
                      ? 'The board changed. Latest version loaded. Try again.'
                      : 'Move could not be saved. No local changes were applied.',
            );
            router.reload({ onFinish: () => setBusy(false) });
        } catch {
            setMessage('Connection lost. Refresh the board before retrying.');
            setBusy(false);
        }
    }
    function onDragEnd({ active, over }: DragEndEvent) {
        if (!canReorder || !over || active.id === over.id) return;
        const tasks = statuses.flatMap((s) => columns[s].data);
        const source = tasks.find((t) => t.id === active.id);
        if (!source) return;
        const target = tasks.find((t) => t.id === over.id);
        if (target) {
            const rows = columns[target.status].data;
            const si = rows.findIndex((t) => t.id === source.id);
            const ti = rows.findIndex((t) => t.id === target.id);
            void move(source, target.status, si >= 0 && si < ti ? rows[ti + 1]?.id : target.id);
        } else if (statuses.some((s) => s === over.id)) {
            void move(source, over.id as Status);
        }
    }
    return (
        <div aria-busy={busy}>
            <p className="mb-3 text-sm text-muted-foreground" role="status">
                {busy ? 'Saving board…' : message}
            </p>
            <DndContext sensors={sensors} onDragEnd={onDragEnd}>
                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    {statuses.map((s) => (
                        <Column
                            key={s}
                            status={s}
                            page={columns[s]}
                            base={base}
                            members={people}
                            canMove={canMove}
                            canReorder={canReorder}
                            busy={busy}
                            move={(...args) => void move(...args)}
                        />
                    ))}
                </div>
            </DndContext>
        </div>
    );
}
