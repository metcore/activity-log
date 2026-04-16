<?php

namespace Herca\ActivityLog\Facades;

use Illuminate\Support\Facades\Facade;

class ActivityLog extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'activity-log';
    }
}
