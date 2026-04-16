<?php

namespace Herca\ActivityLog\Services;

use Herca\ActivityLog\Events\ActivityLogged;
use Illuminate\Database\Eloquent\Model;

/**
 * Service builder for creating and storing manual activity logs.
 */
class ActivityLogger
{
    protected ?Model $subject = null;

    protected array $snapshot = [];

    protected ?string $note = null;

    protected ?string $requestId = null;

    protected ?string $relatedId = null;

    protected $createdBy = null;

    /**
     * Bind the logger to a specific subject without mutating the original instance.
     */
    public function for(Model $subject): static
    {
        $logger = clone $this;
        $logger->subject = $subject;

        return $logger;
    }

    /**
     * Set the snapshot payload that will be stored in the log column.
     *
     * @param  array<string, mixed>  $snapshot
     */
    public function withSnapshot(array $snapshot): static
    {
        $logger = clone $this;
        $logger->snapshot = $snapshot;

        return $logger;
    }

    /**
     * Add a free-form note to the activity log.
     */
    public function withNote(?string $note): static
    {
        $logger = clone $this;
        $logger->note = $note;

        return $logger;
    }

    /**
     * Explicitly set the request ID for a single log entry.
     */
    public function withRequestId(?string $requestId): static
    {
        $logger = clone $this;
        $logger->requestId = $requestId;

        return $logger;
    }

    /**
     * Store an extra identifier for linking the log to another entity.
     */
    public function withRelatedId(?string $relatedId): static
    {
        $logger = clone $this;
        $logger->relatedId = $relatedId;

        return $logger;
    }

    /**
     * Set the user or actor identifier responsible for a single log entry.
     */
    public function causedBy($createdBy): static
    {
        $logger = clone $this;

        if ($createdBy instanceof Model) {
            $logger->createdBy = $createdBy->getKey();

            return $logger;
        }

        $logger->createdBy = $createdBy;

        return $logger;
    }

    /**
     * Store the activity log for the related subject and then dispatch the event.
     *
     * @param  array<string, mixed>  $snapshot
     */
    public function log(string $type, ?Model $subject = null, array $snapshot = [])
    {
        $subject ??= $this->subject;

        if (!$subject) {
            throw new \InvalidArgumentException('Activity logger requires a subject model.');
        }

        $activityModelClass = config('activity-log.model');
        $activity = new $activityModelClass();

        $activity->fill([
            'type' => $type,
            'snapshot' => $snapshot ?: $this->snapshot,
            'note' => $this->note,
            'request_id' => $this->requestId ?: activity_log_request_id(),
            'related_id' => $this->relatedId,
            'created_by' => $this->resolveCreatedBy(),
        ]);

        $subject->activities()->save($activity);

        event(new ActivityLogged($activity));

        return $activity;
    }

    /**
     * Resolve the `created_by` value from a manual override or the active auth user.
     */
    protected function resolveCreatedBy()
    {
        if ($this->createdBy !== null) {
            return $this->createdBy;
        }

        if (function_exists('auth')) {
            $authManager = auth();
            if ($authManager) {
                return $authManager?->id();
            }
        }

        return null;
    }
}
