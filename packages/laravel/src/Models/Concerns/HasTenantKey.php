<?php

namespace AlignEx\Laravel\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

trait HasTenantKey
{
    public function scopeForTenant(Builder $query, string $tenantKey): Builder
    {
        if (trim($tenantKey) === '') {
            throw new InvalidArgumentException('A tenant key is required to scope AlignEx records.');
        }

        return $query->where($this->qualifyColumn('tenant_key'), $tenantKey);
    }
}
