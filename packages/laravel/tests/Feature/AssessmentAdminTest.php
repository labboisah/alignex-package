<?php

namespace AlignEx\Laravel\Tests\Feature;

use AlignEx\Laravel\Models\Candidate;
use AlignEx\Laravel\Models\Exam;
use AlignEx\Laravel\Models\ExamAssignment;
use AlignEx\Laravel\Models\ExamAssignmentQuestion;
use AlignEx\Laravel\Models\ExamPackagePublication;
use AlignEx\Laravel\Models\Question;
use AlignEx\Laravel\Models\QuestionBank;
use AlignEx\Laravel\Models\QuestionOption;
use AlignEx\Laravel\Models\Subject;
use AlignEx\Laravel\Tests\TestCase;
use Carbon\Carbon;
use Illuminate\Auth\GenericUser;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class AssessmentAdminTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $assessmentMigration = require __DIR__.'/../../database/migrations/2026_12_24_000001_create_alignex_assessment_tables.php';
        $assessmentMigration->up();

        $eventsMigration = require __DIR__.'/../../database/migrations/2026_12_24_000002_create_alignex_result_events_table.php';
        $eventsMigration->up();

        $publicationMigration = require __DIR__.'/../../database/migrations/2026_12_24_000003_add_alignex_publication_request_payload.php';
        $publicationMigration->up();
    }

    protected function tearDown(): void
    {
        $publicationMigration = require __DIR__.'/../../database/migrations/2026_12_24_000003_add_alignex_publication_request_payload.php';
        $publicationMigration->down();

        $eventsMigration = require __DIR__.'/../../database/migrations/2026_12_24_000002_create_alignex_result_events_table.php';
        $eventsMigration->down();

        $assessmentMigration = require __DIR__.'/../../database/migrations/2026_12_24_000001_create_alignex_assessment_tables.php';
        $assessmentMigration->down();

        parent::tearDown();
    }

    public function test_publication_upgrade_adds_saved_request_and_error_columns(): void
    {
        $this->assertTrue(Schema::hasColumn('alignex_exam_package_publications', 'request_payload'));
        $this->assertTrue(Schema::hasColumn('alignex_exam_package_publications', 'last_error'));
    }

    public function test_admin_dashboard_requires_auth_and_renders_alignex_branding(): void
    {
        Route::get('/login', fn () => response()->noContent())->name('login');
        $this->get('/alignex')->assertRedirect('/login');

        $this->actingAs(new GenericUser(['id' => 1, 'name' => 'Admin']));
        $this->get('/alignex')
            ->assertOk()
            ->assertSee('Assessment dashboard')
            ->assertSee('--alignex-color-primary: #0F7A3A')
            ->assertSee('No result callbacks have been received.');
    }

    public function test_admin_branding_can_be_overridden_without_editing_package_views(): void
    {
        $this->actingAs(new GenericUser(['id' => 1, 'name' => 'Admin']));
        $this->app['config']->set('alignex.branding.name', 'Client Assessments');
        $this->app['config']->set('alignex.branding.colors.primary', '#123456');

        $this->get('/alignex')
            ->assertOk()
            ->assertSee('Client Assessments')
            ->assertSee('--alignex-color-primary: #123456');
    }

    public function test_admin_can_create_assessment_records_and_fixed_candidate_papers(): void
    {
        $this->actingAs(new GenericUser(['id' => 1, 'name' => 'Admin']));

        $this->post('/alignex/subjects', ['name' => 'Mathematics'])->assertSessionHas('status');
        $subject = Subject::query()->forTenant('default')->firstOrFail();

        $this->post('/alignex/question-banks', [
            'subject_id' => $subject->id,
            'name' => 'Algebra',
        ])->assertSessionHas('status');
        $bank = QuestionBank::query()->forTenant('default')->firstOrFail();

        $this->post('/alignex/candidates', [
            'candidate_number' => 'C-001',
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'email' => 'ada@example.test',
        ])->assertSessionHas('status');
        $candidate = Candidate::query()->forTenant('default')->firstOrFail();

        $this->post('/alignex/questions', [
            'question_bank_id' => $bank->id,
            'question_type' => Question::TYPE_SINGLE_CHOICE,
            'prompt' => 'What is 1 + 1?',
            'marks' => '2.00',
            'correct_index' => '0',
            'options' => [
                ['text' => '2'],
                ['text' => '3'],
            ],
        ])->assertSessionHas('status');
        $question = Question::query()->forTenant('default')->with('options')->firstOrFail();
        $this->assertSame(1, $question->options->where('is_correct', true)->count());

        $this->post('/alignex/exams', [
            'question_bank_id' => $bank->id,
            'title' => 'Algebra assessment',
            'category' => 'assessment',
            'starts_at' => '2030-01-01T09:00',
            'ends_at' => '2030-01-01T10:00',
            'duration_minutes' => 45,
            'pass_mark' => '1.00',
            'timezone' => 'UTC',
            'candidate_ids' => [$candidate->id],
        ])->assertSessionHas('status');

        $exam = Exam::query()->forTenant('default')->firstOrFail();
        $assignment = ExamAssignment::query()->forTenant('default')->where('exam_id', $exam->id)->firstOrFail();
        $paperQuestion = ExamAssignmentQuestion::query()->where('assignment_id', $assignment->id)->firstOrFail();
        $this->assertSame($question->id, $paperQuestion->question_id);
        $this->assertCount(2, $paperQuestion->option_order);
    }

    public function test_admin_can_edit_tenant_assessment_records_and_question_papers(): void
    {
        $this->actingAs(new GenericUser(['id' => 1, 'name' => 'Admin']));
        $exam = $this->createExam();
        $subject = Subject::query()->forTenant('default')->firstOrFail();
        $bank = QuestionBank::query()->forTenant('default')->firstOrFail();
        $candidate = Candidate::query()->forTenant('default')->firstOrFail();
        $question = Question::query()->forTenant('default')->with('options')->firstOrFail();
        $assignment = ExamAssignment::query()->forTenant('default')->where('exam_id', $exam->id)->firstOrFail();
        $paper = ExamAssignmentQuestion::query()->where('assignment_id', $assignment->id)->firstOrFail();

        $this->put("/alignex/subjects/{$subject->id}", [
            'name' => 'Updated Mathematics',
            'description' => 'Primary subject',
        ])->assertSessionHas('status');
        $this->put("/alignex/question-banks/{$bank->id}", [
            'name' => 'Updated Algebra',
            'description' => 'Core questions',
            'status' => 'active',
        ])->assertSessionHas('status');
        $this->put("/alignex/candidates/{$candidate->id}", [
            'candidate_number' => $candidate->candidate_number,
            'first_name' => 'Augusta',
            'last_name' => 'Lovelace',
            'email' => $candidate->email,
            'phone' => '12345',
            'status' => 'active',
        ])->assertSessionHas('status');
        $this->put("/alignex/questions/{$question->id}", [
            'question_type' => Question::TYPE_SINGLE_CHOICE,
            'prompt' => 'Updated question?',
            'marks' => '2.50',
            'correct_index' => '2',
            'options' => [
                ['external_id' => 'option-a', 'text' => 'Updated answer'],
                ['external_id' => 'option-b', 'text' => 'Another answer'],
                ['text' => 'New correct answer'],
            ],
        ])->assertSessionHas('status');
        $this->put("/alignex/exams/{$exam->id}", [
            'title' => 'Updated Algebra assessment',
            'category' => 'certification',
            'starts_at' => '2030-01-01T10:00',
            'ends_at' => '2030-01-01T11:30',
            'duration_minutes' => 60,
            'pass_mark' => '2.50',
            'timezone' => 'UTC',
        ])->assertSessionHas('status');

        $this->assertSame('Updated Mathematics', $subject->fresh()->name);
        $this->assertSame('Updated Algebra', $bank->fresh()->name);
        $this->assertSame('Augusta', $candidate->fresh()->first_name);
        $this->assertSame('Updated question?', $question->fresh()->prompt);
        $this->assertSame(1, $question->options()->where('is_correct', true)->count());
        $this->assertSame('New correct answer', $question->options()->where('is_correct', true)->value('text'));
        $this->assertCount(3, $question->options()->get());
        $this->assertSame(['option-b', 'option-a'], array_slice($paper->fresh()->option_order, 0, 2));
        $this->assertSame('Updated Algebra assessment', $exam->fresh()->title);
        $this->assertSame('certification', $exam->fresh()->category);
        $this->assertSame('2030-01-01 10:00:00', $exam->fresh()->starts_at->format('Y-m-d H:i:s'));
    }

    public function test_admin_cannot_reference_another_tenants_subject(): void
    {
        $this->actingAs(new GenericUser(['id' => 1, 'name' => 'Admin']));
        $subject = Subject::query()->create([
            'tenant_key' => 'tenant-b',
            'external_id' => 'subject-b',
            'name' => 'Private subject',
        ]);

        $this->post('/alignex/question-banks', [
            'subject_id' => $subject->id,
            'name' => 'Private bank',
        ])->assertNotFound();

        $this->assertDatabaseCount('alignex_question_banks', 0);
    }

    public function test_admin_cannot_edit_another_tenants_records(): void
    {
        $this->actingAs(new GenericUser(['id' => 1, 'name' => 'Admin']));
        $subject = Subject::query()->create([
            'tenant_key' => 'tenant-b',
            'external_id' => 'subject-b',
            'name' => 'Private subject',
        ]);

        $this->put("/alignex/subjects/{$subject->id}", [
            'name' => 'Changed name',
            'description' => null,
        ])->assertNotFound();

        $this->assertSame('Private subject', $subject->fresh()->name);
    }

    public function test_publish_saves_exact_snapshot_before_request_and_reuses_it_after_ambiguous_failure(): void
    {
        $this->actingAs(new GenericUser(['id' => 1, 'name' => 'Admin']));
        $exam = $this->createExam();
        $requestBodies = [];
        $calls = 0;

        Http::fake(function (Request $request) use (&$calls, &$requestBodies) {
            $calls++;
            $requestBodies[] = $request->body();

            if ($calls === 1) {
                return Http::response(['message' => 'Temporary AlignEx outage.'], 503);
            }

            return Http::response([
                'status' => 'in_progress',
                'package_id' => $request['package_id'],
                'revision' => $request['revision'],
                'package_hash' => $request['package_hash'],
                'exam_id' => 'alignex-exam-1',
                'candidate_count' => 1,
            ], 200);
        });

        $this->post("/alignex/exams/{$exam->id}/publish")
            ->assertSessionHasErrors('alignex');
        $publication = ExamPackagePublication::query()->forTenant('default')->firstOrFail();
        $this->assertSame('pending', $publication->status);
        $this->assertSame($publication->content_hash, $publication->request_payload['package_hash']);
        $savedPayload = $publication->request_payload;

        $this->post("/alignex/exams/{$exam->id}/publish")->assertSessionHas('status');

        $publication->refresh();
        $this->assertSame('accepted', $publication->status);
        $this->assertSame($savedPayload, $publication->request_payload);
        $this->assertSame($requestBodies[0], $requestBodies[1]);
        $this->assertSame(2, $calls);

        $this->post("/alignex/exams/{$exam->id}/publish")->assertSessionHas('status');
        $this->assertSame(2, $calls);
        $this->assertDatabaseCount('alignex_exam_package_publications', 1);

        Candidate::query()->forTenant('default')->firstOrFail()->update(['first_name' => 'Augusta']);
        $this->post("/alignex/exams/{$exam->id}/publish")->assertSessionHas('status');
        $this->assertSame(3, $calls);
        $this->assertDatabaseCount('alignex_exam_package_publications', 2);
        $this->assertSame(2, ExamPackagePublication::query()->forTenant('default')->orderByDesc('revision')->firstOrFail()->revision);
    }

    public function test_rejected_publish_keeps_api_error_and_a_retryable_exact_payload(): void
    {
        $this->actingAs(new GenericUser(['id' => 1, 'name' => 'Admin']));
        $exam = $this->createExam();
        Http::fake([
            'alignex.example.test/api/integrations/v1/exam-packages' => Http::response([
                'message' => 'The integration is not entitled to publish.',
                'code' => 'entitlement_required',
            ], 403),
        ]);

        $this->post("/alignex/exams/{$exam->id}/publish")->assertSessionHasErrors('alignex');
        $publication = ExamPackagePublication::query()->forTenant('default')->firstOrFail();
        $this->assertSame('rejected', $publication->status);
        $this->assertSame('entitlement_required', data_get($publication->response, 'body.code'));
        $this->assertNotEmpty($publication->request_payload);
    }

    public function test_candidate_launch_redirect_is_restricted_to_the_configured_alignex_origin(): void
    {
        $this->actingAs(new GenericUser(['id' => 1, 'name' => 'Admin']));
        $exam = $this->createExam();
        $candidate = Candidate::query()->forTenant('default')->firstOrFail();
        ExamPackagePublication::query()->create([
            'tenant_key' => 'default',
            'exam_id' => $exam->id,
            'package_id' => 'exam-'.$exam->external_id,
            'revision' => 1,
            'content_hash' => str_repeat('a', 64),
            'status' => 'accepted',
        ]);

        $launchCalls = 0;
        Http::fake(function (Request $request) use (&$launchCalls, $exam, $candidate) {
            $launchCalls++;

            return Http::response([
                'package_id' => 'exam-'.$exam->external_id,
                'revision' => 1,
                'external_candidate_id' => $launchCalls === 3 ? 'another-candidate' : $candidate->external_id,
                'launch_url' => $launchCalls === 1
                    ? 'https://alignex.example.test/exam/login#launch_token=abc123'
                    : ($launchCalls === 2
                        ? 'https://attacker.example/exam/login#launch_token=abc123'
                        : 'https://alignex.example.test/exam/login#launch_token=abc123'),
                'expires_at' => now()->addMinutes(4)->toIso8601String(),
            ]);
        });
        $this->post("/alignex/exams/{$exam->id}/candidates/{$candidate->id}/launch")
            ->assertRedirect('https://alignex.example.test/exam/login#launch_token=abc123');

        $this->post("/alignex/exams/{$exam->id}/candidates/{$candidate->id}/launch")
            ->assertSessionHasErrors('alignex');
        $this->post("/alignex/exams/{$exam->id}/candidates/{$candidate->id}/launch")
            ->assertSessionHasErrors('alignex');
        $this->assertSame(3, $launchCalls);
    }

    private function createExam(): Exam
    {
        $subject = Subject::query()->create([
            'tenant_key' => 'default',
            'external_id' => 'subject-1',
            'name' => 'Mathematics',
            'status' => 'active',
        ]);
        $bank = QuestionBank::query()->create([
            'tenant_key' => 'default',
            'subject_id' => $subject->id,
            'external_id' => 'bank-1',
            'name' => 'Algebra',
            'status' => 'active',
        ]);
        $candidate = Candidate::query()->create([
            'tenant_key' => 'default',
            'external_id' => 'candidate-1',
            'candidate_number' => 'C-001',
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'email' => 'ada@example.test',
            'status' => 'active',
        ]);
        $question = Question::query()->create([
            'tenant_key' => 'default',
            'question_bank_id' => $bank->id,
            'external_id' => 'question-1',
            'question_type' => Question::TYPE_SINGLE_CHOICE,
            'prompt' => 'What is 1 + 1?',
            'marks' => '2.00',
            'status' => 'approved',
        ]);
        $optionA = QuestionOption::query()->create([
            'question_id' => $question->id,
            'external_id' => 'option-a',
            'text' => '2',
            'is_correct' => true,
            'display_order' => 1,
        ]);
        $optionB = QuestionOption::query()->create([
            'question_id' => $question->id,
            'external_id' => 'option-b',
            'text' => '3',
            'is_correct' => false,
            'display_order' => 2,
        ]);
        $exam = Exam::query()->create([
            'tenant_key' => 'default',
            'question_bank_id' => $bank->id,
            'external_id' => 'exam-'.Str::uuid(),
            'title' => 'Algebra assessment',
            'category' => 'assessment',
            'delivery_mode' => 'online',
            'starts_at' => Carbon::parse('2030-01-01T09:00:00Z'),
            'ends_at' => Carbon::parse('2030-01-01T10:00:00Z'),
            'duration_minutes' => 45,
            'attempt_limit' => 1,
            'pass_mark' => '1.00',
            'timezone' => 'UTC',
            'status' => 'draft',
        ]);
        $assignment = ExamAssignment::query()->create([
            'tenant_key' => 'default',
            'exam_id' => $exam->id,
            'candidate_id' => $candidate->id,
            'status' => 'assigned',
        ]);
        ExamAssignmentQuestion::query()->create([
            'assignment_id' => $assignment->id,
            'question_id' => $question->id,
            'question_order' => 1,
            'option_order' => [$optionB->external_id, $optionA->external_id],
        ]);

        return $exam;
    }
}
