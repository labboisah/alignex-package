<?php

namespace AlignEx\Laravel\Http\Controllers;

use AlignEx\Laravel\Exceptions\AlignExApiException;
use AlignEx\Laravel\Http\Requests\StoreCandidateRequest;
use AlignEx\Laravel\Http\Requests\StoreExamRequest;
use AlignEx\Laravel\Http\Requests\StoreQuestionBankRequest;
use AlignEx\Laravel\Http\Requests\StoreQuestionRequest;
use AlignEx\Laravel\Http\Requests\StoreSubjectRequest;
use AlignEx\Laravel\Http\Requests\UpdateCandidateRequest;
use AlignEx\Laravel\Http\Requests\UpdateExamRequest;
use AlignEx\Laravel\Http\Requests\UpdateQuestionBankRequest;
use AlignEx\Laravel\Http\Requests\UpdateQuestionRequest;
use AlignEx\Laravel\Http\Requests\UpdateSubjectRequest;
use AlignEx\Laravel\Models\Candidate;
use AlignEx\Laravel\Models\Exam;
use AlignEx\Laravel\Models\ExamAssignment;
use AlignEx\Laravel\Models\ExamAssignmentQuestion;
use AlignEx\Laravel\Models\ExamPackagePublication;
use AlignEx\Laravel\Models\Question;
use AlignEx\Laravel\Models\QuestionBank;
use AlignEx\Laravel\Models\QuestionOption;
use AlignEx\Laravel\Models\ResultEvent;
use AlignEx\Laravel\Models\Subject;
use AlignEx\Laravel\Services\CandidateLaunchService;
use AlignEx\Laravel\Services\ExamPackagePublicationService;
use AlignEx\Laravel\Services\TenantContext;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Illuminate\Http\Client\ConnectionException;
use UnexpectedValueException;

class AssessmentAdminController
{
    public function index(TenantContext $tenant): View
    {
        $tenantKey = $tenant->key();

        return view('alignex::dashboard', [
            'branding' => config('alignex.branding', []),
            'subjects' => Subject::query()->forTenant($tenantKey)->withCount('questionBanks')->orderBy('name')->get(),
            'banks' => QuestionBank::query()->forTenant($tenantKey)
                ->with(['subject' => fn ($query) => $query->forTenant($tenantKey)])
                ->withCount('questions')->orderBy('name')->get(),
            'candidates' => Candidate::query()->forTenant($tenantKey)->orderBy('last_name')->orderBy('first_name')->get(),
            'questions' => Question::query()->forTenant($tenantKey)
                ->with([
                    'questionBank' => fn ($query) => $query->forTenant($tenantKey),
                    'options',
                ])->orderByDesc('id')->limit(100)->get(),
            'exams' => Exam::query()->forTenant($tenantKey)
                ->with([
                    'questionBank' => fn ($query) => $query->forTenant($tenantKey),
                    'assignments' => fn ($query) => $query->forTenant($tenantKey)->with([
                        'candidate' => fn ($candidateQuery) => $candidateQuery->forTenant($tenantKey),
                    ]),
                    'publications' => fn ($query) => $query->forTenant($tenantKey)->orderByDesc('revision'),
                ])
                ->orderByDesc('id')
                ->get(),
            'publications' => ExamPackagePublication::query()->forTenant($tenantKey)
                ->with(['exam' => fn ($query) => $query->forTenant($tenantKey)])
                ->orderByDesc('id')
                ->limit(100)
                ->get(),
            'resultEvents' => ResultEvent::query()->forTenant($tenantKey)
                ->orderByDesc('received_at')
                ->limit(100)
                ->get(['id', 'tenant_key', 'event_id', 'event_type', 'processing_attempts', 'dispatched_at', 'acknowledged_at', 'last_processing_error', 'received_at']),
        ]);
    }

    public function storeSubject(StoreSubjectRequest $request, TenantContext $tenant): RedirectResponse
    {
        Subject::query()->create([
            'tenant_key' => $tenant->key(),
            'external_id' => (string) Str::uuid(),
            'name' => $request->validated('name'),
            'description' => $request->validated('description'),
            'status' => 'active',
        ]);

        return back()->with('status', 'Subject created.');
    }

    public function updateSubject(
        int $subjectId,
        UpdateSubjectRequest $request,
        TenantContext $tenant,
    ): RedirectResponse {
        Subject::query()->forTenant($tenant->key())->findOrFail($subjectId)->update($request->validated());

        return back()->with('status', 'Subject updated.');
    }

    public function storeQuestionBank(StoreQuestionBankRequest $request, TenantContext $tenant): RedirectResponse
    {
        $tenantKey = $tenant->key();
        $subject = Subject::query()->forTenant($tenantKey)->findOrFail($request->integer('subject_id'));

        QuestionBank::query()->create([
            'tenant_key' => $tenantKey,
            'subject_id' => $subject->id,
            'external_id' => (string) Str::uuid(),
            'name' => $request->validated('name'),
            'description' => $request->validated('description'),
            'status' => 'active',
        ]);

        return back()->with('status', 'Question bank created.');
    }

    public function updateQuestionBank(
        int $bankId,
        UpdateQuestionBankRequest $request,
        TenantContext $tenant,
    ): RedirectResponse {
        $bank = QuestionBank::query()->forTenant($tenant->key())->findOrFail($bankId);
        $bank->update($request->validated());

        return back()->with('status', 'Question bank updated.');
    }

    public function storeCandidate(StoreCandidateRequest $request, TenantContext $tenant): RedirectResponse
    {
        $tenantKey = $tenant->key();
        if (Candidate::query()->forTenant($tenantKey)
            ->where('candidate_number', $request->validated('candidate_number'))
            ->exists()) {
            throw ValidationException::withMessages([
                'candidate_number' => 'This candidate number already exists in the current tenant.',
            ]);
        }

        Candidate::query()->create([
            'tenant_key' => $tenantKey,
            'external_id' => (string) Str::uuid(),
            'candidate_number' => $request->validated('candidate_number'),
            'first_name' => $request->validated('first_name'),
            'last_name' => $request->validated('last_name'),
            'email' => $request->validated('email'),
            'phone' => $request->validated('phone'),
            'status' => 'active',
        ]);

        return back()->with('status', 'Candidate created.');
    }

    public function updateCandidate(
        int $candidateId,
        UpdateCandidateRequest $request,
        TenantContext $tenant,
    ): RedirectResponse {
        $tenantKey = $tenant->key();
        $candidate = Candidate::query()->forTenant($tenantKey)->findOrFail($candidateId);
        if (Candidate::query()->forTenant($tenantKey)
            ->where('candidate_number', $request->validated('candidate_number'))
            ->where('id', '!=', $candidate->id)
            ->exists()) {
            throw ValidationException::withMessages([
                'candidate_number' => 'This candidate number already exists in the current tenant.',
            ]);
        }

        $candidate->update($request->validated());

        return back()->with('status', 'Candidate updated. Accepted package revisions are unchanged.');
    }

    public function storeQuestion(StoreQuestionRequest $request, TenantContext $tenant): RedirectResponse
    {
        $tenantKey = $tenant->key();
        $data = $request->validated();
        $bank = QuestionBank::query()->forTenant($tenantKey)->findOrFail($data['question_bank_id']);
        if ($bank->status !== 'active') {
            throw ValidationException::withMessages([
                'question_bank_id' => 'Choose an active question bank.',
            ]);
        }
        $question = DB::transaction(function () use ($data, $bank, $tenantKey): Question {
            $question = Question::query()->create([
                'tenant_key' => $tenantKey,
                'question_bank_id' => $bank->id,
                'external_id' => (string) Str::uuid(),
                'question_type' => $data['question_type'],
                'prompt' => $data['prompt'],
                'marks' => $data['marks'],
                'status' => 'approved',
            ]);
            $displayOrder = 0;

            foreach ($data['options'] as $index => $optionData) {
                $displayOrder++;
                $isCorrect = $data['question_type'] === Question::TYPE_MULTIPLE_CHOICE
                    ? filter_var($optionData['is_correct'] ?? false, FILTER_VALIDATE_BOOLEAN)
                    : (string) $index === (string) ($data['correct_index'] ?? '');

                QuestionOption::query()->create([
                    'question_id' => $question->id,
                    'external_id' => (string) Str::uuid(),
                    'text' => $optionData['text'],
                    'is_correct' => $isCorrect,
                    'display_order' => $displayOrder,
                ]);
            }

            return $question;
        });

        return back()->with('status', 'Question created and marked ready for publishing.');
    }

    public function updateQuestion(
        int $questionId,
        UpdateQuestionRequest $request,
        TenantContext $tenant,
    ): RedirectResponse {
        $tenantKey = $tenant->key();
        $data = $request->validated();
        $question = Question::query()->forTenant($tenantKey)->with('options')->findOrFail($questionId);
        $existingOptions = $question->options->keyBy('external_id');

        DB::transaction(function () use ($question, $existingOptions, $data, $tenantKey): void {
            $question->update([
                'question_type' => $data['question_type'],
                'prompt' => $data['prompt'],
                'marks' => $data['marks'],
                'status' => 'approved',
            ]);
            $submittedIds = [];
            $newOptionOrder = [];
            $displayOrder = 0;

            foreach ($data['options'] as $index => $optionData) {
                $displayOrder++;
                $externalId = trim((string) ($optionData['external_id'] ?? ''));
                if ($externalId !== '' && ! $existingOptions->has($externalId)) {
                    throw ValidationException::withMessages([
                        'options' => 'An option ID does not belong to this question.',
                    ]);
                }

                $option = $externalId === '' ? new QuestionOption : $existingOptions->get($externalId);
                if (! $option instanceof QuestionOption) {
                    throw ValidationException::withMessages([
                        'options' => 'An option ID does not belong to this question.',
                    ]);
                }
                $externalId = $externalId !== '' ? $externalId : (string) Str::uuid();
                $isCorrect = $data['question_type'] === Question::TYPE_MULTIPLE_CHOICE
                    ? filter_var($optionData['is_correct'] ?? false, FILTER_VALIDATE_BOOLEAN)
                    : (string) $index === (string) ($data['correct_index'] ?? '');

                $option->fill([
                    'question_id' => $question->id,
                    'external_id' => $externalId,
                    'text' => $optionData['text'],
                    'is_correct' => $isCorrect,
                    'display_order' => $displayOrder,
                ])->save();
                $submittedIds[] = $externalId;
                $newOptionOrder[] = $externalId;
            }

            $existingOptions
                ->reject(fn (QuestionOption $option): bool => in_array($option->external_id, $submittedIds, true))
                ->each(fn (QuestionOption $option) => $option->delete());

            $assignmentIds = ExamAssignment::query()
                ->forTenant($tenantKey)
                ->whereHas('paperQuestions', fn ($query) => $query->where('question_id', $question->id))
                ->pluck('id');
            $papers = ExamAssignmentQuestion::query()
                ->whereIn('assignment_id', $assignmentIds)
                ->where('question_id', $question->id)
                ->get();
            foreach ($papers as $paper) {
                $currentOrder = $paper->option_order ?? [];
                $retained = array_values(array_filter(
                    $currentOrder,
                    fn (mixed $externalId): bool => is_string($externalId) && in_array($externalId, $newOptionOrder, true),
                ));
                $paper->forceFill([
                    'option_order' => [...$retained, ...array_values(array_diff($newOptionOrder, $retained))],
                ])->save();
            }
        }, 3);

        return back()->with('status', 'Question updated. Existing accepted packages remain unchanged; publish a new revision to deliver this edit.');
    }

    public function storeExam(StoreExamRequest $request, TenantContext $tenant): RedirectResponse
    {
        $tenantKey = $tenant->key();
        $data = $request->validated();
        $bank = QuestionBank::query()
            ->forTenant($tenantKey)
            ->with(['questions' => fn ($query) => $query->where('status', 'approved')->with('options')])
            ->findOrFail($data['question_bank_id']);
        if ($bank->status !== 'active' || $bank->questions->isEmpty()) {
            throw ValidationException::withMessages([
                'question_bank_id' => 'Choose an active question bank with at least one approved question.',
            ]);
        }

        $candidates = Candidate::query()
            ->forTenant($tenantKey)
            ->where('status', 'active')
            ->whereIn('id', $data['candidate_ids'])
            ->get();
        if ($candidates->count() !== count($data['candidate_ids'])) {
            throw ValidationException::withMessages([
                'candidate_ids' => 'Every selected candidate must be active and belong to the current tenant.',
            ]);
        }

        $paperTotal = $bank->questions->sum(fn (Question $question): float => (float) $question->marks);
        if ((float) $data['pass_mark'] > $paperTotal) {
            throw ValidationException::withMessages([
                'pass_mark' => 'The pass mark cannot exceed the selected question paper total.',
            ]);
        }

        $startsAt = Carbon::parse($data['starts_at'], $data['timezone'])->utc();
        $endsAt = Carbon::parse($data['ends_at'], $data['timezone'])->utc();

        DB::transaction(function () use ($data, $tenantKey, $bank, $candidates, $startsAt, $endsAt): void {
            $exam = Exam::query()->create([
                'tenant_key' => $tenantKey,
                'question_bank_id' => $bank->id,
                'external_id' => (string) Str::uuid(),
                'title' => $data['title'],
                'category' => $data['category'],
                'delivery_mode' => 'online',
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'duration_minutes' => $data['duration_minutes'],
                'attempt_limit' => 1,
                'pass_mark' => $data['pass_mark'],
                'timezone' => $data['timezone'],
                'status' => 'draft',
            ]);

            foreach ($candidates as $candidate) {
                $assignment = ExamAssignment::query()->create([
                    'tenant_key' => $tenantKey,
                    'exam_id' => $exam->id,
                    'candidate_id' => $candidate->id,
                    'status' => 'assigned',
                ]);

                foreach ($bank->questions->sortBy('id')->values() as $index => $question) {
                    ExamAssignmentQuestion::query()->create([
                        'assignment_id' => $assignment->id,
                        'question_id' => $question->id,
                        'question_order' => $index + 1,
                        'option_order' => $question->options->sortBy('display_order')->pluck('external_id')->values()->all(),
                    ]);
                }
            }
        }, 3);

        return back()->with('status', 'Exam created with a fixed paper for each selected candidate.');
    }

    public function updateExam(
        int $examId,
        UpdateExamRequest $request,
        TenantContext $tenant,
    ): RedirectResponse {
        $tenantKey = $tenant->key();
        $data = $request->validated();
        $exam = Exam::query()->forTenant($tenantKey)
            ->findOrFail($examId);
        $assignments = ExamAssignment::query()
            ->forTenant($tenantKey)
            ->where('exam_id', $exam->id)
            ->with('paperQuestions.question')
            ->get();
        foreach ($assignments as $assignment) {
            $paperTotal = $assignment->paperQuestions->sum(
                fn (ExamAssignmentQuestion $paperQuestion): float => (float) $paperQuestion->question->marks,
            );
            if ((float) $data['pass_mark'] > $paperTotal) {
                throw ValidationException::withMessages([
                    'pass_mark' => 'The pass mark cannot exceed every assigned candidate paper total.',
                ]);
            }
        }

        $exam->update([
            'title' => $data['title'],
            'category' => $data['category'],
            'starts_at' => Carbon::parse($data['starts_at'], $data['timezone'])->utc(),
            'ends_at' => Carbon::parse($data['ends_at'], $data['timezone'])->utc(),
            'duration_minutes' => $data['duration_minutes'],
            'pass_mark' => $data['pass_mark'],
            'timezone' => $data['timezone'],
        ]);

        return back()->with('status', 'Exam draft updated. Accepted AlignEx revisions remain unchanged; publish a new revision if no attempt has started.');
    }

    public function publish(
        int $examId,
        TenantContext $tenant,
        ExamPackagePublicationService $publisher,
    ): RedirectResponse {
        $tenantKey = $tenant->key();
        $exam = Exam::query()->forTenant($tenantKey)->findOrFail($examId);

        try {
            $publication = $publisher->publish($exam, $tenantKey);
        } catch (AlignExApiException $exception) {
            return back()->withErrors([
                'alignex' => "AlignEx returned HTTP {$exception->status}: {$exception->getMessage()}",
            ]);
        } catch (ConnectionException) {
            return back()->withErrors([
                'alignex' => 'The publish response could not be confirmed. The exact package snapshot is saved for a safe retry.',
            ]);
        } catch (UnexpectedValueException $exception) {
            return back()->withErrors([
                'alignex' => $exception->getMessage(),
            ]);
        } catch (\RuntimeException $exception) {
            return back()->withErrors([
                'alignex' => $exception->getMessage(),
            ]);
        }

        return back()->with('status', "Exam package revision {$publication->revision} was accepted by AlignEx.");
    }

    public function retryPublication(
        int $publicationId,
        TenantContext $tenant,
        ExamPackagePublicationService $publisher,
    ): RedirectResponse {
        $publication = ExamPackagePublication::query()->forTenant($tenant->key())->findOrFail($publicationId);

        try {
            $publication = $publisher->retry($publication, $tenant->key());
        } catch (AlignExApiException $exception) {
            return back()->withErrors([
                'alignex' => "AlignEx returned HTTP {$exception->status}: {$exception->getMessage()}",
            ]);
        } catch (ConnectionException) {
            return back()->withErrors([
                'alignex' => 'The retry response could not be confirmed. Retry this same saved publication again.',
            ]);
        }

        return back()->with('status', "Saved publication revision {$publication->revision} was retried successfully.");
    }

    public function refreshPublication(
        int $publicationId,
        TenantContext $tenant,
        ExamPackagePublicationService $publisher,
    ): RedirectResponse {
        $publication = ExamPackagePublication::query()->forTenant($tenant->key())->findOrFail($publicationId);

        try {
            $status = $publisher->refreshStatus($publication, $tenant->key());
        } catch (AlignExApiException $exception) {
            return back()->withErrors([
                'alignex' => "AlignEx returned HTTP {$exception->status}: {$exception->getMessage()}",
            ]);
        } catch (ConnectionException) {
            return back()->withErrors([
                'alignex' => 'AlignEx status could not be refreshed. The last confirmed status is unchanged.',
            ]);
        } catch (UnexpectedValueException $exception) {
            return back()->withErrors([
                'alignex' => $exception->getMessage(),
            ]);
        }

        return back()->with('status', 'AlignEx reports the package as '.$status['status'].'.');
    }

    public function launchCandidate(
        int $examId,
        int $candidateId,
        TenantContext $tenant,
        CandidateLaunchService $launches,
    ): RedirectResponse {
        $tenantKey = $tenant->key();
        $exam = Exam::query()->forTenant($tenantKey)->findOrFail($examId);
        $candidate = Candidate::query()->forTenant($tenantKey)->findOrFail($candidateId);

        try {
            $launchUrl = $launches->launch($exam, $candidate, $tenantKey);
        } catch (AlignExApiException $exception) {
            return back()->withErrors([
                'alignex' => "AlignEx returned HTTP {$exception->status}: {$exception->getMessage()}",
            ]);
        } catch (ConnectionException) {
            return back()->withErrors([
                'alignex' => 'AlignEx could not issue a launch link. Request a new link when the service is available.',
            ]);
        } catch (UnexpectedValueException $exception) {
            return back()->withErrors([
                'alignex' => $exception->getMessage(),
            ]);
        }

        return redirect()->away($launchUrl);
    }
}
