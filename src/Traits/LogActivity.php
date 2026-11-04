<?php

namespace Herca\ActivityLog\Traits;

use Herca\ActivityLog\Models\ActivityLog;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Trait LogActivity
 *
 * This trait provides automatic model activity logging
 * for the following events:
 * - created
 * - updated
 * - deleted
 * - restored (only for models using SoftDeletes)
 *
 * Activity is stored using a polymorphic relation
 * to the {@see ActivityLog} model.
 *
 * Main features:
 * - Enable / disable logging per instance (runtime)
 * - Enable / disable logging per model
 * - Ignore default, per-model, and runtime attributes
 * - Snapshot old and new data
 */
trait LogActivity
{
    /**
     * Determine whether logging is disabled
     * for this model instance at runtime.
     */
    protected bool $loggingDisabled = false;

    /**
     * List of attributes ignored during logging
     * as a runtime override.
     *
     * @var array<int, string>
     */
    protected array $runtimeLogIgnoreAttributes = [];

    /**
     * List of default attributes that are always ignored
     * unless overridden.
     *
     * @var array<int, string>
     */
    protected array $defaultLogIgnoreAttributes = ['updated_at'];

    /**
     * Determine whether the model is being restored, so the `updated`
     * event fired by `restore()` is not logged twice.
     */
    protected bool $activityRestoring = false;

    /**
     * The user ID that caused the activity.
     *
     * @var int|null
     */
    public $activityCauserId = null;


    /**
     * Optional note to include with the activity log.
     *
     * @var string|null
     */
    public $activityNote = null;

    /**
     * Trait boot method for registering
     * Eloquent event listeners.
     */
    public static function bootLogActivity(): void
    {
        static::created(function ($model) {
            if ($model->shouldWriteActivityLog('created')) {
                $model->recordActivityEvent('created');
            }
        });

        static::updated(function ($model) {
            if ($model->activityRestoring) {
                return;
            }

            if ($model->shouldWriteActivityLog('updated')) {
                $model->recordActivityEvent('updated');
            }
        });

        static::deleted(function ($model) {
            if ($model->shouldWriteActivityLog('deleted')) {
                $model->recordActivityEvent('deleted');
            }
        });

        // The restoring/restored events only exist on models using SoftDeletes.
        if (! method_exists(static::class, 'restored')) {
            return;
        }

        static::restoring(function ($model) {
            $model->activityRestoring = true;
        });

        static::restored(function ($model) {
            $model->activityRestoring = false;

            if ($model->shouldWriteActivityLog('restored')) {
                $model->recordActivityEvent('restored');
            }
        });
    }

    /**
     * Polymorphic relation to activity logs.
     *
     * Uses the model class from `activity-log.model`, so an application
     * model extending {@see ActivityLog} is returned here as well.
     *
     * @return MorphMany<ActivityLog>
     */
    public function activities(): MorphMany
    {
        return $this->morphMany(config('activity-log.model', ActivityLog::class), 'subject');
    }

    /**
     * Store an activity log based on the model event.
     *
     * The snapshot holds `attributes` (the current values) and `old`
     * (the previous values of the changed attributes). The changed
     * attributes are the keys of `old`, so they are not stored twice.
     *
     * For the `updated` event, no log will be created
     * if the changes only affect attributes
     * included in the ignore list.
     *
     * @param  string  $event  Model event (created|updated|deleted|restored)
     */
    protected function recordActivityEvent(string $event): void
    {
        $changes = $this->resolveChangesForEvent($event);
        $old = collect($this->resolveOldValuesForEvent($event, $changes));

        $ignoreAttributes = $this->getLogIgnoreAttributes();
        $filteredChanges = collect($changes)->except($ignoreAttributes);
        $filteredOld = collect($old)->except($ignoreAttributes);

        if ($event === 'updated' && $filteredChanges->isEmpty()) {
            return;
        }

        $properties = [
            'attributes' => collect($this->getAttributes())->except($ignoreAttributes)->toArray(),
            'old' => $filteredOld->toArray(),
        ];

        activity_log($this)
            ->causedBy($this->activityCauserId)
            ->withSnapshot($properties)
            ->withNote($this->activityNote)
            ->log($event);
    }

    /**
     * Public API for creating a manual log on the same model.
     *
     * Supported keys:
     * - `note`: free-form note for the log.
     * - `old`: previous values of the changed attributes.
     * - `attributes`: replaces the model attributes stored in the snapshot.
     * - Any other key is a new value and is merged into `attributes`.
     *   A legacy `changes` array is merged the same way.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function logActivity(string $description, array $attributes = [])
    {
        $note = $attributes['note'] ?? null;
        $old = $attributes['old'] ?? [];

        $snapshotAttributes = isset($attributes['attributes']) && is_array($attributes['attributes'])
            ? $attributes['attributes']
            : collect($this->getAttributes())->except($this->getLogIgnoreAttributes())->toArray();

        $newValues = $attributes['changes']
            ?? collect($attributes)->except(['note', 'old', 'attributes'])->toArray();

        $snapshot = [
            'attributes' => array_merge($snapshotAttributes, $newValues),
            'old' => $old,
        ];

        activity_log($this)
            ->withNote($note)
            ->withSnapshot($snapshot)
            ->log($description);
    }

    /**
     * Ensure the current event is allowed to produce an activity log.
     */
    protected function shouldWriteActivityLog(string $event): bool
    {
        if (! $this->isLogActivityEnabled() || $this->isLoggingDisabled()) {
            return false;
        }

        $events = $this->getLogActivityEvents();

        return in_array($event, $events, true);
    }

    /**
     * Get the list of model events that will be recorded automatically.
     *
     * @return array<int, string>
     */
    public function getLogActivityEvents(): array
    {
        if (property_exists($this, 'logActivityEvents') && is_array($this->logActivityEvents)) {
            return array_values($this->logActivityEvents);
        }

        return ['created', 'updated', 'deleted', 'restored'];
    }

    /**
     * Get the relevant change data for each event type.
     *
     * @return array<string, mixed>
     */
    protected function resolveChangesForEvent(string $event): array
    {
        if ($event === 'created') {
            return $this->getAttributes();
        }

        if ($event === 'deleted') {
            return $this->getOriginal();
        }

        return $this->getChanges();
    }

    /**
     * Get the old values used for the pre-change snapshot.
     *
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    protected function resolveOldValuesForEvent(string $event, array $changes): array
    {
        if ($event === 'created') {
            return [];
        }

        if ($event === 'deleted') {
            return $this->getOriginal();
        }

        return collect($this->getRawOriginal())->only(array_keys($changes))->toArray();
    }

    /**
     * Disable logging for this model instance.
     */
    public function disableLogging(): static
    {
        $this->loggingDisabled = true;

        return $this;
    }

    /**
     * Re-enable logging for this model instance.
     */
    public function enableLogging(): static
    {
        $this->loggingDisabled = false;

        return $this;
    }

    /**
     * Check whether logging is disabled
     * for this instance.
     */
    public function isLoggingDisabled(): bool
    {
        return $this->loggingDisabled;
    }

    /**
     * Check whether activity logging is enabled
     * for this model.
     *
     * Priority:
     * - The `$logActivityEnabled` property on the model
     * - Default: true
     */
    public function isLogActivityEnabled(): bool
    {
        if (property_exists($this, 'logActivityEnabled')) {
            return $this->logActivityEnabled;
        }

        return true;
    }

    /**
     * Enable or disable activity logging
     * at runtime.
     */
    public function setLogActivityEnabled(bool $enabled): static
    {
        if (property_exists($this, 'logActivityEnabled')) {
            $this->logActivityEnabled = $enabled;
        }

        return $this;
    }

    /**
     * Get the list of attributes ignored during logging.
     *
     * Priority:
     * - Runtime override
     * - The `$logIgnoreAttributes` property on the model
     * - Default ignored attributes
     *
     * @param  bool  $merge  If true, all sources will be merged
     * @return array<int, string>
     */
    public function getLogIgnoreAttributes(bool $merge = false): array
    {
        if ($merge) {
            $all = config('activity-log.default_ignore_attributes', $this->defaultLogIgnoreAttributes ?? []);

            if (property_exists($this, 'logIgnoreAttributes') && is_array($this->logIgnoreAttributes)) {
                $all = array_merge($all, $this->logIgnoreAttributes);
            }

            if (!empty($this->runtimeLogIgnoreAttributes)) {
                $all = array_merge($all, $this->runtimeLogIgnoreAttributes);
            }

            return array_values(array_unique($all));
        }

        if (!empty($this->runtimeLogIgnoreAttributes)) {
            return $this->runtimeLogIgnoreAttributes;
        }

        if (property_exists($this, 'logIgnoreAttributes') && is_array($this->logIgnoreAttributes)) {
            return $this->logIgnoreAttributes;
        }

        return config('activity-log.default_ignore_attributes', $this->defaultLogIgnoreAttributes ?? []);
    }

    /**
     * Set the list of attributes ignored
     * during logging as a runtime override.
     *
     * @param  array<int, string>  $attributes
     */
    public function setLogIgnoreAttributes(array $attributes): static
    {
        $this->runtimeLogIgnoreAttributes = $attributes;

        return $this;
    }

    /**
     * Add a single attribute to the ignore list.
     */
    public function addLogIgnoreAttribute(string $attribute): static
    {
        $current = $this->getLogIgnoreAttributes();

        if (!in_array($attribute, $current)) {
            $current[] = $attribute;
            $this->setLogIgnoreAttributes($current);
        }

        return $this;
    }

    /**
     * Remove a single attribute from the ignore list.
     */
    public function removeLogIgnoreAttribute(string $attribute): static
    {
        $current = $this->getLogIgnoreAttributes();
        $filtered = array_filter($current, fn($attr) => $attr !== $attribute);

        $this->setLogIgnoreAttributes(array_values($filtered));

        return $this;
    }

    /**
     * Clear all ignored attributes
     * set at runtime.
     */
    public function clearRuntimeLogIgnoreAttributes(): static
    {
        $this->runtimeLogIgnoreAttributes = [];

        return $this;
    }
}
