<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Offline Models
    |--------------------------------------------------------------------------
    |
    | When enabled, embeddings, reranking and answers come from small deterministic
    | stand-ins instead of a provider. Useful for local demos and the CI evaluation
    | gate. The answers are extracts from the sources, not generated prose.
    |
    */

    'offline_models' => (bool) env('SCRIBE_OFFLINE_MODELS', false),

    /*
    |--------------------------------------------------------------------------
    | Models
    |--------------------------------------------------------------------------
    |
    | Each list maps a provider in config/ai.php to a model, in failover order.
    | Embeddings have no failover on purpose: vectors from different models are
    | not comparable, so a fallback would silently corrupt search.
    |
    */

    'models' => env('SCRIBE_OFFLINE_MODELS', false) ? [
        'text' => ['offline' => 'offline-extractive'],
        'reranking' => ['offline' => 'offline-lexical'],
        'embedding' => ['offline' => 'offline-hashing'],
    ] : [
        'text' => array_filter([
            'anthropic' => env('SCRIBE_TEXT_MODEL', 'claude-opus-5-6'),
            'openai' => env('SCRIBE_FALLBACK_TEXT_MODEL', 'gpt-6.2-sol'),
        ]),
        'reranking' => array_filter([
            'cohere' => env('SCRIBE_RERANKING_MODEL', 'rerank-v4.0-pro'),
        ]),
        'embedding' => [
            'openai' => env('SCRIBE_EMBEDDING_MODEL', 'text-embedding-3-small'),
        ],
    ],

    // Must match the vector columns in the migrations.
    'embedding_dimensions' => 1536,

    /*
    |--------------------------------------------------------------------------
    | Prices
    |--------------------------------------------------------------------------
    |
    | US dollars per million tokens. A model that is missing here is still metered,
    | but its cost is reported as unknown rather than guessed. Check the provider's
    | price list before relying on these figures.
    |
    */

    'prices' => [
        'offline-extractive' => ['input' => 0.0, 'output' => 0.0, 'cache_read' => 0.0, 'cache_write' => 0.0],
        'offline-lexical' => ['input' => 0.0, 'output' => 0.0, 'cache_read' => 0.0, 'cache_write' => 0.0],
        'offline-hashing' => ['input' => 0.0, 'output' => 0.0, 'cache_read' => 0.0, 'cache_write' => 0.0],
        'claude-opus-5-6' => ['input' => 4.00, 'output' => 20.00, 'cache_read' => 0.20, 'cache_write' => 5.00],
        'claude-sonnet-5-6' => ['input' => 2.00, 'output' => 10.00, 'cache_read' => 0.10, 'cache_write' => 2.50],
        'text-embedding-3-small' => ['input' => 0.02, 'output' => 0.0, 'cache_read' => 0.0, 'cache_write' => 0.0],
    ],

    'circuit_breaker' => [
        'failure_threshold' => 5,
        'window_seconds' => 60,
        'cooldown_seconds' => 30,
        // A successful call slower than this counts as a failure.
        'slow_call_ms' => 30_000,
    ],

    'ingestion' => [
        'max_upload_kilobytes' => 20 * 1024,
        'chunk_tokens' => 400,
        'overlap_tokens' => 40,
        'embedding_batch_size' => 64,
    ],

    'retrieval' => [
        'candidates' => 40,
        'rrf_k' => 60,
        'weights' => ['vector' => 1.0, 'text' => 1.0],
        'rerank_candidates' => 20,
        'answer_chunks' => 6,
    ],

    'answer_cache' => [
        'min_similarity' => 0.95,
        'ttl_hours' => 24 * 7,
    ],

    /*
    |--------------------------------------------------------------------------
    | Evaluation Thresholds
    |--------------------------------------------------------------------------
    |
    | "php artisan scribe:eval" fails, and with it CI, when any tenant's average
    | score for a metric is below its threshold.
    |
    */

    'evaluation' => [
        'thresholds' => [
            'context_precision' => 0.80,
            'context_recall' => 0.90,
            'faithfulness' => 0.90,
            'answer_relevance' => 0.80,
        ],
    ],

    'rate_limit_per_minute' => (int) env('SCRIBE_RATE_LIMIT', 120),

];
