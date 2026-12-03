<?php

namespace App\Actions\TaskFlow;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

final class RecordRevision
{
    /**
     * Save allowlisted fields while the caller holds its tenant write lock.
     *
     * @param  array<string, mixed>  $fields
     */
    public function save(Model $record, int $expected, array $fields): bool
    {
        if ((int) $record->getAttribute('version') !== $expected) {
            throw ValidationException::withMessages(['version' => 'This record changed. Reload and try again.']);
        }

        $record->fill($fields);
        if (! $record->isDirty()) {
            return false;
        }

        $record->setAttribute('version', $expected + 1)->save();

        return true;
    }
}
