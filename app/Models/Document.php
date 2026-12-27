<?php

namespace App\Models;

use App\Enums\DocumentSource;
use App\Tenancy\BelongsToTenant;
use Database\Factories\DocumentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property int $tenant_id
 * @property string $title
 * @property DocumentSource $source
 * @property string|null $source_url
 * @property string|null $current_version_id The only version search and reads can see.
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read DocumentVersion|null $currentVersion
 * @property-read DocumentVersion|null $latestVersion
 */
#[Fillable(['title', 'source', 'source_url'])]
class Document extends Model
{
    /** @use HasFactory<DocumentFactory> */
    use BelongsToTenant, HasFactory, HasUlids;

    /**
     * @return HasMany<DocumentVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(DocumentVersion::class);
    }

    /**
     * @return BelongsTo<DocumentVersion, $this>
     */
    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(DocumentVersion::class, 'current_version_id');
    }

    /**
     * @return HasOne<DocumentVersion, $this>
     */
    public function latestVersion(): HasOne
    {
        return $this->hasOne(DocumentVersion::class)->ofMany('number', 'max');
    }

    protected function casts(): array
    {
        return ['source' => DocumentSource::class];
    }
}
