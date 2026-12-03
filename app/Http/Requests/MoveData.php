<?php

namespace App\Http\Requests;

use App\Models\Task;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MoveData extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in(Task::STATUSES)],
            'before' => ['nullable', 'integer', 'min:1'],
            'version' => ['required', 'integer', 'min:1'],
            'board_version' => ['required', 'integer', 'min:1'],
        ];
    }
}
