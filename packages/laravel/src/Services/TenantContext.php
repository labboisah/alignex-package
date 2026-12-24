<?php

namespace AlignEx\Laravel\Services;

use AlignEx\Laravel\Contracts\TenantKeyResolver;
use Illuminate\Http\Request;
use InvalidArgumentException;
use RuntimeException;

class TenantContext
{
    public function __construct(private readonly Request $request) {}

    public function key(): string
    {
        $resolver = config('alignex.tenant_resolver');
        $tenantKey = $resolver === null
            ? config('alignex.tenant_key', 'default')
            : $this->resolveWith($resolver);

        if (! is_string($tenantKey) || trim($tenantKey) === '') {
            throw new RuntimeException('The configured AlignEx tenant resolver returned an empty tenant key.');
        }

        return $tenantKey;
    }

    private function resolveWith(mixed $resolver): string
    {
        if (is_string($resolver)) {
            $resolver = app($resolver);
        }
        if (! $resolver instanceof TenantKeyResolver) {
            throw new InvalidArgumentException('alignex.tenant_resolver must implement TenantKeyResolver.');
        }

        return $resolver->resolve($this->request);
    }
}
