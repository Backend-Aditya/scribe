<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::ensureVectorExtensionExists();

        Schema::create('documents', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('source');
            $table->text('source_url')->nullable();
            $table->foreignUlid('current_version_id')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'created_at', 'id']);
        });

        Schema::create('document_versions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('document_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->string('status');
            $table->string('mime_type')->nullable();
            $table->string('storage_path')->nullable();
            $table->longText('content')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('activated_at')->nullable();
            $table->timestamps();

            $table->unique(['document_id', 'number']);
        });

        Schema::table('documents', function (Blueprint $table) {
            $table->foreign('current_version_id')->references('id')->on('document_versions')->nullOnDelete();
        });

        Schema::create('chunks', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('document_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('document_version_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->text('heading');
            $table->text('content');
            $table->unsignedInteger('token_count');
            $table->vector('embedding', dimensions: 1536)->nullable()->index();
            $table->tsvector('search')->storedAs(
                "setweight(to_tsvector('english', heading), 'A') || setweight(to_tsvector('english', content), 'B')"
            );
            $table->timestamps();

            $table->unique(['document_version_id', 'position']);
            $table->index('tenant_id');
            $table->index('search', algorithm: 'gin');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chunks');
        Schema::table('documents', fn (Blueprint $table) => $table->dropForeign(['current_version_id']));
        Schema::dropIfExists('document_versions');
        Schema::dropIfExists('documents');
    }
};
