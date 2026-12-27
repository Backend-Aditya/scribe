<?php

namespace Database\Factories;

use App\Enums\DocumentSource;
use App\Enums\VersionStatus;
use App\Models\Chunk;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Document>
 */
class DocumentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'title' => fake()->sentence(3),
            'source' => DocumentSource::Upload,
        ];
    }

    /**
     * Give the document a live version holding one chunk per given text.
     *
     * @param  array<int, string>  $texts
     * @param  array<int, list<float>>  $embeddings
     */
    public function indexed(array $texts, array $embeddings = []): static
    {
        return $this->afterCreating(function (Document $document) use ($texts, $embeddings): void {
            $version = DocumentVersion::factory()->for($document)->create([
                'tenant_id' => $document->tenant_id,
                'status' => VersionStatus::Ready,
                'content' => implode("\n\n", $texts),
                'activated_at' => now(),
            ]);

            foreach (array_values($texts) as $position => $text) {
                Chunk::factory()->create([
                    'tenant_id' => $document->tenant_id,
                    'document_id' => $document->id,
                    'document_version_id' => $version->id,
                    'position' => $position,
                    'heading' => $document->title,
                    'content' => $text,
                    'embedding' => $embeddings[$position] ?? null,
                ]);
            }

            $document->forceFill(['current_version_id' => $version->id])->save();
        });
    }
}
