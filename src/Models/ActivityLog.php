<?php

namespace Herca\ActivityLog\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Eloquent model for activity log rows stored in the database.
 */
class ActivityLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = [
        'snapshot' => 'array',
        'created_at' => 'datetime',
    ];

    /**
     * Use the table name from the package config so it can be overridden.
     */
    public function getTable()
    {
        return config('activity-log.table_name', parent::getTable());
    }

    /**
     * Polymorphic relation to the model that produced the activity log.
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Relation for retrieving all logs tied to the same request.
     */
    public function items(): HasMany
    {
        return $this->hasMany(ActivityLog::class, 'request_id', 'request_id');
    }
}
