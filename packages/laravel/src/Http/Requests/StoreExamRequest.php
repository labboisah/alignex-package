<?php

namespace AlignEx\Laravel\Http\Requests;

use AlignEx\Laravel\Models\Exam;
use Illuminate\Foundation\Http\FormRequest;

class StoreExamRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'question_bank_id' => ['required', 'integer', 'min:1'],
            'title' => ['required', 'string', 'max:255'],
            'category' => ['required', 'in:'.implode(',', Exam::CATEGORIES)],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'duration_minutes' => ['required', 'integer', 'min:1', 'max:1440'],
            'pass_mark' => ['required', 'numeric', 'min:0', 'regex:/^\d+(?:\.\d{1,2})?$/'],
            'timezone' => ['required', 'timezone'],
            'candidate_ids' => ['required', 'array', 'min:1', 'max:1000'],
            'candidate_ids.*' => ['required', 'integer', 'distinct', 'min:1'],
        ];
    }
}
