<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laravel\Passport\Client;

/**
 * An OAuth client. Clients created by a tenant carry its id; clients that registered themselves have none,
 * and take the tenant of the user who authorizes them.
 *
 * @property string $id
 * @property int|null $tenant_id
 * @property string $name
 * @property list<string>|null $scopes
 * @property bool $revoked
 */
class OAuthClient extends Client
{
    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
