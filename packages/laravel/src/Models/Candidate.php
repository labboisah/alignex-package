<?php

namespace AlignEx\Laravel\Models;

use AlignEx\Laravel\Models\Concerns\HasTenantKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Candidate extends Model
{
    use HasTenantKey;

    protected $table = 'alignex_candidates';

    protected $fillable = [
        'tenant_key', 'external_id', 'candidate_number', 'first_name', 'last_name', 'email', 'phone', 'status',
    ];

    public function assignments(): HasMany
    {
        return $this->hasMany(ExamAssignment::class);
    }
}
