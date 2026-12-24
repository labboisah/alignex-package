<?php

namespace AlignEx\Laravel\Models;

use AlignEx\Laravel\Models\Concerns\HasTenantKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QuestionBank extends Model
{
    use HasTenantKey;

    protected $table = 'alignex_question_banks';

    protected $fillable = ['tenant_key', 'subject_id', 'external_id', 'name', 'description', 'status'];

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function questions(): HasMany
    {
        return $this->hasMany(Question::class);
    }

    public function exams(): HasMany
    {
        return $this->hasMany(Exam::class);
    }
}
