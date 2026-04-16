<?php

namespace Herca\ActivityLog\Events;

use Herca\ActivityLog\Models\ActivityLog;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ActivityLogged
{
    use Dispatchable;
    use SerializesModels;

    public ActivityLog $activity;

    public function __construct(ActivityLog $activity)
    {
        $this->activity = $activity;
    }
}
