<?php

namespace Herca\ActivityLog\Traits;

use Herca\ActivityLog\Models\ActivityLog;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Trait LogActivity
 *
 * Trait ini menyediakan mekanisme pencatatan aktivitas model
 * secara otomatis untuk event:
 * - created
 * - updated
 * - deleted
 *
 * Activity disimpan menggunakan polymorphic relation
 * ke model {@see ActivityLog}.
 *
 * Fitur utama:
 * - Enable / disable logging per instance (runtime)
 * - Enable / disable logging per model
 * - Ignore attribute default, per model, dan runtime
 * - Snapshot data lama dan baru
 */
trait LogActivity
{
    /**
     * Menentukan apakah logging dinonaktifkan
     * untuk instance model ini (runtime).
     */
    protected bool $loggingDisabled = false;

    /**
     * Daftar attribute yang diabaikan saat logging
     * (runtime override).
     *
     * @var array<int, string>
     */
    protected array $runtimeLogIgnoreAttributes = [];

    /**
     * Daftar attribute default yang selalu diabaikan
     * jika tidak dioverride.
     *
     * @var array<int, string>
     */
    protected array $defaultLogIgnoreAttributes = ['updated_at'];

    /**
     * Boot method trait untuk mendaftarkan
     * event listener Eloquent.
     */
    public static function bootLogActivity(): void
    {
        static::created(function ($model) {
            if ($model->shouldWriteActivityLog('created')) {
                $model->recordActivityEvent('created');
            }
        });

        static::updated(function ($model) {
            if ($model->shouldWriteActivityLog('updated')) {
                $model->recordActivityEvent('updated');
            }
        });

        static::deleted(function ($model) {
            if ($model->shouldWriteActivityLog('deleted')) {
                $model->recordActivityEvent('deleted');
            }
        });
    }

    /**
     * Relasi polymorphic ke activity log.
     *
     * @return MorphMany<ActivityLog>
     */
    public function activities(): MorphMany
    {
        return $this->morphMany(ActivityLog::class, 'subject');
    }

    /**
     * Menyimpan activity log berdasarkan event model.
     *
     * Untuk event `updated`, log tidak akan dibuat
     * jika perubahan hanya terjadi pada attribute
     * yang termasuk ignore list.
     *
     * @param  string  $event  Event model (created|updated|deleted)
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
            'changes' => $filteredChanges->toArray(),
            'old' => $filteredOld->toArray(),
        ];

        activity_log($this)
            ->withSnapshot($properties)
            ->log($event);
    }

    /**
     * API publik untuk membuat log manual pada model yang sama.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function logActivity(string $description, array $attributes = [])
    {
        $note = $attributes['note'] ?? null;
        unset($attributes['note']);

        $snapshot = [
            'attributes' => collect($this->getAttributes())->except($this->getLogIgnoreAttributes())->toArray(),
            'changes' => $attributes['changes'] ?? $attributes,
            'old' => $attributes['old'] ?? [],
        ];

        if (isset($attributes['attributes']) && is_array($attributes['attributes'])) {
            $snapshot['attributes'] = $attributes['attributes'];
        }

        activity_log($this)
            ->withNote($note)
            ->withSnapshot($snapshot)
            ->log($description);
    }

    protected function shouldWriteActivityLog(string $event): bool
    {
        if (! $this->isLogActivityEnabled() || $this->isLoggingDisabled()) {
            return false;
        }

        $events = $this->getLogActivityEvents();

        return in_array($event, $events, true);
    }

    /**
     * @return array<int, string>
     */
    public function getLogActivityEvents(): array
    {
        if (property_exists($this, 'logActivityEvents') && is_array($this->logActivityEvents)) {
            return array_values($this->logActivityEvents);
        }

        return ['created', 'updated', 'deleted'];
    }

    /**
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
     * Menonaktifkan logging untuk instance model ini.
     */
    public function disableLogging(): static
    {
        $this->loggingDisabled = true;

        return $this;
    }

    /**
     * Mengaktifkan kembali logging untuk instance model ini.
     */
    public function enableLogging(): static
    {
        $this->loggingDisabled = false;

        return $this;
    }

    /**
     * Mengecek apakah logging dinonaktifkan
     * untuk instance ini.
     */
    public function isLoggingDisabled(): bool
    {
        return $this->loggingDisabled;
    }

    /**
     * Mengecek apakah log activity diaktifkan
     * untuk model ini.
     *
     * Priority:
     * - Property `$logActivityEnabled` pada model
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
     * Mengaktifkan atau menonaktifkan
     * log activity pada runtime.
     */
    public function setLogActivityEnabled(bool $enabled): static
    {
        if (property_exists($this, 'logActivityEnabled')) {
            $this->logActivityEnabled = $enabled;
        }

        return $this;
    }

    /**
     * Mendapatkan daftar attribute yang diabaikan saat logging.
     *
     * Priority:
     * - Runtime override
     * - Property `$logIgnoreAttributes` pada model
     * - Default ignore attributes
     *
     * @param  bool  $merge  Jika true, seluruh sumber akan digabung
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
     * Menetapkan daftar attribute yang diabaikan
     * saat logging (runtime override).
     *
     * @param  array<int, string>  $attributes
     */
    public function setLogIgnoreAttributes(array $attributes): static
    {
        $this->runtimeLogIgnoreAttributes = $attributes;

        return $this;
    }

    /**
     * Menambahkan satu attribute ke ignore list.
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
     * Menghapus satu attribute dari ignore list.
     */
    public function removeLogIgnoreAttribute(string $attribute): static
    {
        $current = $this->getLogIgnoreAttributes();
        $filtered = array_filter($current, fn($attr) => $attr !== $attribute);

        $this->setLogIgnoreAttributes(array_values($filtered));

        return $this;
    }

    /**
     * Menghapus seluruh ignore attribute
     * yang diset secara runtime.
     */
    public function clearRuntimeLogIgnoreAttributes(): static
    {
        $this->runtimeLogIgnoreAttributes = [];

        return $this;
    }
}
