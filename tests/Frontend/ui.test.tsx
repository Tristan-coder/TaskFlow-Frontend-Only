import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vitest';
import { Badge, Field, Pagination, statusNames, statuses } from '@/components/taskflow/ui';

afterEach(cleanup);
describe('board vocabulary and form accessibility', () => {
    it('uses a separate human-readable label for each column', () => {
        expect(statuses.map((status) => statusNames[status])).toEqual(['To do', 'In progress', 'In review', 'Done']);
    });
    it('labels date inputs and preserves the saved calendar date', () => {
        render(<Field label="Due date" name="due_date" value="2026-12-05" type="date" />);
        const field = screen.getByLabelText('Due date') as HTMLInputElement;
        expect(field.value).toBe('2026-12-05');
        expect(field.type).toBe('date');
    });
    it('shows text rather than relying on color and hides empty pagination', () => {
        render(<><Badge>HIGH</Badge><Pagination page={{ data: [], total: 0, prev_page_url: null, next_page_url: null }} /></>);
        expect(screen.getByText('HIGH')).toBeDefined();
        expect(screen.queryByRole('navigation')).toBeNull();
    });
});
