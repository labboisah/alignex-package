<?php

namespace AlignEx\Laravel\Tests\Unit;

use AlignEx\Laravel\Models\Candidate;
use AlignEx\Laravel\Models\Question;
use AlignEx\Laravel\Models\QuestionBank;
use AlignEx\Laravel\Models\Subject;
use AlignEx\Laravel\Tests\TestCase;
use Illuminate\Support\Facades\Schema;

class AssessmentSchemaTest extends TestCase
{
    public function test_migration_creates_namespaced_tables_and_rolls_them_back(): void
    {
        $migration = require __DIR__.'/../../database/migrations/2026_12_24_000001_create_alignex_assessment_tables.php';
        $migration->up();

        foreach ([
            'alignex_subjects',
            'alignex_question_banks',
            'alignex_questions',
            'alignex_question_options',
            'alignex_candidates',
            'alignex_exams',
            'alignex_exam_assignments',
            'alignex_exam_assignment_questions',
            'alignex_exam_package_publications',
        ] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Missing expected table: $table");
        }

        $migration->down();
        $this->assertFalse(Schema::hasTable('alignex_subjects'));
        $this->assertFalse(Schema::hasTable('alignex_exam_package_publications'));
    }

    public function test_assessment_models_store_and_scope_tenant_records(): void
    {
        $migration = require __DIR__.'/../../database/migrations/2026_12_24_000001_create_alignex_assessment_tables.php';
        $migration->up();

        Subject::query()->create([
            'tenant_key' => 'school-a',
            'external_id' => 'subject-1',
            'name' => 'Mathematics',
        ]);
        Subject::query()->create([
            'tenant_key' => 'school-b',
            'external_id' => 'subject-1',
            'name' => 'Mathematics',
        ]);

        $this->assertSame(
            1,
            Subject::query()->forTenant('school-a')->where('external_id', 'subject-1')->count(),
        );

        $subject = Subject::query()->forTenant('school-a')->firstOrFail();
        $bank = QuestionBank::query()->create([
            'tenant_key' => 'school-a',
            'subject_id' => $subject->id,
            'external_id' => 'bank-1',
            'name' => 'Algebra',
        ]);
        $question = Question::query()->create([
            'tenant_key' => 'school-a',
            'question_bank_id' => $bank->id,
            'external_id' => 'question-1',
            'question_type' => Question::TYPE_SINGLE_CHOICE,
            'prompt' => '1 + 1?',
            'marks' => '1.00',
        ]);
        Candidate::query()->create([
            'tenant_key' => 'school-a',
            'external_id' => 'candidate-1',
            'candidate_number' => 'C-001',
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
        ]);

        $this->assertSame($bank->id, $question->questionBank->id);
        $this->assertSame('candidate-1', Candidate::query()->forTenant('school-a')->firstOrFail()->external_id);

        $migration->down();
    }
}
