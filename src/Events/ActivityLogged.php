<?php

namespace Herca\ActivityLog\Events;

use Herca\ActivityLog\Models\ActivityLog;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Event dispatched each time an activity log is successfully stored.
 */
class ActivityLogged
{
    use Dispatchable;
    use SerializesModels;

    public ActivityLog $activity;

    /**
     * Create a new event instance with the newly stored activity data.
     */
    public function __construct(ActivityLog $activity)
    {
        $this->activity = $activity;
    }
}
