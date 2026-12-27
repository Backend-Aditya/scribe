<?php

namespace Database\Factories;

use App\Enums\VersionStatus;
use App\Models\Document;
use App\Models\DocumentVersion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DocumentVersion>
 */
class DocumentVersionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'document_id' => Document::factory(),
            'number' => 1,
            'status' => VersionStatus::Pending,
            'mime_type' => 'text/markdown',
        ];
    }
}
