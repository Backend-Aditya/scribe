<?php

namespace App\Models;

use App\Enums\VersionStatus;
use App\Tenancy\BelongsToTenant;
use Database\Factories\DocumentVersionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property int $tenant_id
 * @property string $document_id
 * @property int $number
 * @property VersionStatus $status
 * @property string|null $mime_type
 * @property string|null $storage_path
 * @property string|null $content Extracted text, normalised to Markdown.
 * @property string|null $error
 * @property Carbon|null $activated_at
 * @property Carbon|null $created_at
 * @property-read Document $document
 */
#[Fillable(['number', 'status', 'mime_type', 'storage_path', 'content', 'error', 'activated_at'])]
class DocumentVersion extends Model
{
    /** @use HasFactory<DocumentVersionFactory> */
    use BelongsToTenant, HasFactory, HasUlids;

    /**
     * @return BelongsTo<Document, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    /**
     * @return HasMany<Chunk, $this>
     */
    public function chunks(): HasMany
    {
        return $this->hasMany(Chunk::class);
    }

    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'status' => VersionStatus::class,
            'activated_at' => 'datetime',
        ];
    }
}
