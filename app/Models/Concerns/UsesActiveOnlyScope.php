<?php

namespace App\Models\Concerns;

use App\Models\Scopes\ActiveOnlyScope;

trait UsesActiveOnlyScope
{
    protected static function bootUsesActiveOnlyScope(): void
    {
        static::addGlobalScope(new ActiveOnlyScope);
    }
}
