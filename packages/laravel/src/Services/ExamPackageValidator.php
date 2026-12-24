<?php

namespace AlignEx\Laravel\Services;

use AlignEx\Laravel\Models\Exam;
use AlignEx\Laravel\Models\Question;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ExamPackageValidator
{
    /**
     * @param  array<string, mixed>  $package
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(array $package): array
    {
        $validator = Validator::make($package, [
            'contract_version' => ['required', 'in:alignex.exam-package.v1'],
            'package_id' => ['required', 'string', 'max:100'],
            'revision' => ['required', 'integer', 'min:1'],
            'exam' => ['required', 'array'],
            'exam.external_id' => ['required', 'string', 'max:100'],
            'exam.title' => ['required', 'string', 'max:255'],
            'exam.category' => ['required', 'in:'.implode(',', Exam::CATEGORIES)],
            'exam.delivery_mode' => ['required', 'in:online'],
            'exam.starts_at' => ['required', 'date'],
            'exam.ends_at' => ['required', 'date', 'after:exam.starts_at'],
            'exam.duration_minutes' => ['required', 'integer', 'min:1', 'max:1440'],
            'exam.attempt_limit' => ['required', 'in:1'],
            'exam.pass_mark' => ['required', 'numeric', 'min:0', 'regex:/^\d+(?:\.\d{1,2})?$/'],
            'exam.timezone' => ['nullable', 'timezone'],
            'candidates' => ['required', 'array', 'min:1', 'max:1000'],
            'candidates.*' => ['required', 'array'],
            'candidates.*.external_id' => ['required', 'string', 'max:100'],
            'candidates.*.candidate_number' => ['required', 'string', 'max:100'],
            'candidates.*.first_name' => ['required', 'string', 'max:100'],
            'candidates.*.last_name' => ['required', 'string', 'max:100'],
            'candidates.*.email' => ['nullable', 'email', 'max:255'],
            'candidates.*.phone' => ['nullable', 'string', 'max:30'],
            'candidates.*.paper' => ['required', 'array', 'min:1'],
            'candidates.*.paper.*' => ['required', 'array'],
            'candidates.*.paper.*.question_external_id' => ['required', 'string', 'max:100'],
            'candidates.*.paper.*.question_order' => ['required', 'integer', 'min:1'],
            'candidates.*.paper.*.option_order' => ['sometimes', 'array', 'max:26'],
            'candidates.*.paper.*.option_order.*' => ['required', 'string', 'max:100'],
            'questions' => ['required', 'array', 'min:1', 'max:500'],
            'questions.*' => ['required', 'array'],
            'questions.*.external_id' => ['required', 'string', 'max:100'],
            'questions.*.question_type' => ['required', 'in:'.implode(',', Question::TYPES)],
            'questions.*.prompt' => ['required', 'string'],
            'questions.*.marks' => ['required', 'numeric', 'min:0', 'regex:/^\d+(?:\.\d{1,2})?$/'],
            'questions.*.options' => ['sometimes', 'array', 'max:26'],
            'questions.*.options.*' => ['required', 'array'],
            'questions.*.options.*.external_id' => ['required', 'string', 'max:100'],
            'questions.*.options.*.text' => ['required', 'string'],
            'questions.*.options.*.is_correct' => ['required', 'boolean'],
        ]);

        $validator->after(function ($validator) use ($package): void {
            $this->rejectUnknownKeys($validator, $package, [
                'contract_version', 'package_id', 'revision', 'package_hash', 'exam', 'candidates', 'questions',
            ], '');
            $this->rejectUnknownKeys($validator, (array) ($package['exam'] ?? []), [
                'external_id', 'title', 'category', 'delivery_mode', 'starts_at', 'ends_at',
                'duration_minutes', 'attempt_limit', 'pass_mark', 'timezone',
            ], 'exam.');
            foreach ((array) ($package['candidates'] ?? []) as $index => $candidate) {
                $this->rejectUnknownKeys($validator, (array) $candidate, [
                    'external_id', 'candidate_number', 'first_name', 'last_name', 'email', 'phone', 'paper',
                ], "candidates.$index.");
                foreach ((array) data_get($candidate, 'paper', []) as $paperIndex => $paperQuestion) {
                    $this->rejectUnknownKeys($validator, (array) $paperQuestion, [
                        'question_external_id', 'question_order', 'option_order',
                    ], "candidates.$index.paper.$paperIndex.");
                }
            }
            foreach ((array) ($package['questions'] ?? []) as $index => $question) {
                $this->rejectUnknownKeys($validator, (array) $question, [
                    'external_id', 'question_type', 'prompt', 'marks', 'options',
                ], "questions.$index.");
                foreach ((array) data_get($question, 'options', []) as $optionIndex => $option) {
                    $this->rejectUnknownKeys($validator, (array) $option, [
                        'external_id', 'text', 'is_correct',
                    ], "questions.$index.options.$optionIndex.");
                }
            }

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $questions = collect($package['questions'])->keyBy('external_id');
            if ($questions->count() !== count($package['questions'])) {
                $validator->errors()->add('questions', 'Question external IDs must be unique within the package.');
            }

            foreach ($questions as $question) {
                $options = collect($question['options'] ?? []);
                if ($options->pluck('external_id')->unique()->count() !== $options->count()) {
                    $validator->errors()->add('questions', 'Option external IDs must be unique within each question.');
                }

                $correctCount = $options->where('is_correct', true)->count();
                if (in_array($question['question_type'], [Question::TYPE_SINGLE_CHOICE, Question::TYPE_TRUE_FALSE], true)
                    && ($options->count() < 2 || $correctCount !== 1)) {
                    $validator->errors()->add('questions', 'Single-choice and true/false questions need at least two options and exactly one correct option.');
                }
                if ($question['question_type'] === Question::TYPE_MULTIPLE_CHOICE
                    && ($options->count() < 2 || $correctCount < 1)) {
                    $validator->errors()->add('questions', 'Multiple-choice questions need at least two options and one correct option.');
                }
            }

            $candidateIds = collect($package['candidates'])->pluck('external_id');
            if ($candidateIds->unique()->count() !== $candidateIds->count()) {
                $validator->errors()->add('candidates', 'Candidate external IDs must be unique within the package.');
            }

            foreach ($package['candidates'] as $candidateIndex => $candidate) {
                $paper = collect($candidate['paper']);
                $questionIds = $paper->pluck('question_external_id');
                $orders = $paper->pluck('question_order');
                if ($questionIds->unique()->count() !== $questionIds->count()
                    || $orders->unique()->count() !== $orders->count()) {
                    $validator->errors()->add("candidates.$candidateIndex.paper", 'Each paper must have unique question IDs and order numbers.');
                }

                foreach ($paper as $paperQuestion) {
                    $question = $questions->get($paperQuestion['question_external_id']);
                    if (! $question) {
                        $validator->errors()->add("candidates.$candidateIndex.paper", 'Every paper question must reference a question in the package.');
                        continue;
                    }

                    $expectedOptions = collect($question['options'] ?? [])->pluck('external_id')->sort()->values();
                    $actualOptions = collect($paperQuestion['option_order'] ?? [])->sort()->values();
                    if ($expectedOptions->isNotEmpty() && $expectedOptions->all() !== $actualOptions->all()) {
                        $validator->errors()->add("candidates.$candidateIndex.paper", 'Option order must include every option for its question exactly once.');
                    }
                }

                $paperMarks = $paper->sum(
                    fn (array $paperQuestion): float => (float) data_get(
                        $questions->get($paperQuestion['question_external_id']),
                        'marks',
                        0,
                    ),
                );
                if ((float) $package['exam']['pass_mark'] > $paperMarks) {
                    $validator->errors()->add("candidates.$candidateIndex.paper", 'The exam pass mark cannot exceed this candidate paper total.');
                }
            }
        });

        return $validator->validate();
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $allowed
     */
    private function rejectUnknownKeys(object $validator, array $data, array $allowed, string $path): void
    {
        foreach (array_diff(array_keys($data), $allowed) as $key) {
            $validator->errors()->add($path.$key, 'This field is not supported by the AlignEx package contract.');
        }
    }
}
