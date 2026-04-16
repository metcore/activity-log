<?php

namespace Herca\ActivityLog\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class ActivityLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = [
        'snapshot' => 'array',
        'created_at' => 'datetime',
    ];

    public function getTable()
    {
        return config('activity-log.table_name', parent::getTable());
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
