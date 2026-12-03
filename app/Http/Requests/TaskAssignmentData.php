<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class TaskAssignmentData extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'user_id' => ['present', 'nullable', 'integer', 'min:1', 'max:999999999999999999'],
            'version' => ['required', 'integer', 'min:1'],
        ];
    }
}
