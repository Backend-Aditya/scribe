<?php

namespace App\Auth;

use LogicException;

/**
 * This application as an OAuth authorization server, and the resources it issues tokens for. Built from the
 * configured URL, never from the request, because the Host header is under the client's control.
 */
class Issuer
{
    /**
     * @return non-empty-string
     */
    public static function url(): string
    {
        return rtrim(config()->string('app.url'), '/') ?: throw new LogicException('APP_URL is not set.');
    }

    /**
     * @return non-empty-string
     */
    public static function mcpResource(): string
    {
        return self::url().'/mcp';
    }

    /**
     * @return non-empty-string
     */
    public static function apiResource(): string
    {
        return self::url().'/api/v1';
    }

    /**
     * @return list<string>
     */
    public static function resources(): array
    {
        return [self::apiResource(), self::mcpResource()];
    }

    public static function metadataUrl(string $resource): string
    {
        return self::url().'/.well-known/oauth-protected-resource'.substr($resource, strlen(self::url()));
    }
}
