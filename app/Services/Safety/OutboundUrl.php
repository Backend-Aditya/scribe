<?php

namespace App\Services\Safety;

use GuzzleHttp\Psr7\Uri;
use Laravel\Ai\Files\UntrustedUrl;

/**
 * Applies the SDK's server-side request forgery checks to requests other than downloads.
 */
class OutboundUrl extends UntrustedUrl
{
    /**
     * HTTP client options that pin the connection to the addresses that were checked.
     *
     * @return array<string, mixed>
     */
    public static function pinnedOptions(string $url): array
    {
        return ['curl' => [CURLOPT_RESOLVE => static::validate(new Uri($url))]];
    }
}
