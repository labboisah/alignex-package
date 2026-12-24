<?php

namespace AlignEx\Laravel\Services;

use AlignEx\Laravel\Exceptions\AlignExApiException;
use AlignEx\Laravel\Models\Exam;
use AlignEx\Laravel\Models\ExamAssignment;
use AlignEx\Laravel\Models\ExamPackagePublication;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use UnexpectedValueException;

class ExamPackagePublicationService
{
    public function __construct(
        private readonly AlignExClient $client,
        private readonly CanonicalPackageHasher $hasher,
        private readonly ExamPackageValidator $validator,
    ) {}

    public function publish(Exam $exam, string $tenantKey): ExamPackagePublication
    {
        [$publication, $shouldSend] = DB::transaction(function () use ($exam, $tenantKey): array {
            $lockedExam = Exam::query()
                ->forTenant($tenantKey)
                ->with(['questionBank.questions.options', 'assignments.candidate', 'assignments.paperQuestions.question.options'])
                ->lockForUpdate()
                ->findOrFail($exam->id);

            $latest = ExamPackagePublication::query()
                ->forTenant($tenantKey)
                ->where('exam_id', $lockedExam->id)
                ->orderByDesc('revision')
                ->lockForUpdate()
                ->first();
            if ($latest?->status === 'pending') {
                return [$latest, true];
            }

            $revision = (int) ExamPackagePublication::query()
                ->forTenant($tenantKey)
                ->where('exam_id', $lockedExam->id)
                ->max('revision') + 1;
            $packageId = 'exam-'.$lockedExam->external_id;
            $payload = $this->buildPackage($lockedExam, $tenantKey, $packageId, $revision);
            $this->validator->validate($payload);
            $payload['package_hash'] = $this->hasher->hash($payload);

            if ($latest?->status === 'accepted' && is_array($latest->request_payload)) {
                $previousContent = $latest->request_payload;
                unset($previousContent['revision'], $previousContent['package_hash']);
                $newContent = $payload;
                unset($newContent['revision'], $newContent['package_hash']);

                if (hash_equals($this->hasher->hash($previousContent), $this->hasher->hash($newContent))) {
                    return [$latest, false];
                }
            }

            return [ExamPackagePublication::query()->create([
                'tenant_key' => $tenantKey,
                'exam_id' => $lockedExam->id,
                'package_id' => $packageId,
                'revision' => $revision,
                'content_hash' => $payload['package_hash'],
                'status' => 'pending',
                'request_payload' => $payload,
            ]), true];
        }, 3);

        return $shouldSend ? $this->send($publication) : $publication;
    }

    public function retry(ExamPackagePublication $publication, string $tenantKey): ExamPackagePublication
    {
        $publication = ExamPackagePublication::query()
            ->forTenant($tenantKey)
            ->whereKey($publication->id)
            ->firstOrFail();

        if (! is_array($publication->request_payload)) {
            throw new RuntimeException('This publication has no saved request body to retry.');
        }

        return $this->send($publication);
    }

    /**
     * @return array<string, mixed>
     */
    public function refreshStatus(ExamPackagePublication $publication, string $tenantKey): array
    {
        $publication = ExamPackagePublication::query()
            ->forTenant($tenantKey)
            ->whereKey($publication->id)
            ->firstOrFail();
        $status = $this->client->examPackageStatus($publication->package_id, $publication->revision);

        if (($status['package_id'] ?? null) !== $publication->package_id
            || (int) ($status['revision'] ?? 0) !== $publication->revision
            || ($status['package_hash'] ?? null) !== $publication->content_hash) {
            throw new UnexpectedValueException('AlignEx returned status for a different exam package revision.');
        }

        $publication->forceFill([
            'response' => $status,
            'updated_at' => now(),
        ])->save();

        return $status;
    }

    private function send(ExamPackagePublication $publication): ExamPackagePublication
    {
        if (! is_array($publication->request_payload)) {
            throw new RuntimeException('This publication has no saved request body.');
        }

        try {
            $response = $this->client->publishExamPackage($publication->request_payload);
        } catch (AlignExApiException $exception) {
            $permanentClientError = $exception->status >= 400
                && $exception->status < 500
                && ! in_array($exception->status, [408, 425, 429], true);
            $publication->forceFill([
                'status' => $permanentClientError ? 'rejected' : 'pending',
                'last_error' => mb_substr($exception->getMessage(), 0, 2000),
                'response' => [
                    'http_status' => $exception->status,
                    'body' => $exception->responseBody,
                ],
            ])->save();

            throw $exception;
        } catch (ConnectionException $exception) {
            $publication->forceFill([
                'status' => 'pending',
                'last_error' => mb_substr($exception->getMessage(), 0, 2000),
            ])->save();

            throw $exception;
        }

        if (! in_array($response['status'] ?? null, ['accepted', 'in_progress', 'completed'], true)
            || ($response['package_id'] ?? null) !== $publication->package_id
            || (int) ($response['revision'] ?? 0) !== $publication->revision
            || ($response['package_hash'] ?? null) !== $publication->content_hash) {
            throw new UnexpectedValueException('AlignEx returned an unexpected exam package publication response.');
        }

        $publication->forceFill([
            'status' => 'accepted',
            'alignex_exam_id' => isset($response['exam_id']) ? (string) $response['exam_id'] : null,
            'response' => $response,
            'last_error' => null,
            'published_at' => now(),
        ])->save();

        return $publication->refresh();
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPackage(Exam $exam, string $tenantKey, string $packageId, int $revision): array
    {
        if (! $exam->questionBank
            || $exam->questionBank->tenant_key !== $tenantKey
            || $exam->questionBank->status !== 'active') {
            throw new RuntimeException('The exam question bank is inactive or does not belong to the active tenant.');
        }

        $assignments = ExamAssignment::query()
            ->forTenant($tenantKey)
            ->where('exam_id', $exam->id)
            ->with(['candidate', 'paperQuestions.question.options'])
            ->orderBy('id')
            ->get();
        $questionsById = collect();

        foreach ($assignments as $assignment) {
            if ($assignment->candidate->tenant_key !== $tenantKey || $assignment->candidate->status !== 'active') {
                throw new RuntimeException('An assigned candidate is inactive or does not belong to the active tenant.');
            }

            foreach ($assignment->paperQuestions as $paperQuestion) {
                if ($paperQuestion->question->tenant_key !== $tenantKey
                    || $paperQuestion->question->question_bank_id !== $exam->question_bank_id
                    || $paperQuestion->question->status !== 'approved') {
                    throw new RuntimeException('An assigned question is not approved or does not belong to this exam and tenant.');
                }
                $questionsById->put($paperQuestion->question->id, $paperQuestion->question);
            }
        }

        $questions = $questionsById->sortBy('id')->values();

        return [
            'contract_version' => 'alignex.exam-package.v1',
            'package_id' => $packageId,
            'revision' => $revision,
            'exam' => [
                'external_id' => $exam->external_id,
                'title' => $exam->title,
                'category' => $exam->category,
                'delivery_mode' => 'online',
                'starts_at' => $exam->starts_at->setTimezone($exam->timezone)->toIso8601String(),
                'ends_at' => $exam->ends_at->setTimezone($exam->timezone)->toIso8601String(),
                'duration_minutes' => $exam->duration_minutes,
                'attempt_limit' => 1,
                'pass_mark' => (string) $exam->pass_mark,
                'timezone' => $exam->timezone,
            ],
            'candidates' => $assignments->map(fn (ExamAssignment $assignment): array => [
                'external_id' => $assignment->candidate->external_id,
                'candidate_number' => $assignment->candidate->candidate_number,
                'first_name' => $assignment->candidate->first_name,
                'last_name' => $assignment->candidate->last_name,
                'email' => $assignment->candidate->email,
                'phone' => $assignment->candidate->phone,
                'paper' => $assignment->paperQuestions->map(fn ($paperQuestion): array => [
                    'question_external_id' => $paperQuestion->question->external_id,
                    'question_order' => $paperQuestion->question_order,
                    'option_order' => $paperQuestion->option_order ?? [],
                ])->values()->all(),
            ])->values()->all(),
            'questions' => $questions->map(fn ($question): array => [
                'external_id' => $question->external_id,
                'question_type' => $question->question_type,
                'prompt' => $question->prompt,
                'marks' => (string) $question->marks,
                'options' => $question->options->map(fn ($option): array => [
                    'external_id' => $option->external_id,
                    'text' => $option->text,
                    'is_correct' => (bool) $option->is_correct,
                ])->values()->all(),
            ])->values()->all(),
        ];
    }
}
