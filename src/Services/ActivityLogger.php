<?php

namespace Herca\ActivityLog\Services;

use Herca\ActivityLog\Events\ActivityLogged;
use Illuminate\Database\Eloquent\Model;

class ActivityLogger
{
    protected ?Model $subject = null;

    protected array $snapshot = [];

    protected ?string $note = null;

    protected ?string $requestId = null;

    protected ?string $relatedId = null;

    protected $createdBy = null;

    public function for(Model $subject): static
    {
        $logger = clone $this;
        $logger->subject = $subject;

        return $logger;
    }

    public function withSnapshot(array $snapshot): static
    {
        $logger = clone $this;
        $logger->snapshot = $snapshot;

        return $logger;
    }

    public function withNote(?string $note): static
    {
        $logger = clone $this;
        $logger->note = $note;

        return $logger;
    }

    public function withRequestId(?string $requestId): static
    {
        $logger = clone $this;
        $logger->requestId = $requestId;

        return $logger;
    }

    public function withRelatedId(?string $relatedId): static
    {
        $logger = clone $this;
        $logger->relatedId = $relatedId;

        return $logger;
    }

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

    public function log(string $type, ?Model $subject = null, array $snapshot = [])
    {
        $subject ??= $this->subject;

        if (! $subject) {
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

    protected function resolveCreatedBy()
    {
        if ($this->createdBy !== null) {
            return $this->createdBy;
        }

        if (function_exists('auth')) {
            $authManager = auth();

            if ($authManager && method_exists($authManager, 'id')) {
                return $authManager->id();
            }
        }

        return null;
    }
}
