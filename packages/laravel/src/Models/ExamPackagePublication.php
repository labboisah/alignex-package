<?php

namespace AlignEx\Laravel\Models;

use AlignEx\Laravel\Models\Concerns\HasTenantKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamPackagePublication extends Model
{
    use HasTenantKey;

    protected $table = 'alignex_exam_package_publications';

    protected $fillable = [
        'tenant_key', 'exam_id', 'package_id', 'revision', 'content_hash',
        'alignex_exam_id', 'status', 'response', 'published_at',
    ];

    protected function casts(): array
    {
        return ['response' => 'array', 'published_at' => 'immutable_datetime'];
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }
}
