<?php

namespace Herca\ActivityLog\Contracts;

/**
 * Base contract for models that support manual activity log creation.
 */
interface LoggableContract
{
    /**
     * Write a manual activity log with a description and extra snapshot data.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function logActivity(string $description, array $attributes = []);
}
