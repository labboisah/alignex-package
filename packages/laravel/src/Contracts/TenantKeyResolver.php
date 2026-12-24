<?php

namespace AlignEx\Laravel\Contracts;

use Illuminate\Http\Request;

interface TenantKeyResolver
{
    public function resolve(Request $request): string;
}
