<?php

namespace App\Tenancy;

use App\Models\Tenant;
use Closure;
use Illuminate\Support\Facades\Context;

/**
 * The tenant for the current request or job. Backed by Laravel's Context, which is reset between
 * requests and carried into queued jobs, so no state can leak between tenants in a long-running worker.
 */
class CurrentTenant
{
    private const string KEY = 'tenant_id';

    public static function set(Tenant|int $tenant): void
    {
        Context::add(self::KEY, $tenant instanceof Tenant ? $tenant->id : $tenant);
    }

    public static function check(): bool
    {
        return Context::has(self::KEY);
    }

    public static function id(): int
    {
        return Context::get(self::KEY) ?? throw new MissingTenantException;
    }

    public static function get(): Tenant
    {
        return Tenant::query()->findOrFail(self::id());
    }

    /**
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public static function run(Tenant|int $tenant, Closure $callback): mixed
    {
        return Context::scope($callback, [self::KEY => $tenant instanceof Tenant ? $tenant->id : $tenant]);
    }
}
