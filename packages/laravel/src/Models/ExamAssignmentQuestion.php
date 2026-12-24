<?php

namespace AlignEx\Laravel\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamAssignmentQuestion extends Model
{
    protected $table = 'alignex_exam_assignment_questions';

    protected $fillable = ['assignment_id', 'question_id', 'question_order', 'option_order'];

    protected function casts(): array
    {
        return ['option_order' => 'array'];
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(ExamAssignment::class, 'assignment_id');
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }
}
