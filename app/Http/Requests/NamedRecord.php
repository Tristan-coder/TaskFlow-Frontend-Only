<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class NamedRecord extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:4000'],
            'version' => [$this->isMethod('PATCH') ? 'required' : 'prohibited', 'integer', 'min:1'],
        ];
    }
}
