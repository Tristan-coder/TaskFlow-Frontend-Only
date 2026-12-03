import { Fragment, useState } from 'react';
import type { ReactNode } from 'react';
import { Submit } from './ui';

export function VersionedForm<T extends { version: number }>({
    record,
    action,
    label,
    success,
    children,
}: {
    record: T;
    action: string;
    label: string;
    success?: string;
    children: (snapshot: T) => ReactNode;
}) {
    // A validation redirect may carry newer props. Never rebase an unsaved draft implicitly.
    const [draftBase, setDraftBase] = useState<T>();
    const snapshot = draftBase ?? record;
    return (
        <Submit
            action={action}
            label={label}
            method="patch"
            success={success}
            onFieldChange={() => setDraftBase((previous) => previous ?? record)}
            onSaved={() => setDraftBase(undefined)}
        >
            <Fragment key={snapshot.version}>
                <input type="hidden" name="version" value={snapshot.version} />
                {children(snapshot)}
            </Fragment>
        </Submit>
    );
}
