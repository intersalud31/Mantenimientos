<?php

namespace App\Support;

use Illuminate\Support\Facades\Gate;

final class ModuleLanding
{
    public static function url(): string
    {
        return !Gate::allows('access-panel') && Gate::allows('sgi.read') ? route('sgi.index') : route('panel');
    }
}
