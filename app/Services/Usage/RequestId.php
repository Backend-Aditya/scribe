<?php

namespace App\Services\Usage;

use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;

/**
 * One id for a request and every job it queues. It ties model calls to the request that caused them.
 */
class RequestId
{
    public static function current(): string
    {
        return Context::remember('request_id', fn (): string => (string) Str::uuid7());
    }
}
