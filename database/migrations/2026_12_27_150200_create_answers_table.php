<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('answers', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->uuid('request_id');
            $table->text('question');
            $table->vector('question_embedding', dimensions: 1536);
            $table->string('filters_hash', 64);
            $table->unsignedBigInteger('corpus_version');
            $table->string('outcome');
            $table->text('text');
            $table->jsonb('citations');
            $table->boolean('from_cache')->default(false);
            $table->timestamps();

            $table->index(['tenant_id', 'corpus_version', 'filters_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('answers');
    }
};
