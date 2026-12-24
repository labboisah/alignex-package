<?php

namespace AlignEx\Laravel\Models;

use AlignEx\Laravel\Models\Concerns\HasTenantKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Exam extends Model
{
    use HasTenantKey;

    public const CATEGORIES = [
        'terminal', 'recruitment', 'assessment', 'certification', 'professional', 'practice', 'general',
    ];

    protected $table = 'alignex_exams';

    protected $fillable = [
        'tenant_key', 'question_bank_id', 'external_id', 'title', 'category', 'delivery_mode',
        'starts_at', 'ends_at', 'duration_minutes', 'attempt_limit', 'pass_mark', 'timezone', 'status',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'pass_mark' => 'decimal:2',
        ];
    }

    public function questionBank(): BelongsTo
    {
        return $this->belongsTo(QuestionBank::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(ExamAssignment::class);
    }

    public function publications(): HasMany
    {
        return $this->hasMany(ExamPackagePublication::class);
    }
}
