import { useEffect, useId, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { Named } from './ui';
import { Select } from './ui';

export type MemberOptions = { data: Named[]; page: number; more: boolean };

export function MemberPicker({
    endpoint,
    initial,
    label,
    initialAssignee,
    allowUnassigned = false,
}: {
    endpoint: string;
    initial: MemberOptions;
    label: string;
    initialAssignee?: Named | null;
    allowUnassigned?: boolean;
}) {
    const searchId = useId();
    const [query, setQuery] = useState('');
    const [applied, setApplied] = useState('');
    const [results, setResults] = useState<MemberOptions | null>(null);
    const [failure, setFailure] = useState('');
    const [busy, setBusy] = useState(false);
    const request = useRef<AbortController | null>(null);
    const [selectedMember, setSelectedMember] = useState<Named | null>(initialAssignee ?? null);
    const page = results ?? initial;
    const choices =
        selectedMember && !page.data.some((member) => member.id === selectedMember.id)
            ? [selectedMember, ...page.data]
            : page.data;

    useEffect(() => () => request.current?.abort(), []);

    async function load(search: string, target: number) {
        if (request.current) return;
        const abort = new AbortController();
        request.current = abort;
        setBusy(true);
        setFailure('');

        const url = new URL(endpoint, location.origin);
        url.searchParams.set('search', search.trim());
        url.searchParams.set('page', String(target));
        try {
            const response = await fetch(url, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
                signal: abort.signal,
            });
            if (!response.ok) {
                setFailure(
                    response.status === 429
                        ? 'Too many searches. Wait a minute and try again.'
                        : 'Could not load teammates. Check your access or try again.',
                );
                return;
            }
            const data = (await response.json()) as MemberOptions;
            setResults(data);
            setApplied(search.trim());
        } catch {
            if (!abort.signal.aborted)
                setFailure('Could not load teammates. Check your connection and try again.');
        } finally {
            if (!abort.signal.aborted) {
                request.current = null;
                setBusy(false);
            }
        }
    }

    return (
        <div className="grid min-w-0 gap-2" aria-busy={busy}>
            <Label htmlFor={searchId}>Find a teammate by name</Label>
            <div className="flex min-w-0 flex-wrap gap-2">
                <Input
                    id={searchId}
                    className="min-w-28 flex-1"
                    type="search"
                    value={query}
                    maxLength={100}
                    onChange={(event) => setQuery(event.target.value)}
                    onKeyDown={(event) => {
                        if (event.key === 'Enter' && !event.nativeEvent.isComposing) {
                            event.preventDefault();
                            void load(query, 1);
                        }
                    }}
                />
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    disabled={busy}
                    onClick={() => void load(query, 1)}
                >
                    {busy ? 'Loading…' : 'Find teammates'}
                </Button>
            </div>
            {failure && (
                <p role="alert" className="text-sm text-red-700 dark:text-red-400">
                    {failure}
                </p>
            )}
            <p role="status" className="text-xs text-muted-foreground">
                {page.data.length
                    ? `Page ${page.page}: ${page.data.length} teammate ${page.data.length === 1 ? 'option' : 'options'}`
                    : 'No eligible teammates found on this page.'}
            </p>
            <Select
                label={label}
                name="user_id"
                required={!allowUnassigned}
                selected={selectedMember ? String(selectedMember.id) : ''}
                onSelect={(value) =>
                    setSelectedMember(choices.find((member) => String(member.id) === value) ?? null)
                }
            >
                <option value="">{allowUnassigned ? 'Unassigned' : 'Select teammate'}</option>
                {choices.map((member) => (
                    <option key={member.id} value={member.id}>
                        {member.name}
                    </option>
                ))}
            </Select>
            {(page.page > 1 || page.more) && (
                <div className="flex flex-wrap gap-2" aria-label="Teammate pages">
                    {page.page > 1 && (
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            disabled={busy}
                            onClick={() => void load(applied, page.page - 1)}
                        >
                            Previous teammates
                        </Button>
                    )}
                    {page.more && (
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            disabled={busy}
                            onClick={() => void load(applied, page.page + 1)}
                        >
                            Next teammates
                        </Button>
                    )}
                </div>
            )}
        </div>
    );
}
