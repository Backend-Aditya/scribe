<?php

namespace App\Services\Models;

use App\Enums\AiOperation;
use App\Services\Safety\PersonalDataRedactor;
use Laravel\Ai\Embeddings;

class Embedder
{
    public function __construct(
        private ModelRouter $router,
        private PersonalDataRedactor $redactor,
    ) {}

    /**
     * @param  list<string>  $texts
     * @return list<list<float>>
     */
    public function embed(array $texts): array
    {
        return array_values(array_map(array_values(...), Embeddings::for(array_map($this->redactor->redact(...), $texts))
            ->dimensions(config()->integer('scribe.embedding_dimensions'))
            ->generate($this->router->providersFor(AiOperation::Embedding))
            ->embeddings));
    }

    /**
     * @return list<float>
     */
    public function embedOne(string $text): array
    {
        return $this->embed([$text])[0];
    }
}
