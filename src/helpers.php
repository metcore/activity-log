<?php

use Herca\ActivityLog\Services\ActivityLogger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

if (!function_exists('activity_log')) {
    /**
     * Get the activity logger instance, optionally already bound to a subject.
     */
    function activity_log(?Model $subject = null): ActivityLogger
    {
        /** @var ActivityLogger $logger */
        $logger = app(ActivityLogger::class);

        return $subject ? $logger->for($subject) : $logger;
    }
}

if (!function_exists('activity_log_request_id')) {
    /**
     * Resolve the request ID from an app helper, request header, or a new UUID.
     */
    function activity_log_request_id(): string
    {
        if (
            config('activity-log.use_request_id_helper', true)
            && function_exists('get_request_id')
        ) {
            $requestId = get_request_id();

            if (is_string($requestId) && $requestId !== '') {
                return $requestId;
            }
        }

        $request = app()->bound('request') ? request() : null;

        if ($request) {
            foreach (['X-Request-Id', 'X-Correlation-Id'] as $header) {
                $requestId = $request->headers->get($header);

                if (is_string($requestId) && $requestId !== '') {
                    return $requestId;
                }
            }

            $requestId = $request->attributes->get('request_id');

            if (is_string($requestId) && $requestId !== '') {
                return $requestId;
            }
        }

        if (method_exists(Str::class, 'ulid')) {
            return (string) Str::ulid();
        }
        return (string) Str::orderedUuid();
    }
}
