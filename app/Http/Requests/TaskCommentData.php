<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class TaskCommentData extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return $this->isMethod('DELETE') ? [] : [
            'body' => ['required', 'string', 'max:5000'],
            'version' => [$this->isMethod('PATCH') ? 'required' : 'prohibited', 'integer', 'min:1'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['body' => 'comment'];
    }
}
