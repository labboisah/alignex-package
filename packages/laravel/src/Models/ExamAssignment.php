<?php

namespace AlignEx\Laravel\Models;

use AlignEx\Laravel\Models\Concerns\HasTenantKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExamAssignment extends Model
{
    use HasTenantKey;

    protected $table = 'alignex_exam_assignments';

    protected $fillable = ['tenant_key', 'exam_id', 'candidate_id', 'status'];

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidate::class);
    }

    public function paperQuestions(): HasMany
    {
        return $this->hasMany(ExamAssignmentQuestion::class, 'assignment_id')->orderBy('question_order');
    }
}
