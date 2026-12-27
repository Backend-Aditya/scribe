<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Database\Factories\ChunkFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\AsVector;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property int $tenant_id
 * @property string $document_id
 * @property string $document_version_id
 * @property int $position
 * @property string $heading Document title and heading path, e.g. "Handbook > Leave > Carry-over".
 * @property string $content
 * @property int $token_count
 * @property list<float>|null $embedding
 * @property-read Document $document
 */
#[Fillable(['position', 'heading', 'content', 'token_count', 'embedding'])]
class Chunk extends Model
{
    /** @use HasFactory<ChunkFactory> */
    use BelongsToTenant, HasFactory, HasUlids;

    /**
     * @return BelongsTo<Document, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    /**
     * Limit the query to chunks of each document's live version, so a version that is still being indexed is never visible.
     *
     * @param  Builder<Chunk>  $query
     */
    #[Scope]
    protected function live(Builder $query): void
    {
        $query->whereExists(fn ($documents) => $documents
            ->selectRaw('1')
            ->from('documents')
            ->whereColumn('documents.current_version_id', 'chunks.document_version_id'));
    }

    /**
     * The text given to embedding and reranking models: headings carry context the body often omits.
     */
    public function textWithContext(): string
    {
        return $this->heading."\n\n".$this->content;
    }

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'token_count' => 'integer',
            'embedding' => AsVector::class,
        ];
    }
}
