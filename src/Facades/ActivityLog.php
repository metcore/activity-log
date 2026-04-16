<?php

namespace Herca\ActivityLog\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * Facade for accessing the activity logger service from the Laravel container.
 */
class ActivityLog extends Facade
{
    /**
     * Return the container binding name used by this facade.
     */
    protected static function getFacadeAccessor(): string
    {
        return 'activity-log';
    }
}
