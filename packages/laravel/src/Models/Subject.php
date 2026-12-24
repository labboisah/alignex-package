<?php

namespace AlignEx\Laravel\Models;

use AlignEx\Laravel\Models\Concerns\HasTenantKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Subject extends Model
{
    use HasTenantKey;

    protected $table = 'alignex_subjects';

    protected $fillable = ['tenant_key', 'external_id', 'name', 'description', 'status'];

    public function questionBanks(): HasMany
    {
        return $this->hasMany(QuestionBank::class);
    }
}
