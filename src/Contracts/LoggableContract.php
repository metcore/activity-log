<?php

namespace Herca\ActivityLog\Contracts;

interface LoggableContract
{
    public function logActivity(string $description, array $attributes = []);
}
