<?php

namespace AlignEx\Laravel\Http\Requests;

use AlignEx\Laravel\Models\Question;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateQuestionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $options = collect($this->input('options', []))
            ->filter(fn (mixed $option): bool => is_array($option) && trim((string) ($option['text'] ?? '')) !== '')
            ->all();

        $this->merge(['options' => $options]);
    }

    public function rules(): array
    {
        return [
            'question_type' => ['required', 'in:'.implode(',', Question::TYPES)],
            'prompt' => ['required', 'string', 'max:20000'],
            'marks' => ['required', 'numeric', 'min:0', 'regex:/^\d+(?:\.\d{1,2})?$/'],
            'correct_index' => ['nullable', 'integer', 'min:0', 'max:25'],
            'options' => ['required', 'array', 'min:2', 'max:26'],
            'options.*.external_id' => ['nullable', 'string', 'max:100'],
            'options.*.text' => ['required', 'string', 'max:10000'],
            'options.*.is_correct' => ['sometimes', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $type = $this->input('question_type');
            $options = (array) $this->input('options', []);

            if (in_array($type, [Question::TYPE_SINGLE_CHOICE, Question::TYPE_TRUE_FALSE], true)) {
                $index = $this->input('correct_index');
                if ($index === null || ! array_key_exists((int) $index, $options)) {
                    $validator->errors()->add('correct_index', 'Choose one correct option.');
                }
            }

            if ($type === Question::TYPE_MULTIPLE_CHOICE
                && collect($options)->where('is_correct', '1')->isEmpty()
                && collect($options)->where('is_correct', 1)->isEmpty()
                && collect($options)->where('is_correct', true)->isEmpty()) {
                $validator->errors()->add('options', 'Select at least one correct option.');
            }

            $externalIds = collect($options)->pluck('external_id')->filter();
            if ($externalIds->unique()->count() !== $externalIds->count()) {
                $validator->errors()->add('options', 'Option IDs must be unique within this question.');
            }
        });
    }
}
